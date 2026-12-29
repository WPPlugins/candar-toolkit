<?php
/**
 * Yazı tipleri ve yazım (API §19.2): WOFF2 yükleme, yüklenen ailelerin listesi, WordPress'in otomatik tipografisi.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Typography;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Fonts ekranı.
 */
final class Typography {

	/** Ekran kimliği. */
	const SCREEN = 'typography';

	/**
	 * Kancaları kaydeder (eklenti yüklenirken).
	 */
	public static function register(): void {
		Definition::add_common_screens( array( __CLASS__, 'screens' ) );
		if ( (bool) Options::stored( self::SCREEN, 'texturize_off', true ) ) {
			// Standart §5.7: karar ilk çağrıda verilir; başka eklenti önce çağırdıysa ikinci parametre yeniden karar verdirir.
			add_filter( 'run_wptexturize', '__return_false' );
			wptexturize( ' ', true );
		}
		add_filter( 'upload_mimes', array( __CLASS__, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_type' ), 10, 4 );
	}

	/**
	 * Yöneticiye WOFF2 yükleme izni.
	 *
	 * @param array $mimes Türler.
	 * @return array
	 */
	public static function mimes( $mimes ) {
		if ( is_array( $mimes ) && current_user_can( 'manage_options' ) ) {
			$mimes['woff2'] = 'font/woff2';
		}
		return $mimes;
	}

	/**
	 * WOFF2 türü dosyanın imzasından (wOF2); PHP'nin finfo'su türü çoğu zaman tanımaz.
	 *
	 * @param array  $data     Tür bilgisi.
	 * @param string $file     Geçici dosya.
	 * @param string $filename Dosya adı.
	 * @param mixed  $mimes    İzinli türler.
	 * @return array
	 */
	public static function check_type( $data, $file, $filename, $mimes ) {
		unset( $mimes );
		if ( ! is_string( $filename ) || 'woff2' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) || ! current_user_can( 'manage_options' ) ) {
			return $data;
		}
		$ok = false;
		if ( is_string( $file ) && is_readable( $file ) ) {
			$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Yüklenen geçici dosyanın ilk 4 baytı.
			if ( $fh ) {
				$ok = 'wOF2' === fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Aynı.
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Aynı.
			}
		}
		return $ok
			? array(
				'ext'             => 'woff2',
				'type'            => 'font/woff2',
				'proper_filename' => false,
			)
			: array(
				'ext'             => false,
				'type'            => false,
				'proper_filename' => false,
			);
	}

	/**
	 * Yüklenen aileler (API §9.1 candar_toolkit_fonts()).
	 */
	public static function fonts(): array {
		$out = array();
		foreach ( (array) Options::stored( self::SCREEN, 'fonts', array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['family'] ) || empty( $row['file'] ) ) {
				continue;
			}
			$url = wp_get_attachment_url( (int) $row['file'] );
			if ( ! $url || 'font/woff2' !== get_post_mime_type( (int) $row['file'] ) ) {
				continue;
			}
			$family = trim( preg_replace( '/[^\p{L}\p{N} _-]/u', '', (string) $row['family'] ) );
			$slug   = sanitize_title( $family );
			if ( '' === $family || '' === $slug ) {
				continue;
			}
			if ( ! isset( $out[ $slug ] ) ) {
				$out[ $slug ] = array(
					'family' => $family,
					'slug'   => $slug,
					'files'  => array(),
				);
			}
			$weight                  = isset( $row['weight'] ) && preg_match( '/^[1-9]00( [1-9]00)?$/', (string) $row['weight'] ) ? (string) $row['weight'] : '400';
			$out[ $slug ]['files'][] = array(
				'url'    => $url,
				'weight' => $weight,
				'style'  => isset( $row['style'] ) && 'italic' === $row['style'] ? 'italic' : 'normal',
			);
		}
		return array_values( $out );
	}

	/**
	 * Ekran (ortak; API §19.2).
	 */
	public static function screens(): array {
		$weights = array();
		foreach ( range( 100, 900, 100 ) as $w ) {
			$weights[ (string) $w ] = (string) $w;
		}
		$weights['100 900'] = __( 'Variable (100-900)', 'candar-toolkit' );
		return array(
			self::SCREEN => array(
				'title'      => __( 'Fonts', 'candar-toolkit' ),
				'intro'      => __( 'The fonts that come with the theme are chosen in Appearance > Customize > Fonts (Candar > Customize). Upload here only a font the theme does not have, as WOFF2 files; Candar themes add it to the same lists. Files stay on your server; no outside font service is used.', 'candar-toolkit' ),
				'capability' => 'manage_options',
				'sections'   => array(
					array(
						'title'  => __( 'Uploaded fonts', 'candar-toolkit' ),
						'tab'    => __( 'Fonts', 'candar-toolkit' ),
						'id'     => 'fonts',
						'desc'   => __( 'One row per file. Rows with the same family name make one font with several weights. Use fonts whose license allows web use.', 'candar-toolkit' ),
						'fields' => array(
							'fonts' => array(
								'type'      => 'repeater',
								'label'     => __( 'Font files', 'candar-toolkit' ),
								'add_label' => __( 'Add font file', 'candar-toolkit' ),
								'summary'   => array( 'family', 'weight' ),
								'max'       => 40,
								'fields'    => array(
									'family' => array(
										'type'  => 'text',
										'label' => __( 'Family name', 'candar-toolkit' ),
										'width' => 4,
									),
									'weight' => array(
										'type'    => 'select',
										'label'   => __( 'Weight', 'candar-toolkit' ),
										'options' => $weights,
										'default' => '400',
										'width'   => 3,
									),
									'style'  => array(
										'type'    => 'select',
										'label'   => __( 'Style', 'candar-toolkit' ),
										'options' => array(
											'normal' => __( 'Normal', 'candar-toolkit' ),
											'italic' => __( 'Italic', 'candar-toolkit' ),
										),
										'default' => 'normal',
										'width'   => 2,
									),
									'file'   => array(
										'type'  => 'file',
										'label' => __( 'WOFF2 file', 'candar-toolkit' ),
										'mime'  => array( 'font/woff2' ),
										'width' => 3,
									),
								),
							),
						),
					),
					array(
						'title'  => __( 'Typography', 'candar-toolkit' ),
						'tab'    => __( 'Typography', 'candar-toolkit' ),
						'id'     => 'typography',
						'fields' => array(
							'texturize_off' => array(
								'type'     => 'checkbox',
								'label'    => __( 'Automatic typography', 'candar-toolkit' ),
								'on_label' => __( 'Turn off WordPress automatic typography', 'candar-toolkit' ),
								'desc'     => __( 'Keeps characters as typed: WordPress no longer turns " - " into a dash, "..." into one character or straight quotes into curly quotes.', 'candar-toolkit' ),
								'default'  => true,
							),
						),
					),
				),
			),
		);
	}
}
