<?php
/**
 * Candar > Company details (API §19.4): yasal sayfalar, künye tablosu ve temaların "company:" devralması için şirket bilgisi.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Legal;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Şirket bilgisi.
 */
final class Company {

	/** Ekran kimliği. */
	const SCREEN = 'company';

	/** Alanlar (API §9.1 sırası). */
	const KEYS = array( 'legal_name', 'short_name', 'address', 'registry_no', 'mersis', 'tax_office', 'tax_no', 'phone', 'email', 'kvkk_email', 'website', 'site_name', 'brand_note', 'brand_names' );

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		Definition::add_common_screens( array( __CLASS__, 'screens' ) );
	}

	/**
	 * Değer (girilmemiş = '').
	 *
	 * @param string $key Anahtar.
	 */
	public static function get( string $key ): string {
		$v = Options::stored( self::SCREEN, $key, '' );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	/**
	 * Girilmiş değerler.
	 */
	public static function all(): array {
		$out = array();
		foreach ( Options::raw( self::SCREEN ) as $k => $v ) {
			if ( in_array( $k, self::KEYS, true ) && is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$out[ $k ] = trim( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Site adı (boşsa alan adı).
	 */
	public static function site_name(): string {
		$name = self::get( 'site_name' );
		if ( '' === $name ) {
			$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$name = is_string( $host ) ? preg_replace( '/^www\./', '', $host ) : '';
		}
		return (string) $name;
	}

	/**
	 * Unvan (tam yoksa kısa, o da yoksa site adı).
	 */
	public static function name(): string {
		foreach ( array( 'legal_name', 'short_name' ) as $k ) {
			if ( '' !== self::get( $k ) ) {
				return self::get( $k );
			}
		}
		return get_bloginfo( 'name' );
	}

	/**
	 * Başvuru e-postası (KVKK; boşsa genel e-posta).
	 */
	public static function request_email(): string {
		return '' !== self::get( 'kvkk_email' ) ? self::get( 'kvkk_email' ) : self::get( 'email' );
	}

	/**
	 * Ekran (ortak; API §19.4).
	 */
	public static function screens(): array {
		$text = static function ( string $label, string $desc = '', int $width = 6 ): array {
			return array(
				'type'  => 'text',
				'label' => $label,
				'desc'  => $desc,
				'width' => $width,
			);
		};
		return array(
			self::SCREEN => array(
				'title'      => __( 'Company details', 'candar-toolkit' ),
				'menu'       => __( 'Company details', 'candar-toolkit' ),
				'intro'      => __( 'Used in the legal pages, the imprint table and, if the theme asks for it, in the header, footer and contact sections. Empty fields are left out.', 'candar-toolkit' ),
				'capability' => 'manage_options',
				'sections'   => array(
					array(
						'title'  => __( 'Company', 'candar-toolkit' ),
						'fields' => array(
							'legal_name'  => $text( __( 'Legal name', 'candar-toolkit' ), __( 'Full name as registered, e.g. "Example Teknoloji Ltd. Şti."', 'candar-toolkit' ), 8 ),
							'short_name'  => $text( __( 'Short name', 'candar-toolkit' ), '', 4 ),
							'address'     => array(
								'type'  => 'textarea',
								'label' => __( 'Address', 'candar-toolkit' ),
								'rows'  => 3,
							),
							'registry_no' => $text( __( 'Trade registry number', 'candar-toolkit' ), '', 4 ),
							'mersis'      => $text( __( 'MERSIS number', 'candar-toolkit' ), '', 4 ),
							'tax_office'  => $text( __( 'Tax office', 'candar-toolkit' ), '', 4 ),
							'tax_no'      => $text( __( 'Tax number', 'candar-toolkit' ), '', 4 ),
						),
					),
					array(
						'title'  => __( 'Contact', 'candar-toolkit' ),
						'fields' => array(
							'phone'      => $text( __( 'Phone', 'candar-toolkit' ), '', 4 ),
							'email'      => array(
								'type'  => 'email',
								'label' => __( 'Email', 'candar-toolkit' ),
								'width' => 4,
							),
							'kvkk_email' => array(
								'type'  => 'email',
								'label' => __( 'Email for data requests', 'candar-toolkit' ),
								'desc'  => __( 'Where people send requests about their personal data (KVKK / GDPR). Empty = the email above.', 'candar-toolkit' ),
								'width' => 4,
							),
							'website'    => array(
								'type'  => 'url',
								'label' => __( 'Company website', 'candar-toolkit' ),
								'desc'  => __( 'If the company has a main website other than this one.', 'candar-toolkit' ),
								'width' => 6,
							),
							'site_name'  => $text( __( 'Name of this site', 'candar-toolkit' ), __( 'Empty = the domain name.', 'candar-toolkit' ) ),
						),
					),
					array(
						'title'  => __( 'Brands', 'candar-toolkit' ),
						'fields' => array(
							'brand_names' => $text( __( 'Brands on the site', 'candar-toolkit' ), __( 'Product brands of other companies shown on the site, separated by commas. Mentioned in the imprint and the disclaimer.', 'candar-toolkit' ), 12 ),
							'brand_note'  => array(
								'type'  => 'textarea',
								'label' => __( 'Brand note', 'candar-toolkit' ),
								'desc'  => __( 'A sentence for the imprint, e.g. about being an authorised reseller. {short} = short name.', 'candar-toolkit' ),
								'rows'  => 2,
							),
						),
					),
				),
			),
		);
	}
}
