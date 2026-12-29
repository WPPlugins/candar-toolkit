<?php
/**
 * Candar > Özelleştir: etkin temanın Görünüm > Özelleştir bölümlerine bağlantılar. Ayarlar Özelleştir'de kalır
 * (canlı önizleme); bu sayfa yalnız ilgili bölümü Özelleştir'de açar (DURUM iş 26).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Customizer;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Özelleştir bağlantıları.
 */
final class CustomizeLinks {

	const SCREEN = 'customize';

	/**
	 * Kancalar.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 4 );
	}

	/**
	 * Menü (Candar menüsünde temanın ekranlarından sonra).
	 */
	public static function menu(): void {
		Menu::add_own( self::SCREEN, __( 'Customize', 'candar-toolkit' ), 'customize', array( __CLASS__, 'render' ) );
	}

	/**
	 * Özelleştir adresi (bölüm ya da panel açık, "Kapat" bu sayfaya döner).
	 *
	 * @param string $type section | panel.
	 * @param string $id   Kimlik.
	 */
	public static function url( string $type, string $id ): string {
		return add_query_arg(
			array(
				'autofocus[' . $type . ']' => rawurlencode( $id ),
				'return'                   => rawurlencode( admin_url( 'admin.php?page=candar-' . self::SCREEN ) ),
			),
			admin_url( 'customize.php' )
		);
	}

	/**
	 * Kartlar: panel (bölümleriyle) ya da tek bölüm, Özelleştir'deki sırayla.
	 *
	 * @return array array( title, description, url, links: array( array( title, url ) ) ).
	 */
	public static function cards(): array {
		$m = Customizer::manager();
		$m->prepare_controls();
		$items = array();
		foreach ( $m->panels() as $panel ) {
			if ( 'themes' === $panel->id || ! $panel->check_capabilities() || ! $panel->sections ) {
				continue;
			}
			$links = array();
			foreach ( $panel->sections as $section ) {
				if ( $section->check_capabilities() && $section->controls ) {
					$links[] = array( self::text( $section->title ), self::url( 'section', $section->id ) );
				}
			}
			if ( $links ) {
				$items[] = array( (int) $panel->priority, self::text( $panel->title ), self::text( $panel->description ), self::url( 'panel', $panel->id ), $links );
			}
		}
		foreach ( $m->sections() as $section ) {
			if ( '' !== (string) $section->panel || 'themes' === $section->type || 'themes' === $section->id || ! $section->check_capabilities() || ! $section->controls ) {
				continue;
			}
			$items[] = array( (int) $section->priority, self::text( $section->title ), self::text( $section->description ), self::url( 'section', $section->id ), array() );
		}
		// Menüler ve bileşenler Özelleştir'in kendi bileşenleri (yukarıdaki yöneticide yüklenmez).
		if ( current_theme_supports( 'menus' ) || get_registered_nav_menus() ) {
			$items[] = array( 100, __( 'Menus', 'candar-toolkit' ), '', self::url( 'panel', 'nav_menus' ), array() );
		}
		if ( current_theme_supports( 'widgets' ) && ! wp_is_block_theme() ) {
			$items[] = array( 110, __( 'Widgets', 'candar-toolkit' ), '', self::url( 'panel', 'widgets' ), array() );
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		$out = array();
		foreach ( $items as $item ) {
			$out[] = array(
				'title'       => $item[1],
				'description' => $item[2],
				'url'         => $item[3],
				'links'       => array_map(
					static function ( $l ) {
						return array(
							'title' => $l[0],
							'url'   => $l[1],
						);
					},
					$item[4]
				),
			);
		}
		return $out;
	}

	/**
	 * Düz metin (Özelleştir başlıkları HTML varlıkları içerebilir).
	 *
	 * @param mixed $s Metin.
	 */
	private static function text( $s ): string {
		return trim( wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Sayfa.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'customize' ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'candar-toolkit' ), 403 );
		}
		Template::view(
			'admin/customize',
			array(
				'cards' => self::cards(),
				'theme' => wp_get_theme()->get( 'Name' ),
			)
		);
	}
}
