<?php
/**
 * Seçim kaynakları (alan 'options'): sabit dizi, sayfalar, terimler, ürünler, ortak bölümler, formlar, menüler,
 * yönetilen listeler (list:<anahtar>), içerik türü kayıtları (content:<tür>). API §4.4.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Seçenek listeleri.
 */
final class Sources {

	/**
	 * İstek içi önbellek.
	 *
	 * @var array
	 */
	private static $cache = array();

	/** Kayıt kimliği tutan (listesi büyük olabilen) kaynaklar ve yazı türleri. */
	const POST_SOURCES = array(
		'page'    => 'page',
		'post'    => 'post',
		'product' => 'product',
		'pattern' => 'wp_block',
	);

	/**
	 * Kaynağın yazı türü (kimlik tutan kaynaklar), yoksa ''.
	 *
	 * @param mixed $source Kaynak.
	 */
	public static function post_type( $source ): string {
		if ( ! is_string( $source ) ) {
			return '';
		}
		if ( isset( self::POST_SOURCES[ $source ] ) ) {
			return self::POST_SOURCES[ $source ];
		}
		if ( 0 === strpos( $source, 'content:' ) ) {
			return 'candar_' . substr( $source, 8 );
		}
		return '';
	}

	/**
	 * Aramalı seçici gereken kaynak mı (ürün listesi binlerce olabilir)?
	 *
	 * @param mixed $source Kaynak.
	 */
	public static function is_searchable( $source ): bool {
		return 'product' === $source;
	}

	/**
	 * Seçenekler: değer => etiket. Aramalı kaynakta yalnız $selected içindekiler döner.
	 *
	 * @param array $field    Alan.
	 * @param array $selected Seçili değerler (aramalı kaynak için).
	 * @return array<string,string>
	 */
	public static function options( array $field, array $selected = array() ): array {
		$source = isset( $field['options'] ) ? $field['options'] : array();
		if ( is_array( $source ) ) {
			$out = array();
			foreach ( $source as $k => $v ) {
				$out[ (string) $k ] = is_scalar( $v ) ? (string) $v : (string) $k;
			}
			return $out;
		}
		if ( self::is_searchable( $source ) ) {
			return self::posts( self::post_type( $source ), array_map( 'absint', $selected ) );
		}
		$key = $source;
		if ( ! isset( self::$cache[ $key ] ) ) {
			self::$cache[ $key ] = self::load( $source, $field );
		}
		return self::$cache[ $key ];
	}

	/**
	 * Değer kaynakta var mı (kayıt temizliği)?
	 *
	 * @param array  $field Alan.
	 * @param string $value Değer.
	 */
	public static function valid( array $field, string $value ): bool {
		$type = self::post_type( isset( $field['options'] ) ? $field['options'] : '' );
		if ( '' !== $type ) {
			$id = absint( $value );
			return $id && (string) $id === $value && get_post_type( $id ) === $type;
		}
		return array_key_exists( $value, self::options( $field ) );
	}

	/**
	 * Önbelleği boşaltır (liste kaydedilince).
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * Kaynağı yükler.
	 *
	 * @param string $source Kaynak.
	 * @param array  $field  Alan.
	 */
	private static function load( string $source, array $field ): array {
		switch ( $source ) {
			case 'page':
			case 'post':
			case 'pattern':
				return self::posts( self::post_type( $source ) );
			case 'category':
			case 'product_cat':
			case 'product_tag':
				return self::terms( $source );
			case 'attribute':
				return self::attributes();
			case 'form':
				return self::forms();
			case 'menu':
				$out = array();
				foreach ( wp_get_nav_menus() as $menu ) {
					$out[ (string) $menu->term_id ] = $menu->name;
				}
				return $out;
		}
		if ( 0 === strpos( $source, 'list:' ) ) {
			$out = array();
			foreach ( Options::list_names( substr( $source, 5 ) ) as $name ) {
				$out[ $name ] = $name;
			}
			return $out;
		}
		if ( 0 === strpos( $source, 'content:' ) ) {
			return self::posts( self::post_type( $source ) );
		}
		$out = apply_filters( 'candar_toolkit/options_source', array(), $source, $field );
		return is_array( $out ) ? array_map( 'strval', $out ) : array();
	}

	/**
	 * Yazılar: kimlik => başlık (taslak / özel olanlar işaretli).
	 *
	 * @param string $type Yazı türü.
	 * @param int[]  $ids  Yalnız bu kimlikler (boşsa en çok 500 kayıt).
	 */
	private static function posts( string $type, array $ids = array() ): array {
		if ( '' === $type || ! post_type_exists( $type ) ) {
			return array();
		}
		$args = array(
			'post_type'              => $type,
			'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Yönetimde seçim listesi (sayfalar, ortak bölümler); ürünler aramalı seçiciyle.
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		);
		if ( $ids ) {
			$args['post__in'] = array_values( array_filter( $ids ) );
			if ( ! $args['post__in'] ) {
				return array();
			}
		} elseif ( 'product' === $type ) {
			return array();
		}
		$out = array();
		foreach ( get_posts( $args ) as $p ) {
			$title = '' !== $p->post_title ? $p->post_title : sprintf(
				/* translators: %d: post ID. */
				__( '(no title) #%d', 'candar-toolkit' ),
				$p->ID
			);
			if ( 'publish' !== $p->post_status ) {
				$status = get_post_status_object( $p->post_status );
				$title .= ' (' . ( $status ? $status->label : $p->post_status ) . ')';
			}
			$out[ (string) $p->ID ] = $title;
		}
		return $out;
	}

	/**
	 * Terimler: kısa ad => ad; hiyerarşik taksonomide girintili.
	 *
	 * @param string $taxonomy Taksonomi.
	 */
	private static function terms( string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$out = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$children = array();
			foreach ( $terms as $t ) {
				$children[ (int) $t->parent ][] = $t;
			}
			$walk = static function ( $parent_id, $depth ) use ( &$walk, &$out, $children ) {
				if ( empty( $children[ $parent_id ] ) ) {
					return;
				}
				foreach ( $children[ $parent_id ] as $t ) {
					$out[ $t->slug ] = str_repeat( '- ', $depth ) . $t->name;
					$walk( (int) $t->term_id, $depth + 1 );
				}
			};
			$walk( 0, 0 );
			return $out;
		}
		foreach ( $terms as $t ) {
			$out[ $t->slug ] = $t->name;
		}
		return $out;
	}

	/**
	 * WooCommerce genel nitelikleri: kısa ad (pa_ olmadan) => ad.
	 */
	private static function attributes(): array {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return array();
		}
		$out = array();
		foreach ( wc_get_attribute_taxonomies() as $a ) {
			$out[ (string) $a->attribute_name ] = (string) $a->attribute_label;
		}
		return $out;
	}

	/**
	 * Form eklentilerinin formları: 'eklenti:kimlik' => ad.
	 */
	private static function forms(): array {
		$out = array();
		if ( post_type_exists( 'wpforms' ) ) {
			foreach ( self::posts( 'wpforms' ) as $id => $title ) {
				$out[ 'wpforms:' . $id ] = 'WPForms: ' . $title;
			}
		}
		if ( class_exists( '\FluentForm\App\Models\Form' ) ) {
			$forms = \FluentForm\App\Models\Form::select( array( 'id', 'title' ) )->orderBy( 'id', 'DESC' )->limit( 200 )->get();
			foreach ( $forms as $f ) {
				$out[ 'fluentform:' . (int) $f->id ] = 'Fluent Forms: ' . (string) $f->title;
			}
		}
		$out = apply_filters( 'candar_toolkit/form_plugins', $out );
		return is_array( $out ) ? array_map( 'strval', $out ) : array();
	}
}
