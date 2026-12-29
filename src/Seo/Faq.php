<?php
/**
 * SSS şeması (API §5.4): sayfadaki schema açık, gizli olmayan SSS bloklarından (ortak bölümler dahil) tek FAQPage JSON-LD.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Seo;

use Candar\Toolkit\Blocks\Registry;
use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * FAQPage.
 */
final class Faq {

	/**
	 * Kancalar.
	 */
	public static function register(): void {
		add_action( 'wp_footer', array( __CLASS__, 'output' ), 20 );
	}

	/**
	 * Soru / cevap çiftleri.
	 *
	 * @param \WP_Post|int|null $post Yazı.
	 * @return array array( array( 'q', 'a' ) )
	 */
	public static function pairs( $post = null ): array {
		$def = Definition::get();
		if ( ! $def ) {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( Registry::page_blocks( $post ) as $b ) {
			$name  = 0 === strpos( (string) $b['blockName'], 'candar/' ) ? substr( $b['blockName'], 7 ) : '';
			$block = '' !== $name && isset( $def['blocks'][ $name ] ) ? $def['blocks'][ $name ] : null;
			if ( ! $block || 'faq' !== $block['schema'] ) {
				continue;
			}
			$values = Registry::values( $block, is_array( $b['attrs'] ) ? $b['attrs'] : array() );
			if ( empty( $values['schema'] ) || ! empty( $values['hidden'] ) ) {
				continue;
			}
			foreach ( (array) $values['items'] as $row ) {
				$q = isset( $row['question'] ) ? trim( wp_strip_all_tags( (string) $row['question'] ) ) : '';
				$a = isset( $row['answer'] ) ? trim( wp_strip_all_tags( (string) $row['answer'] ) ) : '';
				$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
				if ( '' === $q || '' === $a || isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = true;
				$out[]      = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		return $out;
	}

	/**
	 * JSON-LD (tekil sayfa ve yazı; düzenleyici önizlemesinde değil).
	 */
	public static function output(): void {
		if ( ! is_singular( array( 'page', 'post' ) ) || Registry::is_preview() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( defined( 'RANK_MATH_VERSION' ) && false !== strpos( $post->post_content, 'wp:rank-math/faq-block' ) ) {
			return; // Rank Math kendi FAQPage'ini basıyor.
		}
		$pairs = self::pairs( $post );
		if ( ! $pairs ) {
			return;
		}
		$data = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => array_map(
				static function ( $p ) {
					return array(
						'@type'          => 'Question',
						'name'           => $p['q'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => $p['a'],
						),
					);
				},
				$pairs
			),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG | JSON_HEX_AMP ile kaçışlı.
	}
}
