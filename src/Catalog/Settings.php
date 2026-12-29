<?php
/**
 * Candar > Catalog ekranı (API §8.3): alan tanımları, kayıt sonrası işler, filtre dizini durumu.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Catalog;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Notices;
use Candar\Toolkit\Core\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Katalog ayarları.
 */
final class Settings {

	/** Rozet şekilleri. */
	const SHAPES = array( 'soft', 'square', 'pill', 'cut', 'arrow', 'flag' );

	/**
	 * Toolkit ekranları (tanım okunurken çağrılır).
	 *
	 * @param array $features Temanın özellikleri.
	 * @return array
	 */
	public static function screens( array $features ): array {
		if ( empty( $features['catalog'] ) || ! class_exists( 'WooCommerce' ) ) {
			return array();
		}
		$sections = array_merge(
			self::prices(),
			self::stock(),
			! empty( $features['badges'] ) ? self::badges() : array(),
			! empty( $features['compare'] ) ? self::compare() : array(),
			! empty( $features['filters'] ) ? self::filters() : array(),
			self::lists(),
			! empty( $features['short_category_urls'] ) ? self::urls() : array()
		);
		return array(
			'catalog' => array(
				'title'      => __( 'Catalog', 'candar-toolkit' ),
				'intro'      => __( 'Prices, stock labels, badges, compare and filters of the product catalog. These settings belong to the site and stay when you switch between Candar Store themes.', 'candar-toolkit' ),
				'capability' => 'manage_woocommerce',
				'sections'   => $sections,
			),
		);
	}

	/**
	 * Fiyat.
	 */
	private static function prices(): array {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'TRY';
		return array(
			array(
				'title'  => __( 'Prices', 'candar-toolkit' ),
				'tab'    => __( 'Prices', 'candar-toolkit' ),
				'id'     => 'prices',
				'fields' => array(
					'currency_default'  => array(
						'type'    => 'select',
						'label'   => __( 'Default currency', 'candar-toolkit' ),
						'desc'    => __( 'For products without their own currency (Product data > General, next to the price). No exchange rates: the price is shown as entered.', 'candar-toolkit' ),
						'options' => Product::currencies(),
						'default' => array_key_exists( $currency, Product::currencies() ) ? $currency : 'TRY',
					),
					'price_format'      => array(
						'type'    => 'select',
						'label'   => __( 'Format', 'candar-toolkit' ),
						'desc'    => __( 'Thousand and decimal separators come from WooCommerce > Settings > General.', 'candar-toolkit' ),
						'options' => array(
							'symbol_before' => '₺1.250',
							'symbol_after'  => '1.250 ₺',
							'code_after'    => '1.250 TRY',
							'code_before'   => 'TRY 1.250',
						),
						'default' => 'symbol_before',
					),
					'price_decimals'    => array(
						'type'    => 'select',
						'label'   => __( 'Decimals', 'candar-toolkit' ),
						'options' => array(
							'auto' => __( 'Only when the price has them', 'candar-toolkit' ),
							'0'    => __( 'None', 'candar-toolkit' ),
							'2'    => __( 'Two', 'candar-toolkit' ),
						),
						'default' => 'auto',
					),
					'price_label'       => array(
						'type'        => 'text',
						'label'       => __( 'Label', 'candar-toolkit' ),
						'desc'        => __( 'Shown before the price. Empty = no label.', 'candar-toolkit' ),
						'placeholder' => __( 'Price', 'candar-toolkit' ),
					),
					'price_suffix'      => array(
						'type'    => 'text',
						'label'   => __( 'Suffix', 'candar-toolkit' ),
						'desc'    => __( 'After the price on product pages, e.g. "+ VAT". Empty = none.', 'candar-toolkit' ),
						'default' => __( '+ VAT', 'candar-toolkit' ),
					),
					'price_suffix_card' => array(
						'type'     => 'checkbox',
						'label'    => __( 'Suffix on cards', 'candar-toolkit' ),
						'on_label' => __( 'Show the suffix on product cards too', 'candar-toolkit' ),
						'default'  => false,
					),
					'price_card'        => array(
						'type'     => 'checkbox',
						'label'    => __( 'Product cards', 'candar-toolkit' ),
						'on_label' => __( 'Show prices on product cards', 'candar-toolkit' ),
						'default'  => true,
					),
				),
			),
			array(
				'title'  => __( 'Products without a price', 'candar-toolkit' ),
				'fields' => array(
					'price_empty_show' => array(
						'type'     => 'checkbox',
						'label'    => __( 'Text', 'candar-toolkit' ),
						'on_label' => __( 'Show a text where the price would be', 'candar-toolkit' ),
						'default'  => true,
					),
					'price_empty_text' => array(
						'type'          => 'text',
						'label'         => __( 'Text for products without a price', 'candar-toolkit' ),
						'default'       => __( 'Call for price', 'candar-toolkit' ),
						'empty_default' => true,
						'show_if'       => array( 'price_empty_show', true ),
					),
				),
			),
			array(
				'title'  => __( 'Price note', 'candar-toolkit' ),
				'desc'   => __( 'A short note under the price on product pages, e.g. "Prices change with the configuration."', 'candar-toolkit' ),
				'fields' => array(
					'price_note'      => array(
						'type'  => 'textarea',
						'label' => __( 'Note', 'candar-toolkit' ),
						'rows'  => 2,
					),
					'price_note_when' => array(
						'type'    => 'select',
						'label'   => __( 'Show it', 'candar-toolkit' ),
						'options' => array(
							'priced' => __( 'On products with a price', 'candar-toolkit' ),
							'always' => __( 'On every product', 'candar-toolkit' ),
							'never'  => __( 'Never', 'candar-toolkit' ),
						),
						'default' => 'priced',
					),
				),
			),
		);
	}

	/**
	 * Stok.
	 */
	private static function stock(): array {
		return array(
			array(
				'title'  => __( 'Stock', 'candar-toolkit' ),
				'tab'    => __( 'Stock', 'candar-toolkit' ),
				'id'     => 'stock',
				'desc'   => __( '"Ask for stock" is an extra stock status (Product data > Inventory). When "Manage stock" is on, the status follows the quantity.', 'candar-toolkit' ),
				'fields' => array(
					'stock_single'      => array(
						'type'     => 'checkbox',
						'label'    => __( 'Product pages', 'candar-toolkit' ),
						'on_label' => __( 'Show the stock status on product pages', 'candar-toolkit' ),
						'default'  => true,
					),
					'stock_card'        => array(
						'type'     => 'checkbox',
						'label'    => __( 'Product cards', 'candar-toolkit' ),
						'on_label' => __( 'Show the stock status on product cards', 'candar-toolkit' ),
						'default'  => false,
					),
					'stock_ask_show'    => array(
						'type'     => 'checkbox',
						'label'    => __( 'Ask for stock', 'candar-toolkit' ),
						'on_label' => __( 'Show the "Ask for stock" status', 'candar-toolkit' ),
						'desc'     => __( 'Off = no stock line for products with this status.', 'candar-toolkit' ),
						'default'  => true,
					),
					'stock_instock'     => array(
						'type'          => 'text',
						'label'         => __( 'In stock', 'candar-toolkit' ),
						'default'       => __( 'In stock', 'candar-toolkit' ),
						'empty_default' => true,
						'width'         => 6,
					),
					'stock_outofstock'  => array(
						'type'          => 'text',
						'label'         => __( 'Out of stock', 'candar-toolkit' ),
						'default'       => __( 'Out of stock', 'candar-toolkit' ),
						'empty_default' => true,
						'width'         => 6,
					),
					'stock_onbackorder' => array(
						'type'          => 'text',
						'label'         => __( 'On backorder', 'candar-toolkit' ),
						'default'       => __( 'On backorder', 'candar-toolkit' ),
						'empty_default' => true,
						'width'         => 6,
					),
					'stock_ask'         => array(
						'type'          => 'text',
						'label'         => __( 'Ask for stock', 'candar-toolkit' ),
						'default'       => __( 'Ask for stock', 'candar-toolkit' ),
						'empty_default' => true,
						'width'         => 6,
					),
					'stock_low'         => array(
						'type'          => 'text',
						'label'         => __( 'Low stock', 'candar-toolkit' ),
						/* translators: %d stays as it is; it is replaced by the quantity on the site. */
						'desc'          => __( '%d = quantity. Used when "Manage stock" is on and the quantity is at or under the low stock threshold.', 'candar-toolkit' ),
						/* translators: %d: quantity left in stock. */
						'default'       => __( 'Only %d left', 'candar-toolkit' ),
						'empty_default' => true,
					),
				),
			),
		);
	}

	/**
	 * Rozet şekilleri: anahtar => ad.
	 */
	public static function shape_options(): array {
		return array(
			'soft'   => __( 'Rounded corners', 'candar-toolkit' ),
			'square' => __( 'Square corners', 'candar-toolkit' ),
			'pill'   => __( 'Pill', 'candar-toolkit' ),
			'cut'    => __( 'Cut corners', 'candar-toolkit' ),
			'arrow'  => __( 'Arrow', 'candar-toolkit' ),
			'flag'   => __( 'Flag', 'candar-toolkit' ),
		);
	}

	/**
	 * Rozetler.
	 */
	private static function badges(): array {
		return array(
			array(
				'title'  => __( 'Badges', 'candar-toolkit' ),
				'tab'    => __( 'Badges', 'candar-toolkit' ),
				'id'     => 'badges',
				'desc'   => __( 'Badges come from product tags (Products > Tags). Each tag in the list below gets its own name, color and shape; other tags use "Other tags".', 'candar-toolkit' ),
				'fields' => array(
					'badge_shape'      => array(
						'type'    => 'select',
						'label'   => __( 'Shape', 'candar-toolkit' ),
						'options' => self::shape_options(),
						'default' => 'soft',
						'width'   => 4,
					),
					'badge_style'      => array(
						'type'    => 'select',
						'label'   => __( 'Style', 'candar-toolkit' ),
						'options' => array(
							'fill'    => __( 'Filled', 'candar-toolkit' ),
							'light'   => __( 'Light background', 'candar-toolkit' ),
							'outline' => __( 'Outline', 'candar-toolkit' ),
						),
						'default' => 'fill',
						'width'   => 4,
					),
					'badge_card_max'   => array(
						'type'    => 'number',
						'label'   => __( 'At most on cards', 'candar-toolkit' ),
						'desc'    => __( '0 = no badges on cards.', 'candar-toolkit' ),
						'default' => 3,
						'min'     => 0,
						'max'     => 10,
						'width'   => 4,
					),
					'badge_single_max' => array(
						'type'    => 'number',
						'label'   => __( 'At most on product pages', 'candar-toolkit' ),
						'desc'    => __( '0 = no badges on product pages.', 'candar-toolkit' ),
						'default' => 3,
						'min'     => 0,
						'max'     => 10,
						'width'   => 4,
					),
					'badge_upper'      => array(
						'type'     => 'checkbox',
						'label'    => __( 'Letters', 'candar-toolkit' ),
						'on_label' => __( 'CAPITAL LETTERS', 'candar-toolkit' ),
						'default'  => false,
						'width'    => 4,
					),
					'badge_bold'       => array(
						'type'     => 'checkbox',
						'label'    => __( 'Weight', 'candar-toolkit' ),
						'on_label' => __( 'Bold', 'candar-toolkit' ),
						'default'  => false,
						'width'    => 4,
					),
				),
			),
			array(
				'title'  => __( 'Badge list', 'candar-toolkit' ),
				'desc'   => __( 'The order sets which badge comes first when a product has several. An empty name uses the tag name.', 'candar-toolkit' ),
				'fields' => array(
					'badges' => array(
						'type'      => 'repeater',
						'label'     => __( 'Badge list', 'candar-toolkit' ),
						'add_label' => __( 'Add badge', 'candar-toolkit' ),
						'compact'   => true,
						'summary'   => array( 'name' ),
						'fields'    => array(
							'tag'        => array(
								'type'    => 'select',
								'label'   => __( 'Product tag', 'candar-toolkit' ),
								'options' => 'product_tag',
								'width'   => 3,
							),
							'name'       => array(
								'type'  => 'text',
								'label' => __( 'Name (empty = tag name)', 'candar-toolkit' ),
								'width' => 2,
							),
							'color'      => array(
								'type'    => 'color',
								'label'   => __( 'Color', 'candar-toolkit' ),
								'default' => '#334155',
								'width'   => 2,
							),
							'text_color' => array(
								'type'    => 'color',
								'label'   => __( 'Text color', 'candar-toolkit' ),
								'default' => '#FFFFFF',
								'width'   => 2,
							),
							'shape'      => array(
								'type'    => 'select',
								'label'   => __( 'Shape', 'candar-toolkit' ),
								'options' => array( '' => __( 'Default', 'candar-toolkit' ) ) + self::shape_options(),
								'width'   => 2,
							),
						),
					),
				),
			),
			array(
				'title'  => __( 'Other tags', 'candar-toolkit' ),
				'fields' => array(
					'badge_other'       => array(
						'type'     => 'checkbox',
						'label'    => __( 'Other tags', 'candar-toolkit' ),
						'on_label' => __( 'Show tags that are not in the list as badges too', 'candar-toolkit' ),
						'default'  => true,
					),
					'badge_other_color' => array(
						'type'    => 'color',
						'label'   => __( 'Color', 'candar-toolkit' ),
						'default' => '#334155',
						'width'   => 6,
						'show_if' => array( 'badge_other', true ),
					),
					'badge_other_text'  => array(
						'type'    => 'color',
						'label'   => __( 'Text color', 'candar-toolkit' ),
						'default' => '#FFFFFF',
						'width'   => 6,
						'show_if' => array( 'badge_other', true ),
					),
				),
			),
			array(
				'title'  => __( 'Sale badge', 'candar-toolkit' ),
				'desc'   => __( 'Added to products with a sale price, without a tag. If the product also has the same tag, the badge appears once.', 'candar-toolkit' ),
				'fields' => array(
					'badge_sale'       => array(
						'type'     => 'checkbox',
						'label'    => __( 'Sale badge', 'candar-toolkit' ),
						'on_label' => __( 'Add a badge to products on sale', 'candar-toolkit' ),
						'default'  => true,
					),
					'badge_sale_name'  => array(
						'type'          => 'text',
						'label'         => __( 'Name', 'candar-toolkit' ),
						'default'       => __( 'Sale', 'candar-toolkit' ),
						'empty_default' => true,
						'width'         => 4,
						'show_if'       => array( 'badge_sale', true ),
					),
					'badge_sale_color' => array(
						'type'    => 'color',
						'label'   => __( 'Color', 'candar-toolkit' ),
						'default' => '#C2332D',
						'width'   => 4,
						'show_if' => array( 'badge_sale', true ),
					),
					'badge_sale_text'  => array(
						'type'    => 'color',
						'label'   => __( 'Text color', 'candar-toolkit' ),
						'default' => '#FFFFFF',
						'width'   => 4,
						'show_if' => array( 'badge_sale', true ),
					),
				),
			),
		);
	}

	/**
	 * Karşılaştırma.
	 */
	private static function compare(): array {
		return array(
			array(
				'title'  => __( 'Compare', 'candar-toolkit' ),
				'tab'    => __( 'Compare', 'candar-toolkit' ),
				'id'     => 'compare',
				'desc'   => __( 'Visitors compare up to 4 products of the same category side by side. The choice is kept in the browser.', 'candar-toolkit' ),
				'fields' => array(
					'compare_page'      => array(
						'type'  => 'page',
						'label' => __( 'Compare page', 'candar-toolkit' ),
						'desc'  => __( 'The table appears under the content of this page. Without a page there is no compare button.', 'candar-toolkit' ),
					),
					'compare_level'     => array(
						'type'    => 'select',
						'label'   => __( '"Same category" rule', 'candar-toolkit' ),
						'desc'    => __( 'Main category: products under Switches can be compared with each other (PoE and L3 switches), but not with wireless products. Own category: only products of the same lowest category.', 'candar-toolkit' ),
						'options' => array(
							'main' => __( 'Same main category (recommended)', 'candar-toolkit' ),
							'own'  => __( 'Same own category', 'candar-toolkit' ),
						),
						'default' => 'main',
					),
					'compare_msg_other' => array(
						'type'          => 'text',
						'label'         => __( 'Message: another category', 'candar-toolkit' ),
						'default'       => __( 'Only products of the same category can be compared. The list started again with this product.', 'candar-toolkit' ),
						'empty_default' => true,
					),
					'compare_msg_full'  => array(
						'type'          => 'text',
						'label'         => __( 'Message: list full', 'candar-toolkit' ),
						'default'       => __( 'You can compare up to 4 products.', 'candar-toolkit' ),
						'empty_default' => true,
					),
					'compare_msg_min'   => array(
						'type'          => 'text',
						'label'         => __( 'Message: fewer than two', 'candar-toolkit' ),
						'default'       => __( 'Choose at least two products to compare.', 'candar-toolkit' ),
						'empty_default' => true,
					),
				),
			),
		);
	}

	/**
	 * Filtreler.
	 */
	private static function filters(): array {
		return array(
			array(
				'title'  => __( 'Filters', 'candar-toolkit' ),
				'tab'    => __( 'Filters', 'candar-toolkit' ),
				'id'     => 'filters',
				'desc'   => __( 'Filters use the global product attributes (Products > Attributes). The filter layout of a category is set on its edit screen (Products > Categories > Edit > Filters). A subcategory without a layout uses the nearest parent layout.', 'candar-toolkit' ),
				'fields' => array(
					'filters_auto'        => array(
						'type'     => 'checkbox',
						'label'    => __( 'Without a layout', 'candar-toolkit' ),
						'on_label' => __( 'Categories without a layout show all attributes used in them', 'candar-toolkit' ),
						'desc'     => __( 'Off = no filters in those categories.', 'candar-toolkit' ),
						'default'  => true,
					),
					'filters_shop'        => array(
						'type'     => 'checkbox',
						'label'    => __( 'Shop page', 'candar-toolkit' ),
						'on_label' => __( 'Show a category filter on the shop page', 'candar-toolkit' ),
						'default'  => true,
					),
					'filters_stock'       => array(
						'type'     => 'checkbox',
						'label'    => __( 'Stock filter', 'candar-toolkit' ),
						'on_label' => __( 'Add an "In stock only" filter', 'candar-toolkit' ),
						'desc'     => __( 'Shown first on the shop page and in every category with filters.', 'candar-toolkit' ),
						'default'  => false,
					),
					'filters_stock_label' => array(
						'type'          => 'text',
						'label'         => __( 'Text of the stock filter', 'candar-toolkit' ),
						'default'       => __( 'In stock only', 'candar-toolkit' ),
						'empty_default' => true,
						'show_if'       => array( 'filters_stock', true ),
					),
					'filters_shop_label'  => array(
						'type'          => 'text',
						'label'         => __( 'Title of the category filter', 'candar-toolkit' ),
						'default'       => __( 'Category', 'candar-toolkit' ),
						'empty_default' => true,
						'show_if'       => array( 'filters_shop', true ),
					),
				),
			),
		);
	}

	/**
	 * Listeler.
	 */
	private static function lists(): array {
		return array(
			array(
				'title'  => __( 'Lists', 'candar-toolkit' ),
				'tab'    => __( 'Lists', 'candar-toolkit' ),
				'id'     => 'lists',
				'desc'   => __( 'Names offered in the product fields. Renaming an entry also renames it in every product.', 'candar-toolkit' ),
				'fields' => array(
					'feature_names' => array(
						'type'  => 'list',
						'label' => __( 'Key feature names', 'candar-toolkit' ),
						'desc'  => __( 'Product data > Key features, e.g. Ports, Speed, Power.', 'candar-toolkit' ),
					),
					'spec_groups'   => array(
						'type'      => 'list',
						'label'     => __( 'Specification groups', 'candar-toolkit' ),
						'desc'      => __( 'Product data > Specifications, e.g. Processor, Memory, Network. The icon appears next to the group title.', 'candar-toolkit' ),
						'with_icon' => true,
					),
				),
			),
		);
	}

	/**
	 * Adresler.
	 */
	private static function urls(): array {
		return array(
			array(
				'title'  => __( 'Addresses', 'candar-toolkit' ),
				'tab'    => __( 'Addresses', 'candar-toolkit' ),
				'id'     => 'urls',
				'fields' => array(
					'short_category_urls' => array(
						'type'     => 'checkbox',
						'label'    => __( 'Short category addresses', 'candar-toolkit' ),
						'on_label' => __( 'Use /switches/ instead of /product-category/switches/', 'candar-toolkit' ),
						'desc'     => __( 'Old addresses move to the short ones with a permanent (301) redirect. Needs pretty permalinks (Settings > Permalinks). The product base is set in Settings > Permalinks.', 'candar-toolkit' ),
						'default'  => true,
					),
				),
			),
		);
	}

	/**
	 * Yönetim kancaları.
	 */
	public static function boot(): void {
		add_action( 'candar_toolkit/screen_after', array( __CLASS__, 'after_form' ) );
		add_action( 'candar_toolkit/settings_saved', array( __CLASS__, 'saved' ), 10, 3 );
		add_action( 'admin_post_candar_toolkit_index_rebuild', array( __CLASS__, 'rebuild' ) );
		add_action( 'admin_notices', array( __CLASS__, 'slug_conflicts' ) );
	}

	/**
	 * Kayıttan sonra: rozet CSS'i, kısa adres kuralları, filtre önbelleği.
	 *
	 * @param string $screen Ekran.
	 * @param array  $new_values Yeni.
	 * @param array  $old_values Eski.
	 */
	public static function saved( $screen, $new_values, $old_values ): void {
		if ( 'catalog' !== $screen ) {
			return;
		}
		if ( Definition::has( 'badges' ) ) {
			Badges::write();
		}
		$was = ! array_key_exists( 'short_category_urls', (array) $old_values ) || ! empty( $old_values['short_category_urls'] );
		$now = ! array_key_exists( 'short_category_urls', (array) $new_values ) || ! empty( $new_values['short_category_urls'] );
		if ( $was !== $now ) {
			Urls::schedule();
		}
		FilterIndex::bump();
	}

	/**
	 * Catalog ekranının altında: filtre dizini durumu ve yeniden kurma.
	 *
	 * @param string $id Ekran.
	 */
	public static function after_form( $id ): void {
		if ( 'catalog' !== $id || ! Definition::has( 'filters' ) ) {
			return;
		}
		$status = FilterIndex::status();
		echo '<div class="ctk-card ctk-index" data-ctk-panel-extra="filters"><h2>' . esc_html__( 'Filter index', 'candar-toolkit' ) . '</h2><p>';
		if ( $status['complete'] ) {
			echo esc_html(
				sprintf(
					/* translators: %s: number of products. */
					_n( 'Ready: %s product.', 'Ready: %s products.', $status['rows'], 'candar-toolkit' ),
					number_format_i18n( $status['rows'] )
				)
			);
		} else {
			echo esc_html__( 'Being built in the background while you use the admin screens.', 'candar-toolkit' );
		}
		echo '</p><p class="description">' . esc_html__( 'The index updates itself when a product changes. Rebuild it only after a large import made outside WordPress.', 'candar-toolkit' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'candar_toolkit_index_rebuild' );
		echo '<input type="hidden" name="action" value="candar_toolkit_index_rebuild">';
		submit_button( __( 'Rebuild the index', 'candar-toolkit' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/**
	 * Dizini baştan kurar.
	 */
	public static function rebuild(): void {
		if ( ! Request::is_post() ) {
			wp_die( esc_html__( 'This action requires a form submission.', 'candar-toolkit' ), '', array( 'response' => 405 ) );
		}
		Request::verify( 'candar_toolkit_index_rebuild', 'manage_woocommerce' );
		FilterIndex::restart();
		$done = FilterIndex::step( 15.0 );
		Notices::flash( $done ? __( 'The filter index was rebuilt.', 'candar-toolkit' ) : __( 'The filter index is being rebuilt; it finishes in the background.', 'candar-toolkit' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=candar-catalog#tab-filters' ) );
		exit;
	}

	/**
	 * Kısa kategori adresi bir sayfayla çakışıyorsa uyarı (Catalog ekranında ve kategori listesinde).
	 */
	public static function slug_conflicts(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! current_user_can( 'manage_woocommerce' ) || ! Urls::on() ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce yetkisi.
			return;
		}
		if ( 'candar_page_candar-catalog' !== $screen->id && 'edit-product_cat' !== $screen->id ) {
			return;
		}
		$clash = Urls::conflicts();
		if ( ! $clash ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html(
			sprintf(
				/* translators: %s: comma separated addresses. */
				__( 'These short category addresses are also page addresses; the category opens instead of the page: %s. Change the category or the page slug.', 'candar-toolkit' ),
				implode( ', ', $clash )
			)
		) . '</p></div>';
	}
}
