<?php
/**
 * Ayarsız, her zaman açık korumalar (API §19.1): sürüm bilgisi, X-Powered-By, kullanıcı adı sızıntıları, panelden dosya düzenleme.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Security;

use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Her zaman açık korumalar.
 */
final class Always {

	/**
	 * Kancaları kaydeder (eklenti yüklenirken; giriş, REST, AJAX ve yönetim dahil).
	 */
	public static function register(): void {
		self::remove_powered_by();
		add_filter( 'wp_headers', array( __CLASS__, 'headers' ) );
		add_filter( 'the_generator', '__return_empty_string' );

		// Kullanıcı adları.
		add_action( 'template_redirect', array( __CLASS__, 'author_redirect' ), 1 );
		add_filter( 'rest_endpoints', array( __CLASS__, 'rest_endpoints' ) );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemap_provider' ), 10, 2 );
		add_filter( 'oembed_response_data', array( __CLASS__, 'oembed' ) );
		foreach ( array( 'display_name', 'nickname', 'user_login', 'user_nicename' ) as $field ) {
			add_filter( 'get_the_author_' . $field, array( __CLASS__, 'author_name' ) );
		}
		foreach ( array( 'first_name', 'last_name', 'user_email', 'user_url', 'description' ) as $field ) {
			add_filter( 'get_the_author_' . $field, array( __CLASS__, 'author_empty' ) );
		}
		add_filter( 'the_author', array( __CLASS__, 'author_name' ) );
		add_filter( 'author_link', array( __CLASS__, 'author_link' ) );
		add_filter( 'get_avatar', array( __CLASS__, 'avatar' ), 10, 2 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'comment_class', array( __CLASS__, 'comment_class' ) );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'rank_math' ), 99 );

		// Panelden dosya düzenleme (init sonrası: erken çeviri yüklemesi olmasın).
		add_action( 'init', array( __CLASS__, 'file_editing' ) );
	}

	/**
	 * PHP sürüm başlığını kaldırır (eklenti yüklenirken; çıktı başlamadan).
	 */
	private static function remove_powered_by(): void {
		if ( function_exists( 'header_remove' ) && ! headers_sent() ) {
			header_remove( 'X-Powered-By' );
		}
	}

	/**
	 * WordPress'in başlık listesinden X-Powered-By (önbellek eklentisi eklediyse).
	 *
	 * @param array $headers Başlıklar.
	 * @return array
	 */
	public static function headers( $headers ) {
		if ( is_array( $headers ) ) {
			unset( $headers['X-Powered-By'] );
		}
		self::remove_powered_by();
		return $headers;
	}

	/**
	 * Ön yüz mü (yönetim ve yazı düzenleyen kullanıcının REST isteği değil)?
	 */
	public static function front(): bool {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * ?author=N ve yazar arşivi > ana sayfa.
	 */
	public static function author_redirect(): void {
		$has_param = Request::has( 'author' ) || Request::has( 'author_name' );
		if ( is_author() || $has_param ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Kullanıcı uçları yalnız yazı düzenleyebilenlere.
	 *
	 * @param array $endpoints Uçlar.
	 * @return array
	 */
	public static function rest_endpoints( $endpoints ) {
		if ( ! is_array( $endpoints ) || current_user_can( 'edit_posts' ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Site haritasında kullanıcılar yok.
	 *
	 * @param mixed  $provider Sağlayıcı.
	 * @param string $name     Ad.
	 * @return mixed
	 */
	public static function sitemap_provider( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Yanıt (oEmbed): içinde yazar adı ve adresi yok.
	 *
	 * @param array $data Veri.
	 * @return array
	 */
	public static function oembed( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}
		return $data;
	}

	/**
	 * Ön yüzde yazar adı yerine site adı.
	 *
	 * @param mixed $value Değer.
	 * @return mixed
	 */
	public static function author_name( $value ) {
		return self::front() ? get_bloginfo( 'name' ) : $value;
	}

	/**
	 * Ön yüzde yazarın kişisel bilgisi boş.
	 *
	 * @param mixed $value Değer.
	 * @return mixed
	 */
	public static function author_empty( $value ) {
		return self::front() ? '' : $value;
	}

	/**
	 * Yazar adresi > ana sayfa.
	 *
	 * @param string $link Adres.
	 * @return string
	 */
	public static function author_link( $link ) {
		return self::front() ? home_url( '/' ) : $link;
	}

	/**
	 * Kayıtlı kullanıcının Gravatar'ı yok (e-posta özeti ve profil dışarı çıkmasın).
	 *
	 * @param string $avatar      HTML.
	 * @param mixed  $id_or_email Kullanıcı.
	 * @return string
	 */
	public static function avatar( $avatar, $id_or_email ) {
		if ( ! self::front() ) {
			return $avatar;
		}
		$user_id = 0;
		if ( is_numeric( $id_or_email ) ) {
			$user_id = (int) $id_or_email;
		} elseif ( $id_or_email instanceof \WP_User ) {
			$user_id = (int) $id_or_email->ID;
		} elseif ( $id_or_email instanceof \WP_Post ) {
			$user_id = (int) $id_or_email->post_author;
		} elseif ( $id_or_email instanceof \WP_Comment ) {
			$user_id = (int) $id_or_email->user_id;
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user    = get_user_by( 'email', $id_or_email );
			$user_id = $user ? (int) $user->ID : 0;
		}
		return $user_id ? '' : $avatar;
	}

	/**
	 * Gövde sınıflarında yazar adı yok.
	 *
	 * @param array $classes Sınıflar.
	 * @return array
	 */
	public static function body_class( $classes ) {
		return is_array( $classes ) ? array_values(
			array_filter(
				$classes,
				static function ( $c ) {
					return 0 !== strpos( (string) $c, 'author-' );
				}
			)
		) : $classes;
	}

	/**
	 * Yorum sınıflarında yazar adı yok.
	 *
	 * @param array $classes Sınıflar.
	 * @return array
	 */
	public static function comment_class( $classes ) {
		return is_array( $classes ) ? array_values(
			array_filter(
				$classes,
				static function ( $c ) {
					return 0 !== strpos( (string) $c, 'comment-author-' );
				}
			)
		) : $classes;
	}

	/**
	 * Rank Math şemasında Person / ProfilePage yok; yazara bağlı alan kurum olur.
	 *
	 * @param array $data Varlıklar.
	 * @return array
	 */
	public static function rank_math( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$org = array(
			'@type' => 'Organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);
		foreach ( $data as $k => $entity ) {
			if ( ! is_array( $entity ) ) {
				continue;
			}
			$types = isset( $entity['@type'] ) ? (array) $entity['@type'] : array();
			if ( array_intersect( $types, array( 'Person', 'ProfilePage' ) ) ) {
				unset( $data[ $k ] );
				continue;
			}
			if ( isset( $entity['author'] ) ) {
				$data[ $k ]['author'] = $org;
			}
		}
		return $data;
	}

	/**
	 * Panelden tema / eklenti dosyası düzenleme kapalı.
	 */
	public static function file_editing(): void {
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 2 );
	}

	/**
	 * Yetki eşleme.
	 *
	 * @param array  $caps Yetkiler.
	 * @param string $cap  İstenen.
	 * @return array
	 */
	public static function map_meta_cap( $caps, $cap ) {
		return in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ? array( 'do_not_allow' ) : $caps;
	}
}
