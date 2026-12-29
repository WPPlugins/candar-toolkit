<?php
/**
 * Bloklar: tanımdaki her blok dinamik blok olarak kaydedilir (candar/<ad>), çıktı temanın şablonundan gelir.
 * Öznitelikler varsayılansız saklanır; şablona varsayılanlarla birleşmiş değerler gider. API §5.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Blocks;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Blok kaydı ve çizimi.
 */
final class Registry {

	/** Blok ad alanı. */
	const NS = 'candar/';

	/**
	 * Düzenleyici önizlemesi içinde mi (block-renderer REST isteği)?
	 *
	 * @var bool
	 */
	private static $preview = false;

	/**
	 * Tüm bloklar önbelleği.
	 *
	 * @var array|null
	 */
	private static $all = null;

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_blocks' ), 20 );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'detect_preview' ), 10, 3 );
	}

	/**
	 * Toolkit'in kendi blokları (her Candar temasında).
	 */
	private static function own(): array {
		$errors = array();
		return array(
			'content'       => array(
				'name'        => 'content',
				'title'       => __( 'Content area', 'candar-toolkit' ),
				'description' => __( 'Standard blocks (paragraphs, headings, lists, tables...) inside a section.', 'candar-toolkit' ),
				'icon'        => 'text-page',
				'keywords'    => array( 'text', 'content' ),
				'heading'     => false,
				'inner'       => true,
				'items'       => '',
				'sources'     => array(),
				'own'         => true,
				'fields'      => Fields::normalize_set(
					array(
						'style' => array(
							'type'    => 'select',
							'label'   => __( 'Style', 'candar-toolkit' ),
							'default' => 'plain',
							'options' => array(
								'plain' => __( 'Plain', 'candar-toolkit' ),
								'card'  => __( 'In a card', 'candar-toolkit' ),
							),
						),
					),
					'toolkit',
					'block',
					$errors
				),
			),
			'imprint-table' => array(
				'name'        => 'imprint-table',
				'title'       => __( 'Imprint table', 'candar-toolkit' ),
				'description' => __( 'Company details from Candar > Company details (legal name, address, registry, tax, contact). Always up to date.', 'candar-toolkit' ),
				'icon'        => 'id-alt',
				'keywords'    => array( 'imprint', 'company', 'legal' ),
				'heading'     => false,
				'inner'       => false,
				'items'       => '',
				'sources'     => array(),
				'own'         => true,
				'fields'      => array(),
			),
			'cookie-table'  => array(
				'name'        => 'cookie-table',
				'title'       => __( 'Cookie table', 'candar-toolkit' ),
				'description' => __( 'Cookies the site uses and the cookie settings button (Candar > Legal pages > Cookie consent).', 'candar-toolkit' ),
				'icon'        => 'list-view',
				'keywords'    => array( 'cookie', 'consent', 'legal' ),
				'heading'     => false,
				'inner'       => false,
				'items'       => '',
				'sources'     => array(),
				'own'         => true,
				'fields'      => array(),
			),
		);
	}

	/**
	 * Kayıtlı tüm bloklar: ad => tanım (tema blokları + Toolkit blokları).
	 */
	public static function all(): array {
		if ( null === self::$all ) {
			$def       = Definition::get();
			self::$all = self::own() + ( $def ? $def['blocks'] : array() ); // Toolkit'in blokları tanımsız temada da (API §5).
		}
		return self::$all;
	}

	/**
	 * Blok tanımı.
	 *
	 * @param string $name Ad (candar/ öneki olabilir).
	 */
	public static function get( string $name ): ?array {
		if ( 0 === strpos( $name, self::NS ) ) {
			$name = substr( $name, strlen( self::NS ) );
		}
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/**
	 * Blokları kaydeder.
	 */
	public static function register_blocks(): void {
		$all = self::all();
		if ( ! $all ) {
			return;
		}
		Editor::register_script();
		foreach ( $all as $name => $block ) {
			register_block_type(
				self::NS . $name,
				array(
					'api_version'     => 3,
					'title'           => $block['title'],
					'description'     => $block['description'],
					'category'        => 'candar',
					'icon'            => $block['icon'],
					'keywords'        => $block['keywords'],
					'attributes'      => self::attributes( $block ),
					'supports'        => array(
						'html'   => false,
						'anchor' => true,
					),
					'editor_script'   => 'candar-toolkit-editor',
					'editor_style'    => 'candar-toolkit-editor',
					'render_callback' => array( __CLASS__, 'render' ),
				)
			);
		}
	}

	/**
	 * Öznitelik şeması (varsayılansız: girilmeyen alan kaydedilmez).
	 *
	 * @param array $block Blok.
	 */
	public static function attributes( array $block ): array {
		$out = array();
		foreach ( $block['fields'] as $key => $field ) {
			$out[ $key ] = array( 'type' => self::attribute_type( $field ) );
		}
		$out['hidden'] = array( 'type' => 'boolean' );
		$out['tight']  = array( 'type' => 'boolean' );
		$out['bid']    = array( 'type' => 'string' );
		return $out;
	}

	/**
	 * Alan türünün blok öznitelik türü.
	 *
	 * @param array $field Alan.
	 */
	public static function attribute_type( array $field ): string {
		switch ( $field['type'] ) {
			case 'checkbox':
				return 'boolean';
			case 'number':
				return 'number';
			case 'page':
			case 'image':
			case 'file':
				return 'integer';
			case 'repeater':
				return 'array';
			case 'select':
				return ! empty( $field['multiple'] ) ? 'array' : 'string';
			default:
				return 'string';
		}
	}

	/**
	 * Blok kategorisi (tema adı).
	 *
	 * @param array $cats Kategoriler.
	 */
	public static function category( $cats ) {
		$def = Definition::get();
		if ( ! is_array( $cats ) ) {
			return $cats;
		}
		array_unshift(
			$cats,
			array(
				'slug'  => 'candar',
				'title' => $def ? $def['name'] : 'Candar',
				'icon'  => null,
			)
		);
		return $cats;
	}

	/**
	 * Önizleme kipi: block-renderer isteği bir Candar bloğu içinse.
	 *
	 * @param mixed            $result  Sonuç.
	 * @param \WP_REST_Server  $server  Sunucu.
	 * @param \WP_REST_Request $request İstek.
	 * @return mixed
	 */
	public static function detect_preview( $result, $server, $request ) {
		if ( $request instanceof \WP_REST_Request && 0 === strpos( $request->get_route(), '/wp/v2/block-renderer/' . self::NS ) ) {
			self::$preview = true;
		}
		unset( $server );
		return $result;
	}

	/**
	 * Önizleme kipi mi?
	 */
	public static function is_preview(): bool {
		return self::$preview;
	}

	/**
	 * Kaydedilmiş öznitelikleri varsayılanlarla birleştirir; boş liste alanına varsayılan kaynak uygulanır.
	 *
	 * @param array $block Blok.
	 * @param array $attrs Kaydedilmiş öznitelikler.
	 */
	public static function values( array $block, array $attrs ): array {
		$out = array();
		foreach ( $block['fields'] as $key => $field ) {
			if ( array_key_exists( $key, $attrs ) ) {
				$out[ $key ] = Fields::normalize_value( $field, $attrs[ $key ] );
			} elseif ( isset( $block['sources'][ $key ] ) ) {
				$out[ $key ] = Fields::normalize_rows( $field, (array) call_user_func( $block['sources'][ $key ] ) );
			} else {
				$out[ $key ] = $field['default'];
			}
		}
		$out['hidden'] = ! empty( $attrs['hidden'] );
		$out['tight']  = ! empty( $attrs['tight'] );
		$out['bid']    = isset( $attrs['bid'] ) && is_string( $attrs['bid'] ) ? $attrs['bid'] : '';
		return $out;
	}

	/**
	 * Blok çıktısı.
	 *
	 * @param array          $attrs   Öznitelikler.
	 * @param string         $content İç blokların HTML'i.
	 * @param \WP_Block|null $wp_block Blok örneği.
	 */
	public static function render( $attrs, $content = '', $wp_block = null ): string {
		$name  = $wp_block instanceof \WP_Block ? $wp_block->name : '';
		$block = self::get( $name );
		if ( ! $block ) {
			return '';
		}
		$attrs  = is_array( $attrs ) ? $attrs : array();
		$values = self::values( $block, $attrs );
		if ( $values['hidden'] && ! self::$preview ) {
			return '';
		}
		$args = array(
			'attributes' => $values,
			'saved'      => $attrs,
			'content'    => (string) $content,
			'name'       => $block['name'],
			'preview'    => self::$preview,
		);
		if ( ! empty( $block['own'] ) ) {
			$args += \Candar\Toolkit\Legal\Cookie::table_args( $block['name'] ); // Künye ve çerez tablosu verisi (API §10.1).
		}
		$html = Template::get( 'blocks/' . $block['name'], $args );
		if ( self::$preview ) {
			if ( '' === trim( $html ) ) {
				$html = '<p class="ctk-preview__empty">' . esc_html(
					'' === Template::locate( 'blocks/' . $block['name'] )
						? sprintf(
							/* translators: %s: template path. */
							__( 'The theme has no template for this block (%s).', 'candar-toolkit' ),
							'candar/templates/blocks/' . $block['name'] . '.php'
						)
						: __( 'This section shows nothing with the current settings.', 'candar-toolkit' )
				) . '</p>';
			}
			$note = $values['hidden'] ? '<p class="ctk-preview__hidden">' . esc_html__( 'Hidden section: not shown on the site.', 'candar-toolkit' ) . '</p>' : '';
			$html = '<div class="ctk-preview' . ( $values['hidden'] ? ' is-hidden' : '' ) . '" data-ctk-block="' . esc_attr( $block['name'] ) . '">' . $note . $html . '</div>';
		}
		return (string) apply_filters( 'candar_toolkit/block_output', $html, $block['name'], $args );
	}

	/**
	 * Sayfanın blokları (ortak bölümlerin içi bir düzey açılır; yalnız yayındaki, parolasız kalıplar, çekirdeğin core/block'u gibi).
	 *
	 * @param \WP_Post|int|null $post Yazı.
	 */
	public static function page_blocks( $post = null ): array {
		$post = get_post( $post );
		if ( ! $post ) {
			return array();
		}
		$out  = array();
		$walk = static function ( array $blocks, int $depth ) use ( &$walk, &$out ) {
			foreach ( $blocks as $b ) {
				if ( empty( $b['blockName'] ) ) {
					continue;
				}
				$out[] = $b;
				if ( 'core/block' === $b['blockName'] && ! empty( $b['attrs']['ref'] ) && $depth < 1 ) {
					$ref = get_post( (int) $b['attrs']['ref'] );
					if ( $ref && 'wp_block' === $ref->post_type && 'publish' === $ref->post_status && '' === $ref->post_password ) { // Çekirdekle aynı: yalnız yayındaki, parolasız kalıp (yoksa sayfada da görünmez).
						$walk( parse_blocks( $ref->post_content ), $depth + 1 );
					}
				}
				if ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'], $depth );
				}
			}
		};
		$walk( parse_blocks( $post->post_content ), 0 );
		return $out;
	}

	/**
	 * Sayfada H1 basan blok var mı?
	 *
	 * @param \WP_Post|int|null $post Yazı.
	 */
	public static function page_has_heading( $post = null ): bool {
		foreach ( self::page_blocks( $post ) as $b ) {
			$block = self::get( (string) $b['blockName'] );
			if ( $block && $block['heading'] && empty( $b['attrs']['hidden'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * İçerikte Candar bloğu ya da ortak bölüm var mı?
	 *
	 * @param \WP_Post|int|null $post Yazı.
	 */
	public static function is_block_page( $post = null ): bool {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}
		return false !== strpos( $post->post_content, '<!-- wp:candar/' ) || false !== strpos( $post->post_content, '<!-- wp:block {"ref"' );
	}

	/**
	 * Ortak bölümün (senkronize desen) çıktısı.
	 *
	 * @param int $id Desen kimliği.
	 */
	public static function render_pattern( int $id ): string {
		$p = get_post( $id );
		if ( ! $p || 'wp_block' !== $p->post_type || 'publish' !== $p->post_status ) {
			return '';
		}
		return do_blocks( $p->post_content );
	}

	/**
	 * Testler için önbelleği boşaltır.
	 */
	public static function flush(): void {
		self::$all = null;
	}
}
