<?php
/**
 * Security > Status sekmesi: kullanıcı adı görünen hesaplar (+ Düzelt), sunucu kuralı durumu, dışarıdan denetim (API §19.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

use Candar\Toolkit\Core\Notices;

defined( 'ABSPATH' ) || exit;

/**
 * Durum.
 */
final class Status {

	/**
	 * Kancaları kaydeder (yönetim).
	 */
	public static function register(): void {
		add_action( 'candar_toolkit/screen_panel', array( __CLASS__, 'panel' ), 10, 2 );
		add_action( 'candar_toolkit/screen_action', array( __CLASS__, 'action' ), 10, 2 );
	}

	/**
	 * Kullanıcı adı herkese görünen hesaplar.
	 *
	 * @return \WP_User[]
	 */
	public static function exposed_users(): array {
		$out = array();
		foreach ( get_users( array( 'number' => 200 ) ) as $user ) {
			$login = strtolower( $user->user_login );
			$names = array( strtolower( $user->display_name ), strtolower( (string) get_user_meta( $user->ID, 'nickname', true ) ), strtolower( $user->user_nicename ) );
			if ( in_array( $login, $names, true ) || in_array( sanitize_title( $login ), $names, true ) ) {
				$out[] = $user;
			}
		}
		return $out;
	}

	/**
	 * Sekme içeriği.
	 *
	 * @param string $screen Ekran.
	 * @param string $tab    Sekme.
	 */
	public static function panel( $screen, $tab ): void {
		if ( Security::SCREEN !== $screen || 'status' !== $tab ) {
			return;
		}
		$users = self::exposed_users();
		$rules = Htaccess::state();
		echo '<div class="ctk-card"><h2>' . esc_html__( 'Public names', 'candar-toolkit' ) . '</h2>';
		if ( ! $users ) {
			echo '<p class="ctk-ok">' . esc_html__( 'No account shows its user name as its public name.', 'candar-toolkit' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'These accounts use their user name as display name, nickname or author address. "Fix" sets the display name and nickname to the first and last name (or the site name) and gives the author address a random name. The user names do not change.', 'candar-toolkit' ) . '</p><ul class="ctk-status-list">';
			foreach ( $users as $user ) {
				echo '<li class="ctk-bad">' . esc_html( $user->user_login ) . '</li>';
			}
			echo '</ul><p><button type="submit" class="button" name="ctk_do" value="security_fix_users">' . esc_html__( 'Fix', 'candar-toolkit' ) . '</button></p>';
		}
		echo '</div><div class="ctk-card"><h2>' . esc_html__( 'Server rules', 'candar-toolkit' ) . '</h2><p>';
		if ( ! Htaccess::supported() ) {
			esc_html_e( 'This server does not read .htaccess files (for example nginx). Ask your host to block wp-config.php, readme.html, license.txt, log files and PHP in the uploads folder.', 'candar-toolkit' );
		} elseif ( ! Security::opt( 'server_rules' ) ) {
			esc_html_e( 'Off.', 'candar-toolkit' );
		} elseif ( isset( $rules['root'] ) && 'ok' === $rules['root'] ) {
			esc_html_e( 'Written to .htaccess and to the uploads folder.', 'candar-toolkit' );
		} elseif ( isset( $rules['root'] ) && 'reverted' === $rules['root'] ) {
			esc_html_e( 'Removed again: the site failed with the rules.', 'candar-toolkit' );
		} else {
			esc_html_e( 'Not written: the .htaccess file is not writable.', 'candar-toolkit' );
		}
		echo '</p>';
		if ( filter_var( ini_get( 'display_errors' ), FILTER_VALIDATE_BOOLEAN ) && ! ( defined( 'WP_DEBUG_DISPLAY' ) && false === WP_DEBUG_DISPLAY ) ) {
			echo '<p class="ctk-bad">' . esc_html__( 'PHP shows errors on the page (display_errors). Ask your host to turn it off, or add define( \'WP_DEBUG_DISPLAY\', false ); to wp-config.php.', 'candar-toolkit' ) . '</p>';
		}
		echo '</div><div class="ctk-card"><h2>' . esc_html__( 'Check as a visitor', 'candar-toolkit' ) . '</h2><p>' . esc_html__( 'Loads pages of this site without logging in and looks for version numbers, user names and open files.', 'candar-toolkit' ) . '</p>';
		$results = get_transient( 'candar_toolkit_check_' . get_current_user_id() );
		if ( is_array( $results ) ) {
			echo '<ul class="ctk-status-list">';
			foreach ( $results as $r ) {
				echo '<li class="' . esc_attr( $r[1] ? 'ctk-ok' : 'ctk-bad' ) . '">' . esc_html( $r[0] ) . ( '' !== $r[2] ? ' <span class="description">' . esc_html( $r[2] ) . '</span>' : '' ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><button type="submit" class="button" name="ctk_do" value="security_check">' . esc_html__( 'Check now', 'candar-toolkit' ) . '</button></p></div>';
	}

	/**
	 * Düğmeler (ayarlar önce kaydedildi).
	 *
	 * @param string $screen Ekran.
	 * @param string $action Düğme.
	 */
	public static function action( $screen, $action ): void {
		if ( Security::SCREEN !== $screen || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( 'security_fix_users' === $action ) {
			$n = self::fix_users();
			/* translators: %d: number of accounts. */
			Notices::flash( sprintf( _n( '%d account fixed.', '%d accounts fixed.', $n, 'candar-toolkit' ), $n ) );
		} elseif ( 'security_check' === $action ) {
			set_transient( 'candar_toolkit_check_' . get_current_user_id(), self::check(), 10 * MINUTE_IN_SECONDS );
			Notices::flash( __( 'Check finished; the results are in the Status tab.', 'candar-toolkit' ), 'info' );
		}
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				return false === strpos( (string) $location, '#' ) ? $location . '#tab-status' : $location;
			}
		);
	}

	/**
	 * Görünen adı, takma adı ve yazar adresi adını kullanıcı adından ayırır.
	 */
	public static function fix_users(): int {
		$n = 0;
		foreach ( self::exposed_users() as $user ) {
			$name = trim( get_user_meta( $user->ID, 'first_name', true ) . ' ' . get_user_meta( $user->ID, 'last_name', true ) );
			if ( '' === $name || strtolower( $name ) === strtolower( $user->user_login ) ) {
				$name = get_bloginfo( 'name' );
			}
			$data = array(
				'ID'           => $user->ID,
				'display_name' => $name,
				'nickname'     => $name,
			);
			if ( in_array( strtolower( $user->user_nicename ), array( strtolower( $user->user_login ), sanitize_title( strtolower( $user->user_login ) ) ), true ) ) {
				$data['user_nicename'] = 'u-' . strtolower( wp_generate_password( 10, false, false ) );
			}
			if ( ! is_wp_error( wp_update_user( $data ) ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Ziyaretçi gibi denetim: array( array( etiket, iyi mi, ayrıntı ) ).
	 */
	public static function check(): array {
		$get    = static function ( string $url ) {
			return wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'cookies'     => array(),
				)
			);
		};
		$code   = static function ( $r ): int {
			return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		};
		$logins = array();
		foreach ( get_users( array( 'number' => 200 ) ) as $u ) {
			if ( strlen( $u->user_login ) >= 3 ) {
				$logins[] = $u->user_login;
			}
		}
		$leaks = static function ( string $body ) use ( $logins ): string {
			foreach ( $logins as $l ) {
				if ( preg_match( '/(?<![a-z0-9._-])' . preg_quote( $l, '/' ) . '(?![a-z0-9._-])/i', $body ) ) {
					return $l;
				}
			}
			return '';
		};
		$out   = array();
		$home  = $get( home_url( '/' ) );
		if ( is_wp_error( $home ) ) {
			return array( array( __( 'The site could not be loaded from the server itself (loopback request).', 'candar-toolkit' ), false, $home->get_error_message() ) );
		}
		if ( 200 !== $code( $home ) ) {
			return array( array( __( 'The site could not be loaded from the server itself (loopback request).', 'candar-toolkit' ), false, (string) $code( $home ) ) );
		}
		$body  = (string) wp_remote_retrieve_body( $home );
		$out[] = array( __( 'No WordPress version in the page source', 'candar-toolkit' ), ! preg_match( '/<meta[^>]+name=["\']generator["\']/i', $body ), '' );
		$out[] = array( __( 'No PHP version header (X-Powered-By)', 'candar-toolkit' ), '' === (string) wp_remote_retrieve_header( $home, 'x-powered-by' ), '' );
		$leak  = $leaks( $body );
		$out[] = array( __( 'No user name on the home page', 'candar-toolkit' ), '' === $leak, '' );
		$r     = $get( add_query_arg( 'author', 1, home_url( '/' ) ) );
		$loc   = (string) wp_remote_retrieve_header( $r, 'location' );
		$out[] = array( __( 'Author pages (?author=1) go to the home page', 'candar-toolkit' ), in_array( $code( $r ), array( 301, 302, 404 ), true ) && false === strpos( $loc, '/author/' ), (string) $code( $r ) );
		$r     = $get( rest_url( 'wp/v2/users' ) );
		$out[] = array( __( 'User list in the REST API is closed', 'candar-toolkit' ), in_array( $code( $r ), array( 401, 403, 404 ), true ), (string) $code( $r ) );
		$r     = $get( add_query_arg( 'rest_route', '/wp/v2/users', home_url( '/' ) ) );
		$out[] = array( __( 'User list through ?rest_route= is closed', 'candar-toolkit' ), in_array( $code( $r ), array( 401, 403, 404 ), true ), (string) $code( $r ) );
		$r     = $get( get_feed_link() );
		$fc    = $code( $r );
		$out[] = array( __( 'No user name in the feed', 'candar-toolkit' ), 200 === $fc && '' === $leaks( (string) wp_remote_retrieve_body( $r ) ), 200 === $fc ? '' : (string) $fc );
		if ( Security::opt( 'xmlrpc_off' ) ) {
			$r     = $get( site_url( 'xmlrpc.php' ) );
			$out[] = array( __( 'XML-RPC is closed', 'candar-toolkit' ), 403 === $code( $r ), (string) $code( $r ) );
		}
		if ( Htaccess::supported() && Security::opt( 'server_rules' ) ) {
			foreach ( array( 'readme.html', 'license.txt', 'wp-includes/version.php' ) as $path ) {
				$r = $get( site_url( $path ) );
				/* translators: %s: file path. */
				$out[] = array( sprintf( __( '%s cannot be opened', 'candar-toolkit' ), $path ), in_array( $code( $r ), array( 403, 404 ), true ), (string) $code( $r ) );
			}
		}
		return $out;
	}
}
