<?php
/**
 * PSR-4 benzeri sınıf yükleyici: Candar\Toolkit\Admin\Menu > src/Admin/Menu.php.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Sınıf yükleyici.
 */
final class Autoloader {

	/**
	 * Yükleyiciyi kaydeder.
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Sınıf dosyasını yükler.
	 *
	 * @param string $class_name Tam sınıf adı.
	 */
	public static function load( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z0-9\\\\]+$/', $relative ) ) {
			return;
		}
		$file = CANDAR_TOOLKIT_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
