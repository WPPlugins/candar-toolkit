<?php
/**
 * "Candar" yönetim menüsü: temanın ekranları (tanım sırasıyla), sonra Toolkit ekranları.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Menü.
 */
final class Menu {

	/**
	 * Toolkit'in kendi ekranları: kimlik => array( menü adı (çevrilmemiş), yetki, çizici ). Modüller eklendikçe doldurulur.
	 *
	 * @var array
	 */
	private static $own = array();

	/**
	 * Menünün sonundaki Toolkit ekranları (ortak ekranlardan sonra; ör. Kılavuz).
	 *
	 * @var array
	 */
	private static $last = array();

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'build' ) );
	}

	/**
	 * Toolkit ekranı ekler (modüller register sırasında çağırır).
	 *
	 * @param string   $id         Ekran kimliği (ayrılmış adlardan biri).
	 * @param string   $menu       Menü adı.
	 * @param string   $capability Yetki.
	 * @param callable $render     Çizici.
	 */
	public static function add_own( string $id, string $menu, string $capability, callable $render ): void {
		self::$own[ $id ] = array( $menu, $capability, $render );
	}

	/**
	 * Menünün sonuna Toolkit ekranı ekler.
	 *
	 * @param string   $id         Ekran kimliği (ayrılmış adlardan biri).
	 * @param string   $menu       Menü adı.
	 * @param string   $capability Yetki.
	 * @param callable $render     Çizici.
	 */
	public static function add_last( string $id, string $menu, string $capability, callable $render ): void {
		self::$last[ $id ] = array( $menu, $capability, $render );
	}

	/**
	 * Menüde görünen tema ekranları.
	 */
	public static function theme_screens(): array {
		$def = Definition::get();
		if ( ! $def ) {
			return array();
		}
		$out = array();
		foreach ( $def['screens'] as $id => $screen ) {
			if ( 'woocommerce' === $screen['requires'] && ! class_exists( 'WooCommerce' ) ) {
				continue;
			}
			$out[ $id ] = $screen;
		}
		return $out;
	}

	/**
	 * Menüyü kurar.
	 */
	public static function build(): void {
		$items = array();
		foreach ( self::theme_screens() as $id => $screen ) {
			$items[] = array( $id, $screen['title'], $screen['menu'], $screen['capability'], array( ScreenPage::class, 'render' ) );
		}
		foreach ( self::$own as $id => $own ) {
			$items[] = array( $id, $own[0], $own[0], $own[1], $own[2] );
		}
		foreach ( Definition::common_screens() as $id => $screen ) {
			$items[] = array( $id, $screen['title'], $screen['menu'], $screen['capability'], array( ScreenPage::class, 'render' ) );
		}
		foreach ( self::$last as $id => $own ) {
			$items[] = array( $id, $own[0], $own[0], $own[1], $own[2] );
		}
		$items = array_values(
			array_filter(
				$items,
				static function ( $item ) {
					return current_user_can( $item[3] );
				}
			)
		);
		if ( ! $items ) {
			return;
		}
		$parent = 'candar-' . $items[0][0];
		add_menu_page( 'Candar', 'Candar', $items[0][3], $parent, $items[0][4], self::icon(), 81 );
		foreach ( $items as $item ) {
			add_submenu_page( $parent, $item[1], $item[2], $item[3], 'candar-' . $item[0], $item[4] );
		}
	}

	/**
	 * Geçerli Candar ekranının kimliği ('' = Candar ekranı değil).
	 */
	public static function current(): string {
		$page = sanitize_key( \Candar\Toolkit\Core\Request::value( 'page' ) );
		return 0 === strpos( $page, 'candar-' ) ? substr( $page, 7 ) : '';
	}

	/**
	 * Menü simgesi: Candar Toolkit logosunun tek renkli hâli (WordPress menü rengine boyar).
	 */
	private static function icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="black"><rect x="16" y="16" width="190" height="190" rx="38"/><rect x="16" y="306" width="190" height="190" rx="38"/><rect x="306" y="306" width="190" height="190" rx="38"/><g transform="translate(401 111) rotate(45) translate(0 -46) scale(1.15)"><path d="M19 -48.4A52 52 0 1 1 -19 -48.4L-19 -8L19 -8Z"/><rect x="-21" y="30" width="42" height="132" rx="21"/></g></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Menü simgesi için veri adresi (WordPress'in önerdiği biçim).
	}
}
