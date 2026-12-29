<?php
/**
 * Demo içe aktarıcı: adım adım (AJAX başına bir adım; zaman aşımına düşmez, yarıda kalırsa kaldığı yerden sürer).
 * Sıra (API §18.4): indir > görseller > terimler ve nitelikler > yazılar > içerik ve ürünler > menüler > bileşenler > ayarlar > ön sayfa > bitiş.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Demo;

use Candar\Toolkit\Catalog\Catalog;
use Candar\Toolkit\Catalog\FilterIndex;
use Candar\Toolkit\Catalog\Product;
use Candar\Toolkit\Catalog\ProductFields;
use Candar\Toolkit\Catalog\TermFields;
use Candar\Toolkit\Content\PostTypes;
use Candar\Toolkit\Core\Customizer;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Sanitize;
use Candar\Toolkit\Core\Sources;
use Candar\Toolkit\Legal\Legal;
use Candar\Toolkit\Legal\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * İçe aktarma işi.
 */
final class Importer {

	/**
	 * Seçenekler: iş durumu, demo verisi (ikisi de autoload kapalı), bitmiş içe aktarmanın kaydı (yedek dahil).
	 */
	const JOB   = 'candar_toolkit_demo_job';
	const DATA  = 'candar_toolkit_demo_data';
	const STATE = 'candar_toolkit_demo_state';
	const LOCK  = 'candar_toolkit_demo_lock';

	/**
	 * İşaret metası (yazı, ek, terim, menü).
	 */
	const MARK = '_candar_toolkit_demo';

	/**
	 * Adımlar.
	 */
	const STEPS = array( 'download', 'media', 'terms', 'forms', 'posts', 'content', 'menus', 'widgets', 'settings', 'front', 'finish' );

	/**
	 * Adım başına öğe.
	 */
	const BATCH = array(
		'media'   => 5,
		'posts'   => 25,
		'content' => 8,
	);

	/**
	 * WooCommerce ayarlarından izinli olanlar.
	 */
	const WC_OPTIONS = array( 'currency', 'price_thousand_sep', 'price_decimal_sep', 'price_num_decimals', 'catalog_columns' );

	/**
	 * Şirket bilgisi anahtarları (API §9.1 candar_toolkit_company()).
	 */
	const COMPANY = array( 'legal_name', 'short_name', 'address', 'registry_no', 'mersis', 'tax_office', 'tax_no', 'phone', 'email', 'kvkk_email', 'website', 'site_name', 'brand_note', 'brand_names' );

	/**
	 * Yürüyen iş.
	 *
	 * @var array
	 */
	private $job;

	/**
	 * Demo verisi.
	 *
	 * @var array
	 */
	private $data;

	/* ------------------------------------------------------------------ Durum */

	/**
	 * Yarım kalan iş (yoksa null).
	 */
	public static function job(): ?array {
		$job = get_option( self::JOB );
		return is_array( $job ) && isset( $job['step'] ) ? $job : null;
	}

	/**
	 * Bitmiş içe aktarmanın kaydı (yoksa null).
	 */
	public static function state(): ?array {
		$s = get_option( self::STATE );
		return is_array( $s ) && isset( $s['tag'] ) ? $s : null;
	}

	/**
	 * Site boş değil mi? (Demo dışı ürün ya da WooCommerce ve gizlilik sayfaları dışında 2+ yayımlı sayfa.)
	 */
	public static function site_has_content(): bool {
		$skip = array( (int) get_option( 'wp_page_for_privacy_policy' ) );
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $p ) {
				$skip[] = (int) wc_get_page_id( $p );
			}
		}
		$not_demo = array(
			array(
				'key'     => self::MARK,
				'compare' => 'NOT EXISTS',
			),
		);
		$pages    = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 2,
				'fields'         => 'ids',
				'post__not_in'   => array_filter( $skip ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Birkaç sayfa.
				'meta_query'     => $not_demo, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Yalnız demo ekranında.
			)
		);
		if ( count( $pages ) >= 2 ) {
			return true;
		}
		if ( post_type_exists( 'product' ) ) {
			$products = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => $not_demo, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Yalnız demo ekranında.
				)
			);
			if ( $products ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ Başlatma ve adım */

	/**
	 * Yeni iş başlatır (demo ve dil seçilmiş olarak).
	 *
	 * @param array  $demo     Manifest'teki demo.
	 * @param string $language Yerel ayar.
	 * @return true|\WP_Error
	 */
	public static function start( array $demo, string $language ) {
		if ( self::state() ) {
			return new \WP_Error( 'ctk_demo_done', __( 'Demo content is already imported. Remove it first.', 'candar-toolkit' ) );
		}
		if ( self::locked() ) {
			return new \WP_Error( 'ctk_demo_busy', __( 'Another import is running. Try again in a few minutes.', 'candar-toolkit' ) );
		}
		$lang = $demo['languages'][ $language ];
		$job  = array(
			'theme'    => Source::theme_id(),
			'version'  => $demo['version'],
			'tag'      => Source::theme_id() . '@' . $demo['version'],
			'language' => $language,
			'file'     => $lang['file'],
			'sha256'   => $lang['sha256'],
			'bytes'    => $lang['bytes'],
			'base'     => Source::base(),
			'step'     => 0,
			'cursor'   => 0,
			'ids'      => array(),
			'warnings' => array(),
			'counts'   => array(),
			'backup'   => array(),
			'attrs'    => array(),
			'menus'    => array(),
			'forms'    => array(),
			'started'  => time(),
		);
		delete_option( self::DATA );
		update_option( self::JOB, $job, false );
		return true;
	}

	/**
	 * Kilit (aynı anda iki istek adım işlemesin): 2 dakika.
	 */
	private static function locked(): bool {
		return (bool) get_transient( self::LOCK );
	}

	/**
	 * Sıradaki adımı çalıştırır.
	 *
	 * @return array|\WP_Error array( done, percent, label, report? )
	 */
	public static function step() {
		$job = self::job();
		if ( ! $job ) {
			return new \WP_Error( 'ctk_demo_nojob', __( 'There is no import in progress.', 'candar-toolkit' ) );
		}
		if ( Source::theme_id() !== $job['theme'] || Source::base() !== $job['base'] ) {
			delete_option( self::JOB );
			delete_option( self::DATA );
			return new \WP_Error( 'ctk_demo_theme', __( 'The active theme changed. The import was cancelled.', 'candar-toolkit' ) );
		}
		if ( self::locked() ) {
			return new \WP_Error( 'ctk_demo_busy', __( 'Another import step is running. Try again in a few minutes.', 'candar-toolkit' ) );
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Görsel indirme ve ara boyutlar.
		}
		wp_raise_memory_limit( 'admin' );
		$self      = new self();
		$self->job = $job;
		$name      = self::STEPS[ $job['step'] ];
		$result    = $self->{'step_' . $name}();
		delete_transient( self::LOCK );
		if ( is_wp_error( $result ) ) {
			// Doğrulama hatası: iş durur, yarım içerik "Kaldır" ile temizlenir (işaretli).
			$self->job['failed'] = $result->get_error_message();
			$self->save_job();
			return $result;
		}
		if ( true === $result ) {
			++$self->job['step'];
			$self->job['cursor'] = 0;
		}
		if ( $self->job['step'] >= count( self::STEPS ) ) {
			return array(
				'done'    => true,
				'percent' => 100,
				'label'   => __( 'Done.', 'candar-toolkit' ),
				'report'  => self::state()['report'],
			);
		}
		$self->save_job();
		return array(
			'done'    => false,
			'percent' => $self->percent(),
			'label'   => $self->label(),
		);
	}

	/**
	 * İşi kaydeder.
	 */
	private function save_job(): void {
		update_option( self::JOB, $this->job, false );
	}

	/**
	 * Demo verisi (indirildikten sonra).
	 */
	private function data(): array {
		if ( null === $this->data ) {
			$d          = get_option( self::DATA );
			$this->data = is_array( $d ) ? $d : array();
		}
		return $this->data;
	}

	/**
	 * Yaklaşık ilerleme.
	 */
	private function percent(): int {
		$weights = array( 5, 40, 5, 10, 25, 3, 2, 4, 2, 4 );
		$done    = array_sum( array_slice( $weights, 0, $this->job['step'] ) );
		$name    = self::STEPS[ $this->job['step'] ];
		$total   = $this->total( $name );
		if ( $total ) {
			$done += $weights[ $this->job['step'] ] * min( 1, $this->job['cursor'] / $total );
		}
		return (int) min( 99, round( $done ) );
	}

	/**
	 * Adımdaki öğe sayısı.
	 *
	 * @param string $name Adım.
	 */
	private function total( string $name ): int {
		$d = $this->data();
		if ( 'media' === $name ) {
			return isset( $d['media'] ) ? count( $d['media'] ) : 0;
		}
		if ( 'posts' === $name || 'content' === $name ) {
			return isset( $d['posts'] ) ? count( $d['posts'] ) : 0;
		}
		return 0;
	}

	/**
	 * Sıradaki adımın yazısı.
	 */
	private function label(): string {
		$labels = array(
			'download' => __( 'Downloading the demo file...', 'candar-toolkit' ),
			'media'    => __( 'Downloading images...', 'candar-toolkit' ),
			'terms'    => __( 'Categories, tags and attributes...', 'candar-toolkit' ),
			'forms'    => __( 'Contact form...', 'candar-toolkit' ),
			'posts'    => __( 'Creating pages, products and posts...', 'candar-toolkit' ),
			'content'  => __( 'Filling in content and product data...', 'candar-toolkit' ),
			'menus'    => __( 'Menus...', 'candar-toolkit' ),
			'widgets'  => __( 'Widgets...', 'candar-toolkit' ),
			'settings' => __( 'Settings...', 'candar-toolkit' ),
			'front'    => __( 'Home page and blog page...', 'candar-toolkit' ),
			'finish'   => __( 'Finishing...', 'candar-toolkit' ),
		);
		$name   = self::STEPS[ $this->job['step'] ];
		$total  = $this->total( $name );
		/* translators: 1: step name, 2: items done, 3: total items. */
		return $total ? sprintf( __( '%1$s %2$d / %3$d', 'candar-toolkit' ), $labels[ $name ], min( $this->job['cursor'], $total ), $total ) : $labels[ $name ];
	}

	/**
	 * Sayaç.
	 *
	 * @param string $kind Tür (media, term, post...).
	 * @param string $what created | reused | skipped.
	 */
	private function count( string $kind, string $what ): void {
		if ( ! isset( $this->job['counts'][ $kind ] ) ) {
			$this->job['counts'][ $kind ] = array(
				'created' => 0,
				'reused'  => 0,
				'skipped' => 0,
			);
		}
		++$this->job['counts'][ $kind ][ $what ];
	}

	/**
	 * Uyarı (en çok 200).
	 *
	 * @param string $message İleti.
	 */
	private function warn( string $message ): void {
		if ( count( $this->job['warnings'] ) < 200 && ! in_array( $message, $this->job['warnings'], true ) ) {
			$this->job['warnings'][] = $message;
		}
	}

	/**
	 * Çözücü (her çağrıda güncel kimliklerle).
	 */
	private function refs(): Refs {
		return new Refs( $this->job['ids'] );
	}

	/**
	 * Çözücünün uyarılarını işe aktarır.
	 *
	 * @param Refs $refs Çözücü.
	 */
	private function collect( Refs $refs ): void {
		foreach ( $refs->warnings as $w ) {
			$this->warn( $w );
		}
		for ( $i = 0; $i < $refs->skipped_blocks; $i++ ) {
			$this->count( 'block', 'skipped' );
		}
	}

	/**
	 * Seçeneğin eski değerini bir kez yedekler ("Kaldır" geri yükler).
	 *
	 * @param string $name Seçenek.
	 */
	private function backup( string $name ): void {
		if ( ! array_key_exists( $name, $this->job['backup'] ) ) {
			$v                            = get_option( $name, null );
			$this->job['backup'][ $name ] = null === $v ? array( 'missing' => true ) : array( 'value' => $v );
		}
	}

	/**
	 * İşaret.
	 *
	 * @param string $type post | term.
	 * @param int    $id   Kimlik.
	 */
	private function mark( string $type, int $id ): void {
		if ( 'term' === $type ) {
			update_term_meta( $id, self::MARK, $this->job['tag'] );
		} else {
			update_post_meta( $id, self::MARK, $this->job['tag'] );
		}
	}

	/* ------------------------------------------------------------------ Adımlar (true = adım bitti) */

	/**
	 * Demo dosyasını indirir ve doğrular.
	 *
	 * @return true|\WP_Error
	 */
	private function step_download() {
		if ( ! Source::valid_rel( $this->job['file'] ) ) {
			return new \WP_Error( 'ctk_demo_file', __( 'The demo file address is not valid.', 'candar-toolkit' ) );
		}
		$body = Source::fetch( Source::url( $this->job['file'] ), Source::MAX_DEMO );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( strlen( $body ) !== (int) $this->job['bytes'] || ! hash_equals( $this->job['sha256'], hash( 'sha256', $body ) ) ) {
			return new \WP_Error( 'ctk_demo_hash', __( 'The demo file does not match its checksum. Nothing was imported.', 'candar-toolkit' ) );
		}
		$d = Source::json( $body );
		if ( ! $d || 1 !== ( isset( $d['format'] ) ? (int) $d['format'] : 0 ) || ! isset( $d['theme'], $d['version'] ) || $this->job['theme'] !== $d['theme'] || $this->job['version'] !== $d['version'] ) {
			return new \WP_Error( 'ctk_demo_format', __( 'The demo file is not valid for this theme.', 'candar-toolkit' ) );
		}
		$clean = array();
		foreach ( array( 'media', 'attributes', 'posts', 'menus', 'forms' ) as $k ) {
			$clean[ $k ] = isset( $d[ $k ] ) && is_array( $d[ $k ] ) ? array_values( array_filter( $d[ $k ], 'is_array' ) ) : array();
		}
		foreach ( array( 'terms', 'widgets', 'settings', 'front' ) as $k ) {
			$clean[ $k ] = isset( $d[ $k ] ) && is_array( $d[ $k ] ) ? $d[ $k ] : array();
		}
		if ( count( $clean['media'] ) > Source::MAX_ITEMS ) {
			return new \WP_Error( 'ctk_demo_media', __( 'The demo has too many images.', 'candar-toolkit' ) );
		}
		$bytes = 0;
		foreach ( $clean['media'] as $m ) {
			$bytes += isset( $m['bytes'] ) ? (int) $m['bytes'] : 0;
		}
		if ( $bytes > Source::MAX_TOTAL ) {
			return new \WP_Error( 'ctk_demo_media', __( 'The demo images are too large in total.', 'candar-toolkit' ) );
		}
		// Yazılar türe göre sıralanır: ortak bölümler, sayfalar, içerik türleri, ürünler, yazılar.
		$order = array(
			'wp_block' => 0,
			'page'     => 1,
			'product'  => 3,
			'post'     => 4,
		);
		$posts = $clean['posts'];
		foreach ( $posts as $i => $p ) {
			$posts[ $i ]['_o'] = ( isset( $p['type'] ) && isset( $order[ $p['type'] ] ) ? $order[ $p['type'] ] : 2 ) * 10000 + $i;
		}
		usort(
			$posts,
			static function ( $a, $b ) {
				return $a['_o'] - $b['_o'];
			}
		);
		$clean['posts'] = $posts;
		update_option( self::DATA, $clean, false );
		$this->data = $clean;
		return true;
	}

	/**
	 * Görseller (adım başına 5).
	 *
	 * @return bool|\WP_Error
	 */
	private function step_media() {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			// İçe aktarma yalnız yönetim AJAX'ında çalışır; orada medya işlevleri WordPress tarafından yüklenmiştir.
			return new \WP_Error( 'ctk_demo_media_api', __( 'Media functions are not available; run the import from Appearance > Candar Demo Import.', 'candar-toolkit' ) );
		}
		$media = $this->data()['media'];
		$end   = min( count( $media ), $this->job['cursor'] + self::BATCH['media'] );
		for ( $i = $this->job['cursor']; $i < $end; $i++ ) {
			$this->media( $media[ $i ] );
			$this->job['cursor'] = $i + 1;
			$this->save_job(); // Yarıda kesilirse aynı görsel ikinci kez inmesin.
		}
		return $this->job['cursor'] >= count( $media );
	}

	/**
	 * Tek görsel: ad deseni, boyut, SHA-256, imza (WebP / JPEG / PNG).
	 *
	 * @param array $m Görsel.
	 */
	private function media( array $m ): void {
		$key  = isset( $m['key'] ) && is_string( $m['key'] ) && preg_match( '/^[a-z0-9-]{1,60}$/', $m['key'] ) ? $m['key'] : '';
		$file = isset( $m['file'] ) && is_string( $m['file'] ) ? $m['file'] : '';
		$ref  = '@media:' . $key;
		if ( '' === $key || isset( $this->job['ids'][ $ref ] ) ) {
			$this->count( 'media', 'skipped' );
			return;
		}
		/* translators: %s: image key in the demo package. */
		$fail = sprintf( __( 'Image skipped: %s', 'candar-toolkit' ), $key );
		if ( ! preg_match( '#^media/[a-z0-9-]+\.(webp|jpg|png)$#', $file ) || ! isset( $m['sha256'] ) || ! is_string( $m['sha256'] ) || (int) ( isset( $m['bytes'] ) ? $m['bytes'] : 0 ) > Source::MAX_MEDIA ) {
			$this->warn( $fail );
			$this->count( 'media', 'skipped' );
			return;
		}
		$tmp = Source::download( Source::url( $this->job['version'] . '/' . $file ), Source::MAX_MEDIA );
		if ( is_wp_error( $tmp ) ) {
			$this->warn( $fail . ' (' . $tmp->get_error_message() . ')' );
			$this->count( 'media', 'skipped' );
			return;
		}
		$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$types = array(
			'webp' => 'image/webp',
			'jpg'  => 'image/jpeg',
			'png'  => 'image/png',
		);
		$mime  = wp_get_image_mime( $tmp );
		if ( ! hash_equals( strtolower( $m['sha256'] ), (string) hash_file( 'sha256', $tmp ) ) || $types[ $ext ] !== $mime || ( isset( $m['mime'] ) && $m['mime'] !== $mime ) ) {
			wp_delete_file( $tmp );
			$this->warn( $fail );
			$this->count( 'media', 'skipped' );
			return;
		}
		$title = isset( $m['title'] ) ? Sanitize::line( $m['title'] ) : $key;
		$id    = media_handle_sideload(
			array(
				'name'     => basename( $file ),
				'tmp_name' => $tmp,
			),
			0,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			$this->warn( $fail . ' (' . $id->get_error_message() . ')' );
			$this->count( 'media', 'skipped' );
			return;
		}
		if ( ! empty( $m['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', Sanitize::line( $m['alt'] ) );
		}
		$this->mark( 'post', $id );
		$this->job['ids'][ $ref ] = (int) $id;
		$this->count( 'media', 'created' );
	}

	/**
	 * Nitelikler ve terimler.
	 *
	 * @return bool
	 */
	private function step_terms(): bool {
		$d = $this->data();
		if ( function_exists( 'wc_create_attribute' ) ) {
			foreach ( $d['attributes'] as $a ) {
				$this->attribute( $a );
			}
		}
		foreach ( $d['terms'] as $tax => $terms ) {
			if ( ! is_string( $tax ) || ! taxonomy_exists( $tax ) || ! is_array( $terms ) || 0 === strpos( $tax, 'pa_' ) || 'nav_menu' === $tax ) {
				/* translators: %s: taxonomy name. */
				$this->warn( sprintf( __( 'Taxonomy skipped: %s', 'candar-toolkit' ), is_string( $tax ) ? $tax : '?' ) );
				continue;
			}
			foreach ( $terms as $t ) {
				if ( is_array( $t ) ) {
					$this->term( $tax, $t );
				}
			}
		}
		if ( class_exists( FilterIndex::class ) && Catalog::active() && Definition::has( 'filters' ) ) {
			FilterIndex::bump();
		}
		return true;
	}

	/**
	 * Genel nitelik (WooCommerce) ve terimleri. Aynı kısa adlı nitelik yeniden kullanılır.
	 *
	 * @param array $a Nitelik.
	 */
	private function attribute( array $a ): void {
		$slug = isset( $a['slug'] ) && is_string( $a['slug'] ) ? wc_sanitize_taxonomy_name( $a['slug'] ) : '';
		if ( '' === $slug || strlen( $slug ) > 28 ) {
			$this->count( 'attribute', 'skipped' );
			return;
		}
		$tax = wc_attribute_taxonomy_name( $slug );
		if ( wc_attribute_taxonomy_id_by_name( $slug ) ) {
			$this->count( 'attribute', 'reused' );
		} else {
			$id = wc_create_attribute(
				array(
					'name'     => isset( $a['name'] ) ? Sanitize::line( $a['name'] ) : $slug,
					'slug'     => $slug,
					'type'     => 'select',
					'order_by' => isset( $a['order_by'] ) && in_array( $a['order_by'], array( 'menu_order', 'name', 'name_num', 'id' ), true ) ? $a['order_by'] : 'menu_order',
				)
			);
			if ( is_wp_error( $id ) ) {
				$this->warn( $id->get_error_message() );
				$this->count( 'attribute', 'skipped' );
				return;
			}
			$this->job['attrs'][] = $slug;
			$this->count( 'attribute', 'created' );
		}
		if ( ! taxonomy_exists( $tax ) ) {
			register_taxonomy( $tax, array( 'product' ), array( 'hierarchical' => false ) ); // WooCommerce sonraki istekte kendisi kaydeder.
		}
		foreach ( isset( $a['terms'] ) && is_array( $a['terms'] ) ? array_values( $a['terms'] ) : array() as $i => $t ) {
			if ( is_array( $t ) ) {
				$this->term( $tax, $t + array( 'order' => $i ) );
			}
		}
	}

	/**
	 * Tek terim. Sitede aynı kısa adlı terim varsa yeniden kullanılır, değiştirilmez, işaretlenmez.
	 *
	 * @param string $tax Taksonomi.
	 * @param array  $t   Terim.
	 */
	private function term( string $tax, array $t ): void {
		$slug = isset( $t['slug'] ) && is_string( $t['slug'] ) ? sanitize_title( $t['slug'] ) : '';
		if ( '' === $slug ) {
			$this->count( 'term', 'skipped' );
			return;
		}
		$ref    = '@term:' . $tax . ':' . $slug;
		$exists = get_term_by( 'slug', $slug, $tax );
		if ( $exists instanceof \WP_Term ) {
			$this->job['ids'][ $ref ] = (int) $exists->term_id;
			$this->count( 'term', 'reused' );
			return;
		}
		$parent = 0;
		if ( ! empty( $t['parent'] ) && is_string( $t['parent'] ) ) {
			$parent = isset( $this->job['ids'][ '@term:' . $tax . ':' . $t['parent'] ] ) ? (int) $this->job['ids'][ '@term:' . $tax . ':' . $t['parent'] ] : 0;
		}
		$r = wp_insert_term(
			isset( $t['name'] ) ? Sanitize::line( $t['name'] ) : $slug,
			$tax,
			array(
				'slug'        => $slug,
				'parent'      => $parent,
				'description' => isset( $t['description'] ) ? Sanitize::html( $t['description'] ) : '',
			)
		);
		if ( is_wp_error( $r ) ) {
			$this->warn( $r->get_error_message() . ' (' . $slug . ')' );
			$this->count( 'term', 'skipped' );
			return;
		}
		$id = (int) $r['term_id'];
		$this->mark( 'term', $id );
		$this->job['ids'][ $ref ] = $id;
		$this->count( 'term', 'created' );
		if ( isset( $t['order'] ) && is_numeric( $t['order'] ) ) {
			update_term_meta( $id, 'order', (int) $t['order'] );
		}
		if ( 'product_cat' === $tax && ! empty( $t['image'] ) && Refs::is_ref( $t['image'] ) ) {
			$img = $this->refs()->id( $t['image'] );
			if ( $img ) {
				update_term_meta( $id, 'thumbnail_id', $img );
			}
		}
		if ( 'product_cat' === $tax && class_exists( TermFields::class ) && Catalog::active() ) {
			$fields = TermFields::fields();
			$values = isset( $t['meta'] ) && is_array( $t['meta'] ) ? $t['meta'] : array();
			if ( ! empty( $t['filters'] ) && is_array( $t['filters'] ) && isset( $fields['filters'] ) ) {
				$values['filters'] = $t['filters'];
			}
			$refs = $this->refs();
			foreach ( $values as $k => $v ) {
				if ( ! is_string( $k ) || ! isset( $fields[ $k ] ) || 'note' === $fields[ $k ]['type'] ) {
					continue;
				}
				$value = Fields::sanitize( $fields[ $k ], $this->prepare( $fields[ $k ], $refs->value( $v ) ) );
				if ( 'filters' === $k ) {
					$value = array_values(
						array_filter(
							(array) $value,
							static function ( $row ) {
								return ! empty( $row['attribute'] );
							}
						)
					);
				}
				if ( ! Options::is_default( $fields[ $k ], $value ) ) {
					update_term_meta( $id, TermFields::META . $k, wp_slash( $value ) );
				}
			}
			$this->collect( $refs );
		}
	}

	/**
	 * Yazıları oluşturur (içerik ikinci geçişte). Aynı kısa adlı kayıt varsa WordPress yenisine -2 ekler.
	 *
	 * @return bool
	 */
	private function step_posts(): bool {
		$posts = $this->data()['posts'];
		$end   = min( count( $posts ), $this->job['cursor'] + self::BATCH['posts'] );
		for ( $i = $this->job['cursor']; $i < $end; $i++ ) {
			$this->create_post( $posts[ $i ] );
		}
		$this->job['cursor'] = $end;
		return $end >= count( $posts );
	}

	/**
	 * Demo türünden yazı türü ('' = izinsiz).
	 *
	 * @param mixed $type Tür.
	 */
	private static function post_type( $type ): string {
		if ( ! is_string( $type ) ) {
			return '';
		}
		if ( in_array( $type, array( 'page', 'post', 'wp_block' ), true ) ) {
			return $type;
		}
		if ( 'product' === $type ) {
			return post_type_exists( 'product' ) ? 'product' : '';
		}
		return isset( PostTypes::all()[ $type ] ) && post_type_exists( 'candar_' . $type ) ? 'candar_' . $type : '';
	}

	/**
	 * Tek yazı (boş içerikle).
	 *
	 * @param array $p Yazı.
	 */
	private function create_post( array $p ): void {
		$type = self::post_type( isset( $p['type'] ) ? $p['type'] : '' );
		$slug = isset( $p['slug'] ) && is_string( $p['slug'] ) ? sanitize_title( $p['slug'] ) : '';
		if ( '' === $type || '' === $slug ) {
			$this->count( 'post', 'skipped' );
			/* translators: %s: item type and slug. */
			$this->warn( sprintf( __( 'Item skipped: %s', 'candar-toolkit' ), ( isset( $p['type'] ) && is_string( $p['type'] ) ? $p['type'] : '?' ) . ' ' . $slug ) );
			return;
		}
		$ref = '@post:' . $p['type'] . ':' . $slug;
		if ( isset( $this->job['ids'][ $ref ] ) ) {
			return;
		}
		$parent = 0;
		if ( ! empty( $p['parent'] ) && is_string( $p['parent'] ) && isset( $this->job['ids'][ '@post:' . $p['type'] . ':' . $p['parent'] ] ) ) {
			$parent = (int) $this->job['ids'][ '@post:' . $p['type'] . ':' . $p['parent'] ];
		}
		$date = '';
		if ( ! empty( $p['date'] ) && is_string( $p['date'] ) && preg_match( '/^[+-]\d{1,4} (minute|hour|day|week|month)s?$/', $p['date'] ) ) {
			$date = gmdate( 'Y-m-d H:i:s', (int) strtotime( $p['date'] ) );
		}
		$args = array(
			'post_type'    => $type,
			'post_name'    => $slug,
			'post_title'   => isset( $p['title'] ) ? Sanitize::line( $p['title'] ) : $slug,
			'post_status'  => isset( $p['status'] ) && 'publish' === $p['status'] ? 'publish' : 'draft',
			'post_excerpt' => isset( $p['excerpt'] ) ? Sanitize::lines( $p['excerpt'] ) : '',
			'post_parent'  => $parent,
			'menu_order'   => isset( $p['order'] ) && is_numeric( $p['order'] ) ? (int) $p['order'] : 0,
			'post_content' => '',
			'post_author'  => get_current_user_id(),
		);
		if ( '' !== $date ) {
			$args['post_date_gmt'] = $date;
		}
		$id = wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $id ) ) {
			$this->warn( $id->get_error_message() . ' (' . $slug . ')' );
			$this->count( 'post', 'skipped' );
			return;
		}
		$this->mark( 'post', (int) $id );
		$this->job['ids'][ $ref ] = (int) $id;
		$this->count( 'wp_block' === $type ? 'pattern' : $p['type'], 'created' );
	}

	/**
	 * İkinci geçiş: içerik, öne çıkan görsel, terimler, alanlar, ürün verisi (adım başına 8).
	 *
	 * @return bool
	 */
	private function step_content(): bool {
		$posts = $this->data()['posts'];
		$end   = min( count( $posts ), $this->job['cursor'] + self::BATCH['content'] );
		for ( $i = $this->job['cursor']; $i < $end; $i++ ) {
			$this->fill_post( $posts[ $i ] );
		}
		$this->job['cursor'] = $end;
		return $end >= count( $posts );
	}

	/**
	 * Tek yazının içeriği.
	 *
	 * @param array $p Yazı.
	 */
	private function fill_post( array $p ): void {
		$slug = isset( $p['slug'] ) && is_string( $p['slug'] ) ? sanitize_title( $p['slug'] ) : '';
		$ref  = '@post:' . ( isset( $p['type'] ) && is_string( $p['type'] ) ? $p['type'] : '' ) . ':' . $slug;
		if ( ! isset( $this->job['ids'][ $ref ] ) ) {
			return;
		}
		$id   = (int) $this->job['ids'][ $ref ];
		$type = get_post_type( $id );
		$refs = $this->refs();
		if ( ! empty( $p['content'] ) && is_string( $p['content'] ) ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => $refs->blocks( $p['content'] ),
					)
				)
			);
		}
		if ( ! empty( $p['featured'] ) && Refs::is_ref( $p['featured'] ) ) {
			$img = $refs->id( $p['featured'] );
			if ( $img ) {
				set_post_thumbnail( $id, $img );
			}
		}
		if ( ! empty( $p['layout'] ) && is_string( $p['layout'] ) && preg_match( '/^[a-z0-9_-]{1,40}$/', $p['layout'] ) ) {
			update_post_meta( $id, '_candar_toolkit_layout', $p['layout'] );
		}
		foreach ( isset( $p['terms'] ) && is_array( $p['terms'] ) ? $p['terms'] : array() as $tax => $slugs ) {
			$this->set_terms( $id, (string) $tax, $slugs );
		}
		if ( 0 === strpos( (string) $type, 'candar_' ) && ! empty( $p['fields'] ) && is_array( $p['fields'] ) ) {
			$fields = PostTypes::fields( substr( $type, 7 ) );
			$this->save_fields( $id, $fields, $p['fields'], $refs );
		}
		if ( 'product' === $type ) {
			$this->product( $id, isset( $p['product'] ) && is_array( $p['product'] ) ? $p['product'] : array(), isset( $p['catalog'] ) && is_array( $p['catalog'] ) ? $p['catalog'] : array(), $refs );
		}
		$this->collect( $refs );
	}

	/**
	 * Terim bağları: yalnız var olan terimler (yeni terim oluşturulmaz).
	 *
	 * @param int    $id    Yazı.
	 * @param string $tax   Taksonomi.
	 * @param mixed  $slugs Kısa adlar.
	 */
	private function set_terms( int $id, string $tax, $slugs ): void {
		if ( ! taxonomy_exists( $tax ) || ! is_object_in_taxonomy( get_post_type( $id ), $tax ) ) {
			return;
		}
		$ids = array();
		foreach ( is_array( $slugs ) ? $slugs : array() as $s ) {
			$t = is_string( $s ) ? get_term_by( 'slug', sanitize_title( $s ), $tax ) : false;
			if ( $t instanceof \WP_Term ) {
				$ids[] = (int) $t->term_id;
			} elseif ( is_string( $s ) ) {
				/* translators: 1: taxonomy, 2: term slug. */
				$this->warn( sprintf( __( 'Term not found: %1$s %2$s', 'candar-toolkit' ), $tax, $s ) );
			}
		}
		if ( $ids ) {
			wp_set_object_terms( $id, $ids, $tax );
		}
	}

	/**
	 * Tanımdaki alanları yazar (varsayılana eşit değer yazılmaz).
	 *
	 * @param int   $id     Yazı.
	 * @param array $fields Alanlar.
	 * @param array $values Değerler.
	 * @param Refs  $refs   Çözücü.
	 */
	private function save_fields( int $id, array $fields, array $values, Refs $refs ): void {
		foreach ( $values as $k => $v ) {
			if ( ! is_string( $k ) || ! isset( $fields[ $k ] ) || 'note' === $fields[ $k ]['type'] ) {
				continue;
			}
			$value = Fields::sanitize( $fields[ $k ], $this->prepare( $fields[ $k ], $refs->value( $v ) ) );
			if ( Options::is_default( $fields[ $k ], $value ) ) {
				delete_post_meta( $id, PostTypes::META . $k );
			} else {
				update_post_meta( $id, PostTypes::META . $k, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Paketteki değeri alan temizleyicisine uygun hâle getirir: bölüm listesinde Göster varsayılan açık.
	 *
	 * @param array $field Alan.
	 * @param mixed $v     Değer.
	 * @return mixed
	 */
	private function prepare( array $field, $v ) {
		if ( 'sections' === $field['type'] && is_array( $v ) ) {
			foreach ( $v as $i => $row ) {
				if ( is_array( $row ) && ! array_key_exists( 'show', $row ) ) {
					$v[ $i ]['show'] = '1';
				}
			}
		}
		return $v;
	}

	/**
	 * Ürün verisi (yalnız basit ürün).
	 *
	 * @param int   $id      Ürün.
	 * @param array $d       WooCommerce verisi.
	 * @param array $catalog Toolkit ürün alanları.
	 * @param Refs  $refs    Çözücü.
	 */
	private function product( int $id, array $d, array $catalog, Refs $refs ): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		wp_set_object_terms( $id, 'simple', 'product_type' );
		$product = new \WC_Product_Simple( $id );
		if ( ! empty( $d['sku'] ) && is_string( $d['sku'] ) ) {
			try {
				$product->set_sku( Sanitize::line( $d['sku'] ) );
			} catch ( \WC_Data_Exception $e ) {
				/* translators: %s: product SKU. */
				$this->warn( sprintf( __( 'SKU already used: %s', 'candar-toolkit' ), $d['sku'] ) );
			}
		}
		foreach ( array( 'regular_price', 'sale_price' ) as $k ) {
			$v = isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? wc_format_decimal( (string) $d[ $k ] ) : '';
			$product->{'set_' . $k}( $v );
		}
		$product->set_featured( ! empty( $d['featured'] ) );
		if ( isset( $d['short_description'] ) && is_string( $d['short_description'] ) ) {
			$product->set_short_description( Sanitize::html( $refs->text( $d['short_description'] ) ) );
		}
		$product->set_gallery_image_ids( array_filter( array_map( 'intval', (array) $refs->value( isset( $d['gallery'] ) ? (array) $d['gallery'] : array() ) ) ) );
		$attrs = array();
		foreach ( isset( $d['attributes'] ) && is_array( $d['attributes'] ) ? array_values( $d['attributes'] ) : array() as $i => $a ) {
			$slug = is_array( $a ) && isset( $a['attribute'] ) && is_string( $a['attribute'] ) ? wc_sanitize_taxonomy_name( $a['attribute'] ) : '';
			$aid  = '' !== $slug ? wc_attribute_taxonomy_id_by_name( $slug ) : 0;
			if ( ! $aid ) {
				continue;
			}
			$tax  = wc_attribute_taxonomy_name( $slug );
			$opts = array();
			foreach ( isset( $a['values'] ) && is_array( $a['values'] ) ? $a['values'] : array() as $v ) {
				$t = is_string( $v ) ? get_term_by( 'slug', sanitize_title( $v ), $tax ) : false;
				if ( $t instanceof \WP_Term ) {
					$opts[] = (int) $t->term_id;
				}
			}
			$at = new \WC_Product_Attribute();
			$at->set_id( $aid );
			$at->set_name( $tax );
			$at->set_options( $opts );
			$at->set_position( $i );
			$at->set_visible( ! empty( $a['visible'] ) );
			$at->set_variation( false );
			$attrs[] = $at;
		}
		$product->set_attributes( $attrs );
		$status = isset( $d['stock_status'] ) && is_string( $d['stock_status'] ) ? $d['stock_status'] : 'instock';
		$valid  = function_exists( 'wc_get_product_stock_status_options' ) ? array_keys( wc_get_product_stock_status_options() ) : array( 'instock', 'outofstock', 'onbackorder' );
		$product->set_manage_stock( false );
		$product->set_stock_status( in_array( $status, $valid, true ) ? $status : 'instock' );
		$product->save();
		$product->set_upsell_ids( array_filter( array_map( 'intval', (array) $refs->value( isset( $d['upsells'] ) ? (array) $d['upsells'] : array() ) ) ) );
		$product->set_cross_sell_ids( array_filter( array_map( 'intval', (array) $refs->value( isset( $d['cross_sells'] ) ? (array) $d['cross_sells'] : array() ) ) ) );
		$product->save();
		if ( ! empty( $d['tags'] ) ) {
			$this->set_terms( $id, 'product_tag', $d['tags'] );
		}
		if ( Catalog::active() && $catalog ) {
			if ( isset( $catalog['currency'] ) ) {
				if ( is_string( $catalog['currency'] ) && array_key_exists( $catalog['currency'], Product::currencies() ) ) {
					update_post_meta( $id, ProductFields::META . 'currency', $catalog['currency'] );
				}
				unset( $catalog['currency'] );
			}
			$this->save_fields( $id, ProductFields::fields(), $catalog, $refs );
		}
		if ( Catalog::active() && Definition::has( 'filters' ) ) {
			FilterIndex::write( $id ); // Ürün ve nitelikleri hazır: filtre dizini satırı.
		}
		$this->count( 'product_data', 'created' );
	}

	/**
	 * Menüler. Konum doluysa menü oluşturulur ama konuma atanmaz.
	 *
	 * @return bool
	 */
	private function step_menus(): bool {
		$locations = get_registered_nav_menus();
		foreach ( $this->data()['menus'] as $menu ) {
			$name = isset( $menu['name'] ) ? Sanitize::line( $menu['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$base = $name;
			$n    = 2;
			while ( wp_get_nav_menu_object( $name ) && $n < 20 ) {
				$name = $base . ' ' . $n;
				++$n;
			}
			$menu_id = wp_create_nav_menu( $name );
			if ( is_wp_error( $menu_id ) ) {
				$this->warn( $menu_id->get_error_message() );
				continue;
			}
			$this->mark( 'term', (int) $menu_id );
			$this->job['menus'][] = (int) $menu_id;
			$this->count( 'menu', 'created' );
			$this->menu_items( (int) $menu_id, isset( $menu['items'] ) && is_array( $menu['items'] ) ? $menu['items'] : array(), 0, 0 );
			$loc = isset( $menu['location'] ) && is_string( $menu['location'] ) ? $menu['location'] : '';
			if ( '' === $loc || ! isset( $locations[ $loc ] ) ) {
				/* translators: %s: menu location. */
				$this->warn( sprintf( __( 'Menu location not found: %s', 'candar-toolkit' ), $loc ) );
				continue;
			}
			$current = get_nav_menu_locations();
			if ( ! empty( $current[ $loc ] ) && wp_get_nav_menu_object( $current[ $loc ] ) ) {
				/* translators: 1: menu name, 2: menu location. */
				$this->warn( sprintf( __( 'Menu "%1$s" was created but not assigned: the location "%2$s" already has a menu.', 'candar-toolkit' ), $name, $locations[ $loc ] ) );
				continue;
			}
			if ( ! array_key_exists( '@theme_mod:nav_menu_locations', $this->job['backup'] ) ) {
				$this->job['backup']['@theme_mod:nav_menu_locations'] = array( 'value' => get_theme_mod( 'nav_menu_locations', array() ) );
			}
			$current[ $loc ] = (int) $menu_id;
			set_theme_mod( 'nav_menu_locations', $current );
		}
		return true;
	}

	/**
	 * Menü öğeleri (iç içe, en çok 3 düzey).
	 *
	 * @param int   $menu_id Menü.
	 * @param array $items   Öğeler.
	 * @param int   $parent_item Üst öğe.
	 * @param int   $depth       Düzey.
	 */
	private function menu_items( int $menu_id, array $items, int $parent_item, int $depth ): void {
		if ( $depth > 2 ) {
			return;
		}
		$pos = 0;
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$args = array(
				'menu-item-title'     => isset( $it['title'] ) ? Sanitize::line( $it['title'] ) : '',
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => $parent_item,
				'menu-item-position'  => ++$pos,
			);
			$ref  = isset( $it['ref'] ) && is_string( $it['ref'] ) ? $it['ref'] : '';
			if ( '{{shop}}' === $ref && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
				$args += array(
					'menu-item-type'      => 'post_type',
					'menu-item-object'    => 'page',
					'menu-item-object-id' => wc_get_page_id( 'shop' ),
				);
			} elseif ( 0 === strpos( $ref, '@post:' ) && isset( $this->job['ids'][ $ref ] ) ) {
				$args += array(
					'menu-item-type'      => 'post_type',
					'menu-item-object'    => get_post_type( $this->job['ids'][ $ref ] ),
					'menu-item-object-id' => (int) $this->job['ids'][ $ref ],
				);
			} elseif ( 0 === strpos( $ref, '@term:' ) && isset( $this->job['ids'][ $ref ] ) ) {
				$parts = explode( ':', $ref );
				$args += array(
					'menu-item-type'      => 'taxonomy',
					'menu-item-object'    => $parts[1],
					'menu-item-object-id' => (int) $this->job['ids'][ $ref ],
				);
			} elseif ( ! empty( $it['url'] ) && is_string( $it['url'] ) && 0 === strpos( $it['url'], 'https://' ) ) {
				$args += array(
					'menu-item-type' => 'custom',
					'menu-item-url'  => esc_url_raw( $it['url'], array( 'https' ) ),
				);
			} else {
				/* translators: %s: menu item reference. */
				$this->warn( sprintf( __( 'Menu item skipped: %s', 'candar-toolkit' ), '' !== $ref ? $ref : $args['menu-item-title'] ) );
				continue;
			}
			$item = wp_update_nav_menu_item( $menu_id, 0, $args );
			if ( is_wp_error( $item ) ) {
				continue;
			}
			if ( ! empty( $it['children'] ) && is_array( $it['children'] ) ) {
				$this->menu_items( $menu_id, $it['children'], (int) $item, $depth + 1 );
			}
		}
	}

	/**
	 * Bileşenler: verilen alanların bileşenleri "Etkin olmayan bileşenler"e taşınır, paketteki blok bileşenleri eklenir.
	 *
	 * @return bool
	 */
	private function step_widgets(): bool {
		$widgets = $this->data()['widgets'];
		if ( ! $widgets ) {
			return true;
		}
		$this->backup( 'sidebars_widgets' );
		$this->backup( 'widget_block' );
		$sw     = get_option( 'sidebars_widgets', array() );
		$sw     = is_array( $sw ) ? $sw : array();
		$blocks = get_option( 'widget_block', array() );
		$blocks = is_array( $blocks ) ? $blocks : array();
		foreach ( $widgets as $area => $list ) {
			if ( ! is_string( $area ) || ! is_registered_sidebar( $area ) || ! is_array( $list ) ) {
				/* translators: %s: widget area id. */
				$this->warn( sprintf( __( 'Widget area not found: %s', 'candar-toolkit' ), is_string( $area ) ? $area : '?' ) );
				continue;
			}
			$sw['wp_inactive_widgets'] = array_merge( isset( $sw['wp_inactive_widgets'] ) ? (array) $sw['wp_inactive_widgets'] : array(), isset( $sw[ $area ] ) ? (array) $sw[ $area ] : array() );
			$sw[ $area ]               = array();
			$refs                      = $this->refs();
			foreach ( array_slice( $list, 0, 20 ) as $markup ) {
				if ( ! is_string( $markup ) || '' === trim( $markup ) ) {
					continue;
				}
				$n             = max( array_merge( array( 1 ), array_filter( array_keys( $blocks ), 'is_int' ) ) ) + 1;
				$blocks[ $n ]  = array( 'content' => $refs->blocks( $markup ) );
				$sw[ $area ][] = 'block-' . $n;
			}
			$this->collect( $refs );
		}
		update_option( 'widget_block', $blocks );
		$sw['array_version'] = 3;
		update_option( 'sidebars_widgets', $sw );
		return true;
	}

	/**
	 * Ayarlar: tema ekranları, Catalog, şirket bilgisi, izinli WooCommerce ayarları. Verilmeyen alan olduğu gibi kalır.
	 *
	 * @return bool
	 */
	private function step_settings(): bool {
		$s = $this->data()['settings'];
		Sources::flush();
		$def = Definition::get();
		foreach ( isset( $s['theme'] ) && is_array( $s['theme'] ) ? $s['theme'] : array() as $screen => $values ) {
			if ( ! is_string( $screen ) || ! $def || ! isset( $def['screens'][ $screen ] ) || ! is_array( $values ) ) {
				/* translators: %s: settings screen id. */
				$this->warn( sprintf( __( 'Settings screen not found: %s', 'candar-toolkit' ), is_string( $screen ) ? $screen : '?' ) );
				continue;
			}
			$this->screen_values( $screen, $values );
		}
		if ( ! empty( $s['catalog'] ) && is_array( $s['catalog'] ) ) {
			if ( $def && isset( $def['own_screens']['catalog'] ) ) {
				$this->screen_values( 'catalog', $s['catalog'] );
			} else {
				$this->warn( __( 'Catalog settings skipped (WooCommerce or the catalog feature is off).', 'candar-toolkit' ) );
			}
		}
		if ( ! empty( $s['company'] ) && is_array( $s['company'] ) ) {
			$this->company( $s['company'] );
		}
		if ( ! empty( $s['woocommerce'] ) && is_array( $s['woocommerce'] ) && function_exists( 'get_woocommerce_currencies' ) ) {
			$this->woocommerce( $s['woocommerce'] );
		}
		if ( ! empty( $s['legal'] ) && is_array( $s['legal'] ) ) {
			$this->screen_values( Legal::SCREEN, $s['legal'] );
		}
		if ( ! empty( $s['appearance'] ) && is_array( $s['appearance'] ) ) {
			$this->appearance( $s['appearance'] );
		}
		if ( ! empty( $s['legal_pages'] ) && is_array( $s['legal_pages'] ) ) {
			$this->legal_pages( $s['legal_pages'] );
		}
		return true;
	}

	/**
	 * Formlar (API §18.4 `forms`): etkin form eklentisinde (Fluent Forms, yoksa WPForms) oluşturulur; `@form:<key>` ref'i
	 * `fluentform:<id>` / `wpforms:<id>` olur. Form eklentisi yoksa atlanır (rapor: atlanan), bölüm formsuz görünür.
	 */
	private function step_forms(): bool {
		$plugin = self::form_plugin();
		foreach ( $this->data()['forms'] as $f ) {
			$key = isset( $f['key'] ) && is_string( $f['key'] ) && preg_match( '/^[a-z0-9-]{1,40}$/', $f['key'] ) ? $f['key'] : '';
			if ( '' === $key || isset( $this->job['ids'][ '@form:' . $key ] ) ) {
				continue;
			}
			if ( '' === $plugin ) {
				$this->count( 'form', 'skipped' );
				continue;
			}
			$title  = isset( $f['title'] ) && is_scalar( $f['title'] ) ? Sanitize::line( $f['title'] ) : '';
			$labels = array();
			foreach ( array( 'first_name', 'last_name', 'email', 'subject', 'message', 'submit', 'success' ) as $k ) {
				$labels[ $k ] = isset( $f['labels'][ $k ] ) && is_scalar( $f['labels'][ $k ] ) ? Sanitize::line( $f['labels'][ $k ] ) : '';
			}
			$id = 'fluentform' === $plugin ? $this->fluent_form( '' !== $title ? $title : 'Contact', $labels ) : $this->wpforms_form( '' !== $title ? $title : 'Contact', $labels );
			if ( ! $id ) {
				/* translators: %s: form plugin name. */
				$this->warn( sprintf( __( 'The contact form could not be created in %s.', 'candar-toolkit' ), 'fluentform' === $plugin ? 'Fluent Forms' : 'WPForms' ) );
				$this->count( 'form', 'skipped' );
				continue;
			}
			$this->job['ids'][ '@form:' . $key ] = $plugin . ':' . $id;
			$this->job['forms'][]                = array( $plugin, $id );
			$this->count( 'form', 'created' );
		}
		return true;
	}

	/**
	 * Etkin form eklentisi: fluentform | wpforms | ''.
	 */
	public static function form_plugin(): string {
		if ( class_exists( '\FluentForm\App\Services\Form\FormService' ) ) {
			return 'fluentform';
		}
		if ( function_exists( 'wpforms' ) && function_exists( 'wpforms_encode' ) ) {
			return 'wpforms';
		}
		return '';
	}

	/**
	 * Fluent Forms: eklentinin kendi "basit iletişim formu" şablonundan, etiketler demodan.
	 *
	 * @param string $title  Başlık.
	 * @param array  $labels Etiketler.
	 */
	private function fluent_form( string $title, array $labels ): int {
		try {
			$service = new \FluentForm\App\Services\Form\FormService();
			$form    = $service->store(
				array(
					'predefined' => 'basic_contact_form',
					'type'       => 'form',
				)
			);
			$fields  = json_decode( (string) $form->form_fields, true );
			if ( is_array( $fields ) && isset( $fields['fields'] ) && is_array( $fields['fields'] ) ) {
				foreach ( $fields['fields'] as &$field ) {
					$name = isset( $field['attributes']['name'] ) ? $field['attributes']['name'] : '';
					if ( 'names' === $name && isset( $field['fields'] ) ) {
						foreach ( array( 'first_name', 'last_name' ) as $part ) {
							if ( '' !== $labels[ $part ] && isset( $field['fields'][ $part ] ) ) {
								$field['fields'][ $part ]['settings']['label']         = $labels[ $part ];
								$field['fields'][ $part ]['attributes']['placeholder'] = $labels[ $part ];
							}
						}
					} elseif ( in_array( $name, array( 'email', 'subject', 'message' ), true ) && '' !== $labels[ $name ] ) {
						$field['settings']['label']         = $labels[ $name ];
						$field['attributes']['placeholder'] = $labels[ $name ];
					}
				}
				unset( $field );
				if ( '' !== $labels['submit'] && isset( $fields['submitButton']['settings']['button_ui'] ) ) {
					$fields['submitButton']['settings']['button_ui']['text'] = $labels['submit'];
				}
				$form->form_fields = wp_json_encode( $fields );
			}
			$form->title = $title;
			$form->save();
			if ( '' !== $labels['success'] && class_exists( '\FluentForm\App\Models\FormMeta' ) ) {
				$settings = \FluentForm\App\Models\FormMeta::retrieve( 'formSettings', (int) $form->id );
				if ( is_array( $settings ) && isset( $settings['confirmation'] ) ) {
					$settings['confirmation']['messageToShow'] = $labels['success'];
					\FluentForm\App\Models\FormMeta::persist( (int) $form->id, 'formSettings', $settings );
				}
			}
			return (int) $form->id;
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * WPForms: ad (ad + soyad), e-posta, konu, mesaj; yönetici e-postasına bildirim. Kayıt demo işaretli.
	 *
	 * @param string $title  Başlık.
	 * @param array  $labels Etiketler.
	 */
	private function wpforms_form( string $title, array $labels ): int {
		$name  = trim( $labels['first_name'] . ' / ' . $labels['last_name'], ' /' );
		$data  = array(
			'fields'   => array(
				'0' => array(
					'id'       => '0',
					'type'     => 'name',
					'label'    => '' !== $name ? $name : 'Name',
					'format'   => 'first-last',
					'required' => '1',
				),
				'1' => array(
					'id'       => '1',
					'type'     => 'email',
					'label'    => '' !== $labels['email'] ? $labels['email'] : 'Email',
					'required' => '1',
				),
				'2' => array(
					'id'    => '2',
					'type'  => 'text',
					'label' => '' !== $labels['subject'] ? $labels['subject'] : 'Subject',
				),
				'3' => array(
					'id'       => '3',
					'type'     => 'textarea',
					'label'    => '' !== $labels['message'] ? $labels['message'] : 'Message',
					'required' => '1',
				),
			),
			'field_id' => '4',
			'settings' => array(
				'form_title'          => $title,
				'form_desc'           => '',
				'submit_text'         => '' !== $labels['submit'] ? $labels['submit'] : 'Submit',
				'notification_enable' => '1',
				'notifications'       => array(
					'1' => array(
						'email'          => '{admin_email}',
						'subject'        => $title,
						'sender_name'    => get_bloginfo( 'name' ),
						'sender_address' => '{admin_email}',
						'replyto'        => '{field_id="1"}',
						'message'        => '{all_fields}',
					),
				),
				'confirmations'       => array(
					'1' => array(
						'type'           => 'message',
						'message'        => '' !== $labels['success'] ? $labels['success'] : 'Thank you.',
						'message_scroll' => '1',
					),
				),
			),
		);
		$forms = wpforms()->obj( 'form' );
		if ( ! $forms ) {
			return 0;
		}
		$id = $forms->add( $title, array( 'post_content' => wpforms_encode( $data ) ), array( 'builder' => true ) );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		$data['id'] = (int) $id;
		$forms->update( (int) $id, $data );
		$this->mark( 'post', (int) $id );
		return (int) $id;
	}

	/**
	 * Görünüm > Özelleştir ayarları (API §18.4 settings.appearance): yalnız etkin temanın Özelleştir'de kayıtlı
	 * theme_mod ayarları; değer ayarın kendi temizleyicisinden ve doğrulayıcısından geçer. Eski değer yedeklenir.
	 *
	 * @param array $values Ayar kimliği => değer.
	 */
	private function appearance( array $values ): void {
		$manager = Customizer::manager();
		$refs    = $this->refs();
		$n       = 0;
		foreach ( $values as $key => $raw ) {
			$setting = is_string( $key ) && $n < 50 ? $manager->get_setting( $key ) : null;
			if ( ! $setting || 'theme_mod' !== $setting->type || 'nav_menu_locations' === $setting->id_data()['base'] || ! is_scalar( $raw ) ) {
				/* translators: %s: Customizer setting id. */
				$this->warn( sprintf( __( 'Appearance setting skipped: %s', 'candar-toolkit' ), is_string( $key ) ? $key : '?' ) );
				continue;
			}
			$value = $setting->sanitize( wp_unslash( $refs->value( $raw ) ) );
			$valid = null === $value || is_wp_error( $value ) ? false : $setting->validate( $value );
			if ( true !== $valid ) {
				/* translators: %s: Customizer setting id. */
				$this->warn( sprintf( __( 'Appearance setting skipped: %s', 'candar-toolkit' ), $key ) );
				continue;
			}
			$name = '@theme_mod:' . $key;
			if ( ! array_key_exists( $name, $this->job['backup'] ) ) {
				$mods                         = get_theme_mods();
				$this->job['backup'][ $name ] = is_array( $mods ) && array_key_exists( $key, $mods ) ? array( 'value' => $mods[ $key ] ) : array( 'missing' => true );
			}
			set_theme_mod( $key, $value );
			$this->count( 'appearance', 'created' );
			++$n;
		}
		$this->collect( $refs );
	}

	/**
	 * Yasal sayfalar (API §18.4 settings.legal_pages): yalnız sitede henüz sayfası olmayan türler, Toolkit'in metniyle
	 * (Legal pages > Sayfaları oluştur ile aynı yazıcı) ve demo işaretli. Var olan yasal sayfaya dokunulmaz.
	 *
	 * @param array $kinds Türler (kvkk, cookies, privacy, imprint, disclaimer).
	 */
	private function legal_pages( array $kinds ): void {
		Options::flush(); // Şirket bilgisi bu adımda yazıldı.
		$todo = array();
		foreach ( $kinds as $kind ) {
			if ( ! is_string( $kind ) || ! in_array( $kind, Legal::KINDS, true ) ) {
				/* translators: %s: legal page type. */
				$this->warn( sprintf( __( 'Legal page skipped: %s', 'candar-toolkit' ), is_string( $kind ) ? $kind : '?' ) );
				continue;
			}
			if ( Writer::target( $kind ) ) {
				$this->count( 'legal_page', 'reused' );
				continue;
			}
			$todo[] = $kind;
		}
		if ( ! $todo ) {
			return;
		}
		$this->backup( Options::option_name( Legal::SCREEN ) );
		$r = Writer::create( array_values( array_unique( $todo ) ) );
		if ( is_wp_error( $r ) ) {
			$this->warn( $r->get_error_message() );
			return;
		}
		foreach ( array_unique( $todo ) as $kind ) {
			$id = Legal::page_id( $kind );
			if ( $id ) {
				$this->mark( 'post', $id );
				$this->count( 'legal_page', 'created' );
			}
		}
	}

	/**
	 * Bir ekranın verilen alanları (tanımdaki alanlar; değer alan türünün temizleyicisinden geçer).
	 *
	 * @param string $screen Ekran.
	 * @param array  $values Değerler.
	 */
	private function screen_values( string $screen, array $values ): void {
		$conf   = Definition::screen( $screen );
		$fields = $conf ? Definition::screen_fields( $conf ) : array();
		$refs   = $this->refs();
		$posted = array();
		foreach ( $values as $k => $v ) {
			if ( ! is_string( $k ) || ! isset( $fields[ $k ] ) || 'note' === $fields[ $k ]['type'] ) {
				/* translators: 1: screen id, 2: field key. */
				$this->warn( sprintf( __( 'Setting skipped: %1$s > %2$s', 'candar-toolkit' ), $screen, is_string( $k ) ? $k : '?' ) );
				continue;
			}
			$posted[ $k ] = $this->prepare( $fields[ $k ], $this->raw_form( $fields[ $k ], $refs->value( $v ) ) );
		}
		$this->collect( $refs );
		if ( ! $posted ) {
			return;
		}
		$this->backup( Options::option_name( $screen ) );
		Options::save( $screen, $posted, array_keys( $posted ) );
	}

	/**
	 * Onay kutularını form değerine çevirir (true > '1'); satırlarda da.
	 *
	 * @param array $field Alan.
	 * @param mixed $v     Değer.
	 * @return mixed
	 */
	private function raw_form( array $field, $v ) {
		if ( 'checkbox' === $field['type'] ) {
			return ! empty( $v ) && '0' !== $v ? '1' : '0';
		}
		if ( in_array( $field['type'], array( 'repeater', 'sections' ), true ) && is_array( $v ) ) {
			foreach ( $v as $i => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$sub = 'sections' === $field['type'] ? ( isset( $row['kind'], $field['kinds'][ $row['kind'] ] ) ? $field['kinds'][ $row['kind'] ]['fields'] : array() ) : $field['fields'];
				foreach ( $row as $k => $x ) {
					if ( 'show' === $k ) {
						$v[ $i ][ $k ] = ! empty( $x ) && '0' !== $x ? '1' : '0';
					} elseif ( isset( $sub[ $k ] ) && 'checkbox' === $sub[ $k ]['type'] ) {
						$v[ $i ][ $k ] = ! empty( $x ) && '0' !== $x ? '1' : '0';
					}
				}
			}
		}
		return $v;
	}

	/**
	 * Şirket bilgisi (Legal > Company).
	 *
	 * @param array $values Değerler.
	 */
	private function company( array $values ): void {
		$cur = get_option( 'candar_toolkit_company', array() );
		$cur = is_array( $cur ) ? $cur : array();
		$new = $cur;
		foreach ( $values as $k => $v ) {
			if ( ! in_array( $k, self::COMPANY, true ) || ! is_scalar( $v ) ) {
				/* translators: %s: company field key. */
				$this->warn( sprintf( __( 'Company field skipped: %s', 'candar-toolkit' ), is_string( $k ) ? $k : '?' ) );
				continue;
			}
			if ( in_array( $k, array( 'email', 'kvkk_email' ), true ) ) {
				$new[ $k ] = sanitize_email( (string) $v );
			} elseif ( 'website' === $k ) {
				$new[ $k ] = esc_url_raw( (string) $v, array( 'http', 'https' ) );
			} elseif ( 'address' === $k ) {
				$new[ $k ] = Sanitize::lines( $v );
			} else {
				$new[ $k ] = Sanitize::line( $v );
			}
		}
		if ( $new !== $cur ) {
			$this->backup( 'candar_toolkit_company' );
			update_option( 'candar_toolkit_company', $new );
		}
	}

	/**
	 * İzinli WooCommerce ayarları.
	 *
	 * @param array $values Değerler.
	 */
	private function woocommerce( array $values ): void {
		foreach ( $values as $k => $v ) {
			if ( ! in_array( $k, self::WC_OPTIONS, true ) || ! is_scalar( $v ) ) {
				continue;
			}
			if ( 'currency' === $k ) {
				$v = strtoupper( (string) $v );
				if ( ! array_key_exists( $v, get_woocommerce_currencies() ) ) {
					continue;
				}
			} elseif ( in_array( $k, array( 'price_thousand_sep', 'price_decimal_sep' ), true ) ) {
				$v = mb_substr( wp_strip_all_tags( (string) $v ), 0, 3 );
			} else {
				$v = min( 10, absint( $v ) );
			}
			$this->backup( 'woocommerce_' . $k );
			update_option( 'woocommerce_' . $k, $v );
		}
	}

	/**
	 * Ön sayfa, yazılar sayfası, sayfa başına yazı; WooCommerce'in mağaza sayfası yoksa paketteki.
	 *
	 * @return bool
	 */
	private function step_front(): bool {
		$f    = $this->data()['front'];
		$refs = $this->refs();
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $k ) {
			if ( ! empty( $f[ $k ] ) && Refs::is_ref( $f[ $k ] ) ) {
				$id = $refs->id( $f[ $k ] );
				if ( $id && 'page' === get_post_type( $id ) ) {
					$this->backup( $k );
					update_option( $k, $id );
				}
			}
		}
		if ( isset( $f['show_on_front'] ) && in_array( $f['show_on_front'], array( 'page', 'posts' ), true ) ) {
			$this->backup( 'show_on_front' );
			update_option( 'show_on_front', $f['show_on_front'] );
		}
		if ( isset( $f['posts_per_page'] ) && is_numeric( $f['posts_per_page'] ) ) {
			$this->backup( 'posts_per_page' );
			update_option( 'posts_per_page', max( 1, min( 100, (int) $f['posts_per_page'] ) ) );
		}
		if ( ! empty( $f['shop_page'] ) && Refs::is_ref( $f['shop_page'] ) && function_exists( 'wc_get_page_id' ) && ( wc_get_page_id( 'shop' ) <= 0 || 'page' !== get_post_type( wc_get_page_id( 'shop' ) ) ) ) {
			$id = $refs->id( $f['shop_page'] );
			if ( $id && 'page' === get_post_type( $id ) ) {
				$this->backup( 'woocommerce_shop_page_id' );
				update_option( 'woocommerce_shop_page_id', $id );
			}
		}
		$this->collect( $refs );
		return true;
	}

	/**
	 * Bitiş: kalıcı bağlantılar, kayıt, kanca.
	 *
	 * @return bool
	 */
	private function step_finish(): bool {
		if ( class_exists( \Candar\Toolkit\Catalog\Urls::class ) && Catalog::active() ) {
			\Candar\Toolkit\Catalog\Urls::reset();
		}
		flush_rewrite_rules( false );
		if ( Catalog::active() && Definition::has( 'filters' ) ) {
			FilterIndex::bump();
		}
		$report = array(
			'demo'     => $this->job['tag'],
			'language' => $this->job['language'],
			'counts'   => $this->job['counts'],
			'warnings' => $this->job['warnings'],
			'time'     => time(),
		);
		update_option(
			self::STATE,
			array(
				'tag'      => $this->job['tag'],
				'theme'    => $this->job['theme'],
				'version'  => $this->job['version'],
				'language' => $this->job['language'],
				'backup'   => $this->job['backup'],
				'attrs'    => $this->job['attrs'],
				'menus'    => $this->job['menus'],
				'forms'    => isset( $this->job['forms'] ) ? $this->job['forms'] : array(),
				'report'   => $report,
			),
			false
		);
		delete_option( self::JOB );
		delete_option( self::DATA );
		$this->job['step'] = count( self::STEPS );
		/**
		 * Demo içe aktarıldı.
		 *
		 * @param array $report Rapor.
		 */
		do_action( 'candar_toolkit/demo_imported', $report );
		return true;
	}

	/**
	 * İş bitmeden yeni iş başlatılamaz; yarım işi iptal eder (oluşturulanlar işaretli, "Kaldır" temizler).
	 */
	public static function cancel(): void {
		$job = self::job();
		if ( ! $job ) {
			return;
		}
		// Yarım iş: yedek ve oluşturulan nitelikler kayda geçer ki "Kaldır" geri alabilsin.
		update_option(
			self::STATE,
			array(
				'tag'      => $job['tag'],
				'theme'    => $job['theme'],
				'version'  => $job['version'],
				'language' => $job['language'],
				'backup'   => $job['backup'],
				'attrs'    => $job['attrs'],
				'menus'    => $job['menus'],
				'partial'  => true,
				'report'   => array(
					'demo'     => $job['tag'],
					'language' => $job['language'],
					'counts'   => $job['counts'],
					'warnings' => $job['warnings'],
					'time'     => time(),
				),
			),
			false
		);
		delete_option( self::JOB );
		delete_option( self::DATA );
		delete_transient( self::LOCK );
	}
}
