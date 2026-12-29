<?php
/**
 * Güvenlik modülü (API §19.1): ayarsız korumalar her zaman, ayarlar Candar > Security ekranında.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Önyükleme ve ekran.
 */
final class Security {

	/** Ekran kimliği. */
	const SCREEN = 'security';

	/** Varsayılanlar (standart §3.8). Ekran tanımı da bunları kullanır; init öncesi okumalar tanımı kurmaz. */
	const DEFAULTS = array(
		'headers'          => true,
		'hsts'             => false,
		'csp'              => 'off',
		'csp_sources'      => array(),
		'login_limit'      => true,
		'login_attempts'   => 5,
		'login_minutes'    => 15,
		'login_generic'    => true,
		'login_email_only' => false,
		'app_passwords'    => false,
		'xmlrpc_off'       => true,
		'comments'         => 'wp',
		'server_rules'     => true,
	);

	/**
	 * Kancaları kaydeder (eklenti yüklenirken).
	 */
	public static function register(): void {
		Definition::add_common_screens( array( __CLASS__, 'screens' ) );
		Always::register();
		Headers::register();
		Login::register();
		Hardening::register();
		Htaccess::register();
		if ( is_admin() ) {
			Status::register();
			add_action( 'candar_toolkit/settings_saved', array( __CLASS__, 'saved' ), 10, 1 );
		}
	}

	/**
	 * Ayar değeri (init öncesi de okunur: kayıtlı ham değer, yoksa varsayılan).
	 *
	 * @param string $key Alan anahtarı.
	 * @return mixed
	 */
	public static function opt( string $key ) {
		$default = array_key_exists( $key, self::DEFAULTS ) ? self::DEFAULTS[ $key ] : null;
		$value   = Options::stored( self::SCREEN, $key, $default );
		if ( is_bool( $default ) ) {
			return (bool) $value;
		}
		if ( is_int( $default ) ) {
			return max( 1, (int) $value );
		}
		if ( is_array( $default ) ) {
			return is_array( $value ) ? $value : array();
		}
		return is_scalar( $value ) ? (string) $value : $default;
	}

	/**
	 * Kayıttan sonra: sunucu kuralları ve sayfa önbelleği.
	 *
	 * @param string $screen Ekran.
	 */
	public static function saved( $screen ): void {
		if ( self::SCREEN !== $screen ) {
			return;
		}
		Htaccess::sync( true );
		self::purge_cache();
	}

	/**
	 * LiteSpeed sayfa önbelleğini temizler (yoksa önbellekteki sayfalarda eski başlıklar kalır).
	 */
	public static function purge_cache(): void {
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache'in kendi kancası.
		}
	}

	/**
	 * Ekran (ortak; API §19.1).
	 */
	public static function screens(): array {
		$d = self::DEFAULTS;
		return array(
			self::SCREEN => array(
				'title'      => __( 'Security', 'candar-toolkit' ),
				'intro'      => __( 'Some protections are always on and have no settings: no WordPress version in the page source, no PHP version header, no user names in pages, feeds and the REST API for visitors, no file editing in the dashboard. The settings below belong to the site and stay when you switch themes.', 'candar-toolkit' ),
				'capability' => 'manage_options',
				'sections'   => array(
					array(
						'title'  => __( 'Security headers', 'candar-toolkit' ),
						'tab'    => __( 'Headers', 'candar-toolkit' ),
						'id'     => 'headers',
						'fields' => array(
							'headers' => array(
								'type'     => 'checkbox',
								'label'    => __( 'Basic headers', 'candar-toolkit' ),
								'on_label' => __( 'Send the basic security headers', 'candar-toolkit' ),
								'desc'     => __( 'X-Content-Type-Options, X-Frame-Options (same site only), Referrer-Policy and Permissions-Policy (camera, microphone, location and payment off).', 'candar-toolkit' ),
								'default'  => $d['headers'],
							),
							'hsts'    => array(
								'type'     => 'checkbox',
								'label'    => __( 'HSTS', 'candar-toolkit' ),
								'on_label' => __( 'Tell browsers to use only HTTPS for one year', 'candar-toolkit' ),
								'desc'     => __( 'Only when the site has a permanent SSL certificate. Leave it off if the server or the host already sends this header.', 'candar-toolkit' ),
								'default'  => $d['hsts'],
							),
						),
					),
					array(
						'title'  => __( 'Content Security Policy', 'candar-toolkit' ),
						'desc'   => __( 'Lets the browser run only the scripts of this site. Applies to visitors who are not logged in. Try "Report only" first and check the browser console on every page type.', 'candar-toolkit' ),
						'fields' => array(
							'csp'         => array(
								'type'    => 'radio',
								'label'   => __( 'Mode', 'candar-toolkit' ),
								'options' => array(
									'off'    => __( 'Off', 'candar-toolkit' ),
									'report' => __( 'Report only (nothing is blocked)', 'candar-toolkit' ),
									'on'     => __( 'On', 'candar-toolkit' ),
								),
								'default' => $d['csp'],
							),
							'csp_sources' => array(
								'type'      => 'repeater',
								'label'     => __( 'Other allowed addresses', 'candar-toolkit' ),
								'desc'      => __( 'Services the site loads scripts, styles, fonts, frames or data from, e.g. https://www.youtube.com. Only the https origin is kept. Google Analytics addresses are added by itself when it is set in Legal pages.', 'candar-toolkit' ),
								'add_label' => __( 'Add address', 'candar-toolkit' ),
								'compact'   => true,
								'max'       => 30,
								'show_if'   => array( 'csp', 'off', '!=' ),
								'fields'    => array(
									'url' => array(
										'type'        => 'text',
										'label'       => __( 'Address', 'candar-toolkit' ),
										'placeholder' => 'https://example.com',
										'width'       => 12,
									),
								),
							),
						),
					),
					array(
						'title'  => __( 'Failed logins', 'candar-toolkit' ),
						'tab'    => __( 'Login', 'candar-toolkit' ),
						'id'     => 'login',
						'fields' => array(
							'login_limit'    => array(
								'type'     => 'checkbox',
								'label'    => __( 'Limit', 'candar-toolkit' ),
								'on_label' => __( 'Lock an address after too many failed logins', 'candar-toolkit' ),
								'desc'     => __( 'While locked, even the right password is refused.', 'candar-toolkit' ),
								'default'  => $d['login_limit'],
							),
							'login_attempts' => array(
								'type'    => 'number',
								'label'   => __( 'Attempts', 'candar-toolkit' ),
								'min'     => 2,
								'max'     => 50,
								'default' => $d['login_attempts'],
								'width'   => 3,
								'show_if' => array( 'login_limit', true ),
							),
							'login_minutes'  => array(
								'type'    => 'number',
								'label'   => __( 'Lock time (minutes)', 'candar-toolkit' ),
								'min'     => 1,
								'max'     => 1440,
								'default' => $d['login_minutes'],
								'width'   => 3,
								'show_if' => array( 'login_limit', true ),
							),
						),
					),
					array(
						'title'  => __( 'Login form', 'candar-toolkit' ),
						'fields' => array(
							'login_email_only' => array(
								'type'     => 'checkbox',
								'label'    => __( 'Email only', 'candar-toolkit' ),
								'on_label' => __( 'Log in with the email address only, not the user name', 'candar-toolkit' ),
								'desc'     => __( 'User names stay hidden; a leaked user name is of no use for logging in.', 'candar-toolkit' ),
								'default'  => $d['login_email_only'],
							),
							'login_generic'    => array(
								'type'     => 'checkbox',
								'label'    => __( 'Error message', 'candar-toolkit' ),
								'on_label' => __( 'One error message for a wrong address and a wrong password', 'candar-toolkit' ),
								'desc'     => __( 'The login and password reset forms do not reveal whether an account exists.', 'candar-toolkit' ),
								'default'  => $d['login_generic'],
							),
							'app_passwords'    => array(
								'type'     => 'checkbox',
								'label'    => __( 'Application passwords', 'candar-toolkit' ),
								'on_label' => __( 'Allow application passwords', 'candar-toolkit' ),
								'desc'     => __( 'Needed only for mobile apps or outside services that connect to the site.', 'candar-toolkit' ),
								'default'  => $d['app_passwords'],
							),
						),
					),
					array(
						'title'  => __( 'Hardening', 'candar-toolkit' ),
						'tab'    => __( 'Hardening', 'candar-toolkit' ),
						'id'     => 'hardening',
						'fields' => array(
							'xmlrpc_off'   => array(
								'type'     => 'checkbox',
								'label'    => __( 'XML-RPC', 'candar-toolkit' ),
								'on_label' => __( 'Turn off XML-RPC', 'candar-toolkit' ),
								'desc'     => __( 'Old remote publishing interface, often used for password guessing. Jetpack and some old apps need it.', 'candar-toolkit' ),
								'default'  => $d['xmlrpc_off'],
							),
							'comments'     => array(
								'type'    => 'radio',
								'label'   => __( 'Comments', 'candar-toolkit' ),
								'options' => array(
									'wp'  => __( 'As in Settings > Discussion', 'candar-toolkit' ),
									'off' => __( 'Off everywhere (forms, feeds, REST API)', 'candar-toolkit' ),
								),
								'default' => $d['comments'],
							),
							'server_rules' => array(
								'type'     => 'checkbox',
								'label'    => __( 'Server rules', 'candar-toolkit' ),
								'on_label' => __( 'Write protective rules to .htaccess', 'candar-toolkit' ),
								'desc'     => __( 'Apache and LiteSpeed: blocks wp-config.php, readme.html, license.txt, log files and PHP files in wp-includes; PHP does not run in the uploads folder. The site is tested after writing and the old file is restored on error. Removed when Candar Toolkit is turned off.', 'candar-toolkit' ),
								'default'  => $d['server_rules'],
							),
						),
					),
					array(
						'title'  => __( 'Status', 'candar-toolkit' ),
						'tab'    => __( 'Status', 'candar-toolkit' ),
						'id'     => 'status',
						'desc'   => __( 'Accounts whose user name shows up as their public name, the state of the server rules, and a check that looks at the site the way a visitor does.', 'candar-toolkit' ),
						'fields' => array(),
					),
				),
			),
		);
	}
}
