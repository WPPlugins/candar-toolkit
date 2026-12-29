<?php
/**
 * XML-RPC ve yorumlar (API §19.1, Hardening sekmesi).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Sertleştirme.
 */
final class Hardening {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		if ( Security::opt( 'xmlrpc_off' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'pings_open', '__return_false' );
			add_filter( 'wp_headers', array( __CLASS__, 'no_pingback' ) );
			add_action( 'init', array( __CLASS__, 'xmlrpc' ), 0 );
		}
		if ( 'off' === Security::opt( 'comments' ) ) {
			add_filter( 'comments_open', '__return_false', 99 );
			add_filter( 'pings_open', '__return_false', 99 );
			add_filter( 'comments_array', array( __CLASS__, 'no_comments' ), 99 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'rest_comments' ) );
			add_action( 'template_redirect', array( __CLASS__, 'comment_feed' ), 1 );
			add_filter( 'feed_links_show_comments_feed', '__return_false' );
		}
	}

	/**
	 * XML-RPC isteği (xmlrpc.php) > 403; RSD bağlantısı yok.
	 */
	public static function xmlrpc(): void {
		remove_action( 'wp_head', 'rsd_link' );
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'XML-RPC is turned off.';
			exit;
		}
	}

	/**
	 * X-Pingback başlığı yok.
	 *
	 * @param array $headers Başlıklar.
	 * @return array
	 */
	public static function no_pingback( $headers ) {
		if ( is_array( $headers ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * Ön yüzde yorum listesi boş.
	 *
	 * @param array $comments Yorumlar.
	 * @return array
	 */
	public static function no_comments( $comments ) {
		return is_admin() ? $comments : array();
	}

	/**
	 * Giriş yapmamışa yorum uçları yok.
	 *
	 * @param array $endpoints Uçlar.
	 * @return array
	 */
	public static function rest_comments( $endpoints ) {
		if ( ! is_array( $endpoints ) || current_user_can( 'moderate_comments' ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Yorum akışı > ana sayfa.
	 */
	public static function comment_feed(): void {
		if ( is_comment_feed() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}
}
