<?php
/**
 * Sunucu kuralları (.htaccess; Apache ve LiteSpeed): yazma, deneme ve geri alma, eklenti kapatılınca silme (API §19.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

defined( 'ABSPATH' ) || exit;

/**
 * .htaccess kuralları.
 */
final class Htaccess {

	/** İşaret adı (# BEGIN Candar Toolkit). */
	const MARKER = 'Candar Toolkit';

	/** Son yazımın kaydı. */
	const OPTION = 'candar_toolkit_htaccess';

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_sync' ), 30 );
		}
	}

	/**
	 * Sunucu .htaccess okuyor mu (Apache ya da LiteSpeed)?
	 */
	public static function supported(): bool {
		return ! empty( $GLOBALS['is_apache'] );
	}

	/**
	 * Ayar ve sürüm imzası.
	 */
	private static function signature(): string {
		return md5( CANDAR_TOOLKIT_VER . '|' . ( Security::opt( 'server_rules' ) ? 1 : 0 ) . '|' . ( Security::opt( 'xmlrpc_off' ) ? 1 : 0 ) );
	}

	/**
	 * Yönetim panelinde: imza değiştiyse (ilk kurulum, sürüm, ayar) yeniden yazar.
	 */
	public static function maybe_sync(): void {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		$state = get_option( self::OPTION );
		if ( is_array( $state ) && isset( $state['sig'] ) && self::signature() === $state['sig'] ) {
			return;
		}
		self::sync( false );
	}

	/**
	 * Kuralları ayara göre yazar ya da boşaltır.
	 *
	 * @param bool $notify Sonucu yönetim bildirimiyle göster.
	 */
	public static function sync( bool $notify ): void {
		$state = array(
			'sig'     => self::signature(),
			'root'    => '',
			'uploads' => '',
		);
		if ( ! self::supported() || ! self::load_admin() ) {
			$state['root'] = 'unsupported';
			update_option( self::OPTION, $state, false );
			return;
		}
		$on               = Security::opt( 'server_rules' );
		$state['root']    = self::write( self::root_file(), $on ? self::root_rules() : array(), true );
		$state['uploads'] = self::write( self::uploads_file(), $on ? self::uploads_rules() : array(), false );
		update_option( self::OPTION, $state, false );
		Security::purge_cache();
		if ( $notify && $on && 'ok' !== $state['root'] ) {
			\Candar\Toolkit\Core\Notices::flash(
				'reverted' === $state['root']
					? __( 'The server rules made the site fail and were removed again. The .htaccess file is as before.', 'candar-toolkit' )
					: __( 'The server rules could not be written: the .htaccess file is not writable.', 'candar-toolkit' ),
				'warning'
			);
		}
	}

	/**
	 * Gerekli çekirdek yardımcıları (yönetim panelinde yüklüdür; eklenti kapatılırken de).
	 */
	private static function load_admin(): bool {
		return function_exists( 'insert_with_markers' ) && function_exists( 'get_home_path' );
	}

	/**
	 * Kök .htaccess yolu.
	 */
	public static function root_file(): string {
		return function_exists( 'get_home_path' ) ? get_home_path() . '.htaccess' : '';
	}

	/**
	 * Yükleme klasöründeki .htaccess yolu (uploads).
	 */
	public static function uploads_file(): string {
		$dir = wp_upload_dir( null, false );
		return empty( $dir['basedir'] ) ? '' : trailingslashit( $dir['basedir'] ) . '.htaccess';
	}

	/**
	 * Erişimi kapatan blok (Apache 2.4 ve 2.2).
	 *
	 * @param string $open Açılış satırı (<Files...> / <FilesMatch...>).
	 * @param string $close Kapanış.
	 * @return string[]
	 */
	private static function deny( string $open, string $close ): array {
		return array( $open, '<IfModule mod_authz_core.c>', 'Require all denied', '</IfModule>', '<IfModule !mod_authz_core.c>', 'Order allow,deny', 'Deny from all', '</IfModule>', $close );
	}

	/**
	 * Kök kuralları.
	 *
	 * @return string[]
	 */
	public static function root_rules(): array {
		$base  = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base  = is_string( $base ) && '' !== $base ? $base : '/';
		$files = 'wp-config\.php|readme\.html|license\.txt|error_log|debug\.log|php_errorlog' . ( Security::opt( 'xmlrpc_off' ) ? '|xmlrpc\.php' : '' );
		return array_merge(
			self::deny( '<FilesMatch "^(' . $files . ')$">', '</FilesMatch>' ),
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteBase ' . $base,
				'RewriteRule ^wp-admin/includes/ - [F,L]',
				'RewriteRule !^wp-includes/ - [S=3]',
				'RewriteRule ^wp-includes/[^/]+\.php$ - [F,L]',
				'RewriteRule ^wp-includes/js/tinymce/langs/.+\.php - [F,L]',
				'RewriteRule ^wp-includes/theme-compat/ - [F,L]',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'Header unset X-Powered-By',
				'Header always unset X-Powered-By',
				'</IfModule>',
			)
		);
	}

	/**
	 * Yükleme klasörü (uploads) kuralları: PHP çalışmaz.
	 *
	 * @return string[]
	 */
	public static function uploads_rules(): array {
		return self::deny( '<FilesMatch "\.(?i:php\d?|phtml|phar|phps|pht)$">', '</FilesMatch>' );
	}

	/**
	 * Bloğu yazar; kökte siteyi dener, 500 olursa bloğu boşaltır.
	 *
	 * @param string   $file  Dosya.
	 * @param string[] $rules Satırlar (boş = blok boşaltılır).
	 * @param bool     $test  Sonra ana sayfa denensin mi.
	 * @return string ok | removed | unwritable | reverted
	 */
	private static function write( string $file, array $rules, bool $test ): string {
		if ( '' === $file ) {
			return 'unwritable';
		}
		$exists = file_exists( $file );
		if ( ! $rules && ( ! $exists || ! self::has_block( $file ) ) ) {
			return 'removed';
		}
		if ( ! insert_with_markers( $file, self::MARKER, $rules ) ) {
			return 'unwritable';
		}
		if ( ! $rules ) {
			return 'removed';
		}
		if ( $test ) {
			$r = wp_remote_get(
				home_url( '/' ),
				array(
					'timeout'     => 10,
					'redirection' => 0,
				)
			);
			if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) >= 500 ) {
				insert_with_markers( $file, self::MARKER, array() );
				return 'reverted';
			}
		}
		return 'ok';
	}

	/**
	 * Dosyada dolu blok var mı?
	 *
	 * @param string $file Dosya.
	 */
	public static function has_block( string $file ): bool {
		return '' !== $file && function_exists( 'extract_from_markers' ) && file_exists( $file ) && array() !== array_filter( extract_from_markers( $file, self::MARKER ), 'strlen' );
	}

	/**
	 * Eklenti kapatılınca: bloklar boşaltılır.
	 */
	public static function remove(): void {
		if ( ! self::supported() || ! self::load_admin() ) {
			return;
		}
		foreach ( array( self::root_file(), self::uploads_file() ) as $file ) {
			if ( self::has_block( $file ) ) {
				insert_with_markers( $file, self::MARKER, array() );
			}
		}
		delete_option( self::OPTION );
	}

	/**
	 * Durum sekmesi için.
	 */
	public static function state(): array {
		$state = get_option( self::OPTION );
		return is_array( $state ) ? $state : array();
	}
}
