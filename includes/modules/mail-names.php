<?php
/**
 * Every email goes out under the name of the expression it is about.
 *
 * Why: the mail plugin forced one sender name per site, so a cafe "Edited order" email arrived from "1904 Car Wash".
 * Now the sender name is chosen from what the email is about:
 *   cafe orders, kitchen, pastries, delivery, membership, cafe receipts -> "1904 Cafe"
 *   washes, bookings, vehicles, car wash receipts                    -> "1904 Car Wash"
 *   kids / colouring book                                            -> "1904 Kids"
 *   anything else (wallet, staff, payroll, expenses, security, requisitions) -> "1904 Solutions"
 * The mail plugin only honours a name chosen per email when its "force sender name" switch is off (turned off with this file).
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/** The expression an email is about: 'cafe', 'wash', 'kids' or '' when it is not about one expression. */
function c1904_mn_expression( $subject, $message ) {
	$subject = (string) $subject;
	// The footer and header labels of the shared email layout name every expression, so they say nothing about this email.
	$body = (string) $message;
	$body = preg_replace( '~Car Wash\s*(?:&middot;|&#183;|·)\s*1904 Kids\s*(?:&middot;|&#183;|·)\s*Cafe~i', '', $body );
	$body = preg_replace( '~<(style|head|script)\b.*?</\1>~is', ' ', $body );
	$body = html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES, 'UTF-8' );
	$body = preg_replace( '~https?://\S+~', ' ', $body );

	$rules = array(
		'kids' => '/\b1904 kids\b|colou?ring/i',
		'cafe' => '/caf[eé]\b|\bmember(?:ship)?\b|\bCF-\d{3,}|kitchen|pastr(?:y|ies)|chowdeck|gokada|\brider\b|barista|takeout|dine[- ]?in|\bmenu\b|counter order/i',
		'wash' => '/car wash|\bwash(?:es|ed|ing)?\b|\bplate\b|\bbooking\b|\bvehicle|detailing|\bcars?\b/i',
	);
	// The subject is the clearest signal. Fall back to the message only when the subject says nothing.
	foreach ( array( $subject, $body ) as $text ) {
		$hit = array();
		foreach ( $rules as $key => $re ) {
			$n = preg_match_all( $re, $text );
			if ( $n ) {
				$hit[ $key ] = $n;
			}
		}
		if ( ! $hit ) {
			continue;
		}
		arsort( $hit );
		$top = array_keys( $hit );
		if ( count( $hit ) > 1 && reset( $hit ) === next( $hit ) ) {
			return ''; // About two expressions equally, such as a daily summary of both: the company name fits.
		}
		return $top[0];
	}
	return '';
}

function c1904_mn_name( $expression ) {
	$names = array( 'cafe' => '1904 Cafe', 'wash' => '1904 Car Wash', 'kids' => '1904 Kids' );
	return $names[ $expression ] ?? '1904 Solutions';
}

add_filter(
	'wp_mail',
	function ( $args ) {
		$GLOBALS['c1904_mn_pick'] = c1904_mn_name( c1904_mn_expression( $args['subject'] ?? '', is_array( $args['message'] ?? '' ) ? '' : (string) ( $args['message'] ?? '' ) ) );
		return $args;
	},
	99
);

add_filter(
	'wp_mail_from_name',
	function ( $name ) {
		return ! empty( $GLOBALS['c1904_mn_pick'] ) ? $GLOBALS['c1904_mn_pick'] : $name;
	},
	99
);
