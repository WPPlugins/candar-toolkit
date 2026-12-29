<?php
/**
 * Yasal sayfa metinlerini yazar (API §19.5): bağlam, blok işaretlemesi, durum ve parmak izi.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Legal;

use Candar\Toolkit\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Sayfa yazıcı.
 */
final class Writer {

	/** Parmak izi metası. */
	const PRINT_META = '_candar_toolkit_legal_print';

	/**
	 * Metin dili: tr ya da en.
	 */
	public static function lang(): string {
		return 0 === strpos( (string) get_locale(), 'tr' ) ? 'tr' : 'en';
	}

	/**
	 * Dilin metin işlevleri.
	 *
	 * @return callable[]
	 */
	private static function templates(): array {
		$list = include CANDAR_TOOLKIT_DIR . 'data/legal/' . self::lang() . '.php';
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Türün metni: array( title, slug, items ).
	 *
	 * @param string $kind Tür.
	 * @param array  $c    Bağlam.
	 */
	public static function template( string $kind, array $c ): array {
		$t = self::templates();
		return isset( $t[ $kind ] ) && is_callable( $t[ $kind ] ) ? (array) call_user_func( $t[ $kind ], $c ) : array();
	}

	/**
	 * Hedef sayfa: seçili, yoksa aynı kısa adlı sayfa, o da yoksa 0.
	 *
	 * @param string $kind Tür.
	 */
	public static function target( string $kind ): int {
		$id = Legal::page_id( $kind );
		if ( $id ) {
			return $id;
		}
		$tpl = self::template( $kind, self::context() );
		$p   = ! empty( $tpl['slug'] ) ? get_page_by_path( $tpl['slug'] ) : null;
		return $p instanceof \WP_Post && 'trash' !== $p->post_status ? (int) $p->ID : 0;
	}

	/**
	 * Tarih (metin dilinde ay adıyla).
	 */
	private static function date(): string {
		$tr = array( 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık' );
		$en = array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );
		$m  = (int) wp_date( 'n' ) - 1;
		return 'tr' === self::lang() ? wp_date( 'j' ) . ' ' . $tr[ $m ] . ' ' . wp_date( 'Y' ) : $en[ $m ] . ' ' . wp_date( 'j, Y' );
	}

	/**
	 * Metinlerin bağlamı.
	 */
	public static function context(): array {
		$address = preg_replace( '/\s*\R\s*/u', ', ', Company::get( 'address' ) );
		$email   = Company::get( 'email' );
		return array(
			'lang'          => self::lang(),
			'date'          => self::date(),
			'name'          => Company::name(),
			'short'         => '' !== Company::get( 'short_name' ) ? Company::get( 'short_name' ) : Company::name(),
			'site'          => Company::site_name(),
			'address'       => (string) $address,
			'phone'         => Company::get( 'phone' ),
			'request_email' => Company::request_email(),
			'email_any'     => '' !== $email ? $email : Company::request_email(),
			'years'         => (string) max( 1, (int) Options::screen_value( Legal::SCREEN, 'retention_years', 2 ) ),
			'brands'        => Company::get( 'brand_names' ),
			'brand_note'    => str_replace( '{short}', '' !== Company::get( 'short_name' ) ? Company::get( 'short_name' ) : Company::name(), Company::get( 'brand_note' ) ),
			'cookie_link'   => Legal::text( 'cookie_link_text' ),
			'analytics'     => Cookie::analytics(),
			'consent'       => Cookie::has_dialog(),
			'catalog'       => class_exists( 'WooCommerce' ),
		);
	}

	/**
	 * Koşul imzası (tarih ve adresler hariç): değişince sayfa "ayar değişti" olur.
	 *
	 * @param array $c Bağlam.
	 */
	private static function signature( array $c ): string {
		unset( $c['date'] );
		return substr( md5( (string) wp_json_encode( $c ) ), 0, 12 );
	}

	/**
	 * Türün durumu: missing, demo, toolkit, edited, changed.
	 *
	 * @param string $kind Tür.
	 * @param int    $id   Sayfa (0 = yok).
	 */
	public static function status( string $kind, int $id ): string {
		if ( ! $id ) {
			return 'missing';
		}
		if ( '' !== (string) get_post_meta( $id, '_candar_toolkit_demo', true ) ) {
			return 'demo';
		}
		$print = explode( '|', (string) get_post_meta( $id, self::PRINT_META, true ) );
		if ( 3 !== count( $print ) || $print[0] !== $kind || md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) !== $print[1] ) {
			return 'edited';
		}
		return self::signature( self::context() ) === $print[2] ? 'toolkit' : 'changed';
	}

	/**
	 * Seçilen türlerin sayfalarını yazar: önce hepsi var edilir, sonra içerik (iç bağlantılar gerçek adreslerle).
	 *
	 * @param string[] $kinds Türler.
	 * @return int|\WP_Error Yazılan sayfa sayısı.
	 */
	public static function create( array $kinds ) {
		$c = self::context();
		if ( '' === $c['request_email'] || ( '' === Company::get( 'legal_name' ) && '' === Company::get( 'short_name' ) ) ) {
			return new \WP_Error( 'candar_toolkit_company', __( 'Fill in the legal name and the email in Company details first.', 'candar-toolkit' ) );
		}
		$ids = array();
		$raw = Options::raw( Legal::SCREEN );
		foreach ( $kinds as $kind ) {
			$id = self::target( $kind );
			if ( ! $id ) {
				$tpl = self::template( $kind, $c );
				$id  = (int) wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => isset( $tpl['title'] ) ? $tpl['title'] : Legal::label( $kind ),
						'post_name'    => isset( $tpl['slug'] ) ? $tpl['slug'] : '',
						'post_content' => '',
					),
					false
				);
			}
			if ( $id ) {
				$ids[ $kind ]           = $id;
				$raw[ 'page_' . $kind ] = $id;
			}
		}
		update_option( Options::option_name( Legal::SCREEN ), $raw, true );
		Options::flush();
		$urls = array();
		foreach ( Legal::KINDS as $kind ) {
			$id            = isset( $ids[ $kind ] ) ? $ids[ $kind ] : Legal::page_id( $kind );
			$urls[ $kind ] = $id && in_array( get_post_status( $id ), array( 'publish', 'draft', 'private' ), true ) ? (string) get_permalink( $id ) : '';
		}
		$n   = 0;
		$sig = self::signature( $c );
		foreach ( $ids as $kind => $id ) {
			$tpl = self::template( $kind, $c );
			if ( empty( $tpl['items'] ) ) {
				continue;
			}
			$content = self::markup( $tpl['items'], $c, $urls );
			wp_save_post_revision( $id );
			$r = wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_slash( $content ),
				),
				true
			);
			if ( is_wp_error( $r ) ) {
				continue;
			}
			delete_post_meta( $id, '_candar_toolkit_demo' );
			update_post_meta( $id, self::PRINT_META, $kind . '|' . md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) . '|' . $sig );
			++$n;
		}
		return $n;
	}

	/**
	 * Öğelerden blok işaretlemesi (Content area içinde çekirdek bloklar).
	 *
	 * @param array $items Öğeler.
	 * @param array $c     Bağlam.
	 * @param array $urls  Tür => adres.
	 */
	public static function markup( array $items, array $c, array $urls ): string {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[0], $item[1] ) ) {
				continue;
			}
			switch ( $item[0] ) {
				case 'h2':
					$out[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . self::fill( (string) $item[1], $c, $urls ) . "</h2>\n<!-- /wp:heading -->";
					break;
				case 'p':
					$out[] = "<!-- wp:paragraph -->\n<p>" . self::fill( (string) $item[1], $c, $urls ) . "</p>\n<!-- /wp:paragraph -->";
					break;
				case 'ul':
					$li = '';
					foreach ( (array) $item[1] as $text ) {
						$li .= "<!-- wp:list-item -->\n<li>" . self::fill( (string) $text, $c, $urls ) . "</li>\n<!-- /wp:list-item -->";
					}
					$out[] = "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $li . "</ul>\n<!-- /wp:list -->";
					break;
				case 'table':
					$head = '';
					foreach ( (array) $item[1] as $cell ) {
						$head .= '<th>' . self::fill( (string) $cell, $c, $urls ) . '</th>';
					}
					$body = '';
					foreach ( isset( $item[2] ) ? (array) $item[2] : array() as $row ) {
						$body .= '<tr>';
						foreach ( (array) $row as $cell ) {
							$body .= '<td>' . self::fill( (string) $cell, $c, $urls ) . '</td>';
						}
						$body .= '</tr>';
					}
					$out[] = "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><thead><tr>" . $head . '</tr></thead><tbody>' . $body . "</tbody></table></figure>\n<!-- /wp:table -->";
					break;
				case 'block':
					if ( in_array( $item[1], array( 'candar/imprint-table', 'candar/cookie-table' ), true ) ) {
						$out[] = '<!-- wp:' . $item[1] . ' /-->';
					}
					break;
			}
		}
		return "<!-- wp:candar/content -->\n" . implode( "\n\n", $out ) . "\n<!-- /wp:candar/content -->";
	}

	/**
	 * Yer tutucuları doldurur: {anahtar} kaçışlı değer; <a href="{url:tür}">metin</a> sayfa yoksa düz metin.
	 *
	 * @param string $text Şablon metni (güvenilir HTML: strong, a).
	 * @param array  $c    Bağlam.
	 * @param array  $urls Tür => adres.
	 */
	private static function fill( string $text, array $c, array $urls ): string {
		$text = (string) preg_replace_callback(
			'#<a href="\{url:([a-z]+)\}(\#[a-z-]+)?">(.*?)</a>#',
			static function ( $m ) use ( $urls ) {
				$url = isset( $urls[ $m[1] ] ) ? $urls[ $m[1] ] : '';
				return '' !== $url ? '<a href="' . esc_url( $url . ( isset( $m[2] ) ? $m[2] : '' ) ) . '">' . $m[3] . '</a>' : $m[3];
			},
			$text
		);
		return (string) preg_replace_callback(
			'/\{([a-z_]+)\}/',
			static function ( $m ) use ( $c ) {
				return isset( $c[ $m[1] ] ) && is_scalar( $c[ $m[1] ] ) && ! is_bool( $c[ $m[1] ] ) ? esc_html( (string) $c[ $m[1] ] ) : $m[0];
			},
			$text
		);
	}
}
