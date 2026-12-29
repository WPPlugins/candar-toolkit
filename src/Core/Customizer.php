<?php
/**
 * Önizlemesiz Özelleştir yöneticisi: etkin temanın Görünüm > Özelleştir ayarlarını, bölümlerini ve panellerini okumak için
 * (demo içe aktarıcı, Candar > Özelleştir bağlantıları). Özelleştir'in kendisi (yayımlama, değişiklik kümesi) kullanılmaz.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Özelleştir.
 */
final class Customizer {

	/**
	 * Yönetici (istek başına bir kez).
	 *
	 * @var \WP_Customize_Manager|null
	 */
	private static $manager = null;

	/**
	 * Kayıtları yapılmış yönetici; widgets ve nav_menus bileşenleri yüklenmez.
	 */
	public static function manager(): \WP_Customize_Manager {
		if ( null === self::$manager ) {
			if ( ! class_exists( 'WP_Customize_Manager' ) ) {
				require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
			}
			add_filter( 'customize_loaded_components', '__return_empty_array', 999 );
			self::$manager = new \WP_Customize_Manager( array( 'settings_previewed' => false ) );
			remove_filter( 'customize_loaded_components', '__return_empty_array', 999 );
			self::$manager->wp_loaded();
		}
		return self::$manager;
	}
}
