<?php
/**
 * Şablon yükleme: önce temada candar/templates/<ad>.php, yoksa Toolkit'in templates/<ad>.php yedeği. API §9.3, §10.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Şablonlar.
 */
final class Template {

	/**
	 * Şablon dosyasının yolu; yoksa ''.
	 *
	 * @param string $name Ad (ör. blocks/cta).
	 */
	public static function locate( string $name ): string {
		if ( ! preg_match( '#^[a-z0-9][a-z0-9_-]*(/[a-z0-9][a-z0-9_-]*)*$#', $name ) ) {
			return '';
		}
		$theme = locate_template( 'candar/templates/' . $name . '.php' );
		if ( $theme ) {
			return $theme;
		}
		$own = CANDAR_TOOLKIT_DIR . 'templates/' . $name . '.php';
		return is_readable( $own ) ? $own : '';
	}

	/**
	 * Şablonu basar.
	 *
	 * @param string $name Ad.
	 * @param array  $args Değişkenler ($args olarak).
	 */
	public static function render( string $name, array $args = array() ): void {
		$file = self::locate( $name );
		if ( '' !== $file ) {
			load_template( $file, false, $args );
		}
	}

	/**
	 * Şablon çıktısını döndürür.
	 *
	 * @param string $name Ad.
	 * @param array  $args Değişkenler.
	 */
	public static function get( string $name, array $args = array() ): string {
		ob_start();
		self::render( $name, $args );
		return (string) ob_get_clean();
	}

	/**
	 * Eklentinin kendi yönetim görünümü (views/).
	 *
	 * @param string $name Ad (ör. admin/screen).
	 * @param array  $args Değişkenler.
	 */
	public static function view( string $name, array $args = array() ): void {
		$file = CANDAR_TOOLKIT_DIR . 'views/' . $name . '.php';
		$args = (array) $args; // Görünüm dosyası $args'ı kullanır.
		if ( preg_match( '#^[a-z0-9/_-]+$#', $name ) && is_readable( $file ) ) {
			include $file;
		}
	}
}
