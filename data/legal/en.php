<?php
/**
 * Legal page texts, English (sites whose language does not start with tr_). Templates: have them checked by a lawyer.
 *
 * Each kind is a function: takes $c (context: Legal\Writer::context()), returns array( 'title', 'slug', 'items' ).
 * Items: array( 'h2', text ) | array( 'p', text ) | array( 'ul', text[] ) | array( 'table', headers[], rows[][] ) | array( 'block', name ).
 * Texts may use {key} placeholders (from the context, escaped) and <a href="{url:kind}">...</a> links.
 *
 * @package Candar\Toolkit
 */

defined( 'ABSPATH' ) || exit;

return array(
	'kvkk'       => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Last updated:</strong> {date}' ),
			array( 'p', 'This notice explains, under Article 10 of the Turkish Personal Data Protection Law No. 6698 (KVKK), how the personal data of visitors to {site} is processed.' ),
			array( 'h2', '1. Data controller' ),
			array( 'p', 'The data controller is {name}' . ( '' !== $c['address'] ? ' ({address})' : '' ) . '. Contact: {request_email}' . ( '' !== $c['phone'] ? ', {phone}' : '' ) . '.' ),
			array( 'h2', '2. Personal data we process' ),
			array(
				'table',
				array( 'Category', 'Examples' ),
				array_merge(
					array(
						array( 'Identity', 'First and last name' ),
						array( 'Contact', 'Email address, phone number, company name' ),
						array( 'Request', 'The message you write in quote and contact forms, the product you ask about' ),
						array( 'Security', 'IP address, browser details, time of visit (server logs)' ),
					),
					$c['analytics'] ? array( array( 'Usage statistics', 'Pages visited, time on site, device type (only with your consent)' ) ) : array()
				),
			),
			array( 'h2', '3. Purposes' ),
			array(
				'ul',
				array_merge(
					array(
						'To answer your requests for quotes, information and support',
						'To contact you and run our business relationship',
						'To keep the site secure and prevent misuse',
						'To meet legal obligations (server logs under Law No. 5651)',
					),
					$c['analytics'] ? array( 'To measure and improve how the site is used (with your consent)' ) : array()
				),
			),
			array( 'h2', '4. How we collect data and legal grounds' ),
			array( 'p', 'Personal data is collected through the forms on the site, by email and phone, and automatically by the server when you visit the site. Legal grounds:' ),
			array(
				'ul',
				array_merge(
					array(
						'It is directly related to making or performing a contract (KVKK Art. 5/2-c)',
						'It is needed to meet a legal obligation of the data controller (Art. 5/2-ç)',
						'Legitimate interest, provided your fundamental rights are not harmed (Art. 5/2-f)',
					),
					$c['analytics'] ? array( 'Your explicit consent for usage statistics (Art. 5/1); you can withdraw it at any time in the <a href="{url:cookies}#cookie-settings">cookie settings</a>' ) : array()
				),
			),
			array( 'h2', '5. Transfers' ),
			array( 'p', 'Your personal data is shared only with our hosting and email providers, as far as their service requires, and with authorised public bodies where the law requires it.' . ( $c['analytics'] ? ' If you consent, usage statistics are processed by Google LLC (Google Analytics), whose servers are outside Turkey; this transfer is based on your explicit consent (KVKK Art. 9).' : '' ) ),
			array( 'h2', '6. How long we keep data' ),
			array( 'p', 'Request and contact records are kept for {years} years after the request is closed, and server logs for the period set by law. After that they are deleted or anonymised.' ),
			array( 'h2', '7. Your rights (KVKK Art. 11)' ),
			array(
				'ul',
				array(
					'To learn whether your personal data is processed and to ask for information about it',
					'To learn the purpose of processing and whether it is used for that purpose',
					'To know the third parties it is transferred to in Turkey or abroad',
					'To ask for it to be corrected if it is incomplete or wrong, and deleted or destroyed when the conditions are met',
					'To ask that these actions are reported to the third parties it was transferred to',
					'To object to a result against you that comes only from automated analysis',
					'To ask for compensation if you suffer damage from unlawful processing',
				),
			),
			array( 'h2', '8. How to apply' ),
			array( 'p', 'Send your requests by email to {request_email}' . ( '' !== $c['address'] ? ' or in writing to {address}' : '' ) . '. We answer free of charge within 30 days at the latest.' ),
		);
		return array(
			'title' => 'KVKK Personal Data Notice',
			'slug'  => 'kvkk-notice',
			'items' => $items,
		);
	},

	'cookies'    => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Last updated:</strong> {date}' ),
			array( 'h2', 'What are cookies?' ),
			array( 'p', 'Cookies are small text files that a website saves in your browser. They help the site work, remember your choices and' . ( $c['analytics'] ? ', if you agree, measure how the site is used.' : ' keep it secure.' ) ),
			array( 'h2', 'Cookies on this site' ),
			array( 'block', 'candar/cookie-table' ),
			array( 'p', 'This site does not use advertising cookies or cookies that follow you on other sites.' ),
			array( 'h2', 'Legal grounds' ),
			array( 'p', 'Necessary cookies are needed for the site to work and are based on legitimate interest.' . ( $c['analytics'] ? ' Analytics cookies are used only with your consent.' : '' ) ),
		);
		if ( $c['analytics'] ) {
			$items[] = array( 'h2', 'Transfers abroad' );
			$items[] = array( 'p', 'Data collected by analytics cookies is processed by Google LLC, whose servers are outside your country. This transfer is based on your consent.' );
		}
		$items[] = array( 'h2', 'Managing your choices' );
		$items[] = array( 'p', ( $c['consent'] ? 'You can change your choices at any time with the button above or the "{cookie_link}" link at the bottom of every page. ' : '' ) . 'You can also delete or block cookies in your browser settings; if necessary cookies are blocked, parts of the site may not work.' );
		$items[] = array( 'h2', 'Contact' );
		$items[] = array( 'p', 'For questions, write to {request_email}. More about personal data: <a href="{url:privacy}">Privacy Notice</a>.' );
		return array(
			'title' => 'Cookie Policy',
			'slug'  => 'cookie-policy',
			'items' => $items,
		);
	},

	'privacy'    => static function ( array $c ): array {
		return array(
			'title' => 'Privacy Notice',
			'slug'  => 'privacy-notice',
			'items' => array(
				array( 'p', '<strong>Last updated:</strong> {date}' ),
				array( 'p', 'This notice sums up how personal data is collected, used and protected on {site}. Cookies are described in the <a href="{url:cookies}">Cookie Policy</a>.' ),
				array( 'h2', 'Who is responsible' ),
				array( 'p', '{name}' . ( '' !== $c['address'] ? ', {address}' : '' ) . '. Email: {request_email}.' ),
				array( 'h2', 'Data we collect' ),
				array(
					'ul',
					array_merge(
						array(
							'Name, company, email, phone and message that you share in forms or by email',
							'Server logs: IP address, browser details, time of visit, requested page',
							'Cookies that the site needs to work',
						),
						$c['analytics'] ? array( 'Usage statistics (pages visited, device type) if you consent' ) : array()
					),
				),
				array( 'h2', 'Why we use it' ),
				array( 'p', 'To answer your requests, to contact you, to keep the site secure and to meet legal obligations' . ( $c['analytics'] ? '; with your consent, to measure how the site is used' : '' ) . '. Your data is not sold or rented for marketing.' ),
				array( 'h2', 'Legal grounds' ),
				array( 'p', 'Making or performing a contract, legal obligations and legitimate interest' . ( $c['analytics'] ? '; your consent for usage statistics' : '' ) . '.' ),
				array( 'h2', 'Sharing' ),
				array( 'p', 'Data is shared only with our hosting and email providers, as far as their service requires, and with authorised bodies where the law requires it.' . ( $c['analytics'] ? ' Usage statistics are processed by Google LLC (Google Analytics), also outside your country.' : '' ) ),
				array( 'h2', 'How long we keep it' ),
				array( 'p', 'Contact and request records for {years} years; server logs for the period set by law.' ),
				array( 'h2', 'Your rights' ),
				array( 'p', 'You can ask to see, correct or delete your personal data, object to its use or withdraw your consent. Write to {request_email}; we answer within 30 days at the latest.' ),
				array( 'h2', 'Changes' ),
				array( 'p', 'We update this notice when needed; the current version is always on this page. The date at the top shows the last change.' ),
			),
		);
	},

	'imprint'    => static function ( array $c ): array {
		$items = array(
			array( 'p', 'Information about the provider of this website.' ),
			array( 'block', 'candar/imprint-table' ),
			array( 'h2', 'About this site' ),
			array( 'p', '{site} is run by {name}. The content is for information only; see the <a href="{url:disclaimer}">Disclaimer</a>.' ),
		);
		if ( '' !== $c['brand_note'] ) {
			$items[] = array( 'p', '{brand_note}' );
		}
		if ( '' !== $c['brands'] ) {
			$items[] = array( 'p', '{brands} names and logos are registered trademarks of their owners and are used on this site only to present their products.' );
		}
		return array(
			'title' => 'Imprint',
			'slug'  => 'imprint',
			'items' => $items,
		);
	},

	'disclaimer' => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Last updated:</strong> {date}' ),
			array( 'h2', 'Product information' ),
			array( 'p', 'Product descriptions, specifications and images on this site are for information. Manufacturers may change their products without notice; please confirm the current details with us before you buy.' ),
		);
		if ( $c['catalog'] ) {
			$items[] = array( 'h2', 'Prices and stock' );
			$items[] = array( 'p', 'Prices and stock levels on the site are for information and are not an offer. The valid price, exchange rate and delivery time are given in our written quote.' );
		}
		$items[] = array( 'h2', 'Accuracy' );
		$items[] = array( 'p', 'We take care to keep the content correct and up to date, but errors or gaps are possible. {name} is not liable for damage from actions based on this information.' );
		$items[] = array( 'h2', 'Links to other sites' );
		$items[] = array( 'p', 'Links on this site may lead to other websites. Their owners are responsible for their content and privacy practices.' );
		$items[] = array( 'h2', 'Intellectual property' );
		$items[] = array( 'p', 'Texts, design and images on this site may not be copied without permission.' . ( '' !== $c['brands'] ? ' {brands} names and logos are registered trademarks of their owners.' : ' Brand names and logos on the site belong to their owners.' ) );
		$items[] = array( 'h2', 'Changes' );
		$items[] = array( 'p', 'We update this text when needed; the current version is always on this page.' );
		$items[] = array( 'h2', 'Contact' );
		$items[] = array( 'p', 'For questions, write to {email_any}. Company details: <a href="{url:imprint}">Imprint</a>.' );
		return array(
			'title' => 'Disclaimer',
			'slug'  => 'disclaimer',
			'items' => $items,
		);
	},
);
