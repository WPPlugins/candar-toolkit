<?php
/**
 * Tema ayar ekranı.
 *
 * @package Candar\Toolkit
 *
 * @var array $args id, screen, theme, values.
 */

use Candar\Toolkit\Admin\FieldRenderer;

defined( 'ABSPATH' ) || exit;

$candar_toolkit_screen = $args['screen'];
$candar_toolkit_id     = $args['id'];
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title">
		<span class="ctk-title__theme"><?php echo esc_html( $args['theme'] ); ?></span>
		<span class="ctk-title__text"><?php echo esc_html( $candar_toolkit_screen['title'] ); ?></span>
		<?php if ( '' !== $candar_toolkit_screen['guide'] ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=candar-guide#' . $candar_toolkit_screen['guide'] ) ); ?>"><?php esc_html_e( 'Guide', 'candar-toolkit' ); ?></a>
		<?php endif; ?>
	</h1>
	<hr class="wp-header-end">
	<?php if ( '' !== $candar_toolkit_screen['intro'] ) : ?>
		<p class="ctk-intro"><?php echo esc_html( $candar_toolkit_screen['intro'] ); ?></p>
	<?php endif; ?>

	<?php if ( 'settings' === $candar_toolkit_screen['type'] ) : ?>
		<?php
		$candar_toolkit_tabs = array();
		foreach ( $candar_toolkit_screen['sections'] as $candar_toolkit_sec ) {
			$candar_toolkit_tabs[ $candar_toolkit_sec['tab']['id'] ] = $candar_toolkit_sec['tab']['label'];
		}
		$candar_toolkit_tabbed = count( $candar_toolkit_tabs ) > 1;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ctk-form" novalidate>
			<button type="submit" hidden tabindex="-1" aria-hidden="true"></button><?php // Enter tuşu ek düğmeleri (name="ctk_do") değil, yalnız kaydı tetiklesin. ?>
			<?php wp_nonce_field( 'candar_toolkit_save' ); ?>
			<input type="hidden" name="action" value="candar_toolkit_save">
			<input type="hidden" name="screen" value="<?php echo esc_attr( $candar_toolkit_id ); ?>">
			<input type="hidden" name="tab" value="" class="ctk-current-tab">

			<?php if ( $candar_toolkit_tabbed ) : ?>
				<nav class="nav-tab-wrapper ctk-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'candar-toolkit' ); ?>">
					<?php foreach ( $candar_toolkit_tabs as $candar_toolkit_tid => $candar_toolkit_label ) : ?>
						<a href="#tab-<?php echo esc_attr( $candar_toolkit_tid ); ?>" class="nav-tab" role="tab" id="ctk-tab-<?php echo esc_attr( $candar_toolkit_tid ); ?>" aria-controls="ctk-panel-<?php echo esc_attr( $candar_toolkit_tid ); ?>" data-ctk-tab="<?php echo esc_attr( $candar_toolkit_tid ); ?>"><?php echo esc_html( $candar_toolkit_label ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php
			$candar_toolkit_open = null;
			foreach ( $candar_toolkit_screen['sections'] as $candar_toolkit_sec ) :
				$candar_toolkit_tid = $candar_toolkit_sec['tab']['id'];
				if ( $candar_toolkit_open !== $candar_toolkit_tid ) :
					if ( null !== $candar_toolkit_open ) :
						/** This action is documented below. */
						do_action( 'candar_toolkit/screen_panel', $candar_toolkit_id, $candar_toolkit_open );
						echo '</div>';
					endif;
					$candar_toolkit_open = $candar_toolkit_tid;
					?>
					<div class="ctk-panel"<?php echo $candar_toolkit_tabbed ? ' id="ctk-panel-' . esc_attr( $candar_toolkit_tid ) . '" role="tabpanel" aria-labelledby="ctk-tab-' . esc_attr( $candar_toolkit_tid ) . '" data-ctk-panel="' . esc_attr( $candar_toolkit_tid ) . '"' : ''; ?>>
				<?php endif; ?>
				<?php echo wp_kses( '<div class="ctk-card"' . FieldRenderer::condition_attr( $candar_toolkit_sec['show_if'] ) . '>', \Candar\Toolkit\Core\Kses::ui() ); ?>
					<?php if ( '' !== $candar_toolkit_sec['title'] ) : ?>
						<h2><?php echo esc_html( $candar_toolkit_sec['title'] ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $candar_toolkit_sec['desc'] ) : ?>
						<p class="description ctk-card__desc"><?php echo esc_html( $candar_toolkit_sec['desc'] ); ?></p>
					<?php endif; ?>
					<div class="ctk-fields">
						<?php
						foreach ( $candar_toolkit_sec['fields'] as $candar_toolkit_key => $candar_toolkit_field ) {
							if ( $candar_toolkit_field['label'] === $candar_toolkit_sec['title'] && in_array( $candar_toolkit_field['type'], FieldRenderer::WIDE, true ) ) {
								$candar_toolkit_field['label_hidden'] = true; // Bölüm başlığıyla aynı etiket tekrar yazılmaz.
							}
							FieldRenderer::row( $candar_toolkit_key, $candar_toolkit_field, 'ctk[' . $candar_toolkit_key . ']', $args['values'][ $candar_toolkit_key ] );
						}
						?>
					</div>
				</div>
			<?php endforeach; ?>
			<?php
			/**
			 * Sekmenin sonu (formun içinde): modülün ek içeriği (durum tablosu, ek düğme name="ctk_do").
			 *
			 * @param string $id  Ekran kimliği.
			 * @param string $tab Sekme kimliği.
			 */
			do_action( 'candar_toolkit/screen_panel', $candar_toolkit_id, (string) $candar_toolkit_open );
			?>
			</div>
			<input type="hidden" name="ctk_complete" value="1">
			<?php submit_button( __( 'Save changes', 'candar-toolkit' ) ); ?>
		</form>
		<?php
		/**
		 * Ekran formunun altı (ayrı formlar için; ör. Catalog > Filters'ta dizin yenileme).
		 *
		 * @param string $id Ekran kimliği.
		 */
		do_action( 'candar_toolkit/screen_after', $candar_toolkit_id );
		?>
	<?php endif; ?>
</div>
