<?php
/**
 * Signal & Noise Tools: the public address that confirms a personal-data
 * request.
 *
 * Core mails the person a link to confirm an export or an erasure. The link
 * opens the front page with ?action=confirmaction, and core's own step answers
 * there: the key, its lifetime, the confirmation and the words are all core's.
 * Loaded by inc/login-hide.php, as inc/login-postpass.php is.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Put the link in the mail, over https wherever sign-in is. Core fills the
 * placeholder after this filter, so its own link finds no place left.
 *
 * @param string              $content    Text of the mail.
 * @param array<string,mixed> $email_data Core's data for the mail.
 * @return string
 */
function sn_login_confirmaction_mail( $content, $email_data ) {
	$query = (string) wp_parse_url( (string) ( $email_data['confirm_url'] ?? '' ), PHP_URL_QUERY );
	return str_replace( '###CONFIRM_URL###', sanitize_url( set_url_scheme( home_url( '/?' . $query ), 'login_post' ) ), (string) $content );
}
add_filter( 'user_request_action_email_content', 'sn_login_confirmaction_mail', 10, 2 );

/**
 * Whether a visitor is opening that link: a GET of that one address.
 *
 * @return bool
 */
function sn_login_is_confirmaction_request() {
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the link carries core's own key; the values are only compared.
	return 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' )
		&& 'confirmaction' === ( $_GET['action'] ?? '' )
		&& sn_login_request_path( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) === wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	// phpcs:enable
}

/**
 * Let core's own step answer the link. Core's file picks its step from the
 * request, so the request is cut down to this step and its two fields first:
 * no other step can run here. The answer keeps the policy marker of core's
 * sign-in screens (inc/csp-lax-marker.php), because core draws it as one.
 */
function sn_login_serve_confirmaction() {
	if ( ! sn_login_is_confirmaction_request() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- the link carries core's own key; core reads and checks both fields.
	$_GET     = array_filter( array_intersect_key( $_GET, array( 'action' => 1, 'request_id' => 1, 'confirm_key' => 1 ) ), 'is_string' );
	$_REQUEST = $_GET;
	$_POST    = array();
	// phpcs:enable
	unset( $_SERVER['HTTP_X_SN_AUTH_NONCE'] ); // Signed answers belong to the sign-in address (inc/login-auth-outcomes.php).
	if ( ! headers_sent() ) {
		array_map( 'header', sn_login_serve_form_headers() );
	}
	// Core's login_header() reads these as globals (sn_login_handle_request() says why).
	global $error, $interim_login, $action; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- core's own documented globals.
	require_once ABSPATH . 'wp-login.php';
	exit;
}
add_action( 'wp_loaded', 'sn_login_serve_confirmaction', 11 );
