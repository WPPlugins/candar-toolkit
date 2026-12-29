<?php
/**
 * Kategori düzenleme ekranı (API §8.2): temanın product_category alanları ve Toolkit'in Filters sekmesi; terim metası.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Admin\Assets;
use Candar\Toolkit\Admin\FieldRenderer;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Kategori alanları.
 */
final class TermFields {

	const META = '_candar_toolkit_';

	/**
	 * Bölümler (istek içi).
	 *
	 * @var array|null
	 */
	private static $sections = null;

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'render' ), 20 );
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'add_note' ), 20 );
		add_action( 'edited_product_cat', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Filters sekmesinin alanı.
	 */
	private static function filters_field(): array {
		return array(
			'type'      => 'repeater',
			'label'     => __( 'Filter layout', 'candar-toolkit' ),
			'desc'      => __( 'Order = order in the filter panel (drag the rows). Empty = the parent category layout is used. Only values used by products of this category appear.', 'candar-toolkit' ),
			'add_label' => __( 'Add filter', 'candar-toolkit' ),
			'compact'   => true,
			'max'       => 40,
			'fields'    => array(
				'attribute' => array(
					'type'    => 'select',
					'label'   => __( 'Attribute', 'candar-toolkit' ),
					'options' => 'attribute',
					'width'   => 4,
				),
				'label'     => array(
					'type'  => 'text',
					'label' => __( 'Title (empty = attribute name)', 'candar-toolkit' ),
					'width' => 4,
				),
				'multi'     => array(
					'type'     => 'checkbox',
					'label'    => __( 'Several choices', 'candar-toolkit' ),
					'on_label' => __( 'Several choices', 'candar-toolkit' ),
					'default'  => true,
					'width'    => 2,
				),
				'open'      => array(
					'type'     => 'checkbox',
					'label'    => __( 'Open', 'candar-toolkit' ),
					'on_label' => __( 'Starts open', 'candar-toolkit' ),
					'width'    => 1,
				),
				'base'      => array(
					'type'     => 'checkbox',
					'label'    => __( 'Main filter', 'candar-toolkit' ),
					'on_label' => __( 'Main filter', 'candar-toolkit' ),
					'width'    => 1,
				),
			),
		);
	}

	/**
	 * Tüm bölümler: temanınkiler + Filters.
	 */
	public static function sections(): array {
		if ( null !== self::$sections ) {
			return self::$sections;
		}
		$def = Definition::get();
		$out = $def ? $def['product_category']['sections'] : array();
		if ( Definition::has( 'filters' ) ) {
			$errors = array();
			$out[]  = array(
				'title'  => __( 'Filters', 'candar-toolkit' ),
				'tab'    => '',
				'id'     => 'ctk-filters',
				'fields' => Fields::normalize_set( array( 'filters' => self::filters_field() ), 'product_category.filters', 'screen', $errors ),
			);
		}
		self::$sections = $out;
		return $out;
	}

	/**
	 * Alanlar.
	 */
	public static function fields(): array {
		$out = array();
		foreach ( self::sections() as $sec ) {
			$out += $sec['fields'];
		}
		return $out;
	}

	/**
	 * Değer (kayıt yoksa varsayılan).
	 *
	 * @param int    $term_id Terim.
	 * @param string $key     Alan.
	 * @return mixed
	 */
	public static function value( int $term_id, string $key ) {
		$fields = self::fields();
		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}
		if ( ! metadata_exists( 'term', $term_id, self::META . $key ) ) {
			return $fields[ $key ]['default'];
		}
		return Fields::normalize_value( $fields[ $key ], get_term_meta( $term_id, self::META . $key, true ) );
	}

	/**
	 * Kategorinin kendi filtre düzeni (nitelik seçilmiş satırlar).
	 *
	 * @param int $term_id Terim.
	 */
	public static function filters( int $term_id ): array {
		if ( ! Definition::has( 'filters' ) || ! metadata_exists( 'term', $term_id, self::META . 'filters' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) self::value( $term_id, 'filters' ) as $row ) {
			$attr = isset( $row['attribute'] ) ? sanitize_title( (string) $row['attribute'] ) : '';
			if ( '' === $attr || isset( $out[ $attr ] ) || ! taxonomy_exists( wc_attribute_taxonomy_name( $attr ) ) ) {
				continue; // Aynı nitelik ikinci kez gelmez.
			}
			$out[ $attr ] = array(
				'attribute' => $attr,
				'label'     => isset( $row['label'] ) ? trim( (string) $row['label'] ) : '',
				'multi'     => ! empty( $row['multi'] ),
				'open'      => ! empty( $row['open'] ),
				'base'      => ! empty( $row['base'] ),
			);
		}
		return array_values( $out );
	}

	/**
	 * Düzenleme formu: kutuyu bir tablo satırında çizer.
	 *
	 * @param \WP_Term $term Terim.
	 */
	public static function render( $term ): void {
		$sections = self::sections();
		if ( ! $sections || ! $term instanceof \WP_Term ) {
			return;
		}
		echo '<tr class="form-field ctk-term-row"><td colspan="2"><div class="ctk-fields-box ctk-term-box">';
		wp_nonce_field( 'candar_toolkit_term_' . $term->term_id, 'candar_toolkit_term_nonce' );
		$tabs = count( $sections ) > 1;
		if ( $tabs ) {
			echo '<nav class="nav-tab-wrapper ctk-tabs" role="tablist">';
			foreach ( $sections as $i => $sec ) {
				$id = '' !== $sec['id'] ? $sec['id'] : 't' . $i;
				echo '<a href="#tab-' . esc_attr( $id ) . '" class="nav-tab" role="tab" data-ctk-tab="' . esc_attr( $id ) . '">' . esc_html( '' !== $sec['tab'] ? $sec['tab'] : $sec['title'] ) . '</a>';
			}
			echo '</nav>';
		}
		foreach ( $sections as $i => $sec ) {
			$id = '' !== $sec['id'] ? $sec['id'] : 't' . $i;
			echo '<div class="ctk-panel"' . ( $tabs ? ' data-ctk-panel="' . esc_attr( $id ) . '" role="tabpanel"' : '' ) . '>';
			if ( ! $tabs && '' !== $sec['title'] ) {
				echo '<h2>' . esc_html( $sec['title'] ) . '</h2>';
			}
			if ( 'ctk-filters' === $id && $term->parent && ! metadata_exists( 'term', $term->term_id, self::META . 'filters' ) ) {
				echo '<p class="description">' . esc_html__( 'This category has no layout of its own; the nearest parent layout is used.', 'candar-toolkit' ) . '</p>';
			}
			echo '<div class="ctk-fields">';
			foreach ( $sec['fields'] as $key => $field ) {
				FieldRenderer::row( $key, $field, 'ctk_meta[' . $key . ']', self::value( (int) $term->term_id, $key ) );
			}
			echo '</div></div>';
		}
		echo '<input type="hidden" name="ctk_complete" value="1"></div></td></tr>';
	}

	/**
	 * Yeni kategori formu: alanlar kaydettikten sonra.
	 */
	public static function add_note(): void {
		if ( self::sections() ) {
			echo '<div class="form-field"><p class="description">' . esc_html__( 'More fields (category page and filters) appear after you add the category, on its edit screen.', 'candar-toolkit' ) . '</p></div>';
		}
	}

	/**
	 * Kayıt.
	 *
	 * @param int $term_id Terim.
	 */
	public static function save( $term_id ): void {
		$term_id = (int) $term_id;
		if ( ! Request::check( 'candar_toolkit_term_nonce', 'candar_toolkit_term_' . $term_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		if ( '1' !== Request::value( 'ctk_complete', 'post' ) ) {
			return;
		}
		$posted  = Request::post_array( 'ctk_meta' );
		$present = array_map( 'sanitize_key', Request::values( 'ctk_present', 'post', 2000 ) );
		$changed = false;
		foreach ( self::fields() as $k => $field ) {
			if ( 'note' === $field['type'] || ! in_array( $k, $present, true ) ) {
				continue;
			}
			$raw   = array_key_exists( $k, $posted ) ? $posted[ $k ] : ( 'checkbox' === $field['type'] ? '0' : ( in_array( $field['type'], Fields::ROW_TYPES, true ) || ! empty( $field['multiple'] ) ? array() : '' ) );
			$value = Fields::sanitize( $field, $raw );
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
			$exists = metadata_exists( 'term', $term_id, self::META . $k );
			if ( Options::is_default( $field, $value ) ) {
				if ( $exists ) {
					delete_term_meta( $term_id, self::META . $k );
					$changed = true;
				}
			} elseif ( ! $exists || Fields::normalize_value( $field, get_term_meta( $term_id, self::META . $k, true ) ) !== $value ) {
				update_term_meta( $term_id, self::META . $k, wp_slash( $value ) );
				$changed = true;
			}
		}
		if ( $changed ) {
			FilterIndex::bump(); // Filtre düzeni değişti: liste önbelleği tazelenir.
		}
	}

	/**
	 * Varlıklar.
	 */
	public static function assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'term' === $screen->base && 'product_cat' === $screen->taxonomy && self::sections() ) {
			Assets::enqueue_fields();
		}
	}
}
