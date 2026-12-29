<?php
/**
 * Nitelik filtreleri (API §8.4, §9.7): kategori düzeni, seçimler, kalan sayılar, ana sorgu, adresler, çipler, noindex.
 * Sıralama WooCommerce'in ?orderby= parametresiyle (tema); filtre adresleri onu korur.
 * Grup içinde VEYA, gruplar arası VE. Süzme sunucuda: dizin (FilterIndex) + PHP, ana sorguya post__in.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Filtreler.
 */
final class Filters {

	/**
	 * İstek içi bağlam önbelleği.
	 *
	 * @var array|null
	 */
	private static $context = null;

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_action( 'woocommerce_product_query', array( __CLASS__, 'query' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'rank_math_robots' ) );
	}

	/* ------------------------------------------------------------------ Bağlam ve düzen */

	/**
	 * Bulunulan liste: array( 'type' => 'cat' | 'shop' | '', 'term' => WP_Term|null ).
	 *
	 * @param \WP_Term|int|null $term Belirli kategori (null = geçerli sayfa).
	 */
	public static function context( $term = null ): array {
		if ( null !== $term ) {
			$t = $term instanceof \WP_Term ? $term : get_term( (int) $term, 'product_cat' );
			return array(
				'type' => $t instanceof \WP_Term && 'product_cat' === $t->taxonomy ? 'cat' : '',
				'term' => $t instanceof \WP_Term ? $t : null,
			);
		}
		if ( null !== self::$context ) {
			return self::$context;
		}
		$ctx = array(
			'type' => '',
			'term' => null,
		);
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$t   = get_queried_object();
			$ctx = array(
				'type' => $t instanceof \WP_Term ? 'cat' : '',
				'term' => $t instanceof \WP_Term ? $t : null,
			);
		} elseif ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
			$ctx['type'] = 'shop';
		}
		if ( did_action( 'wp' ) ) {
			self::$context = $ctx; // Sorgu kesinleşmeden önbelleğe alınmaz.
		}
		return $ctx;
	}

	/**
	 * Kategori düzeni (kendi ya da en yakın üstünün); yoksa boş.
	 *
	 * @param \WP_Term $term Kategori.
	 */
	public static function term_layout( \WP_Term $term ): array {
		$t = $term;
		$n = 0;
		while ( $t instanceof \WP_Term && $n++ < 12 ) {
			$rows = TermFields::filters( (int) $t->term_id );
			if ( $rows ) {
				return $rows;
			}
			$t = $t->parent ? get_term( (int) $t->parent, 'product_cat' ) : null;
		}
		return array();
	}

	/**
	 * Etkin düzen: array( array( 'attribute', 'label', 'multi', 'open', 'base' ) ).
	 *
	 * @param array $ctx Bağlam.
	 */
	public static function layout( array $ctx ): array {
		$stock = Catalog::opt( 'filters_stock' ) ? array(
			array(
				'attribute' => '_stock',
				'label'     => Catalog::text( 'filters_stock_label' ),
				'multi'     => true,
				'open'      => true,
				'base'      => true,
			),
		) : array();
		if ( 'shop' === $ctx['type'] ) {
			if ( ! Catalog::opt( 'filters_shop' ) ) {
				return $stock;
			}
			return array_merge(
				$stock,
				array(
					array(
						'attribute' => '_category',
						'label'     => Catalog::text( 'filters_shop_label' ),
						'multi'     => false,
						'open'      => true,
						'base'      => true,
					),
				)
			);
		}
		if ( 'cat' !== $ctx['type'] || ! $ctx['term'] ) {
			return array();
		}
		$rows = self::term_layout( $ctx['term'] );
		if ( ! $rows && Catalog::opt( 'filters_auto' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $a ) {
				$rows[] = array(
					'attribute' => (string) $a->attribute_name,
					'label'     => '',
					'multi'     => true,
					'open'      => false,
					'base'      => false,
				);
			}
		}
		return $rows ? array_merge( $stock, $rows ) : $stock;
	}

	/**
	 * Adres parametresi: nitelik kısa adı; ayrılmış adla çakışırsa pa_<ad>.
	 *
	 * @param string $attribute Nitelik.
	 */
	public static function param( string $attribute ): string {
		static $reserved = null;
		if ( '_category' === $attribute ) {
			return 'category';
		}
		if ( '_stock' === $attribute ) {
			return 'stock';
		}
		if ( null === $reserved ) {
			global $wp;
			$reserved = array_merge( $wp instanceof \WP ? (array) $wp->public_query_vars : array(), array( 'category', 'stock', 'sort', 'q', 'ids', 'paged', 'page', 's', 'p', 'orderby', 'order', 'post_type', 'min_price', 'max_price' ) );
		}
		return in_array( $attribute, $reserved, true ) ? 'pa_' . $attribute : $attribute;
	}

	/**
	 * Seçimler: nitelik => değerler.
	 *
	 * @param array $ctx Bağlam.
	 */
	public static function selections( array $ctx ): array {
		$out = array();
		foreach ( self::layout( $ctx ) as $row ) {
			$vals = array_values( array_unique( array_filter( array_map( 'sanitize_title', Request::values( self::param( $row['attribute'] ) ) ) ) ) );
			if ( ! $row['multi'] ) {
				$vals = array_slice( $vals, 0, 1 );
			}
			if ( $vals ) {
				$out[ $row['attribute'] ] = $vals;
			}
		}
		return $out;
	}

	/**
	 * Liste içi arama (q): en çok 100 karakter, 5 kelime.
	 */
	public static function search(): string {
		$q     = trim( sanitize_text_field( Request::value( 'q' ) ) );
		$q     = function_exists( 'mb_substr' ) ? mb_substr( $q, 0, 100 ) : substr( $q, 0, 100 );
		$words = array_slice( array_filter( explode( ' ', (string) preg_replace( '/\s+/u', ' ', $q ) ), 'strlen' ), 0, 5 );
		return implode( ' ', $words );
	}

	/**
	 * WooCommerce sıralaması (?orderby=; adreslerde korunur). Tanınmayan değer ''.
	 */
	public static function orderby(): string {
		$o = sanitize_key( Request::value( 'orderby' ) );
		return preg_match( '/^[a-z0-9_-]{1,30}$/', $o ) ? $o : '';
	}

	/**
	 * Seçimlere ve aramaya uyan ürünler.
	 *
	 * @param array  $listing Dizin.
	 * @param array  $sel     Seçimler.
	 * @param string $q       Arama.
	 * @param string $except  Sayım için yok sayılan grup.
	 * @return int[]
	 */
	public static function matches( array $listing, array $sel, string $q, string $except = '' ): array {
		$words = array_filter( explode( ' ', FilterIndex::normal( $q ) ), 'strlen' );
		$out   = array();
		foreach ( $listing['u'] as $id => $attrs ) {
			foreach ( $sel as $g => $vals ) {
				if ( $g === $except ) {
					continue;
				}
				if ( empty( $attrs[ $g ] ) || ! array_intersect( $vals, (array) $attrs[ $g ] ) ) {
					continue 2;
				}
			}
			foreach ( $words as $w ) {
				if ( false === strpos( $listing['m'][ $id ], $w ) ) {
					continue 2;
				}
			}
			$out[] = (int) $id;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Gruplar */

	/**
	 * Filtre grupları (API §9.7; donmuş anahtarlar).
	 *
	 * @param \WP_Term|int|null $term Kategori (null = geçerli sayfa).
	 */
	public static function groups( $term = null ): array {
		$ctx    = self::context( $term );
		$layout = self::layout( $ctx );
		if ( ! $layout ) {
			return array();
		}
		$listing = FilterIndex::listing( $ctx['term'] );
		$sel     = self::selections( $ctx );
		$q       = self::search();
		$out     = array();
		foreach ( $layout as $row ) {
			$attr = $row['attribute'];
			$used = array();
			foreach ( $listing['u'] as $attrs ) {
				foreach ( isset( $attrs[ $attr ] ) ? (array) $attrs[ $attr ] : array() as $slug ) {
					$used[ $slug ] = true;
				}
			}
			if ( ! $used ) {
				continue;
			}
			$left = array();
			foreach ( self::matches( $listing, $sel, $q, $attr ) as $id ) {
				foreach ( array_unique( isset( $listing['u'][ $id ][ $attr ] ) ? (array) $listing['u'][ $id ][ $attr ] : array() ) as $slug ) {
					$left[ $slug ] = isset( $left[ $slug ] ) ? $left[ $slug ] + 1 : 1;
				}
			}
			$terms = self::terms( $attr, array_keys( $used ) );
			$label = '' !== $row['label'] ? $row['label'] : self::attribute_label( $attr );
			$key   = self::param( $attr );
			$chose = isset( $sel[ $attr ] ) ? $sel[ $attr ] : array();
			$opts  = array();
			foreach ( $terms as $t ) {
				$selected = in_array( $t->slug, $chose, true );
				$count    = isset( $left[ $t->slug ] ) ? $left[ $t->slug ] : 0;
				$opts[]   = array(
					'slug'     => $t->slug,
					'label'    => $t->name,
					'count'    => $count,
					'selected' => $selected,
					'disabled' => 0 === $count && ! $selected,
					'url'      => self::option_url( $ctx, $row, $t->slug ),
				);
			}
			if ( ! $opts ) {
				continue;
			}
			$out[] = array(
				'key'            => $key,
				'label'          => $label,
				'multi'          => (bool) $row['multi'],
				'open'           => ! empty( $row['open'] ) || (bool) $chose,
				'base'           => ! empty( $row['base'] ),
				'attribute'      => $attr,
				'selected_count' => count( $chose ),
				'options'        => $opts,
			);
		}
		/**
		 * Filtre grupları (donmuş anahtarlar korunmalı).
		 *
		 * @param array         $out  Gruplar.
		 * @param \WP_Term|null $term Kategori.
		 */
		return (array) apply_filters( 'candar_toolkit/filter_groups', $out, $ctx['term'] );
	}

	/**
	 * Grubun terimleri (niteliğin sıralamasıyla).
	 *
	 * @param string $attr  Nitelik.
	 * @param array  $slugs Kullanılan kısa adlar.
	 * @return \WP_Term[]
	 */
	private static function terms( string $attr, array $slugs ): array {
		if ( '_stock' === $attr ) {
			// Tek seçenek: stokta (durum instock); diğer durumlar seçenek olmaz.
			return in_array( 'instock', $slugs, true ) ? array(
				(object) array(
					'slug' => 'instock',
					'name' => Catalog::text( 'filters_stock_label' ),
				),
			) : array();
		}
		if ( '_category' === $attr ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'parent'     => 0,
					'slug'       => $slugs,
					'orderby'    => 'menu_order',
				)
			);
			return is_wp_error( $terms ) ? array() : $terms;
		}
		$tax = wc_attribute_taxonomy_name( $attr );
		if ( ! taxonomy_exists( $tax ) ) {
			return array();
		}
		$a       = wc_get_attribute( wc_attribute_taxonomy_id_by_name( $attr ) );
		$orderby = $a && in_array( $a->order_by, array( 'name', 'name_num', 'id' ), true ) ? ( 'id' === $a->order_by ? 'term_id' : 'name' ) : 'menu_order';
		$terms   = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'slug'       => $slugs,
				'orderby'    => $orderby,
			)
		);
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Niteliğin adı.
	 *
	 * @param string $attr Nitelik.
	 */
	private static function attribute_label( string $attr ): string {
		if ( '_category' === $attr ) {
			return Catalog::text( 'filters_shop_label' );
		}
		if ( '_stock' === $attr ) {
			return Catalog::text( 'filters_stock_label' );
		}
		$a = wc_get_attribute( wc_attribute_taxonomy_id_by_name( $attr ) );
		return $a ? (string) $a->name : $attr;
	}

	/* ------------------------------------------------------------------ Ana sorgu ve sıralama */

	/**
	 * Seçim ya da arama varsa ana sorguya post__in.
	 *
	 * @param \WP_Query $q Sorgu.
	 */
	public static function query( $q ): void {
		$ctx = self::context();
		if ( '' === $ctx['type'] ) {
			return;
		}
		$sel    = self::selections( $ctx );
		$search = self::search();
		if ( ! $sel && '' === $search ) {
			return;
		}
		$ids = self::matches( FilterIndex::listing( $ctx['term'] ), $sel, $search );
		$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/* ------------------------------------------------------------------ Adresler */

	/**
	 * Liste adresi (sayfa numarasız): geçerli seçimler + q + orderby; $change parametre ekler / çıkarır (null).
	 *
	 * @param array      $change Değişiklik.
	 * @param array|null $ctx    Bağlam.
	 */
	public static function list_url( array $change = array(), ?array $ctx = null ): string {
		$ctx  = null === $ctx ? self::context() : $ctx;
		$base = 'cat' === $ctx['type'] && $ctx['term'] ? get_term_link( $ctx['term'] ) : wc_get_page_permalink( 'shop' );
		$base = is_wp_error( $base ) || ! $base ? home_url( '/' ) : $base;
		$args = array();
		foreach ( self::selections( $ctx ) as $attr => $vals ) {
			$args[ self::param( $attr ) ] = implode( ',', $vals );
		}
		if ( '' !== self::search() ) {
			$args['q'] = self::search();
		}
		if ( '' !== self::orderby() ) {
			$args['orderby'] = self::orderby();
		}
		foreach ( $change as $k => $v ) {
			if ( null === $v || '' === $v ) {
				unset( $args[ $k ] );
			} else {
				$args[ $k ] = (string) $v;
			}
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), $base );
	}

	/**
	 * Bir seçeneği ekleyen / çıkaran adres.
	 *
	 * @param array  $ctx  Bağlam.
	 * @param array  $row  Düzen satırı.
	 * @param string $slug Seçenek.
	 */
	private static function option_url( array $ctx, array $row, string $slug ): string {
		$sel  = self::selections( $ctx );
		$cur  = isset( $sel[ $row['attribute'] ] ) ? $sel[ $row['attribute'] ] : array();
		$on   = in_array( $slug, $cur, true );
		$vals = $row['multi'] ? ( $on ? array_diff( $cur, array( $slug ) ) : array_merge( $cur, array( $slug ) ) ) : ( $on ? array() : array( $slug ) );
		return self::list_url( array( self::param( $row['attribute'] ) => $vals ? implode( ',', $vals ) : null ), $ctx );
	}

	/**
	 * Seçili filtre çipleri.
	 */
	public static function chips(): array {
		$out = array();
		foreach ( self::groups() as $g ) {
			foreach ( $g['options'] as $o ) {
				if ( $o['selected'] ) {
					$out[] = array(
						'key'        => $g['key'],
						'label'      => $o['label'],
						'value'      => $o['slug'],
						'remove_url' => $o['url'],
					);
				}
			}
		}
		$q = self::search();
		if ( '' !== $q && '' !== self::context()['type'] ) {
			$out[] = array(
				'key'        => 'q',
				'label'      => '"' . $q . '"',
				'value'      => $q,
				'remove_url' => self::list_url( array( 'q' => null ) ),
			);
		}
		return $out;
	}

	/**
	 * Filtresiz liste adresi (orderby korunur).
	 */
	public static function clear_url(): string {
		$ctx    = self::context();
		$change = array( 'q' => null );
		foreach ( self::layout( $ctx ) as $row ) {
			$change[ self::param( $row['attribute'] ) ] = null;
		}
		return self::list_url( $change, $ctx );
	}

	/**
	 * Filtre seçimi ya da liste içi arama var mı (sıralama sayılmaz)?
	 */
	public static function is_filtered(): bool {
		$ctx = self::context();
		if ( '' === $ctx['type'] ) {
			return false;
		}
		return (bool) self::selections( $ctx ) || '' !== self::search();
	}

	/**
	 * Dizine girmeyecek liste: filtreli, aranmış ya da varsayılandan farklı sıralı.
	 */
	public static function is_variant(): bool {
		return self::is_filtered() || ( '' !== self::context()['type'] && '' !== self::orderby() );
	}

	/* ------------------------------------------------------------------ Arama motorları */

	/**
	 * Filtreli / sıralı liste: noindex, follow.
	 *
	 * @param array $robots Yönergeler.
	 */
	public static function robots( $robots ): array {
		$robots = (array) $robots;
		if ( self::is_variant() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Rank Math açıkken aynısı.
	 *
	 * @param array $robots Yönergeler.
	 */
	public static function rank_math_robots( $robots ): array {
		$robots = (array) $robots;
		if ( self::is_variant() ) {
			$robots['index']  = 'noindex';
			$robots['follow'] = 'follow';
		}
		return $robots;
	}
}
