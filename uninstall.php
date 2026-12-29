<?php
/**
 * Eklenti silinince: yalnız türetilmiş veri kaldırılır (filtre dizini tablosu ve durumu, arama metinleri, kısa adres önbelleği, rozet CSS'i, yarım
 * demo işi ve önbelleği). Demo kaydı (candar_toolkit_demo_state: yedek) kalır; eklenti yeniden kurulunca demo yine kaldırılabilir.
 * Ayarlar ve ürün alanları kalır; eklenti yeniden kurulunca kaldığı yerden devam eder.
 *
 * @package Candar\Toolkit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$candar_toolkit_table = $wpdb->prefix . 'candar_toolkit_index';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $candar_toolkit_table ) ); // phpcs:ignore WordPress.DB -- Eklentinin kendi tablosu.
foreach ( array( 'candar_toolkit_index_db', 'candar_toolkit_index_ver', 'candar_toolkit_index_cursor', 'candar_toolkit_index_complete', 'candar_toolkit_cat_paths', 'candar_toolkit_dynamic_css', 'candar_toolkit_demo_job', 'candar_toolkit_demo_data', 'candar_toolkit_search_complete', 'candar_toolkit_search_format' ) as $candar_toolkit_option ) {
	delete_option( $candar_toolkit_option );
}
$candar_toolkit_uploads = wp_upload_dir( null, false );
if ( empty( $candar_toolkit_uploads['error'] ) ) {
	foreach ( (array) glob( trailingslashit( $candar_toolkit_uploads['basedir'] ) . 'candar-toolkit/*-dynamic.css' ) as $candar_toolkit_file ) {
		wp_delete_file( $candar_toolkit_file );
	}
}
delete_post_meta_by_key( '_candar_toolkit_search' );
wp_clear_scheduled_hook( 'candar_toolkit_search_fill' );
delete_transient( 'candar_toolkit_search_index' );
delete_transient( 'candar_toolkit_demo_manifest' );
delete_transient( 'candar_toolkit_demo_lock' );
flush_rewrite_rules( false );
