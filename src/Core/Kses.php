<?php
/**
 * Yönetim ekranlarında yardımcıların ürettiği HTML için izinli etiket listesi (wp_kses).
 * Yardımcılar değerleri zaten kaçışlı üretir; ekrana basarken ayrıca bu listeden geçer (wordpress.org isteği).
 *
 * @package Candar\Toolkit
 */

namespace Candar\Toolkit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * İzinli etiketler.
 */
final class Kses {

	/**
	 * Önbellek.
	 *
	 * @var array|null
	 */
	private static $ui = null;

	/**
	 * Form ve arayüz öğeleri (yönetim ekranları).
	 */
	public static function ui(): array {
		if ( null !== self::$ui ) {
			return self::$ui;
		}
		$common = array(
			'class'            => true,
			'id'               => true,
			'title'            => true,
			'role'             => true,
			'tabindex'         => true,
			'hidden'           => true,
			'lang'             => true,
			'dir'              => true,
			'aria-label'       => true,
			'aria-hidden'      => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-describedby' => true,
			'aria-labelledby'  => true,
			'aria-pressed'     => true,
			'aria-selected'    => true,
			'aria-checked'     => true,
			'aria-live'        => true,
			'data-*'           => true,
		);
		$field  = array(
			'name'         => true,
			'value'        => true,
			'type'         => true,
			'checked'      => true,
			'selected'     => true,
			'disabled'     => true,
			'readonly'     => true,
			'required'     => true,
			'multiple'     => true,
			'placeholder'  => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'rows'         => true,
			'cols'         => true,
			'size'         => true,
			'maxlength'    => true,
			'pattern'      => true,
			'autocomplete' => true,
			'spellcheck'   => true,
			'inputmode'    => true,
			'form'         => true,
			'for'          => true,
			'label'        => true,
		);
		$tags   = array( 'div', 'span', 'p', 'strong', 'em', 'b', 'i', 'small', 'code', 'br', 'hr', 'ul', 'ol', 'li', 'fieldset', 'legend', 'details', 'summary', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tr', 'th', 'td' );
		$ui     = array();
		foreach ( $tags as $tag ) {
			$ui[ $tag ] = $common;
		}
		foreach ( array( 'input', 'textarea', 'select', 'option', 'optgroup', 'button', 'label', 'output' ) as $tag ) {
			$ui[ $tag ] = $common + $field;
		}
		$ui['a']   = $common + array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		);
		$ui['img'] = $common + array(
			'src'      => true,
			'alt'      => true,
			'width'    => true,
			'height'   => true,
			'loading'  => true,
			'decoding' => true,
		);
		self::$ui  = $ui;
		return self::$ui;
	}
}
