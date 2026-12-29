<?php
/**
 * Yönetim bildirimleri: tanım hataları, eski Toolkit uyarısı, işlem sonrası tek seferlik iletiler.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Bildirimler.
 */
final class Notices {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
	}

	/**
	 * Sonraki sayfa yüklemesinde gösterilecek ileti (kullanıcıya özel, 2 dk).
	 *
	 * @param string $message İleti.
	 * @param string $type    success | warning | error | info.
	 */
	public static function flash( string $message, string $type = 'success' ): void {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return;
		}
		$list   = get_transient( 'candar_toolkit_flash_' . $uid );
		$list   = is_array( $list ) ? $list : array();
		$list[] = array( $type, $message );
		set_transient( 'candar_toolkit_flash_' . $uid, array_slice( $list, -10 ), 120 );
	}

	/**
	 * Bildirimleri basar.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Tema tanımı uyarıları yalnız Candar ekranlarında, Görünüm > Temalar'da ve Eklentiler sayfasında (kılavuz 11).
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$here   = $screen && ( in_array( $screen->id, array( 'themes', 'plugins' ), true ) || '' !== \Candar\Toolkit\Admin\Menu::current() );
		$state  = $here ? Definition::state() : '';
		if ( 'outdated' === $state ) {
			self::box( 'warning', __( 'The active theme needs a newer version of Candar Toolkit. Theme screens and blocks are turned off until you update the plugin.', 'candar-toolkit' ) );
		}
		$errors = $here ? Definition::errors() : array();
		if ( $errors ) {
			$items = '';
			foreach ( array_slice( $errors, 0, 20 ) as $e ) {
				$items .= '<li><code>' . esc_html( $e ) . '</code></li>';
			}
			if ( count( $errors ) > 20 ) {
				/* translators: %d: number of further errors. */
				$items .= '<li>' . esc_html( sprintf( __( 'and %d more', 'candar-toolkit' ), count( $errors ) - 20 ) ) . '</li>';
			}
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Candar Toolkit: the theme definition has problems.', 'candar-toolkit' ) . '</strong> ' . esc_html__( 'These parts were skipped; the rest of the site works.', 'candar-toolkit' ) . '</p><ul class="ctk-errors">' . wp_kses_post( $items ) . '</ul></div>';
		}
		$uid  = get_current_user_id();
		$list = get_transient( 'candar_toolkit_flash_' . $uid );
		if ( is_array( $list ) && $list ) {
			delete_transient( 'candar_toolkit_flash_' . $uid );
			foreach ( $list as $item ) {
				self::box( (string) $item[0], (string) $item[1], true );
			}
		}
	}

	/**
	 * Tek bildirim kutusu.
	 *
	 * @param string $type        Tür.
	 * @param string $message     İleti (düz metin).
	 * @param bool   $dismissible Kapatılabilir mi (yalnız bu sayfada).
	 */
	public static function box( string $type, string $message, bool $dismissible = false ): void {
		$type = in_array( $type, array( 'success', 'warning', 'error', 'info' ), true ) ? $type : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ( $dismissible ? ' is-dismissible' : '' ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}
}
