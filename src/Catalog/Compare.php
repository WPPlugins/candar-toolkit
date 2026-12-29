<?php
/**
 * Ürün karşılaştırma (API §8.5, §9.7): düğme öznitelikleri, sayfa, ürünler ve tablo verisi. Seçim tarayıcıda (compare.js).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Karşılaştırma.
 */
final class Compare {

	const MAX = 4;

	/**
	 * Şablon basılıyor (the_content içinde tekrar eklenmesin).
	 *
	 * @var bool
	 */
	private static $rendering = false;

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
	}

	/**
	 * Karşılaştırma sayfası kimliği (0 = yok).
	 */
	public static function page_id(): int {
		$id = (int) Catalog::opt( 'compare_page' );
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Ürünün karşılaştırma grubu (kategori kimliği; 0 = yok).
	 *
	 * @param \WC_Product $product Ürün.
	 */
	public static function group( $product ): int {
		$cat = Product::category( $product );
		if ( ! $cat ) {
			return 0;
		}
		if ( 'own' === Catalog::opt( 'compare_level' ) ) {
			return (int) $cat->term_id;
		}
		$anc = get_ancestors( $cat->term_id, 'product_cat', 'taxonomy' );
		return $anc ? (int) end( $anc ) : (int) $cat->term_id;
	}

	/**
	 * Düğme öznitelikleri (kaçışlı).
	 *
	 * @param mixed $product Ürün.
	 */
	public static function attrs( $product ): string {
		$p = Product::get( $product );
		if ( ! $p || ! self::page_id() ) {
			return '';
		}
		$group = self::group( $p );
		if ( ! $group ) {
			return '';
		}
		$term  = get_term( $group, 'product_cat' );
		$image = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_gallery_thumbnail' ) : '';
		$info  = array(
			'g'  => $group,
			'gn' => $term instanceof \WP_Term ? $term->name : '',
			'n'  => $p->get_name(),
			'u'  => (string) $p->get_permalink(),
			'i'  => $image ? (string) $image : '',
		);
		return 'data-ctk-compare="' . esc_attr( (string) $p->get_id() ) . '" data-ctk-compare-info="' . esc_attr( (string) wp_json_encode( $info ) ) . '" aria-pressed="false"';
	}

	/**
	 * Sayfa adresi.
	 *
	 * @param int[] $ids Ürünler.
	 */
	public static function url( array $ids = array() ): string {
		$page = self::page_id();
		if ( ! $page ) {
			return '';
		}
		$url = (string) get_permalink( $page );
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX );
		return $ids ? add_query_arg( 'ids', implode( ',', $ids ), $url ) : $url;
	}

	/**
	 * Karşılaştırma sayfasında mı?
	 */
	public static function is_page(): bool {
		$page = self::page_id();
		return $page && is_page( $page );
	}

	/**
	 * ?ids= ürünleri: en çok 4, ilkinin grubundan, yayında.
	 *
	 * @return \WC_Product[]
	 */
	public static function products(): array {
		$ids   = array_slice( array_map( 'absint', Request::values( 'ids', 'get', self::MAX * 2 ) ), 0, self::MAX * 2 );
		$out   = array();
		$group = null;
		foreach ( Product::visible( $ids ) as $p ) {
			$g = self::group( $p );
			if ( null === $group ) {
				$group = $g;
			}
			if ( $g && $g === $group ) {
				$out[] = $p;
			}
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Tablo verisi.
	 *
	 * @param \WC_Product[] $products Ürünler.
	 */
	public static function table( array $products ): array {
		$products = array_values(
			array_filter(
				array_map( array( Product::class, 'get' ), $products )
			)
		);
		if ( ! $products ) {
			return array();
		}
		$general = array(
			'group' => '',
			'icon'  => '',
			'rows'  => array(),
		);
		$add     = static function ( array &$group, string $label, array $values ) {
			if ( implode( '', $values ) === '' ) {
				return;
			}
			$filled          = array_filter( $values, 'strlen' );
			$group['rows'][] = array(
				'label'  => $label,
				'values' => $values,
				'same'   => count( $filled ) === count( $values ) && count( array_unique( $values ) ) === 1,
			);
		};
		$map     = static function ( callable $getter ) use ( $products ) {
			return array_map(
				static function ( $p ) use ( $getter ) {
					return (string) $getter( $p );
				},
				$products
			);
		};
		$add( $general, __( 'Price', 'candar-toolkit' ), $map( array( Product::class, 'price_text' ) ) );
		$add(
			$general,
			__( 'Stock', 'candar-toolkit' ),
			$map(
				static function ( $p ) {
					$s = Stock::data( $p );
					return $s['show'] ? $s['label'] : '';
				}
			)
		);
		$add(
			$general,
			__( 'Model code', 'candar-toolkit' ),
			$map(
				static function ( $p ) {
					return trim( $p->get_sku() . ' ' . Product::model_code( $p ) );
				}
			)
		);
		$add( $general, __( 'Series', 'candar-toolkit' ), $map( array( Product::class, 'series' ) ) );
		$out = array( $general );

		// Anahtar özellikler: adların birleşimi, ilk görüldükleri sırayla.
		$key = array(
			'group' => __( 'Key features', 'candar-toolkit' ),
			'icon'  => '',
			'rows'  => array(),
		);
		$all = array();
		foreach ( $products as $i => $p ) {
			foreach ( Product::key_features( $p ) as $f ) {
				$all[ $f['name'] ][ $i ] = $f['value'];
			}
		}
		foreach ( $all as $name => $vals ) {
			$values = array();
			foreach ( array_keys( $products ) as $i ) {
				$values[] = isset( $vals[ $i ] ) ? (string) $vals[ $i ] : '';
			}
			$add( $key, (string) $name, $values );
		}
		$out[] = $key;

		// Teknik özellikler: grup sırası listedeki sıra, sonra ilk görülme.
		$order = array_flip( \Candar\Toolkit\Core\Options::list_names( 'spec_groups' ) );
		$specs = array();
		foreach ( $products as $i => $p ) {
			foreach ( Product::specs( $p ) as $g ) {
				if ( ! isset( $specs[ $g['group'] ] ) ) {
					$specs[ $g['group'] ] = array(
						'icon' => $g['icon'],
						'rows' => array(),
					);
				}
				foreach ( $g['rows'] as $r ) {
					$specs[ $g['group'] ]['rows'][ $r['name'] ][ $i ] = $r['value'];
				}
			}
		}
		uksort(
			$specs,
			static function ( $a, $b ) use ( $order ) {
				$x = isset( $order[ $a ] ) ? $order[ $a ] : PHP_INT_MAX;
				$y = isset( $order[ $b ] ) ? $order[ $b ] : PHP_INT_MAX;
				return $x === $y ? 0 : ( $x < $y ? -1 : 1 );
			}
		);
		foreach ( $specs as $gname => $g ) {
			$group = array(
				'group' => '' !== (string) $gname ? (string) $gname : __( 'Specifications', 'candar-toolkit' ),
				'icon'  => $g['icon'],
				'rows'  => array(),
			);
			foreach ( $g['rows'] as $name => $vals ) {
				$values = array();
				foreach ( array_keys( $products ) as $i ) {
					$values[] = isset( $vals[ $i ] ) ? (string) $vals[ $i ] : '';
				}
				$add( $group, (string) $name, $values );
			}
			$out[] = $group;
		}

		// Görünür nitelikler.
		$attrs = array(
			'group' => __( 'Attributes', 'candar-toolkit' ),
			'icon'  => '',
			'rows'  => array(),
		);
		$names = array();
		foreach ( $products as $i => $p ) {
			foreach ( Product::visible_attributes( $p ) as $a ) {
				$names[ $a['label'] ][ $i ] = implode( ', ', $a['values'] );
			}
		}
		foreach ( $names as $label => $vals ) {
			$values = array();
			foreach ( array_keys( $products ) as $i ) {
				$values[] = isset( $vals[ $i ] ) ? (string) $vals[ $i ] : '';
			}
			$add( $attrs, (string) $label, $values );
		}
		$out[] = $attrs;

		$out = array_values(
			array_filter(
				$out,
				static function ( $g ) {
					return ! empty( $g['rows'] );
				}
			)
		);
		/**
		 * Karşılaştırma tablosu.
		 *
		 * @param array         $out      Tablo.
		 * @param \WC_Product[] $products Ürünler.
		 */
		return (array) apply_filters( 'candar_toolkit/compare_table', $out, $products );
	}

	/**
	 * Şablon değişkenleri: products, table, ids, group (WP_Term|null), max.
	 */
	public static function args(): array {
		$products = self::products();
		$group    = $products ? get_term( self::group( $products[0] ), 'product_cat' ) : null;
		return array(
			'products' => $products,
			'table'    => self::table( $products ),
			'ids'      => array_map(
				static function ( $p ) {
					return $p->get_id();
				},
				$products
			),
			'group'    => $group instanceof \WP_Term ? $group : null,
			'max'      => self::MAX,
		);
	}

	/**
	 * Karşılaştırma şablonunu (compare-page) basar (tema çağırır ya da Toolkit içeriğe ekler).
	 *
	 * @param array $args Değişkenler; boşsa args().
	 */
	public static function render( array $args = array() ): void {
		$was             = self::$rendering;
		self::$rendering = true;
		Template::render( 'compare-page', $args ? $args + self::args() : self::args() );
		self::$rendering = $was;
	}

	/**
	 * Tema şablonu yoksa: sayfa içeriğinin altına Toolkit'in sade tablosu.
	 * Tema candar/templates/compare-page.php verirse sayfayı kendisi basar (candar_toolkit_template( 'compare-page' )).
	 *
	 * @param string $content İçerik.
	 */
	public static function content( $content ): string {
		if ( self::$rendering || ! self::is_page() || ! in_the_loop() || ! is_main_query() || locate_template( 'candar/templates/compare-page.php' ) ) {
			return (string) $content;
		}
		ob_start();
		self::render();
		return (string) $content . (string) ob_get_clean();
	}

	/**
	 * Karşılaştırma sayfası (ürün seçimiyle) dizine girmez.
	 *
	 * @param array $robots Yönergeler.
	 */
	public static function robots( $robots ): array {
		$robots = (array) $robots;
		if ( self::is_page() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
}
