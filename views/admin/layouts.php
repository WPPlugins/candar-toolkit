<?php
/**
 * Layouts and defaults: Sayfa düzenleri ve Varsayılana döndür sekmeleri.
 *
 * @package Candar\Toolkit
 *
 * @var array $args pages, layouts, screens, backup.
 */

use Candar\Toolkit\Admin\LayoutsPage;
use Candar\Toolkit\Admin\PageSections;
use Candar\Toolkit\Blocks\Layouts;

defined( 'ABSPATH' ) || exit;

$candar_toolkit_labels = array(
	'match'    => __( 'Matches the layout', 'candar-toolkit' ),
	'missing'  => __( 'Sections missing', 'candar-toolkit' ),
	'order'    => __( 'Different order', 'candar-toolkit' ),
	'extra'    => __( 'Extra sections', 'candar-toolkit' ),
	'standard' => __( 'Standard page (no sections)', 'candar-toolkit' ),
);
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title"><span class="ctk-title__text"><?php esc_html_e( 'Layouts and defaults', 'candar-toolkit' ); ?></span></h1>
	<hr class="wp-header-end">
	<nav class="nav-tab-wrapper ctk-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'candar-toolkit' ); ?>">
		<a href="#tab-layouts" class="nav-tab" role="tab" id="ctk-tab-layouts" aria-controls="ctk-panel-layouts" data-ctk-tab="layouts"><?php esc_html_e( 'Page layouts', 'candar-toolkit' ); ?></a>
		<a href="#tab-reset" class="nav-tab" role="tab" id="ctk-tab-reset" aria-controls="ctk-panel-reset" data-ctk-tab="reset"><?php esc_html_e( 'Reset to defaults', 'candar-toolkit' ); ?></a>
	</nav>

	<div class="ctk-panel" id="ctk-panel-layouts" role="tabpanel" aria-labelledby="ctk-tab-layouts" data-ctk-panel="layouts">
		<div class="ctk-card">
			<h2><?php esc_html_e( 'Page layouts', 'candar-toolkit' ); ?></h2>
			<p class="description ctk-card__desc"><?php esc_html_e( 'Each page can follow one of the theme layouts. "Reset to layout" puts the sections in the layout order, keeps your texts, adds missing sections with their default content and moves extra standard blocks into a content area. The previous version stays in the page revisions.', 'candar-toolkit' ); ?></p>
			<?php if ( ! $args['layouts'] ) : ?>
				<p><?php esc_html_e( 'The theme has no layouts.', 'candar-toolkit' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'candar_toolkit_layouts' ); ?>
					<input type="hidden" name="action" value="candar_toolkit_layouts">
					<table class="widefat striped ctk-layout-table">
						<thead><tr><th><?php esc_html_e( 'Page', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Layout', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Status', 'candar-toolkit' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php
						foreach ( $args['pages'] as $candar_toolkit_p ) :
							$candar_toolkit_l      = LayoutsPage::layout_of( $candar_toolkit_p );
							$candar_toolkit_status = '' !== $candar_toolkit_l[0] ? Layouts::status( PageSections::blocks( $candar_toolkit_p ), Layouts::blocks( $candar_toolkit_l[0] ) ) : 'standard';
							?>
							<tr>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=candar-pages&page_id=' . $candar_toolkit_p->ID ) ); ?>"><?php echo esc_html( '' !== $candar_toolkit_p->post_title ? $candar_toolkit_p->post_title : '#' . $candar_toolkit_p->ID ); ?></a></td>
								<td>
									<label class="screen-reader-text" for="ctk-layout-<?php echo (int) $candar_toolkit_p->ID; ?>"><?php esc_html_e( 'Layout', 'candar-toolkit' ); ?></label>
									<select id="ctk-layout-<?php echo (int) $candar_toolkit_p->ID; ?>" name="layout[<?php echo (int) $candar_toolkit_p->ID; ?>]">
										<option value=""><?php esc_html_e( '- None -', 'candar-toolkit' ); ?></option>
										<?php foreach ( $args['layouts'] as $candar_toolkit_k => $candar_toolkit_layout ) : ?>
											<option value="<?php echo esc_attr( $candar_toolkit_k ); ?>"<?php selected( $candar_toolkit_l[0], $candar_toolkit_k ); ?>><?php echo esc_html( $candar_toolkit_layout['title'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<?php if ( '' !== $candar_toolkit_l[0] && ! $candar_toolkit_l[1] ) : ?>
										<p class="description"><?php esc_html_e( 'Closest layout (not saved yet).', 'candar-toolkit' ); ?></p>
									<?php endif; ?>
								</td>
								<td><span class="ctk-status ctk-status--<?php echo esc_attr( 'match' === $candar_toolkit_status ? 'ok' : 'warn' ); ?>"><?php echo esc_html( $candar_toolkit_labels[ $candar_toolkit_status ] ); ?></span></td>
								<td>
								<?php
								if ( '' !== $candar_toolkit_l[0] && 'match' !== $candar_toolkit_status ) :
									?>
									<button type="submit" class="button" name="reset_page" value="<?php echo (int) $candar_toolkit_p->ID; ?>"><?php esc_html_e( 'Reset to layout', 'candar-toolkit' ); ?></button><?php endif; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save layouts', 'candar-toolkit' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<div class="ctk-panel" id="ctk-panel-reset" role="tabpanel" aria-labelledby="ctk-tab-reset" data-ctk-panel="reset">
		<div class="ctk-card">
			<h2><?php esc_html_e( 'Reset to defaults', 'candar-toolkit' ); ?></h2>
			<p class="description ctk-card__desc"><?php esc_html_e( 'The chosen screens go back to the theme defaults. A backup is kept, so the last reset can be undone once. Pages are reset in the Page layouts tab.', 'candar-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ctk-reset-form">
				<?php wp_nonce_field( 'candar_toolkit_reset' ); ?>
				<input type="hidden" name="action" value="candar_toolkit_reset">
				<ul class="ctk-choice">
					<?php foreach ( $args['screens'] as $candar_toolkit_id => $candar_toolkit_s ) : ?>
						<li><label><input type="checkbox" name="screens[]" value="<?php echo esc_attr( $candar_toolkit_id ); ?>"> <?php echo esc_html( $candar_toolkit_s['title'] ); ?></label></li>
					<?php endforeach; ?>
				</ul>
				<?php submit_button( __( 'Reset the chosen screens', 'candar-toolkit' ), 'secondary' ); ?>
			</form>
			<?php if ( $args['backup'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'candar_toolkit_undo' ); ?>
					<input type="hidden" name="action" value="candar_toolkit_undo">
					<p>
						<?php
						/* translators: %s: date and time. */
						echo esc_html( sprintf( __( 'Last reset: %s', 'candar-toolkit' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $args['backup']['time'] ) ) );
						?>
						<button type="submit" class="button"><?php esc_html_e( 'Undo the last reset', 'candar-toolkit' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>
