<?php
/**
 * Etkin temanın tanım dosyası: bağlanma, okuma (init 0, istek başına bir kez), doğrulama ve tamamlama. API §1-§3.
 * Hatalı parça atlanır, hata yönetim bildiriminde yoluyla gösterilir; site çökmez.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Tema tanımı.
 */
final class Definition {

	/** Tema ekran kimliği olarak kullanılamayan adlar (Toolkit ekranları). */
	const RESERVED_SCREENS = array( 'pages', 'layouts', 'shared', 'catalog', 'filters', 'icons', 'typography', 'security', 'company', 'legal', 'demo', 'guide', 'customize' );

	/** Ortak ekranlar (tanımdan bağımsız; API §19), menü sırasıyla. */
	const COMMON_SCREENS = array( 'company', 'legal', 'security', 'typography', 'icons' );

	/** Bilinen özellikler ve varsayılanları. */
	const FEATURES = array(
		'page_sections'       => true,
		'catalog'             => false,
		'badges'              => false,
		'filters'             => false,
		'compare'             => false,
		'short_category_urls' => false,
		'search'              => false,
		'bilingual'           => false,
	);

	/**
	 * Durum: 'none' (tema desteği yok), 'ok', 'outdated' (Toolkit eski), 'error' (tanım kullanılamaz).
	 *
	 * @var string
	 */
	private static $state = 'none';

	/**
	 * Tamamlanmış tanım.
	 *
	 * @var array|null
	 */
	private static $def = null;

	/**
	 * Doğrulama hataları.
	 *
	 * @var string[]
	 */
	private static $errors = array();

	/**
	 * Alan anahtarı => ekran kimliği.
	 *
	 * @var array<string,string>
	 */
	private static $keymap = array();

	/**
	 * Okundu mu?
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Toolkit ekranlarını kuran modüller: callable( array $features ): array( kimlik => ekran ).
	 *
	 * @var callable[]
	 */
	private static $own_builders = array();

	/**
	 * Ortak ekranları kuran modüller (tanımdan bağımsız): callable(): array( kimlik => ekran ).
	 *
	 * @var callable[]
	 */
	private static $common_builders = array();

	/**
	 * Ortak ekranlar (ilk ihtiyaçta, init'ten sonra kurulur).
	 *
	 * @var array|null
	 */
	private static $common = null;

	/**
	 * Toolkit ekranı kuran modül ekler (modüller register sırasında çağırır; ekranlar tanım okunurken kurulur).
	 *
	 * @param callable $builder Kurucu.
	 */
	public static function add_own_screens( callable $builder ): void {
		self::$own_builders[] = $builder;
	}

	/**
	 * Ortak ekran kuran modül ekler (Güvenlik, Fonts, Icons, Company details, Legal pages; API §19). Bu ekranlar tema tanımı
	 * olmasa da vardır; alan anahtarları tema anahtarlarıyla karışmaz (okuma ekran adıyla: Options::screen_value()).
	 *
	 * @param callable $builder Kurucu.
	 */
	public static function add_common_screens( callable $builder ): void {
		self::$common_builders[] = $builder;
		self::$common            = null;
	}

	/**
	 * Ortak ekranlar (init'ten önce çağrılmaz: ekran metinleri çevrilir).
	 */
	public static function common_screens(): array {
		if ( null === self::$common ) {
			$errors       = self::$errors;
			self::$common = array();
			foreach ( self::$common_builders as $builder ) {
				self::$common += self::parse_screens( (array) call_user_func( $builder ), true, false );
			}
			self::$errors = $errors; // Toolkit'in kendi tanımı; hata tema bildirimine karışmaz.
		}
		return self::$common;
	}

	/**
	 * Tanımı okur (init 0). Sonra candar_toolkit/ready (init 1).
	 */
	public static function load(): void {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;
		$support      = get_theme_support( 'candar-toolkit' );
		if ( false === $support ) {
			return;
		}
		$args = is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ? $support[0] : array();
		if ( empty( $args['definition'] ) || ! is_string( $args['definition'] ) ) {
			self::fail( 'add_theme_support( \'candar-toolkit\' ): missing "definition" path' );
			return;
		}
		if ( isset( $args['format'] ) && (int) $args['format'] > CANDAR_TOOLKIT_FORMAT ) {
			self::$state = 'outdated';
			return;
		}
		$path = self::theme_file( $args['definition'] );
		if ( '' === $path ) {
			self::fail( 'definition file not found inside the theme: ' . basename( $args['definition'] ) );
			return;
		}
		$raw = include $path;
		$raw = apply_filters( 'candar_toolkit/definition', $raw );
		if ( ! is_array( $raw ) ) {
			self::fail( 'definition file must return an array' );
			return;
		}
		self::parse( $raw );
	}

	/**
	 * Tanım dizisini doğrular ve tamamlar (testlerde doğrudan da çağrılır).
	 *
	 * @param array $raw Ham tanım.
	 */
	public static function parse( array $raw ): void {
		self::$errors = array();
		self::$keymap = array();
		$format       = isset( $raw['format'] ) ? (int) $raw['format'] : 0;
		if ( $format < 1 ) {
			self::fail( '"format" is required' );
			return;
		}
		if ( $format > CANDAR_TOOLKIT_FORMAT || ( ! empty( $raw['toolkit_min'] ) && version_compare( CANDAR_TOOLKIT_VER, (string) $raw['toolkit_min'], '<' ) ) ) {
			self::$state = 'outdated';
			return;
		}
		if ( empty( $raw['prefix'] ) || ! is_string( $raw['prefix'] ) || ! preg_match( '/^[a-z][a-z0-9_]{1,19}$/', $raw['prefix'] ) ) {
			self::fail( '"prefix" is required (^[a-z][a-z0-9_]{1,19}$)' );
			return;
		}
		$theme    = wp_get_theme( get_template() );
		$features = self::parse_features( isset( $raw['features'] ) ? $raw['features'] : array() );
		// Toolkit ekranları önce: alan anahtarları ayrılmış olur, tema aynısını kullanırsa tanım hatası.
		$own = array();
		foreach ( self::$own_builders as $builder ) {
			$own += self::parse_screens( (array) call_user_func( $builder, $features ), true );
		}
		$def = array(
			'format'           => $format,
			'prefix'           => $raw['prefix'],
			'name'             => ! empty( $raw['name'] ) && is_string( $raw['name'] ) ? $raw['name'] : (string) $theme->get( 'Name' ),
			'version'          => ! empty( $raw['version'] ) && is_string( $raw['version'] ) ? $raw['version'] : (string) $theme->get( 'Version' ),
			'features'         => $features,
			'own_screens'      => $own,
			'screens'          => self::parse_screens( isset( $raw['screens'] ) ? $raw['screens'] : array() ),
			'blocks'           => self::parse_blocks( isset( $raw['blocks'] ) ? $raw['blocks'] : array() ),
			'layouts'          => self::parse_layouts( isset( $raw['layouts'] ) ? $raw['layouts'] : array() ),
			'content_types'    => self::parse_content_types( isset( $raw['content_types'] ) ? $raw['content_types'] : array() ),
			'product'          => self::parse_product( isset( $raw['product'] ) ? $raw['product'] : array() ),
			'product_category' => array(
				'sections' => self::parse_field_sections( isset( $raw['product_category']['sections'] ) ? $raw['product_category']['sections'] : array(), 'product_category', array( 'filters' ) ),
			),
			'icons'            => self::parse_icons( isset( $raw['icons'] ) ? $raw['icons'] : array() ),
			'guide'            => ! empty( $raw['guide'] ) && is_string( $raw['guide'] ) ? self::theme_file( $raw['guide'] ) : '',
			'demo'             => isset( $raw['demo']['id'] ) && is_string( $raw['demo']['id'] ) && preg_match( '/^[a-z0-9-]{1,60}$/', $raw['demo']['id'] ) ? array( 'id' => $raw['demo']['id'] ) : array(),
			'migrations'       => isset( $raw['migrations'] ) && is_array( $raw['migrations'] ) ? $raw['migrations'] : array(),
		);
		if ( ! empty( $raw['guide'] ) && '' === $def['guide'] ) {
			self::$errors[] = 'guide: file not found inside the theme';
		}
		self::$def   = $def;
		self::$state = 'ok';
	}

	/**
	 * Dosya yolu temanın (ya da alt temanın) içinde mi; öyleyse gerçek yol.
	 *
	 * @param string $path Yol.
	 */
	private static function theme_file( string $path ): string {
		$real = realpath( $path );
		if ( false === $real || ! is_file( $real ) || '.php' !== strtolower( substr( $real, -4 ) ) ) {
			return '';
		}
		foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $dir ) {
			$root = realpath( $dir );
			if ( $root && 0 === strpos( $real, trailingslashit( $root ) ) ) {
				return $real;
			}
		}
		return '';
	}

	/**
	 * Tanım kullanılamaz.
	 *
	 * @param string $message İleti.
	 */
	private static function fail( string $message ): void {
		self::$state    = 'error';
		self::$def      = null;
		self::$errors[] = $message;
	}

	/**
	 * Özellikler.
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_features( $raw ): array {
		$out = self::FEATURES;
		foreach ( is_array( $raw ) ? $raw : array() as $k => $v ) {
			if ( ! array_key_exists( $k, self::FEATURES ) ) {
				self::$errors[] = 'features: unknown feature "' . $k . '"';
				continue;
			}
			$out[ $k ] = (bool) $v;
		}
		if ( $out['bilingual'] ) {
			self::$errors[]   = 'features.bilingual: not supported in this Candar Toolkit version; the site runs in one language';
			$out['bilingual'] = false;
		}
		return $out;
	}

	/**
	 * Ekranlar ve alanları; anahtar haritası.
	 *
	 * @param mixed $raw Ham.
	 * @param bool  $own Toolkit ekranı mı (ayrılmış kimlik ve her yetki kullanabilir; seçeneği önekisiz).
	 * @param bool  $map Alan anahtarları haritaya girsin mi (ortak ekranlarda hayır).
	 */
	private static function parse_screens( $raw, bool $own = false, bool $map = true ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $screen ) {
			$path = ( $own ? 'toolkit.' : 'screens.' ) . $id;
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{1,31}$/', $id ) || ( ! $own && in_array( $id, self::RESERVED_SCREENS, true ) ) ) {
				self::$errors[] = $path . ': invalid or reserved screen id';
				continue;
			}
			if ( ! is_array( $screen ) || empty( $screen['title'] ) ) {
				self::$errors[] = $path . ': "title" is required';
				continue;
			}
			$type = isset( $screen['type'] ) ? $screen['type'] : 'settings';
			if ( ! in_array( $type, array( 'settings', 'page' ), true ) ) {
				self::$errors[] = $path . ': unknown screen type "' . ( is_string( $type ) ? $type : '' ) . '"';
				continue;
			}
			$cap = isset( $screen['capability'] ) ? $screen['capability'] : 'manage_options';
			if ( ! $own && ! in_array( $cap, array( 'manage_options', 'edit_theme_options' ), true ) ) {
				self::$errors[] = $path . ': capability must be manage_options or edit_theme_options';
				$cap            = 'manage_options';
			}
			$s = array(
				'id'         => $id,
				'type'       => $type,
				'title'      => (string) $screen['title'],
				'menu'       => ! empty( $screen['menu'] ) ? (string) $screen['menu'] : (string) $screen['title'],
				'intro'      => isset( $screen['intro'] ) ? (string) $screen['intro'] : '',
				'guide'      => isset( $screen['guide'] ) && is_string( $screen['guide'] ) ? sanitize_key( $screen['guide'] ) : '',
				'requires'   => isset( $screen['requires'] ) && 'woocommerce' === $screen['requires'] ? 'woocommerce' : '',
				'capability' => $cap,
				'own'        => $own,
				'sections'   => array(),
			);
			if ( 'page' === $type ) {
				$s['page']   = isset( $screen['page'] ) && is_string( $screen['page'] ) ? sanitize_title( $screen['page'] ) : '';
				$s['layout'] = isset( $screen['layout'] ) && is_string( $screen['layout'] ) ? sanitize_key( $screen['layout'] ) : '';
				if ( '' === $s['page'] ) {
					self::$errors[] = $path . ': page screen needs "page"';
					continue;
				}
				$out[ $id ] = $s;
				continue;
			}
			$sections = isset( $screen['sections'] ) && is_array( $screen['sections'] ) ? array_values( $screen['sections'] ) : array();
			$tab      = null;
			foreach ( $sections as $i => $sec ) {
				$sp = $path . '.sections.' . $i;
				if ( ! is_array( $sec ) ) {
					self::$errors[] = $sp . ': must be an array';
					continue;
				}
				$fields = Fields::normalize_set( isset( $sec['fields'] ) ? $sec['fields'] : array(), $sp . '.fields', 'screen', self::$errors );
				foreach ( $map ? array_keys( $fields ) : array() as $key ) {
					if ( isset( self::$keymap[ $key ] ) ) {
						self::$errors[] = $sp . '.fields.' . $key . ': duplicate field key (already in screen "' . self::$keymap[ $key ] . '")';
						unset( $fields[ $key ] );
						continue;
					}
					self::$keymap[ $key ] = $id;
				}
				$title = isset( $sec['title'] ) ? (string) $sec['title'] : '';
				if ( ! empty( $sec['tab'] ) || null === $tab ) {
					$label = ! empty( $sec['tab'] ) ? (string) $sec['tab'] : $title;
					$tid   = ! empty( $sec['id'] ) && is_string( $sec['id'] ) ? sanitize_key( $sec['id'] ) : sanitize_key( sanitize_title( remove_accents( $label ) ) );
					$tab   = array(
						'id'    => '' !== $tid ? $tid : 'tab' . $i,
						'label' => '' !== $label ? $label : $s['title'],
					);
				}
				$s['sections'][] = array(
					'title'   => $title,
					'desc'    => isset( $sec['desc'] ) ? (string) $sec['desc'] : '',
					'tab'     => $tab,
					'show_if' => isset( $sec['show_if'] ) ? Fields::normalize_condition( $sec['show_if'], $sp, self::$errors ) : null,
					'fields'  => $fields,
				);
			}
			if ( ! $s['sections'] ) {
				self::$errors[] = $path . ': settings screen needs "sections"';
				continue;
			}
			$out[ $id ] = $s;
		}
		return $out;
	}

	/**
	 * Bloklar (alanlar burada doğrulanır; kayıt bloklar modülünde).
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_blocks( $raw ): array {
		$out      = array();
		$reserved = array( 'content', 'imprint-table', 'cookie-table' );
		foreach ( is_array( $raw ) ? $raw : array() as $name => $block ) {
			$path = 'blocks.' . $name;
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9-]{1,39}$/', $name ) || in_array( $name, $reserved, true ) ) {
				self::$errors[] = $path . ': invalid or reserved block name';
				continue;
			}
			if ( ! is_array( $block ) || empty( $block['title'] ) ) {
				self::$errors[] = $path . ': "title" is required';
				continue;
			}
			$fields  = Fields::normalize_set( isset( $block['fields'] ) ? $block['fields'] : array(), $path . '.fields', 'block', self::$errors, array( 'hidden', 'tight', 'bid', 'classname', 'anchor', 'lock', 'metadata' ) );
			$sources = array();
			foreach ( isset( $block['sources'] ) && is_array( $block['sources'] ) ? $block['sources'] : array() as $fk => $cb ) {
				if ( ! isset( $fields[ $fk ] ) || 'repeater' !== $fields[ $fk ]['type'] || ! is_callable( $cb ) ) {
					self::$errors[] = $path . '.sources.' . $fk . ': must map a repeater field to a callable';
					continue;
				}
				$sources[ $fk ] = $cb;
			}
			$items = isset( $block['items'] ) && is_string( $block['items'] ) ? $block['items'] : '';
			if ( '' !== $items && ( ! isset( $fields[ $items ] ) || 'repeater' !== $fields[ $items ]['type'] ) ) {
				self::$errors[] = $path . '.items: must name a repeater field';
				$items          = '';
			}
			$schema = '';
			if ( isset( $block['schema'] ) ) {
				$ok = 'faq' === $block['schema']
					&& isset( $fields['schema'], $fields['items'] ) && 'checkbox' === $fields['schema']['type'] && 'repeater' === $fields['items']['type']
					&& isset( $fields['items']['fields']['question'], $fields['items']['fields']['answer'] );
				if ( $ok ) {
					$schema = 'faq';
				} else {
					self::$errors[] = $path . '.schema: "faq" needs a checkbox field "schema" and a repeater "items" with "question" and "answer"';
				}
			}
			$out[ $name ] = array(
				'name'        => $name,
				'schema'      => $schema,
				'title'       => (string) $block['title'],
				'description' => isset( $block['description'] ) ? (string) $block['description'] : '',
				'icon'        => isset( $block['icon'] ) && is_string( $block['icon'] ) ? sanitize_key( $block['icon'] ) : 'screenoptions',
				'keywords'    => isset( $block['keywords'] ) ? array_values( array_filter( array_map( 'strval', (array) $block['keywords'] ) ) ) : array(),
				'heading'     => ! empty( $block['heading'] ),
				'inner'       => ! empty( $block['inner'] ),
				'items'       => $items,
				'sources'     => $sources,
				'fields'      => $fields,
			);
		}
		return $out;
	}

	/**
	 * Sayfa düzenleri: blok listesi ya da tema içindeki .html dosyası.
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_layouts( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $layout ) {
			$path = 'layouts.' . $key;
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/', $key ) || ! is_array( $layout ) || empty( $layout['title'] ) ) {
				self::$errors[] = $path . ': invalid key or missing "title"';
				continue;
			}
			$l = array(
				'key'         => $key,
				'title'       => (string) $layout['title'],
				'description' => isset( $layout['description'] ) ? (string) $layout['description'] : '',
				'keywords'    => isset( $layout['keywords'] ) ? array_values( array_map( 'strval', (array) $layout['keywords'] ) ) : array(),
				'blocks'      => isset( $layout['blocks'] ) && is_array( $layout['blocks'] ) ? $layout['blocks'] : array(),
				'file'        => '',
			);
			if ( ! empty( $layout['file'] ) && is_string( $layout['file'] ) ) {
				$real = realpath( $layout['file'] );
				$ok   = false;
				foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $dir ) {
					$root = realpath( $dir );
					$ok   = $ok || ( $real && $root && 0 === strpos( $real, trailingslashit( $root ) ) && '.html' === strtolower( substr( $real, -5 ) ) );
				}
				if ( ! $ok ) {
					self::$errors[] = $path . '.file: .html file not found inside the theme';
					continue;
				}
				$l['file'] = $real;
			} elseif ( ! $l['blocks'] ) {
				self::$errors[] = $path . ': needs "blocks" or "file"';
				continue;
			}
			$out[ $key ] = $l;
		}
		return $out;
	}

	/**
	 * İçerik türleri (alan doğrulaması; kayıt içerik modülünde).
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_content_types( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $ct ) {
			$path = 'content_types.' . $key;
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]{1,12}$/', $key ) ) {
				self::$errors[] = $path . ': invalid content type key (^[a-z][a-z0-9_]{1,12}$)';
				continue;
			}
			if ( ! is_array( $ct ) || empty( $ct['singular'] ) || empty( $ct['plural'] ) ) {
				self::$errors[] = $path . ': "singular" and "plural" are required';
				continue;
			}
			$ct['sections'] = self::parse_field_sections( isset( $ct['sections'] ) ? $ct['sections'] : array(), $path );
			$out[ $key ]    = $ct;
		}
		return $out;
	}

	/**
	 * Ürün sekmesi.
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_product( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$std      = array( 'series', 'model_code', 'card_features', 'key_features', 'specs', 'currency', 'documents' );
		$standard = isset( $raw['standard'] ) ? array_values( array_intersect( (array) $raw['standard'], $std ) ) : array();
		return array(
			'standard'          => $standard,
			'card_features_max' => isset( $raw['card_features_max'] ) ? max( 1, (int) $raw['card_features_max'] ) : 4,
			'sections'          => self::parse_field_sections( isset( $raw['sections'] ) ? $raw['sections'] : array(), 'product', $std ),
		);
	}

	/**
	 * Meta kutusu bölümleri (içerik türü, ürün).
	 *
	 * @param mixed  $raw      Ham.
	 * @param string $path     Yol.
	 * @param array  $reserved Kullanılamayan anahtarlar.
	 */
	private static function parse_field_sections( $raw, string $path, array $reserved = array() ): array {
		$out = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $i => $sec ) {
			if ( ! is_array( $sec ) ) {
				continue;
			}
			$out[] = array(
				'title'  => isset( $sec['title'] ) ? (string) $sec['title'] : '',
				'tab'    => isset( $sec['tab'] ) ? (string) $sec['tab'] : '',
				'id'     => isset( $sec['id'] ) ? sanitize_key( (string) $sec['id'] ) : '',
				'fields' => Fields::normalize_set( isset( $sec['fields'] ) ? $sec['fields'] : array(), $path . '.sections.' . $i . '.fields', 'screen', self::$errors, $reserved ),
			);
		}
		return $out;
	}

	/**
	 * Tema simgeleri.
	 *
	 * @param mixed $raw Ham.
	 */
	private static function parse_icons( $raw ): array {
		$out = array(
			'stylesheet' => '',
			'list'       => array(),
		);
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		if ( ! empty( $raw['stylesheet'] ) && is_string( $raw['stylesheet'] ) ) {
			$out['stylesheet'] = esc_url_raw( $raw['stylesheet'] );
		}
		foreach ( isset( $raw['list'] ) && is_array( $raw['list'] ) ? $raw['list'] : array() as $key => $icon ) {
			$class = isset( $icon['class'] ) ? Icons::sanitize( $icon['class'] ) : '';
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,40}$/', $key ) || 0 === strpos( $key, 'custom-' ) || 0 !== strpos( $class, 'fa-' ) ) {
				self::$errors[] = 'icons.list.' . $key . ': invalid key or class';
				continue;
			}
			$out['list'][ $key ] = array(
				'class'  => $class,
				'label'  => isset( $icon['label'] ) ? (string) $icon['label'] : $key,
				'search' => isset( $icon['search'] ) ? (string) $icon['search'] : '',
			);
		}
		return $out;
	}

	/**
	 * Tamamlanmış tanım (temaya bağlı modüller açıksa), yoksa null.
	 */
	public static function get(): ?array {
		return 'ok' === self::$state ? self::$def : null;
	}

	/**
	 * Durum.
	 */
	public static function state(): string {
		return self::$state;
	}

	/**
	 * Hatalar.
	 *
	 * @return string[]
	 */
	public static function errors(): array {
		return self::$errors;
	}

	/**
	 * Özellik açık mı (gereği de karşılanıyorsa)?
	 *
	 * @param string $feature Özellik.
	 */
	public static function has( string $feature ): bool {
		$def = self::get();
		if ( ! $def || empty( $def['features'][ $feature ] ) ) {
			return false;
		}
		if ( in_array( $feature, array( 'catalog', 'badges', 'filters', 'compare', 'short_category_urls' ), true ) ) {
			return class_exists( 'WooCommerce' ) && ( 'catalog' === $feature || ! empty( $def['features']['catalog'] ) );
		}
		return true;
	}

	/**
	 * Ekran.
	 *
	 * @param string $id Ekran kimliği.
	 */
	public static function screen( string $id ): ?array {
		$def = self::get();
		if ( $def && isset( $def['screens'][ $id ] ) ) {
			return $def['screens'][ $id ];
		}
		if ( $def && isset( $def['own_screens'][ $id ] ) ) {
			return $def['own_screens'][ $id ];
		}
		$common = did_action( 'init' ) ? self::common_screens() : array();
		return isset( $common[ $id ] ) ? $common[ $id ] : null;
	}

	/**
	 * Ortak ekran mı?
	 *
	 * @param string $id Ekran kimliği.
	 */
	public static function is_common( string $id ): bool {
		return in_array( $id, self::COMMON_SCREENS, true );
	}

	/**
	 * Alanın ekranı.
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function screen_of( string $key ): string {
		return self::get() && isset( self::$keymap[ $key ] ) ? self::$keymap[ $key ] : '';
	}

	/**
	 * Ekran alanının tanımı.
	 *
	 * @param string $key Alan anahtarı.
	 */
	public static function field( string $key ): ?array {
		$screen = self::screen( self::screen_of( $key ) );
		if ( ! $screen ) {
			return null;
		}
		foreach ( $screen['sections'] as $sec ) {
			if ( isset( $sec['fields'][ $key ] ) ) {
				return $sec['fields'][ $key ];
			}
		}
		return null;
	}

	/**
	 * Ekranın tüm alanları (anahtar => tanım).
	 *
	 * @param array $screen Ekran.
	 */
	public static function screen_fields( array $screen ): array {
		$out = array();
		foreach ( isset( $screen['sections'] ) ? $screen['sections'] : array() as $sec ) {
			$out += $sec['fields'];
		}
		return $out;
	}

	/**
	 * Blok tanımı (tema blokları).
	 *
	 * @param string $name Blok adı (candar/ öneki olmadan).
	 */
	public static function block( string $name ): ?array {
		$def = self::get();
		return $def && isset( $def['blocks'][ $name ] ) ? $def['blocks'][ $name ] : null;
	}

	/**
	 * Testler için sıfırlama.
	 */
	public static function reset(): void {
		self::$state  = 'none';
		self::$def    = null;
		self::$errors = array();
		self::$keymap = array();
		self::$loaded = false;
	}
}
