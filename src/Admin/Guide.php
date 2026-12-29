<?php
/**
 * Candar > Kılavuz: temanın kılavuz bölümleri (tanımdaki `guide` dosyası, API §10.3) ve Toolkit'in kendi bölümleri,
 * gruplara ayrılmış tek sayfa. Ekranların "Kılavuz" bağlantısı `#<id>` ile buraya gelir.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Template;
use Candar\Toolkit\Demo\Demo;

defined( 'ABSPATH' ) || exit;

/**
 * Kılavuz.
 */
final class Guide {

	const SCREEN = 'guide';

	const GROUPS = array( 'start', 'site', 'pages', 'catalog', 'content', 'maintenance' );

	/**
	 * Kancalar.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 4 );
	}

	/**
	 * Menü (Candar menüsünün sonunda).
	 */
	public static function menu(): void {
		Menu::add_last( self::SCREEN, __( 'Guide', 'candar-toolkit' ), 'edit_posts', array( __CLASS__, 'render' ) );
	}

	/**
	 * Grup başlıkları.
	 */
	public static function group_titles(): array {
		return array(
			'start'       => __( 'Getting started', 'candar-toolkit' ),
			'site'        => __( 'Site', 'candar-toolkit' ),
			'pages'       => __( 'Pages', 'candar-toolkit' ),
			'catalog'     => __( 'Store', 'candar-toolkit' ),
			'content'     => __( 'Content and legal pages', 'candar-toolkit' ),
			'maintenance' => __( 'Maintenance', 'candar-toolkit' ),
		);
	}

	/**
	 * Temanın bölümleri (dosya bir dizi döndürür; hatalı öğe atlanır).
	 */
	private static function theme_sections(): array {
		$def  = Definition::get();
		$file = $def && ! empty( $def['guide'] ) ? $def['guide'] : '';
		if ( '' === $file || ! is_readable( $file ) ) {
			return array();
		}
		$raw = include $file;
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Toolkit'in bölümleri.
	 */
	private static function own_sections(): array {
		$li       = static function ( array $items ): string {
			return '<ol><li>' . implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ol>';
		};
		$sections = array(
			array(
				'id'      => 'demo',
				'group'   => 'start',
				'title'   => __( 'Demo content', 'candar-toolkit' ),
				'summary' => __( 'Appearance > Candar Demo Import sets up the theme\'s sample site in one step: pages, products, menus, settings, logo, fonts, contact form and legal pages.', 'candar-toolkit' ),
				'body'    => $li(
					array(
						__( 'Install the recommended plugins first (WooCommerce; Fluent Forms or WPForms for the contact form).', 'candar-toolkit' ),
						__( 'Press "Import demo content". The images are downloaded from the theme author\'s site; nothing else is sent anywhere.', 'candar-toolkit' ),
						__( '"Remove" deletes only what the demo added and puts back the settings it changed. Pages you created or edited yourself stay; legal pages that already existed are not touched.', 'candar-toolkit' ),
					)
				),
				'url'     => admin_url( 'themes.php?page=' . Demo::PAGE ),
			),
			array(
				'id'      => 'customize',
				'group'   => 'start',
				'title'   => __( 'Customize', 'candar-toolkit' ),
				'summary' => __( 'Logo, colors, fonts and layout stay in Appearance > Customize, with its live preview. Candar > Customize lists the theme\'s sections and opens each one there.', 'candar-toolkit' ),
				'body'    => '',
				'screen'  => CustomizeLinks::SCREEN,
			),
			array(
				'id'      => 'company',
				'group'   => 'site',
				'title'   => __( 'Company details', 'candar-toolkit' ),
				'summary' => __( 'Legal name, address, registry and tax numbers, phone and email. The legal pages, the imprint and the theme\'s contact fields use them.', 'candar-toolkit' ),
				'body'    => '',
				'screen'  => 'company',
			),
			array(
				'id'      => 'security',
				'group'   => 'site',
				'title'   => __( 'Security', 'candar-toolkit' ),
				'summary' => __( 'Login protection, hiding user names, XML-RPC, security headers and server rules. The Status tab checks the site and fixes what it can.', 'candar-toolkit' ),
				'body'    => $li(
					array(
						__( 'Login with email address only is off by default; turn it on here if you want it.', 'candar-toolkit' ),
						__( 'After a server or plugin change, open Status and press "Check now".', 'candar-toolkit' ),
					)
				),
				'screen'  => 'security',
			),
			array(
				'id'      => 'fonts',
				'group'   => 'site',
				'title'   => __( 'Fonts and icons', 'candar-toolkit' ),
				'summary' => __( 'The theme\'s own fonts are chosen in Appearance > Customize > Fonts. Upload a font the theme does not have in Candar > Fonts (WOFF2); icons are chosen from the icon list.', 'candar-toolkit' ),
				'body'    => '',
				'screen'  => 'typography',
			),
			array(
				'id'      => 'page-contents',
				'group'   => 'pages',
				'title'   => __( 'Page contents and shared sections', 'candar-toolkit' ),
				'summary' => __( 'Every page is made of the theme\'s blocks. Edit them in the page editor or in Candar > Page contents; both change the same blocks.', 'candar-toolkit' ),
				'body'    => $li(
					array(
						__( 'A block can be hidden without deleting it, moved, or copied to another page.', 'candar-toolkit' ),
						__( 'A shared section (for example a campaign band) is edited once in Candar > Shared sections and shown on every page that uses it.', 'candar-toolkit' ),
						__( 'Candar > Layouts and defaults holds the ready page layouts and the default contents of new pages.', 'candar-toolkit' ),
					)
				),
				'screen'  => 'pages',
			),
			array(
				'id'      => 'catalog',
				'group'   => 'catalog',
				'title'   => __( 'Catalog: prices, stock, badges, filters and compare', 'candar-toolkit' ),
				'summary' => __( 'Candar > Catalog sets how products are shown: prices on or off, stock labels, badges, filters, compare and short category addresses.', 'candar-toolkit' ),
				'body'    => $li(
					array(
						__( 'Badges come from product tags: add a tag to the badge list, choose its color and shape. Cards show at most the number set there.', 'candar-toolkit' ),
						__( 'Filters use the product attributes; the filter index updates itself when a product is saved.', 'candar-toolkit' ),
						__( 'Short category addresses (example.com/switches/) redirect the old long addresses.', 'candar-toolkit' ),
					)
				),
				'screen'  => 'catalog',
			),
			array(
				'id'      => 'legal',
				'group'   => 'content',
				'title'   => __( 'Legal pages and cookie notice', 'candar-toolkit' ),
				'summary' => __( 'Candar > Legal pages writes the personal data notice, cookie policy, privacy notice, imprint and disclaimer from the company details, and shows the cookie notice when it is needed.', 'candar-toolkit' ),
				'body'    => '<p>' . esc_html__( 'The texts are a starting point, not legal advice: have them checked for your business.', 'candar-toolkit' ) . '</p>',
				'screen'  => 'legal',
			),
			array(
				'id'      => 'sitemap',
				'group'   => 'maintenance',
				'title'   => __( 'Sitemap and SEO plugins', 'candar-toolkit' ),
				'summary' => __( 'Without an SEO plugin, WordPress\'s own sitemap (/wp-sitemap.xml) lists pages, posts, products and product categories.', 'candar-toolkit' ),
				'body'    => $li(
					array(
						__( 'An SEO plugin (Rank Math, Yoast SEO, SEOPress, All in One SEO...) replaces it with its own sitemap. In its sitemap settings, check that Products and Product categories are included; some plugins leave product categories out by default.', 'candar-toolkit' ),
						__( 'Send the sitemap address to Google Search Console after the site goes live.', 'candar-toolkit' ),
					)
				),
			),
			array(
				'id'      => 'cache',
				'group'   => 'maintenance',
				'title'   => __( 'Cache', 'candar-toolkit' ),
				'summary' => __( 'Candar settings clear LiteSpeed Cache when they are saved. With another cache plugin, clear its cache if a change does not show on the site.', 'candar-toolkit' ),
				'body'    => '',
			),
		);
		if ( ! class_exists( 'WooCommerce' ) ) {
			$sections = array_values(
				array_filter(
					$sections,
					static function ( $s ) {
						return 'catalog' !== $s['id'];
					}
				)
			);
		}
		return $sections;
	}

	/**
	 * Gruplara ayrılmış, temizlenmiş bölümler: grup => bölümler. Başlangıç grubunda Toolkit önce, diğerlerinde tema önce.
	 */
	public static function sections(): array {
		$theme = array();
		foreach ( self::theme_sections() as $s ) {
			if ( is_array( $s ) && ! empty( $s['id'] ) && ! empty( $s['title'] ) ) {
				$theme[] = $s;
			}
		}
		$own = self::own_sections();
		$out = array_fill_keys( self::GROUPS, array() );
		$ids = array();
		foreach ( array( 'start' => array_merge( $own, $theme ) ) + array( 'rest' => array_merge( $theme, $own ) ) as $pass => $list ) {
			foreach ( $list as $s ) {
				$group = isset( $s['group'] ) && in_array( $s['group'], self::GROUPS, true ) ? $s['group'] : 'site';
				if ( ( 'start' === $pass ) !== ( 'start' === $group ) ) {
					continue;
				}
				$id = sanitize_key( (string) $s['id'] );
				if ( '' === $id || isset( $ids[ $id ] ) ) {
					continue;
				}
				$ids[ $id ] = true;
				$url        = '';
				if ( ! empty( $s['url'] ) && is_string( $s['url'] ) ) {
					$url = $s['url'];
				} elseif ( ! empty( $s['screen'] ) && is_string( $s['screen'] ) ) {
					$url = admin_url( 'admin.php?page=candar-' . sanitize_key( $s['screen'] ) );
				}
				$out[ $group ][] = array(
					'id'      => $id,
					'title'   => (string) $s['title'],
					'summary' => isset( $s['summary'] ) ? (string) $s['summary'] : '',
					'body'    => isset( $s['body'] ) ? wp_kses_post( (string) $s['body'] ) : '',
					'url'     => $url,
				);
			}
		}
		return array_filter( $out );
	}

	/**
	 * Sayfa.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'candar-toolkit' ), 403 );
		}
		Template::view(
			'admin/guide',
			array(
				'groups' => self::sections(),
				'titles' => self::group_titles(),
				'theme'  => wp_get_theme()->get( 'Name' ),
			)
		);
	}
}
