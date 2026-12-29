<?php
/**
 * Ön yüz ayar verisi: <script type="application/json" id="ctk-config"> (çalıştırılmaz; CSP'ye takılmaz; API §11.3).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Ayar verisi.
 */
final class FrontConfig {

	/**
	 * Modül => veri.
	 *
	 * @var array
	 */
	private static $data = array();

	/**
	 * Kancaları kaydeder (ön yüz).
	 */
	public static function register(): void {
		if ( ! is_admin() ) {
			add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
		}
	}

	/**
	 * Modülün verisini ekler.
	 *
	 * @param string $key   Modül (compare, cookie...).
	 * @param array  $value Veri.
	 */
	public static function set( string $key, array $value ): void {
		self::$data[ $key ] = $value;
	}

	/**
	 * Basar.
	 */
	public static function render(): void {
		if ( ! self::$data ) {
			return;
		}
		echo '<script type="application/json" id="ctk-config">' . wp_json_encode( self::$data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_* ile kaçışlı veri.
	}
}
