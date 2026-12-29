<?php
/**
 * Toolkit yedeği: İçerik alanı bloğu (tema candar/templates/blocks/content.php ile ezer).
 *
 * @package Candar\Toolkit
 *
 * @var array $args attributes, content, preview.
 */

defined( 'ABSPATH' ) || exit;

$candar_toolkit_style = 'card' === $args['attributes']['style'] ? 'card' : 'plain';
?>
<div class="ctk-content ctk-content--<?php echo esc_attr( $candar_toolkit_style ); ?><?php echo $args['attributes']['tight'] ? ' ctk-content--tight' : ''; ?>">
	<?php echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iç blokların çıktısı (WordPress çizer). ?>
</div>
