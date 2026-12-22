<?php
/**
 * Signal & Noise — WordPress hardening at the theme layer.
 *
 * Follows WordPress's hardening documentation
 * (https://wordpress.org/documentation/article/hardening-wordpress/).
 *
 * What this module does:
 *
 *   1. Emits Permissions-Policy, which switches off the browser features the
 *      site does not use (camera, mic, geolocation, payment, usb).
 *
 *   2. (Retired 2026-10-24.) The signed-out users routes are
 *      inc/rest-hardening.php alone: it drops them from rest_endpoints, so
 *      core answers rest_no_route (404).
 *
 *   3. Disables XML-RPC at the WP layer, and answers a front-end request
 *      that names an author with the theme's 404 when the visitor is not
 *      signed in.
 *
 * Filterable so individual hardenings can be reverted without editing
 * this file:
 *   - sn_security_permissions_policy (default true)
 *   - sn_security_block_author_enum  (default true)
 *   - sn_security_disable_xmlrpc     (default true)
 *
 * @package SignalNoise
 * @since 7.2.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emit Permissions-Policy: the browser features the site does not use are off.
 */
add_action( 'send_headers', function() {
	if ( ! apply_filters( 'sn_security_permissions_policy', true ) ) {
		return;
	}
	if ( headers_sent() ) {
		return;
	}
	// Lock features the site doesn't use. Expand this list if a future
	// feature legitimately needs one of them.
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()' );
} );

/**
 * Answer a front-end request that names an author with the theme's 404 when the
 * visitor is not signed in. One rule for every address form: the parameter on
 * any page, the author archive with its pages and feeds, and a form body all
 * arrive here as query vars, before the main query runs.
 *
 * array( 'error' => '404' ) is the query core sets when no rewrite rule matches.
 * The rule asks whether the var is present, never what it holds. A REST request
 * is known here by its route, because core defines REST_REQUEST after this
 * filter.
 *
 * @param array $query_vars Query vars of the request.
 * @return array
 */
function sn_security_author_query_404( $query_vars ) {
	if ( ! isset( $query_vars['author'] ) && ! isset( $query_vars['author_name'] ) ) {
		return $query_vars;
	}
	if ( ! empty( $query_vars['rest_route'] ) || is_user_logged_in() || ! apply_filters( 'sn_security_block_author_enum', true ) ) {
		return $query_vars;
	}
	return array( 'error' => '404' );
}
add_filter( 'request', 'sn_security_author_query_404' );

/**
 * Disable XML-RPC and pingbacks.
 *
 *   - `xmlrpc_enabled` filter: per core's own docblock
 *     (wp_xmlrpc_server::set_is_enabled()) this switches off only the
 *     methods that require authentication. It does not control pingbacks.
 *   - `xmlrpc_methods` filter: removes every method in core's map,
 *     pingback.ping among them. That is what covers the methods
 *     `xmlrpc_enabled` leaves on.
 *   - `pings_open` filter: answers false for every post. This overrides
 *     Settings > Discussion and each post's own ping_status, and neither
 *     screen shows it. Trackbacks close too: wp-trackback.php asks
 *     pings_open(). No `pingback_url` filter is registered here.
 *
 * Belt + suspenders: the .htaccess / nginx layer should also block
 * /xmlrpc.php for total coverage, but those edits aren't theme-owned.
 */
add_filter( 'xmlrpc_enabled', function( $enabled ) {
	return apply_filters( 'sn_security_disable_xmlrpc', true ) ? false : $enabled;
} );

add_filter( 'xmlrpc_methods', function( $methods ) {
	return apply_filters( 'sn_security_disable_xmlrpc', true ) ? array() : $methods;
}, 99 );

add_filter( 'pings_open', function( $open ) {
	return apply_filters( 'sn_security_disable_xmlrpc', true ) ? false : $open;
}, 99 );

add_action( 'wp', function() {
	if ( ! apply_filters( 'sn_security_disable_xmlrpc', true ) ) {
		return;
	}
	// Core sets X-Pingback in WP::send_headers() only for a singular post
	// where pings_open() is true, so the `pings_open` filter above already
	// keeps it from being set. `xmlrpc_enabled` plays no part in that header.
	// This call is a fallback for a later filter that reopens pings.
	header_remove( 'X-Pingback' );
} );
