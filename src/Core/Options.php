<?php
/**
 * Tema ekranlarının verisi: okuma (kayıt yoksa tanımdaki varsayılan) ve kayıt.
 *
 * Kayıt kuralı: yalnız varsayılandan farklı değerler saklanır (varsayılana eşitse anahtar silinir). Böylece "değişmeden kaydet"
 * seçeneği bayt bayt aynı bırakır ve temanın sonraki sürümünde değişen varsayılanlar dokunulmamış sitelere de yansır.
 * Tanımda olmayan (eski) anahtarlar korunur. Seçenek adı candar_toolkit_<prefix>_<ekran> (API §12.1).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Ekran verisi.
 */
final class Options {

	/**
	 * İstek içi önbellek: ekran => kayıtlı dizi.
	 *
	 * @var array
	 */
	private static $raw = array();

	/**
	 * Ekranın seçenek adı.
	 *
	 * @param string $screen Ekran kimliği.
	 */
	public static function option_name( string $screen ): string {
		if ( Definition::is_common( $screen ) ) {
			return 'candar_toolkit_' . $screen; // Ortak ekran: site geneli (API §19).
		}
		$def = Definition::get();
		if ( $def && isset( $def['own_screens'][ $screen ] ) ) {
			return 'candar_toolkit_' . str_replace( '-', '_', $screen ); // Toolkit ekranı: site geneli, temalar arasında taşınır.
		}
		return 'candar_toolkit_' . ( $def ? $def['prefix'] : 'x' ) . '_' . str_replace( '-', '_', $screen );
	}

	/**
	 * Ekranın kayıtlı (yalnız varsayılandan farklı) değerleri.
	 *
	 * @param string $screen Ekran kimliği.
	 */
	public static function raw( string $screen ): array {
		if ( ! isset( self::$raw[ $screen ] ) ) {
			$v                    = get_option( self::option_name( $screen ), array() );
			self::$raw[ $screen ] = is_array( $v ) ? $v : array();
		}
		return self::$raw[ $screen ];
	}

	/**
	 * Belirli bir ekranın alan değeri (ortak ekranlar için; kayıt yoksa tanımdaki varsayılan). init'ten önce çağrılmaz.
	 *
	 * @param string $screen   Ekran kimliği.
	 * @param string $key      Alan anahtarı.
	 * @param mixed  $fallback Alan yoksa.
	 * @return mixed
	 */
	public static function screen_value( string $screen, string $key, $fallback = null ) {
		$conf   = Definition::screen( $screen );
		$fields = $conf ? Definition::screen_fields( $conf ) : array();
		if ( ! isset( $fields[ $key ] ) ) {
			return $fallback;
		}
		$raw = self::raw( $screen );
		return array_key_exists( $key, $raw ) ? Fields::normalize_value( $fields[ $key ], $raw[ $key ] ) : $fields[ $key ]['default'];
	}

	/**
	 * Ortak ekranın kayıtlı ham değeri (init'ten önce de okunur; tanım kurulmaz). Kayıt yoksa $fallback.
	 *
	 * @param string $screen   Ekran kimliği.
	 * @param string $key      Alan anahtarı.
	 * @param mixed  $fallback Varsayılan.
	 * @return mixed
	 */
	public static function stored( string $screen, string $key, $fallback = null ) {
		$raw = self::raw( $screen );
		return array_key_exists( $key, $raw ) ? $raw[ $key ] : $fallback;
	}

	/**
	 * Alan değeri (kayıt yoksa varsayılan; boşsa ve 'inherit' varsa devralınan).
	 *
	 * @param string $key      Alan anahtarı.
	 * @param mixed  $fallback Alan tanımsızsa.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$field = Definition::field( $key );
		if ( ! $field ) {
			return $fallback;
		}
		$raw   = self::raw( Definition::screen_of( $key ) );
		$value = array_key_exists( $key, $raw ) ? Fields::normalize_value( $field, $raw[ $key ] ) : $field['default'];
		if ( ( '' === $value || 0 === $value ) && ! empty( $field['inherit'] ) && is_string( $field['inherit'] ) && $field['inherit'] !== $key ) {
			$value = self::inherited( $field['inherit'], $value );
		}
		return $value;
	}

	/**
	 * Devralınan değer: başka alan ya da şirket bilgisi (company:phone).
	 *
	 * @param string $source Kaynak.
	 * @param mixed  $value  Boş değer.
	 * @return mixed
	 */
	private static function inherited( string $source, $value ) {
		if ( 0 === strpos( $source, 'company:' ) ) {
			$company = get_option( 'candar_toolkit_company', array() );
			$k       = substr( $source, 8 );
			return is_array( $company ) && isset( $company[ $k ] ) && is_scalar( $company[ $k ] ) ? (string) $company[ $k ] : $value;
		}
		static $depth = 0;
		if ( $depth > 3 ) {
			return $value;
		}
		++$depth;
		$v = self::get( $source, $value );
		--$depth;
		return $v;
	}

	/**
	 * Metin alanı: boşsa ve empty_default varsa varsayılan.
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function text( string $key ): string {
		$field = Definition::field( $key );
		$value = self::get( $key, '' );
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' === $value && $field && ! empty( $field['empty_default'] ) ) {
			return is_scalar( $field['default'] ) ? (string) $field['default'] : '';
		}
		return $value;
	}

	/**
	 * Satır dizisi tutan alanın satırları (asıl sıra ve indeksle).
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function rows( string $key ): array {
		$value = self::get( $key, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Bölüm listesinin görünen satırları; tür alanlarının varsayılanlarıyla.
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function sections( string $key ): array {
		$field = Definition::field( $key );
		if ( ! $field || 'sections' !== $field['type'] ) {
			return array();
		}
		$out = array();
		foreach ( self::rows( $key ) as $row ) {
			if ( ! empty( $row['show'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Yönetilen listedeki adlar.
	 *
	 * @param string $key Alan anahtarı.
	 * @return string[]
	 */
	public static function list_names( string $key ): array {
		$field = Definition::field( $key );
		if ( ! $field || 'list' !== $field['type'] ) {
			return array();
		}
		return array_values( wp_list_pluck( self::rows( $key ), 'name' ) );
	}

	/**
	 * Formdan gelen ekran değerlerini temizler ve kaydeder. Değişiklik yoksa seçenek hiç yazılmaz.
	 *
	 * @param string     $screen_id Ekran kimliği.
	 * @param array      $posted    Ham form değerleri (ctk[...]).
	 * @param array|null $present   Formda çizilen alanlar (ctk_present[]); listede olmayan alana dokunulmaz. null = tümü.
	 * @return bool Değişti mi?
	 */
	public static function save( string $screen_id, array $posted, ?array $present = null ): bool {
		$screen = Definition::screen( $screen_id );
		if ( ! $screen || 'settings' !== $screen['type'] ) {
			return false;
		}
		$old     = self::raw( $screen_id );
		$new     = $old;
		$renames = array();
		foreach ( Definition::screen_fields( $screen ) as $key => $field ) {
			if ( 'note' === $field['type'] || ( null !== $present && ! in_array( $key, $present, true ) ) ) {
				continue;
			}
			$raw   = array_key_exists( $key, $posted ) ? $posted[ $key ] : ( 'checkbox' === $field['type'] ? '0' : ( in_array( $field['type'], Fields::ROW_TYPES, true ) || ! empty( $field['multiple'] ) ? array() : '' ) );
			$value = Fields::sanitize( $field, $raw );
			if ( 'list' === $field['type'] ) {
				$map = Fields::list_renames( $raw );
				if ( $map ) {
					$renames[ $key ] = $map;
				}
			}
			if ( self::is_default( $field, $value ) ) {
				unset( $new[ $key ] );
			} else {
				$new[ $key ] = $value;
			}
		}
		if ( $new === $old ) {
			return false;
		}
		if ( array() === $new ) {
			delete_option( self::option_name( $screen_id ) );
		} else {
			update_option( self::option_name( $screen_id ), $new, true );
		}
		self::$raw[ $screen_id ] = $new;
		Sources::flush();
		foreach ( $renames as $list_key => $map ) {
			self::propagate_renames( $list_key, $map );
		}
		do_action( 'candar_toolkit/settings_saved', $screen_id, $new, $old );
		return true;
	}

	/**
	 * Değer varsayılana eşit mi? Boş bırakılan empty_default metin alanı varsayılan sayılır.
	 *
	 * @param array $field Alan.
	 * @param mixed $value Temiz değer.
	 */
	public static function is_default( array $field, $value ): bool {
		if ( '' === $value && ! empty( $field['empty_default'] ) ) {
			return true;
		}
		return Fields::normalize_value( $field, $value ) === $field['default'];
	}

	/**
	 * Yönetilen listede ad değişince, o listeye bağlı tema ekranı değerlerini günceller. Kaç değer değişti bildirilir.
	 *
	 * @param string $list_key Liste anahtarı.
	 * @param array  $map      Eski ad => yeni ad.
	 */
	public static function propagate_renames( string $list_key, array $map ): int {
		$def = Definition::get();
		if ( ! $def ) {
			return 0;
		}
		$source = 'list:' . $list_key;
		$count  = 0;
		foreach ( $def['screens'] as $sid => $screen ) {
			if ( 'settings' !== $screen['type'] ) {
				continue;
			}
			$raw     = self::raw( $sid );
			$changed = false;
			foreach ( Definition::screen_fields( $screen ) as $key => $field ) {
				// Kayıtlı değer ya da (kaydedilmemişse) varsayılan: varsayılanda eski ad geçiyorsa yeni adla kaydedilir.
				$stored  = array_key_exists( $key, $raw );
				$touched = false;
				$value   = self::rename_in_value( $field, $stored ? $raw[ $key ] : $field['default'], $source, $map, $count, $touched );
				if ( $touched ) {
					$raw[ $key ] = $value;
					$changed     = true;
				}
			}
			if ( $changed ) {
				update_option( self::option_name( $sid ), $raw, true );
				self::$raw[ $sid ] = $raw;
			}
		}
		/**
		 * Ad değişikliği başka yerlere (ürün ve içerik metası, blok öznitelikleri) de yayılsın diye.
		 *
		 * @param string $list_key Liste anahtarı.
		 * @param array  $map      Eski ad => yeni ad.
		 */
		do_action( 'candar_toolkit/list_renamed', $list_key, $map );
		if ( $count ) {
			Notices::flash(
				sprintf(
					/* translators: %d: number of values updated. */
					_n( 'The renamed list entry was updated in %d place.', 'The renamed list entries were updated in %d places.', $count, 'candar-toolkit' ),
					$count
				)
			);
		}
		return $count;
	}

	/**
	 * Değerdeki listeye bağlı seçimleri yeniden adlandırır.
	 *
	 * @param array  $field   Alan.
	 * @param mixed  $value   Değer.
	 * @param string $source  Kaynak (list:<anahtar>).
	 * @param array  $map     Eski => yeni.
	 * @param int    $count   Sayaç.
	 * @param bool   $changed Değişti mi.
	 * @return mixed
	 */
	public static function rename_in_value( array $field, $value, string $source, array $map, int &$count, bool &$changed ) {
		if ( in_array( $field['type'], array( 'select', 'radio' ), true ) && isset( $field['options'] ) && $source === $field['options'] ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $i => $v ) {
					if ( is_string( $v ) && isset( $map[ $v ] ) ) {
						$value[ $i ] = $map[ $v ];
						++$count;
						$changed = true;
					}
				}
			} elseif ( is_string( $value ) && isset( $map[ $value ] ) ) {
				$value = $map[ $value ];
				++$count;
				$changed = true;
			}
			return $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$sub_sets = array();
		if ( 'repeater' === $field['type'] ) {
			$sub_sets = array( '*' => $field['fields'] );
		} elseif ( 'sections' === $field['type'] ) {
			foreach ( $field['kinds'] as $kk => $kd ) {
				$sub_sets[ $kk ] = $kd['fields'];
			}
		}
		if ( ! $sub_sets ) {
			return $value;
		}
		foreach ( $value as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$fields = isset( $sub_sets['*'] ) ? $sub_sets['*'] : ( isset( $row['kind'], $sub_sets[ $row['kind'] ] ) ? $sub_sets[ $row['kind'] ] : array() );
			foreach ( $fields as $k => $sd ) {
				if ( array_key_exists( $k, $row ) ) {
					$value[ $i ][ $k ] = self::rename_in_value( $sd, $row[ $k ], $source, $map, $count, $changed );
				}
			}
		}
		return $value;
	}

	/**
	 * Testler için önbelleği boşaltır.
	 */
	public static function flush(): void {
		self::$raw = array();
	}
}
