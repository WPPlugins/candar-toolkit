<?php
/**
 * Tema ayar ekranı: çizim (views/admin/screen.php) ve kayıt (admin-post.php?action=candar_toolkit_save).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Ayar ekranı.
 */
final class ScreenPage {

	/**
	 * Ekranı çizer.
	 */
	public static function render(): void {
		$id     = Menu::current();
		$screen = Definition::screen( $id );
		if ( ! $screen || ! current_user_can( $screen['capability'] ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'candar-toolkit' ), '', array( 'response' => 403 ) );
		}
		if ( 'page' === $screen['type'] ) {
			PageSections::render_screen( $screen );
			return;
		}
		$def = Definition::get();
		Template::view(
			'admin/screen',
			array(
				'id'     => $id,
				'screen' => $screen,
				'theme'  => ! empty( $screen['own'] ) ? 'Candar Toolkit' : ( $def ? $def['name'] : '' ),
				'values' => self::values( $screen ),
			)
		);
	}

	/**
	 * Ekrandaki alanların değerleri (devralma uygulanmadan: formda kayıtlı değer görünür).
	 *
	 * @param array $screen Ekran.
	 */
	private static function values( array $screen ): array {
		if ( 'settings' !== $screen['type'] ) {
			return array();
		}
		$raw = Options::raw( $screen['id'] );
		$out = array();
		foreach ( Definition::screen_fields( $screen ) as $key => $field ) {
			$out[ $key ] = array_key_exists( $key, $raw ) ? \Candar\Toolkit\Core\Fields::normalize_value( $field, $raw[ $key ] ) : $field['default'];
		}
		return $out;
	}

	/**
	 * Kayıt.
	 */
	public static function save(): void {
		if ( ! Request::is_post() ) {
			wp_die( esc_html__( 'This action requires a form submission.', 'candar-toolkit' ), '', array( 'response' => 405 ) );
		}
		Request::verify( 'candar_toolkit_save', '' );
		$id     = sanitize_key( Request::value( 'screen', 'post' ) );
		$screen = Definition::screen( $id );
		if ( ! $screen || 'settings' !== $screen['type'] ) {
			wp_die( esc_html__( 'Unknown screen.', 'candar-toolkit' ), '', array( 'response' => 400 ) );
		}
		Request::allow( current_user_can( $screen['capability'] ) );
		$tab = sanitize_key( Request::value( 'tab', 'post' ) );
		// Form sonuna kadar geldi mi? PHP max_input_vars sınırı formu keserse hiçbir şey kaydedilmez (veri kaybı olmasın).
		if ( '1' !== Request::value( 'ctk_complete', 'post' ) ) {
			Notices::flash( __( 'Nothing was saved: the form was cut off by the server (PHP max_input_vars). Ask your host to raise max_input_vars, or split long lists.', 'candar-toolkit' ), 'error' );
		} else {
			$present = array_map( 'sanitize_key', Request::values( 'ctk_present', 'post', 2000 ) );
			$changed = Options::save( $id, Request::post_array( 'ctk' ), $present );
			$do      = sanitize_key( Request::value( 'ctk_do', 'post' ) );
			if ( '' === $do || $changed ) {
				Notices::flash( $changed ? __( 'Settings saved.', 'candar-toolkit' ) : __( 'No changes to save.', 'candar-toolkit' ), $changed ? 'success' : 'info' );
			}
			if ( '' !== $do ) {
				/**
				 * Ekrandaki ek düğme (name="ctk_do"): önce ayarlar kaydedilir, sonra modül işini yapar (ör. Legal pages > Sayfaları oluştur).
				 *
				 * @param string $id Ekran kimliği.
				 * @param string $do Düğmenin değeri.
				 */
				do_action( 'candar_toolkit/screen_action', $id, $do );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=candar-' . $id ) . ( '' !== $tab ? '#tab-' . $tab : '' ) );
		exit;
	}
}
