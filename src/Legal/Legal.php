<?php
/**
 * Candar > Legal pages (API §19.5): sayfa seçimi, çerez onayı ayarları, "Sayfaları oluştur" ve alt bilgi bağlantıları.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Legal;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Yasal sayfalar.
 */
final class Legal {

	/** Ekran kimliği. */
	const SCREEN = 'legal';

	/** Sayfa türleri (alt bilgi sırası). */
	const KINDS = array( 'kvkk', 'cookies', 'privacy', 'imprint', 'disclaimer' );

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		Definition::add_common_screens( array( __CLASS__, 'screens' ) );
		Cookie::register();
		if ( is_admin() ) {
			add_action( 'candar_toolkit/screen_panel', array( __CLASS__, 'panel' ), 10, 2 );
			add_action( 'candar_toolkit/screen_action', array( __CLASS__, 'action' ), 10, 2 );
		}
	}

	/**
	 * Türün etiketi (yönetim ekranı).
	 *
	 * @param string $kind Tür.
	 */
	public static function label( string $kind ): string {
		$labels = array(
			'kvkk'       => __( 'KVKK notice (Turkey)', 'candar-toolkit' ),
			'cookies'    => __( 'Cookie policy', 'candar-toolkit' ),
			'privacy'    => __( 'Privacy notice', 'candar-toolkit' ),
			'imprint'    => __( 'Imprint', 'candar-toolkit' ),
			'disclaimer' => __( 'Disclaimer', 'candar-toolkit' ),
		);
		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
	}

	/**
	 * Seçili sayfanın kimliği (yoksa 0).
	 *
	 * @param string $kind Tür.
	 */
	public static function page_id( string $kind ): int {
		$id = (int) Options::stored( self::SCREEN, 'page_' . $kind, 0 );
		return $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Yayındaki seçili sayfanın adresi (API §9.4 candar_toolkit_legal_url()).
	 *
	 * @param string $kind Tür.
	 */
	public static function url( string $kind ): string {
		$id = self::page_id( $kind );
		return $id && 'publish' === get_post_status( $id ) && '' === (string) get_post_field( 'post_password', $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Alt bilgi satırı (API §9.4 candar_toolkit_legal_links()).
	 */
	public static function links(): array {
		$out = array();
		foreach ( self::KINDS as $kind ) {
			$url = self::url( $kind );
			if ( '' !== $url ) {
				$out[] = array(
					'kind'  => $kind,
					'title' => get_the_title( self::page_id( $kind ) ),
					'url'   => $url,
					'attrs' => '',
				);
			}
			if ( 'cookies' === $kind && Cookie::has_dialog() ) {
				$out[] = array(
					'kind'  => 'cookie-settings',
					'title' => self::text( 'cookie_link_text' ),
					'url'   => ( '' !== $url ? $url : '' ) . '#cookie-settings',
					'attrs' => Cookie::link_attrs(),
				);
			}
		}
		return $out;
	}

	/**
	 * Metin ayarı (boşsa varsayılan).
	 *
	 * @param string $key Alan.
	 */
	public static function text( string $key ): string {
		$v = Options::screen_value( self::SCREEN, $key, '' );
		$v = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $v ) {
			$conf   = Definition::screen( self::SCREEN );
			$fields = $conf ? Definition::screen_fields( $conf ) : array();
			$v      = isset( $fields[ $key ]['default'] ) && is_scalar( $fields[ $key ]['default'] ) ? (string) $fields[ $key ]['default'] : '';
		}
		return $v;
	}

	/**
	 * Ekran (ortak; API §19.5).
	 */
	public static function screens(): array {
		$pages = array();
		foreach ( self::KINDS as $kind ) {
			$pages[ 'page_' . $kind ] = array(
				'type'  => 'page',
				'label' => self::label( $kind ),
				'width' => 6,
			);
		}
		$pages['retention_years']  = array(
			'type'    => 'number',
			'label'   => __( 'Keep contact records for (years)', 'candar-toolkit' ),
			'min'     => 1,
			'max'     => 20,
			'default' => 2,
			'width'   => 3,
		);
		$pages['cookie_link_text'] = array(
			'type'          => 'text',
			'label'         => __( 'Cookie settings link', 'candar-toolkit' ),
			'desc'          => __( 'Text of the link in the footer that opens the cookie choices.', 'candar-toolkit' ),
			'default'       => __( 'Cookie settings', 'candar-toolkit' ),
			'empty_default' => true,
			'width'         => 6,
		);
		$text                      = static function ( string $label, string $fallback, int $width = 4 ): array {
			return array(
				'type'          => 'text',
				'label'         => $label,
				'default'       => $fallback,
				'empty_default' => true,
				'width'         => $width,
			);
		};
		return array(
			self::SCREEN => array(
				'title'      => __( 'Legal pages', 'candar-toolkit' ),
				'intro'      => __( 'KVKK notice, cookie policy, privacy notice, imprint and disclaimer, the footer links to them and the cookie consent banner. The page texts are templates: have them checked by a lawyer.', 'candar-toolkit' ),
				'capability' => 'manage_options',
				'sections'   => array(
					array(
						'title'  => __( 'Pages', 'candar-toolkit' ),
						'tab'    => __( 'Pages', 'candar-toolkit' ),
						'id'     => 'pages',
						'desc'   => __( 'Selected and published pages are linked in the footer of Candar themes. Empty = not linked; "Create pages" fills in the selection.', 'candar-toolkit' ),
						'fields' => $pages,
					),
					array(
						'title'  => __( 'Cookie consent', 'candar-toolkit' ),
						'tab'    => __( 'Cookie consent', 'candar-toolkit' ),
						'id'     => 'cookies',
						'fields' => array(
							'cookie_mode'     => array(
								'type'    => 'radio',
								'label'   => __( 'Consent banner', 'candar-toolkit' ),
								'options' => array(
									'auto'      => __( 'Automatic: only when Google Analytics is set below', 'candar-toolkit' ),
									'always'    => __( 'Always', 'candar-toolkit' ),
									'complianz' => __( 'The Complianz plugin handles consent', 'candar-toolkit' ),
									'off'       => __( 'Off', 'candar-toolkit' ),
								),
								'default' => 'auto',
							),
							'ga_id'           => array(
								'type'        => 'text',
								'label'       => __( 'Google Analytics 4 measurement ID', 'candar-toolkit' ),
								'desc'        => __( 'Analytics loads only after the visitor accepts it. Data then goes to Google. Leave empty if another plugin (Site Kit) adds Analytics.', 'candar-toolkit' ),
								'placeholder' => 'G-XXXXXXXXXX',
								'width'       => 4,
								'show_if'     => array( 'cookie_mode', array( 'auto', 'always' ) ),
							),
							'analytics_other' => array(
								'type'     => 'checkbox',
								'label'    => __( 'Analytics from another plugin', 'candar-toolkit' ),
								'on_label' => __( 'Another plugin adds Google Analytics (for example Site Kit)', 'candar-toolkit' ),
								'desc'     => __( 'The legal texts and the cookie table then mention analytics cookies.', 'candar-toolkit' ),
								'default'  => false,
							),
						),
					),
					array(
						'title'   => __( 'Banner texts', 'candar-toolkit' ),
						'show_if' => array( 'cookie_mode', array( 'auto', 'always' ) ),
						'fields'  => array(
							'banner_title'  => $text( __( 'Title', 'candar-toolkit' ), __( 'Cookies', 'candar-toolkit' ), 6 ),
							'banner_text'   => array(
								'type'          => 'textarea',
								'label'         => __( 'Text', 'candar-toolkit' ),
								'rows'          => 2,
								'default'       => __( 'We use cookies that the site needs to work. With your permission we also use analytics cookies to see how the site is used.', 'candar-toolkit' ),
								'empty_default' => true,
							),
							'banner_accept' => $text( __( '"Accept" button', 'candar-toolkit' ), __( 'Accept', 'candar-toolkit' ) ),
							'banner_reject' => $text( __( '"Reject" button', 'candar-toolkit' ), __( 'Reject', 'candar-toolkit' ) ),
							'banner_prefs'  => $text( __( '"Preferences" button', 'candar-toolkit' ), __( 'Preferences', 'candar-toolkit' ) ),
							'banner_ok'     => $text( __( '"OK" button (no analytics)', 'candar-toolkit' ), __( 'OK', 'candar-toolkit' ) ),
							'banner_save'   => $text( __( '"Save" button', 'candar-toolkit' ), __( 'Save choices', 'candar-toolkit' ) ),
						),
					),
					array(
						'title'  => __( 'Create pages', 'candar-toolkit' ),
						'tab'    => __( 'Create pages', 'candar-toolkit' ),
						'id'     => 'create',
						'desc'   => __( 'Writes the texts with the details from Company details. Pages edited by hand are not ticked; the old text stays in the page revisions.', 'candar-toolkit' ),
						'fields' => array(),
					),
				),
			),
		);
	}

	/**
	 * Durum etiketi.
	 *
	 * @param string $status Durum.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'missing' => __( 'No page', 'candar-toolkit' ),
			'demo'    => __( 'Demo placeholder', 'candar-toolkit' ),
			'toolkit' => __( 'Candar Toolkit text', 'candar-toolkit' ),
			'edited'  => __( 'Edited by hand', 'candar-toolkit' ),
			'changed' => __( 'Settings changed since written', 'candar-toolkit' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * "Create pages" sekmesi.
	 *
	 * @param string $screen Ekran.
	 * @param string $tab    Sekme.
	 */
	public static function panel( $screen, $tab ): void {
		if ( self::SCREEN !== $screen || 'create' !== $tab ) {
			return;
		}
		$missing = array();
		if ( '' === Company::get( 'legal_name' ) && '' === Company::get( 'short_name' ) ) {
			$missing[] = __( 'legal name', 'candar-toolkit' );
		}
		if ( '' === Company::request_email() ) {
			$missing[] = __( 'email', 'candar-toolkit' );
		}
		echo '<div class="ctk-card">';
		if ( $missing ) {
			echo '<p class="ctk-bad">' . esc_html(
				sprintf(
					/* translators: %s: missing fields. */
					__( 'Fill in Company details first: %s.', 'candar-toolkit' ),
					implode( ', ', $missing )
				)
			) . ' <a href="' . esc_url( admin_url( 'admin.php?page=candar-company' ) ) . '">' . esc_html__( 'Company details', 'candar-toolkit' ) . '</a></p>';
		}
		echo '<table class="widefat striped ctk-legal-table"><thead><tr><td class="check-column"></td><th>' . esc_html__( 'Page', 'candar-toolkit' ) . '</th><th>' . esc_html__( 'Status', 'candar-toolkit' ) . '</th></tr></thead><tbody>';
		foreach ( self::KINDS as $kind ) {
			$target = Writer::target( $kind );
			$status = Writer::status( $kind, $target );
			$tick   = in_array( $status, array( 'missing', 'demo', 'changed' ), true );
			$page   = $target ? '<a href="' . esc_url( (string) get_edit_post_link( $target ) ) . '">' . esc_html( get_the_title( $target ) ) . '</a>' : '';
			echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ctk_legal[]" value="' . esc_attr( $kind ) . '" id="ctk-legal-' . esc_attr( $kind ) . '"' . checked( $tick, true, false ) . '></th>';
			echo wp_kses( '<td><label for="ctk-legal-' . esc_attr( $kind ) . '"><strong>' . esc_html( self::label( $kind ) ) . '</strong></label>' . ( '' !== $page ? '<br>' . $page : '' ) . '</td>', \Candar\Toolkit\Core\Kses::ui() );
			echo '<td class="ctk-legal-' . esc_attr( $status ) . '">' . esc_html( self::status_label( $status ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Language of the texts: the site language (Turkish for Turkish sites, English otherwise). The imprint and cookie tables stay up to date by themselves.', 'candar-toolkit' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary" name="ctk_do" value="legal_create"' . disabled( (bool) $missing, true, false ) . '>' . esc_html__( 'Save and write the selected pages', 'candar-toolkit' ) . '</button></p></div>';
	}

	/**
	 * "Save and write the selected pages".
	 *
	 * @param string $screen Ekran.
	 * @param string $action Düğme.
	 */
	public static function action( $screen, $action ): void {
		if ( self::SCREEN !== $screen || 'legal_create' !== $action || ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			return;
		}
		$kinds = array_values( array_intersect( self::KINDS, Request::values( 'ctk_legal', 'post', 10 ) ) );
		if ( ! $kinds ) {
			Notices::flash( __( 'No page was selected.', 'candar-toolkit' ), 'info' );
		} else {
			$result = Writer::create( $kinds );
			if ( is_wp_error( $result ) ) {
				Notices::flash( $result->get_error_message(), 'error' );
			} else {
				/* translators: %d: number of pages. */
				Notices::flash( sprintf( _n( '%d page written.', '%d pages written.', $result, 'candar-toolkit' ), $result ) );
			}
		}
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				return preg_replace( '/#.*$/', '', (string) $location ) . '#tab-create';
			}
		);
	}
}
