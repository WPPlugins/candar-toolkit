<?php
/**
 * Kısa kategori adresleri (API §8.6): /product-category/sunucu/rack/ yerine /sunucu/rack/; eski adres 301 ile kısaya gider.
 * Kurallar kategori yollarından üretilir (candar_toolkit_cat_paths) ve sayfa kurallarından önce gelir.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Kısa adresler.
 */
final class Urls {

	const OPTION = 'candar_toolkit_cat_paths';

	/**
	 * İstek sonunda kurallar tazelenecek mi?
	 *
	 * @var bool
	 */
	private static $pending = false;

	/**
	 * Açık mı (tema özelliği + ayar + kalıcı bağlantılar)?
	 */
	public static function on(): bool {
		return Definition::has( 'short_category_urls' ) && (bool) Catalog::opt( 'short_category_urls' ) && '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Kancalar.
	 */
	public static function boot(): void {
		add_action( 'created_product_cat', array( __CLASS__, 'schedule' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'schedule' ) );
		add_action( 'delete_product_cat', array( __CLASS__, 'schedule' ) );
		add_action( 'permalink_structure_changed', array( __CLASS__, 'schedule' ) );
		if ( ! self::on() ) {
			if ( false !== get_option( self::OPTION ) ) {
				self::schedule(); // Kapatıldı: eski kurallar kalkar.
			}
			return;
		}
		add_filter( 'rewrite_rules_array', array( __CLASS__, 'rules' ), 20 );
		add_filter( 'term_link', array( __CLASS__, 'link' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 1 );
		if ( false === get_option( self::OPTION ) ) {
			self::schedule(); // İlk açılış.
		}
	}

	/**
	 * Kuralları istek sonunda tazeler.
	 */
	public static function schedule(): void {
		if ( ! self::$pending ) {
			self::$pending = true;
			add_action( 'shutdown', array( __CLASS__, 'reset' ), 0 );
		}
	}

	/**
	 * Yolları yeniden hesaplar ve yeniden yazma kurallarını tazeler.
	 */
	public static function reset(): void {
		self::$pending = false;
		\Candar\Toolkit\Core\Options::flush(); // Aynı istekte kaydedilen ayar okunsun.
		if ( self::on() ) {
			update_option( self::OPTION, self::compute(), true );
			if ( ! has_filter( 'rewrite_rules_array', array( __CLASS__, 'rules' ) ) ) {
				add_filter( 'rewrite_rules_array', array( __CLASS__, 'rules' ), 20 );
			}
		} else {
			delete_option( self::OPTION );
			remove_filter( 'rewrite_rules_array', array( __CLASS__, 'rules' ), 20 );
		}
		flush_rewrite_rules( false );
	}

	/**
	 * Kategori yolları: yol => kısa ad.
	 */
	private static function compute(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'all',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$by  = array();
		$out = array();
		foreach ( $terms as $t ) {
			$by[ (int) $t->term_id ] = $t;
		}
		foreach ( $by as $t ) {
			$parts = array( $t->slug );
			$p     = (int) $t->parent;
			$n     = 0;
			while ( $p && isset( $by[ $p ] ) && $n++ < 20 ) {
				array_unshift( $parts, $by[ $p ]->slug );
				$p = (int) $by[ $p ]->parent;
			}
			$out[ implode( '/', $parts ) ] = $t->slug;
		}
		return $out;
	}

	/**
	 * Kayıtlı yollar.
	 */
	private static function paths(): array {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Kurallar: kategori yolları sayfalardan önce.
	 *
	 * @param array $rules Kurallar.
	 */
	public static function rules( $rules ): array {
		$own = array();
		foreach ( self::paths() as $path => $slug ) {
			$re = preg_quote( (string) $path, '#' );
			$re = str_replace( '#', '\#', $re );
			$q  = 'index.php?product_cat=' . rawurlencode( (string) $slug );
			$own[ '^' . $re . '/page/?([0-9]{1,})/?$' ] = $q . '&paged=$matches[1]';
			$own[ '^' . $re . '/?$' ]                   = $q;
		}
		return $own + (array) $rules;
	}

	/**
	 * Kategori bağlantısı kısa adres.
	 *
	 * @param string   $url      Adres.
	 * @param \WP_Term $term     Terim.
	 * @param string   $taxonomy Taksonomi.
	 */
	public static function link( $url, $term, $taxonomy ): string {
		if ( 'product_cat' !== $taxonomy || ! $term instanceof \WP_Term ) {
			return (string) $url;
		}
		$path = array_search( $term->slug, self::paths(), true );
		return false === $path ? (string) $url : user_trailingslashit( home_url( '/' . $path ), 'category' );
	}

	/**
	 * Eski adres (/product-category/...) kısa adrese 301; sorgu ve sayfa numarası korunur.
	 */
	public static function redirect(): void {
		if ( ! function_exists( 'is_product_category' ) || ! is_product_category() || is_feed() ) {
			return;
		}
		global $wp;
		$term = get_queried_object();
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$path = array_search( $term->slug, self::paths(), true );
		if ( false === $path ) {
			return;
		}
		$request = trim( (string) preg_replace( '#/page/[0-9]+/?$#', '', '/' . trim( (string) $wp->request, '/' ) ), '/' );
		if ( $request === $path ) {
			return;
		}
		$target = user_trailingslashit( home_url( '/' . $path ), 'category' );
		$paged  = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			$target = user_trailingslashit( trailingslashit( home_url( '/' . $path ) ) . 'page/' . $paged, 'paged' );
		}
		$args = \Candar\Toolkit\Core\Request::query_args(); // Temizlenmiş sorgu parametreleri; product_cat atılır.
		unset( $args['product_cat'] );
		if ( $args ) {
			$target .= '?' . http_build_query( $args );
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Bir sayfayla aynı yolu taşıyan kısa adresler.
	 *
	 * @return string[]
	 */
	public static function conflicts(): array {
		$out = array();
		foreach ( array_keys( self::paths() ) as $path ) {
			$page = get_page_by_path( (string) $path );
			if ( $page && 'publish' === $page->post_status ) {
				$out[] = '/' . $path . '/';
			}
		}
		return $out;
	}
}
