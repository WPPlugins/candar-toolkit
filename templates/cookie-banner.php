<?php
/**
 * Toolkit yedeği: çerez bandı ve tercih penceresi (tema candar/templates/cookie-banner.php ile ezer; API §10.1, §11.3).
 *
 * @package Candar\Toolkit
 *
 * @var array $args analytics, texts, policy_url.
 */

defined( 'ABSPATH' ) || exit;

$candar_toolkit_t = $args['texts'];
?>
<div class="ctk-cookie" data-ctk-cookie-banner role="region" aria-label="<?php echo esc_attr( $candar_toolkit_t['title'] ); ?>" hidden>
	<div class="ctk-cookie__body">
		<p class="ctk-cookie__title"><?php echo esc_html( $candar_toolkit_t['title'] ); ?></p>
		<p class="ctk-cookie__text">
			<?php echo esc_html( $candar_toolkit_t['text'] ); ?>
			<?php if ( '' !== $args['policy_url'] ) : ?>
				<a href="<?php echo esc_url( $args['policy_url'] ); ?>"><?php echo esc_html( $candar_toolkit_t['policy'] ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<div class="ctk-cookie__actions">
		<?php if ( $args['analytics'] ) : ?>
			<button type="button" class="ctk-cookie__btn" data-ctk-cookie-prefs><?php echo esc_html( $candar_toolkit_t['prefs'] ); ?></button>
			<button type="button" class="ctk-cookie__btn" data-ctk-cookie-reject><?php echo esc_html( $candar_toolkit_t['reject'] ); ?></button>
			<button type="button" class="ctk-cookie__btn ctk-cookie__btn--primary" data-ctk-cookie-accept><?php echo esc_html( $candar_toolkit_t['accept'] ); ?></button>
		<?php else : ?>
			<button type="button" class="ctk-cookie__btn ctk-cookie__btn--primary" data-ctk-cookie-ok><?php echo esc_html( $candar_toolkit_t['ok'] ); ?></button>
		<?php endif; ?>
	</div>
</div>
<dialog class="ctk-cookie-dialog" data-ctk-cookie-dialog aria-labelledby="ctk-cookie-dialog-title">
	<form method="dialog" class="ctk-cookie-dialog__inner">
		<p class="ctk-cookie__title" id="ctk-cookie-dialog-title"><?php echo esc_html( $candar_toolkit_t['title'] ); ?></p>
		<label class="ctk-cookie-dialog__row">
			<input type="checkbox" checked disabled>
			<span><strong><?php echo esc_html( $candar_toolkit_t['necessary'] ); ?></strong><br><?php echo esc_html( $candar_toolkit_t['necessary_desc'] ); ?></span>
		</label>
		<?php if ( $args['analytics'] ) : ?>
			<label class="ctk-cookie-dialog__row">
				<input type="checkbox" data-ctk-cookie-analytics>
				<span><strong><?php echo esc_html( $candar_toolkit_t['analytics'] ); ?></strong><br><?php echo esc_html( $candar_toolkit_t['analytics_desc'] ); ?></span>
			</label>
		<?php endif; ?>
		<div class="ctk-cookie__actions">
			<button type="button" class="ctk-cookie__btn" data-ctk-cookie-close><?php echo esc_html( $candar_toolkit_t['close'] ); ?></button>
			<button type="button" class="ctk-cookie__btn ctk-cookie__btn--primary" data-ctk-cookie-save><?php echo esc_html( $candar_toolkit_t['save'] ); ?></button>
		</div>
	</form>
</dialog>
