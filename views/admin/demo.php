<?php
/**
 * Görünüm > Candar Demo Import.
 *
 * @package Candar\Toolkit
 *
 * @var array $args theme_id, theme, manifest, demo, language, problems, state, job, has_any, non_empty, dev.
 */

use Candar\Toolkit\Content\PostTypes;
use Candar\Toolkit\Demo\Importer;
use Candar\Toolkit\Demo\Source;

defined( 'ABSPATH' ) || exit;

$candar_toolkit_demo  = $args['demo'];
$candar_toolkit_state = $args['state'];
$candar_toolkit_job   = $args['job'];
$candar_toolkit_kinds = array(
	'media'        => __( 'Images', 'candar-toolkit' ),
	'term'         => __( 'Categories, tags and attribute values', 'candar-toolkit' ),
	'attribute'    => __( 'Product attributes', 'candar-toolkit' ),
	'page'         => __( 'Pages', 'candar-toolkit' ),
	'post'         => __( 'Blog posts', 'candar-toolkit' ),
	'product'      => __( 'Products', 'candar-toolkit' ),
	'product_cat'  => __( 'Product categories', 'candar-toolkit' ),
	'product_data' => __( 'Product details', 'candar-toolkit' ),
	'pattern'      => __( 'Shared sections', 'candar-toolkit' ),
	'menu'         => __( 'Menus', 'candar-toolkit' ),
	'block'        => __( 'Blocks', 'candar-toolkit' ),
	'appearance'   => __( 'Appearance settings', 'candar-toolkit' ),
	'legal_page'   => __( 'Legal pages', 'candar-toolkit' ),
	'form'         => __( 'Forms', 'candar-toolkit' ),
);
foreach ( PostTypes::all() as $candar_toolkit_k => $candar_toolkit_ct ) {
	$candar_toolkit_kinds[ $candar_toolkit_k ] = (string) $candar_toolkit_ct['plural'];
}
$candar_toolkit_size = static function ( $bytes ) {
	return size_format( (int) $bytes, 1 );
};
?>
<div class="wrap ctk-wrap ctk-demo">
	<h1 class="ctk-title"><span class="ctk-title__theme"><?php echo esc_html( $args['theme'] ); ?></span> <span class="ctk-title__text"><?php esc_html_e( 'Demo content', 'candar-toolkit' ); ?></span></h1>
	<hr class="wp-header-end">

	<?php if ( '' !== $args['dev'] ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s: address of the development demo source. */
			echo esc_html( sprintf( __( 'Development source (CANDAR_TOOLKIT_DEMO_SOURCE): %s', 'candar-toolkit' ), $args['dev'] ) );
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( '' === $args['theme_id'] ) : ?>
		<p class="ctk-intro"><?php esc_html_e( 'The active theme has no Candar demo content. Demo content is available for Candar themes such as Candar Store Pyramid.', 'candar-toolkit' ); ?></p>
		</div>
		<?php
		return;
	endif;
	?>

	<p class="ctk-intro"><?php esc_html_e( 'Fill an empty site with the theme\'s sample pages, products, menus and settings to see how everything fits together, then replace them with your own content. Everything the demo adds is marked and can be removed with one click.', 'candar-toolkit' ); ?></p>

	<noscript><div class="notice notice-warning inline"><p><?php esc_html_e( 'Importing runs in steps and needs JavaScript. Removing works without it.', 'candar-toolkit' ); ?></p></div></noscript>

	<div class="ctk-demo-progress" data-ctk-demo-progress hidden>
		<div class="ctk-card">
			<p class="ctk-demo-progress__label" data-ctk-demo-label aria-live="polite"></p>
			<div class="ctk-demo-progress__track" data-ctk-demo-track>
				<progress class="ctk-demo-progress__bar" max="100" value="0" data-ctk-demo-bar></progress>
			</div>
			<p class="ctk-demo-progress__error" data-ctk-demo-error hidden></p>
			<p class="ctk-demo-progress__actions">
				<button type="button" class="button button-primary" data-ctk-demo-continue hidden><?php esc_html_e( 'Continue', 'candar-toolkit' ); ?></button>
				<a class="button" href="<?php echo esc_url( \Candar\Toolkit\Demo\Demo::url() ); ?>" data-ctk-demo-reload hidden><?php esc_html_e( 'Show the result', 'candar-toolkit' ); ?></a>
			</p>
		</div>
	</div>

	<?php if ( $candar_toolkit_job ) : ?>
		<div class="ctk-card ctk-demo-job" data-ctk-demo-panel>
			<h2><?php esc_html_e( 'An import did not finish', 'candar-toolkit' ); ?></h2>
			<p>
				<?php
				/* translators: %s: step name. */
				echo esc_html( sprintf( __( 'It stopped at step "%s". Continue where it stopped, or stop it and remove what was added.', 'candar-toolkit' ), Importer::STEPS[ min( (int) $candar_toolkit_job['step'], count( Importer::STEPS ) - 1 ) ] ) );
				?>
			</p>
			<?php if ( ! empty( $candar_toolkit_job['failed'] ) ) : ?>
				<p class="ctk-demo-error"><?php echo esc_html( $candar_toolkit_job['failed'] ); ?></p>
			<?php endif; ?>
			<p>
				<button type="button" class="button button-primary" data-ctk-demo-resume><?php esc_html_e( 'Continue the import', 'candar-toolkit' ); ?></button>
				<button type="button" class="button" data-ctk-demo-cancel><?php esc_html_e( 'Stop the import', 'candar-toolkit' ); ?></button>
			</p>
		</div>
	<?php elseif ( $candar_toolkit_state ) : ?>
		<?php $candar_toolkit_report = $candar_toolkit_state['report']; ?>
		<div class="ctk-card ctk-demo-done" data-ctk-demo-panel>
			<h2><?php echo esc_html( ! empty( $candar_toolkit_state['partial'] ) ? __( 'Part of the demo content is on your site', 'candar-toolkit' ) : __( 'Demo content is imported', 'candar-toolkit' ) ); ?></h2>
			<p>
				<?php
				/* translators: 1: demo id and version, 2: language code, 3: date. */
				echo esc_html( sprintf( __( 'Demo %1$s (%2$s), %3$s.', 'candar-toolkit' ), $candar_toolkit_state['tag'], $candar_toolkit_state['language'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $candar_toolkit_report['time'] ) ) );
				?>
			</p>
			<?php if ( ! empty( $candar_toolkit_report['counts'] ) ) : ?>
				<table class="widefat striped ctk-demo-report">
					<thead><tr><th><?php esc_html_e( 'Item', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Created', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Already on the site', 'candar-toolkit' ); ?></th><th><?php esc_html_e( 'Skipped', 'candar-toolkit' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $candar_toolkit_report['counts'] as $candar_toolkit_k => $candar_toolkit_c ) : ?>
						<tr>
							<td><?php echo esc_html( isset( $candar_toolkit_kinds[ $candar_toolkit_k ] ) ? $candar_toolkit_kinds[ $candar_toolkit_k ] : $candar_toolkit_k ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $candar_toolkit_c['created'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $candar_toolkit_c['reused'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $candar_toolkit_c['skipped'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php if ( ! empty( $candar_toolkit_report['warnings'] ) ) : ?>
				<details class="ctk-demo-warnings">
					<summary>
						<?php
						/* translators: %d: number of warnings. */
						echo esc_html( sprintf( _n( '%d warning', '%d warnings', count( $candar_toolkit_report['warnings'] ), 'candar-toolkit' ), count( $candar_toolkit_report['warnings'] ) ) );
						?>
					</summary>
					<ul>
						<?php foreach ( $candar_toolkit_report['warnings'] as $candar_toolkit_w ) : ?>
							<li><?php echo esc_html( $candar_toolkit_w ); ?></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
			<p class="ctk-demo-actions">
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View the site', 'candar-toolkit' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $args['has_any'] && ! $candar_toolkit_job ) : ?>
		<div class="ctk-card ctk-demo-remove" data-ctk-demo-panel>
			<h2><?php esc_html_e( 'Remove demo content', 'candar-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'Deletes only the items the demo added (pages, products, posts, images, categories, menus) and restores the settings the demo changed. Items that were already on your site and everything you added yourself stay. Demo items you edited are deleted too.', 'candar-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ctk-demo-remove-form>
				<?php wp_nonce_field( 'candar_toolkit_demo_remove' ); ?>
				<input type="hidden" name="action" value="candar_toolkit_demo_remove">
				<button type="submit" class="button button-secondary ctk-button-danger" data-ctk-demo-remove><?php esc_html_e( 'Remove demo content', 'candar-toolkit' ); ?></button>
				<?php if ( $candar_toolkit_demo && ! $args['problems'] ) : ?>
					<button type="button" class="button" data-ctk-demo-reimport><?php esc_html_e( 'Remove and import again', 'candar-toolkit' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
	<?php endif; ?>

	<?php if ( ! $candar_toolkit_state && ! $candar_toolkit_job ) : ?>
		<?php if ( null === $args['manifest'] || is_wp_error( $args['manifest'] ) ) : ?>
			<div class="ctk-card ctk-demo-consent" data-ctk-demo-panel>
				<h2><?php esc_html_e( 'Get the demo from candarteknoloji.com', 'candar-toolkit' ); ?></h2>
				<?php if ( is_wp_error( $args['manifest'] ) ) : ?>
					<p class="ctk-demo-error"><?php echo esc_html( $args['manifest']->get_error_message() ); ?></p>
				<?php endif; ?>
				<p><?php esc_html_e( 'When you click the button, this site\'s server downloads the demo list, its preview image and later the demo files from candarteknoloji.com. Your browser does not connect to candarteknoloji.com. The requests send only the theme name, the theme version and the Candar Toolkit version; no site address or personal data. As with any download, candarteknoloji.com sees the IP address of this site\'s server. Nothing is downloaded until you click the button.', 'candar-toolkit' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'candar_toolkit_demo_check' ); ?>
					<input type="hidden" name="action" value="candar_toolkit_demo_check">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Show the available demo', 'candar-toolkit' ); ?></button>
				</form>
			</div>
		<?php elseif ( ! $candar_toolkit_demo ) : ?>
			<div class="ctk-card" data-ctk-demo-panel><p><?php esc_html_e( 'There is no demo for this theme version yet. Update the theme and Candar Toolkit, then try again.', 'candar-toolkit' ); ?></p></div>
		<?php else : ?>
			<div class="ctk-card ctk-demo-card" data-ctk-demo-panel>
				<div class="ctk-demo-card__grid">
					<?php if ( Source::valid_preview( $candar_toolkit_demo['preview'] ) ) : ?>
						<img class="ctk-demo-card__preview" src="<?php echo esc_attr( $candar_toolkit_demo['preview'] ); ?>" width="600" height="450" alt="<?php esc_attr_e( 'Demo preview', 'candar-toolkit' ); ?>" loading="lazy">
					<?php endif; ?>
					<div class="ctk-demo-card__body">
						<h2><?php echo esc_html( Source::text( $candar_toolkit_demo, $args['language'], 'title' ) ); ?> <span class="ctk-demo-card__ver"><?php echo esc_html( $candar_toolkit_demo['version'] ); ?></span></h2>
						<p><?php echo esc_html( Source::text( $candar_toolkit_demo, $args['language'], 'description' ) ); ?></p>
						<ul class="ctk-demo-card__list">
							<?php foreach ( $candar_toolkit_demo['counts'] as $candar_toolkit_k => $candar_toolkit_n ) : ?>
								<li><?php echo esc_html( ( isset( $candar_toolkit_kinds[ $candar_toolkit_k ] ) ? $candar_toolkit_kinds[ $candar_toolkit_k ] : $candar_toolkit_k ) . ': ' . number_format_i18n( $candar_toolkit_n ) ); ?></li>
							<?php endforeach; ?>
							<?php if ( $candar_toolkit_demo['media']['count'] ) : ?>
								<li>
									<?php
									/* translators: 1: number of images, 2: download size. */
									echo esc_html( sprintf( __( 'Images: %1$s (%2$s)', 'candar-toolkit' ), number_format_i18n( $candar_toolkit_demo['media']['count'] ), $candar_toolkit_size( $candar_toolkit_demo['media']['bytes'] ) ) );
									?>
								</li>
							<?php endif; ?>
							<li>
								<?php
								/* translators: %s: language code such as tr_TR. */
								echo esc_html( sprintf( __( 'Language: %s', 'candar-toolkit' ), $args['language'] ) );
								?>
							</li>
						</ul>
						<?php if ( $args['problems'] ) : ?>
							<div class="notice notice-error inline"><p><strong><?php esc_html_e( 'Needed before importing:', 'candar-toolkit' ); ?></strong> <?php echo esc_html( implode( ', ', $args['problems'] ) ); ?></p></div>
						<?php endif; ?>
						<?php
						$candar_toolkit_missing = array();
						foreach ( $candar_toolkit_demo['recommends'] as $candar_toolkit_slug ) {
							if ( ! Source::plugin_active( $candar_toolkit_slug ) ) {
								$candar_toolkit_missing[] = Source::plugin_name( $candar_toolkit_slug );
							}
						}
						?>
						<?php if ( $candar_toolkit_missing ) : ?>
							<p class="description">
								<?php
								/* translators: %s: plugin names. */
								echo esc_html( sprintf( __( 'Recommended: %s. Without a form plugin the contact section has no form; you can add one later.', 'candar-toolkit' ), implode( ', ', $candar_toolkit_missing ) ) );
								?>
							</p>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Colours, fonts and the logo are not changed (Appearance > Customize).', 'candar-toolkit' ); ?></p>
						<?php if ( $args['non_empty'] ) : ?>
							<div class="notice notice-warning inline ctk-demo-nonempty">
								<p><?php esc_html_e( 'Your site already has pages or products. The demo adds its own next to them and may change the home page, the menu and theme settings (they are restored when you remove the demo).', 'candar-toolkit' ); ?></p>
								<p><label><input type="checkbox" data-ctk-demo-confirm value="1"> <?php esc_html_e( 'I understand; add the demo content to this site.', 'candar-toolkit' ); ?></label></p>
							</div>
						<?php endif; ?>
						<p class="ctk-demo-actions">
							<button type="button" class="button button-primary button-hero" data-ctk-demo-import<?php disabled( (bool) $args['problems'] ); ?> data-ctk-demo-needs-confirm="<?php echo $args['non_empty'] ? '1' : '0'; ?>"><?php esc_html_e( 'Import demo content', 'candar-toolkit' ); ?></button>
						</p>
					</div>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
