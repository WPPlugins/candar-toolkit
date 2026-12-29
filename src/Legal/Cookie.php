<?php
/**
 * Çerez onayı (API §19.5, §11.3): Toolkit bandı ya da Complianz köprüsü, GA4 yalnız onayla, çerez tablosu ve künye tablosu verisi.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Legal;

use Candar\Toolkit\Core\FrontConfig;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Çerez onayı.
 */
final class Cookie {

	/** Tercih çerezi. */
	const COOKIE = 'candar_toolkit_consent';

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'banner' ), 20 );
	}

	/**
	 * Kip: auto, always, complianz, off.
	 */
	public static function mode(): string {
		$m = (string) Options::stored( Legal::SCREEN, 'cookie_mode', 'auto' );
		return in_array( $m, array( 'auto', 'always', 'complianz', 'off' ), true ) ? $m : 'auto';
	}

	/**
	 * Geçerli GA4 kimliği (Toolkit kipinde; yoksa '').
	 */
	public static function ga_id(): string {
		if ( ! in_array( self::mode(), array( 'auto', 'always' ), true ) ) {
			return '';
		}
		$id = strtoupper( trim( (string) Options::stored( Legal::SCREEN, 'ga_id', '' ) ) );
		return preg_match( '/^G-[A-Z0-9]{4,20}$/', $id ) ? $id : '';
	}

	/**
	 * Sitede onay isteyen analitik var mı (metinler ve tablo)?
	 */
	public static function analytics(): bool {
		return '' !== self::ga_id() || (bool) Options::stored( Legal::SCREEN, 'analytics_other', false );
	}

	/**
	 * Toolkit bandı etkin mi?
	 */
	public static function banner_active(): bool {
		$mode = self::mode();
		return 'always' === $mode || ( 'auto' === $mode && '' !== self::ga_id() );
	}

	/**
	 * Tercih penceresi var mı (Toolkit bandı ya da Complianz)?
	 */
	public static function has_dialog(): bool {
		return self::banner_active() || 'complianz' === self::mode();
	}

	/**
	 * Tercih bağlantısının öznitelikleri (API §9.4).
	 */
	public static function link_attrs(): string {
		return self::has_dialog() ? ' data-ctk-cookie-open' : '';
	}

	/**
	 * Betik ve ayar verisi.
	 */
	public static function enqueue(): void {
		if ( ! self::has_dialog() ) {
			return;
		}
		wp_enqueue_script(
			'candar-toolkit-cookie',
			CANDAR_TOOLKIT_URL . 'assets/front/cookie.js',
			array(),
			\Candar\Toolkit\Plugin::asset_ver( 'assets/front/cookie.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		if ( self::banner_active() && false === strpos( Template::locate( 'cookie-banner' ), get_template_directory() ) && false === strpos( Template::locate( 'cookie-banner' ), get_stylesheet_directory() ) ) {
			wp_enqueue_style( 'candar-toolkit-cookie-style', CANDAR_TOOLKIT_URL . 'assets/front/cookie.css', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/front/cookie.css' ) );
		}
		FrontConfig::set(
			'cookie',
			array(
				'mode'   => self::banner_active() ? 'toolkit' : 'complianz',
				'name'   => self::COOKIE,
				'days'   => 180,
				'ga'     => self::ga_id(),
				'secure' => is_ssl(),
			)
		);
	}

	/**
	 * Band ve pencere (cookie-banner şablonu).
	 */
	public static function banner(): void {
		if ( ! self::banner_active() || is_admin() ) {
			return;
		}
		Template::render(
			'cookie-banner',
			array(
				'analytics'  => '' !== self::ga_id(),
				'texts'      => array(
					'title'          => Legal::text( 'banner_title' ),
					'text'           => Legal::text( 'banner_text' ),
					'accept'         => Legal::text( 'banner_accept' ),
					'reject'         => Legal::text( 'banner_reject' ),
					'prefs'          => Legal::text( 'banner_prefs' ),
					'ok'             => Legal::text( 'banner_ok' ),
					'save'           => Legal::text( 'banner_save' ),
					'close'          => __( 'Close', 'candar-toolkit' ),
					'necessary'      => __( 'Necessary', 'candar-toolkit' ),
					'necessary_desc' => __( 'Needed for the site to work and to remember your choice. Always on.', 'candar-toolkit' ),
					'analytics'      => __( 'Analytics', 'candar-toolkit' ),
					'analytics_desc' => __( 'Shows us how the site is used (Google Analytics). Data goes to Google.', 'candar-toolkit' ),
					'policy'         => Legal::url( 'cookies' ) ? get_the_title( Legal::page_id( 'cookies' ) ) : '',
				),
				'policy_url' => Legal::url( 'cookies' ),
			)
		);
	}

	/**
	 * Çerez tablosu satırları.
	 */
	public static function rows(): array {
		$site = __( 'This site', 'candar-toolkit' );
		$rows = array();
		if ( self::banner_active() ) {
			$rows[] = array( self::COOKIE, $site, __( 'Stores your cookie choice', 'candar-toolkit' ), __( '180 days', 'candar-toolkit' ), 'necessary' );
		} elseif ( 'complianz' === self::mode() ) {
			$rows[] = array( 'cmplz_*', $site, __( 'Stores your cookie choices (Complianz)', 'candar-toolkit' ), __( '365 days', 'candar-toolkit' ), 'necessary' );
		}
		$rows[] = array( 'wordpress_test_cookie', $site, __( 'Checks that the browser accepts cookies (login page only)', 'candar-toolkit' ), __( 'Session', 'candar-toolkit' ), 'necessary' );
		$rows[] = array( 'wordpress_logged_in_*, wordpress_sec_*', $site, __( 'Keeps site managers logged in (only for users who log in)', 'candar-toolkit' ), __( 'Session or 14 days', 'candar-toolkit' ), 'necessary' );
		$rows[] = array( 'wp-settings-*', $site, __( 'Dashboard preferences of logged-in users', 'candar-toolkit' ), __( '1 year', 'candar-toolkit' ), 'necessary' );
		if ( self::analytics() ) {
			$ga     = self::ga_id();
			$rows[] = array( '_ga', 'Google', __( 'Tells visitors apart (Google Analytics)', 'candar-toolkit' ), __( '2 years', 'candar-toolkit' ), 'analytics' );
			$rows[] = array( '' !== $ga ? '_ga_' . substr( $ga, 2 ) : '_ga_*', 'Google', __( 'Keeps the visit state (Google Analytics)', 'candar-toolkit' ), __( '2 years', 'candar-toolkit' ), 'analytics' );
		}
		/**
		 * Çerez tablosu satırları.
		 *
		 * @param array  $rows Satırlar: array( ad, sağlayıcı, amaç, süre, tür ).
		 * @param string $mode Kip.
		 */
		$rows = apply_filters( 'candar_toolkit/cookies', $rows, self::mode() );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( is_array( $r ) && count( $r ) >= 5 ) {
				$r     = array_values( $r );
				$out[] = array(
					'name'     => (string) $r[0],
					'provider' => (string) $r[1],
					'purpose'  => (string) $r[2],
					'duration' => (string) $r[3],
					'type'     => 'analytics' === $r[4] ? 'analytics' : 'necessary',
				);
			}
		}
		return $out;
	}

	/**
	 * Künye tablosu satırları (şirket bilgisi; boş satır yok).
	 */
	public static function imprint_rows(): array {
		$map = array(
			'legal_name'  => array( __( 'Legal name', 'candar-toolkit' ), 'text' ),
			'address'     => array( __( 'Address', 'candar-toolkit' ), 'text' ),
			'registry_no' => array( __( 'Trade registry number', 'candar-toolkit' ), 'text' ),
			'mersis'      => array( __( 'MERSIS number', 'candar-toolkit' ), 'text' ),
			'tax_office'  => array( __( 'Tax office', 'candar-toolkit' ), 'text' ),
			'tax_no'      => array( __( 'Tax number', 'candar-toolkit' ), 'text' ),
			'phone'       => array( __( 'Phone', 'candar-toolkit' ), 'phone' ),
			'email'       => array( __( 'Email', 'candar-toolkit' ), 'email' ),
			'website'     => array( __( 'Company website', 'candar-toolkit' ), 'url' ),
		);
		$out = array();
		foreach ( $map as $key => $m ) {
			$value = Company::get( $key );
			if ( 'legal_name' === $key && '' === $value ) {
				$value = Company::get( 'short_name' );
			}
			if ( '' !== $value ) {
				$out[] = array(
					'key'   => $key,
					'label' => $m[0],
					'value' => $value,
					'type'  => $m[1],
				);
			}
		}
		return $out;
	}

	/**
	 * Toolkit'in yasal bloklarının şablon verisi (Blocks\Registry::render ekler; API §10.1).
	 *
	 * @param string $name Blok adı (imprint-table, cookie-table).
	 */
	public static function table_args( string $name ): array {
		if ( 'imprint-table' === $name ) {
			return array( 'rows' => self::imprint_rows() );
		}
		if ( 'cookie-table' === $name ) {
			return array(
				'rows'         => self::rows(),
				'mode'         => self::banner_active() ? 'toolkit' : ( 'complianz' === self::mode() ? 'complianz' : 'off' ),
				'button'       => self::has_dialog() ? Legal::text( 'cookie_link_text' ) : '',
				'button_attrs' => self::link_attrs(),
			);
		}
		return array();
	}
}
