<?php
/**
 * Sayfa bölümleri ekranı: sayfanın blokları tek liste (tür, özet, Göster, kopyala, sil, sürükle-bırak, satır içi alanlar).
 *
 * @package Candar\Toolkit
 *
 * @var array $args title, screen, post, picker, missing, intro, guide.
 */

use Candar\Toolkit\Admin\FieldRenderer;
use Candar\Toolkit\Admin\PageSections;
use Candar\Toolkit\Blocks\Registry;

defined( 'ABSPATH' ) || exit;

$candar_toolkit_post = $args['post'];
$candar_toolkit_def  = \Candar\Toolkit\Core\Definition::get();

/**
 * Tek satır.
 *
 * @param string $name  Form adı (ctk_rows[i]).
 * @param array  $block Blok.
 * @param string $ref   Özgün sıra ('' = yeni).
 * @param bool   $open  Açık gelsin mi.
 */
$candar_toolkit_row = static function ( string $name, array $block, string $ref, bool $open ) {
	$def    = Registry::get( (string) $block['blockName'] );
	$desc   = PageSections::describe( $block );
	$hidden = ! empty( $block['attrs']['hidden'] );
	$fields = $def ? $def['fields'] : array();
	$cls    = 'ctk-row ctk-section' . ( $fields && ! $open ? ' is-closed' : '' ) . ( $hidden ? ' is-hidden' : '' ) . ( $fields ? '' : ' ctk-section--plain' );
	echo '<div class="' . esc_attr( $cls ) . '" data-ctk-kind="' . esc_attr( (string) $block['blockName'] ) . '">';
	echo '<input type="hidden" name="' . esc_attr( $name . '[kind]' ) . '" value="' . esc_attr( (string) $block['blockName'] ) . '">';
	echo '<input type="hidden" class="ctk-section__ref" name="' . esc_attr( $name . '[ref]' ) . '" value="' . esc_attr( $ref ) . '">';
	echo wp_kses( '<div class="ctk-row__head">' . FieldRenderer::handle(), \Candar\Toolkit\Core\Kses::ui() );
	echo '<span class="ctk-section__kind">' . esc_html( $desc[0] ) . '</span>';
	if ( $fields ) {
		echo '<button type="button" class="ctk-row__toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '"><span class="ctk-row__chevron" aria-hidden="true"></span><span class="ctk-row__summary">' . esc_html( $desc[1] ) . '</span></button>';
	} else {
		echo '<span class="ctk-row__summary ctk-row__summary--plain">' . esc_html( $desc[1] ) . '</span>';
	}
	if ( $def ) {
		echo '<input type="hidden" name="' . esc_attr( $name . '[show]' ) . '" value="0"><label class="ctk-section__show"><input type="checkbox" name="' . esc_attr( $name . '[show]' ) . '" value="1"' . checked( ! $hidden, true, false ) . '> ' . esc_html__( 'Show', 'candar-toolkit' ) . '</label>';
	}
	echo wp_kses( FieldRenderer::tools( $def && ! $def['inner'] ) . '</div>', \Candar\Toolkit\Core\Kses::ui() );
	if ( $fields ) {
		$summary = array();
		foreach ( $fields as $k => $f ) {
			if ( 'text' === $f['type'] ) {
				$summary[] = $k;
			}
		}
		FieldRenderer::row_fields( $fields, $name . '[a]', Registry::values( $def, $block['attrs'] ), $summary );
	}
	echo '</div>';
};
?>
<div class="wrap ctk-wrap">
	<h1 class="ctk-title">
		<span class="ctk-title__theme"><?php echo esc_html( $candar_toolkit_def ? $candar_toolkit_def['name'] : '' ); ?></span>
		<span class="ctk-title__text"><?php echo esc_html( $args['title'] ); ?></span>
		<?php if ( $candar_toolkit_post && current_user_can( 'edit_post', $candar_toolkit_post->ID ) ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( get_edit_post_link( $candar_toolkit_post->ID ) ); ?>"><?php esc_html_e( 'Open in the block editor', 'candar-toolkit' ); ?></a>
			<a class="page-title-action" href="<?php echo esc_url( get_permalink( $candar_toolkit_post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'candar-toolkit' ); ?></a>
		<?php endif; ?>
		<?php if ( ! empty( $args['guide'] ) ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=candar-guide#' . $args['guide'] ) ); ?>"><?php esc_html_e( 'Guide', 'candar-toolkit' ); ?></a>
		<?php endif; ?>
	</h1>
	<hr class="wp-header-end">
	<?php if ( ! empty( $args['intro'] ) ) : ?>
		<p class="ctk-intro"><?php echo esc_html( $args['intro'] ); ?></p>
	<?php endif; ?>

	<?php if ( $args['picker'] ) : ?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ctk-page-picker">
			<input type="hidden" name="page" value="candar-pages">
			<label for="ctk-page-id"><?php esc_html_e( 'Page', 'candar-toolkit' ); ?></label>
			<?php
			wp_dropdown_pages(
				array(
					'name'              => 'page_id',
					'id'                => 'ctk-page-id',
					'selected'          => $candar_toolkit_post ? (int) $candar_toolkit_post->ID : 0,
					'show_option_none'  => esc_html__( '- Select -', 'candar-toolkit' ),
					'option_none_value' => 0,
					'post_status'       => array( 'publish', 'private', 'draft' ),
				)
			);
			?>
			<button type="submit" class="button"><?php esc_html_e( 'Open', 'candar-toolkit' ); ?></button>
		</form>
	<?php endif; ?>

	<?php if ( ! $candar_toolkit_post && $args['missing'] ) : ?>
		<div class="ctk-card">
			<p><?php esc_html_e( 'This page does not exist yet.', 'candar-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'candar_toolkit_create_page' ); ?>
				<input type="hidden" name="action" value="candar_toolkit_create_page">
				<input type="hidden" name="screen" value="<?php echo esc_attr( $args['screen'] ); ?>">
				<?php submit_button( __( 'Create page', 'candar-toolkit' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
	<?php elseif ( $candar_toolkit_post ) : ?>
		<?php
		$candar_toolkit_blocks = PageSections::blocks( $candar_toolkit_post );
		$candar_toolkit_kinds  = Registry::all();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ctk-form">
			<?php wp_nonce_field( 'candar_toolkit_page_sections' ); ?>
			<input type="hidden" name="action" value="candar_toolkit_page_sections">
			<input type="hidden" name="page_id" value="<?php echo (int) $candar_toolkit_post->ID; ?>">
			<input type="hidden" name="md5" value="<?php echo esc_attr( md5( $candar_toolkit_post->post_content ) ); ?>">
			<input type="hidden" name="back" value="<?php echo esc_url( admin_url( 'pages' === $args['screen'] ? 'admin.php?page=candar-pages&page_id=' . $candar_toolkit_post->ID : 'admin.php?page=candar-' . $args['screen'] ) ); ?>">
			<div class="ctk-card">
				<h2><?php echo esc_html( get_the_title( $candar_toolkit_post ) ); ?></h2>
				<p class="description ctk-card__desc"><?php esc_html_e( 'The sections of this page, in order. The same sections can be edited in the block editor; both places change the same content. Standard blocks are listed too and can be moved or removed here.', 'candar-toolkit' ); ?></p>
				<div class="ctk-rep ctk-sections ctk-pagesec" data-ctk-name="ctk_rows" data-ctk-max="200">
					<div class="ctk-rep__rows">
						<?php
						foreach ( $candar_toolkit_blocks as $candar_toolkit_i => $candar_toolkit_b ) {
							$candar_toolkit_row( 'ctk_rows[' . $candar_toolkit_i . ']', $candar_toolkit_b, (string) $candar_toolkit_i, false );
						}
						?>
					</div>
					<div class="ctk-sections__templates" hidden>
						<?php foreach ( $candar_toolkit_kinds as $candar_toolkit_k => $candar_toolkit_kd ) : ?>
							<template data-ctk-kind="<?php echo esc_attr( Registry::NS . $candar_toolkit_k ); ?>" data-ctk-ph="__s__">
								<?php $candar_toolkit_row( 'ctk_rows[__s__]', \Candar\Toolkit\Blocks\Layouts::from_spec( array( $candar_toolkit_k ) ), '', true ); ?>
							</template>
						<?php endforeach; ?>
					</div>
					<div class="ctk-sections__add">
						<label class="screen-reader-text" for="ctk-pagesec-kind"><?php esc_html_e( 'Section type', 'candar-toolkit' ); ?></label>
						<select class="ctk-sections__kind" id="ctk-pagesec-kind">
							<?php foreach ( $candar_toolkit_kinds as $candar_toolkit_k => $candar_toolkit_kd ) : ?>
								<option value="<?php echo esc_attr( Registry::NS . $candar_toolkit_k ); ?>"><?php echo esc_html( $candar_toolkit_kd['title'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button ctk-sections__add-button">+ <?php esc_html_e( 'Add section', 'candar-toolkit' ); ?></button>
					</div>
				</div>
			</div>
			<input type="hidden" name="ctk_complete" value="1">
			<?php submit_button( __( 'Save changes', 'candar-toolkit' ) ); ?>
		</form>
	<?php else : ?>
		<div class="ctk-card"><p><?php esc_html_e( 'Choose a page to edit its sections.', 'candar-toolkit' ); ?></p></div>
	<?php endif; ?>
</div>
