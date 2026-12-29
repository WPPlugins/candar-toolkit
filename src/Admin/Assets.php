<?php
/**
 * Yönetim ekranı varlıkları: admin.css, admin.js, simge listesi, Font Awesome (temanın ya da paketteki).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * Varlıklar.
 */
final class Assets {

	/**
	 * Kancaları kaydeder.
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Candar ekranlarında yükler.
	 */
	public static function enqueue(): void {
		if ( '' === Menu::current() ) {
			return;
		}
		self::enqueue_fields();
	}

	/**
	 * Alan çiziciyle çizilen her ekranda gereken varlıklar (ürün / içerik kutuları da çağırır).
	 */
	public static function enqueue_fields(): void {
		wp_enqueue_media();
		wp_enqueue_style( 'candar-toolkit-admin', CANDAR_TOOLKIT_URL . 'assets/admin/admin.css', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/admin.css' ) );
		wp_enqueue_style( 'candar-toolkit-icons', self::icon_stylesheet(), array(), CANDAR_TOOLKIT_VER );
		wp_enqueue_script( 'candar-toolkit-icon-list', CANDAR_TOOLKIT_URL . 'assets/admin/icons.js', array(), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/icons.js' ), true );
		wp_enqueue_script( 'candar-toolkit-admin', CANDAR_TOOLKIT_URL . 'assets/admin/admin.js', array( 'jquery', 'candar-toolkit-icon-list' ), \Candar\Toolkit\Plugin::asset_ver( 'assets/admin/admin.js' ), true );
		wp_localize_script(
			'candar-toolkit-admin',
			'candarToolkitAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'candar_toolkit_admin' ),
				'icons' => Icons::picker_list(),
				'i18n'  => array(
					'selectImage'  => __( 'Select image', 'candar-toolkit' ),
					'selectFile'   => __( 'Select file', 'candar-toolkit' ),
					'use'          => __( 'Use', 'candar-toolkit' ),
					'chooseIcon'   => __( 'Choose icon', 'candar-toolkit' ),
					'noIcon'       => __( 'No icon', 'candar-toolkit' ),
					'searchIcons'  => __( 'Search icons: server, disk, network...', 'candar-toolkit' ),
					'myIcons'      => __( 'My icons', 'candar-toolkit' ),
					'themeIcons'   => __( 'Theme icons', 'candar-toolkit' ),
					'commonIcons'  => __( 'Common icons', 'candar-toolkit' ),
					'allIcons'     => __( 'All Font Awesome icons', 'candar-toolkit' ),
					'chooseColor'  => __( 'Choose color', 'candar-toolkit' ),
					'default'      => __( 'Default', 'candar-toolkit' ),
					'done'         => __( 'Done', 'candar-toolkit' ),
					'search'       => __( 'Search...', 'candar-toolkit' ),
					'noResults'    => __( 'Nothing found.', 'candar-toolkit' ),
					'addToList'    => __( 'Add to list', 'candar-toolkit' ),
					'newName'      => __( 'New name', 'candar-toolkit' ),
					'added'        => __( 'Added to the list.', 'candar-toolkit' ),
					'failed'       => __( 'Could not be added.', 'candar-toolkit' ),
					/* translators: %d: number of rows. */
					'rowsAdded'    => __( '%d rows added.', 'candar-toolkit' ),
					'maxRows'      => __( 'The list is full.', 'candar-toolkit' ),
					'unsaved'      => __( 'You have unsaved changes.', 'candar-toolkit' ),
					'confirmReset' => __( 'Reset the chosen screens to the theme defaults? You can undo this once.', 'candar-toolkit' ),
				),
			)
		);
	}

	/**
	 * Font Awesome stil dosyası: tanımdaki tema dosyası, yoksa paketteki.
	 */
	public static function icon_stylesheet(): string {
		$def = Definition::get();
		if ( $def && '' !== $def['icons']['stylesheet'] ) {
			return $def['icons']['stylesheet'];
		}
		return CANDAR_TOOLKIT_URL . 'assets/vendor/fontawesome/css/all.css';
	}
}
