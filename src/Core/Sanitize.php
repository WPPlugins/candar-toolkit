<?php
/**
 * Ortak metin temizliği. "%94" gibi yüzde ifadeleri korunur (sanitize_text_field %xx dizilerini siler; Store 2'de
 * "Platinum (%94)" > "Platinum ()" hatası çıktı).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Metin temizleyiciler.
 */
final class Sanitize {

	/**
	 * Yüzde ifadesini geçici işaretle korur.
	 *
	 * @param string $text Metin.
	 */
	private static function protect( string $text ): string {
		return preg_replace( '/%([0-9a-fA-F]{2})/', "\x01pct\x02$1", $text );
	}

	/**
	 * Geçici işareti geri çevirir.
	 *
	 * @param string $text Metin.
	 */
	private static function restore( string $text ): string {
		return str_replace( "\x01pct\x02", '%', $text );
	}

	/**
	 * Tek satır düz metin.
	 *
	 * @param mixed $value Değer.
	 */
	public static function line( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return self::restore( sanitize_text_field( self::protect( (string) $value ) ) );
	}

	/**
	 * Çok satırlı düz metin; satır sonu "\n".
	 *
	 * @param mixed $value Değer.
	 */
	public static function lines( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		return self::restore( sanitize_textarea_field( self::protect( $text ) ) );
	}

	/**
	 * Sınırlı HTML (yazı içeriği kuralları).
	 *
	 * @param mixed $value Değer.
	 */
	public static function html( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( wp_kses_post( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) ) );
	}

	/**
	 * Adres alanı: tam adres (http, https, mailto, tel), site içi yol (/server/), sorgu (?a=b), çapa (#x) ya da kısa ad (contact).
	 *
	 * @param mixed $value Değer.
	 */
	public static function link( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $value ) ) {
			return esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
		}
		if ( 0 === strpos( $value, '//' ) ) {
			return '';
		}
		// Yol, sorgu, çapa ya da kısa ad: boşluk, tırnak ve köşeli ayraç atılır.
		return (string) preg_replace( '/[\s"\'<>\\\\`]+/u', '', $value );
	}
}
