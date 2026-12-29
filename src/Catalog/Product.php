<?php
/**
 * Ürün verisi: standart alanlar, para birimi, fiyat, ilgili ürünler (API §9.6).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Ürün yardımcıları.
 */
final class Product {

	/**
	 * Para birimleri: kod => ad.
	 */
	public static function currencies(): array {
		return array(
			'TRY' => 'TRY (₺)',
			'USD' => 'USD ($)',
			'EUR' => 'EUR (€)',
		);
	}

	/**
	 * Para birimi sembolü.
	 *
	 * @param string $code Kod.
	 */
	public static function symbol( string $code ): string {
		$map = array(
			'TRY' => '₺',
			'USD' => '$',
			'EUR' => '€',
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : $code;
	}

	/**
	 * WC_Product'a çevirir.
	 *
	 * @param mixed $product Ürün, kimlik ya da yazı.
	 * @return \WC_Product|null
	 */
	public static function get( $product ) {
		if ( ! Catalog::active() ) {
			return null;
		}
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		if ( $product instanceof \WP_Post ) {
			$product = $product->ID;
		}
		if ( is_numeric( $product ) && (int) $product > 0 ) {
			$p = wc_get_product( (int) $product );
			return $p ? $p : null;
		}
		return null;
	}

	/**
	 * Alan değeri (ürün sekmesi; varyasyonda üst ürünün).
	 *
	 * @param \WC_Product $product Ürün.
	 * @param string      $key     Alan.
	 * @return mixed
	 */
	public static function field( $product, string $key ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return ProductFields::value( $id, $key );
	}

	/**
	 * Seri satırı.
	 *
	 * @param mixed $product Ürün.
	 */
	public static function series( $product ): string {
		$p = self::get( $product );
		return $p ? trim( (string) self::field( $p, 'series' ) ) : '';
	}

	/**
	 * Ek model kodu (SKU ile aynıysa boş).
	 *
	 * @param mixed $product Ürün.
	 */
	public static function model_code( $product ): string {
		$p = self::get( $product );
		if ( ! $p ) {
			return '';
		}
		$code = trim( (string) self::field( $p, 'model_code' ) );
		return strtolower( $code ) === strtolower( (string) $p->get_sku() ) ? '' : $code;
	}

	/**
	 * Kart özellikleri.
	 *
	 * @param mixed    $product Ürün.
	 * @param int|null $max     En çok.
	 */
	public static function card_features( $product, $max = null ): array {
		$p = self::get( $product );
		if ( ! $p ) {
			return array();
		}
		if ( null === $max ) {
			$def = Definition::get();
			$max = $def && ! empty( $def['product']['card_features_max'] ) ? (int) $def['product']['card_features_max'] : 4;
		}
		$max = max( 0, (int) $max );
		$out = array();
		foreach ( (array) self::field( $p, 'card_features' ) as $row ) {
			$text = isset( $row['text'] ) ? trim( (string) $row['text'] ) : '';
			if ( '' !== $text ) {
				$out[] = array(
					'icon' => isset( $row['icon'] ) ? (string) $row['icon'] : '',
					'text' => $text,
				);
			}
		}
		if ( ! $out ) {
			foreach ( self::visible_attributes( $p ) as $attr ) {
				$out[] = array(
					'icon' => '',
					'text' => implode( ', ', $attr['values'] ),
				);
			}
		}
		return $max ? array_slice( $out, 0, $max ) : array();
	}

	/**
	 * Görünür nitelikler: array( array( 'name', 'label', 'values' => string[] ) ).
	 *
	 * @param \WC_Product $product Ürün.
	 */
	public static function visible_attributes( $product ): array {
		$out = array();
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) || ! $attr->get_visible() ) {
				continue;
			}
			$values = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
			$values = array_values( array_filter( array_map( 'strval', (array) $values ), 'strlen' ) );
			if ( $values ) {
				$out[] = array(
					'name'   => $attr->get_name(),
					'label'  => wc_attribute_label( $attr->get_name(), $product ),
					'values' => $values,
				);
			}
		}
		return $out;
	}

	/**
	 * Anahtar özellikler.
	 *
	 * @param mixed $product Ürün.
	 */
	public static function key_features( $product ): array {
		$p = self::get( $product );
		if ( ! $p ) {
			return array();
		}
		$out = array();
		foreach ( (array) self::field( $p, 'key_features' ) as $row ) {
			$name  = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$value = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
			if ( '' !== $name || '' !== $value ) {
				$out[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}
		return $out;
	}

	/**
	 * Teknik özellikler (gruplu).
	 *
	 * @param mixed $product Ürün.
	 */
	public static function specs( $product ): array {
		$p = self::get( $product );
		if ( ! $p ) {
			return array();
		}
		$icons = array();
		foreach ( (array) Options::rows( 'spec_groups' ) as $g ) {
			if ( isset( $g['name'] ) ) {
				$icons[ (string) $g['name'] ] = isset( $g['icon'] ) ? (string) $g['icon'] : '';
			}
		}
		$groups = array();
		foreach ( (array) self::field( $p, 'specs' ) as $row ) {
			$group = isset( $row['group'] ) ? trim( (string) $row['group'] ) : '';
			$name  = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$value = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
			if ( '' === $name && '' === $value ) {
				continue;
			}
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array(
					'group' => $group,
					'icon'  => isset( $icons[ $group ] ) ? $icons[ $group ] : '',
					'rows'  => array(),
				);
			}
			$groups[ $group ]['rows'][] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		return array_values( $groups );
	}

	/**
	 * Belgeler.
	 *
	 * @param mixed $product Ürün.
	 */
	public static function documents( $product ): array {
		$p = self::get( $product );
		if ( ! $p ) {
			return array();
		}
		$out = array();
		foreach ( (array) self::field( $p, 'documents' ) as $row ) {
			$id  = isset( $row['file'] ) ? (int) $row['file'] : 0;
			$url = $id ? wp_get_attachment_url( $id ) : '';
			if ( ! $url ) {
				continue;
			}
			$path  = get_attached_file( $id );
			$size  = $path && is_readable( $path ) ? (int) filesize( $path ) : 0;
			$title = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
			$out[] = array(
				'title' => '' !== $title ? $title : get_the_title( $id ),
				'url'   => $url,
				'size'  => $size ? size_format( $size, $size >= MB_IN_BYTES ? 1 : 0 ) : '',
				'type'  => strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ),
			);
		}
		return $out;
	}

	/**
	 * Ürünün para birimi.
	 *
	 * @param mixed $product Ürün.
	 */
	public static function currency( $product ): string {
		$p    = self::get( $product );
		$code = $p ? (string) self::field( $p, 'currency' ) : '';
		if ( ! array_key_exists( $code, self::currencies() ) ) {
			$code = (string) Catalog::opt( 'currency_default' );
		}
		return array_key_exists( $code, self::currencies() ) ? $code : 'TRY';
	}

	/**
	 * Tutarı biçimler: ₺14.350, 1.240,50 $...
	 *
	 * @param float  $amount   Tutar.
	 * @param string $currency Kod.
	 */
	public static function format( float $amount, string $currency ): string {
		$mode = (string) Catalog::opt( 'price_decimals' );
		if ( '0' === $mode || '2' === $mode ) {
			$decimals = (int) $mode;
		} else {
			$decimals = abs( $amount - round( $amount ) ) > 0.004 ? 2 : 0;
		}
		$number = number_format( $amount, $decimals, wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
		switch ( (string) Catalog::opt( 'price_format' ) ) {
			case 'symbol_after':
				return $number . ' ' . self::symbol( $currency );
			case 'code_after':
				return $number . ' ' . $currency;
			case 'code_before':
				return $currency . ' ' . $number;
			default:
				return self::symbol( $currency ) . $number;
		}
	}

	/**
	 * Fiyat verisi.
	 *
	 * @param mixed $product Ürün.
	 */
	public static function price( $product ): array {
		$p   = self::get( $product );
		$out = array(
			'has_price'         => false,
			'amount'            => null,
			'currency'          => '',
			'formatted'         => '',
			'regular'           => null,
			'regular_formatted' => '',
			'on_sale'           => false,
			'label'             => '',
			'suffix'            => '',
			'empty_text'        => '',
			'note'              => '',
		);
		if ( ! $p ) {
			return $out;
		}
		$code              = self::currency( $p );
		$out['currency']   = $code;
		$out['has_price']  = '' !== (string) $p->get_price();
		$out['label']      = trim( (string) Catalog::opt( 'price_label' ) );
		$out['suffix']     = trim( (string) Catalog::opt( 'price_suffix' ) );
		$out['empty_text'] = Catalog::opt( 'price_empty_show' ) ? Catalog::text( 'price_empty_text' ) : '';
		$when              = (string) Catalog::opt( 'price_note_when' );
		$out['note']       = ( 'always' === $when || ( 'priced' === $when && $out['has_price'] ) ) ? trim( (string) Catalog::opt( 'price_note' ) ) : '';
		if ( $out['has_price'] ) {
			$out['amount']    = (float) $p->get_price();
			$out['formatted'] = self::format( $out['amount'], $code );
			if ( $p->is_on_sale() && '' !== (string) $p->get_regular_price() && (float) $p->get_regular_price() > $out['amount'] ) {
				$out['on_sale']           = true;
				$out['regular']           = (float) $p->get_regular_price();
				$out['regular_formatted'] = self::format( $out['regular'], $code );
			}
		}
		/**
		 * Fiyat verisi.
		 *
		 * @param array       $out     Veri.
		 * @param \WC_Product $p       Ürün.
		 */
		return (array) apply_filters( 'candar_toolkit/product_price', $out, $p );
	}

	/**
	 * Fiyat HTML'i (kaçışlı).
	 *
	 * @param mixed  $product Ürün.
	 * @param string $context card | single | compare.
	 */
	public static function price_html( $product, string $context = 'card' ): string {
		$context = in_array( $context, array( 'card', 'single', 'compare' ), true ) ? $context : 'card';
		if ( 'card' === $context && ! Catalog::opt( 'price_card' ) ) {
			return '';
		}
		$price = self::price( $product );
		if ( ! self::get( $product ) ) {
			return '';
		}
		$note = 'single' === $context && '' !== $price['note'] ? '<span class="ctk-price__note">' . esc_html( $price['note'] ) . '</span>' : '';
		if ( ! $price['has_price'] ) {
			return ( '' !== $price['empty_text'] ? '<span class="ctk-price ctk-price--empty">' . esc_html( $price['empty_text'] ) . '</span>' : '' ) . $note;
		}
		$html = '<span class="ctk-price ctk-price--' . esc_attr( $context ) . '">';
		if ( '' !== $price['label'] ) {
			$html .= '<span class="ctk-price__label">' . esc_html( $price['label'] ) . '</span> ';
		}
		if ( $price['on_sale'] ) {
			$html .= '<del class="ctk-price__regular">' . esc_html( $price['regular_formatted'] ) . '</del> ';
		}
		$html .= '<span class="ctk-price__amount">' . esc_html( $price['formatted'] ) . '</span>';
		if ( '' !== $price['suffix'] && ( 'card' !== $context || Catalog::opt( 'price_suffix_card' ) ) ) {
			$html .= ' <span class="ctk-price__suffix">' . esc_html( $price['suffix'] ) . '</span>';
		}
		return $html . '</span>' . $note;
	}

	/**
	 * Düz fiyat metni (karşılaştırma tablosu).
	 *
	 * @param mixed $product Ürün.
	 */
	public static function price_text( $product ): string {
		$price = self::price( $product );
		if ( ! $price['has_price'] ) {
			return $price['empty_text'];
		}
		return $price['formatted'] . ( '' !== $price['suffix'] ? ' ' . $price['suffix'] : '' );
	}

	/**
	 * En derin kategori.
	 *
	 * @param mixed $product Ürün.
	 * @return \WP_Term|null
	 */
	public static function category( $product ) {
		$p = self::get( $product );
		if ( ! $p ) {
			return null;
		}
		$id    = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
		$terms = get_the_terms( $id, 'product_cat' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}
		$best  = null;
		$depth = -1;
		$skip  = (int) get_option( 'default_product_cat', 0 );
		foreach ( $terms as $t ) {
			if ( count( $terms ) > 1 && ( (int) $t->term_id === $skip || 'uncategorized' === $t->slug ) ) {
				continue;
			}
			$d = count( get_ancestors( $t->term_id, 'product_cat', 'taxonomy' ) );
			if ( $d > $depth ) {
				$depth = $d;
				$best  = $t;
			}
		}
		return $best;
	}

	/**
	 * Yayında ve katalogda görünen ürünler (girilen sırayla).
	 *
	 * @param int[] $ids Kimlikler.
	 * @return \WC_Product[]
	 */
	public static function visible( array $ids ): array {
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p && 'publish' === $p->get_status() && $p->is_visible() ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * İlgili ürünler.
	 *
	 * @param mixed  $product Ürün.
	 * @param string $type    cross | up | similar.
	 * @param int    $limit   En çok.
	 * @return \WC_Product[]
	 */
	public static function related( $product, string $type, int $limit = 8 ): array {
		$p     = self::get( $product );
		$limit = max( 1, min( 48, $limit ) );
		if ( ! $p ) {
			return array();
		}
		if ( 'cross' === $type ) {
			return array_slice( self::visible( $p->get_cross_sell_ids() ), 0, $limit );
		}
		if ( 'up' === $type ) {
			return array_slice( self::visible( $p->get_upsell_ids() ), 0, $limit );
		}
		if ( 'similar' !== $type ) {
			return array();
		}
		$cat = self::category( $p );
		if ( ! $cat ) {
			return array();
		}
		$skip = array_merge( array( $p->get_id() ), $p->get_cross_sell_ids(), $p->get_upsell_ids() );
		$ids  = wc_get_products(
			array(
				'status'     => 'publish',
				'limit'      => $limit + count( $skip ),
				'visibility' => 'catalog',
				'category'   => array( $cat->slug ),
				'orderby'    => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'return'     => 'ids',
			)
		);
		$ids  = array_values( array_diff( array_map( 'intval', (array) $ids ), array_map( 'intval', $skip ) ) );
		return array_slice( self::visible( $ids ), 0, $limit );
	}
}
