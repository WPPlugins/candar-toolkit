<?php
/**
 * Demo kaynağı: candarteknoloji.com'dan (geliştirmede CANDAR_TOOLKIT_DEMO_SOURCE) manifest, demo dosyası ve görsel indirme.
 * Biçim: CANDAR-TOOLKIT-API.md §18 (demo paketi, format 1). İstek yalnız kullanıcı düğmeye basınca yapılır.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Demo;

use Candar\Toolkit\Core\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Uzak dosyalar.
 */
final class Source {

	/**
	 * Demo kökü (sabit; filtreyle değiştirilemez).
	 */
	const BASE = 'https://candarteknoloji.com/candar-demos/';

	/**
	 * Sınırlar (bayt).
	 */
	const MAX_MANIFEST = 262144;
	const MAX_DEMO     = 5242880;
	const MAX_MEDIA    = 2097152;
	const MAX_TOTAL    = 62914560;
	const MAX_ITEMS    = 300;
	const MAX_PREVIEW  = 524288;

	/**
	 * Manifest önbelleği (transient, 1 saat; yalnız kullanıcı istedikten sonra yazılır).
	 */
	const CACHE = 'candar_toolkit_demo_manifest';

	/**
	 * Kök adres: sabit adres ya da geliştirme sabiti (yalnız http / https, sorgusuz).
	 */
	public static function base(): string {
		if ( defined( 'CANDAR_TOOLKIT_DEMO_SOURCE' ) && is_string( CANDAR_TOOLKIT_DEMO_SOURCE ) ) {
			$url   = trailingslashit( CANDAR_TOOLKIT_DEMO_SOURCE );
			$parts = wp_parse_url( $url );
			if ( is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && in_array( $parts['scheme'], array( 'http', 'https' ), true ) && ! isset( $parts['query'] ) && ! isset( $parts['fragment'] ) ) {
				return $url;
			}
		}
		return self::BASE;
	}

	/**
	 * Geliştirme kaynağı mı?
	 */
	public static function is_dev(): bool {
		return self::BASE !== self::base();
	}

	/**
	 * Etkin temanın demo kimliği (tanımdaki demo.id; yoksa '').
	 */
	public static function theme_id(): string {
		$def = Definition::get();
		return $def && ! empty( $def['demo']['id'] ) ? (string) $def['demo']['id'] : '';
	}

	/**
	 * Etkin temanın sürümü.
	 */
	public static function theme_version(): string {
		return (string) wp_get_theme( get_template() )->get( 'Version' );
	}

	/**
	 * Tema klasörüne göre göreli yol güvenli mi? (Mutlak adres, "..", "/" ile başlama, sorgu, çapa ve izin dışı karakter yok.)
	 *
	 * @param mixed $rel Yol.
	 */
	public static function valid_rel( $rel ): bool {
		return is_string( $rel ) && '' !== $rel && strlen( $rel ) <= 200 && (bool) preg_match( '#^[a-z0-9][a-z0-9._-]*(/[a-z0-9][a-z0-9._-]*)*$#i', $rel ) && false === strpos( $rel, '..' );
	}

	/**
	 * Tema klasöründeki dosyanın tam adresi.
	 *
	 * @param string $rel Göreli yol (valid_rel ile denetlenmiş).
	 */
	public static function url( string $rel ): string {
		return self::base() . self::theme_id() . '/' . $rel;
	}

	/**
	 * İstek ayarları. Kullanıcı aracısında yalnız Toolkit, tema kimliği ve sürümleri var (site adresi gönderilmez).
	 *
	 * @param int $limit Yanıt sınırı (bayt).
	 */
	private static function args( int $limit ): array {
		return array(
			'timeout'             => 20,
			'redirection'         => 0,
			'limit_response_size' => $limit + 1,
			'user-agent'          => 'Candar-Toolkit/' . CANDAR_TOOLKIT_VER . ' (' . self::theme_id() . ' ' . self::theme_version() . ')',
			'headers'             => array( 'Accept' => '*/*' ),
		);
	}

	/**
	 * Geliştirme kaynağı yerel adresteyse wp_safe_remote_get'in yerel adres ve kapı engelini yalnız o adres için açar.
	 *
	 * @param bool $on Aç / kapat.
	 */
	private static function dev_filters( bool $on ): void {
		if ( ! self::is_dev() ) {
			return;
		}
		$fn = $on ? 'add_filter' : 'remove_filter';
		$fn( 'http_request_host_is_external', array( __CLASS__, 'dev_host' ), 10, 2 );
		$fn( 'http_allowed_safe_ports', array( __CLASS__, 'dev_ports' ), 10, 3 );
	}

	/**
	 * Geliştirme kaynağının sunucusu dış adres sayılır.
	 *
	 * @param bool   $external Dış adres mi.
	 * @param string $host     Sunucu.
	 */
	public static function dev_host( $external, $host ): bool {
		return $external || wp_parse_url( self::base(), PHP_URL_HOST ) === $host;
	}

	/**
	 * Geliştirme kaynağının kapısı izinli.
	 *
	 * @param int[]  $ports İzinli kapılar.
	 * @param string $host  Sunucu.
	 * @param string $url   Adres.
	 */
	public static function dev_ports( $ports, $host, $url ): array {
		$port = wp_parse_url( self::base(), PHP_URL_PORT );
		if ( $port && wp_parse_url( self::base(), PHP_URL_HOST ) === $host && 0 === strpos( (string) $url, self::base() ) ) {
			$ports[] = (int) $port;
		}
		return (array) $ports;
	}

	/**
	 * Metin dosyası indirir.
	 *
	 * @param string $url   Adres.
	 * @param int    $limit En çok bayt.
	 * @return string|\WP_Error
	 */
	public static function fetch( string $url, int $limit ) {
		self::dev_filters( true );
		$res = wp_safe_remote_get( $url, self::args( $limit ) );
		self::dev_filters( false );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'ctk_demo_http', $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			/* translators: 1: HTTP status code, 2: address. */
			return new \WP_Error( 'ctk_demo_http', sprintf( __( 'The server answered %1$d for %2$s.', 'candar-toolkit' ), $code, $url ) );
		}
		$body = (string) wp_remote_retrieve_body( $res );
		if ( strlen( $body ) > $limit ) {
			/* translators: %s: address. */
			return new \WP_Error( 'ctk_demo_size', sprintf( __( 'The file is too large: %s', 'candar-toolkit' ), $url ) );
		}
		return $body;
	}

	/**
	 * Dosyayı geçici dosyaya indirir.
	 *
	 * @param string $url   Adres.
	 * @param int    $limit En çok bayt.
	 * @return string|\WP_Error Geçici dosya yolu (çağıran siler).
	 */
	public static function download( string $url, int $limit ) {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( 'candar-demo' );
		if ( ! $tmp ) {
			return new \WP_Error( 'ctk_demo_tmp', __( 'Could not create a temporary file.', 'candar-toolkit' ) );
		}
		self::dev_filters( true );
		$res = wp_safe_remote_get(
			$url,
			array(
				'stream'   => true,
				'filename' => $tmp,
			) + self::args( $limit )
		);
		self::dev_filters( false );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$size = is_file( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( is_wp_error( $res ) || 200 !== $code || $size > $limit ) {
			wp_delete_file( $tmp );
			if ( is_wp_error( $res ) ) {
				return new \WP_Error( 'ctk_demo_http', $res->get_error_message() );
			}
			if ( 200 !== $code ) {
				/* translators: 1: HTTP status code, 2: address. */
				return new \WP_Error( 'ctk_demo_http', sprintf( __( 'The server answered %1$d for %2$s.', 'candar-toolkit' ), $code, $url ) );
			}
			/* translators: %s: address. */
			return new \WP_Error( 'ctk_demo_size', sprintf( __( 'The file is too large: %s', 'candar-toolkit' ), $url ) );
		}
		return $tmp;
	}

	/**
	 * JSON çözer (derinlik en çok 32, nesne olmalı).
	 *
	 * @param string $body Metin.
	 */
	public static function json( string $body ): ?array {
		$data = json_decode( $body, true, 32 );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Manifest: önbellekte yoksa indirir (yalnız $fetch true iken; ekranın açılması istek yapmaz).
	 *
	 * @param bool $fetch İndirilsin mi.
	 * @return array|\WP_Error|null null = henüz alınmadı.
	 */
	public static function manifest( bool $fetch = false ) {
		$id = self::theme_id();
		if ( '' === $id ) {
			return new \WP_Error( 'ctk_demo_none', __( 'The active theme has no Candar demo content.', 'candar-toolkit' ) );
		}
		$cached = get_transient( self::CACHE );
		if ( ! $fetch && is_array( $cached ) && isset( $cached['theme'] ) && $cached['theme'] === $id && self::base() === $cached['base'] ) {
			return $cached['manifest'];
		}
		if ( ! $fetch ) {
			return null;
		}
		$body = self::fetch( self::url( 'manifest.json' ), self::MAX_MANIFEST );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$manifest = self::validate_manifest( self::json( $body ) );
		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}
		foreach ( $manifest['demos'] as $i => $demo ) {
			$manifest['demos'][ $i ]['preview'] = '' !== $demo['preview'] ? self::preview( $demo['preview'] ) : '';
		}
		set_transient(
			self::CACHE,
			array(
				'theme'    => $id,
				'base'     => self::base(),
				'manifest' => $manifest,
			),
			HOUR_IN_SECONDS
		);
		return $manifest;
	}

	/**
	 * Önizleme görselini sunucu indirir ve data: adresi olarak döndürür; yönetici tarayıcısı candarteknoloji.com'a hiç bağlanmaz.
	 * Yalnız PNG, JPEG ya da WebP (dosyanın ilk baytlarına göre), en çok MAX_PREVIEW bayt; olmazsa '' (önizleme gösterilmez).
	 *
	 * @param string $rel Göreli yol (validate_manifest ile denetlenmiş).
	 */
	private static function preview( string $rel ): string {
		$body = self::fetch( self::url( $rel ), self::MAX_PREVIEW );
		if ( is_wp_error( $body ) || strlen( $body ) < 12 ) {
			return '';
		}
		if ( 0 === strpos( $body, "\x89PNG\r\n\x1a\n" ) ) {
			$mime = 'image/png';
		} elseif ( 0 === strpos( $body, "\xFF\xD8\xFF" ) ) {
			$mime = 'image/jpeg';
		} elseif ( 'RIFF' === substr( $body, 0, 4 ) && 'WEBP' === substr( $body, 8, 4 ) ) {
			$mime = 'image/webp';
		} else {
			return '';
		}
		return 'data:' . $mime . ';base64,' . base64_encode( $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Görseli data: adresi olarak göstermek için; kod çalıştırılmaz.
	}

	/**
	 * Önizleme data: adresi geçerli mi (görüntülemeden önce)?
	 *
	 * @param mixed $data Değer.
	 */
	public static function valid_preview( $data ): bool {
		return is_string( $data ) && (bool) preg_match( '#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+=*$#', $data );
	}

	/**
	 * Manifest'i doğrular ve sadeleştirir.
	 *
	 * @param array|null $m Ham manifest.
	 * @return array|\WP_Error
	 */
	public static function validate_manifest( $m ) {
		$bad = new \WP_Error( 'ctk_demo_manifest', __( 'The demo list (manifest.json) is not valid.', 'candar-toolkit' ) );
		if ( ! is_array( $m ) || 1 !== ( isset( $m['format'] ) ? (int) $m['format'] : 0 ) || ! isset( $m['theme'] ) || self::theme_id() !== $m['theme'] || empty( $m['demos'] ) || ! is_array( $m['demos'] ) ) {
			return $bad;
		}
		$demos = array();
		foreach ( array_slice( $m['demos'], 0, 20 ) as $d ) {
			if ( ! is_array( $d ) || ! isset( $d['version'] ) || ! is_string( $d['version'] ) || ! preg_match( '/^\d+\.\d+\.\d+$/', $d['version'] ) || empty( $d['languages'] ) || ! is_array( $d['languages'] ) ) {
				continue;
			}
			$ver   = $d['version'];
			$langs = array();
			foreach ( $d['languages'] as $locale => $l ) {
				if ( ! is_string( $locale ) || ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale ) || ! is_array( $l ) || ! isset( $l['file'], $l['sha256'], $l['bytes'] ) ) {
					continue;
				}
				if ( ! self::valid_rel( $l['file'] ) || 0 !== strpos( $l['file'], $ver . '/' ) || ! preg_match( '#/demo(-[a-z]{2,3}(_[a-z]{2})?)?\.json$#i', $l['file'] ) || ! is_string( $l['sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $l['sha256'] ) || (int) $l['bytes'] < 1 || (int) $l['bytes'] > self::MAX_DEMO ) {
					continue;
				}
				$langs[ $locale ] = array(
					'file'   => $l['file'],
					'sha256' => $l['sha256'],
					'bytes'  => (int) $l['bytes'],
				);
			}
			if ( ! $langs ) {
				continue;
			}
			$req      = isset( $d['requires'] ) && is_array( $d['requires'] ) ? $d['requires'] : array();
			$rec      = isset( $d['recommends'] ) && is_array( $d['recommends'] ) ? $d['recommends'] : array();
			$counts   = array();
			$raw_cnt  = isset( $d['counts'] ) && is_array( $d['counts'] ) ? $d['counts'] : array();
			$media    = isset( $d['media'] ) && is_array( $d['media'] ) ? $d['media'] : array();
			$default  = isset( $d['default_language'] ) && is_string( $d['default_language'] ) && isset( $langs[ $d['default_language'] ] ) ? $d['default_language'] : (string) array_key_first( $langs );
			$preview  = isset( $d['preview'] ) && self::valid_rel( $d['preview'] ) && 0 === strpos( $d['preview'], $ver . '/' ) && preg_match( '/\.(webp|jpg|png)$/', $d['preview'] ) ? $d['preview'] : '';
			$versions = array();
			foreach ( array( 'theme', 'toolkit', 'wordpress', 'php' ) as $k ) {
				$versions[ $k ] = isset( $req[ $k ] ) && is_string( $req[ $k ] ) && preg_match( '/^\d+(\.\d+){0,2}$/', $req[ $k ] ) ? $req[ $k ] : '';
			}
			foreach ( array_slice( $raw_cnt, 0, 20, true ) as $k => $v ) {
				if ( is_string( $k ) && preg_match( '/^[a-z_]{1,30}$/', $k ) && is_numeric( $v ) ) {
					$counts[ $k ] = (int) $v;
				}
			}
			$i18n = array();
			foreach ( isset( $d['i18n'] ) && is_array( $d['i18n'] ) ? $d['i18n'] : array() as $locale => $texts ) {
				if ( isset( $langs[ $locale ] ) && is_array( $texts ) ) {
					$i18n[ $locale ] = array(
						'title'       => isset( $texts['title'] ) && is_string( $texts['title'] ) ? sanitize_text_field( $texts['title'] ) : '',
						'description' => isset( $texts['description'] ) && is_string( $texts['description'] ) ? sanitize_text_field( $texts['description'] ) : '',
					);
				}
			}
			$demos[] = array(
				'i18n'        => $i18n,
				'version'     => $ver,
				'title'       => isset( $d['title'] ) ? sanitize_text_field( (string) $d['title'] ) : $ver,
				'description' => isset( $d['description'] ) ? sanitize_text_field( (string) $d['description'] ) : '',
				'requires'    => $versions + array( 'plugins' => self::slugs( isset( $req['plugins'] ) ? $req['plugins'] : array() ) ),
				'recommends'  => self::slugs( isset( $rec['plugins'] ) ? $rec['plugins'] : array() ),
				'preview'     => $preview,
				'languages'   => $langs,
				'default'     => $default,
				'media'       => array(
					'count' => isset( $media['count'] ) ? (int) $media['count'] : 0,
					'bytes' => isset( $media['bytes'] ) ? (int) $media['bytes'] : 0,
				),
				'counts'      => $counts,
			);
		}
		if ( ! $demos ) {
			return $bad;
		}
		return array(
			'theme'   => self::theme_id(),
			'updated' => isset( $m['updated'] ) && is_string( $m['updated'] ) ? sanitize_text_field( $m['updated'] ) : '',
			'demos'   => $demos,
		);
	}

	/**
	 * Eklenti kısa adları.
	 *
	 * @param mixed $items Ham liste.
	 * @return string[]
	 */
	private static function slugs( $items ): array {
		$out = array();
		foreach ( is_array( $items ) ? array_slice( $items, 0, 10 ) : array() as $s ) {
			if ( is_string( $s ) && preg_match( '/^[a-z0-9-]{2,60}$/', $s ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/**
	 * Uygun demo: requires.theme <= tema sürümü ve requires.toolkit <= Toolkit sürümü olan ilk demo.
	 *
	 * @param array $manifest Doğrulanmış manifest.
	 */
	public static function pick( array $manifest ): ?array {
		foreach ( $manifest['demos'] as $d ) {
			$theme_ok   = '' === $d['requires']['theme'] || version_compare( self::theme_version(), $d['requires']['theme'], '>=' );
			$toolkit_ok = '' === $d['requires']['toolkit'] || version_compare( CANDAR_TOOLKIT_VER, $d['requires']['toolkit'], '>=' );
			if ( $theme_ok && $toolkit_ok ) {
				return $d;
			}
		}
		return null;
	}

	/**
	 * Dil: sitenin yerel ayarı, yoksa aynı dil (ilk iki harf), yoksa varsayılan.
	 *
	 * @param array $demo Demo.
	 */
	public static function language( array $demo ): string {
		$locale = get_locale();
		if ( isset( $demo['languages'][ $locale ] ) ) {
			return $locale;
		}
		$lang = strtok( $locale, '_' );
		foreach ( array_keys( $demo['languages'] ) as $l ) {
			if ( strtok( $l, '_' ) === $lang ) {
				return $l;
			}
		}
		return $demo['default'];
	}

	/**
	 * Demonun başlığı ve açıklaması seçilen dilde (manifest'te i18n.<yerel ayar> varsa).
	 *
	 * @param array  $demo     Demo.
	 * @param string $language Yerel ayar.
	 * @param string $key      title | description.
	 */
	public static function text( array $demo, string $language, string $key ): string {
		if ( ! empty( $demo['i18n'][ $language ][ $key ] ) ) {
			return $demo['i18n'][ $language ][ $key ];
		}
		return $demo[ $key ];
	}

	/**
	 * Gereken eklentiler ve sürümler: karşılanmayanların listesi (boş = tamam).
	 *
	 * @param array $demo Demo.
	 * @return string[]
	 */
	public static function problems( array $demo ): array {
		$out = array();
		$req = $demo['requires'];
		if ( '' !== $req['wordpress'] && version_compare( get_bloginfo( 'version' ), $req['wordpress'], '<' ) ) {
			/* translators: %s: version number. */
			$out[] = sprintf( __( 'WordPress %s or newer', 'candar-toolkit' ), $req['wordpress'] );
		}
		if ( '' !== $req['php'] && version_compare( PHP_VERSION, $req['php'], '<' ) ) {
			/* translators: %s: version number. */
			$out[] = sprintf( __( 'PHP %s or newer', 'candar-toolkit' ), $req['php'] );
		}
		foreach ( $req['plugins'] as $slug ) {
			if ( ! self::plugin_active( $slug ) ) {
				/* translators: %s: plugin name or slug. */
				$out[] = sprintf( __( 'Active plugin: %s', 'candar-toolkit' ), self::plugin_name( $slug ) );
			}
		}
		return $out;
	}

	/**
	 * Kısa adı verilen eklenti etkin mi (klasör adıyla)?
	 *
	 * @param string $slug Kısa ad.
	 */
	public static function plugin_active( string $slug ): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $file ) {
			if ( 0 === strpos( (string) $file, $slug . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bilinen eklentilerin okunur adı.
	 *
	 * @param string $slug Kısa ad.
	 */
	public static function plugin_name( string $slug ): string {
		$names = array(
			'woocommerce'      => 'WooCommerce',
			'fluentform'       => 'Fluent Forms',
			'wpforms-lite'     => 'WPForms Lite',
			'seo-by-rank-math' => 'Rank Math SEO',
		);
		return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
	}
}
