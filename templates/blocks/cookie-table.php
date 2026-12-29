<?php
/**
 * Toolkit yedeği: Çerez tablosu (tema candar/templates/blocks/cookie-table.php ile ezer; API §10.1, §19.5).
 *
 * @package Candar\Toolkit
 *
 * @var array $args attributes, rows (name, provider, purpose, duration, type), mode, button, button_attrs.
 */

defined( 'ABSPATH' ) || exit;

$candar_toolkit_types = array(
	'necessary' => __( 'Necessary', 'candar-toolkit' ),
	'analytics' => __( 'Analytics', 'candar-toolkit' ),
);
?>
<div class="ctk-cookie-table" id="cookie-settings">
	<div class="ctk-table-wrap">
		<table class="ctk-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Cookie', 'candar-toolkit' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Provider', 'candar-toolkit' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Purpose', 'candar-toolkit' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Duration', 'candar-toolkit' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'candar-toolkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $args['rows'] as $candar_toolkit_row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $candar_toolkit_row['name'] ); ?></code></td>
						<td><?php echo esc_html( $candar_toolkit_row['provider'] ); ?></td>
						<td><?php echo esc_html( $candar_toolkit_row['purpose'] ); ?></td>
						<td><?php echo esc_html( $candar_toolkit_row['duration'] ); ?></td>
						<td><?php echo esc_html( $candar_toolkit_types[ $candar_toolkit_row['type'] ] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php if ( '' !== $args['button'] ) : ?>
		<p><a class="ctk-cookie-table__button" href="#cookie-settings"<?php echo '' !== $args['button_attrs'] ? ' data-ctk-cookie-open' : ''; ?>><?php echo esc_html( $args['button'] ); ?></a></p>
	<?php endif; ?>
</div>
