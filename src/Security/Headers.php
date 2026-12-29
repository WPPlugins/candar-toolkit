<?php
/**
 * Güvenlik başlıkları, HSTS ve CSP (API §19.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

use Candar\Toolkit\Legal\Cookie;

defined( 'ABSPATH' ) || exit;

/**
 * Başlıklar.
 */
final class Headers {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'send_headers', array( __CLASS__, 'front' ) );
		add_action( 'login_init', array( __CLASS__, 'basic' ) );
		add_action( 'init', array( __CLASS__, 'emoji' ) );
	}

	/**
	 * Ön yüz başlıkları.
	 */
	public static function front(): void {
		if ( headers_sent() ) {
			return;
		}
		self::basic();
		$mode = Security::opt( 'csp' );
		if ( in_array( $mode, array( 'report', 'on' ), true ) && ! is_user_logged_in() && ! is_admin() ) {
			header( ( 'report' === $mode ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy' ) . ': ' . self::csp() );
		}
	}

	/**
	 * Temel başlıklar ve HSTS (giriş sayfasında da).
	 */
	public static function basic(): void {
		if ( headers_sent() ) {
			return;
		}
		if ( Security::opt( 'headers' ) ) {
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'Referrer-Policy: strict-origin-when-cross-origin' );
			header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()' );
		}
		if ( Security::opt( 'hsts' ) && is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000' );
		}
	}

	/**
	 * Ek izinli kökenler: ayar + GA4 (açıksa) + filtre. Yalnız https kökeni.
	 *
	 * @return string[]
	 */
	public static function sources(): array {
		$out = array();
		foreach ( Security::opt( 'csp_sources' ) as $row ) {
			$origin = self::origin( is_array( $row ) && isset( $row['url'] ) ? $row['url'] : '' );
			if ( '' !== $origin ) {
				$out[] = $origin;
			}
		}
		if ( class_exists( Cookie::class ) && '' !== Cookie::ga_id() ) {
			$out = array_merge( $out, array( 'https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com' ) );
		}
		/**
		 * CSP'ye ek https adresleri (yalnız ekler; varsayılanlar gevşetilemez).
		 *
		 * @param string[] $out Kökenler.
		 */
		$extra = apply_filters( 'candar_toolkit/csp_sources', $out );
		foreach ( is_array( $extra ) ? $extra : array() as $origin ) {
			$origin = self::origin( $origin );
			if ( '' !== $origin ) {
				$out[] = $origin;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Adresin https kökeni (joker alt alan kabul edilir); geçersizse ''.
	 *
	 * @param mixed $url Adres.
	 */
	public static function origin( $url ): string {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( ! preg_match( '#^https://(\*\.)?([a-z0-9-]+\.)+[a-z]{2,63}(:\d{2,5})?(/|$)#i', $url, $m ) ) {
			return '';
		}
		return strtolower( rtrim( $m[0], '/' ) );
	}

	/**
	 * İlke metni.
	 */
	public static function csp(): string {
		$extra = implode( ' ', self::sources() );
		$add   = '' !== $extra ? ' ' . $extra : '';
		$parts = array(
			"default-src 'self'",
			"script-src 'self' 'inline-speculation-rules'" . $add,
			"style-src 'self' 'unsafe-inline'" . $add,
			"img-src 'self' data: https:",
			"font-src 'self' data:" . $add,
			"connect-src 'self'" . $add,
			"frame-src 'self'" . $add,
			"object-src 'none'",
			"base-uri 'self'",
			"form-action 'self'" . $add,
			"frame-ancestors 'self'",
		);
		return implode( '; ', $parts );
	}

	/**
	 * CSP "Yalnız raporla" ya da "Açık" iken emoji betiği ve stili kaldırılır (satır içi betik; Toolkit karar 24).
	 */
	public static function emoji(): void {
		if ( 'off' === Security::opt( 'csp' ) || is_admin() ) {
			return;
		}
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
	}
}
