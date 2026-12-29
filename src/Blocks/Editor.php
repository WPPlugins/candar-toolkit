<?php
/**
 * Blok düzenleyici varlıkları: derlemesiz editor.js, düzenleyici stilleri ve blok tanımlarının JS'e aktarımı.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Blocks;

use Candar\Toolkit\Admin\Assets;
use Candar\Toolkit\Core\Icons;
use Candar\Toolkit\Core\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Düzenleyici.
 */
final class Editor {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Betik ve stilleri kaydeder (bloklar kaydedilirken).
	 */
	public static function register_script(): void {
		if ( wp_script_is( 'candar-toolkit-editor', 'registered' ) ) {
			return;
		}
		wp_register_script(
			'candar-toolkit-editor',
			CANDAR_TOOLKIT_URL . 'assets/editor/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch', 'wp-data', 'wp-compose' ),
			\Candar\Toolkit\Plugin::asset_ver( 'assets/editor/editor.js' ),
			true
		);
		wp_set_script_translations( 'candar-toolkit-editor', 'candar-toolkit' );
		// Tuval (iframe) içinde: önizleme işaretleri ve düğmeleri.
		wp_register_style( 'candar-toolkit-editor', CANDAR_TOOLKIT_URL . 'assets/editor/canvas.css', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/editor/canvas.css' ) );
	}

	/**
	 * Düzenleyici arayüzü (tuval dışı): yan panel denetimleri, pencere, simge listesi.
	 */
	public static function enqueue(): void {
		$blocks = Registry::all();
		if ( ! $blocks ) {
			return;
		}
		self::register_script();
		wp_enqueue_style( 'candar-toolkit-editor-ui', CANDAR_TOOLKIT_URL . 'assets/editor/editor.css', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/editor/editor.css' ) );
		wp_enqueue_style( 'candar-toolkit-icons', Assets::icon_stylesheet(), array(), CANDAR_TOOLKIT_VER );
		wp_enqueue_script( 'candar-toolkit-icon-list', CANDAR_TOOLKIT_URL . 'assets/admin/icons.js', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/icons.js' ), true );
		$data = array(
			'blocks' => array(),
			'icons'  => Icons::picker_list(),
		);
		foreach ( $blocks as $name => $block ) {
			$rows = array();
			foreach ( $block['sources'] as $key => $cb ) {
				$rows[ $key ] = \Candar\Toolkit\Core\Fields::normalize_rows( $block['fields'][ $key ], (array) call_user_func( $cb ) );
			}
			$data['blocks'][ $name ] = array(
				'title'       => $block['title'],
				'description' => $block['description'],
				'icon'        => $block['icon'],
				'keywords'    => $block['keywords'],
				'heading'     => $block['heading'],
				'inner'       => $block['inner'],
				'items'       => $block['items'],
				'fields'      => self::fields( $block['fields'] ),
				'sourceRows'  => (object) $rows,
			);
		}
		wp_add_inline_script( 'candar-toolkit-editor', 'window.candarToolkitEditor = ' . wp_json_encode( $data ) . ';', 'before' );
		wp_enqueue_script( 'candar-toolkit-editor' );
	}

	/**
	 * Alan tanımlarını JS'e uygun listeye çevirir (seçenekler çözülmüş).
	 *
	 * @param array $fields Alanlar.
	 */
	public static function fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $key => $field ) {
			$f = array(
				'key'          => $key,
				'type'         => $field['type'],
				'label'        => $field['label'],
				'desc'         => $field['desc'],
				'default'      => $field['default'],
				'placeholder'  => isset( $field['placeholder'] ) ? (string) $field['placeholder'] : '',
				'width'        => isset( $field['width'] ) ? (int) $field['width'] : 0,
				'showIf'       => isset( $field['show_if'] ) ? $field['show_if'] : null,
				'emptyDefault' => ! empty( $field['empty_default'] ),
			);
			foreach ( array( 'min', 'max', 'step', 'rows' ) as $k ) {
				if ( isset( $field[ $k ] ) ) {
					$f[ $k ] = $field[ $k ];
				}
			}
			if ( isset( $field['on_label'] ) ) {
				$f['onLabel'] = (string) $field['on_label'];
			}
			if ( in_array( $field['type'], array( 'select', 'radio', 'page' ), true ) ) {
				$f['multiple'] = ! empty( $field['multiple'] );
				$source        = isset( $field['options'] ) ? $field['options'] : array();
				if ( Sources::is_searchable( $source ) ) {
					$type         = get_post_type_object( Sources::post_type( $source ) );
					$f['search']  = $type ? ( $type->rest_base ? $type->rest_base : $type->name ) : '';
					$f['options'] = array();
				} else {
					$f['options'] = array();
					foreach ( Sources::options( $field ) as $v => $l ) {
						$f['options'][] = array( (string) $v, (string) $l );
					}
				}
			}
			if ( 'repeater' === $field['type'] ) {
				$f['fields']    = self::fields( $field['fields'] );
				$f['summary']   = $field['summary'];
				$f['collapsed'] = ! empty( $field['collapsed'] );
				$f['addLabel']  = ! empty( $field['add_label'] ) ? (string) $field['add_label'] : '';
				$f['max']       = (int) $field['max'];
			}
			$out[] = $f;
		}
		return $out;
	}
}
