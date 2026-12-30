<?php
/**
 * The "Analytics read failed" diagnostic says the same sentence on both
 * twins: the classic notice (inc/analytics-admin-error.php) and the native
 * window's chrome/error painter. Code and age, never the request URL.
 *
 * Run: php tests/analytics-admin-error.php
 */

if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$GLOBALS['__err']   = null;
$GLOBALS['__admin'] = true;
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function add_filter( $h, $c, $p = 10, $a = 1 ) {}
function current_user_can( $c ) { return $GLOBALS['__admin']; }
function human_time_diff( $a, $b = 0 ) { return intdiv( $b - $a, 60 ) . ' mins'; }
function sn_analytics_last_error( $since = 0 ) { return $GLOBALS['__err']; }
function wp_admin_notice( $body, $args ) { echo '<div class="notice notice-' . $args['type'] . '">' . $body . '</div>'; }
function sn_analytics_days_not_read_line( $now = null, $why = true ) { return ( $GLOBALS['__days'] ?? '' ) . ( $why ? $GLOBALS['__why'] ?? '' : '' ); }
function snt_kit_esc( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function snt_kit_notice( $kind, $inner, $d = false ) { return '<os-notice tone="' . $kind . '">' . $inner . '</os-notice>'; }

require __DIR__ . '/../inc/analytics-admin-error.php';
require __DIR__ . '/../apps/sn-analytics/parts/painters/chrome-status.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; }
}
$classic = static function () { ob_start(); snt_analytics_render_error(); return (string) ob_get_clean(); };
$native  = static fn() => \SignalNoise\OpenStationHost\Analytics\Painters\paint_chrome_error( array() );

ok( '' === $classic() && '' === $native(), 'no stored error: neither twin paints a notice' );

$GLOBALS['__err'] = array( 'code' => 422, 'message' => 'Input was invalid', 'url' => 'https://api.cloudflare.com/client/v4/accounts/SECRETACCT/analytics_engine/sql', 'when' => time() - 180 );
$c = $classic();
$n = $native();
$sentence = 'HTTP 422, recorded 3 mins ago.';
ok( false !== strpos( $c, 'Analytics read failed.</strong> ' . $sentence ), 'classic: the code and how long ago it was recorded' );
ok( false !== strpos( $n, 'Analytics read failed.</b> ' . $sentence ), 'native: the same sentence' );
ok( false !== strpos( $c, '<br>Input was invalid' ) && false !== strpos( $n, '<br>Input was invalid' ), 'both: then the message' );
ok( false === strpos( $c . $n, 'SECRETACCT' ) && false === strpos( $c . $n, 'from' ), 'neither twin prints the request URL (it holds the account id)' );

$GLOBALS['__err'] = array( 'code' => 0, 'message' => 'timed out', 'url' => '', 'when' => 0 );
ok( 'Network error, when it was recorded is not known.' === snt_analytics_render_error_data()['detail'], 'no HTTP code and no time: "Network error" and the unknown age, in words' );

// The days that were not read outlive the five minutes of the error.
$GLOBALS['__err']  = null;
$GLOBALS['__days'] = 'Page views were not read in full for 2026-12-26 & after.';
ok( '<div class="notice notice-warning">Page views were not read in full for 2026-12-26 &amp; after.</div>' === $classic(), 'classic: the days that were not read, as a warning, with no error stored' );
ok( '<os-notice tone="warning">Page views were not read in full for 2026-12-26 &amp; after.</os-notice>' === $native(), 'native: the same sentence' );
$GLOBALS['__err'] = array( 'code' => 422, 'message' => '', 'url' => '', 'when' => time() );
ok( 2 === substr_count( $classic(), '<div class="notice' ) && 2 === substr_count( $native(), '<os-notice' ), 'with an error stored too, both notices on both twins' );

// One outage, one reason: the error notice gives it while it stands, the days line after that.
$GLOBALS['__days'] = 'Page views were not read in full for 2026-12-26.';
$GLOBALS['__why']  = ' Last try: 2026-12-29 09:58, the page-view totals were not read: HTTP 503, service unavailable.';
$GLOBALS['__err']  = array( 'code' => 503, 'message' => 'service unavailable', 'url' => '', 'when' => time() - 120 );
foreach ( array( 'classic' => $classic, 'native' => $native ) as $twin => $paint ) {
	$out = $paint();
	ok( false !== strpos( $out, 'for 2026-12-26.' ) && 1 === substr_count( $out, 'HTTP 503' ) && 1 === substr_count( $out, 'service unavailable' ), "$twin: both notices, and the code and the message once" );
}
$GLOBALS['__err'] = null;
foreach ( array( 'classic' => $classic, 'native' => $native ) as $twin => $paint ) {
	ok( false !== strpos( $paint(), 'HTTP 503, service unavailable.' ), "$twin: once the error has aged out, the days line gives the reason" );
}

$GLOBALS['__admin'] = false;
ok( '' === $classic() && '' === $native(), 'a viewer who cannot manage options sees neither twin' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
