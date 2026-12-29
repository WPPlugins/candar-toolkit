<?php
/**
 * "Layouts and defaults" ekranı: Sayfa düzenleri (sayfa + düzen eşlemesi, durum, Düzene döndür) ve Varsayılana döndür
 * (seçili tema ekranları; önce yedek, bir kez geri al). Ayrıca "Shared sections" ekranı. Standart §3.7, §4.3.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Blocks\Layouts;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Düzenler ve varsayılanlar.
 */
final class LayoutsPage {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 6 );
		add_action( 'admin_post_candar_toolkit_layouts', array( __CLASS__, 'save_layouts' ) );
		add_action( 'admin_post_candar_toolkit_reset', array( __CLASS__, 'reset' ) );
		add_action( 'admin_post_candar_toolkit_undo', array( __CLASS__, 'undo' ) );
	}

	/**
	 * Menü.
	 */
	public static function menu(): void {
		if ( ! Definition::get() ) {
			return;
		}
		if ( Definition::has( 'page_sections' ) ) {
			Menu::add_own( 'shared', __( 'Shared sections', 'candar-toolkit' ), 'edit_pages', array( __CLASS__, 'render_shared' ) );
		}
		Menu::add_own( 'layouts', __( 'Layouts and defaults', 'candar-toolkit' ), 'manage_options', array( __CLASS__, 'render' ) );
	}

	/**
	 * Düzen listesine girmeyen WooCommerce sayfaları.
	 */
	private static function excluded(): array {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		return array_filter( array_map( 'wc_get_page_id', array( 'shop', 'cart', 'checkout', 'myaccount' ) ) );
	}

	/**
	 * Düzen listesindeki sayfalar.
	 */
	public static function pages(): array {
		return get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 300, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Yönetim ekranı listesi.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'exclude'        => self::excluded(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- en çok 4 sayfa.
			)
		);
	}

	/**
	 * Sayfanın düzeni (kayıtlı ya da tahmin).
	 *
	 * @param \WP_Post $post Sayfa.
	 * @return array{0:string,1:bool} Düzen, kayıtlı mı.
	 */
	public static function layout_of( \WP_Post $post ): array {
		$saved = (string) get_post_meta( $post->ID, '_candar_toolkit_layout', true );
		if ( '' !== $saved && isset( Layouts::all()[ $saved ] ) ) {
			return array( $saved, true );
		}
		return array( Layouts::guess( PageSections::blocks( $post ) ), false );
	}

	/**
	 * Ekran.
	 */
	public static function render(): void {
		$backup = get_option( self::backup_name() );
		Template::view(
			'admin/layouts',
			array(
				'pages'   => self::pages(),
				'layouts' => Layouts::all(),
				'screens' => array_filter(
					Menu::theme_screens(),
					static function ( $s ) {
						return 'settings' === $s['type'];
					}
				),
				'backup'  => is_array( $backup ) ? $backup : null,
			)
		);
	}

	/**
	 * Düzen eşlemesini kaydeder; "Reset to layout" düğmesiyle o sayfayı düzene döndürür.
	 */
	public static function save_layouts(): void {
		Request::verify( 'candar_toolkit_layouts', 'manage_options' );
		$map     = Request::post_array( 'layout' );
		$layouts = Layouts::all();
		$reset   = absint( Request::value( 'reset_page', 'post' ) );
		foreach ( self::pages() as $post ) {
			if ( ! isset( $map[ $post->ID ] ) || ! is_scalar( $map[ $post->ID ] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $map[ $post->ID ] );
			if ( '' === $key ) {
				delete_post_meta( $post->ID, '_candar_toolkit_layout' );
			} elseif ( isset( $layouts[ $key ] ) && (string) get_post_meta( $post->ID, '_candar_toolkit_layout', true ) !== $key ) {
				update_post_meta( $post->ID, '_candar_toolkit_layout', $key );
			}
		}
		if ( $reset ) {
			$post = get_post( $reset );
			$key  = $post ? self::layout_of( $post )[0] : '';
			if ( $post && 'page' === $post->post_type && '' !== $key && current_user_can( 'edit_post', $post->ID ) ) {
				$current = PageSections::blocks( $post );
				$blocks  = Layouts::reset( $current, $key );
				if ( Layouts::serialize( $blocks ) !== Layouts::serialize( $current ) ) {
					PageSections::write( $post, $blocks );
				}
				/* translators: %s: page title. */
				Notices::flash( sprintf( __( '"%s" now follows its layout. The previous version is in the page revisions.', 'candar-toolkit' ), get_the_title( $post ) ) );
			}
		} else {
			Notices::flash( __( 'Settings saved.', 'candar-toolkit' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=candar-layouts#tab-layouts' ) );
		exit;
	}

	/**
	 * Yedek seçeneğinin adı.
	 */
	private static function backup_name(): string {
		$def = Definition::get();
		return 'candar_toolkit_' . ( $def ? $def['prefix'] : 'x' ) . '_backup';
	}

	/**
	 * Seçili tema ekranlarını varsayılana döndürür (önce yedek).
	 */
	public static function reset(): void {
		Request::verify( 'candar_toolkit_reset', 'manage_options' );
		$screens = array_keys( Menu::theme_screens() );
		$chosen  = array_values( array_intersect( array_map( 'sanitize_key', Request::values( 'screens', 'post' ) ), $screens ) );
		if ( $chosen ) {
			$backup = array(
				'time'    => time(),
				'options' => array(),
			);
			foreach ( $chosen as $id ) {
				$name                       = Options::option_name( $id );
				$backup['options'][ $name ] = get_option( $name, null );
			}
			update_option( self::backup_name(), $backup, false );
			foreach ( array_keys( $backup['options'] ) as $name ) {
				delete_option( $name );
			}
			Options::flush();
			/* translators: %d: number of screens. */
			Notices::flash( sprintf( _n( '%d screen was reset to the theme defaults.', '%d screens were reset to the theme defaults.', count( $chosen ), 'candar-toolkit' ), count( $chosen ) ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=candar-layouts#tab-reset' ) );
		exit;
	}

	/**
	 * Son varsayılana döndürmeyi geri alır (bir kez).
	 */
	public static function undo(): void {
		Request::verify( 'candar_toolkit_undo', 'manage_options' );
		$backup = get_option( self::backup_name() );
		if ( is_array( $backup ) && isset( $backup['options'] ) && is_array( $backup['options'] ) ) {
			foreach ( $backup['options'] as $name => $value ) {
				if ( 0 !== strpos( (string) $name, 'candar_toolkit_' ) ) {
					continue;
				}
				if ( null === $value ) {
					delete_option( $name );
				} else {
					update_option( $name, $value, true );
				}
			}
			delete_option( self::backup_name() );
			Notices::flash( __( 'The last reset was undone.', 'candar-toolkit' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=candar-layouts#tab-reset' ) );
		exit;
	}

	/**
	 * Ortak bölümler ekranı: senkronize desenler ve kullanıldıkları sayfalar.
	 */
	public static function render_shared(): void {
		$patterns = get_posts(
			array(
				'post_type'      => 'wp_block',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Yönetim ekranı listesi.
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$usage    = array();
		if ( $patterns ) {
			$posts = get_posts(
				array(
					'post_type'      => array( 'page', 'post', 'wp_block' ),
					'post_status'    => array( 'publish', 'private', 'draft' ),
					'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- İçerikte desen kullanımı taranır (yönetim).
					's'              => '"ref":',
				)
			);
			foreach ( $posts as $p ) {
				if ( preg_match_all( '/<!-- wp:block \{"ref":(\d+)/', $p->post_content, $m ) ) {
					foreach ( array_unique( $m[1] ) as $ref ) {
						$usage[ (int) $ref ][] = $p;
					}
				}
			}
		}
		Template::view(
			'admin/shared',
			array(
				'patterns' => $patterns,
				'usage'    => $usage,
			)
		);
	}
}
