<?php
/**
 * Candar > Icons (API §19.3): kendi simgeleriniz (Font Awesome seçimi ya da PNG / WebP / SVG), anahtar custom-<key>.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Simgeler ekranı.
 */
final class IconsScreen {

	/** Ekran kimliği. */
	const SCREEN = 'icons';

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		Definition::add_common_screens( array( __CLASS__, 'screens' ) );
		Svg::register();
		add_action( 'candar_toolkit/settings_saved', array( __CLASS__, 'saved' ), 10, 2 );
	}

	/**
	 * Anahtarı boş satırlara kalıcı anahtar verir (etiketten; sonra değişmez).
	 *
	 * @param string $screen Ekran.
	 * @param array  $saved  Kaydedilen değerler.
	 */
	public static function saved( $screen, $saved ): void {
		if ( self::SCREEN !== $screen || ! is_array( $saved ) || empty( $saved['icons'] ) || ! is_array( $saved['icons'] ) ) {
			return;
		}
		$used    = array();
		$changed = false;
		foreach ( $saved['icons'] as $i => $row ) {
			$key = isset( $row['key'] ) ? sanitize_title( (string) $row['key'] ) : '';
			if ( '' === $key ) {
				$key     = sanitize_title( remove_accents( isset( $row['label'] ) ? (string) $row['label'] : '' ) );
				$key     = '' !== $key ? $key : 'icon-' . ( $i + 1 );
				$changed = true;
			}
			$base = $key;
			$n    = 2;
			while ( in_array( $key, $used, true ) ) {
				$key     = $base . '-' . ( $n++ );
				$changed = true;
			}
			$used[]                      = $key;
			$saved['icons'][ $i ]['key'] = substr( $key, 0, 50 );
		}
		if ( $changed ) {
			update_option( Options::option_name( self::SCREEN ), $saved, true );
			Options::flush();
		}
	}

	/**
	 * Simgeler: custom-<key> => array( label, class, image ).
	 */
	public static function icons(): array {
		$out = array();
		foreach ( (array) Options::stored( self::SCREEN, 'icons', array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['key'] ) ) {
				continue;
			}
			$out[ 'custom-' . sanitize_title( (string) $row['key'] ) ] = array(
				'label' => isset( $row['label'] ) ? (string) $row['label'] : (string) $row['key'],
				'class' => isset( $row['class'] ) ? Icons::sanitize( $row['class'] ) : '',
				'image' => isset( $row['image'] ) ? (int) $row['image'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Ekran (ortak; API §19.3).
	 */
	public static function screens(): array {
		return array(
			self::SCREEN => array(
				'title'      => __( 'Icons', 'candar-toolkit' ),
				'intro'      => __( 'Your own icons: pick a Font Awesome icon or upload a small PNG, WebP or SVG image. They come first in every icon picker. SVG files are cleaned when uploaded (scripts and outside links are removed).', 'candar-toolkit' ),
				'capability' => 'manage_options',
				'sections'   => array(
					array(
						'title'  => __( 'My icons', 'candar-toolkit' ),
						'fields' => array(
							'icons' => array(
								'type'      => 'repeater',
								'label'     => __( 'My icons', 'candar-toolkit' ),
								'add_label' => __( 'Add icon', 'candar-toolkit' ),
								'summary'   => array( 'label', 'key' ),
								'max'       => 100,
								'fields'    => array(
									'label' => array(
										'type'  => 'text',
										'label' => __( 'Name', 'candar-toolkit' ),
										'width' => 4,
									),
									'key'   => array(
										'type'        => 'text',
										'label'       => __( 'Key', 'candar-toolkit' ),
										'desc'        => __( 'Filled in from the name when saved. Places that use the icon keep working as long as the key stays the same.', 'candar-toolkit' ),
										'placeholder' => __( 'From the name', 'candar-toolkit' ),
										'width'       => 4,
									),
									'class' => array(
										'type'  => 'icon',
										'label' => __( 'Font Awesome icon', 'candar-toolkit' ),
										'width' => 4,
									),
									'image' => array(
										'type'  => 'file',
										'label' => __( 'Or an image (PNG, WebP, SVG)', 'candar-toolkit' ),
										'mime'  => array( 'image/png', 'image/webp', 'image/svg+xml' ),
										'width' => 6,
									),
								),
							),
						),
					),
				),
			),
		);
	}
}
