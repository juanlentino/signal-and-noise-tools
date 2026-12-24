<?php
/**
 * Tests: every feed stays reachable but out of the index.
 *
 * Pins: a feed gets X-Robots-Tag: noindex, follow; an ordinary page gets no
 * such header, no noindex in its robots meta, and keeps its canonical.
 *
 * Loads the REAL inc/seo.php; only WordPress is faked.
 *
 * @package SignalNoiseTools
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

$GLOBALS['V'] = array( 'type' => '', 'feed' => false );
$GLOBALS['__actions'] = array();

function is_singular( $t = '' ) {
	$type = $GLOBALS['V']['type'];
	if ( '' === $type ) {
		return false;
	}
	return '' === $t || in_array( $type, (array) $t, true );
}
function is_feed( $f = '' ) { return (bool) $GLOBALS['V']['feed']; }
function get_queried_object() { return '' === $GLOBALS['V']['type'] ? null : (object) array( 'ID' => 9, 'post_type' => $GLOBALS['V']['type'] ); }
function get_permalink( $p = null ) { return 'https://example.com/about/'; }
function get_post_meta( $id, $k = '', $s = false ) { return ''; }
function get_query_var( $k, $d = '' ) { return $d; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function is_front_page() { return false; }
function is_page( $s = '' ) { return false; }
function is_home() { return false; }
function is_tag() { return false; }
function is_404() { return false; }
function sn_setting( $p, $d = null ) { return $d; }
function get_the_title( $p = null ) { return 'Title'; }
function get_bloginfo( $k = '' ) { return 'Site'; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function apply_filters( $hook, $value, ...$args ) { return $value; }
function apply_filters_deprecated( $tag, $args ) { return $args[0]; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['__actions'][ $tag ][] = array( $cb, $prio ); }
function add_filter( $tag, $cb, $prio = 10 ) { $GLOBALS['__actions'][ $tag ][] = array( $cb, $prio ); }
function remove_action() {}

require __DIR__ . '/../inc/seo.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "Group: ordinary pages are untouched\n";
$GLOBALS['V'] = array( 'type' => 'page', 'feed' => false );
ok( ! in_array( 'noindex', sn_seo_robots_directives(), true ), 'an ordinary page is not noindex' );
list( , , $url ) = sn_seo_meta_for_current_view();
ok( 'https://example.com/about/' === $url, 'an ordinary page keeps its canonical' );

echo "\nGroup: wiring\n";
$hooked = false;
foreach ( $GLOBALS['__actions']['wp_headers'] ?? array() as $h ) {
	$hooked = $hooked || 'sn_seo_robots_header_filter' === $h[0];
}
ok( $hooked, 'the header rides core wp_headers, so a feed 304 carries it too (tests/feed-conditional-get.php runs core)' );
$GLOBALS['V'] = array( 'type' => '', 'feed' => true );
ok( array( 'X-Robots-Tag' => 'noindex, follow' ) === sn_seo_robots_header_filter( array() ), 'a feed (/feed/, /notes/feed/, tag, page and /feed/json/ alike: is_feed()) gets noindex, follow' );
$GLOBALS['V'] = array( 'type' => 'page', 'feed' => false );
ok( array( 'ETag' => '"x"' ) === sn_seo_robots_header_filter( array( 'ETag' => '"x"' ) ), 'an ordinary page: no X-Robots-Tag, core headers untouched' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
