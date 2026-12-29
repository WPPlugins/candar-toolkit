<?php
/**
 * Shared sections: senkronize desenler ve kullanıldıkları yerler.
 *
 * @package Candar\Toolkit
 *
 * @var array $args patterns, usage.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title"><span class="ctk-title__text"><?php esc_html_e( 'Shared sections', 'candar-toolkit' ); ?></span>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=wp_block' ) ); ?>"><?php esc_html_e( 'Add shared section', 'candar-toolkit' ); ?></a>
	</h1>
	<hr class="wp-header-end">
	<p class="ctk-intro"><?php esc_html_e( 'A shared section (synced pattern) is used on several pages; when you change it in one place, it changes everywhere.', 'candar-toolkit' ); ?></p>
	<table class="widefat striped ctk-layout-table">
		<thead><tr><th><?php esc_html_e( 'Shared section', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Used on', 'candar-toolkit' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $args['patterns'] ) : ?>
			<tr><td colspan="2"><?php esc_html_e( 'No shared sections yet.', 'candar-toolkit' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $args['patterns'] as $candar_toolkit_p ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( (string) get_edit_post_link( $candar_toolkit_p->ID ) ); ?>"><?php echo esc_html( '' !== $candar_toolkit_p->post_title ? $candar_toolkit_p->post_title : '#' . $candar_toolkit_p->ID ); ?></a></td>
				<td>
					<?php
					$candar_toolkit_used = isset( $args['usage'][ $candar_toolkit_p->ID ] ) ? $args['usage'][ $candar_toolkit_p->ID ] : array();
					if ( ! $candar_toolkit_used ) {
						esc_html_e( 'Not used', 'candar-toolkit' );
					}
					foreach ( $candar_toolkit_used as $candar_toolkit_i => $candar_toolkit_u ) {
						echo $candar_toolkit_i ? ', ' : '';
						echo '<a href="' . esc_url( (string) get_edit_post_link( $candar_toolkit_u->ID ) ) . '">' . esc_html( '' !== $candar_toolkit_u->post_title ? $candar_toolkit_u->post_title : '#' . $candar_toolkit_u->ID ) . '</a>';
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
