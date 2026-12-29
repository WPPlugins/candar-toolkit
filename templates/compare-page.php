<?php
/**
 * Karşılaştırma tablosunun sade yedeği (tema candar/templates/compare-page.php ile ezer). API §8.5.
 *
 * @package Candar\Toolkit
 *
 * @var array $args products (WC_Product[]), table, ids, group (WP_Term|null), max.
 */

defined( 'ABSPATH' ) || exit;

$candar_toolkit_products = isset( $args['products'] ) ? (array) $args['products'] : array();
$candar_toolkit_table    = isset( $args['table'] ) ? (array) $args['table'] : array();
$candar_toolkit_ids      = isset( $args['ids'] ) ? array_map( 'intval', (array) $args['ids'] ) : array();
?>
<div class="ctk-compare">
	<?php if ( ! $candar_toolkit_products ) : ?>
		<p class="ctk-compare__empty"><?php esc_html_e( 'No products to compare yet. Use the Compare button on product cards.', 'candar-toolkit' ); ?></p>
	<?php else : ?>
		<p class="ctk-compare__actions"><a href="<?php echo esc_url( candar_toolkit_compare_url() ); ?>" data-ctk-compare-clear><?php esc_html_e( 'Clear the list', 'candar-toolkit' ); ?></a></p>
		<div class="ctk-compare__wrap" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Compare', 'candar-toolkit' ); ?>">
			<table class="ctk-compare__table">
				<thead>
					<tr>
						<td></td>
						<?php foreach ( $candar_toolkit_products as $candar_toolkit_p ) : ?>
							<th scope="col">
								<a href="<?php echo esc_url( $candar_toolkit_p->get_permalink() ); ?>"><?php echo esc_html( $candar_toolkit_p->get_name() ); ?></a>
								<a class="ctk-compare__remove" href="<?php echo esc_url( candar_toolkit_compare_url( array_diff( $candar_toolkit_ids, array( $candar_toolkit_p->get_id() ) ) ) ); ?>" data-ctk-compare-remove="<?php echo (int) $candar_toolkit_p->get_id(); ?>">
									<?php
									/* translators: %s: product name. */
									echo esc_html( sprintf( __( 'Remove %s', 'candar-toolkit' ), $candar_toolkit_p->get_name() ) );
									?>
								</a>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $candar_toolkit_table as $candar_toolkit_group ) : ?>
						<?php if ( '' !== $candar_toolkit_group['group'] ) : ?>
							<tr class="ctk-compare__group"><th colspan="<?php echo (int) ( 1 + count( $candar_toolkit_products ) ); ?>" scope="colgroup"><?php echo esc_html( $candar_toolkit_group['group'] ); ?></th></tr>
						<?php endif; ?>
						<?php foreach ( $candar_toolkit_group['rows'] as $candar_toolkit_row ) : ?>
							<tr<?php echo $candar_toolkit_row['same'] ? ' class="is-same"' : ''; ?>>
								<th scope="row"><?php echo esc_html( $candar_toolkit_row['label'] ); ?></th>
								<?php foreach ( $candar_toolkit_row['values'] as $candar_toolkit_value ) : ?>
									<td><?php echo '' !== $candar_toolkit_value ? esc_html( $candar_toolkit_value ) : '-'; ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
