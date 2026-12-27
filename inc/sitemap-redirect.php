<?php
/**
 * Signal & Noise Tools — Sitemap URL redirect.
 *
 * WordPress core serves the sitemap at /wp-sitemap.xml. Search engines may
 * still ask for the addresses the site used before; the 301 here sends them
 * to the new one.
 *
 * Routes covered:
 *   /sitemap.xml          the main sitemap until 2026-05
 *   /sitemap_index.xml    its index variant
 *   /sitemap.xsl          its stylesheet
 *   /sitemap/             (2026-10: a Search Console 404, a guessed address)
 *
 * Added in v2.0.0 (2026-05-17).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is this request URI one of the old sitemap addresses? Pure, so it is
 * testable without the exit (tests/sitemap-redirect.php).
 *
 * @param string $uri Request URI (may carry a query string).
 * @return bool
 */
function sn_sitemap_legacy_redirect_matches( $uri ) {
	$path = wp_parse_url( (string) $uri, PHP_URL_PATH );
	if ( ! is_string( $path ) ) {
		return false;
	}

	$legacy_routes = array(
		'sitemap.xml',
		'sitemap_index.xml',
		'sitemap.xsl',
		'sitemap',
	);

	return in_array( trim( $path, '/' ), $legacy_routes, true );
}

add_action( 'init', function() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! sn_sitemap_legacy_redirect_matches( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) {
		return;
	}

	// 301 to WP core's sitemap index.
	wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 301 );
	exit;
}, 1 );
