<?php
/**
 * Candar > Kılavuz.
 *
 * @package Candar\Toolkit
 *
 * @var array $args groups, titles, theme.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title">
		<span class="ctk-title__theme"><?php echo esc_html( $args['theme'] ); ?></span>
		<span class="ctk-title__text"><?php esc_html_e( 'Guide', 'candar-toolkit' ); ?></span>
	</h1>
	<hr class="wp-header-end">
	<p class="ctk-intro"><?php esc_html_e( 'How the theme and Candar Toolkit are set up, screen by screen. Each part links to the screen it describes.', 'candar-toolkit' ); ?></p>
	<nav class="ctk-card ctk-guide__toc" aria-label="<?php esc_attr_e( 'Contents', 'candar-toolkit' ); ?>">
		<?php foreach ( $args['groups'] as $candar_toolkit_group => $candar_toolkit_items ) : ?>
			<div>
				<h2><?php echo esc_html( $args['titles'][ $candar_toolkit_group ] ); ?></h2>
				<ul>
					<?php foreach ( $candar_toolkit_items as $candar_toolkit_item ) : ?>
						<li><a href="#<?php echo esc_attr( $candar_toolkit_item['id'] ); ?>"><?php echo esc_html( $candar_toolkit_item['title'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</nav>
	<?php foreach ( $args['groups'] as $candar_toolkit_group => $candar_toolkit_items ) : ?>
		<h2 class="ctk-guide__group"><?php echo esc_html( $args['titles'][ $candar_toolkit_group ] ); ?></h2>
		<?php foreach ( $candar_toolkit_items as $candar_toolkit_item ) : ?>
			<section class="ctk-card ctk-guide__item" id="<?php echo esc_attr( $candar_toolkit_item['id'] ); ?>">
				<h3><?php echo esc_html( $candar_toolkit_item['title'] ); ?></h3>
				<?php if ( '' !== $candar_toolkit_item['summary'] ) : ?>
					<p><?php echo esc_html( $candar_toolkit_item['summary'] ); ?></p>
				<?php endif; ?>
				<?php echo wp_kses_post( $candar_toolkit_item['body'] ); ?>
				<?php if ( '' !== $candar_toolkit_item['url'] ) : ?>
					<p><a class="button" href="<?php echo esc_url( $candar_toolkit_item['url'] ); ?>"><?php esc_html_e( 'Go to screen', 'candar-toolkit' ); ?></a></p>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	<?php endforeach; ?>
</div>
