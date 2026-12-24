<?php
/**
 * Signal & Noise Tools: SEO, every feed stays reachable but out of the index.
 *
 * Feeds keep working and keep their <link rel="alternate"> tags; the header
 * only asks search engines not to list the feed itself as a result.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * wp_headers filter: X-Robots-Tag on a feed. WP::send_headers() applies
 * wp_headers after the query (is_feed() is answered) and before it answers a
 * feed's conditional GET with a 304 and exits, so a 304 carries it too; a
 * template_redirect sender never ran on a 304.
 *
 * @param array $headers Core's headers.
 * @return array
 */
function sn_seo_robots_header_filter( $headers ) {
	if ( is_feed() ) {
		$headers['X-Robots-Tag'] = 'noindex, follow';
	}
	return $headers;
}
add_filter( 'wp_headers', 'sn_seo_robots_header_filter' );
