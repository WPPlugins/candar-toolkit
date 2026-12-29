<?php
/**
 * Demo kaldırma: yalnız _candar_toolkit_demo işaretli yazılar, ekler (dosyalarıyla), terimler ve menüler silinir; demonun
 * değiştirdiği ayarlar yedekten geri yüklenir. Adım adım (istek başına en çok 40 öğe).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Demo;

use Candar\Toolkit\Catalog\Catalog;
use Candar\Toolkit\Catalog\FilterIndex;
use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Kaldırıcı.
 */
final class Remover {

	/**
	 * İstek başına silinen öğe.
	 */
	const BATCH = 40;

	/**
	 * Kaldırılacak bir şey var mı (kayıt, yarım iş ya da işaretli öğe)?
	 */
	public static function has_anything(): bool {
		return null !== Importer::state() || null !== Importer::job() || (bool) self::posts( 1 ) || (bool) self::terms( 1 );
	}

	/**
	 * İşaretli yazılar (tüm türler; herkese açık olmayan içerik türleri de: "any" onları atlar).
	 *
	 * @param int $limit En çok.
	 * @return int[]
	 */
	private static function posts( int $limit ): array {
		$types = array_values( array_diff( get_post_types(), array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' ) ) );
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => $types,
					'post_status'    => 'any,trash,auto-draft,inherit',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'meta_key'       => Importer::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Yalnız kaldırma işleminde.
					'orderby'        => 'ID',
					'order'          => 'DESC',
				)
			)
		);
	}

	/**
	 * İşaretli terimler (menüler dahil).
	 *
	 * @param int $limit En çok.
	 * @return \WP_Term[]
	 */
	private static function terms( int $limit ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => array_values( get_taxonomies() ),
				'hide_empty' => false,
				'number'     => $limit,
				'meta_key'   => Importer::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Yalnız kaldırma işleminde.
				'orderby'    => 'term_id',
				'order'      => 'DESC',
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Bir adım: önce yazılar ve ekler, sonra terimler, sonra nitelikler ve ayarlar.
	 *
	 * @return array array( done, removed )
	 */
	public static function step(): array {
		Importer::cancel(); // Yarım iş varsa kayda geçer (yedek kaybolmasın).
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Çok sayıda ek.
		}
		$removed = 0;
		foreach ( self::posts( self::BATCH ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				wp_delete_attachment( $id, true );
			} else {
				wp_delete_post( $id, true );
			}
			++$removed;
		}
		if ( $removed ) {
			return array(
				'done'    => false,
				'removed' => $removed,
			);
		}
		foreach ( self::terms( self::BATCH ) as $t ) {
			if ( 'nav_menu' === $t->taxonomy ) {
				wp_delete_nav_menu( $t->term_id );
			} else {
				wp_delete_term( $t->term_id, $t->taxonomy );
			}
			++$removed;
		}
		if ( $removed ) {
			return array(
				'done'    => false,
				'removed' => $removed,
			);
		}
		self::finish();
		return array(
			'done'    => true,
			'removed' => 0,
		);
	}

	/**
	 * Son: demonun oluşturduğu nitelikler (içinde demo dışı terim kalmadıysa), ayarların geri yüklenmesi.
	 */
	private static function finish(): void {
		$state = Importer::state();
		if ( $state ) {
			if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
				foreach ( wc_get_attribute_taxonomies() as $a ) {
					if ( ! in_array( $a->attribute_name, (array) $state['attrs'], true ) ) {
						continue;
					}
					$tax  = wc_attribute_taxonomy_name( $a->attribute_name );
					$left = taxonomy_exists( $tax ) ? (int) wp_count_terms(
						array(
							'taxonomy'   => $tax,
							'hide_empty' => false,
						)
					) : 0;
					if ( 0 === $left ) {
						wc_delete_attribute( (int) $a->attribute_id );
					}
				}
			}
			// Fluent Forms formları kendi tablosunda (WPForms formları yazı olarak işaretli, yukarıda silindi).
			foreach ( isset( $state['forms'] ) ? (array) $state['forms'] : array() as $f ) {
				if ( is_array( $f ) && 'fluentform' === $f[0] && class_exists( '\\FluentForm\\App\\Models\\Form' ) ) {
					\FluentForm\App\Models\Form::remove( (int) $f[1] );
				}
			}
			foreach ( (array) $state['backup'] as $name => $b ) {
				if ( 0 === strpos( (string) $name, '@theme_mod:' ) ) {
					if ( ! empty( $b['missing'] ) ) {
						remove_theme_mod( substr( $name, 11 ) );
					} else {
						set_theme_mod( substr( $name, 11 ), is_array( $b ) && isset( $b['value'] ) ? $b['value'] : array() );
					}
				} elseif ( ! empty( $b['missing'] ) ) {
					delete_option( $name );
				} elseif ( is_array( $b ) && array_key_exists( 'value', $b ) ) {
					update_option( $name, $b['value'] );
				}
			}
			delete_option( Importer::STATE );
		}
		delete_option( Importer::JOB );
		delete_option( Importer::DATA );
		\Candar\Toolkit\Core\Options::flush();
		if ( Catalog::active() ) {
			\Candar\Toolkit\Catalog\Urls::reset();
			if ( Definition::has( 'filters' ) ) {
				FilterIndex::bump();
			}
		}
		flush_rewrite_rules( false );
		/**
		 * Demo kaldırıldı.
		 */
		do_action( 'candar_toolkit/demo_removed' );
	}

	/**
	 * Hepsini tek istekte (JavaScript'siz form için; süre sınırına kadar).
	 */
	public static function all(): bool {
		$start = microtime( true );
		do {
			$r = self::step();
		} while ( ! $r['done'] && microtime( true ) - $start < 25 );
		return $r['done'];
	}
}
