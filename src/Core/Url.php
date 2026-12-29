<?php
/**
 * Adres alanı çözümü: tam adres, site içi yol, sorgu / çapa ya da sayfa kısa adı > tam adres. API §9.1.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Adres çözümleyici.
 */
final class Url {

	/**
	 * Değeri tam adrese çevirir; boş ya da geçersiz ''.
	 *
	 * @param mixed $value Değer.
	 */
	public static function resolve( $value ): string {
		$value = Sanitize::link( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $value ) ) {
			return $value;
		}
		$first = $value[0];
		if ( '/' === $first ) {
			return home_url( $value );
		}
		if ( '?' === $first || '#' === $first ) {
			return $value;
		}
		// Kısa ad: önce sayfa (iç içe yol da olabilir: kurumsal/hakkimizda), yoksa site içi yol.
		$path = trim( $value, '/' );
		$rest = '';
		if ( preg_match( '/^([^?#]+)([?#].*)$/', $path, $m ) ) {
			$path = trim( $m[1], '/' );
			$rest = $m[2];
		}
		$page = get_page_by_path( $path );
		if ( $page && 'publish' === $page->post_status ) {
			return get_permalink( $page ) . $rest;
		}
		return home_url( '/' . $path . '/' ) . $rest;
	}
}
