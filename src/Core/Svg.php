<?php
/**
 * SVG temizleyici (Toolkit karar 18): izin listeli öğe ve öznitelikler; betik, dış adres, olay öznitelikleri atılır.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * SVG.
 */
final class Svg {

	/** İzinli öğeler (küçük harf). */
	const ELEMENTS = array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'title', 'desc', 'use', 'symbol', 'text', 'tspan', 'pattern' );

	/** İzinli öznitelikler (küçük harf, ad alanı öneki olmadan). */
	const ATTRIBUTES = array( 'id', 'class', 'd', 'fill', 'fill-rule', 'clip-rule', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'transform', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'points', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod', 'clip-path', 'mask', 'href', 'xmlns', 'version', 'preserveaspectratio', 'style', 'font-size', 'font-family', 'font-weight', 'text-anchor', 'dominant-baseline', 'patternunits', 'patterntransform', 'maskunits', 'clippathunits', 'color', 'display', 'visibility', 'role', 'aria-hidden', 'aria-label', 'focusable', 'xml:space' );

	/**
	 * Kancaları kaydeder: SVG yalnız yöneticiye, yüklenirken temizlenir.
	 */
	public static function register(): void {
		add_filter( 'upload_mimes', array( __CLASS__, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_type' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'prefilter' ) );
	}

	/**
	 * SVG türü yalnız manage_options'a.
	 *
	 * @param array $mimes Türler.
	 * @return array
	 */
	public static function mimes( $mimes ) {
		if ( is_array( $mimes ) && current_user_can( 'manage_options' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * Uzantı .svg ise tür; içerik prefilter'da doğrulanır.
	 *
	 * @param array  $data     Tür bilgisi.
	 * @param string $file     Geçici dosya.
	 * @param string $filename Dosya adı.
	 * @param mixed  $mimes    İzinli türler.
	 * @return array
	 */
	public static function check_type( $data, $file, $filename, $mimes ) {
		unset( $file, $mimes );
		if ( is_string( $filename ) && 'svg' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) && current_user_can( 'manage_options' ) ) {
			return array(
				'ext'             => 'svg',
				'type'            => 'image/svg+xml',
				'proper_filename' => false,
			);
		}
		return $data;
	}

	/**
	 * Yüklenen SVG temizlenir; temizlenemezse yükleme reddedilir.
	 *
	 * @param array $file Yükleme.
	 * @return array
	 */
	public static function prefilter( $file ) {
		if ( ! is_array( $file ) || empty( $file['name'] ) || 'svg' !== strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ) {
			return $file;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			$file['error'] = __( 'Only administrators can upload SVG files.', 'candar-toolkit' );
			return $file;
		}
		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$raw = '' !== $tmp && is_readable( $tmp ) && filesize( $tmp ) <= 512 * KB_IN_BYTES ? (string) file_get_contents( $tmp ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Yüklenen geçici yerel dosya.
		$svg = self::clean( $raw );
		if ( '' === $svg ) {
			$file['error'] = __( 'This SVG file could not be cleaned safely (larger than 512 KB, broken or with unsupported content).', 'candar-toolkit' );
			return $file;
		}
		file_put_contents( $tmp, $svg ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temizlenmiş içerik aynı geçici dosyaya (kod içermez).
		$file['size'] = strlen( $svg );
		return $file;
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API özellik adları (documentElement, localName...).

	/**
	 * Temizler; geçersizse ''.
	 *
	 * @param string $raw SVG metni.
	 */
	public static function clean( string $raw ): string {
		if ( '' === trim( $raw ) || ! class_exists( 'DOMDocument' ) || preg_match( '/<!(DOCTYPE|ENTITY)|<\?php|<\?=/i', $raw ) ) {
			return '';
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument();
		$ok   = $doc->loadXML( $raw, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok || ! $doc->documentElement || 'svg' !== strtolower( $doc->documentElement->localName ) ) {
			return '';
		}
		self::walk( $doc->documentElement );
		$out = $doc->saveXML( $doc->documentElement );
		return is_string( $out ) ? $out : '';
	}

	/**
	 * Öğeyi ve altını temizler.
	 *
	 * @param \DOMElement $el Öğe.
	 */
	private static function walk( \DOMElement $el ): void {
		$remove = array();
		foreach ( iterator_to_array( $el->attributes ) as $attr ) {
			$name  = strtolower( $attr->nodeName );
			$local = strtolower( $attr->localName );
			$value = trim( (string) $attr->nodeValue );
			if ( 0 === strpos( $name, 'xmlns' ) ) {
				continue; // Ad alanı bildirimleri.
			}
			if ( ! in_array( $local, self::ATTRIBUTES, true ) && 'xml:space' !== $name ) {
				$remove[] = $attr;
				continue;
			}
			if ( 'href' === $local && '#' !== substr( $value, 0, 1 ) ) {
				$remove[] = $attr; // Yalnız belge içi bağlantı.
				continue;
			}
			if ( preg_match( '/javascript:|data:|expression\s*\(|@import|url\s*\(\s*[\'"]?\s*(?!#)/i', $value ) ) {
				$remove[] = $attr;
			}
		}
		foreach ( $remove as $attr ) {
			$el->removeAttributeNode( $attr );
		}
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			if ( $child instanceof \DOMElement ) {
				if ( in_array( strtolower( $child->localName ), self::ELEMENTS, true ) ) {
					self::walk( $child );
				} else {
					$el->removeChild( $child );
				}
			} elseif ( ! $child instanceof \DOMText ) {
				$el->removeChild( $child ); // Yorum, işlem talimatı, CDATA.
			}
		}
	}
	// phpcs:enable
}
