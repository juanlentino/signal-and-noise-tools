<?php
/**
 * S&N Analytics host: capture one shared report renderer for the window.
 *
 * TWO THINGS ARE LENT, not one. A renderer reads `$_GET` (the nine `sn_*`
 * params), and it also builds every link it prints on
 * `add_query_arg( array() )`, which is `$_SERVER['REQUEST_URI']`. A dispatch's
 * REQUEST_URI is the REST route, so lending only the query would leave every
 * tab and pill pointing at `/wp-json/…`, which the rewrite reads as an
 * external link and leaves clickable. Both are put back in a `finally`.
 *
 * @package SignalNoiseTools
 */

namespace SignalNoise\OpenStationHost\Analytics;

// Direct access, unless a standalone host is booting on bare PHP.
if ( ! defined( 'ABSPATH' ) ) {
	defined( 'OPENSTATION_STANDALONE' ) || exit;
}

/**
 * Run a renderer under the query AND the request URI it would have had.
 *
 * @param array<string,string> $get The `$_GET` from `snt_os_analytics_get()`.
 * @param callable $paint Report renderer.
 * @return string The HTML the renderer echoed.
 */
function capture( array $get, callable $paint ) {
	$uri = \snt_os_analytics_request_uri( $get );
	$had = array_key_exists( 'REQUEST_URI', $_SERVER );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Read ONLY to put back byte-for-byte; sanitizing it here would change what the dispatch is restored to, which is the bug this line prevents.
	$prev = $had ? $_SERVER['REQUEST_URI'] : null;
	if ( '' !== $uri ) {
		$_SERVER['REQUEST_URI'] = $uri;
	}
	try {
		return \snt_os_host_capture( $paint, $get );
	} finally {
		if ( '' !== $uri ) {
			if ( $had ) {
				$_SERVER['REQUEST_URI'] = $prev;
			} else {
				unset( $_SERVER['REQUEST_URI'] );
			}
		}
	}
}
