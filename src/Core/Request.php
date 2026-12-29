<?php
/**
 * İstek okuma, yetki ve nonce denetimi. Eklentide $_GET / $_POST yalnız bu sınıfta okunur ve okunur okunmaz temizlenir (standart G5, E1).
 *
 * Form verisi (POST) yalnız bu istekte bir nonce doğrulandıktan sonra okunabilir: verify(), verify_ajax() ya da check()
 * başarılı olmadan value( ..., 'post' ), values( ..., 'post' ) ve post_array() boş döner. GET yalnız gezinme ve ön yüzdeki
 * herkese açık, veri değiştirmeyen parametreler (filtre, sıralama, karşılaştırma, yönetim ekranının sekmesi / sayfası) içindir.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Güvenli istek yardımcıları.
 */
final class Request {

	/**
	 * Bu istekte nonce doğrulandı mı?
	 *
	 * @var bool
	 */
	private static $verified = false;

	/**
	 * Tek değerli parametre, okunur okunmaz düz metin olarak temizlenmiş (Sanitize::line = sanitize_text_field, yüzde ifadeleri korunur).
	 * Yoksa ya da dizi gelirse ''. POST, nonce doğrulanmadıysa ''. Çağıran yer ayrıca türe göre daraltır (absint, sanitize_key, esc_url_raw...).
	 *
	 * @param string $name   Parametre adı.
	 * @param string $method 'get' ya da 'post'.
	 */
	public static function value( string $name, string $method = 'get' ): string {
		if ( 'post' === $method ) {
			return self::form_value( $name );
		}
		return self::query_value( $name );
	}

	/**
	 * Form alanı (POST): yalnız bu istekte nonce doğrulandıysa; değilse ''.
	 *
	 * @param string $name Alan adı.
	 */
	private static function form_value( string $name ): string {
		if ( ! self::$verified ) {
			return '';
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Değer Sanitize::line (sanitize_text_field) ile temizlenir. Nonce bu istekte doğrulandı (self::$verified yalnız verify(), verify_ajax() ve check() başarılı olunca true).
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return '';
		}
		return Sanitize::line( wp_unslash( (string) $_POST[ $name ] ) );
		// phpcs:enable
	}

	/**
	 * Adres parametresi (GET): yalnız gezinme (yönetim ekranının adı, seçilen sayfa) ve ön yüzün herkese açık, salt okunur
	 * parametreleri (ürün filtresi, sıralama, karşılaştırılan ürünler). Bununla hiçbir veri değişmez; kimlik okunduysa kayıt
	 * gösterilmeden önce yetkisi ya da görünürlüğü denetlenir (Sayfa içerikleri: edit_post, karşılaştırma: yayındaki görünür ürün).
	 *
	 * @param string $name Parametre adı.
	 */
	private static function query_value( string $name ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Salt okunur adres parametresi (yukarıdaki açıklama), veri değiştirmez; değer Sanitize::line (sanitize_text_field) ile temizlenir.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}
		return Sanitize::line( wp_unslash( (string) $_GET[ $name ] ) );
		// phpcs:enable
	}

	/**
	 * Form nonce'unu doğrular (kayıt kancaları: save_post, edited_term). Alan yoksa ya da geçersizse false;
	 * geçerliyse bu istekte form verisi okunabilir. Yetki ayrıca, çağıran yerde current_user_can ile denetlenir.
	 *
	 * @param string $field  Nonce alanının adı.
	 * @param string $action Nonce eylemi.
	 */
	public static function check( string $field, string $action ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce'un kendisi okunuyor ve hemen aşağıda wp_verify_nonce ile doğrulanıyor.
		$nonce = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : '';
		if ( '' === $nonce ) {
			return false;
		}
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return false;
		}
		self::$verified = true;
		return true;
	}

	/**
	 * Çok değerli parametre: "a,b" ya da x[]=a&x[]=b. İç içe dizi ve dizi olmayan öğe atılır, en çok $max değer. POST, nonce doğrulanmadıysa boş.
	 *
	 * @param string $name   Parametre adı.
	 * @param string $method 'get' ya da 'post'.
	 * @param int    $max    En çok değer sayısı.
	 * @return string[]
	 */
	public static function values( string $name, string $method = 'get', int $max = 50 ): array {
		if ( 'post' === $method ) {
			if ( ! self::$verified ) {
				return array();
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce bu istekte doğrulandı (yukarıda); her öğe aşağıda Sanitize::line ile temizlenir.
			$raw = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : null;
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Salt okunur adres parametresi (query_value açıklaması); her öğe aşağıda Sanitize::line ile temizlenir.
			$raw = isset( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : null;
		}
		if ( is_scalar( $raw ) ) {
			$raw = explode( ',', (string) $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = trim( Sanitize::line( (string) $item ) );
			if ( '' !== $item && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Form dizisi (ör. ctk[...]). Nonce doğrulanmadıysa boş dizi.
	 * Okunur okunmaz her değerden geçersiz UTF-8 ve denetim karakterleri atılır (clean()); ardından her alan,
	 * tanımdaki türüne göre Fields::sanitize ile ayrıca temizlenir (düz metin, çok satır, sınırlı HTML, adres, sayı...).
	 *
	 * @param string $name Parametre adı.
	 */
	public static function post_array( string $name ): array {
		if ( ! self::$verified ) {
			return array();
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce doğrulandıktan sonra (yukarıda); clean() + alan türüne göre Fields::sanitize.
		if ( ! isset( $_POST[ $name ] ) || ! is_array( $_POST[ $name ] ) ) {
			return array();
		}
		return self::clean( wp_unslash( $_POST[ $name ] ) );
		// phpcs:enable
	}

	/**
	 * Dizi temizliği: anahtarlar yalnız harf, rakam, _ ve -; değerlerden geçersiz UTF-8 ve denetim karakterleri
	 * (sekme ve satır sonu hariç) atılır. HTML'e izin verilen alanlar bu yüzden burada etiketten arındırılmaz.
	 *
	 * @param array $data Veri.
	 * @param int   $depth Derinlik.
	 */
	public static function clean( array $data, int $depth = 0 ): array {
		$out = array();
		if ( $depth > 8 ) {
			return $out;
		}
		foreach ( $data as $key => $value ) {
			$key = is_int( $key ) ? $key : preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::clean( $value, $depth + 1 );
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $value ) );
			}
		}
		return $out;
	}

	/**
	 * Adres parametreleri (GET), temizlenmiş: yönlendirmede sorguyu korumak için. Değerler Sanitize::line ile.
	 */
	public static function query_args(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Yalnız okunur; clean() ve Sanitize::line ile temizlenir.
		$raw = self::clean( wp_unslash( $_GET ) );
		return map_deep( $raw, array( Sanitize::class, 'line' ) );
	}

	/**
	 * Adreste (GET) bu parametre var mı (değeri okunmaz; dizi de olabilir).
	 *
	 * @param string $name Parametre adı.
	 */
	public static function has( string $name ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Yalnız varlık denetimi, değer kullanılmaz.
		return isset( $_GET[ $name ] );
	}

	/**
	 * İstek POST mu?
	 */
	public static function is_post(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		return 'post' === $method;
	}

	/**
	 * Yönetim işlemi: yalnız POST, önce nonce, sonra yetki. Biri tutmazsa işlem durur; form verisi ancak bundan sonra okunur.
	 * Kaydedilen nesneye özgü yetki (ekranın yetkisi, edit_post) çağıran yerde, nesne okunduktan sonra ayrıca denetlenir.
	 *
	 * @param string $action     Nonce eylemi.
	 * @param string $capability Genel yetki ('' = yalnız nesneye özgü yetki, çağıran yerde allow() ile).
	 */
	public static function verify( string $action, string $capability = 'manage_options' ): void {
		if ( ! self::is_post() ) {
			wp_die( esc_html__( 'This action requires a form submission.', 'candar-toolkit' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( $action );
		if ( '' !== $capability && ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'candar-toolkit' ), '', array( 'response' => 403 ) );
		}
		self::$verified = true;
	}

	/**
	 * Nesneye özgü yetki: tutmazsa işlem durur.
	 *
	 * @param bool $allowed current_user_can sonucu.
	 */
	public static function allow( bool $allowed ): void {
		if ( ! $allowed ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'candar-toolkit' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * AJAX işlemi: önce nonce, sonra yetki; değilse JSON hata. Form verisi ancak bundan sonra okunur.
	 *
	 * @param string $action     Nonce eylemi.
	 * @param string $capability Yetki.
	 */
	public static function verify_ajax( string $action, string $capability = 'manage_options' ): void {
		if ( false === check_ajax_referer( $action, 'nonce', false ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'candar-toolkit' ), 403 );
		}
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'candar-toolkit' ), 403 );
		}
		self::$verified = true;
	}
}
