<?php
/**
 * Signal & Noise Tools: a stored Jev refusal in plain words.
 *
 * A pass stores `last_error` as an ISO 8601 time, a space and Jev's reason.
 * The screens and the health checks give the time as the site writes dates.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "December 28, 2026 3:00 am: HTTP 529", with no period at the end: the
 * sentence around it brings its own. A text without a time is given as it is.
 *
 * @param string $stored The pass's `last_error`.
 * @return string
 */
function sn_jev_error_words( $stored ) {
	$text = rtrim( (string) $stored, ". \n" );
	if ( ! preg_match( '/^(\d{4}-\d\d-\d\dT\S+) (.+)$/s', $text, $m ) ) {
		return $text;
	}
	return wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), (int) strtotime( $m[1] ) ) . ': ' . $m[2];
}
