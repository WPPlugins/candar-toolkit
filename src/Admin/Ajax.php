<?php
/**
 * Yönetim AJAX uçları: aramalı seçim (ürün), yönetilen listeye ad ekleme. Her uç önce nonce, sonra yetki; aramalı seçim
 * yalnız kullanıcının görebileceği kayıtları döndürür (yayındaki herkese açık, ötekiler edit_post ile).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Sanitize;
use Candar\Toolkit\Core\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX.
 */
final class Ajax {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_candar_toolkit_find_posts', array( __CLASS__, 'find_posts' ) );
		add_action( 'wp_ajax_candar_toolkit_list_add', array( __CLASS__, 'list_add' ) );
	}

	/**
	 * Aramalı seçim: kaynak + sorgu > en çok 20 sonuç. Kullanıcı türün kayıtlarını düzenleyebilmeli; yayında olmayan ya da
	 * parolalı her sonuç için ayrıca o kaydın edit_post izni denetlenir, izni olmayan sonuç dönmez.
	 */
	public static function find_posts(): void {
		Request::verify_ajax( 'candar_toolkit_admin', 'edit_posts' );
		$type = Sources::post_type( sanitize_key( Request::value( 'source', 'post' ) ) );
		if ( '' === $type || ! post_type_exists( $type ) ) {
			wp_send_json_error( 'source', 400 );
		}
		$object = get_post_type_object( $type );
		if ( ! $object || ! current_user_can( $object->cap->edit_posts ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'candar-toolkit' ), 403 );
		}
		$q     = mb_substr( Sanitize::line( Request::value( 'q', 'post' ) ), 0, 100 );
		$query = new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				's'                      => $q,
				'posts_per_page'         => 40,
				'perm'                   => 'readable',
				'no_found_rows'          => true,
				'orderby'                => '' === $q ? 'date' : 'relevance',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$out   = array();
		foreach ( $query->posts as $p ) {
			$public = 'publish' === $p->post_status && '' === $p->post_password;
			if ( ! $public && ! current_user_can( 'edit_post', $p->ID ) ) {
				continue; // Görme izni olmayan taslak, özel ya da parolalı kayıt dönmez.
			}
			if ( count( $out ) >= 20 ) {
				break;
			}
			$out[] = array(
				'id'   => (string) $p->ID,
				'text' => ( '' !== $p->post_title ? $p->post_title : '#' . $p->ID ) . ( 'publish' !== $p->post_status ? ' (' . $p->post_status . ')' : '' ),
			);
		}
		wp_send_json_success( $out );
	}

	/**
	 * Yönetilen listeye ad ekler (tema ekranındaki 'list' alanı).
	 */
	public static function list_add(): void {
		Request::verify_ajax( 'candar_toolkit_admin' );
		$key   = sanitize_key( Request::value( 'list', 'post' ) );
		$name  = mb_substr( Sanitize::line( Request::value( 'name', 'post' ) ), 0, 100 );
		$field = Definition::field( $key );
		if ( ! $field || 'list' !== $field['type'] || '' === $name ) {
			wp_send_json_error( __( 'Could not be added.', 'candar-toolkit' ), 400 );
		}
		$screen = Definition::screen_of( $key );
		$raw    = Options::raw( $screen );
		$rows   = array_key_exists( $key, $raw ) ? Fields::normalize_value( $field, $raw[ $key ] ) : $field['default'];
		foreach ( $rows as $row ) {
			if ( mb_strtolower( $row['name'] ) === mb_strtolower( $name ) ) {
				wp_send_json_success( array( 'name' => $row['name'] ) );
			}
		}
		$row = array( 'name' => $name );
		if ( $field['with_icon'] ) {
			$row['icon'] = '';
		}
		$rows[]      = $row;
		$raw[ $key ] = $rows;
		update_option( Options::option_name( $screen ), $raw, true );
		Options::flush();
		Sources::flush();
		wp_send_json_success( array( 'name' => $name ) );
	}
}
