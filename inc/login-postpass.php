<?php
/**
 * Signal & Noise Tools: the public address of the post password form.
 *
 * A visitor opens a password-protected post with core's form. The form posts
 * to the front page with ?action=postpass, and core's own step answers there:
 * the cookie, its lifetime filter (post_password_expires), the redirect back
 * and the answer to a wrong password are all core's. Loaded by
 * inc/login-hide.php, so it is on exactly when the custom sign-in address is.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form's address, over https wherever sign-in is. Any URL that is not
 * core's post password step passes through. Runs before sn_login_filter_url(),
 * on every place that prints the form: the page, the feeds and the comment feeds.
 *
 * @param string $url A URL from site_url().
 * @return string
 */
function sn_login_postpass_url( $url ) {
	$query = array();
	wp_parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
	if ( ! str_ends_with( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), '/wp-login.php' ) || 'postpass' !== ( $query['action'] ?? '' ) ) {
		return $url;
	}
	return set_url_scheme( home_url( '/?action=postpass' ), 'login_post' );
}
add_filter( 'site_url', 'sn_login_postpass_url', 9 );

/**
 * Whether a visitor is sending the form: a POST to that one address.
 *
 * @return bool
 */
function sn_login_is_postpass_request() {
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- core's form carries no nonce; the values are only compared.
	return 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' )
		&& 'postpass' === ( $_GET['action'] ?? '' )
		&& sn_login_request_path( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) === wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	// phpcs:enable
}

/**
 * Let core's own step answer the form. Core's file picks its step from the
 * request, so the request is cut down to this step and the form's two fields
 * first: no other step can run here.
 */
function sn_login_serve_postpass() {
	if ( ! sn_login_is_postpass_request() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- core's form carries no nonce; core reads both fields.
	$_GET     = array( 'action' => 'postpass' );
	$_REQUEST = $_GET;
	$_POST    = array_filter( array_intersect_key( $_POST, array( 'post_password' => 1, 'redirect_to' => 1 ) ), 'is_string' );
	// phpcs:enable
	unset( $_SERVER['HTTP_X_SN_AUTH_NONCE'] ); // Signed answers belong to the sign-in address (inc/login-auth-outcomes.php).
	remove_action( 'login_init', 'sn_csp_mark_lax', 1 ); // A public page keeps the public pages' policy (inc/csp-lax-marker.php).
	require_once ABSPATH . 'wp-login.php';
	exit;
}
add_action( 'wp_loaded', 'sn_login_serve_postpass', 11 );
