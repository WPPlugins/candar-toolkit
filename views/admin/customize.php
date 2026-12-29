<?php
/**
 * Candar > Özelleştir: Görünüm > Özelleştir bölümlerine bağlantılar.
 *
 * @package Candar\Toolkit
 *
 * @var array $args cards, theme.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title">
		<span class="ctk-title__theme"><?php echo esc_html( $args['theme'] ); ?></span>
		<span class="ctk-title__text"><?php esc_html_e( 'Customize', 'candar-toolkit' ); ?></span>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Open Customize', 'candar-toolkit' ); ?></a>
	</h1>
	<hr class="wp-header-end">
	<p class="ctk-intro"><?php esc_html_e( 'Logo, colors, fonts and layout are set in Appearance > Customize, where you see the changes live before publishing them. Click a section to open it there.', 'candar-toolkit' ); ?></p>
	<div class="ctk-customize">
		<?php foreach ( $args['cards'] as $candar_toolkit_card ) : ?>
			<section class="ctk-card ctk-customize__card">
				<h2><a href="<?php echo esc_url( $candar_toolkit_card['url'] ); ?>"><?php echo esc_html( $candar_toolkit_card['title'] ); ?></a></h2>
				<?php if ( '' !== $candar_toolkit_card['description'] ) : ?>
					<p class="description"><?php echo esc_html( wp_trim_words( $candar_toolkit_card['description'], 24 ) ); ?></p>
				<?php endif; ?>
				<?php if ( $candar_toolkit_card['links'] ) : ?>
					<ul>
						<?php foreach ( $candar_toolkit_card['links'] as $candar_toolkit_link ) : ?>
							<li><a href="<?php echo esc_url( $candar_toolkit_link['url'] ); ?>"><?php echo esc_html( $candar_toolkit_link['title'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
</div>
