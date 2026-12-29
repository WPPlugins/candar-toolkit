<?php
/**
 * Giriş: hatalı giriş sınırı, tek hata iletisi, yalnız e-posta ile giriş, parola sıfırlama yoklaması, uygulama parolaları (API §19.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Giriş korumaları.
 */
final class Login {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_filter( 'authenticate', array( __CLASS__, 'locked' ), 99, 2 );
		add_filter( 'authenticate', array( __CLASS__, 'generic' ), 100, 2 );
		add_action( 'wp_login_failed', array( __CLASS__, 'failed' ) );
		add_action( 'wp_login', array( __CLASS__, 'success' ) );
		add_action( 'init', array( __CLASS__, 'email_only' ) );
		add_action( 'login_init', array( __CLASS__, 'labels' ) );
		add_action( 'lostpassword_post', array( __CLASS__, 'lost_password' ), 10, 2 );
		add_filter( 'wp_is_application_passwords_available', array( __CLASS__, 'app_passwords' ) );
	}

	/**
	 * İsteğin adresi (yalnız REMOTE_ADDR; başlıklardan IP alınmaz).
	 */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Sayaç anahtarı.
	 *
	 * @param string $ip Adres.
	 */
	private static function key( string $ip ): string {
		return 'candar_toolkit_login_' . substr( md5( $ip . '|' . wp_salt( 'auth' ) ), 0, 20 );
	}

	/**
	 * Sayaç: array( deneme, kilit bitişi ).
	 *
	 * @param string $ip Adres.
	 */
	private static function counter( string $ip ): array {
		$v = get_transient( self::key( $ip ) );
		return is_array( $v ) && 2 === count( $v ) ? array( (int) $v[0], (int) $v[1] ) : array( 0, 0 );
	}

	/**
	 * Kilitli mi; kalan dakika (0 = değil).
	 *
	 * @param string $ip Adres.
	 */
	public static function locked_minutes( string $ip ): int {
		if ( '' === $ip || ! Security::opt( 'login_limit' ) ) {
			return 0;
		}
		$c = self::counter( $ip );
		return $c[1] > time() ? (int) ceil( ( $c[1] - time() ) / 60 ) : 0;
	}

	/**
	 * Kilitliyken her giriş (doğru parola da) reddedilir.
	 *
	 * @param mixed  $user     Sonuç.
	 * @param string $username Ad.
	 * @return mixed
	 */
	public static function locked( $user, $username ) {
		$min = self::locked_minutes( self::ip() );
		if ( $min && '' !== (string) $username ) {
			return new \WP_Error(
				'candar_toolkit_locked',
				sprintf(
					/* translators: %d: minutes. */
					_n( 'Too many failed logins. Try again in %d minute.', 'Too many failed logins. Try again in %d minutes.', $min, 'candar-toolkit' ),
					$min
				)
			);
		}
		return $user;
	}

	/**
	 * Tek hata iletisi: hesabın var olup olmadığı belli olmasın.
	 *
	 * @param mixed  $user     Sonuç.
	 * @param string $username Ad.
	 * @return mixed
	 */
	public static function generic( $user, $username ) {
		if ( ! is_wp_error( $user ) || ! Security::opt( 'login_generic' ) ) {
			return $user;
		}
		$codes = $user->get_error_codes();
		if ( array_intersect( $codes, array( 'invalid_username', 'invalid_email', 'incorrect_password', 'candar_toolkit_email_only' ) ) ) {
			unset( $username );
			return new \WP_Error( 'candar_toolkit_invalid', self::generic_message() );
		}
		return $user;
	}

	/**
	 * Tek hata iletisi.
	 */
	public static function generic_message(): string {
		return Security::opt( 'login_email_only' )
			? __( 'The email address or password is incorrect.', 'candar-toolkit' )
			: __( 'The user name, email address or password is incorrect.', 'candar-toolkit' );
	}

	/**
	 * Hatalı giriş: sayaç artar; sınıra gelince kilit.
	 *
	 * @param string $username Ad.
	 */
	public static function failed( $username ): void {
		unset( $username );
		$ip = self::ip();
		if ( '' === $ip || ! Security::opt( 'login_limit' ) ) {
			return;
		}
		$c        = self::counter( $ip );
		$minutes  = (int) Security::opt( 'login_minutes' );
		$attempts = (int) Security::opt( 'login_attempts' );
		if ( $c[1] > time() ) {
			return; // Zaten kilitli.
		}
		$count = $c[0] + 1;
		$until = $count >= $attempts ? time() + $minutes * MINUTE_IN_SECONDS : 0;
		set_transient( self::key( $ip ), array( $count, $until ), $minutes * MINUTE_IN_SECONDS );
	}

	/**
	 * Başarılı giriş: sayaç sıfırlanır.
	 */
	public static function success(): void {
		$ip = self::ip();
		if ( '' !== $ip ) {
			delete_transient( self::key( $ip ) );
		}
	}

	/**
	 * Yalnız e-posta ile giriş: kullanıcı adıyla doğrulama çıkar (e-posta doğrulaması kalır).
	 */
	public static function email_only(): void {
		if ( Security::opt( 'login_email_only' ) ) {
			remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
			add_filter( 'authenticate', array( __CLASS__, 'username_refused' ), 21, 2 );
		}
	}

	/**
	 * E-posta olmayan adla giriş denemesi hata olur (yoksa boş sonuç "boş kullanıcı adı" sanılır).
	 *
	 * @param mixed  $user     Sonuç.
	 * @param string $username Ad.
	 * @return mixed
	 */
	public static function username_refused( $user, $username ) {
		if ( null === $user && '' !== (string) $username && ! is_email( $username ) ) {
			return new \WP_Error( 'candar_toolkit_email_only', __( 'Log in with your email address.', 'candar-toolkit' ) );
		}
		return $user;
	}

	/**
	 * Giriş formunda "Kullanıcı adı ya da e-posta adresi" yerine "E-posta adresi".
	 */
	public static function labels(): void {
		if ( Security::opt( 'login_email_only' ) ) {
			add_filter( 'gettext', array( __CLASS__, 'gettext' ), 20, 3 );
		}
	}

	/**
	 * Etiket çevirisi.
	 *
	 * @param string $translation Çeviri.
	 * @param string $text        Metin.
	 * @param string $domain      Alan.
	 * @return string
	 */
	public static function gettext( $translation, $text, $domain ) {
		if ( 'default' === $domain && 'Username or Email Address' === $text ) {
			return __( 'Email address', 'candar-toolkit' );
		}
		return $translation;
	}

	/**
	 * Parola sıfırlama: hesap yoksa da "e-postanızı kontrol edin" (hesap yoklanamaz).
	 *
	 * @param \WP_Error      $errors    Hatalar.
	 * @param \WP_User|false $user_data Kullanıcı.
	 */
	public static function lost_password( $errors, $user_data ): void {
		if ( ! Security::opt( 'login_generic' ) || $user_data || ! $errors instanceof \WP_Error ) {
			return;
		}
		// Yalnız "hesap yok" hatası varsa (boş alan gibi başka hatalar gösterilir).
		if ( array_diff( $errors->get_error_codes(), array( 'invalid_email', 'invalidcombo' ) ) ) {
			return;
		}
		wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
		exit;
	}

	/**
	 * Uygulama parolaları.
	 *
	 * @param bool $available WordPress'in kararı.
	 */
	public static function app_passwords( $available ): bool {
		return Security::opt( 'app_passwords' ) ? (bool) $available : false;
	}
}
