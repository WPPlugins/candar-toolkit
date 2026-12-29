<?php
/**
 * Gruplu arama ve arama dizini (API §9.5, §19.6); ön yüz arama sorgusunun sınırı (her zaman).
 *
 * Dizin kayıt başına bir meta satırıdır (_candar_toolkit_search, normal metin). Metin kayıt değişince yalnız o kayıt için,
 * istek sonunda yazılır; eksik metinler yönetim panelinde ve WP-Cron'da küçük parçalarla tamamlanır. Ön yüzdeki bir
 * arama dizin kurmaz: eşleşmeler SQL'de bulunur, metni henüz yazılmamış kayıtlar başlık, özet ve içerikle eşleşir.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Search;

use Candar\Toolkit\Catalog\FilterIndex;
use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Arama.
 */
final class Search {

	/** Kayıt başına aranabilir metin (normal metin). */
	const META = '_candar_toolkit_search';

	/** Metin biçimi; değişirse tüm metinler yeniden yazılır. */
	const FORMAT = 2;

	/** WP-Cron olayı: eksik metinleri tamamlar. */
	const CRON = 'candar_toolkit_search_fill';

	/** İçerikten dizine giren en çok karakter. */
	const CONTENT_CHARS = 8000;

	/** Bir grupta SQL'den gelen en çok eşleşme (metinli ve metni henüz yazılmamış kayıtlar için ayrı ayrı). */
	const MAX_ROWS = 2000;

	/**
	 * Metni yenilenecek kayıtlar (istek sonunda yazılır).
	 *
	 * @var array<int, bool>
	 */
	private static $dirty = array();

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( __CLASS__, 'limit_query' ), 1 );
		add_action( 'save_post', array( __CLASS__, 'saved' ), 20, 2 );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'mark' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'mark' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'terms_set' ), 10, 4 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		add_action( 'edited_term', array( __CLASS__, 'term_changed' ), 10, 3 );
		add_action( 'pre_delete_term', array( __CLASS__, 'term_deleting' ), 10, 2 );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'admin_init', array( __CLASS__, 'background' ), 20 );
	}

	/**
	 * Sorgu sınırı: array( chars, words ).
	 */
	public static function limits(): array {
		$l = apply_filters(
			'candar_toolkit/search_limits',
			array(
				'chars' => 100,
				'words' => 5,
			)
		);
		return array(
			max( 1, min( 500, isset( $l['chars'] ) ? (int) $l['chars'] : 100 ) ),
			max( 1, min( 20, isset( $l['words'] ) ? (int) $l['words'] : 5 ) ),
		);
	}

	/**
	 * Sorguyu sınırlar (karakter, kelime).
	 *
	 * @param mixed $q Sorgu.
	 */
	public static function clip( $q ): string {
		if ( ! is_scalar( $q ) ) {
			return '';
		}
		list( $chars, $words ) = self::limits();
		$q                     = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $q ) ) );
		$q                     = function_exists( 'mb_substr' ) ? mb_substr( $q, 0, $chars ) : substr( $q, 0, $chars );
		return implode( ' ', array_slice( array_filter( explode( ' ', $q ), 'strlen' ), 0, $words ) );
	}

	/**
	 * Ön yüzdeki arama sorgusu sınırlanır (WordPress'in kendi araması dahil; DoS).
	 *
	 * @param \WP_Query $query Sorgu.
	 */
	public static function limit_query( $query ): void {
		if ( ! $query instanceof \WP_Query || is_admin() || ! $query->is_search() ) {
			return;
		}
		$s = $query->get( 's' );
		$c = self::clip( $s );
		if ( $c !== $s ) {
			$query->set( 's', $c );
		}
	}

	/* ------------------------------------------------------------------ Kayıt metinleri: yalnız değişen kayıt */

	/**
	 * Yazı kaydedildi.
	 *
	 * @param int      $post_id Yazı.
	 * @param \WP_Post $post    Yazı.
	 */
	public static function saved( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::mark( $post_id );
	}

	/**
	 * Kaydı istek sonunda yeniden yazılacaklara ekler.
	 *
	 * @param int $id Yazı.
	 */
	public static function mark( $id ): void {
		$id = (int) $id;
		if ( $id < 1 ) {
			return;
		}
		self::$dirty[ $id ] = true;
		if ( ! has_action( 'shutdown', array( __CLASS__, 'flush' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 2 );
		}
	}

	/**
	 * Bekleyen kayıtların metnini yazar.
	 */
	public static function flush(): void {
		$ids         = array_keys( self::$dirty );
		self::$dirty = array();
		foreach ( $ids as $id ) {
			self::write( (int) $id );
		}
	}

	/**
	 * Durum değişince (yayına alma, taslağa çekme, çöp).
	 *
	 * @param string   $new_status Yeni.
	 * @param string   $old_status Eski.
	 * @param \WP_Post $post       Yazı.
	 */
	public static function status_changed( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && 'revision' !== $post->post_type ) {
			self::mark( $post->ID );
		}
	}

	/**
	 * Ürünün kategorisi ya da nitelikleri değişti.
	 *
	 * @param int    $id       Nesne.
	 * @param array  $terms    Terimler.
	 * @param array  $tt_ids   Terim taksonomi kimlikleri.
	 * @param string $taxonomy Taksonomi.
	 */
	public static function terms_set( $id, $terms, $tt_ids, $taxonomy ): void {
		unset( $terms, $tt_ids );
		if ( self::product_taxonomy( (string) $taxonomy ) && 'product' === get_post_type( $id ) ) {
			self::mark( $id );
		}
	}

	/**
	 * Aranabilir ürün metası değişince.
	 *
	 * @param int|array $meta_id  Kimlik.
	 * @param int       $post_id  Yazı.
	 * @param string    $meta_key Anahtar.
	 */
	public static function meta_changed( $meta_id, $post_id, $meta_key ): void {
		unset( $meta_id );
		if ( in_array( $meta_key, array( '_sku', '_candar_toolkit_series', '_candar_toolkit_model_code', '_candar_toolkit_card_features' ), true ) ) {
			self::mark( $post_id );
		}
	}

	/**
	 * Kategori ya da nitelik terimi değişti: o terimdeki ürünlerin metni. Çoksa metinler silinir ve arka planda yeniden yazılır.
	 *
	 * @param int    $term_id  Terim.
	 * @param int    $tt_id    Terim taksonomi.
	 * @param string $taxonomy Taksonomi.
	 */
	public static function term_changed( $term_id, $tt_id, $taxonomy ): void {
		unset( $tt_id );
		if ( ! self::product_taxonomy( (string) $taxonomy ) ) {
			return;
		}
		$terms = array( (int) $term_id );
		if ( 'product_cat' === $taxonomy ) {
			$kids = get_term_children( (int) $term_id, 'product_cat' );
			if ( ! is_wp_error( $kids ) ) {
				$terms = array_merge( $terms, array_map( 'intval', $kids ) );
			}
		}
		$ids = get_objects_in_term( $terms, (string) $taxonomy );
		$ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
		if ( count( $ids ) <= 200 ) {
			array_map( array( __CLASS__, 'mark' ), $ids );
			return;
		}
		foreach ( $ids as $id ) {
			delete_post_meta( $id, self::META );
		}
		self::incomplete();
	}

	/**
	 * Terim silinmek üzere.
	 *
	 * @param int    $term_id  Terim.
	 * @param string $taxonomy Taksonomi.
	 */
	public static function term_deleting( $term_id, $taxonomy ): void {
		$t = get_term( (int) $term_id, (string) $taxonomy );
		if ( $t instanceof \WP_Term ) {
			self::term_changed( $term_id, $t->term_taxonomy_id, $taxonomy );
		}
	}

	/**
	 * Ürün metnine giren taksonomi mi?
	 *
	 * @param string $taxonomy Taksonomi.
	 */
	private static function product_taxonomy( string $taxonomy ): bool {
		return 'product_cat' === $taxonomy || 0 === strpos( $taxonomy, 'pa_' );
	}

	/**
	 * Kaydın metnini yazar (yalnız aranan türlerde).
	 *
	 * @param int $id Yazı.
	 */
	public static function write( int $id ): void {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( ! in_array( $post->post_type, self::types(), true ) ) {
			return;
		}
		update_post_meta( $id, self::META, wp_slash( self::text( $post ) ) );
	}

	/**
	 * Kaydın aranabilir normal metni.
	 *
	 * @param \WP_Post $post Yazı.
	 */
	public static function text( \WP_Post $post ): string {
		if ( 'product' === $post->post_type ) {
			return FilterIndex::normal( FilterIndex::product_text( $post->ID ) );
		}
		$text = $post->post_title . ' ' . $post->post_excerpt . ' ' . self::content_text( $post->post_content );
		/**
		 * Arama dizinine giren metin (ürün dışı kayıtlar).
		 *
		 * @param string   $text Metin.
		 * @param \WP_Post $post Kayıt.
		 */
		$text = (string) apply_filters( 'candar_toolkit/search_text', $text, $post );
		return FilterIndex::normal( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::CONTENT_CHARS + 400 ) : substr( $text, 0, self::CONTENT_CHARS + 400 ) );
	}

	/* ------------------------------------------------------------------ Eksik metinler: arka planda, parça parça */

	/**
	 * Her yayındaki kaydın metni var mı?
	 */
	public static function complete(): bool {
		return 1 === (int) get_option( 'candar_toolkit_search_complete', 0 ) && self::FORMAT === (int) get_option( 'candar_toolkit_search_format', 0 );
	}

	/**
	 * Eksik metin var: tamamlanana kadar WP-Cron sürdürür.
	 */
	public static function incomplete(): void {
		update_option( 'candar_toolkit_search_complete', 0, true );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Metin biçimi değiştiyse (ya da ilk kurulumsa) eski metinler atılır, yeniden yazılır.
	 */
	private static function upgrade(): void {
		if ( self::FORMAT === (int) get_option( 'candar_toolkit_search_format', 0 ) ) {
			return;
		}
		delete_post_meta_by_key( self::META );
		delete_transient( 'candar_toolkit_search_index' ); // 1.0.6 ve öncesinin dizini.
		update_option( 'candar_toolkit_search_format', self::FORMAT, true );
		self::incomplete();
	}

	/**
	 * Eksik metinleri yazar: 100'er kayıt, $seconds saniyeye kadar. Bitince true.
	 *
	 * @param float $seconds Süre.
	 */
	public static function fill( float $seconds ): bool {
		global $wpdb;
		self::upgrade();
		if ( self::complete() ) {
			return true;
		}
		$start = microtime( true );
		do {
			$ids = array();
			foreach ( self::types() as $type ) {
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT p.ID FROM %i p LEFT JOIN %i m ON ( m.post_id = p.ID AND m.meta_key = %s ) WHERE p.post_type = %s AND p.post_status = %s AND m.meta_id IS NULL ORDER BY p.ID ASC LIMIT 100', $wpdb->posts, $wpdb->postmeta, self::META, $type, 'publish' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Metni olmayan kayıtlar; arka plan işi, önbelleklenmez.
				if ( $ids ) {
					break;
				}
			}
			if ( ! $ids ) {
				update_option( 'candar_toolkit_search_complete', 1, true );
				wp_clear_scheduled_hook( self::CRON );
				return true;
			}
			$ids = array_map( 'intval', $ids );
			_prime_post_caches( $ids, true, true );
			foreach ( $ids as $id ) {
				self::write( $id );
			}
		} while ( microtime( true ) - $start < $seconds );
		return false;
	}

	/**
	 * WP-Cron: 20 saniye çalışır, bitmediyse bir dakika sonra sürdürür.
	 */
	public static function cron(): void {
		if ( ! self::fill( 20.0 ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Yönetim panelinde sürdürür (istek başına en çok 2 sn, yalnız içerik düzenleyebilenler).
	 */
	public static function background(): void {
		if ( wp_doing_ajax() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		self::upgrade();
		if ( ! self::complete() ) {
			self::fill( 2.0 );
		}
	}

	/**
	 * Eklenti kapatılınca zamanlanmış olay kaldırılır.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Gruplar: anahtar => array( yazı türü, etiket ). Sıra: ürün, içerik türleri, sayfa, yazı.
	 */
	public static function groups(): array {
		$out = array();
		if ( post_type_exists( 'product' ) && class_exists( 'WooCommerce' ) ) {
			$out['product'] = 'product';
		}
		$def = Definition::get();
		foreach ( $def ? $def['content_types'] : array() as $key => $ct ) {
			if ( ! empty( $ct['searchable'] ) && post_type_exists( 'candar_' . $key ) ) {
				$out[ $key ] = 'candar_' . $key;
			}
		}
		$out['page'] = 'page';
		$out['post'] = 'post';
		$groups      = apply_filters( 'candar_toolkit/search_groups', $out );
		return is_array( $groups ) ? array_filter( $groups, 'post_type_exists' ) : $out;
	}

	/**
	 * Aranan yazı türleri.
	 *
	 * @return string[]
	 */
	private static function types(): array {
		return array_values( array_unique( array_map( 'strval', self::groups() ) ) );
	}

	/**
	 * Görünürlük terimindeki ürünler (kimlik => true).
	 *
	 * @param string $slug exclude-from-search | exclude-from-catalog.
	 */
	private static function product_ids( string $slug ): array {
		$term = taxonomy_exists( 'product_visibility' ) ? get_term_by( 'slug', $slug, 'product_visibility' ) : false;
		$out  = array();
		foreach ( $term ? (array) get_objects_in_term( (int) $term->term_id, 'product_visibility' ) : array() as $id ) {
			$out[ (int) $id ] = true;
		}
		return $out;
	}

	/**
	 * İçeriğin düz metni: blokların HTML'i ve Candar bloklarının öznitelik metinleri.
	 *
	 * @param string $content İçerik.
	 */
	public static function content_text( string $content ): string {
		$parts = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$parts ) {
			foreach ( $blocks as $b ) {
				if ( ! empty( $b['blockName'] ) && 0 === strpos( (string) $b['blockName'], 'candar/' ) && ! empty( $b['attrs'] ) ) {
					if ( ! empty( $b['attrs']['hidden'] ) ) {
						continue;
					}
					array_walk_recursive(
						$b['attrs'],
						static function ( $v, $k ) use ( &$parts ) {
							if ( is_string( $v ) && ! is_numeric( $v ) && ! in_array( $k, array( 'bid', 'className', 'anchor', 'icon', 'link', 'url', 'source', 'style' ), true ) && false === strpos( $v, '://' ) ) {
								$parts[] = $v;
							}
						}
					);
				}
				if ( ! empty( $b['innerHTML'] ) ) {
					$parts[] = $b['innerHTML'];
				}
				if ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $content ) );
		$text = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', implode( ' ', $parts ) ) ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::CONTENT_CHARS ) : substr( $text, 0, self::CONTENT_CHARS );
	}

	/**
	 * Gruplu arama (API §9.5). Eşleşmeler SQL'de bulunur; ön yüzde dizin kurulmaz.
	 *
	 * @param string|null $query Sorgu (null = ?s=).
	 * @param array       $args  limit, types.
	 */
	public static function search( $query = null, array $args = array() ): array {
		$query = self::clip( null === $query ? get_query_var( 's' ) : $query );
		$limit = isset( $args['limit'] ) ? max( 1, min( 500, (int) $args['limit'] ) ) : 100;
		$types = isset( $args['types'] ) && is_array( $args['types'] ) ? array_map( 'strval', $args['types'] ) : array();
		$out   = array(
			'query'  => $query,
			'total'  => 0,
			'groups' => array(),
		);
		$words = array_values( array_filter( explode( ' ', FilterIndex::normal( $query ) ), 'strlen' ) );
		if ( ! $words ) {
			return $out;
		}
		$full = FilterIndex::normal( $query );
		foreach ( self::groups() as $group => $type ) {
			if ( $types && ! in_array( $group, $types, true ) ) {
				continue;
			}
			list( $rows, $total ) = self::matches( $type, $words );
			if ( ! $rows ) {
				continue;
			}
			$scores = array();
			foreach ( $rows as $id => $row ) {
				$scores[ $id ] = self::score( (int) $id, $type, $full, $row[0], $row[1] );
			}
			arsort( $scores );
			$ids                     = array_slice( array_keys( $scores ), 0, $limit );
			$obj                     = get_post_type_object( $type );
			$out['groups'][ $group ] = array(
				'label' => $obj && isset( $obj->labels->name ) ? (string) $obj->labels->name : $group,
				'total' => $total,
				'items' => array_values( array_filter( array_map( 'get_post', $ids ) ) ),
			);
			$out['total']           += $total;
		}
		return $out;
	}

	/**
	 * Bir türde tüm kelimeleri içeren yayındaki, parolasız kayıtlar: array( array( kimlik => array( normal başlık, normal metin ) ), toplam ).
	 * SQL en uzun kelimeyle süzer (metni yazılmış kayıtta metin; henüz yazılmamışta başlık, özet ve içerik), öteki kelimeler
	 * ve dışarıda kalanlar (aramada gizli ürün, sepet / ödeme / hesap sayfası) burada elenir. Her iki sorguda en çok MAX_ROWS kayıt.
	 *
	 * @param string   $type  Yazı türü.
	 * @param string[] $words Normal kelimeler.
	 */
	private static function matches( string $type, array $words ): array {
		global $wpdb;
		$exclude = array();
		if ( 'product' === $type ) {
			$exclude = self::product_ids( 'exclude-from-search' );
		} elseif ( 'page' === $type && function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
				$exclude[ (int) wc_get_page_id( $p ) ] = true;
			}
		}
		$key = $words;
		usort(
			$key,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$like = '%' . $wpdb->esc_like( $key[0] ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Arama sonucu; sorgular sabit, değerler prepare() ile, önbelleklenmez.
		$indexed = $wpdb->get_results( $wpdb->prepare( 'SELECT p.ID, p.post_title, m.meta_value FROM %i p INNER JOIN %i m ON ( m.post_id = p.ID AND m.meta_key = %s ) WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = %s AND m.meta_value LIKE %s ORDER BY p.ID DESC LIMIT %d', $wpdb->posts, $wpdb->postmeta, self::META, $type, 'publish', '', $like, self::MAX_ROWS ), ARRAY_N );
		$pending = $wpdb->get_results( $wpdb->prepare( 'SELECT p.ID, p.post_title, p.post_excerpt, p.post_content FROM %i p LEFT JOIN %i m ON ( m.post_id = p.ID AND m.meta_key = %s ) WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = %s AND m.meta_id IS NULL AND ( p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s ) ORDER BY p.ID DESC LIMIT %d', $wpdb->posts, $wpdb->postmeta, self::META, $type, 'publish', '', $like, $like, $like, self::MAX_ROWS ), ARRAY_N );
		// phpcs:enable
		$out = array();
		foreach ( is_array( $indexed ) ? $indexed : array() as $r ) {
			$out[ (int) $r[0] ] = array( FilterIndex::normal( (string) $r[1] ), (string) $r[2] );
		}
		foreach ( is_array( $pending ) ? $pending : array() as $r ) {
			$title              = FilterIndex::normal( (string) $r[1] );
			$out[ (int) $r[0] ] = array( $title, FilterIndex::normal( $r[1] . ' ' . $r[2] . ' ' . wp_strip_all_tags( (string) $r[3] ) ) );
		}
		foreach ( $out as $id => $row ) {
			if ( isset( $exclude[ $id ] ) ) {
				unset( $out[ $id ] );
				continue;
			}
			foreach ( $words as $w ) {
				if ( false === strpos( $row[1], $w ) ) {
					unset( $out[ $id ] );
					break;
				}
			}
		}
		if ( $out && 'product' === $type ) {
			update_meta_cache( 'post', array_keys( $out ) ); // Puan için SKU.
		}
		return array( $out, count( $out ) );
	}

	/**
	 * Sıra puanı: SKU tam eşleşme > başlıkta tüm sorgu > başlık başı > metin başı; eşitlikte yeni kayıt önce.
	 *
	 * @param int    $id    Kayıt.
	 * @param string $type  Tür.
	 * @param string $full  Normal sorgu.
	 * @param string $title Normal başlık.
	 * @param string $text  Normal metin.
	 */
	private static function score( int $id, string $type, string $full, string $title, string $text ): float {
		$score = 0.0;
		if ( 'product' === $type ) {
			$sku = FilterIndex::normal( (string) get_post_meta( $id, '_sku', true ) );
			if ( '' !== $sku && $sku === $full ) {
				$score += 1000;
			} elseif ( '' !== $sku && 0 === strpos( $sku, $full ) ) {
				$score += 400;
			}
		}
		$pos = strpos( $title, $full );
		if ( false !== $pos ) {
			$score += 0 === $pos ? 300 : 200;
		} elseif ( 0 === strpos( $text, $full ) ) {
			$score += 50;
		}
		return $score + $id / 1e9;
	}
}
