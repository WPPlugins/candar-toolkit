<?php
/**
 * Filtre dizini (binlerce ürün için; Store 3 modeli, API §8.4).
 *
 * Her yayındaki, katalogda görünen ürün için tek satır: kategoriler (üstleri dahil), nitelik değerleri, aranabilir metin.
 * Ürün kaydedilince / silinince / terimleri değişince yalnız o ürünün satırı yenilenir (istek sonunda toplu).
 * Liste sayfası dizini tablodan tek sorguyla okunur; nesne önbelleği varsa orada tutulur.
 * Tam yeniden kurma (tablo yeni, nitelik adı değişti, "Rebuild"): 250'şer ürünlük adımlarla, yönetim panelinde ve gerekirse ilk liste isteğinde.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Dizin.
 */
final class FilterIndex {

	const DB_VERSION = 1;

	/**
	 * İstek sonunda yenilenecek ürünler.
	 *
	 * @var array<int,bool>
	 */
	private static $dirty = array();

	/**
	 * İstek içi liste dizinleri.
	 *
	 * @var array
	 */
	private static $memory = array();

	/**
	 * Tablo adı.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'candar_toolkit_index';
	}

	/**
	 * Eklenti açılışında: ürün değişikliği kancaları (katalog açıksa çalışır).
	 */
	public static function register_lifecycle(): void {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'dirty' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'dirty' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'dirty' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'variation_stock' ) );
		add_action( 'save_post_product', array( __CLASS__, 'dirty' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'transition' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'deleted' ) );
		add_action( 'trashed_post', array( __CLASS__, 'deleted' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'deleted' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'terms_set' ), 10, 4 );
		add_action( 'edited_term', array( __CLASS__, 'term_changed' ), 10, 3 );
		add_action( 'pre_delete_term', array( __CLASS__, 'term_deleting' ), 10, 2 );
		add_action( 'woocommerce_attribute_updated', array( __CLASS__, 'restart' ) );
		add_action( 'woocommerce_attribute_deleted', array( __CLASS__, 'restart' ) );
	}

	/**
	 * Filtreler açıkken: tablo ve yönetim panelinde arka planda kurma.
	 */
	public static function boot(): void {
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'install' ), 1 );
			add_action( 'admin_init', array( __CLASS__, 'background' ), 20 );
		}
	}

	/**
	 * Dizin açık mı (katalog + filtre)?
	 */
	private static function enabled(): bool {
		return Catalog::active() && \Candar\Toolkit\Core\Definition::has( 'filters' );
	}

	/**
	 * Tabloyu kurar / günceller.
	 */
	public static function install(): void {
		if ( (int) get_option( 'candar_toolkit_index_db' ) === self::DB_VERSION ) {
			return;
		}
		if ( get_transient( 'candar_toolkit_index_db_failed' ) ) {
			return; // Son deneme başarısız; bir saat sonra yeniden denenir.
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				product_id bigint(20) unsigned NOT NULL,
				cats varchar(1000) NOT NULL default '',
				data longtext NOT NULL,
				text text NOT NULL,
				PRIMARY KEY  (product_id)
			) {$wpdb->get_charset_collate()};"
		);
		// Tablo gerçekten oluştu mu? Oluşmadıysa kurulmuş sayılmaz; filtreler tablosuz yoldan çalışır, kurulum sonra yeniden denenir.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kurulum denetimi.
		if ( $found !== $table ) {
			set_transient( 'candar_toolkit_index_db_failed', 1, HOUR_IN_SECONDS );
			return;
		}
		update_option( 'candar_toolkit_index_db', self::DB_VERSION, true );
		self::restart();
	}

	/**
	 * Tablo hazır mı?
	 */
	private static function ready(): bool {
		return (int) get_option( 'candar_toolkit_index_db' ) === self::DB_VERSION;
	}

	/**
	 * Türkçe harf duyarsız küçük harf.
	 *
	 * @param string $s Metin.
	 */
	public static function normal( string $s ): string {
		$s = str_replace( array( 'İ', 'I', 'ı' ), 'i', $s );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', $s ) );
	}

	/* ------------------------------------------------------------------ Bir ürünün satırı */

	/**
	 * Ürünün satırını yazar (görünmüyorsa siler).
	 *
	 * @param int $id Ürün.
	 */
	public static function write( int $id ): void {
		global $wpdb;
		$table = self::table();
		if ( 'product' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || has_term( 'exclude-from-catalog', 'product_visibility', $id ) ) {
			$wpdb->delete( $table, array( 'product_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Toolkit'in kendi dizin tablosu.
			return;
		}
		$p     = wc_get_product( $id );
		$data  = array();
		$parts = self::base_parts( $id, $p );
		$cats  = array();
		$taxes = array( 'product_cat' );
		foreach ( wc_get_attribute_taxonomies() as $a ) {
			$tax = wc_attribute_taxonomy_name( $a->attribute_name );
			if ( taxonomy_exists( $tax ) ) {
				$taxes[] = $tax;
			}
		}
		$rel = wp_get_object_terms( $id, $taxes );
		foreach ( is_wp_error( $rel ) ? array() : $rel as $r ) {
			$parts[] = $r->name;
			if ( 'product_cat' === $r->taxonomy ) {
				$anc  = get_ancestors( $r->term_id, 'product_cat', 'taxonomy' );
				$cats = array_merge( $cats, array( (int) $r->term_id ), array_map( 'intval', $anc ) );
				$top  = $anc ? get_term( (int) end( $anc ), 'product_cat' ) : $r;
				if ( $top instanceof \WP_Term ) {
					$data['_category'][] = $top->slug; // Mağaza sayfasının kategori filtresi: en üst kategori.
				}
				continue;
			}
			$data[ substr( $r->taxonomy, 3 ) ][] = $r->slug;
		}
		if ( $p ) {
			$data['_stock'] = array( (string) $p->get_stock_status() ); // "Yalnız stokta olanlar" süzgeci.
		}
		foreach ( $data as $k => $v ) {
			$data[ $k ] = array_values( array_unique( $v ) );
		}
		$cats = array_values( array_unique( $cats ) );
		/**
		 * Dizine giren aranabilir metin.
		 *
		 * @param string $text Metin.
		 * @param int    $id   Ürün.
		 */
		$text = (string) apply_filters( 'candar_toolkit/index_text', implode( ' ', array_filter( $parts, 'strlen' ) ), $id );
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Toolkit'in kendi dizin tablosu.
			$table,
			array(
				'product_id' => $id,
				'cats'       => $cats ? ',' . implode( ',', $cats ) . ',' : '',
				'data'       => (string) wp_json_encode( $data ),
				'text'       => self::normal( $text ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Ürünün ad, SKU, seri, model kodu ve kart özellikleri.
	 *
	 * @param int        $id Ürün.
	 * @param mixed|null $p  WC_Product.
	 * @return string[]
	 */
	private static function base_parts( int $id, $p ): array {
		$parts = array( get_the_title( $id ), $p ? (string) $p->get_sku() : '', (string) get_post_meta( $id, ProductFields::META . 'series', true ), (string) get_post_meta( $id, ProductFields::META . 'model_code', true ) );
		foreach ( (array) get_post_meta( $id, ProductFields::META . 'card_features', true ) as $row ) {
			$parts[] = is_array( $row ) && isset( $row['text'] ) ? (string) $row['text'] : '';
		}
		return $parts;
	}

	/**
	 * Ürünün aranabilir metni (dizin tablosu olmadan; arama dizini kullanır, API §19.6).
	 *
	 * @param int $id Ürün.
	 */
	public static function product_text( int $id ): string {
		$p     = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		$parts = self::base_parts( $id, $p );
		$taxes = array( 'product_cat' );
		foreach ( function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array() as $a ) {
			$tax = wc_attribute_taxonomy_name( $a->attribute_name );
			if ( taxonomy_exists( $tax ) ) {
				$taxes[] = $tax;
			}
		}
		$rel   = wp_get_object_terms( $id, $taxes, array( 'fields' => 'names' ) );
		$parts = array_merge( $parts, is_wp_error( $rel ) ? array() : array_map( 'strval', $rel ) );
		/** This filter is documented in src/Catalog/FilterIndex.php (write). */
		return (string) apply_filters( 'candar_toolkit/index_text', implode( ' ', array_filter( $parts, 'strlen' ) ), $id );
	}

	/**
	 * Dizin tablosundaki aranabilir metinler (kimlik => normal metin); tablo kullanılamıyorsa ya da kurulumu bitmemişse null.
	 *
	 * @return array|null
	 */
	public static function search_texts(): ?array {
		if ( ! self::enabled() || ! self::ready() || ! self::complete() ) {
			return null;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, text FROM %i', self::table() ), ARRAY_N ); // phpcs:ignore WordPress.DB -- Toolkit'in kendi dizin tablosu.
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r[0] ] = (string) $r[1];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Değişiklikler: istek sonunda toplu */

	/**
	 * Ürünü yenilenecekler listesine ekler.
	 *
	 * @param int $id Ürün.
	 */
	public static function dirty( $id ): void {
		$id = (int) $id;
		if ( $id < 1 ) {
			return;
		}
		self::$dirty[ $id ] = true;
		if ( ! has_action( 'shutdown', array( __CLASS__, 'flush' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 1 );
		}
	}

	/**
	 * Varyasyonun stoğu değişti: üst ürün yenilenir.
	 *
	 * @param int $id Varyasyon.
	 */
	public static function variation_stock( $id ): void {
		$parent = (int) wp_get_post_parent_id( (int) $id );
		if ( $parent ) {
			self::dirty( $parent );
		}
	}

	/**
	 * Bekleyenleri yazar.
	 */
	public static function flush(): void {
		$ids         = array_keys( self::$dirty );
		self::$dirty = array();
		if ( ! $ids || ! self::enabled() || ! self::ready() ) {
			return;
		}
		foreach ( $ids as $id ) {
			self::write( (int) $id );
		}
		self::bump();
	}

	/**
	 * Durum değişikliği.
	 *
	 * @param string   $new_status Yeni.
	 * @param string   $old_status Eski.
	 * @param \WP_Post $post       Yazı.
	 */
	public static function transition( $new_status, $old_status, $post ): void {
		if ( $post instanceof \WP_Post && 'product' === $post->post_type && $new_status !== $old_status ) {
			self::dirty( $post->ID );
		}
	}

	/**
	 * Silme / çöp.
	 *
	 * @param int $id Yazı.
	 */
	public static function deleted( $id ): void {
		if ( 'product' === get_post_type( $id ) || ! get_post( $id ) ) {
			self::dirty( $id );
		}
	}

	/**
	 * Ürünün terimleri değişti.
	 *
	 * @param int    $id       Nesne.
	 * @param array  $terms    Terimler.
	 * @param array  $tt_ids   Terim taksonomi kimlikleri.
	 * @param string $taxonomy Taksonomi.
	 */
	public static function terms_set( $id, $terms, $tt_ids, $taxonomy ): void {
		if ( ( 'product_cat' === $taxonomy || 'product_visibility' === $taxonomy || 0 === strpos( (string) $taxonomy, 'pa_' ) ) && 'product' === get_post_type( $id ) ) {
			self::dirty( $id );
		}
	}

	/**
	 * Terim adı / üstü değişti: o terimdeki ürünler.
	 *
	 * @param int    $term_id  Terim.
	 * @param int    $tt_id    Terim taksonomi.
	 * @param string $taxonomy Taksonomi.
	 */
	public static function term_changed( $term_id, $tt_id, $taxonomy ): void {
		if ( 'product_cat' !== $taxonomy && 0 !== strpos( (string) $taxonomy, 'pa_' ) ) {
			return;
		}
		$terms = array( (int) $term_id );
		if ( 'product_cat' === $taxonomy ) {
			$kids = get_term_children( (int) $term_id, 'product_cat' );
			if ( ! is_wp_error( $kids ) ) {
				$terms = array_merge( $terms, array_map( 'intval', $kids ) );
			}
		}
		$ids = get_objects_in_term( $terms, $taxonomy );
		foreach ( is_wp_error( $ids ) ? array() : $ids as $id ) {
			self::dirty( (int) $id );
		}
		self::bump();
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
	 * Liste önbelleğinin sürümü.
	 */
	public static function bump(): void {
		update_option( 'candar_toolkit_index_ver', (int) get_option( 'candar_toolkit_index_ver', 1 ) + 1, true );
		self::$memory = array();
	}

	/* ------------------------------------------------------------------ Tam yeniden kurma */

	/**
	 * Baştan kurmayı başlatır.
	 */
	public static function restart(): void {
		update_option( 'candar_toolkit_index_cursor', 0, true );
		update_option( 'candar_toolkit_index_complete', 0, true );
		self::bump();
	}

	/**
	 * Dizin tam mı?
	 */
	public static function complete(): bool {
		return self::ready() && 1 === (int) get_option( 'candar_toolkit_index_complete', 0 );
	}

	/**
	 * Kurmayı sürdürür: imleçten 250'şer ürün, $seconds saniyeye kadar. Bitince true.
	 *
	 * @param float $seconds Süre.
	 */
	public static function step( float $seconds = 4.0 ): bool {
		global $wpdb;
		if ( ! self::ready() ) {
			self::install();
		}
		if ( self::complete() ) {
			return true;
		}
		$start  = microtime( true );
		$table  = self::table();
		$cursor = (int) get_option( 'candar_toolkit_index_cursor', 0 );
		if ( 0 === $cursor ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB -- Toolkit'in kendi dizin tablosu, baştan kurma.
		}
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT 250", $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $ids ) {
				update_option( 'candar_toolkit_index_complete', 1, true );
				update_option( 'candar_toolkit_index_cursor', 0, true );
				self::bump();
				return true;
			}
			$ids = array_map( 'intval', $ids );
			_prime_post_caches( $ids, true, true );
			update_object_term_cache( $ids, 'product' );
			foreach ( $ids as $id ) {
				self::write( $id );
				$cursor = $id;
			}
			update_option( 'candar_toolkit_index_cursor', $cursor, true );
		} while ( microtime( true ) - $start < $seconds );
		self::bump();
		return false;
	}

	/**
	 * Yönetim panelinde arka planda sürdürür (istek başına en çok 3 sn).
	 */
	public static function background(): void {
		if ( ! self::complete() && current_user_can( 'edit_products' ) && ! wp_doing_ajax() ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce yetkisi.
			self::step( 3.0 );
		}
	}

	/**
	 * Durum.
	 */
	public static function status(): array {
		global $wpdb;
		$rows = 0;
		if ( self::ready() ) {
			$rows = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB -- Toolkit'in kendi dizin tablosu.
		}
		return array(
			'complete' => self::complete(),
			'rows'     => $rows,
		);
	}

	/* ------------------------------------------------------------------ Liste dizini */

	/**
	 * Liste dizini: array( 'u' => array( id => array( attr => slug[] ) ), 'm' => array( id => metin ) ).
	 *
	 * @param \WP_Term|null $term Kategori (null = tüm katalog).
	 */
	public static function listing( $term ): array {
		global $wpdb;
		$tid = $term instanceof \WP_Term ? (int) $term->term_id : 0;
		$key = 'l' . $tid . '_' . (int) get_option( 'candar_toolkit_index_ver', 1 );
		if ( isset( self::$memory[ $key ] ) ) {
			return self::$memory[ $key ];
		}
		$cached = wp_cache_get( $key, 'candar_toolkit_index' );
		if ( is_array( $cached ) ) {
			self::$memory[ $key ] = $cached;
			return $cached;
		}
		if ( ! self::complete() ) {
			$i = 0;
			while ( ! self::step( 8.0 ) && ++$i < 4 ) { // İlk kurulum: bu istekte bitirmeye çalışır.
				continue;
			}
			$key = 'l' . $tid . '_' . (int) get_option( 'candar_toolkit_index_ver', 1 );
		}
		$table = self::table();
		$rows  = $tid
			? $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, data, text FROM %i WHERE cats LIKE %s ORDER BY product_id', $table, '%,' . $tid . ',%' ), ARRAY_N ) // phpcs:ignore WordPress.DB -- Toolkit'in kendi dizin tablosu.
			: $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, data, text FROM %i ORDER BY product_id', $table ), ARRAY_N ); // phpcs:ignore WordPress.DB -- Toolkit'in kendi dizin tablosu.
		$out   = array(
			'u' => array(),
			'm' => array(),
		);
		foreach ( (array) $rows as $r ) {
			$v                       = json_decode( (string) $r[1], true );
			$out['u'][ (int) $r[0] ] = is_array( $v ) ? $v : array();
			$out['m'][ (int) $r[0] ] = (string) $r[2];
		}
		wp_cache_set( $key, $out, 'candar_toolkit_index', DAY_IN_SECONDS );
		self::$memory[ $key ] = $out;
		return $out;
	}

	/**
	 * Eklenti silinince tablo kaldırılır (uninstall.php).
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB -- Eklenti silinirken kendi tablosu.
	}
}
