<?php
/**
 * Katalog modu (API §8): satış yok, sepet / ödeme / hesap yönlenir, WooCommerce ön yüz CSS'i ve satış betikleri yüklenmez,
 * wc_no_js satır içi betiği kaldırılır, ürün yorumları kapalı.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Katalog modu.
 */
final class Mode {

	/** Ön yüzde gerekmeyen WooCommerce betikleri. */
	const SCRIPTS = array( 'wc-cart-fragments', 'woocommerce', 'wc-add-to-cart', 'wc-single-product', 'sourcebuster-js', 'wc-order-attribution', 'jquery-blockui', 'js-cookie', 'wc-add-to-cart-variation', 'wc-zoom', 'wc-flexslider', 'wc-photoswipe', 'wc-photoswipe-ui-default', 'wc-cart', 'wc-checkout' );

	/** Ön yüzde gerekmeyen WooCommerce stilleri. */
	const STYLES = array( 'wc-blocks-style', 'woocommerce-inline', 'wc-blocks-vendors-style', 'photoswipe', 'photoswipe-default-skin' );

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_filter( 'woocommerce_is_purchasable', '__return_false' );
		add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue' ), 99 );
		add_action( 'wp_footer', array( __CLASS__, 'no_js' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ) );
		add_filter( 'comments_open', array( __CLASS__, 'comments' ), 10, 2 );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'tabs' ), 98 );
		remove_action( 'wp_footer', 'woocommerce_demo_store' );
	}

	/**
	 * Satış betik ve stilleri.
	 */
	public static function dequeue(): void {
		foreach ( self::SCRIPTS as $handle ) {
			wp_dequeue_script( $handle );
		}
		foreach ( self::STYLES as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * WooCommerce'in sayfa sonundaki satır içi betiği (woocommerce-no-js sınıfı); CSP için kaldırılır.
	 */
	public static function no_js(): void {
		remove_action( 'wp_footer', 'wc_no_js' );
	}

	/**
	 * Sepet / ödeme mağazaya, hesap panele ya da girişe.
	 */
	public static function redirect(): void {
		if ( ! function_exists( 'is_cart' ) ) {
			return;
		}
		if ( is_cart() || is_checkout() ) {
			$shop = wc_get_page_permalink( 'shop' );
			wp_safe_redirect( $shop ? $shop : home_url( '/' ) );
			exit;
		}
		if ( is_account_page() ) {
			wp_safe_redirect( is_user_logged_in() ? admin_url() : wp_login_url() );
			exit;
		}
	}

	/**
	 * Ürün yorumları kapalı.
	 *
	 * @param bool $open    Açık mı.
	 * @param int  $post_id Yazı.
	 */
	public static function comments( $open, $post_id ): bool {
		return 'product' === get_post_type( $post_id ) ? false : (bool) $open;
	}

	/**
	 * Ürün sayfasındaki "Değerlendirmeler" sekmesi kalkar.
	 *
	 * @param array $tabs Sekmeler.
	 */
	public static function tabs( $tabs ): array {
		$tabs = (array) $tabs;
		unset( $tabs['reviews'] );
		return $tabs;
	}
}
