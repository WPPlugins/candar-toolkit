<?php
/**
 * Sayfa düzenleri: tanımdaki düzenler blok deseni olarak kaydedilir (yeni sayfada "Desen seçin"); düzenden içerik üretme.
 * API §6.1.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Blocks;

use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Düzenler.
 */
final class Layouts {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_patterns' ), 21 );
	}

	/**
	 * Düzenler.
	 */
	public static function all(): array {
		$def = Definition::get();
		return $def ? $def['layouts'] : array();
	}

	/**
	 * Desenleri kaydeder.
	 */
	public static function register_patterns(): void {
		$def = Definition::get();
		if ( ! $def || ! Definition::has( 'page_sections' ) || ! function_exists( 'register_block_pattern' ) ) {
			return;
		}
		$layouts = self::all();
		if ( ! $layouts ) {
			return;
		}
		register_block_pattern_category( 'candar', array( 'label' => $def['name'] ) );
		foreach ( $layouts as $key => $layout ) {
			register_block_pattern(
				'candar/' . $key,
				array(
					'title'       => $layout['title'],
					'description' => $layout['description'],
					'keywords'    => $layout['keywords'],
					'content'     => self::content( $key ),
					'categories'  => array( 'candar' ),
					'blockTypes'  => array( 'core/post-content' ),
					'postTypes'   => array( 'page' ),
				)
			);
		}
	}

	/**
	 * Düzenin blok dizisi (parse_blocks biçiminde, boşluk blokları olmadan).
	 *
	 * @param string $key Düzen.
	 */
	public static function blocks( string $key ): array {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return array();
		}
		$layout = $all[ $key ];
		if ( '' !== $layout['file'] ) {
			$html = (string) file_get_contents( $layout['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tema içindeki yerel .html dosyası.
			return self::without_whitespace( parse_blocks( $html ) );
		}
		$out = array();
		foreach ( $layout['blocks'] as $spec ) {
			$b = self::from_spec( $spec );
			if ( $b ) {
				$out[] = $b;
			}
		}
		return $out;
	}

	/**
	 * Düzenin blok işaretlemesi.
	 *
	 * @param string $key Düzen.
	 */
	public static function content( string $key ): string {
		return self::serialize( self::blocks( $key ) );
	}

	/**
	 * Blok listesini işaretlemeye çevirir (bloklar arası boş satır).
	 *
	 * @param array $blocks Bloklar.
	 */
	public static function serialize( array $blocks ): string {
		return implode( "\n\n", array_map( 'serialize_block', $blocks ) );
	}

	/**
	 * Yalnız boşluktan oluşan serbest blokları atar.
	 *
	 * @param array $blocks Bloklar.
	 */
	public static function without_whitespace( array $blocks ): array {
		return array_values(
			array_filter(
				$blocks,
				static function ( $b ) {
					return ! empty( $b['blockName'] ) || '' !== trim( (string) $b['innerHTML'] );
				}
			)
		);
	}

	/**
	 * Tanımdaki blok tanımından blok dizisi: array( ad, öznitelikler, iç ).
	 *
	 * @param mixed $spec Tanım.
	 */
	public static function from_spec( $spec ): ?array {
		if ( ! is_array( $spec ) || empty( $spec[0] ) || ! is_string( $spec[0] ) ) {
			return null;
		}
		$name  = false === strpos( $spec[0], '/' ) ? Registry::NS . $spec[0] : $spec[0];
		$attrs = isset( $spec[1] ) && is_array( $spec[1] ) ? $spec[1] : array();
		$inner = isset( $spec[2] ) ? $spec[2] : array();
		$block = array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		if ( is_string( $inner ) ) {
			$block['innerHTML']    = $inner;
			$block['innerContent'] = array( $inner );
		} elseif ( is_array( $inner ) && $inner ) {
			$content = array( "\n" );
			foreach ( $inner as $child ) {
				$c = self::from_spec( $child );
				if ( $c ) {
					$block['innerBlocks'][] = $c;
					$content[]              = null;
					$content[]              = "\n";
				}
			}
			$block['innerHTML']    = str_repeat( "\n", count( $block['innerBlocks'] ) + 1 );
			$block['innerContent'] = $content;
		}
		return $block;
	}

	/**
	 * Sayfanın düzene uyumu: 'match', 'missing', 'order', 'extra', 'standard' (Candar bloğu yok).
	 *
	 * @param array $page_blocks   Sayfa blokları.
	 * @param array $layout_blocks Düzen blokları.
	 */
	public static function status( array $page_blocks, array $layout_blocks ): string {
		$names = static function ( array $blocks ) {
			$out = array();
			foreach ( $blocks as $b ) {
				if ( ! empty( $b['blockName'] ) && 0 === strpos( $b['blockName'], Registry::NS ) ) {
					$out[] = $b['blockName'];
				}
			}
			return $out;
		};
		$p     = $names( $page_blocks );
		$l     = $names( $layout_blocks );
		if ( ! $p ) {
			return 'standard';
		}
		if ( $p === $l ) {
			return 'match';
		}
		if ( array_diff( $l, $p ) ) {
			return 'missing';
		}
		if ( array_diff( $p, $l ) || count( $p ) > count( $l ) ) {
			return 'extra';
		}
		return 'order';
	}

	/**
	 * En çok benzeyen düzen (sayfa için düzen seçilmemişse).
	 *
	 * @param array $page_blocks Sayfa blokları.
	 */
	public static function guess( array $page_blocks ): string {
		$best  = '';
		$score = 0;
		$page  = array_filter( wp_list_pluck( $page_blocks, 'blockName' ) );
		foreach ( array_keys( self::all() ) as $key ) {
			$l = array_filter( wp_list_pluck( self::blocks( $key ), 'blockName' ) );
			$s = count( array_intersect( $l, $page ) );
			if ( $s > $score ) {
				$score = $s;
				$best  = $key;
			}
		}
		return $best;
	}

	/**
	 * Düzene döndürür: bloklar düzen sırasına, aynı türdeki bloğun öznitelikleri (metinler) korunur, eksikler varsayılanla,
	 * taşan standart bloklar İçerik alanına. Düzende olmayan Candar blokları çıkar.
	 *
	 * @param array  $page_blocks Sayfa blokları (boşluksuz).
	 * @param string $key         Düzen.
	 */
	public static function reset( array $page_blocks, string $key ): array {
		$pool = $page_blocks;
		$out  = array();
		foreach ( self::blocks( $key ) as $lb ) {
			$found = null;
			foreach ( $pool as $i => $pb ) {
				if ( $pb['blockName'] === $lb['blockName'] && ( 0 === strpos( (string) $lb['blockName'], Registry::NS ) || 'core/block' !== $lb['blockName'] || ( isset( $pb['attrs']['ref'], $lb['attrs']['ref'] ) && $pb['attrs']['ref'] === $lb['attrs']['ref'] ) ) ) {
					$found = $i;
					break;
				}
			}
			if ( null !== $found ) {
				$out[] = $pool[ $found ];
				unset( $pool[ $found ] );
			} else {
				$out[] = $lb;
			}
		}
		$extra = array();
		foreach ( $pool as $pb ) {
			if ( ! empty( $pb['blockName'] ) && 0 !== strpos( $pb['blockName'], Registry::NS ) ) {
				$extra[] = $pb;
			}
		}
		if ( $extra ) {
			$target = null;
			foreach ( $out as $i => $b ) {
				if ( Registry::NS . 'content' === $b['blockName'] ) {
					$target = $i;
				}
			}
			if ( null === $target ) {
				$out[]  = self::from_spec( array( 'content' ) );
				$target = count( $out ) - 1;
			}
			foreach ( $extra as $b ) {
				$out[ $target ]['innerBlocks'][]  = $b;
				$out[ $target ]['innerContent'][] = null;
				$out[ $target ]['innerContent'][] = "\n";
			}
			if ( array( null ) === array_slice( $out[ $target ]['innerContent'], 0, 1 ) || ! $out[ $target ]['innerContent'] || null === $out[ $target ]['innerContent'][0] ) {
				array_unshift( $out[ $target ]['innerContent'], "\n" );
			}
		}
		return $out;
	}
}
