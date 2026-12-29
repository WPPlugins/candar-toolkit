<?php
/**
 * Rozetler: ürün etiketi > rozet (Catalog > Badges) ve renk / şekil CSS dosyası (API §9.6, §10.2).
 * CSS dosyası: uploads/candar-toolkit/<prefix>-dynamic.css (ayar kaydında yazılır); yazılamazsa aynı CSS wp_add_inline_style ile sayfaya eklenir.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Rozetler.
 */
final class Badges {

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_filter( 'block_editor_settings_all', array( __CLASS__, 'editor' ) );
	}

	/**
	 * Listedeki rozetler: etiket kısa adı => ad, renk, yazı, şekil, sıra.
	 */
	public static function definitions(): array {
		$out = array();
		foreach ( (array) Options::rows( 'badges' ) as $i => $row ) {
			$slug = isset( $row['tag'] ) ? sanitize_title( (string) $row['tag'] ) : '';
			if ( '' === $slug || isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = array(
				'name'  => isset( $row['name'] ) ? trim( (string) $row['name'] ) : '',
				'color' => isset( $row['color'] ) ? (string) $row['color'] : '',
				'text'  => isset( $row['text_color'] ) ? (string) $row['text_color'] : '',
				'shape' => isset( $row['shape'] ) && in_array( $row['shape'], Settings::SHAPES, true ) ? $row['shape'] : '',
				'order' => count( $out ),
			);
		}
		return $out;
	}

	/**
	 * Sınıf adı.
	 *
	 * @param string $slug Etiket kısa adı.
	 */
	public static function css_class( string $slug ): string {
		return 'ctk-badge--' . sanitize_html_class( $slug, 't' . substr( md5( $slug ), 0, 8 ) );
	}

	/**
	 * Ürünün rozetleri.
	 *
	 * @param mixed $product Ürün.
	 * @param int   $max     0 = kart ayarı, -1 = ürün sayfası ayarı, >0 = en çok.
	 */
	public static function of( $product, int $max = 0 ): array {
		$p = Product::get( $product );
		if ( ! $p || ! Definition::has( 'badges' ) ) {
			return array();
		}
		if ( 0 === $max ) {
			$max = (int) Catalog::opt( 'badge_card_max' );
		} elseif ( $max < 0 ) {
			$max = (int) Catalog::opt( 'badge_single_max' );
		}
		if ( $max < 1 ) {
			return array();
		}
		$defs  = self::definitions();
		$other = (bool) Catalog::opt( 'badge_other' );
		$id    = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
		$terms = get_the_terms( $id, 'product_tag' );
		$list  = array();
		$slugs = array();
		foreach ( $terms && ! is_wp_error( $terms ) ? $terms : array() as $t ) {
			$slugs[] = $t->slug;
			if ( isset( $defs[ $t->slug ] ) ) {
				$list[] = array(
					'slug'  => $t->slug,
					'name'  => '' !== $defs[ $t->slug ]['name'] ? $defs[ $t->slug ]['name'] : $t->name,
					'class' => self::css_class( $t->slug ),
					'order' => $defs[ $t->slug ]['order'],
				);
			} elseif ( $other ) {
				$list[] = array(
					'slug'  => $t->slug,
					'name'  => $t->name,
					'class' => 'ctk-badge--other',
					'order' => 10000,
				);
			}
		}
		if ( Catalog::opt( 'badge_sale' ) && $p->is_on_sale() ) {
			$name = Catalog::text( 'badge_sale_name' );
			$dup  = false;
			foreach ( $list as $b ) {
				$dup = $dup || 0 === strcasecmp( $b['name'], $name ) || 'sale' === $b['slug'];
			}
			if ( ! $dup ) {
				$list[] = array(
					'slug'  => 'sale',
					'name'  => $name,
					'class' => 'ctk-badge--sale',
					'order' => 9999,
				);
			}
		}
		usort(
			$list,
			static function ( $a, $b ) {
				return $a['order'] === $b['order'] ? strcmp( $a['name'], $b['name'] ) : $a['order'] - $b['order'];
			}
		);
		$out = array();
		foreach ( array_slice( $list, 0, $max ) as $b ) {
			unset( $b['order'] );
			$out[] = $b;
		}
		/**
		 * Rozet listesi.
		 *
		 * @param array       $out Rozetler.
		 * @param \WC_Product $p   Ürün.
		 */
		return (array) apply_filters( 'candar_toolkit/product_badges', $out, $p );
	}

	/**
	 * Rozet HTML'i.
	 *
	 * @param mixed $product Ürün.
	 * @param int   $max     En çok.
	 */
	public static function html( $product, int $max = 0 ): string {
		$out = '';
		foreach ( self::of( $product, $max ) as $b ) {
			$out .= '<span class="ctk-badge ' . esc_attr( $b['class'] ) . '">' . esc_html( $b['name'] ) . '</span>';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ CSS */

	/**
	 * Şeklin kuralları.
	 *
	 * @param string $shape Şekil.
	 */
	private static function shape_css( string $shape ): string {
		switch ( $shape ) {
			case 'square':
				return 'border-radius:0;clip-path:none;padding:0 .5em';
			case 'pill':
				return 'border-radius:999px;clip-path:none;padding:0 .7em';
			case 'cut':
				return 'border-radius:0;clip-path:polygon(5px 0,100% 0,100% calc(100% - 5px),calc(100% - 5px) 100%,0 100%,0 5px);padding:0 .6em';
			case 'arrow':
				return 'border-radius:3px 0 0 3px;clip-path:polygon(0 0,calc(100% - 7px) 0,100% 50%,calc(100% - 7px) 100%,0 100%);padding:0 1em 0 .5em';
			case 'flag':
				return 'border-radius:0;clip-path:polygon(0 0,100% 0,calc(100% - 6px) 50%,100% 100%,0 100%);padding:0 1em 0 .5em';
			default:
				return 'border-radius:4px;clip-path:none;padding:0 .5em';
		}
	}

	/**
	 * Rengi beyazla karıştırır.
	 *
	 * @param string $hex  Renk.
	 * @param float  $rate Oran.
	 */
	private static function lighten( string $hex, float $rate ): string {
		$hex = ltrim( (string) sanitize_hex_color( $hex ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#F1F5F9';
		}
		$c = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c[] = (int) round( hexdec( substr( $hex, $i, 2 ) ) * ( 1 - $rate ) + 255 * $rate );
		}
		return vsprintf( '#%02X%02X%02X', $c );
	}

	/**
	 * Bir seçicinin renk kuralları.
	 *
	 * @param string $sel   Seçici.
	 * @param string $bg    Zemin.
	 * @param string $fg    Yazı.
	 * @param string $style Stil.
	 * @param string $shape Şekil ('' = genel).
	 */
	private static function rule( string $sel, string $bg, string $fg, string $style, string $shape = '' ): string {
		$bg    = sanitize_hex_color( $bg ) ? $bg : '#334155';
		$fg    = sanitize_hex_color( $fg ) ? $fg : '#FFFFFF';
		$extra = '' !== $shape ? ';' . self::shape_css( $shape ) : '';
		if ( 'light' === $style ) {
			return $sel . '{background:' . self::lighten( $bg, 0.82 ) . ';color:' . $bg . $extra . "}\n";
		}
		if ( 'outline' === $style ) {
			return $sel . '{background:' . $bg . ';color:' . $bg . ';position:relative;isolation:isolate' . $extra . "}\n"
				. $sel . "::before{content:\"\";position:absolute;inset:1.5px;z-index:-1;background:#FFFFFF;border-radius:inherit;clip-path:inherit}\n";
		}
		return $sel . '{background:' . $bg . ';color:' . $fg . $extra . "}\n";
	}

	/**
	 * CSS metni.
	 */
	public static function css(): string {
		$style = (string) Catalog::opt( 'badge_style' );
		$css   = "/* Candar Toolkit: badges (Candar > Catalog > Badges). Generated, do not edit. */\n";
		$css  .= '.ctk-badge{display:inline-flex;align-items:center;' . self::shape_css( (string) Catalog::opt( 'badge_shape' ) ) . ';text-transform:' . ( Catalog::opt( 'badge_upper' ) ? 'uppercase' : 'none' ) . ';font-weight:' . ( Catalog::opt( 'badge_bold' ) ? '600' : '400' ) . "}\n";
		$css  .= self::rule( '.ctk-badge.ctk-badge--other', (string) Catalog::opt( 'badge_other_color' ), (string) Catalog::opt( 'badge_other_text' ), $style );
		$css  .= self::rule( '.ctk-badge.ctk-badge--sale', (string) Catalog::opt( 'badge_sale_color' ), (string) Catalog::opt( 'badge_sale_text' ), $style );
		foreach ( self::definitions() as $slug => $d ) {
			$css .= self::rule( '.ctk-badge.' . self::css_class( $slug ), $d['color'], $d['text'], $style, $d['shape'] );
		}
		return $css;
	}

	/**
	 * Dosya yolu ve adresi.
	 */
	private static function location(): ?array {
		$def = Definition::get();
		$up  = wp_upload_dir( null, false );
		if ( ! $def || ! empty( $up['error'] ) ) {
			return null;
		}
		$name = sanitize_file_name( $def['prefix'] . '-dynamic.css' );
		return array(
			'path' => trailingslashit( $up['basedir'] ) . 'candar-toolkit/' . $name,
			'url'  => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'candar-toolkit/' . $name ),
		);
	}

	/**
	 * Dosyayı yazar; durumu saklar.
	 */
	public static function write(): array {
		$css   = self::css();
		$state = array(
			'hash' => substr( md5( $css . CANDAR_TOOLKIT_VER ), 0, 10 ),
			'ver'  => CANDAR_TOOLKIT_VER,
			'file' => false,
		);
		$loc   = self::location();
		if ( $loc && wp_mkdir_p( dirname( $loc['path'] ) ) ) {
			global $wp_filesystem;
			if ( ! $wp_filesystem ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}
			$state['file'] = $wp_filesystem && $wp_filesystem->put_contents( $loc['path'], $css, FS_CHMOD_FILE );
		}
		update_option( 'candar_toolkit_dynamic_css', $state, true );
		return $state;
	}

	/**
	 * Durum (eksikse ya da sürüm değiştiyse yeniden yazar).
	 */
	private static function state(): array {
		static $state = null;
		if ( null !== $state ) {
			return $state;
		}
		$state = get_option( 'candar_toolkit_dynamic_css' );
		$loc   = self::location();
		if ( ! is_array( $state ) || empty( $state['ver'] ) || CANDAR_TOOLKIT_VER !== $state['ver'] || ( ! empty( $state['file'] ) && ( ! $loc || ! file_exists( $loc['path'] ) ) ) ) {
			$state = self::write();
		}
		return $state;
	}

	/**
	 * Ön yüzde yükler: kayıtta yazılan dosya; yazılamadıysa aynı CSS sayfaya eklenir (wp_add_inline_style).
	 */
	public static function enqueue(): void {
		$state = self::state();
		$loc   = self::location();
		if ( ! empty( $state['file'] ) && $loc ) {
			wp_enqueue_style( 'candar-toolkit-dynamic', $loc['url'], array(), $state['hash'] );
			return;
		}
		wp_register_style( 'candar-toolkit-dynamic', false, array(), $state['hash'] );
		wp_enqueue_style( 'candar-toolkit-dynamic' );
		wp_add_inline_style( 'candar-toolkit-dynamic', self::css() );
	}

	/**
	 * Blok düzenleyici önizlemesinde de aynı stiller.
	 *
	 * @param array $settings Ayarlar.
	 */
	public static function editor( $settings ): array {
		$settings             = (array) $settings;
		$settings['styles'][] = array( 'css' => self::css() );
		return $settings;
	}
}
