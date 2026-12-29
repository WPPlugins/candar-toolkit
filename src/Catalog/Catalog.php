<?php
/**
 * Katalog modülü: features.catalog açık ve WooCommerce etkinken (API §8). Alt modüller özelliklere göre açılır.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Admin\Menu;
use Candar\Toolkit\Admin\ScreenPage;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Önyükleme.
 */
final class Catalog {

	/**
	 * Kancaları kaydeder (eklenti açılışında).
	 */
	public static function register(): void {
		Definition::add_own_screens( array( Settings::class, 'screens' ) );
		add_action( 'init', array( __CLASS__, 'boot' ), 2 );
		FilterIndex::register_lifecycle();
	}

	/**
	 * Katalog açık mı (tema özelliği + WooCommerce)?
	 */
	public static function active(): bool {
		return Definition::has( 'catalog' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Catalog ekranının ayarı.
	 *
	 * @param string $key Alan anahtarı.
	 * @return mixed
	 */
	public static function opt( string $key ) {
		return Options::get( $key );
	}

	/**
	 * Metin ayarı (boşsa varsayılan).
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function text( string $key ): string {
		return Options::text( $key );
	}

	/**
	 * Alt modülleri açar (init 2: tanım okundu, tema hazır).
	 */
	public static function boot(): void {
		if ( ! self::active() ) {
			if ( false !== get_option( Urls::OPTION ) ) {
				Urls::schedule(); // Katalog kapandı (WooCommerce ya da tema): kısa adres kuralları kalkar.
			}
			return;
		}
		Mode::boot();
		Stock::boot();
		ProductFields::boot();
		TermFields::boot();
		if ( Definition::has( 'badges' ) ) {
			Badges::boot();
		}
		if ( Definition::has( 'filters' ) ) {
			FilterIndex::boot();
			Filters::boot();
		}
		if ( Definition::has( 'compare' ) ) {
			Compare::boot();
		}
		Urls::boot(); // Kapalıysa eski kuralları kaldırır.
		Front::boot();
		if ( is_admin() ) {
			Menu::add_own( 'catalog', __( 'Catalog', 'candar-toolkit' ), 'manage_woocommerce', array( ScreenPage::class, 'render' ) );
			Settings::boot();
		}
	}
}
