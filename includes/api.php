<?php
/**
 * Temaya açık fonksiyonlar (CANDAR-TOOLKIT-API.md §9). Adlar 1.0.0'dan sonra değişmez; yalnız yenileri eklenir.
 * Fonksiyonlar init'ten sonra çağrılır; önce çağrılırsa boş / varsayılan döner.
 *
 * @package Candar\Toolkit
 */

use Candar\Toolkit\Blocks\Registry;
use Candar\Toolkit\Catalog\Badges;
use Candar\Toolkit\Catalog\Catalog;
use Candar\Toolkit\Catalog\Compare;
use Candar\Toolkit\Catalog\Filters;
use Candar\Toolkit\Catalog\Product;
use Candar\Toolkit\Catalog\Stock;
use Candar\Toolkit\Catalog\TermFields;
use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Icons;
use Candar\Toolkit\Core\Options;
use Candar\Toolkit\Core\Request;
use Candar\Toolkit\Core\Template;
use Candar\Toolkit\Core\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Toolkit yüklü ve tema tanımı geçerli mi (temaya bağlı modüller açık)?
 */
function candar_toolkit_active(): bool {
	return null !== Definition::get();
}

/**
 * Özellik açık mı (ve gereği karşılanıyor mu)?
 *
 * @param string $feature Özellik (API §2.1).
 */
function candar_toolkit_has( string $feature ): bool {
	return Definition::has( $feature );
}

/**
 * Tema ekranındaki alanın değeri; kayıt yoksa tanımdaki varsayılan.
 *
 * @param string $key      Alan anahtarı.
 * @param mixed  $fallback Alan tanımsızsa.
 * @return mixed
 */
function candar_toolkit_get( string $key, $fallback = null ) {
	return Options::get( $key, $fallback );
}

/**
 * Metin alanı; boşsa varsayılan (empty_default).
 *
 * @param string $key Alan anahtarı.
 */
function candar_toolkit_text( string $key ): string {
	return Options::text( $key );
}

/**
 * Tekrarlayıcı / bölüm listesi / yönetilen liste satırları (asıl sıra ve indeksle).
 *
 * @param string $key Alan anahtarı.
 */
function candar_toolkit_rows( string $key ): array {
	return Options::rows( $key );
}

/**
 * Satır alanı.
 *
 * @param array  $row      Satır.
 * @param string $field    Alt alan.
 * @param mixed  $fallback Yoksa.
 * @return mixed
 */
function candar_toolkit_row( array $row, string $field, $fallback = '' ) {
	return array_key_exists( $field, $row ) ? $row[ $field ] : $fallback;
}

/**
 * Bölüm listesinin görünen satırları.
 *
 * @param string $key Alan anahtarı.
 */
function candar_toolkit_sections( string $key ): array {
	return Options::sections( $key );
}

/**
 * Yönetilen listedeki adlar.
 *
 * @param string $key Alan anahtarı.
 * @return string[]
 */
function candar_toolkit_list( string $key ): array {
	return Options::list_names( $key );
}

/**
 * Şirket bilgisi (Candar > Company details). Anahtar yoksa girilmiş değerlerin dizisi.
 *
 * @param string|null $key Anahtar.
 * @return mixed
 */
function candar_toolkit_company( ?string $key = null ) {
	if ( null === $key ) {
		return Candar\Toolkit\Legal\Company::all();
	}
	return Candar\Toolkit\Legal\Company::get( $key );
}

/**
 * Kısa ad / yol / sorgu / tam adres > tam adres.
 *
 * @param mixed $value Değer.
 */
function candar_toolkit_url( $value ): string {
	return Url::resolve( $value );
}

/**
 * Simge HTML'i (kaçışlı).
 *
 * @param string $key       Simge değeri.
 * @param string $css_class Ek sınıf.
 */
function candar_toolkit_icon( string $key, string $css_class = '' ): string {
	return Icons::html( $key, $css_class );
}

/**
 * Geçerli dil: 'en' ya da 'tr' (iki dil kapalıyken site dili).
 */
function candar_toolkit_lang(): string {
	return 0 === strpos( determine_locale(), 'tr' ) ? 'tr' : 'en';
}

/**
 * Güvenli tek değerli istek parametresi.
 *
 * @param string $name   Ad.
 * @param string $method 'get' ya da 'post'.
 */
function candar_toolkit_request( string $name, string $method = 'get' ): string {
	return Request::value( $name, $method );
}

/**
 * Güvenli çok değerli istek parametresi.
 *
 * @param string $name   Ad.
 * @param string $method 'get' ya da 'post'.
 * @return string[]
 */
function candar_toolkit_request_list( string $name, string $method = 'get' ): array {
	return Request::values( $name, $method );
}

/**
 * Yönetim ekranı adresi.
 *
 * @param string $screen Ekran kimliği.
 * @param string $tab    Sekme kimliği.
 */
function candar_toolkit_admin_url( string $screen, string $tab = '' ): string {
	$url = admin_url( 'admin.php?page=candar-' . sanitize_key( $screen ) );
	return '' !== $tab ? $url . '#tab-' . sanitize_key( $tab ) : $url;
}

/**
 * Şablonu basar (önce tema, sonra Toolkit yedeği).
 *
 * @param string $name Ad.
 * @param array  $args Değişkenler.
 */
function candar_toolkit_template( string $name, array $args = array() ): void {
	if ( 'compare-page' === $name && Definition::has( 'compare' ) ) {
		Compare::render( $args ); // Değişkenler verilmezse Toolkit doldurur (API §8.5).
		return;
	}
	Template::render( $name, $args );
}

/**
 * Şablon çıktısını döndürür.
 *
 * @param string $name Ad.
 * @param array  $args Değişkenler.
 */
function candar_toolkit_get_template( string $name, array $args = array() ): string {
	return Template::get( $name, $args );
}

/**
 * Düzenleyici önizlemesi içinde mi?
 */
function candar_toolkit_is_preview(): bool {
	return Registry::is_preview();
}

/**
 * Liste öğesi işareti (önizlemede tıklayınca öğe penceresi; sitede '').
 *
 * @param string $list_key Liste alanı.
 * @param int    $index    Satırın asıl indeksi.
 */
function candar_toolkit_edit_item( string $list_key, int $index ): string {
	return Registry::is_preview() ? ' data-ctk-i="' . esc_attr( sanitize_key( $list_key ) . ':' . $index ) . '"' : '';
}

/**
 * Alan grubu işareti (önizlemede tıklayınca bu alanların penceresi; sitede '').
 *
 * @param string|string[] $fields Alanlar ("a,b" ya da dizi).
 */
function candar_toolkit_edit_fields( $fields ): string {
	if ( ! Registry::is_preview() ) {
		return '';
	}
	$list = is_array( $fields ) ? $fields : explode( ',', (string) $fields );
	return ' data-ctk-f="' . esc_attr( implode( ',', array_filter( array_map( 'sanitize_key', $list ) ) ) ) . '"';
}

/**
 * Ortak veri işareti (önizlemede tıklayınca yönetim ekranı yeni sekmede; sitede '').
 *
 * @param string $screen Ekran kimliği.
 * @param string $tab    Sekme kimliği.
 */
function candar_toolkit_edit_screen( string $screen, string $tab = '' ): string {
	return Registry::is_preview() ? ' data-ctk-s="' . esc_url( candar_toolkit_admin_url( $screen, $tab ) ) . '"' : '';
}

/**
 * Sayfada H1 basan blok var mı (tema sayfa başlığını basmasın)?
 *
 * @param WP_Post|int|null $post Yazı.
 */
function candar_toolkit_page_has_heading( $post = null ): bool {
	return Registry::page_has_heading( $post );
}

/**
 * İçerikte Candar bloğu ya da ortak bölüm var mı?
 *
 * @param WP_Post|int|null $post Yazı.
 */
function candar_toolkit_is_block_page( $post = null ): bool {
	return Registry::is_block_page( $post );
}

/**
 * Ortak bölümün (senkronize desen) çıktısı.
 *
 * @param int $id Desen kimliği.
 */
function candar_toolkit_render_pattern( int $id ): string {
	return Registry::render_pattern( $id );
}

/**
 * İçerik türü alanının değeri (kayıt yoksa tanımdaki varsayılan).
 *
 * @param WP_Post|int|null $post Yazı.
 * @param string           $key  Alan anahtarı.
 * @return mixed
 */
function candar_toolkit_meta( $post, string $key ) {
	return \Candar\Toolkit\Content\PostTypes::meta( $post, $key );
}

/* ---------------------------------------------------------------------- Katalog (API §9.6, §9.7) */

/**
 * Seri satırı.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_series( $product ): string {
	return Product::series( $product );
}

/**
 * Ek model kodu (SKU ile aynıysa '').
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_model_code( $product ): string {
	return Product::model_code( $product );
}

/**
 * Kart özellikleri: array( array( 'icon', 'text' ) ).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param int|null               $max     En çok (null = tanımdaki card_features_max).
 */
function candar_toolkit_product_card_features( $product, $max = null ): array {
	return Product::card_features( $product, $max );
}

/**
 * Öne çıkan özellikler: array( array( 'name', 'value' ) ).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_key_features( $product ): array {
	return Product::key_features( $product );
}

/**
 * Teknik özellikler: array( array( 'group', 'icon', 'rows' => array( array( 'name', 'value' ) ) ) ).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_specs( $product ): array {
	return Product::specs( $product );
}

/**
 * Belgeler: array( array( 'title', 'url', 'size', 'type' ) ).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_documents( $product ): array {
	return Product::documents( $product );
}

/**
 * Para birimi: TRY, USD ya da EUR.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_currency( $product ): string {
	return Product::get( $product ) ? Product::currency( $product ) : '';
}

/**
 * Fiyat verisi.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_product_price( $product ): array {
	return Product::get( $product ) ? Product::price( $product ) : array();
}

/**
 * Fiyat HTML'i (kaçışlı).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param string                 $context card, single ya da compare.
 */
function candar_toolkit_product_price_html( $product, string $context = 'card' ): string {
	return Product::price_html( $product, $context );
}

/**
 * Stok verisi.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param string                 $context single ya da card.
 */
function candar_toolkit_product_stock( $product, string $context = 'single' ): array {
	return Product::get( $product ) ? Stock::data( $product, $context ) : array();
}

/**
 * Rozetler: array( array( 'slug', 'name', 'class' ) ).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param int                    $max     0 = kart ayarı, -1 = ürün sayfası ayarı, >0 = en çok.
 */
function candar_toolkit_product_badges( $product, int $max = 0 ): array {
	return Badges::of( $product, $max );
}

/**
 * Rozet HTML'i (kaçışlı).
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param int                    $max     En çok.
 */
function candar_toolkit_product_badges_html( $product, int $max = 0 ): string {
	return Badges::html( $product, $max );
}

/**
 * İlgili ürünler.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @param string                 $type    cross, up ya da similar.
 * @param int                    $limit   En çok.
 * @return WC_Product[]
 */
function candar_toolkit_product_related( $product, string $type, int $limit = 8 ): array {
	return Product::related( $product, $type, $limit );
}

/**
 * Ürünün en derin kategorisi.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 * @return WP_Term|null
 */
function candar_toolkit_product_category( $product ) {
	return Product::category( $product );
}

/**
 * Kategori alanının değeri (kayıt yoksa tanımdaki varsayılan).
 *
 * @param WP_Term|int $term Kategori.
 * @param string      $key  Alan.
 * @return mixed
 */
function candar_toolkit_term_meta( $term, string $key ) {
	$id = $term instanceof WP_Term ? (int) $term->term_id : (int) $term;
	return Catalog::active() && $id > 0 ? TermFields::value( $id, $key ) : null;
}

/**
 * Filtre grupları (donmuş anahtarlar; API §9.7).
 *
 * @param WP_Term|int|null $term Kategori (null = geçerli sayfa).
 */
function candar_toolkit_filters( $term = null ): array {
	return Catalog::active() && Definition::has( 'filters' ) ? Filters::groups( $term ) : array();
}

/**
 * Seçili filtre çipleri.
 */
function candar_toolkit_filter_chips(): array {
	return Catalog::active() && Definition::has( 'filters' ) ? Filters::chips() : array();
}

/**
 * Filtresiz liste adresi (orderby korunur).
 */
function candar_toolkit_filter_clear_url(): string {
	return Catalog::active() && Definition::has( 'filters' ) ? Filters::clear_url() : '';
}

/**
 * Filtre seçimi ya da liste içi arama var mı?
 */
function candar_toolkit_is_filtered(): bool {
	return Catalog::active() && Definition::has( 'filters' ) && Filters::is_filtered();
}

/**
 * Geçerli liste adresi; $args parametre ekler ya da çıkarır (null).
 *
 * @param array $args Değişiklik.
 */
function candar_toolkit_list_url( array $args = array() ): string {
	return Catalog::active() && Definition::has( 'filters' ) ? Filters::list_url( $args ) : '';
}

/**
 * Karşılaştır düğmesinin öznitelikleri (kaçışlı); kapalıysa ''.
 *
 * @param WC_Product|WP_Post|int $product Ürün.
 */
function candar_toolkit_compare_attrs( $product ): string {
	return Definition::has( 'compare' ) ? Compare::attrs( $product ) : '';
}

/**
 * Karşılaştırma sayfası adresi (?ids=); sayfa yoksa ''.
 *
 * @param int[] $ids Ürünler.
 */
function candar_toolkit_compare_url( array $ids = array() ): string {
	return Definition::has( 'compare' ) ? Compare::url( $ids ) : '';
}

/**
 * ?ids= ürünleri.
 *
 * @return WC_Product[]
 */
function candar_toolkit_compare_products(): array {
	return Definition::has( 'compare' ) ? Compare::products() : array();
}

/**
 * Karşılaştırma tablosu.
 *
 * @param WC_Product[] $products Ürünler.
 */
function candar_toolkit_compare_table( array $products ): array {
	return Definition::has( 'compare' ) ? Compare::table( $products ) : array();
}

/**
 * Karşılaştırma sayfasında mı?
 */
function candar_toolkit_is_compare_page(): bool {
	return Definition::has( 'compare' ) && Compare::is_page();
}

/* ------------------------------------------------------------------ Ortak modüller (API §19) */

/**
 * Candar > Fonts'ta yüklenen aileler (API §9.1).
 *
 * @return array
 */
function candar_toolkit_fonts(): array {
	return Candar\Toolkit\Typography\Typography::fonts();
}

/**
 * Yasal sayfalar ve çerez tercihleri bağlantısı (alt bilgi; API §9.4).
 *
 * @return array
 */
function candar_toolkit_legal_links(): array {
	return Candar\Toolkit\Legal\Legal::links();
}

/**
 * Yasal sayfanın adresi (seçili ve yayında değilse ''; API §9.4).
 *
 * @param string $kind kvkk | cookies | privacy | imprint | disclaimer.
 */
function candar_toolkit_legal_url( string $kind ): string {
	return in_array( $kind, Candar\Toolkit\Legal\Legal::KINDS, true ) ? Candar\Toolkit\Legal\Legal::url( $kind ) : '';
}

/**
 * Çerez tercih penceresini açan bağlantının öznitelikleri (kaçışlı; pencere yoksa ''; API §9.4).
 */
function candar_toolkit_cookie_link_attrs(): string {
	return Candar\Toolkit\Legal\Cookie::link_attrs();
}

/**
 * Gruplu arama (API §9.5, §19.6).
 *
 * @param string|null $query Sorgu (null = ?s=).
 * @param array       $args  limit, types.
 * @return array
 */
function candar_toolkit_search( $query = null, array $args = array() ): array {
	return Candar\Toolkit\Search\Search::search( $query, $args );
}
