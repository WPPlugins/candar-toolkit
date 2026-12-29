<?php
/**
 * Ürün düzenleme ekranı: Ürün verileri'nde temanın sekmesi (standart alanlar + temanın bölümleri), Genel sekmesinde para birimi,
 * kayıt ve liste adı değişikliklerinin ürün metasına yayılması (API §8.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Admin\Assets;
use Candar\Toolkit\Content\PostTypes;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Ürün alanları.
 */
final class ProductFields {

	const META = '_candar_toolkit_';

	/**
	 * Bölümler (istek içi önbellek).
	 *
	 * @var array|null
	 */
	private static $sections = null;

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_action( 'candar_toolkit/list_renamed', array( __CLASS__, 'renamed' ), 10, 2 );
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'currency_field' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Standart alanların tanımı (yalnız temanın seçtikleri).
	 */
	private static function standard(): array {
		$def = Definition::get();
		$use = $def ? $def['product']['standard'] : array();
		$max = $def ? (int) $def['product']['card_features_max'] : 4;
		$all = array(
			'overview'     => array(
				'title'  => __( 'Overview', 'candar-toolkit' ),
				'id'     => 'ctk-overview',
				'fields' => array(
					'series'        => array(
						'type'  => 'text',
						'label' => __( 'Series line', 'candar-toolkit' ),
						'desc'  => __( 'The line above the product name, e.g. "PowerEdge R760 Series".', 'candar-toolkit' ),
					),
					'model_code'    => array(
						'type'  => 'text',
						'label' => __( 'Extra model code', 'candar-toolkit' ),
						'desc'  => __( 'A barebone or ordering code next to the model code. The model code itself is the SKU (Inventory tab).', 'candar-toolkit' ),
					),
					'card_features' => array(
						'type'      => 'repeater',
						'label'     => __( 'Card features', 'candar-toolkit' ),
						/* translators: %d: number of lines. */
						'desc'      => sprintf( __( 'Short lines on product cards; the first %d are shown. Empty = the visible attributes.', 'candar-toolkit' ), $max ),
						'add_label' => __( 'Add line', 'candar-toolkit' ),
						'compact'   => true,
						'max'       => 12,
						'fields'    => array(
							'icon' => array(
								'type'  => 'icon',
								'label' => __( 'Icon', 'candar-toolkit' ),
								'width' => 2,
							),
							'text' => array(
								'type'  => 'text',
								'label' => __( 'Text', 'candar-toolkit' ),
								'width' => 10,
							),
						),
					),
				),
			),
			'key_features' => array(
				'title'  => __( 'Key features', 'candar-toolkit' ),
				'id'     => 'ctk-key-features',
				'fields' => array(
					'key_features' => array(
						'type'      => 'repeater',
						'label'     => __( 'Key features', 'candar-toolkit' ),
						'desc'      => __( 'Names come from Candar > Catalog > Lists; you can also type a new one.', 'candar-toolkit' ),
						'add_label' => __( 'Add feature', 'candar-toolkit' ),
						'compact'   => true,
						'paste'     => true,
						'max'       => 40,
						'fields'    => array(
							'name'  => array(
								'type'           => 'select',
								'label'          => __( 'Feature', 'candar-toolkit' ),
								'options'        => 'list:feature_names',
								'allow_unlisted' => true,
								'width'          => 4,
							),
							'value' => array(
								'type'  => 'text',
								'label' => __( 'Value', 'candar-toolkit' ),
								'width' => 8,
							),
						),
					),
				),
			),
			'specs'        => array(
				'title'  => __( 'Specifications', 'candar-toolkit' ),
				'id'     => 'ctk-specs',
				'fields' => array(
					'specs' => array(
						'type'      => 'repeater',
						'label'     => __( 'Specifications', 'candar-toolkit' ),
						'desc'      => __( 'A new row takes the group of the row above. Paste: one row per line, "# Group" lines start a group, columns separated by a tab, " | " or ": ".', 'candar-toolkit' ),
						'add_label' => __( 'Add row', 'candar-toolkit' ),
						'compact'   => true,
						'paste'     => true,
						'carry'     => array( 'group' ),
						'fields'    => array(
							'group' => array(
								'type'           => 'select',
								'label'          => __( 'Group', 'candar-toolkit' ),
								'options'        => 'list:spec_groups',
								'allow_unlisted' => true,
								'width'          => 3,
							),
							'name'  => array(
								'type'  => 'text',
								'label' => __( 'Specification', 'candar-toolkit' ),
								'width' => 4,
							),
							'value' => array(
								'type'  => 'text',
								'label' => __( 'Value', 'candar-toolkit' ),
								'width' => 5,
							),
						),
					),
				),
			),
			'documents'    => array(
				'title'  => __( 'Documents', 'candar-toolkit' ),
				'id'     => 'ctk-documents',
				'fields' => array(
					'documents' => array(
						'type'      => 'repeater',
						'label'     => __( 'Documents', 'candar-toolkit' ),
						'desc'      => __( 'Data sheets, manuals, certificates. An empty title uses the file title.', 'candar-toolkit' ),
						'add_label' => __( 'Add document', 'candar-toolkit' ),
						'max'       => 30,
						'fields'    => array(
							'title' => array(
								'type'  => 'text',
								'label' => __( 'Title', 'candar-toolkit' ),
								'width' => 6,
							),
							'file'  => array(
								'type'  => 'file',
								'label' => __( 'File', 'candar-toolkit' ),
								'width' => 6,
							),
						),
					),
				),
			),
		);
		$out = array();
		foreach ( $all as $sec ) {
			$sec['fields'] = array_intersect_key( $sec['fields'], array_flip( $use ) );
			if ( $sec['fields'] ) {
				$out[] = $sec;
			}
		}
		return $out;
	}

	/**
	 * Tüm bölümler (standart + tema), alanları doğrulanmış.
	 */
	public static function sections(): array {
		if ( null !== self::$sections ) {
			return self::$sections;
		}
		$errors = array();
		$out    = array();
		foreach ( self::standard() as $sec ) {
			$out[] = array(
				'title'  => $sec['title'],
				'tab'    => '',
				'id'     => $sec['id'],
				'fields' => Fields::normalize_set( $sec['fields'], 'product.standard', 'screen', $errors ),
			);
		}
		$def            = Definition::get();
		self::$sections = array_merge( $out, $def ? $def['product']['sections'] : array() );
		return self::$sections;
	}

	/**
	 * Tüm alanlar.
	 */
	public static function fields(): array {
		$out = array();
		foreach ( self::sections() as $sec ) {
			$out += $sec['fields'];
		}
		return $out;
	}

	/**
	 * Alan değeri (kayıt yoksa varsayılan).
	 *
	 * @param int    $post_id Ürün.
	 * @param string $key     Alan.
	 * @return mixed
	 */
	public static function value( int $post_id, string $key ) {
		if ( 'currency' === $key ) {
			return (string) get_post_meta( $post_id, self::META . 'currency', true );
		}
		$fields = self::fields();
		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}
		return PostTypes::value( $post_id, $fields[ $key ], $key );
	}

	/**
	 * Ürün verileri sekmesi.
	 *
	 * @param array $tabs Sekmeler.
	 */
	public static function tab( $tabs ): array {
		if ( ! self::fields() ) {
			return (array) $tabs;
		}
		$def                    = Definition::get();
		$tabs['candar_toolkit'] = array(
			'label'    => $def ? $def['name'] : 'Candar',
			'target'   => 'candar_toolkit_product_data',
			'class'    => array(),
			'priority' => 15,
		);
		return (array) $tabs;
	}

	/**
	 * Sekmenin içi.
	 */
	public static function panel(): void {
		global $post;
		if ( ! $post instanceof \WP_Post || ! self::fields() ) {
			return;
		}
		echo '<div id="candar_toolkit_product_data" class="panel woocommerce_options_panel hidden"><div class="ctk-fields-box ctk-product-box">';
		wp_nonce_field( 'candar_toolkit_product_' . $post->ID, 'candar_toolkit_product_nonce' );
		PostTypes::render_sections( self::sections(), (int) $post->ID, 'ctk_meta' );
		echo '<input type="hidden" name="ctk_complete" value="1"></div></div>';
	}

	/**
	 * Genel sekmesinde fiyatın yanında para birimi.
	 */
	public static function currency_field(): void {
		global $post;
		$def = Definition::get();
		if ( ! $post instanceof \WP_Post || ! $def || ! in_array( 'currency', $def['product']['standard'], true ) ) {
			return;
		}
		$current = (string) get_post_meta( $post->ID, self::META . 'currency', true );
		$options = array(
			/* translators: %s: default currency code. */
			'' => sprintf( __( 'Default (%s)', 'candar-toolkit' ), (string) Catalog::opt( 'currency_default' ) ),
		) + Product::currencies();
		echo '<p class="form-field ctk-currency-field"><label for="candar_toolkit_currency">' . esc_html__( 'Currency', 'candar-toolkit' ) . '</label><select id="candar_toolkit_currency" name="candar_toolkit_currency">';
		foreach ( $options as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $current, $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Varlıklar (ürün düzenleme ekranında).
	 */
	public static function assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && 'product' === $screen->post_type && self::fields() ) {
			Assets::enqueue_fields();
		}
	}

	/**
	 * Kayıt.
	 *
	 * @param int $post_id Ürün.
	 */
	public static function save( $post_id ): void {
		$post_id = (int) $post_id;
		if ( ! Request::check( 'candar_toolkit_product_nonce', 'candar_toolkit_product_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$currency = Request::value( 'candar_toolkit_currency', 'post' );
		if ( array_key_exists( $currency, Product::currencies() ) ) {
			update_post_meta( $post_id, self::META . 'currency', $currency );
		} elseif ( '' === $currency ) {
			delete_post_meta( $post_id, self::META . 'currency' );
		}
		if ( '1' !== Request::value( 'ctk_complete', 'post' ) ) {
			return; // Form kesildi (max_input_vars): sekmedeki alanlara dokunulmaz.
		}
		PostTypes::save_fields( $post_id, self::fields(), Request::post_array( 'ctk_meta' ), array_map( 'sanitize_key', Request::values( 'ctk_present', 'post', 2000 ) ) );
		FilterIndex::dirty( $post_id );
	}

	/**
	 * Listede ad değişti: o listeye bağlı ürün alanlarındaki eski adlar yenisine çevrilir.
	 *
	 * @param string $list_key Liste.
	 * @param array  $map      Eski => yeni.
	 */
	public static function renamed( $list_key, $map ): void {
		global $wpdb;
		$source = 'list:' . $list_key;
		$keys   = array();
		foreach ( self::fields() as $key => $field ) {
			if ( self::uses( $field, $source ) ) {
				$keys[] = $key;
			}
		}
		if ( ! $keys || ! is_array( $map ) || ! $map ) {
			return;
		}
		$count    = 0;
		$products = 0;
		$fields   = self::fields();
		foreach ( $keys as $key ) {
			// Toplu ve bir kerelik: yönetici listede ad değiştirdiğinde çalışır; meta sorgusu WP_Query'den hızlı.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META . $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $ids as $id ) {
				$touched = false;
				$before  = $count;
				$value   = Options::rename_in_value( $fields[ $key ], Fields::normalize_value( $fields[ $key ], get_post_meta( (int) $id, self::META . $key, true ) ), $source, $map, $count, $touched );
				if ( $touched ) {
					update_post_meta( (int) $id, self::META . $key, wp_slash( $value ) );
					$products += $count > $before ? 1 : 0;
				}
			}
		}
		if ( $products ) {
			Notices::flash(
				sprintf(
					/* translators: %d: number of products. */
					_n( 'The new name was also written to %d product.', 'The new name was also written to %d products.', $products, 'candar-toolkit' ),
					$products
				)
			);
		}
	}

	/**
	 * Alan (ya da satır alanı) bu kaynağı kullanıyor mu?
	 *
	 * @param array  $field  Alan.
	 * @param string $source Kaynak.
	 */
	private static function uses( array $field, string $source ): bool {
		if ( isset( $field['options'] ) && $source === $field['options'] ) {
			return true;
		}
		foreach ( 'repeater' === $field['type'] ? $field['fields'] : array() as $sub ) {
			if ( self::uses( $sub, $source ) ) {
				return true;
			}
		}
		return false;
	}
}
