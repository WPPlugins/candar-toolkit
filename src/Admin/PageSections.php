<?php
/**
 * Sayfa bölümleri: bir sayfanın bloklarını yönetim ekranında tek liste olarak düzenler (standart §3.6).
 * Tek kaynak sayfanın bloklarıdır; yalnız değişen öznitelik yazılır, değişiklik yoksa sayfa hiç yazılmaz,
 * yazmadan önce revizyon, md5 ile çakışma koruması. Ortak "Pages" ekranı ve temanın 'page' türü ekranları kullanır.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Blocks\Layouts;
use Candar\Toolkit\Blocks\Registry;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Sayfa bölümleri ekranı.
 */
final class PageSections {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 5 );
		add_action( 'admin_post_candar_toolkit_page_sections', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_candar_toolkit_create_page', array( __CLASS__, 'create_page' ) );
	}

	/**
	 * Ortak "Pages" ekranı.
	 */
	public static function menu(): void {
		if ( Definition::has( 'page_sections' ) ) {
			Menu::add_own( 'pages', __( 'Page contents', 'candar-toolkit' ), 'edit_pages', array( __CLASS__, 'render_common' ) );
		}
	}

	/**
	 * Tema ekranının sayfası ('front' ya da kısa ad); yoksa null.
	 *
	 * @param string $page 'front' ya da kısa ad.
	 */
	public static function resolve( string $page ): ?\WP_Post {
		if ( 'front' === $page ) {
			$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			$p  = $id ? get_post( $id ) : null;
		} else {
			$p = get_page_by_path( $page );
		}
		return $p instanceof \WP_Post && 'page' === $p->post_type && 'trash' !== $p->post_status ? $p : null;
	}

	/**
	 * Ortak ekran: üstten sayfa seçilir.
	 */
	public static function render_common(): void {
		$id   = absint( Request::value( 'page_id' ) );
		$post = $id ? get_post( $id ) : null;
		if ( $post && ( 'page' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) ) {
			$post = null; // Yalnız kullanıcının düzenleyebildiği sayfa açılır.
		}
		Template::view(
			'admin/page-sections',
			array(
				'title'   => __( 'Page contents', 'candar-toolkit' ),
				'screen'  => 'pages',
				'post'    => $post,
				'picker'  => true,
				'missing' => null,
			)
		);
	}

	/**
	 * Temanın 'page' türü ekranı.
	 *
	 * @param array $screen Ekran.
	 */
	public static function render_screen( array $screen ): void {
		$post = self::resolve( $screen['page'] );
		Template::view(
			'admin/page-sections',
			array(
				'title'   => $screen['title'],
				'screen'  => $screen['id'],
				'post'    => $post,
				'picker'  => false,
				'missing' => $post ? null : $screen,
				'intro'   => $screen['intro'],
				'guide'   => $screen['guide'],
			)
		);
	}

	/**
	 * Sayfanın üst düzey blokları (boşluk blokları atılmış).
	 *
	 * @param \WP_Post $post Sayfa.
	 */
	public static function blocks( \WP_Post $post ): array {
		return Layouts::without_whitespace( parse_blocks( $post->post_content ) );
	}

	/**
	 * Satır başlığındaki tür adı ve özet.
	 *
	 * @param array $b Blok.
	 * @return array{0:string,1:string}
	 */
	public static function describe( array $b ): array {
		$name = (string) $b['blockName'];
		$def  = Registry::get( $name );
		if ( $def ) {
			$values = Registry::values( $def, $b['attrs'] );
			foreach ( $def['fields'] as $k => $f ) {
				if ( 'text' === $f['type'] && is_string( $values[ $k ] ) && '' !== trim( $values[ $k ] ) ) {
					return array( $def['title'], $values[ $k ] );
				}
			}
			// Başlık alanı yok (ör. slider): ilk satırın ilk dolu metni ve öğe sayısı.
			foreach ( $def['fields'] as $k => $f ) {
				if ( 'repeater' !== $f['type'] || empty( $values[ $k ] ) || ! is_array( $values[ $k ] ) ) {
					continue;
				}
				$rows  = $values[ $k ];
				$first = '';
				foreach ( $f['fields'] as $sk => $sf ) {
					$row = reset( $rows );
					if ( in_array( $sf['type'], array( 'text', 'textarea' ), true ) && isset( $row[ $sk ] ) && is_string( $row[ $sk ] ) && '' !== trim( $row[ $sk ] ) ) {
						$first = wp_trim_words( wp_strip_all_tags( $row[ $sk ] ), 8 );
						break;
					}
				}
				/* translators: %d: number of items in the section (slides, cards...). */
				$count = sprintf( _n( '%d item', '%d items', count( $rows ), 'candar-toolkit' ), count( $rows ) );
				return array( $def['title'], '' !== $first ? $first . ' (' . $count . ')' : $count );
			}
			foreach ( $def['fields'] as $k => $f ) {
				if ( 'textarea' === $f['type'] && is_string( $values[ $k ] ) && '' !== trim( $values[ $k ] ) ) {
					return array( $def['title'], wp_trim_words( wp_strip_all_tags( $values[ $k ] ), 10 ) );
				}
			}
			return array( $def['title'], wp_trim_words( wp_strip_all_tags( render_block( $b ) ), 10 ) );
		}
		if ( 'core/block' === $name ) {
			$ref = isset( $b['attrs']['ref'] ) ? get_post( (int) $b['attrs']['ref'] ) : null;
			return array( __( 'Shared section', 'candar-toolkit' ), $ref ? $ref->post_title : '' );
		}
		if ( '' === $name ) {
			return array( __( 'Classic content', 'candar-toolkit' ), wp_trim_words( wp_strip_all_tags( $b['innerHTML'] ), 10 ) );
		}
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		return array( $type && $type->title ? $type->title : $name, wp_trim_words( wp_strip_all_tags( serialize_block( $b ) ), 10 ) );
	}

	/**
	 * Formdaki satırlardan yeni blok listesi; değişiklik yoksa null.
	 *
	 * @param array $original Özgün bloklar.
	 * @param array $rows     Ham satırlar.
	 */
	public static function build( array $original, array $rows ): ?array {
		$out     = array();
		$changed = false;
		$i       = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['kind'] ) || ! is_scalar( $row['kind'] ) ) {
				continue;
			}
			$ref  = isset( $row['ref'] ) && is_scalar( $row['ref'] ) && '' !== (string) $row['ref'] ? (int) $row['ref'] : -1;
			$kind = (string) $row['kind'];
			if ( $ref >= 0 && isset( $original[ $ref ] ) && (string) $original[ $ref ]['blockName'] === $kind ) {
				$block = $original[ $ref ];
				if ( $ref !== $i ) {
					$changed = true;
				}
			} else {
				$def = Registry::get( $kind );
				if ( ! $def ) {
					continue;
				}
				$block   = Layouts::from_spec( array( $kind ) );
				$changed = true;
			}
			$def = Registry::get( (string) $block['blockName'] );
			if ( $def ) {
				$attrs = self::apply( $def, $block['attrs'], isset( $row['a'] ) && is_array( $row['a'] ) ? $row['a'] : array(), $row );
				if ( $attrs !== $block['attrs'] ) {
					$block['attrs'] = $attrs;
					$changed        = true;
				}
			}
			$out[] = $block;
			++$i;
		}
		if ( count( $out ) !== count( $original ) ) {
			$changed = true;
		}
		return $changed ? $out : null;
	}

	/**
	 * Formdaki alan değerlerini bloğun özniteliklerine uygular (yalnız varsayılandan farklı olanlar kalır).
	 *
	 * @param array $def    Blok tanımı.
	 * @param array $attrs  Mevcut öznitelikler.
	 * @param array $posted Ham alan değerleri.
	 * @param array $row    Satır (show).
	 */
	private static function apply( array $def, array $attrs, array $posted, array $row ): array {
		foreach ( $def['fields'] as $key => $field ) {
			$raw   = array_key_exists( $key, $posted ) ? $posted[ $key ] : ( 'checkbox' === $field['type'] ? '0' : ( in_array( $field['type'], Fields::ROW_TYPES, true ) || ! empty( $field['multiple'] ) ? array() : '' ) );
			$value = Fields::sanitize( $field, $raw );
			$keep  = Options::is_default( $field, $value );
			if ( ! array_key_exists( $key, $attrs ) && isset( $def['sources'][ $key ] ) ) {
				// Varsayılan kaynaklı liste: kaynakla aynıysa kaynağa bağlı kalır (kopyalanmaz).
				$keep = Fields::normalize_rows( $field, (array) call_user_func( $def['sources'][ $key ] ) ) === $value;
			} elseif ( isset( $def['sources'][ $key ] ) ) {
				$keep = false;
			}
			if ( $keep ) {
				unset( $attrs[ $key ] );
			} elseif ( ! array_key_exists( $key, $attrs ) || Fields::normalize_value( $field, $attrs[ $key ] ) !== $value ) {
				$attrs[ $key ] = $value;
			}
		}
		$show = isset( $row['show'] ) ? $row['show'] : '0';
		$show = is_array( $show ) ? end( $show ) : $show;
		if ( '1' === (string) $show ) {
			unset( $attrs['hidden'] );
		} else {
			$attrs['hidden'] = true;
		}
		return $attrs;
	}

	/**
	 * Kayıt.
	 */
	public static function save(): void {
		if ( ! Request::is_post() ) {
			wp_die( esc_html__( 'This action requires a form submission.', 'candar-toolkit' ), '', array( 'response' => 405 ) );
		}
		Request::verify( 'candar_toolkit_page_sections', 'edit_pages' );
		$id   = absint( Request::value( 'page_id', 'post' ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'page' !== $post->post_type ) {
			wp_die( esc_html__( 'Unknown page.', 'candar-toolkit' ), '', array( 'response' => 400 ) );
		}
		Request::allow( current_user_can( 'edit_post', $id ) );
		$back = esc_url_raw( Request::value( 'back', 'post' ) );
		$back = $back && 0 === strpos( $back, admin_url() ) ? $back : admin_url( 'admin.php?page=candar-pages&page_id=' . $id );
		if ( '1' !== Request::value( 'ctk_complete', 'post' ) ) {
			Notices::flash( __( 'Nothing was saved: the form was cut off by the server (PHP max_input_vars). Ask your host to raise max_input_vars, or split long lists.', 'candar-toolkit' ), 'error' );
		} elseif ( Request::value( 'md5', 'post' ) !== md5( $post->post_content ) ) {
			Notices::flash( __( 'The sections were not saved: the page was changed somewhere else while this screen was open. The current version is shown below; make your changes again and save.', 'candar-toolkit' ), 'warning' );
		} else {
			$blocks = self::build( self::blocks( $post ), Request::post_array( 'ctk_rows' ) );
			if ( null === $blocks ) {
				Notices::flash( __( 'No changes to save.', 'candar-toolkit' ), 'info' );
			} else {
				self::write( $post, $blocks );
				Notices::flash( __( 'Page sections saved.', 'candar-toolkit' ) );
			}
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Sayfa içeriğini yazar (önce revizyon).
	 *
	 * @param \WP_Post $post   Sayfa.
	 * @param array    $blocks Bloklar.
	 */
	public static function write( \WP_Post $post, array $blocks ): void {
		if ( wp_revisions_enabled( $post ) ) {
			wp_save_post_revision( $post->ID );
		}
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => wp_slash( Layouts::serialize( $blocks ) ),
			)
		);
	}

	/**
	 * Ekranın sayfası yoksa düzeniyle oluşturur.
	 */
	public static function create_page(): void {
		Request::verify( 'candar_toolkit_create_page', 'publish_pages' );
		$screen = Definition::screen( sanitize_key( Request::value( 'screen', 'post' ) ) );
		if ( ! $screen || 'page' !== $screen['type'] ) {
			wp_die( esc_html__( 'Unknown screen.', 'candar-toolkit' ), '', array( 'response' => 400 ) );
		}
		$post = self::resolve( $screen['page'] );
		if ( ! $post ) {
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $screen['title'],
					'post_name'    => 'front' === $screen['page'] ? sanitize_title( $screen['title'] ) : $screen['page'],
					'post_content' => wp_slash( '' !== $screen['layout'] ? Layouts::content( $screen['layout'] ) : '' ),
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				if ( '' !== $screen['layout'] ) {
					update_post_meta( $id, '_candar_toolkit_layout', $screen['layout'] );
				}
				if ( 'front' === $screen['page'] && current_user_can( 'manage_options' ) ) {
					update_option( 'show_on_front', 'page' );
					update_option( 'page_on_front', $id );
				}
				Notices::flash( __( 'The page was created.', 'candar-toolkit' ) );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=candar-' . $screen['id'] ) );
		exit;
	}
}
