<?php
/**
 * Alan çizimi (ayar ekranları, ürün / içerik kutuları; blok düzenleyici kendi JS'ini kullanır).
 * Düzen standart §3.3-§3.5: tablosuz satır, açıklama alanın altında, tekrarlayıcı 12 sütunlu ızgara, JS yoksa düz form.
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Admin;

use Candar\Toolkit\Core\Fields;
use Candar\Toolkit\Core\Icons;
use Candar\Toolkit\Core\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Alan çizici (durumsuz).
 */
final class FieldRenderer {

	/** Tam genişlik (etiket üstte) çizilen türler. */
	const WIDE = array( 'repeater', 'sections', 'list', 'note' );

	/** Satır içi varsayılan genişlikler (12 sütun). */
	const WIDTHS = array(
		'textarea' => 12,
		'image'    => 3,
		'file'     => 4,
		'color'    => 2,
		'checkbox' => 3,
		'number'   => 2,
		'icon'     => 3,
	);

	/**
	 * Etiket + alan satırı.
	 *
	 * @param string $key   Alan anahtarı.
	 * @param array  $field Alan.
	 * @param string $name  Form adı (ctk[key]).
	 * @param mixed  $value Değer.
	 */
	public static function row( string $key, array $field, string $name, $value ): void {
		$id   = 'ctk-' . str_replace( '_', '-', $key );
		$wide = in_array( $field['type'], self::WIDE, true ) || ! empty( $field['wide'] );
		$cls  = 'ctk-field ctk-field--' . $field['type'] . ( $wide ? ' ctk-field--wide' : '' );
		echo wp_kses( '<div class="' . esc_attr( $cls ) . '" data-ctk-key="' . esc_attr( $key ) . '"' . self::condition_attr( isset( $field['show_if'] ) ? $field['show_if'] : null ) . '>', \Candar\Toolkit\Core\Kses::ui() );
		if ( 'note' !== $field['type'] ) {
			echo '<input type="hidden" name="ctk_present[]" value="' . esc_attr( $key ) . '">';
		}
		echo '<div class="ctk-field__label' . ( ! empty( $field['label_hidden'] ) ? ' screen-reader-text' : '' ) . '">';
		if ( 'note' === $field['type'] ) {
			echo '<span>' . esc_html( $field['label'] ) . '</span>';
		} elseif ( in_array( $field['type'], array( 'repeater', 'sections', 'list', 'image', 'file', 'radio', 'checkbox' ), true ) || ( 'select' === $field['type'] && ! empty( $field['multiple'] ) ) ) {
			echo '<span id="' . esc_attr( $id ) . '-label">' . esc_html( $field['label'] ) . '</span>';
		} else {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		}
		echo '</div><div class="ctk-field__control">';
		self::control( $field, $name, $value, $id );
		if ( '' !== $field['desc'] && 'note' !== $field['type'] ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Koşul özniteliği (JS görünürlüğü).
	 *
	 * @param array|null $cond Koşul.
	 */
	public static function condition_attr( ?array $cond ): string {
		return $cond ? ' data-ctk-if="' . esc_attr( (string) wp_json_encode( $cond ) ) . '"' : '';
	}

	/**
	 * Tek alanın kontrolü.
	 *
	 * @param array  $field Alan.
	 * @param string $name  Form adı.
	 * @param mixed  $value Değer.
	 * @param string $id    Öğe kimliği ('' = yok).
	 */
	public static function control( array $field, string $name, $value, string $id = '' ): void {
		$id_attr = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		$ph      = isset( $field['placeholder'] ) ? (string) $field['placeholder'] : '';
		if ( ! empty( $field['empty_default'] ) && is_scalar( $field['default'] ) ) {
			$ph = (string) $field['default'];
			if ( (string) $value === $ph ) {
				$value = '';
			}
		}
		$ph_attr = '' !== $ph ? ' placeholder="' . esc_attr( $ph ) . '"' : '';
		switch ( $field['type'] ) {
			case 'textarea':
				$rows = isset( $field['rows'] ) ? max( 2, (int) $field['rows'] ) : 4;
				echo wp_kses( '<textarea class="large-text" rows="' . (int) $rows . '" name="' . esc_attr( $name ) . '"' . $id_attr . $ph_attr . '>' . esc_textarea( (string) $value ) . '</textarea>', \Candar\Toolkit\Core\Kses::ui() );
				return;
			case 'number':
				$step = isset( $field['step'] ) ? (string) $field['step'] : 'any';
				$min  = isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '';
				$max  = isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '';
				echo wp_kses( '<input type="number" class="small-text ctk-number" step="' . esc_attr( $step ) . '"' . $min . $max . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $id_attr . '>', \Candar\Toolkit\Core\Kses::ui() );
				return;
			case 'checkbox':
				$label = isset( $field['on_label'] ) ? (string) $field['on_label'] : __( 'On', 'candar-toolkit' );
				$text  = ! empty( $field['_compact'] ) ? '<span class="screen-reader-text">' . esc_html( $label ) . '</span>' : ' ' . esc_html( $label ); // Sıkışık satırda sütun başlığı yeter.
				echo wp_kses( '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label class="ctk-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . $id_attr . checked( (bool) $value, true, false ) . '>' . $text . '</label>', \Candar\Toolkit\Core\Kses::ui() );
				return;
			case 'select':
			case 'page':
				self::select( $field, $name, $value, $id_attr );
				return;
			case 'radio':
				echo wp_kses( '<fieldset class="ctk-radios"' . $id_attr . '>', \Candar\Toolkit\Core\Kses::ui() );
				foreach ( Sources::options( $field ) as $k => $label ) {
					echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '"' . checked( (string) $value, (string) $k, false ) . '> ' . esc_html( $label ) . '</label>';
				}
				echo '</fieldset>';
				return;
			case 'image':
			case 'file':
				self::media( $field, $name, (int) $value );
				return;
			case 'icon':
				echo wp_kses( '<span class="ctk-icon-field"><input type="text" class="ctk-icon-field__input" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $id_attr . ' placeholder="fa-solid fa-server" spellcheck="false"></span>', \Candar\Toolkit\Core\Kses::ui() );
				return;
			case 'color':
				$def = isset( $field['default'] ) && is_string( $field['default'] ) ? strtoupper( $field['default'] ) : '';
				echo wp_kses( '<span class="ctk-color"><button type="button" class="ctk-color__swatch" aria-label="' . esc_attr__( 'Choose color', 'candar-toolkit' ) . '" aria-expanded="false"></button><input type="text" class="ctk-color__value" maxlength="7" spellcheck="false" name="' . esc_attr( $name ) . '" value="' . esc_attr( strtoupper( (string) $value ) ) . '" data-default="' . esc_attr( $def ) . '"' . $id_attr . '></span>', \Candar\Toolkit\Core\Kses::ui() );
				return;
			case 'repeater':
				self::repeater( $field, $name, is_array( $value ) ? $value : array() );
				return;
			case 'sections':
				self::sections( $field, $name, is_array( $value ) ? $value : array() );
				return;
			case 'list':
				self::managed_list( $field, $name, is_array( $value ) ? $value : array() );
				return;
			case 'note':
				echo '<div class="ctk-note">' . esc_html( isset( $field['text'] ) ? (string) $field['text'] : $field['desc'] ) . '</div>';
				return;
			default:
				$type = 'email' === $field['type'] ? 'email' : 'text';
				$cls  = 'url' === $field['type'] ? 'regular-text ctk-url' : 'regular-text';
				echo wp_kses( '<input type="' . esc_attr( $type ) . '" class="' . esc_attr( $cls ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $id_attr . $ph_attr . '>', \Candar\Toolkit\Core\Kses::ui() );
		}
	}

	/**
	 * Seçim kutusu (tekli / çoklu, aramalı kaynak, yönetilen liste).
	 *
	 * @param array  $field   Alan.
	 * @param string $name    Form adı.
	 * @param mixed  $value   Değer.
	 * @param string $id_attr Kimlik özniteliği.
	 */
	private static function select( array $field, string $name, $value, string $id_attr ): void {
		$multi = ! empty( $field['multiple'] );
		if ( 'page' === $field['type'] && ! $value ) {
			$value = ''; // Kimlik 0 = seçim yok.
		}
		$selected = $multi ? array_map( 'strval', (array) $value ) : array( (string) $value );
		$source   = isset( $field['options'] ) ? $field['options'] : array();
		$options  = Sources::options( $field, $selected );
		$attrs    = '';
		if ( Sources::is_searchable( $source ) ) {
			$attrs .= ' data-ctk-search="' . esc_attr( (string) $source ) . '"';
		}
		if ( is_string( $source ) && 0 === strpos( $source, 'list:' ) ) {
			$attrs .= ' data-ctk-list="' . esc_attr( substr( $source, 5 ) ) . '"';
		}
		echo wp_kses( '<select class="ctk-select' . ( $multi ? ' ctk-select--multi' : '' ) . '" name="' . esc_attr( $name . ( $multi ? '[]' : '' ) ) . '"' . ( $multi ? ' multiple size="6"' : '' ) . $id_attr . $attrs . '>', \Candar\Toolkit\Core\Kses::ui() );
		if ( ! $multi && ! array_key_exists( '', $options ) ) {
			echo '<option value="">' . esc_html__( '- Select -', 'candar-toolkit' ) . '</option>';
		}
		if ( $multi ) { // Çoklu seçimde seçilenler kayıt sırasıyla önce.
			$ordered = array();
			foreach ( $selected as $s ) {
				if ( isset( $options[ $s ] ) ) {
					$ordered[ $s ] = $options[ $s ];
				}
			}
			$options = $ordered + $options;
		}
		foreach ( $selected as $s ) {
			if ( '' !== $s && ! isset( $options[ $s ] ) ) {
				/* translators: %s: saved value. */
				$options[ $s ] = sprintf( __( '%s (not in list)', 'candar-toolkit' ), $s );
			}
		}
		foreach ( $options as $k => $label ) {
			$k = (string) $k;
			echo '<option value="' . esc_attr( $k ) . '"' . ( in_array( $k, $selected, true ) && '' !== $k ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Görsel / dosya (ortam kütüphanesi).
	 *
	 * @param array  $field Alan.
	 * @param string $name  Form adı.
	 * @param int    $id    Ek kimliği.
	 */
	private static function media( array $field, string $name, int $id ): void {
		$is_image = 'image' === $field['type'];
		$preview  = '';
		if ( $id ) {
			if ( $is_image ) {
				$src     = wp_get_attachment_image_url( $id, 'medium' );
				$preview = $src ? '<img src="' . esc_url( $src ) . '" alt="">' : '';
			} else {
				$preview = '<span class="ctk-media__file">' . esc_html( wp_basename( (string) get_attached_file( $id ) ) ) . '</span>';
			}
		}
		$bg = isset( $field['bg'] ) && in_array( $field['bg'], array( 'dark', 'light' ), true ) ? ' ctk-media--' . $field['bg'] : '';
		echo '<div class="ctk-media' . esc_attr( $bg ) . '" data-ctk-media="' . esc_attr( $is_image ? 'image' : 'file' ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id ? (string) $id : '' ) . '">';
		echo wp_kses( '<span class="ctk-media__preview">' . $preview . '</span>', \Candar\Toolkit\Core\Kses::ui() );
		echo '<button type="button" class="button ctk-media__select">' . esc_html( $is_image ? __( 'Select image', 'candar-toolkit' ) : __( 'Select file', 'candar-toolkit' ) ) . '</button> ';
		echo '<button type="button" class="button-link-delete ctk-media__remove"' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'candar-toolkit' ) . '</button>';
		echo '<span class="description ctk-nojs">' . esc_html__( 'Choosing a file needs JavaScript.', 'candar-toolkit' ) . '</span></div>'; // noscript iç içe olamaz (tekrarlayıcının JS'siz satırları).
	}

	/**
	 * Satır sınıfı (12 sütun genişliği).
	 *
	 * @param array $field Alt alan.
	 */
	private static function width_class( array $field ): string {
		$w = isset( $field['width'] ) ? (int) $field['width'] : ( isset( self::WIDTHS[ $field['type'] ] ) ? self::WIDTHS[ $field['type'] ] : 6 );
		return 'ctk-w' . max( 1, min( 12, $w ) );
	}

	/**
	 * Satır araçları: kopyala, yukarı, aşağı, sil.
	 *
	 * @param bool $copy Kopyala düğmesi.
	 */
	public static function tools( bool $copy = true ): string {
		$html = '<span class="ctk-row__tools">';
		if ( $copy ) {
			$html .= '<button type="button" class="button ctk-row__copy" title="' . esc_attr__( 'Duplicate', 'candar-toolkit' ) . '" aria-label="' . esc_attr__( 'Duplicate', 'candar-toolkit' ) . '">&#x29C9;</button>';
		}
		$html .= '<button type="button" class="button ctk-row__up" title="' . esc_attr__( 'Move up', 'candar-toolkit' ) . '" aria-label="' . esc_attr__( 'Move up', 'candar-toolkit' ) . '">&#x2191;</button>';
		$html .= '<button type="button" class="button ctk-row__down" title="' . esc_attr__( 'Move down', 'candar-toolkit' ) . '" aria-label="' . esc_attr__( 'Move down', 'candar-toolkit' ) . '">&#x2193;</button>';
		$html .= '<button type="button" class="button ctk-row__delete" title="' . esc_attr__( 'Delete', 'candar-toolkit' ) . '" aria-label="' . esc_attr__( 'Delete', 'candar-toolkit' ) . '">&#x2715;</button>';
		return $html . '</span>';
	}

	/**
	 * Sürükle-bırak tutamacı.
	 */
	public static function handle(): string {
		return '<button type="button" class="ctk-row__handle" title="' . esc_attr__( 'Drag to move', 'candar-toolkit' ) . '" aria-label="' . esc_attr__( 'Move: drag, or use the up and down arrow keys', 'candar-toolkit' ) . '"><span aria-hidden="true"></span></button>';
	}

	/**
	 * Satır özetinin metni (ilk dolu özet alanı; seçimde seçenek adı).
	 *
	 * @param array $fields  Alt alanlar.
	 * @param array $summary Özet alanları.
	 * @param array $row     Satır.
	 */
	private static function summary_text( array $fields, array $summary, array $row ): string {
		foreach ( $summary as $k ) {
			$v = isset( $row[ $k ] ) && is_scalar( $row[ $k ] ) ? (string) $row[ $k ] : '';
			if ( '' !== $v && isset( $fields[ $k ] ) && in_array( $fields[ $k ]['type'], array( 'select', 'radio' ), true ) ) {
				$opts = Sources::options( $fields[ $k ], array( $v ) );
				$v    = isset( $opts[ $v ] ) ? $opts[ $v ] : $v;
			}
			if ( '' !== trim( $v ) ) {
				return $v;
			}
		}
		return '';
	}

	/**
	 * Satırın alanları (12 sütunlu ızgara).
	 *
	 * @param array  $fields  Alt alanlar.
	 * @param string $name    Satırın form adı.
	 * @param array  $row     Satır değerleri.
	 * @param array  $summary Özet alanları.
	 * @param bool   $compact Tek satır (etiket yalnız ekran okuyucuya).
	 */
	public static function row_fields( array $fields, string $name, array $row, array $summary = array(), bool $compact = false ): void {
		echo '<div class="ctk-row__fields">';
		foreach ( $fields as $k => $sd ) {
			$val = array_key_exists( $k, $row ) ? $row[ $k ] : $sd['default'];
			$pos = array_search( $k, $summary, true );
			echo wp_kses( '<div class="ctk-row__field ctk-row__field--' . esc_attr( $sd['type'] ) . ' ' . esc_attr( self::width_class( $sd ) ) . '" data-ctk-key="' . esc_attr( $k ) . '"' . ( false !== $pos ? ' data-ctk-summary="' . (int) $pos . '"' : '' ) . self::condition_attr( isset( $sd['show_if'] ) ? $sd['show_if'] : null ) . '>', \Candar\Toolkit\Core\Kses::ui() );
			echo '<label class="' . ( $compact ? 'screen-reader-text' : 'ctk-row__label' ) . '">' . esc_html( $sd['label'] ) . '</label>';
			self::control( $compact ? array( '_compact' => true ) + $sd : $sd, $name . '[' . $k . ']', $val );
			if ( ! $compact && '' !== $sd['desc'] ) {
				echo '<span class="description">' . esc_html( $sd['desc'] ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Tekrarlayıcı.
	 *
	 * @param array  $field Alan.
	 * @param string $name  Form adı.
	 * @param array  $rows  Satırlar.
	 */
	private static function repeater( array $field, string $name, array $rows ): void {
		$compact   = ! empty( $field['compact'] ) || ! empty( $field['multi_column'] );
		$collapsed = ! empty( $field['collapsed'] ) && ! $compact;
		$cls       = 'ctk-rep' . ( $compact ? ' ctk-rep--compact' : '' ) . ( ! empty( $field['multi_column'] ) ? ' ctk-rep--columns' : '' ) . ( $collapsed ? ' ctk-rep--collapsible' : '' );
		$carry     = ! empty( $field['carry'] ) ? ' data-ctk-carry="' . esc_attr( implode( ',', $field['carry'] ) ) . '"' : '';
		echo wp_kses( '<div class="' . esc_attr( $cls ) . '" data-ctk-name="' . esc_attr( $name ) . '" data-ctk-max="' . (int) $field['max'] . '"' . $carry . '>', \Candar\Toolkit\Core\Kses::ui() );
		if ( $compact && empty( $field['multi_column'] ) ) {
			echo '<div class="ctk-rep__head" aria-hidden="true"><span class="ctk-rep__head-gap"></span><div class="ctk-row__fields">';
			foreach ( $field['fields'] as $sd ) {
				echo '<span class="ctk-row__field ' . esc_attr( self::width_class( $sd ) ) . '">' . esc_html( $sd['label'] ) . '</span>';
			}
			echo '</div><span class="ctk-row__tools"></span></div>';
		}
		if ( $collapsed ) {
			echo '<p class="ctk-rep__all"><button type="button" class="button-link" data-ctk-all="open">' . esc_html__( 'Open all', 'candar-toolkit' ) . '</button> | <button type="button" class="button-link" data-ctk-all="close">' . esc_html__( 'Close all', 'candar-toolkit' ) . '</button></p>';
		}
		echo '<div class="ctk-rep__rows">';
		foreach ( array_values( $rows ) as $i => $row ) {
			self::repeater_row( $field, $name . '[' . $i . ']', is_array( $row ) ? $row : array(), $collapsed, $compact );
		}
		echo '</div><template class="ctk-rep__template">';
		self::repeater_row( $field, $name . '[__i__]', array(), false, $compact );
		echo '</template>';
		echo '<noscript><div class="ctk-rep__rows">';
		for ( $j = 0; $j < 2; $j++ ) {
			self::repeater_row( $field, $name . '[ns' . $j . ']', array_map( array( Fields::class, 'empty_value' ), $field['fields'] ), false, $compact );
		}
		echo '</div></noscript>';
		echo '<p class="ctk-rep__actions"><button type="button" class="button ctk-rep__add">+ ' . esc_html( ! empty( $field['add_label'] ) ? $field['add_label'] : __( 'Add', 'candar-toolkit' ) ) . '</button>';
		if ( ! empty( $field['paste'] ) ) {
			echo ' <button type="button" class="button-link ctk-rep__paste-open">' . esc_html__( 'Bulk paste', 'candar-toolkit' ) . '</button>';
		}
		echo '</p>';
		if ( ! empty( $field['paste'] ) ) {
			echo '<div class="ctk-paste" hidden><p class="description">' . esc_html__( 'Paste rows from a spreadsheet or a web page. Supported: tab separated columns, "Name: Value", "Name | Value". A line starting with # starts a group.', 'candar-toolkit' ) . '</p><textarea class="large-text ctk-paste__text" rows="6"></textarea><p><button type="button" class="button ctk-paste__add">' . esc_html__( 'Add rows', 'candar-toolkit' ) . '</button> <label><input type="checkbox" class="ctk-paste__replace"> ' . esc_html__( 'Replace existing rows', 'candar-toolkit' ) . '</label> <span class="ctk-paste__result" role="status"></span></p></div>';
		}
		echo '</div>';
	}

	/**
	 * Tekrarlayıcı satırı.
	 *
	 * @param array  $field     Alan.
	 * @param string $name      Satırın form adı.
	 * @param array  $row       Değerler.
	 * @param bool   $collapsed Kapalı gelsin mi.
	 * @param bool   $compact   Tek satır.
	 */
	private static function repeater_row( array $field, string $name, array $row, bool $collapsed, bool $compact ): void {
		if ( $compact ) {
			echo wp_kses( '<div class="ctk-row ctk-row--compact">' . self::handle(), \Candar\Toolkit\Core\Kses::ui() );
			self::row_fields( $field['fields'], $name, $row, array(), true );
			echo wp_kses( self::tools( empty( $field['multi_column'] ) ) . '</div>', \Candar\Toolkit\Core\Kses::ui() );
			return;
		}
		echo wp_kses( '<div class="ctk-row' . ( $collapsed ? ' is-closed' : '' ) . '"><div class="ctk-row__head">' . self::handle(), \Candar\Toolkit\Core\Kses::ui() );
		echo '<button type="button" class="ctk-row__toggle" aria-expanded="' . ( $collapsed ? 'false' : 'true' ) . '"><span class="ctk-row__chevron" aria-hidden="true"></span><span class="ctk-row__number"></span><span class="ctk-row__summary">' . esc_html( self::summary_text( $field['fields'], $field['summary'], $row ) ) . '</span></button>';
		echo wp_kses( self::tools() . '</div>', \Candar\Toolkit\Core\Kses::ui() );
		self::row_fields( $field['fields'], $name, $row, $field['summary'] );
		echo '</div>';
	}

	/**
	 * Bölüm listesi: tür etiketi, özet, Göster, araçlar; alanlar satır içinde. Altında tür seç + "Bölüm ekle".
	 *
	 * @param array  $field Alan.
	 * @param string $name  Form adı.
	 * @param array  $rows  Satırlar.
	 */
	private static function sections( array $field, string $name, array $rows ): void {
		echo '<div class="ctk-rep ctk-sections ctk-rep--collapsible" data-ctk-name="' . esc_attr( $name ) . '" data-ctk-max="' . (int) Fields::MAX_ROWS . '">';
		echo '<div class="ctk-rep__rows">';
		foreach ( array_values( $rows ) as $i => $row ) {
			if ( is_array( $row ) && isset( $row['kind'] ) ) {
				self::section_row( $field, $name . '[' . $i . ']', $row, true );
			}
		}
		echo '</div><div class="ctk-sections__templates" hidden>';
		$kinds = $field['kinds'];
		if ( $field['allow_pattern'] ) {
			$kinds['pattern'] = array(
				'label'  => __( 'Shared section', 'candar-toolkit' ),
				'single' => false,
				'fields' => array(),
			);
		}
		foreach ( $kinds as $kk => $kd ) {
			echo '<template data-ctk-kind="' . esc_attr( $kk ) . '"' . ( $kd['single'] ? ' data-ctk-single="1"' : '' ) . '>';
			$row = array(
				'kind' => $kk,
				'show' => true,
				'id'   => '',
			);
			foreach ( $kd['fields'] as $sk => $sd ) {
				$row[ $sk ] = $sd['default'];
			}
			self::section_row( $field, $name . '[__i__]', $row, false );
			echo '</template>';
		}
		echo '</div><div class="ctk-sections__add"><label class="screen-reader-text" for="' . esc_attr( sanitize_html_class( $name ) ) . '-kind">' . esc_html__( 'Section type', 'candar-toolkit' ) . '</label><select class="ctk-sections__kind" id="' . esc_attr( sanitize_html_class( $name ) ) . '-kind">';
		foreach ( $kinds as $kk => $kd ) {
			echo '<option value="' . esc_attr( $kk ) . '">' . esc_html( $kd['label'] ) . '</option>';
		}
		echo '</select> <button type="button" class="button ctk-sections__add-button">+ ' . esc_html( ! empty( $field['add_label'] ) ? $field['add_label'] : __( 'Add section', 'candar-toolkit' ) ) . '</button>';
		echo '<noscript><span class="description">' . esc_html__( 'Adding sections needs JavaScript. You can still change, hide and save the sections above.', 'candar-toolkit' ) . '</span></noscript></div></div>';
	}

	/**
	 * Bölüm satırı.
	 *
	 * @param array  $field     Alan.
	 * @param string $name      Satırın form adı.
	 * @param array  $row       Satır.
	 * @param bool   $collapsed Kapalı gelsin mi.
	 */
	private static function section_row( array $field, string $name, array $row, bool $collapsed ): void {
		$kind = (string) $row['kind'];
		if ( 'pattern' === $kind ) {
			$label  = __( 'Shared section', 'candar-toolkit' );
			$fields = array(
				'pattern' => array(
					'type'    => 'select',
					'label'   => __( 'Shared section', 'candar-toolkit' ),
					'desc'    => '',
					'options' => 'pattern',
					'default' => '',
				),
			);
		} elseif ( isset( $field['kinds'][ $kind ] ) ) {
			$label  = $field['kinds'][ $kind ]['label'];
			$fields = $field['kinds'][ $kind ]['fields'];
		} else {
			return;
		}
		$show = ! empty( $row['show'] );
		$open = $collapsed && $fields;
		echo '<div class="ctk-row ctk-section' . ( $open ? ' is-closed' : '' ) . ( $show ? '' : ' is-hidden' ) . ( $fields ? '' : ' ctk-section--plain' ) . '" data-ctk-kind="' . esc_attr( $kind ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name . '[kind]' ) . '" value="' . esc_attr( $kind ) . '"><input type="hidden" class="ctk-section__id" name="' . esc_attr( $name . '[id]' ) . '" value="' . esc_attr( isset( $row['id'] ) ? (string) $row['id'] : '' ) . '">';
		echo wp_kses( '<div class="ctk-row__head">' . self::handle(), \Candar\Toolkit\Core\Kses::ui() );
		echo '<span class="ctk-section__kind">' . esc_html( $label ) . '</span>';
		if ( $fields ) {
			$summary = array();
			foreach ( $fields as $sk => $sd ) {
				if ( in_array( $sd['type'], array( 'text', 'select' ), true ) ) {
					$summary[] = $sk;
				}
			}
			echo '<button type="button" class="ctk-row__toggle" aria-expanded="' . ( $open ? 'false' : 'true' ) . '"><span class="ctk-row__chevron" aria-hidden="true"></span><span class="ctk-row__summary">' . esc_html( self::summary_text( $fields, $summary, $row ) ) . '</span></button>';
		} else {
			echo '<span class="ctk-row__summary ctk-row__summary--plain"></span>';
		}
		echo '<input type="hidden" name="' . esc_attr( $name . '[show]' ) . '" value="0"><label class="ctk-section__show"><input type="checkbox" name="' . esc_attr( $name . '[show]' ) . '" value="1"' . checked( $show, true, false ) . '> ' . esc_html__( 'Show', 'candar-toolkit' ) . '</label>';
		echo wp_kses( self::tools() . '</div>', \Candar\Toolkit\Core\Kses::ui() );
		if ( $fields ) {
			$summary = isset( $summary ) ? $summary : array();
			self::row_fields( $fields, $name, $row, $summary );
		}
		echo '</div>';
	}

	/**
	 * Yönetilen liste: ad (+ simge) satırları; eski ad gizli alanda (yeniden adlandırma yayılır).
	 *
	 * @param array  $field Alan.
	 * @param string $name  Form adı.
	 * @param array  $rows  Satırlar.
	 */
	private static function managed_list( array $field, string $name, array $rows ): void {
		$fields = array(
			'name' => array(
				'type'    => 'text',
				'label'   => __( 'Name', 'candar-toolkit' ),
				'desc'    => '',
				'default' => '',
				'width'   => $field['with_icon'] ? 8 : 12,
			),
		);
		if ( $field['with_icon'] ) {
			$fields['icon'] = array(
				'type'    => 'icon',
				'label'   => __( 'Icon', 'candar-toolkit' ),
				'desc'    => '',
				'default' => '',
				'width'   => 4,
			);
		}
		echo '<div class="ctk-rep ctk-rep--compact ctk-list' . ( $field['with_icon'] ? '' : ' ctk-rep--columns' ) . '" data-ctk-name="' . esc_attr( $name ) . '" data-ctk-max="' . (int) Fields::MAX_ROWS . '"><div class="ctk-rep__rows">';
		foreach ( array_values( $rows ) as $i => $row ) {
			self::list_row( $fields, $name . '[' . $i . ']', $row );
		}
		echo '</div><template class="ctk-rep__template">';
		self::list_row( $fields, $name . '[__i__]', array() );
		echo '</template><noscript><div class="ctk-rep__rows">';
		self::list_row( $fields, $name . '[ns0]', array() );
		echo '</div></noscript><p class="ctk-rep__actions"><button type="button" class="button ctk-rep__add">+ ' . esc_html( ! empty( $field['add_label'] ) ? $field['add_label'] : __( 'Add name', 'candar-toolkit' ) ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Renaming an entry also renames it everywhere it is used. A deleted name stays on the items that use it, marked "not in list".', 'candar-toolkit' ) . '</p></div>';
	}

	/**
	 * Yönetilen liste satırı.
	 *
	 * @param array  $fields    Alanlar.
	 * @param string $name      Form adı.
	 * @param array  $row       Satır.
	 */
	private static function list_row( array $fields, string $name, array $row ): void {
		$orig = isset( $row['name'] ) ? (string) $row['name'] : '';
		echo wp_kses( '<div class="ctk-row ctk-row--compact">' . self::handle() . '<input type="hidden" class="ctk-list__orig" name="' . esc_attr( $name . '[orig]' ) . '" value="' . esc_attr( $orig ) . '">', \Candar\Toolkit\Core\Kses::ui() );
		self::row_fields( $fields, $name, $row, array(), true );
		echo wp_kses( self::tools( false ) . '</div>', \Candar\Toolkit\Core\Kses::ui() );
	}
}
