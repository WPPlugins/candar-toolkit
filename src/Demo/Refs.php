<?php
/**
 * Demo paketindeki sembolik kimlikler (@media:..., @post:..., @term:...) ve metin içi yer tutucular ({{url:...}}, {{id:...}},
 * {{home}}, {{shop}}). Bloklarda öznitelikler parse_blocks ile ayrılıp çözülür; izin dışı blok atlanır.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Demo;

defined( 'ABSPATH' ) || exit;

/**
 * Çözücü.
 */
final class Refs {

	/**
	 * Ref deseni (değerin tamamı).
	 */
	const REF = '/^@(media|post|term):[a-z0-9_:-]{1,120}$/';

	/**
	 * Form ref'i (API §18.4 `forms`).
	 */
	const FORM = '/^@form:[a-z0-9-]{1,40}$/';

	/**
	 * Ref => gerçek kimlik.
	 *
	 * @var array
	 */
	private $ids;

	/**
	 * Uyarılar (Importer'a geri verilir).
	 *
	 * @var string[]
	 */
	public $warnings = array();

	/**
	 * Atlanan bloklar.
	 *
	 * @var int
	 */
	public $skipped_blocks = 0;

	/**
	 * Kurucu.
	 *
	 * @param array $ids Ref => kimlik.
	 */
	public function __construct( array $ids ) {
		$this->ids = $ids;
	}

	/**
	 * Değer ref'i mi?
	 *
	 * @param mixed $v Değer.
	 */
	public static function is_ref( $v ): bool {
		return is_string( $v ) && (bool) preg_match( self::REF, $v );
	}

	/**
	 * Ref'in kimliği (yoksa 0 + uyarı).
	 *
	 * @param string $ref Ref.
	 */
	public function id( string $ref ): int {
		if ( isset( $this->ids[ $ref ] ) ) {
			return (int) $this->ids[ $ref ];
		}
		/* translators: %s: symbolic reference from the demo package. */
		$this->warnings[] = sprintf( __( 'Reference not found: %s', 'candar-toolkit' ), $ref );
		return 0;
	}

	/**
	 * Değeri çözer: değerin tamamı ref ise tam sayı; dizide çözülemeyen ref öğesi atılır; metinde yer tutucular.
	 *
	 * @param mixed $v Değer.
	 * @return mixed
	 */
	public function value( $v ) {
		if ( is_array( $v ) ) {
			$list = array_keys( $v ) === range( 0, count( $v ) - 1 );
			$out  = array();
			foreach ( $v as $k => $x ) {
				$r = $this->value( $x );
				if ( $list && 0 === $r && self::is_ref( $x ) ) {
					continue;
				}
				$out[ $k ] = $r;
			}
			return $list ? array_values( $out ) : $out;
		}
		if ( self::is_ref( $v ) ) {
			return $this->id( $v );
		}
		if ( is_string( $v ) && preg_match( self::FORM, $v ) ) {
			// Form ref'i: fluentform:<id> / wpforms:<id>; form eklentisi yoksa boş (bölüm formsuz).
			return isset( $this->ids[ $v ] ) ? (string) $this->ids[ $v ] : '';
		}
		return is_string( $v ) ? $this->text( $v ) : $v;
	}

	/**
	 * Metin içi yer tutucular.
	 *
	 * @param string $s Metin.
	 */
	public function text( string $s ): string {
		if ( false === strpos( $s, '{{' ) ) {
			return $s;
		}
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$s    = str_replace( array( '{{home}}', '{{shop}}' ), array( home_url( '/' ), $shop ), $s );
		return (string) preg_replace_callback(
			'/\{\{(id|url):(@(?:media|post|term):[a-z0-9_:-]+?)(?::(thumbnail|medium|medium_large|large|full|woocommerce_thumbnail|woocommerce_single|woocommerce_gallery_thumbnail))?\}\}/',
			array( $this, 'placeholder' ),
			$s
		);
	}

	/**
	 * Tek yer tutucu.
	 *
	 * @param array $m Eşleşme.
	 */
	private function placeholder( array $m ): string {
		$id = $this->id( $m[2] );
		if ( ! $id ) {
			return '';
		}
		if ( 'id' === $m[1] ) {
			return (string) $id;
		}
		if ( 0 === strpos( $m[2], '@media:' ) ) {
			return (string) wp_get_attachment_image_url( $id, ! empty( $m[3] ) ? $m[3] : 'full' );
		}
		if ( 0 === strpos( $m[2], '@term:' ) ) {
			$parts = explode( ':', $m[2] );
			$link  = get_term_link( $id, $parts[1] );
			return is_wp_error( $link ) ? '' : (string) $link;
		}
		return (string) get_permalink( $id );
	}

	/**
	 * Blok işaretlemesi: izinli bloklar, çözülmüş öznitelikler ve yer tutucular, sonra çekirdeğin blok kses süzgeci.
	 *
	 * @param string $content İçerik.
	 */
	public function blocks( string $content ): string {
		if ( '' === trim( $content ) ) {
			return '';
		}
		$blocks = $this->walk( parse_blocks( $content ) );
		$html   = serialize_blocks( $blocks );
		return (string) filter_block_content( $html, 'post' );
	}

	/**
	 * Blok listesi (üst düzey): izin dışı blok atlanır.
	 *
	 * @param array $blocks Bloklar.
	 */
	private function walk( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $b ) {
			$b = $this->block( $b );
			if ( null !== $b ) {
				$out[] = $b;
			}
		}
		return $out;
	}

	/**
	 * Tek blok; izinli değilse null.
	 *
	 * @param array $b Blok.
	 */
	private function block( array $b ): ?array {
		if ( null !== $b['blockName'] && ! self::allowed( $b['blockName'] ) ) {
			++$this->skipped_blocks;
			/* translators: %s: block name. */
			$this->warnings[] = sprintf( __( 'Block skipped (not allowed): %s', 'candar-toolkit' ), $b['blockName'] );
			return null;
		}
		$b['attrs'] = is_array( $b['attrs'] ) ? $this->value( $b['attrs'] ) : array();
		$inner      = array();
		$content    = array();
		$i          = 0;
		foreach ( $b['innerContent'] as $chunk ) {
			if ( null === $chunk ) {
				$child = isset( $b['innerBlocks'][ $i ] ) ? $this->block( $b['innerBlocks'][ $i ] ) : null;
				++$i;
				if ( null !== $child ) {
					$inner[]   = $child;
					$content[] = null;
				}
				continue;
			}
			$content[] = $this->text( (string) $chunk );
		}
		$b['innerBlocks']  = $inner;
		$b['innerContent'] = $content;
		$b['innerHTML']    = implode( '', array_filter( $content, 'is_string' ) );
		return $b;
	}

	/**
	 * İzinli blok: çekirdek blokları, temanın ve Toolkit'in kayıtlı candar/* blokları.
	 *
	 * @param string $name Blok adı.
	 */
	public static function allowed( string $name ): bool {
		if ( 0 === strpos( $name, 'core/' ) ) {
			return true;
		}
		return 0 === strpos( $name, 'candar/' ) && \WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}
}
