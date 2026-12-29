<?php
/**
 * Toolkit yedeği: Künye tablosu (tema candar/templates/blocks/imprint-table.php ile ezer; API §10.1, §19.5).
 *
 * @package Candar\Toolkit
 *
 * @var array $args attributes, rows (key, label, value, type).
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $args['rows'] ) ) {
	if ( ! empty( $args['preview'] ) ) {
		echo '<p class="ctk-preview__empty">' . esc_html__( 'Fill in Candar > Company details to show the imprint table.', 'candar-toolkit' ) . '</p>';
	}
	return;
}
?>
<div class="ctk-table-wrap">
	<table class="ctk-table ctk-imprint">
		<tbody>
			<?php foreach ( $args['rows'] as $candar_toolkit_row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $candar_toolkit_row['label'] ); ?></th>
					<td>
						<?php if ( 'email' === $candar_toolkit_row['type'] ) : ?>
							<a href="<?php echo esc_url( 'mailto:' . antispambot( $candar_toolkit_row['value'] ) ); ?>"><?php echo esc_html( antispambot( $candar_toolkit_row['value'] ) ); ?></a>
						<?php elseif ( 'url' === $candar_toolkit_row['type'] ) : ?>
							<a href="<?php echo esc_url( $candar_toolkit_row['value'] ); ?>" rel="noopener"><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( $candar_toolkit_row['value'] ) ) ); ?></a>
						<?php elseif ( 'phone' === $candar_toolkit_row['type'] ) : ?>
							<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $candar_toolkit_row['value'] ) ); ?>"><?php echo esc_html( $candar_toolkit_row['value'] ); ?></a>
						<?php else : ?>
							<?php echo nl2br( esc_html( $candar_toolkit_row['value'] ) ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
