<?php
/**
 * Standalone test: GitHub Actions runs client, outbound hardening and cache.
 * Run: php tests/github-actions-api.php
 *
 * Pins the v8.7.1 outbound-hardening convention (redirection => 0) on the
 * workflow-runs fetch, which carries the SNT_GITHUB_TOKEN bearer when
 * configured, and the one cache entry per repository.
 *
 * @package SignalNoiseTools
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }

// --- WP stubs -------------------------------------------------------------
if ( ! function_exists( 'add_action' ) ) { function add_action( $h, $c = null, $p = 10, $a = 1 ) {} }
if ( ! function_exists( 'add_filter' ) ) { function add_filter( $h, $c = null, $p = 10, $a = 1 ) {} }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $t ) { return $t instanceof WP_Error; } }
if ( ! class_exists( 'WP_Error' ) ) { class WP_Error { public function __construct( $c = '', $m = '' ) {} } }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); } }
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://example.test' . $p; } }
if ( ! function_exists( 'esc_url_raw' ) ) { function esc_url_raw( $u ) { return $u; } }
if ( ! function_exists( 'apply_filters' ) ) { function apply_filters( $h, $v ) { return $v; } }

$GLOBALS['__site_trans'] = array();
function get_site_transient( $k ) { return $GLOBALS['__site_trans'][ $k ] ?? false; }
function set_site_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__site_trans'][ $k ] = $v; return true; }

// GitHub with 40 runs, newest first: a 304 to a request that names the ETag, as many runs as asked otherwise.
$GLOBALS['__last_args'] = array();
$GLOBALS['__requests']  = 0;
$GLOBALS['__gh_code']   = 200;
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['__last_args'] = $args;
	$GLOBALS['__requests']++;
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	$code = 200 === $GLOBALS['__gh_code'] && isset( $args['headers']['If-None-Match'] ) ? 304 : $GLOBALS['__gh_code'];
	$runs = array_map( function ( $n ) { return array( 'id' => $n ); }, range( 40, 41 - (int) $q['per_page'] ) );
	return array(
		'response' => array( 'code' => $code ),
		'headers'  => array( 'etag' => '"abc"' ),
		'body'     => 200 === $code ? json_encode( array( 'workflow_runs' => $runs ) ) : '',
	);
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? (int) ( $r['response']['code'] ?? 0 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? (string) ( $r['body'] ?? '' ) : ''; }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) ? (string) ( $r['headers'][ $h ] ?? '' ) : ''; }

require_once __DIR__ . '/../inc/github-actions-api.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "GitHub Actions runs client: outbound hardening and cache\n\n";

$GLOBALS['__site_trans'] = array(); // force a cache miss → live fetch
$GLOBALS['__last_args']  = array();
snt_gh_recent_runs( 'juanlentino/signal-and-noise-tools', 5 );
ok( ! empty( $GLOBALS['__last_args'] ), 'runs: a live fetch was issued (cache miss)' );
// Outbound-hardening convention (v8.7.1): the runs fetch carries the GitHub
// bearer token when SNT_GITHUB_TOKEN is set — forbid redirects so a 3xx can't
// forward it to an attacker-controlled host.
ok( 0 === ( $GLOBALS['__last_args']['redirection'] ?? -1 ), 'runs: request disables redirects (no GitHub token forward on a 3xx)' );
// Timeout hardening (v9.46.1): 5s bounds the cold miss on the
// dashboard/deploy surfaces.
ok( 5 === ( $GLOBALS['__last_args']['timeout'] ?? -1 ), 'runs: timeout capped at 5s' );

$repo = 'juanlentino/signal-and-noise-tools';
$ids  = function ( $count ) use ( $repo ) { return array_column( snt_gh_recent_runs( $repo, $count ), 'id' ); };

// The five minutes pass (the data entry goes; anything kept longer stays), and the dashboard asks again.
$GLOBALS['__site_trans'] = array();
$first = $ids( 5 );
foreach ( array_keys( $GLOBALS['__site_trans'] ) as $k ) {
	if ( false === strpos( $k, 'etag' ) ) { unset( $GLOBALS['__site_trans'][ $k ] ); }
}
ok( range( 40, 36 ) === $first && $first === $ids( 5 ), 'the poll after the entry expires still lists the runs' );

// #1223: a small poll and a large one, in either order, never cut each other's list.
foreach ( array( array( 1, 12 ), array( 12, 1 ) ) as $order ) {
	$GLOBALS['__site_trans'] = array();
	$GLOBALS['__requests']   = 0;
	$got = array( count( $ids( $order[0] ) ), count( $ids( $order[1] ) ) );
	ok( $order === $got && 1 === $GLOBALS['__requests'], "a poll for {$order[0]} then one for {$order[1]}: each gets its number, from one request" );
}
ok( range( 40, 29 ) === $ids( 30 ), 'a poll for more than 12 gets the 12 that are kept' );

// A failed answer is kept as an empty list, so the next poll does not ask again at once.
$GLOBALS['__site_trans'] = array();
$GLOBALS['__requests']   = 0;
$GLOBALS['__gh_code']    = 500;
ok( array() === $ids( 5 ) && array() === $ids( 5 ) && 1 === $GLOBALS['__requests'], 'a failed answer reads as no runs and is not asked again inside the window' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
