<?php
/**
 * Stok: "Stok sorunuz" durumu (anahtar stok_sorunuz, tüm Candar temalarında aynı) ve sitedeki stok verisi (API §8.3, §9.6).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Stok.
 */
final class Stock {

	const ASK = 'stok_sorunuz';

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_filter( 'woocommerce_product_stock_status_options', array( __CLASS__, 'options' ) );
		add_filter( 'woocommerce_admin_stock_html', array( __CLASS__, 'admin_html' ), 10, 2 );
	}

	/**
	 * WooCommerce durum listesine ekler (Envanter, hızlı / toplu düzenleme, ürün listesi süzgeci).
	 *
	 * @param array $options Durumlar.
	 */
	public static function options( $options ): array {
		$options              = (array) $options;
		$options[ self::ASK ] = __( 'Ask for stock', 'candar-toolkit' );
		return $options;
	}

	/**
	 * Ürün listesi sütunu.
	 *
	 * @param string      $html    HTML.
	 * @param \WC_Product $product Ürün.
	 */
	public static function admin_html( $html, $product ): string {
		if ( $product instanceof \WC_Product && self::ASK === $product->get_stock_status() ) {
			return '<mark class="onbackorder">' . esc_html__( 'Ask for stock', 'candar-toolkit' ) . '</mark>';
		}
		return (string) $html;
	}

	/**
	 * Sitedeki stok verisi.
	 *
	 * @param mixed  $product Ürün.
	 * @param string $context single | card.
	 */
	public static function data( $product, string $context = 'single' ): array {
		$out = array(
			'status'   => '',
			'label'    => '',
			'show'     => false,
			'low'      => false,
			'quantity' => null,
			'schema'   => '',
		);
		$p   = Product::get( $product );
		if ( ! $p ) {
			return $out;
		}
		$status        = (string) $p->get_stock_status();
		$out['status'] = $status;
		$out['show']   = (bool) Catalog::opt( 'card' === $context ? 'stock_card' : 'stock_single' );
		switch ( $status ) {
			case 'outofstock':
				$out['label']  = Catalog::text( 'stock_outofstock' );
				$out['schema'] = 'OutOfStock';
				break;
			case 'onbackorder':
				$out['label']  = Catalog::text( 'stock_onbackorder' );
				$out['schema'] = 'BackOrder';
				break;
			case self::ASK:
				$out['label']  = Catalog::text( 'stock_ask' );
				$out['schema'] = 'LimitedAvailability';
				$out['show']   = $out['show'] && (bool) Catalog::opt( 'stock_ask_show' );
				break;
			default:
				$out['status'] = 'instock';
				$out['label']  = Catalog::text( 'stock_instock' );
				$out['schema'] = 'InStock';
				if ( $p->managing_stock() ) {
					$qty             = (int) $p->get_stock_quantity();
					$out['quantity'] = $qty;
					$threshold       = function_exists( 'wc_get_low_stock_amount' ) ? (int) wc_get_low_stock_amount( $p ) : 2;
					if ( $qty > 0 && $qty <= $threshold ) {
						$out['low']    = true;
						$out['label']  = str_replace( '%d', (string) $qty, Catalog::text( 'stock_low' ) );
						$out['schema'] = 'LimitedAvailability';
					}
				}
		}
		return $out;
	}
}
