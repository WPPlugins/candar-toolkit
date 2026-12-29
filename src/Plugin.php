<?php
/**
 * Eklentinin ana sınıfı: bileşenleri kancalara bağlar.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit;

use Candar\Toolkit\Core\Definition;
use Candar\Toolkit\Core\Notices;

defined( 'ABSPATH' ) || exit;

/**
 * Başlatıcı.
 */
final class Plugin {

	/**
	 * Tekil örnek.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Kancalar kaydedildi mi?
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Tekil örnek.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Eklenti kapatılınca: Toolkit'in .htaccess kuralları ve zamanlanmış arama dizini olayı kaldırılır.
	 */
	public static function deactivate(): void {
		Security\Htaccess::remove();
		Search\Search::deactivate();
	}

	/**
	 * Acil kapatma: wp-config.php'de CANDAR_TOOLKIT_DISABLE true ise hiçbir kancaya bağlanılmaz.
	 */
	public static function disabled(): bool {
		return defined( 'CANDAR_TOOLKIT_DISABLE' ) && CANDAR_TOOLKIT_DISABLE;
	}

	/**
	 * Kancaları kaydeder.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		if ( self::disabled() ) {
			add_action( 'admin_notices', array( $this, 'disabled_notice' ) );
			return;
		}

		// Tanım init'te okunur: temanın __() çağrıları "çeviri çok erken yüklendi" uyarısı vermesin (WP 6.7+).
		add_action( 'init', array( Definition::class, 'load' ), 0 );
		add_action( 'init', array( $this, 'ready' ), 1 );
		Blocks\Registry::register();
		Blocks\Editor::register();
		Blocks\Layouts::register();
		Content\PostTypes::register();
		Catalog\Catalog::register();
		Seo\Faq::register();
		// Ortak modüller (tanımdan bağımsız; API §19).
		Core\FrontConfig::register();
		Legal\Company::register();
		Legal\Legal::register();
		Security\Security::register();
		Typography\Typography::register();
		Core\IconsScreen::register();
		Search\Search::register();

		if ( is_admin() ) {
			Notices::register();
			Admin\Menu::register();
			Admin\Assets::register();
			Admin\Ajax::register();
			Admin\PageSections::register();
			Admin\LayoutsPage::register();
			Admin\CustomizeLinks::register();
			Admin\Guide::register();
			Demo\Demo::register();
			add_action( 'admin_post_candar_toolkit_save', array( Admin\ScreenPage::class, 'save' ) );
		}
	}

	/**
	 * Tanım okundu: tema Toolkit'e bağlı kodunu açar.
	 */
	public function ready(): void {
		$def = Definition::get();
		if ( $def ) {
			do_action( 'candar_toolkit/ready', $def );
		}
	}

	/**
	 * Varlık sürümü: eklenti sürümü + dosyanın değişme zamanı (geliştirme paketleri aynı sürümü taşıdığı için tarayıcı önbelleği eski dosyayı kullanmasın).
	 *
	 * @param string $rel Eklenti klasörüne göre yol (assets/admin/admin.css).
	 */
	public static function asset_ver( string $rel ): string {
		$file = CANDAR_TOOLKIT_DIR . ltrim( $rel, '/' );
		$time = is_readable( $file ) ? (int) filemtime( $file ) : 0;
		return $time ? CANDAR_TOOLKIT_VER . '.' . $time : CANDAR_TOOLKIT_VER;
	}

	/**
	 * Acil kapatma bildirimi.
	 */
	public function disabled_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'plugins' === $screen->id && current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Candar Toolkit is turned off by CANDAR_TOOLKIT_DISABLE in wp-config.php.', 'candar-toolkit' ) . '</p></div>';
		}
	}
}
