<?php
/**
 * Ön yüz varlıkları (API §10.2, §11.3): filtre ve karşılaştırma betikleri, #ctk-config JSON'u (satır içi betik yok).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Ön yüz.
 */
final class Front {

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/**
	 * Liste sayfası mı (mağaza, ürün kategorisi)?
	 */
	public static function is_listing(): bool {
		return ( function_exists( 'is_product_category' ) && is_product_category() ) || ( function_exists( 'is_shop' ) && is_shop() );
	}

	/**
	 * Betikler.
	 */
	public static function enqueue(): void {
		$args = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		if ( Definition::has( 'filters' ) && self::is_listing() ) {
			wp_enqueue_script( 'candar-toolkit-filters', CANDAR_TOOLKIT_URL . 'assets/front/filters.js', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/front/filters.js' ), $args );
		}
		if ( Definition::has( 'compare' ) && Compare::page_id() ) {
			wp_enqueue_script( 'candar-toolkit-compare', CANDAR_TOOLKIT_URL . 'assets/front/compare.js', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/front/compare.js' ), $args );
			$cfg = array(
				'max'      => Compare::MAX,
				'url'      => Compare::url(),
				'msgFull'  => Catalog::text( 'compare_msg_full' ),
				'msgOther' => Catalog::text( 'compare_msg_other' ),
				'msgMin'   => Catalog::text( 'compare_msg_min' ),
				'page'     => Compare::is_page(),
			);
			if ( $cfg['page'] ) {
				$args_page      = Compare::args();
				$cfg['current'] = array(
					'g'     => $args_page['group'] ? (int) $args_page['group']->term_id : 0,
					'gn'    => $args_page['group'] ? $args_page['group']->name : '',
					'items' => array_map(
						static function ( $p ) {
							$image = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_gallery_thumbnail' ) : '';
							return array(
								'id' => $p->get_id(),
								'n'  => $p->get_name(),
								'u'  => (string) $p->get_permalink(),
								'i'  => $image ? (string) $image : '',
							);
						},
						$args_page['products']
					),
					'asked' => '' !== \Candar\Toolkit\Core\Request::value( 'ids' ),
				);
			}
			\Candar\Toolkit\Core\FrontConfig::set( 'compare', $cfg );
		}
	}
}
