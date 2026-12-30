<?php
/**
 * cloudflare-status names the days a Cloudflare reading was not read.
 *
 * Traffic & edge says it on the screen (inc/edge-not-read.php); an agent reading
 * the same seven days over the local door gets the same sentences.
 *
 * Usage: php tests/cloudflare-status-not-read.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'SN_EDGE_ERRORS_READ_OPT', 'sn_edge_errors_read_days' );

$pass = 0;
$fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['__opt']       = array();
$GLOBALS['__record']    = null;
$GLOBALS['__abilities'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function __( $t, $d = '' ) { return $t; }
function add_action( $h, $cb ) { if ( 'wp_abilities_api_init' === $h ) { $cb(); } }
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; }
function sn_cf_monitor_read() { return $GLOBALS['__record']; }
function sn_edge_errors_reading( $days ) { return array( 'from' => '2026-12-22', 'to' => '2026-12-28', 'total' => 0, 'paths' => array(), 'paths_by_status' => array() ); }

require_once __DIR__ . '/../inc/edge-not-read.php';
require_once __DIR__ . '/../inc/abilities-cloudflare-status.php';

$quiet = array_fill_keys( array( 'totals', 'threats', 'locations', 'doors', 'errors' ), '' );
ok( $quiet === ( snt_ability_cloudflare_status()['not_read'] ?? null ), 'every reading of the seven days was read: each is an empty sentence' );

$GLOBALS['__opt'][ SN_EDGE_NOT_READ_OPT ]    = array(
	'2026-12-20' => array( 'locations' => 'HTTP 500' ), // outside the window.
	'2026-12-27' => array( 'threats' => 'HTTP 503', 'doors' => 'HTTP 503' ),
	'2026-12-28' => array( 'threats' => 'HTTP 502' ),
);
$GLOBALS['__opt'][ SN_EDGE_ERRORS_READ_OPT ] = array( '2026-12-26' => 'HTTP 504', '2026-12-27' => '' );
$want = array(
	'totals'    => '',
	'threats'   => 'Not read on 2 days in this range, last on 2026-12-28: HTTP 502.',
	'locations' => '',
	'doors'     => 'Not read on 2026-12-27: HTTP 503.',
	'errors'    => 'Not read on 2026-12-26: HTTP 504.',
);
ok( $want === ( snt_ability_cloudflare_status()['not_read'] ?? null ), 'the days that were not read, with the reason, in the words the screen uses' );
$GLOBALS['__record'] = array( 'configured' => true, 'fetched_at' => 1, 'token' => null, 'zone' => null, 'firewall' => null );
ok( $want === ( snt_ability_cloudflare_status()['not_read'] ?? null ), 'with a stored monitor record too' );
ok( array() === array_diff( array_keys( snt_ability_cloudflare_status() ), array_keys( $GLOBALS['__abilities']['signal-noise/cloudflare-status']['output_schema']['properties'] ) ), 'the schema declares every field the answer carries' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
