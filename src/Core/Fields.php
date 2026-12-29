<?php
/**
 * Alan türleri: tanımın doğrulanması / tamamlanması, varsayılan değerler, karşılaştırma için normalleştirme ve kayıt temizliği.
 * API: CANDAR-TOOLKIT-API.md §4.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Alan türü işlemleri (durumsuz).
 */
final class Fields {

	/** Format 1 alan türleri. */
	const TYPES = array( 'text', 'textarea', 'url', 'email', 'number', 'checkbox', 'select', 'radio', 'page', 'image', 'file', 'icon', 'color', 'repeater', 'sections', 'list', 'note' );

	/** Satır (tekrarlayıcı, bölüm türü) içinde kullanılamayan türler. */
	const NOT_IN_ROW = array( 'repeater', 'sections', 'list', 'note' );

	/** Blokta kullanılamayan türler. */
	const NOT_IN_BLOCK = array( 'list', 'note', 'sections' );

	/** Satır dizisi tutan türler. */
	const ROW_TYPES = array( 'repeater', 'sections', 'list' );

	/** En çok satır (sınırsız büyümeye karşı). */
	const MAX_ROWS = 500;

	/** Bilinen dinamik seçim kaynakları (list:, content: önekleri ayrıca). */
	const SOURCES = array( 'page', 'post', 'category', 'product', 'product_cat', 'product_tag', 'attribute', 'pattern', 'form', 'menu' );

	/**
	 * Alan tanımını doğrular ve eksik anahtarları tamamlar.
	 *
	 * @param mixed  $field   Ham tanım.
	 * @param string $path    Hata iletisi için yol (screens.general.sections.0.fields.phone).
	 * @param string $context 'screen', 'row' ya da 'block'.
	 * @param array  $errors  Hata listesi (eklenir).
	 * @return array|null Geçersizse null.
	 */
	public static function normalize( $field, string $path, string $context, array &$errors ): ?array {
		if ( ! is_array( $field ) || empty( $field['type'] ) || ! is_string( $field['type'] ) ) {
			$errors[] = $path . ': missing "type"';
			return null;
		}
		$type = $field['type'];
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$errors[] = $path . ': unknown type "' . $type . '"';
			return null;
		}
		if ( ( 'row' === $context && in_array( $type, self::NOT_IN_ROW, true ) ) || ( 'block' === $context && in_array( $type, self::NOT_IN_BLOCK, true ) ) ) {
			$errors[] = $path . ': type "' . $type . '" is not allowed here';
			return null;
		}
		$field         += array(
			'label' => '',
			'desc'  => '',
		);
		$field['label'] = (string) $field['label'];
		$field['desc']  = (string) $field['desc'];
		if ( isset( $field['width'] ) ) {
			$field['width'] = max( 1, min( 12, (int) $field['width'] ) );
		}
		if ( isset( $field['show_if'] ) ) {
			$field['show_if'] = self::normalize_condition( $field['show_if'], $path, $errors );
		}
		if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
			if ( ! isset( $field['options'] ) ) {
				$errors[] = $path . ': "options" is required for ' . $type;
				return null;
			}
			if ( ! self::valid_source( $field['options'] ) ) {
				$errors[] = $path . ': unknown options source "' . ( is_string( $field['options'] ) ? $field['options'] : gettype( $field['options'] ) ) . '"';
				return null;
			}
		}
		if ( 'page' === $type ) {
			$field['options'] = 'page';
		}
		if ( 'select' === $type ) {
			$field['multiple'] = ! empty( $field['multiple'] );
		}
		if ( 'repeater' === $type ) {
			$sub = self::normalize_set( isset( $field['fields'] ) ? $field['fields'] : null, $path . '.fields', 'row', $errors );
			if ( ! $sub ) {
				$errors[] = $path . ': repeater needs "fields"';
				return null;
			}
			$field['fields']  = $sub;
			$field['summary'] = isset( $field['summary'] ) ? array_values( array_intersect( (array) $field['summary'], array_keys( $sub ) ) ) : array();
			if ( ! $field['summary'] ) {
				foreach ( $sub as $k => $sd ) {
					if ( 'text' === $sd['type'] ) {
						$field['summary'] = array( $k );
						break;
					}
				}
			}
			$field['max']   = isset( $field['max'] ) ? max( 1, min( self::MAX_ROWS, (int) $field['max'] ) ) : self::MAX_ROWS;
			$field['carry'] = isset( $field['carry'] ) ? array_values( array_intersect( (array) $field['carry'], array_keys( $sub ) ) ) : array();
		}
		if ( 'sections' === $type ) {
			$kinds = array();
			$raw   = isset( $field['kinds'] ) && is_array( $field['kinds'] ) ? $field['kinds'] : array();
			foreach ( $raw as $kk => $kd ) {
				if ( ! is_string( $kk ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/', $kk ) || 'pattern' === $kk ) {
					$errors[] = $path . '.kinds: invalid kind name "' . $kk . '"';
					continue;
				}
				$kd           = is_array( $kd ) ? $kd : array();
				$kinds[ $kk ] = array(
					'label'  => isset( $kd['label'] ) ? (string) $kd['label'] : $kk,
					'single' => ! empty( $kd['single'] ),
					'fields' => isset( $kd['fields'] ) ? self::normalize_set( $kd['fields'], $path . '.kinds.' . $kk . '.fields', 'row', $errors, array( 'kind', 'show', 'id', 'pattern' ) ) : array(),
				);
			}
			if ( ! $kinds ) {
				$errors[] = $path . ': sections needs "kinds"';
				return null;
			}
			$field['kinds']         = $kinds;
			$field['allow_pattern'] = ! empty( $field['allow_pattern'] );
		}
		if ( 'list' === $type ) {
			$field['with_icon'] = ! empty( $field['with_icon'] );
		}
		$field['default'] = array_key_exists( 'default', $field ) ? self::normalize_value( $field, $field['default'] ) : self::empty_value( $field );
		return $field;
	}

	/**
	 * Alan kümesini (anahtar => tanım) doğrular.
	 *
	 * @param mixed  $fields   Ham küme.
	 * @param string $path     Yol.
	 * @param string $context  Bağlam.
	 * @param array  $errors   Hatalar.
	 * @param array  $reserved Kullanılamayan anahtarlar.
	 */
	public static function normalize_set( $fields, string $path, string $context, array &$errors, array $reserved = array() ): array {
		$out = array();
		if ( ! is_array( $fields ) ) {
			return $out;
		}
		foreach ( $fields as $key => $field ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $key ) || in_array( $key, $reserved, true ) ) {
				$errors[] = $path . ': invalid field key "' . $key . '"';
				continue;
			}
			$n = self::normalize( $field, $path . '.' . $key, $context, $errors );
			if ( null !== $n ) {
				$out[ $key ] = $n;
			}
		}
		return $out;
	}

	/**
	 * Koşul: array( alan, değer ) | array( alan, array( a, b ) ) | array( alan, değer, '!=' ).
	 *
	 * @param mixed  $cond   Ham koşul.
	 * @param string $path   Yol.
	 * @param array  $errors Hatalar.
	 */
	public static function normalize_condition( $cond, string $path, array &$errors ): ?array {
		if ( ! is_array( $cond ) || ! isset( $cond[0], $cond[1] ) || ! is_string( $cond[0] ) ) {
			$errors[] = $path . ': invalid "show_if"';
			return null;
		}
		$values = is_array( $cond[1] ) ? array_values( $cond[1] ) : array( $cond[1] );
		$values = array_map(
			static function ( $v ) {
				return is_bool( $v ) ? ( $v ? '1' : '0' ) : (string) $v;
			},
			$values
		);
		return array(
			'field'  => $cond[0],
			'values' => $values,
			'not'    => isset( $cond[2] ) && '!=' === $cond[2],
		);
	}

	/**
	 * Seçim kaynağı geçerli mi?
	 *
	 * @param mixed $options Kaynak.
	 */
	public static function valid_source( $options ): bool {
		if ( is_array( $options ) ) {
			return true;
		}
		if ( ! is_string( $options ) ) {
			return false;
		}
		return in_array( $options, self::SOURCES, true ) || (bool) preg_match( '/^(list|content):[a-z][a-z0-9_]*$/', $options ) || has_filter( 'candar_toolkit/options_source' );
	}

	/**
	 * Türün boş değeri.
	 *
	 * @param array $field Alan.
	 * @return mixed
	 */
	public static function empty_value( array $field ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return false;
			case 'number':
				return 0;
			case 'page':
			case 'image':
			case 'file':
				return 0;
			case 'repeater':
			case 'sections':
			case 'list':
				return array();
			case 'note':
				return null;
			case 'select':
				return ! empty( $field['multiple'] ) ? array() : '';
			default:
				return '';
		}
	}

	/**
	 * Değeri türün kayıtlı biçimine getirir (tanımdaki varsayılan ve karşılaştırma için). Temizlik yapmaz, biçimi düzeltir.
	 *
	 * @param array $field Alan.
	 * @param mixed $value Değer.
	 * @return mixed
	 */
	public static function normalize_value( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return (bool) $value;
			case 'number':
				return is_numeric( $value ) ? $value + 0 : 0;
			case 'page':
			case 'image':
			case 'file':
				return is_numeric( $value ) ? (int) $value : 0;
			case 'select':
				if ( ! empty( $field['multiple'] ) ) {
					return array_values( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) );
				}
				return is_scalar( $value ) ? (string) $value : '';
			case 'repeater':
				return self::normalize_rows( $field, $value );
			case 'sections':
				return self::normalize_sections( $field, $value );
			case 'list':
				return self::normalize_list( $field, $value );
			case 'note':
				return null;
			default:
				if ( is_bool( $value ) ) {
					return $value ? '1' : '';
				}
				return is_scalar( $value ) ? (string) $value : '';
		}
	}

	/**
	 * Tekrarlayıcı satırları: her satırda tanımdaki tüm alt alanlar, tanım sırasıyla.
	 *
	 * @param array $field Alan.
	 * @param mixed $rows  Satırlar.
	 */
	public static function normalize_rows( array $field, $rows ): array {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = self::normalize_row( $field['fields'], $row );
		}
		return $out;
	}

	/**
	 * Tek satır.
	 *
	 * @param array $fields Alt alanlar.
	 * @param array $row    Satır.
	 */
	public static function normalize_row( array $fields, array $row ): array {
		$n = array();
		foreach ( $fields as $k => $sd ) {
			$n[ $k ] = array_key_exists( $k, $row ) ? self::normalize_value( $sd, $row[ $k ] ) : $sd['default'];
		}
		return $n;
	}

	/**
	 * Bölüm listesi satırları: kind, show, id, (pattern), tür alanları. Kimliksiz satıra sırayla d0, d1... verilir.
	 *
	 * @param array $field Alan.
	 * @param mixed $rows  Satırlar.
	 */
	public static function normalize_sections( array $field, $rows ): array {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( array_values( $rows ) as $i => $row ) {
			if ( ! is_array( $row ) || empty( $row['kind'] ) || ! is_string( $row['kind'] ) ) {
				continue;
			}
			$kind = $row['kind'];
			if ( 'pattern' === $kind ) {
				if ( empty( $field['allow_pattern'] ) ) {
					continue;
				}
				$fields = array();
			} elseif ( isset( $field['kinds'][ $kind ] ) ) {
				$fields = $field['kinds'][ $kind ]['fields'];
			} else {
				continue;
			}
			$n = array(
				'kind' => $kind,
				'show' => array_key_exists( 'show', $row ) ? (bool) $row['show'] : true,
				'id'   => isset( $row['id'] ) && is_string( $row['id'] ) && preg_match( '/^[a-z0-9]{1,20}$/', $row['id'] ) ? $row['id'] : 'd' . $i,
			);
			if ( 'pattern' === $kind ) {
				$n['pattern'] = isset( $row['pattern'] ) && is_numeric( $row['pattern'] ) ? (int) $row['pattern'] : 0;
			}
			$out[] = $n + self::normalize_row( $fields, $row );
		}
		return $out;
	}

	/**
	 * Yönetilen liste: array( array( 'name', 'icon' ) ). Düz ad dizisi de kabul edilir.
	 *
	 * @param array $field Alan.
	 * @param mixed $rows  Satırlar.
	 */
	public static function normalize_list( array $field, $rows ): array {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			if ( is_scalar( $row ) ) {
				$row = array( 'name' => (string) $row );
			}
			if ( ! is_array( $row ) || ! isset( $row['name'] ) || ! is_scalar( $row['name'] ) ) {
				continue;
			}
			$n = array( 'name' => (string) $row['name'] );
			if ( ! empty( $field['with_icon'] ) ) {
				$n['icon'] = isset( $row['icon'] ) && is_scalar( $row['icon'] ) ? (string) $row['icon'] : '';
			}
			$out[] = $n;
		}
		return $out;
	}

	/**
	 * Formdan gelen değeri türüne göre temizler. Yapısı bozuk değer (dizi beklenmeyen yerde dizi gibi) boş değere döner.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham değer (wp_unslash'lı).
	 * @return mixed
	 */
	public static function sanitize( array $field, $raw ) {
		switch ( $field['type'] ) {
			case 'text':
				return Sanitize::line( $raw );
			case 'textarea':
				return ! empty( $field['html'] ) ? Sanitize::html( $raw ) : Sanitize::lines( $raw );
			case 'url':
				return Sanitize::link( $raw );
			case 'email':
				return is_scalar( $raw ) ? sanitize_email( (string) $raw ) : '';
			case 'number':
				return self::sanitize_number( $field, $raw );
			case 'checkbox':
				if ( is_array( $raw ) ) { // Gizli "0" + onay kutusu "1": son gelen geçerli.
					$raw = end( $raw );
				}
				return is_scalar( $raw ) && '1' === (string) $raw;
			case 'select':
			case 'radio':
				return self::sanitize_choice( $field, $raw );
			case 'page':
			case 'image':
			case 'file':
				return self::sanitize_post_id( $field, $raw );
			case 'icon':
				return Icons::sanitize( $raw );
			case 'color':
				$c = is_scalar( $raw ) ? sanitize_hex_color( trim( (string) $raw ) ) : '';
				return $c ? strtoupper( $c ) : '';
			case 'repeater':
				return self::sanitize_rows( $field, $raw );
			case 'sections':
				return self::sanitize_sections( $field, $raw );
			case 'list':
				return self::sanitize_list( $field, $raw );
			default:
				return null;
		}
	}

	/**
	 * Sayı.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham değer.
	 * @return int|float
	 */
	private static function sanitize_number( array $field, $raw ) {
		if ( ! is_scalar( $raw ) || ! is_numeric( trim( str_replace( ',', '.', (string) $raw ) ) ) ) {
			return $field['default'];
		}
		$v = trim( str_replace( ',', '.', (string) $raw ) ) + 0;
		if ( isset( $field['min'] ) && $v < $field['min'] ) {
			$v = $field['min'];
		}
		if ( isset( $field['max'] ) && $v > $field['max'] ) {
			$v = $field['max'];
		}
		return $v;
	}

	/**
	 * Seçim: izinli değer, listede olmayanı koru (allow_unlisted) ya da boş.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham değer.
	 * @return string|string[]
	 */
	private static function sanitize_choice( array $field, $raw ) {
		if ( ! empty( $field['multiple'] ) ) {
			$out = array();
			foreach ( is_array( $raw ) ? $raw : array() as $item ) {
				$v = self::sanitize_choice( array( 'multiple' => false ) + $field, $item );
				if ( '' !== $v && ! in_array( $v, $out, true ) ) {
					$out[] = $v;
				}
				if ( count( $out ) >= 200 ) {
					break;
				}
			}
			return $out;
		}
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$v = Sanitize::line( $raw );
		if ( '' === $v ) {
			return '';
		}
		if ( Sources::valid( $field, $v ) || ! empty( $field['allow_unlisted'] ) ) {
			return $v;
		}
		return '';
	}

	/**
	 * Yazı / ek kimliği; türü denetlenir.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham değer.
	 */
	private static function sanitize_post_id( array $field, $raw ): int {
		$id = is_scalar( $raw ) ? absint( $raw ) : 0;
		if ( ! $id ) {
			return 0;
		}
		$type = get_post_type( $id );
		if ( 'page' === $field['type'] ) {
			return 'page' === $type ? $id : 0;
		}
		if ( 'attachment' !== $type ) {
			return 0;
		}
		if ( 'image' === $field['type'] && ! wp_attachment_is_image( $id ) ) {
			return 0;
		}
		if ( 'file' === $field['type'] && ! empty( $field['mime'] ) ) {
			$mime = (string) get_post_mime_type( $id );
			if ( ! in_array( $mime, (array) $field['mime'], true ) ) {
				return 0;
			}
		}
		return $id;
	}

	/**
	 * Satır tümüyle boş mu (tüm alanlar türün boş değerinde)?
	 *
	 * @param array $fields Alt alanlar.
	 * @param array $row    Satır.
	 */
	private static function row_is_empty( array $fields, array $row ): bool {
		foreach ( $fields as $k => $sd ) {
			if ( 'checkbox' === $sd['type'] ) {
				continue; // Onay kutusu tek başına satırı dolu saymaz.
			}
			if ( isset( $row[ $k ] ) && self::empty_value( $sd ) !== $row[ $k ] && '' !== $row[ $k ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tekrarlayıcı. Satırlar gelen sırayla; tümüyle boş satır atılır.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham satırlar.
	 */
	private static function sanitize_rows( array $field, $raw ): array {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = array();
			foreach ( $field['fields'] as $k => $sd ) {
				$clean[ $k ] = self::sanitize( $sd, isset( $row[ $k ] ) ? $row[ $k ] : self::absent( $sd ) );
			}
			if ( self::row_is_empty( $field['fields'], $clean ) ) {
				continue;
			}
			$out[] = $clean;
			if ( count( $out ) >= $field['max'] ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Formda hiç gelmeyen alanın ham değeri (onay kutusu işaretsiz = kapalı).
	 *
	 * @param array $field Alan.
	 * @return mixed
	 */
	private static function absent( array $field ) {
		return 'checkbox' === $field['type'] ? '0' : ( self::is_multi( $field ) ? array() : '' );
	}

	/**
	 * Çoklu değer tutan alan mı?
	 *
	 * @param array $field Alan.
	 */
	private static function is_multi( array $field ): bool {
		return in_array( $field['type'], self::ROW_TYPES, true ) || ( 'select' === $field['type'] && ! empty( $field['multiple'] ) );
	}

	/**
	 * Bölüm listesi.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham satırlar.
	 */
	private static function sanitize_sections( array $field, $raw ): array {
		$out     = array();
		$singles = array();
		$ids     = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['kind'] ) || ! is_scalar( $row['kind'] ) ) {
				continue;
			}
			$kind = (string) $row['kind'];
			if ( 'pattern' === $kind && ! empty( $field['allow_pattern'] ) ) {
				$fields = array();
			} elseif ( isset( $field['kinds'][ $kind ] ) ) {
				$fields = $field['kinds'][ $kind ]['fields'];
				if ( $field['kinds'][ $kind ]['single'] ) {
					if ( isset( $singles[ $kind ] ) ) {
						continue;
					}
					$singles[ $kind ] = true;
				}
			} else {
				continue;
			}
			$id = isset( $row['id'] ) && is_scalar( $row['id'] ) ? strtolower( (string) $row['id'] ) : '';
			if ( ! preg_match( '/^[a-z0-9]{1,20}$/', $id ) || isset( $ids[ $id ] ) ) {
				$id = 's' . strtolower( wp_generate_password( 8, false, false ) );
			}
			$ids[ $id ] = true;
			$show       = isset( $row['show'] ) ? $row['show'] : '0';
			$clean      = array(
				'kind' => $kind,
				'show' => is_array( $show ) ? '1' === (string) end( $show ) : '1' === (string) $show,
				'id'   => $id,
			);
			if ( 'pattern' === $kind ) {
				$pid              = isset( $row['pattern'] ) && is_scalar( $row['pattern'] ) ? absint( $row['pattern'] ) : 0;
				$clean['pattern'] = $pid && 'wp_block' === get_post_type( $pid ) ? $pid : 0;
				if ( ! $clean['pattern'] ) {
					continue;
				}
			}
			foreach ( $fields as $k => $sd ) {
				$clean[ $k ] = self::sanitize( $sd, isset( $row[ $k ] ) ? $row[ $k ] : self::absent( $sd ) );
			}
			$out[] = $clean;
			if ( count( $out ) >= self::MAX_ROWS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Yönetilen liste: boş ad atılır, aynı ad (büyük / küçük harf duyarsız) bir kez.
	 *
	 * @param array $field Alan.
	 * @param mixed $raw   Ham satırlar.
	 */
	private static function sanitize_list( array $field, $raw ): array {
		$out  = array();
		$seen = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = mb_substr( Sanitize::line( isset( $row['name'] ) ? $row['name'] : '' ), 0, 100 );
			$low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
			if ( '' === $name || isset( $seen[ $low ] ) ) {
				continue;
			}
			$seen[ $low ] = true;
			$clean        = array( 'name' => $name );
			if ( ! empty( $field['with_icon'] ) ) {
				$clean['icon'] = Icons::sanitize( isset( $row['icon'] ) ? $row['icon'] : '' );
			}
			$out[] = $clean;
			if ( count( $out ) >= self::MAX_ROWS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Formdan gelen liste satırlarındaki eski ad > yeni ad eşlemesi (yeniden adlandırmayı yaymak için).
	 *
	 * @param mixed $raw Ham satırlar (orig alanlı).
	 * @return array<string,string>
	 */
	public static function list_renames( $raw ): array {
		$map = array();
		if ( ! is_array( $raw ) ) {
			return $map;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['orig'], $row['name'] ) ) {
				continue;
			}
			$old = Sanitize::line( $row['orig'] );
			$new = Sanitize::line( $row['name'] );
			if ( '' !== $old && '' !== $new && $old !== $new ) {
				$map[ $old ] = $new;
			}
		}
		return $map;
	}

	/**
	 * Koşul sağlanıyor mu (sunucu tarafı; çizimde başlangıç görünürlüğü için)?
	 *
	 * @param array|null $cond   Normalleşmiş koşul.
	 * @param array      $values Alan değerleri (aynı kapsam).
	 */
	public static function condition_met( ?array $cond, array $values ): bool {
		if ( ! $cond ) {
			return true;
		}
		$v = array_key_exists( $cond['field'], $values ) ? $values[ $cond['field'] ] : '';
		if ( is_bool( $v ) ) {
			$v = $v ? '1' : '0';
		}
		$hit = is_scalar( $v ) && in_array( (string) $v, $cond['values'], true );
		return $cond['not'] ? ! $hit : $hit;
	}
}
