<?php
/**
 * Signal & Noise Tools: the custom sign-in address reads as /(login) in 5xx paths.
 *
 * The two functions that hand out paths from the edge 5xx rows, sn_edge_top_dim()
 * and sn_edge_errors_when_reading(), pass each one through here, and so does the
 * live sampling probe. The admin screens, the local and remote abilities and
 * the alert mail are all built on them.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_DOOR_MASK = '/(login)';

/**
 * Text with the custom sign-in address replaced. A longer name that only
 * starts the same way ("/<slug>-notes/") stays, as in sn_door_leak_contains().
 * The slug is read as sn_login_get_slug() reads it; that function is not
 * declared while inc/login-hide.php stands down.
 *
 * @param string $text A path, or a stored value that ends in one.
 * @return string
 */
function sn_door_mask( $text ) {
	$text = (string) $text;
	if ( defined( 'SN_LOGIN_SLUG' ) && SN_LOGIN_SLUG ) {
		$slug = SN_LOGIN_SLUG;
	} else {
		$slug = function_exists( 'sn_setting' ) ? ( sn_setting( 'login.slug', 'sn-login' ) ?: 'sn-login' ) : '';
	}
	$slug = trim( (string) $slug, '/' );
	if ( '' === $slug ) {
		return $text;
	}
	$door = '#/' . preg_quote( $slug, '#' ) . '(?![A-Za-z0-9_-])#i';
	$text = (string) preg_replace( $door, SN_DOOR_MASK, $text );
	// The same path in another spelling, decoded once as sn_login_request_path() does.
	return 1 === preg_match( $door, rawurldecode( $text ) ) ? (string) preg_replace( '#/.*$#s', SN_DOOR_MASK, $text ) : $text;
}
