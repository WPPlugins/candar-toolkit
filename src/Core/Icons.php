<?php
/**
 * Simgeler: değer biçimleri (custom-<ad>, tema simge anahtarı, Font Awesome sınıfı), seçici listesi ve HTML çıktısı. API §4.5.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Simge yardımcıları.
 */
final class Icons {

	/**
	 * Ortak simgeler önbelleği.
	 *
	 * @var array|null
	 */
	private static $common = null;

	/**
	 * Kaydedilecek simge değerini temizler; tanınmayan biçim ''.
	 *
	 * @param mixed $raw Ham değer.
	 */
	public static function sanitize( $raw ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$v = strtolower( trim( (string) $raw ) );
		if ( preg_match( '/^fa-(solid|regular|brands) fa-[a-z0-9-]{1,60}$/', $v ) ) {
			return $v;
		}
		if ( preg_match( '/^[a-z0-9][a-z0-9-]{0,60}$/', $v ) ) {
			return $v; // custom-<ad>, tema simgesi ya da ortak simge anahtarı.
		}
		return '';
	}

	/**
	 * Toolkit'in ortak simgeleri: anahtar => array( sınıf, etiket, arama sözcükleri ).
	 */
	public static function common(): array {
		if ( null === self::$common ) {
			$list         = include CANDAR_TOOLKIT_DIR . 'data/icons-common.php';
			self::$common = is_array( $list ) ? $list : array();
		}
		return self::$common;
	}

	/**
	 * Temanın simgeleri: anahtar => array( sınıf, etiket, arama sözcükleri ).
	 */
	public static function theme(): array {
		$def  = Definition::get();
		$out  = array();
		$list = $def && isset( $def['icons']['list'] ) ? $def['icons']['list'] : array();
		foreach ( $list as $key => $icon ) {
			$out[ $key ] = array( $icon['class'], $icon['label'], $icon['search'] );
		}
		return $out;
	}

	/**
	 * Candar > Icons ekranındakiler: custom-<key> => array( label, class, image ).
	 */
	public static function custom(): array {
		return IconsScreen::icons(); // Candar > Icons (API §19.3).
	}

	/**
	 * Görselin adresi (SVG'de özgün dosya, diğerlerinde küçük boyut).
	 *
	 * @param int $id Ek kimliği.
	 */
	public static function image_url( int $id ): string {
		if ( 'image/svg+xml' === get_post_mime_type( $id ) ) {
			return (string) wp_get_attachment_url( $id );
		}
		return (string) wp_get_attachment_image_url( $id, 'thumbnail' );
	}

	/**
	 * Değeri çözer: array( 'class' => FA sınıfı ) ya da array( 'image' => ek kimliği ) ya da null.
	 *
	 * @param string $key Değer.
	 */
	public static function resolve( string $key ): ?array {
		$key = self::sanitize( $key );
		if ( '' === $key ) {
			return null;
		}
		if ( 0 === strpos( $key, 'fa-' ) && false !== strpos( $key, ' ' ) ) {
			return array( 'class' => $key );
		}
		if ( 0 === strpos( $key, 'custom-' ) ) {
			$custom = self::custom();
			if ( empty( $custom[ $key ] ) ) {
				return null;
			}
			$c = $custom[ $key ];
			if ( ! empty( $c['image'] ) ) {
				return array( 'image' => (int) $c['image'] );
			}
			return ! empty( $c['class'] ) ? array( 'class' => self::sanitize( $c['class'] ) ) : null;
		}
		$theme = self::theme();
		if ( isset( $theme[ $key ] ) ) {
			return array( 'class' => $theme[ $key ][0] );
		}
		$common = self::common();
		if ( isset( $common[ $key ] ) ) {
			return array( 'class' => $common[ $key ][0] );
		}
		return array( 'class' => 'fa-solid fa-' . $key ); // FA kısa adı.
	}

	/**
	 * Simge HTML'i (kaçışlı). Bilinmeyen = ''.
	 *
	 * @param string $key       Değer.
	 * @param string $css_class Ek sınıf.
	 */
	public static function html( string $key, string $css_class = '' ): string {
		$r = self::resolve( $key );
		if ( ! $r ) {
			return '';
		}
		$cls = trim( 'ctk-icon ' . $css_class );
		if ( isset( $r['image'] ) ) {
			$src = self::image_url( (int) $r['image'] );
			return $src ? '<img class="' . esc_attr( $cls . ' ctk-icon--image' ) . '" src="' . esc_url( $src ) . '" alt="" aria-hidden="true" loading="lazy" decoding="async">' : '';
		}
		return '<i class="' . esc_attr( $r['class'] . ' ' . $cls ) . '" aria-hidden="true"></i>';
	}

	/**
	 * Seçicinin ilk görünümü (JS'e): önce simgelerim, sonra tema, sonra ortak. array( değer, sınıf|'', görsel adresi|'', etiket, arama ).
	 */
	public static function picker_list(): array {
		$out = array();
		foreach ( self::custom() as $key => $c ) {
			$img   = ! empty( $c['image'] ) ? self::image_url( (int) $c['image'] ) : '';
			$out[] = array( (string) $key, empty( $c['image'] ) && ! empty( $c['class'] ) ? self::sanitize( $c['class'] ) : '', $img, isset( $c['label'] ) ? (string) $c['label'] : $key, 'custom' );
		}
		foreach ( self::theme() as $key => $c ) {
			$out[] = array( (string) $key, $c[0], '', $c[1], 'theme ' . $c[2] );
		}
		foreach ( self::common() as $key => $c ) {
			$out[] = array( (string) $key, $c[0], '', $c[1], $c[2] . ' ' . $key );
		}
		return $out;
	}
}
