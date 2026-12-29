<?php
/**
 * Demo içerik modülü: Görünüm > Candar Demo Import ekranı, AJAX adımları, kaldırma, bilgi bildirimi.
 * Uzak istek yalnız bu ekranda, kullanıcı düğmeye basınca (açık onay).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Demo;

use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Ekran ve uçlar.
 */
final class Demo {

	/**
	 * Ekran kısa adı (Görünüm altında).
	 */
	const PAGE = 'candar-demo';

	/**
	 * Yetki.
	 */
	const CAP = 'manage_options';

	/**
	 * Bildirimi kapatan kullanıcının metası (tema kimliği).
	 */
	const DISMISS = 'candar_toolkit_demo_notice';

	/**
	 * Kancaları kaydeder (yalnız yönetimde).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_candar_toolkit_demo_check', array( __CLASS__, 'check' ) );
		add_action( 'admin_post_candar_toolkit_demo_remove', array( __CLASS__, 'remove_form' ) );
		add_action( 'admin_post_candar_toolkit_demo_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'wp_ajax_candar_toolkit_demo_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_candar_toolkit_demo_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_candar_toolkit_demo_remove', array( __CLASS__, 'ajax_remove' ) );
		add_action( 'wp_ajax_candar_toolkit_demo_cancel', array( __CLASS__, 'ajax_cancel' ) );
	}

	/**
	 * Görünüm > Candar Demo Import.
	 */
	public static function menu(): void {
		add_theme_page( __( 'Candar Demo Import', 'candar-toolkit' ), __( 'Candar Demo Import', 'candar-toolkit' ), self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Ekran adresi.
	 */
	public static function url(): string {
		return admin_url( 'themes.php?page=' . self::PAGE );
	}

	/**
	 * Varlıklar (yalnız bu ekranda).
	 *
	 * @param string $hook Ekran kancası.
	 */
	public static function assets( $hook ): void {
		if ( 'appearance_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'candar-toolkit-admin', CANDAR_TOOLKIT_URL . 'assets/admin/admin.css', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/admin.css' ) );
		wp_enqueue_script( 'candar-toolkit-demo', CANDAR_TOOLKIT_URL . 'assets/admin/demo.js', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/demo.js' ), true );
		wp_localize_script(
			'candar-toolkit-demo',
			'candarToolkitDemo',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'candar_toolkit_demo' ),
				'url'   => self::url(),
				'i18n'  => array(
					'confirmSite'   => __( 'Tick the box to confirm that demo content may be added next to your existing content.', 'candar-toolkit' ),
					'confirmRemove' => __( 'Remove all demo content and restore the settings the demo changed? Content you added yourself is kept.', 'candar-toolkit' ),
					'starting'      => __( 'Starting...', 'candar-toolkit' ),
					'removing'      => __( 'Removing demo content...', 'candar-toolkit' ),
					'done'          => __( 'Demo content imported.', 'candar-toolkit' ),
					'removed'       => __( 'Demo content removed.', 'candar-toolkit' ),
					'failed'        => __( 'The import stopped:', 'candar-toolkit' ),
					'network'       => __( 'The connection to your site was interrupted. Click Continue to resume.', 'candar-toolkit' ),
					'continue'      => __( 'Continue', 'candar-toolkit' ),
					'reload'        => __( 'Show the result', 'candar-toolkit' ),
				),
			)
		);
	}

	/**
	 * Ekran.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$manifest = Source::manifest( false );
		$demo     = is_array( $manifest ) ? Source::pick( $manifest ) : null;
		Template::view(
			'admin/demo',
			array(
				'theme_id'  => Source::theme_id(),
				'theme'     => wp_get_theme( get_template() )->get( 'Name' ),
				'manifest'  => $manifest,
				'demo'      => $demo,
				'language'  => $demo ? Source::language( $demo ) : '',
				'problems'  => $demo ? Source::problems( $demo ) : array(),
				'state'     => Importer::state(),
				'job'       => Importer::job(),
				'has_any'   => Remover::has_anything(),
				'non_empty' => Importer::site_has_content(),
				'dev'       => Source::is_dev() ? Source::base() : '',
			)
		);
	}

	/**
	 * "Demoyu göster": manifest'i kullanıcının isteğiyle indirir.
	 */
	public static function check(): void {
		Request::verify( 'candar_toolkit_demo_check', self::CAP );
		$m = Source::manifest( true );
		if ( is_wp_error( $m ) ) {
			Notices::flash( $m->get_error_message(), 'error' );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Kaldır (JavaScript'siz form).
	 */
	public static function remove_form(): void {
		Request::verify( 'candar_toolkit_demo_remove', self::CAP );
		$done = Remover::all();
		Notices::flash( $done ? __( 'Demo content removed.', 'candar-toolkit' ) : __( 'Part of the demo content was removed. Click Remove again to finish.', 'candar-toolkit' ), $done ? 'success' : 'warning' );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Bilgi bildirimini kapatır (kullanıcı başına, tema başına).
	 */
	public static function dismiss(): void {
		Request::verify( 'candar_toolkit_demo_dismiss', self::CAP );
		update_user_meta( get_current_user_id(), self::DISMISS, Source::theme_id() );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * AJAX: içe aktarmayı başlatır (manifest önbellekte olmalı; kullanıcı demoyu görmüş ve onaylamış).
	 */
	public static function ajax_start(): void {
		Request::verify_ajax( 'candar_toolkit_demo', self::CAP );
		if ( ! Request::is_post() ) {
			wp_send_json_error( __( 'This action requires a form submission.', 'candar-toolkit' ), 405 );
		}
		$manifest = Source::manifest( false );
		$demo     = is_array( $manifest ) ? Source::pick( $manifest ) : null;
		if ( ! $demo ) {
			wp_send_json_error( __( 'No demo is available for this theme version. Reload the page and try again.', 'candar-toolkit' ), 400 );
		}
		if ( Source::problems( $demo ) ) {
			wp_send_json_error( __( 'The requirements for this demo are not met.', 'candar-toolkit' ), 400 );
		}
		if ( Importer::site_has_content() && '1' !== Request::value( 'confirm', 'post' ) ) {
			wp_send_json_error( __( 'Your site already has content. Confirm that demo content may be added next to it.', 'candar-toolkit' ), 400 );
		}
		$r = Importer::start( $demo, Source::language( $demo ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message(), 409 );
		}
		wp_send_json_success(
			array(
				'done'    => false,
				'percent' => 0,
				'label'   => __( 'Downloading the demo file...', 'candar-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: sıradaki adım.
	 */
	public static function ajax_step(): void {
		Request::verify_ajax( 'candar_toolkit_demo', self::CAP );
		if ( ! Request::is_post() ) {
			wp_send_json_error( __( 'This action requires a form submission.', 'candar-toolkit' ), 405 );
		}
		$r = Importer::step();
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message(), 'ctk_demo_busy' === $r->get_error_code() ? 409 : 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: kaldırma adımı.
	 */
	public static function ajax_remove(): void {
		Request::verify_ajax( 'candar_toolkit_demo', self::CAP );
		if ( ! Request::is_post() ) {
			wp_send_json_error( __( 'This action requires a form submission.', 'candar-toolkit' ), 405 );
		}
		wp_send_json_success( Remover::step() );
	}

	/**
	 * AJAX: yarım işi bırakır (oluşturulanlar "Kaldır" ile silinir).
	 */
	public static function ajax_cancel(): void {
		Request::verify_ajax( 'candar_toolkit_demo', self::CAP );
		if ( ! Request::is_post() ) {
			wp_send_json_error( __( 'This action requires a form submission.', 'candar-toolkit' ), 405 );
		}
		Importer::cancel();
		wp_send_json_success( array( 'done' => true ) );
	}

	/**
	 * Bilgi bildirimi: tema demosu var, içe aktarılmamış, kullanıcı kapatmamış (pano, Temalar, Eklentiler).
	 */
	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'themes' !== $screen->id || ! current_user_can( self::CAP ) ) {
			return;
		}
		$id = Source::theme_id();
		if ( '' === $id || Importer::state() || get_user_meta( get_current_user_id(), self::DISMISS, true ) === $id ) {
			return;
		}
		$theme = wp_get_theme( get_template() )->get( 'Name' );
		echo '<div class="notice notice-info ctk-demo-notice"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
		/* translators: %s: theme name. */
		echo esc_html( sprintf( __( 'Demo content for %s can be imported with one click.', 'candar-toolkit' ), $theme ) ) . ' ';
		echo '<a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Appearance > Candar Demo Import', 'candar-toolkit' ) . '</a> ';
		wp_nonce_field( 'candar_toolkit_demo_dismiss' );
		echo '<input type="hidden" name="action" value="candar_toolkit_demo_dismiss"><button type="submit" class="button">' . esc_html__( 'Dismiss', 'candar-toolkit' ) . '</button></p></form></div>';
	}
}
