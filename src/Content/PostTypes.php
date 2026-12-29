<?php
/**
 * İçerik türleri: tanımdaki her tür candar_<tür> olarak kaydedilir; alanlar sekmeli kutuda, değerler _candar_toolkit_<alan>
 * metasında (yalnız varsayılandan farklıysa). API §7.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Content;

use Candar\Toolkit\Admin\Assets;
use Candar\Toolkit\Admin\FieldRenderer;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * İçerik türleri.
 */
final class PostTypes {

	/** Meta öneki. */
	const META = '_candar_toolkit_';

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_types' ), 5 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Türler.
	 */
	public static function all(): array {
		$def = Definition::get();
		return $def ? $def['content_types'] : array();
	}

	/**
	 * Yazı türü adından tanım anahtarı ('' = Candar türü değil).
	 *
	 * @param string $post_type Yazı türü.
	 */
	public static function key_of( string $post_type ): string {
		if ( 0 !== strpos( $post_type, 'candar_' ) ) {
			return '';
		}
		$key = substr( $post_type, 7 );
		return isset( self::all()[ $key ] ) ? $key : '';
	}

	/**
	 * Türleri kaydeder.
	 */
	public static function register_types(): void {
		foreach ( self::all() as $key => $ct ) {
			$singular = (string) $ct['singular'];
			$plural   = (string) $ct['plural'];
			$public   = ! isset( $ct['public'] ) || ! empty( $ct['public'] );
			register_post_type(
				'candar_' . $key,
				array(
					'labels'              => array(
						'name'          => $plural,
						'singular_name' => $singular,
						'menu_name'     => $plural,
						'all_items'     => $plural,
						/* translators: %s: content type name (singular). */
						'add_new_item'  => sprintf( __( 'Add %s', 'candar-toolkit' ), $singular ),
						/* translators: %s: content type name (singular). */
						'edit_item'     => sprintf( __( 'Edit %s', 'candar-toolkit' ), $singular ),
					),
					'public'              => $public,
					'publicly_queryable'  => $public,
					'show_ui'             => true,
					'show_in_menu'        => true,
					'show_in_rest'        => ! isset( $ct['rest'] ) || ! empty( $ct['rest'] ),
					'has_archive'         => ! empty( $ct['archive'] ),
					'exclude_from_search' => isset( $ct['searchable'] ) ? empty( $ct['searchable'] ) : ! $public,
					'rewrite'             => $public ? array(
						'slug'       => ! empty( $ct['slug'] ) ? sanitize_title( $ct['slug'] ) : str_replace( '_', '-', $key ),
						'with_front' => false,
					) : false,
					'menu_icon'           => ! empty( $ct['icon'] ) && is_string( $ct['icon'] ) ? sanitize_html_class( $ct['icon'] ) : 'dashicons-admin-post',
					'supports'            => isset( $ct['supports'] ) && is_array( $ct['supports'] ) ? array_values( array_map( 'strval', $ct['supports'] ) ) : array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
				)
			);
		}
	}

	/**
	 * Türün alanları (anahtar => tanım).
	 *
	 * @param string $key Tür anahtarı.
	 */
	public static function fields( string $key ): array {
		$all = self::all();
		$out = array();
		foreach ( isset( $all[ $key ] ) ? $all[ $key ]['sections'] : array() as $sec ) {
			$out += $sec['fields'];
		}
		return $out;
	}

	/**
	 * Meta kutusu.
	 */
	public static function meta_boxes(): void {
		foreach ( self::all() as $key => $ct ) {
			if ( ! self::fields( $key ) ) {
				continue;
			}
			add_meta_box( 'candar_toolkit_fields', (string) $ct['singular'], array( __CLASS__, 'render' ), 'candar_' . $key, 'normal', 'high', array( 'key' => $key ) );
		}
	}

	/**
	 * Düzenleme ekranında alan varlıkları.
	 */
	public static function assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && '' !== self::key_of( (string) $screen->post_type ) ) {
			Assets::enqueue_fields();
		}
	}

	/**
	 * Değer (kayıt yoksa tanımdaki varsayılan).
	 *
	 * @param int    $post_id Yazı.
	 * @param array  $field   Alan.
	 * @param string $key     Anahtar.
	 * @return mixed
	 */
	public static function value( int $post_id, array $field, string $key ) {
		if ( ! metadata_exists( 'post', $post_id, self::META . $key ) ) {
			return $field['default'];
		}
		return Fields::normalize_value( $field, get_post_meta( $post_id, self::META . $key, true ) );
	}

	/**
	 * Kutunun içi: bölümler sekme olur (standart §3.3).
	 *
	 * @param \WP_Post $post Yazı.
	 * @param array    $box  Kutu.
	 */
	public static function render( $post, $box ): void {
		$key = $box['args']['key'];
		$all = self::all();
		wp_nonce_field( 'candar_toolkit_meta_' . $post->ID, 'candar_toolkit_meta_nonce' );
		echo '<div class="ctk-fields-box">';
		self::render_sections( $all[ $key ]['sections'], $post->ID, 'ctk_meta' );
		echo '<input type="hidden" name="ctk_complete" value="1"></div>';
	}

	/**
	 * Sekmeli bölümler (ürün sekmesi de kullanır).
	 *
	 * @param array  $sections Bölümler.
	 * @param int    $post_id  Yazı.
	 * @param string $base     Form adı tabanı.
	 */
	public static function render_sections( array $sections, int $post_id, string $base ): void {
		$tabs = count( $sections ) > 1;
		if ( $tabs ) {
			echo '<nav class="nav-tab-wrapper ctk-tabs" role="tablist">';
			foreach ( $sections as $i => $sec ) {
				$id = '' !== $sec['id'] ? $sec['id'] : 'm' . $i;
				echo '<a href="#tab-' . esc_attr( $id ) . '" class="nav-tab" role="tab" data-ctk-tab="' . esc_attr( $id ) . '">' . esc_html( '' !== $sec['tab'] ? $sec['tab'] : $sec['title'] ) . '</a>';
			}
			echo '</nav>';
		}
		foreach ( $sections as $i => $sec ) {
			$id = '' !== $sec['id'] ? $sec['id'] : 'm' . $i;
			echo '<div class="ctk-panel"' . ( $tabs ? ' data-ctk-panel="' . esc_attr( $id ) . '" role="tabpanel"' : '' ) . '><div class="ctk-fields">';
			foreach ( $sec['fields'] as $key => $field ) {
				FieldRenderer::row( $key, $field, $base . '[' . $key . ']', self::value( $post_id, $field, $key ) );
			}
			echo '</div></div>';
		}
	}

	/**
	 * Kayıt (yalnız formda çizilen alanlar; varsayılana eşitse meta silinir).
	 *
	 * @param int      $post_id Yazı.
	 * @param \WP_Post $post    Yazı.
	 */
	public static function save( $post_id, $post ): void {
		$key = $post instanceof \WP_Post ? self::key_of( $post->post_type ) : '';
		if ( '' === $key || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! Request::check( 'candar_toolkit_meta_nonce', 'candar_toolkit_meta_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( '1' !== Request::value( 'ctk_complete', 'post' ) ) {
			return; // Form kesildi (max_input_vars): hiçbir alana dokunulmaz.
		}
		self::save_fields( (int) $post_id, self::fields( $key ), Request::post_array( 'ctk_meta' ), array_map( 'sanitize_key', Request::values( 'ctk_present', 'post', 2000 ) ) );
	}

	/**
	 * Alanları metaya yazar.
	 *
	 * @param int   $post_id Yazı.
	 * @param array $fields  Alanlar.
	 * @param array $posted  Ham değerler.
	 * @param array $present Formda çizilen alanlar.
	 */
	public static function save_fields( int $post_id, array $fields, array $posted, array $present ): void {
		foreach ( $fields as $k => $field ) {
			if ( 'note' === $field['type'] || ! in_array( $k, $present, true ) ) {
				continue;
			}
			$raw   = array_key_exists( $k, $posted ) ? $posted[ $k ] : ( 'checkbox' === $field['type'] ? '0' : ( in_array( $field['type'], Fields::ROW_TYPES, true ) || ! empty( $field['multiple'] ) ? array() : '' ) );
			$value = Fields::sanitize( $field, $raw );
			if ( Options::is_default( $field, $value ) ) {
				delete_post_meta( $post_id, self::META . $k );
			} elseif ( ! metadata_exists( 'post', $post_id, self::META . $k ) || Fields::normalize_value( $field, get_post_meta( $post_id, self::META . $k, true ) ) !== $value ) {
				update_post_meta( $post_id, self::META . $k, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Tema için okuma: içerik türü alanı (yoksa varsayılan).
	 *
	 * @param \WP_Post|int|null $post Yazı.
	 * @param string            $key  Alan.
	 * @return mixed
	 */
	public static function meta( $post, string $key ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		if ( in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			if ( ! \Candar\Toolkit\Catalog\Catalog::active() ) {
				return null;
			}
			return \Candar\Toolkit\Catalog\ProductFields::value( $post->post_parent ? (int) $post->post_parent : (int) $post->ID, $key ); // Ürün alanı (API §8.1).
		}
		$type   = self::key_of( $post->post_type );
		$fields = '' !== $type ? self::fields( $type ) : array();
		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}
		return self::value( $post->ID, $fields[ $key ], $key );
	}
}
