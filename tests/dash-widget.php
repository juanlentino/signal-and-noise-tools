<?php
/**
 * Tests: the consolidated "Signal & Noise" dashboard widget on index.php.
 *
 * v11.30.0 folds FOUR boxes into one — Login defense, Analytics Overview,
 * Analytics Top content and S&N Health — the same move v8.3.0 made when it
 * folded S&N Uptime into S&N Health ("one 'is everything okay' surface instead
 * of a fifth dashboard box", owner call 2026-07-02). Removal guards below keep
 * them gone, exactly as tests/uptime-status-widget.php keeps that one gone.
 *
 * THE HARD CONSTRAINT IS ZERO COST. index.php renders on every admin login, so
 * this render performs no HTTP and no scan. The test counts both.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }

$GLOBALS['__actions'] = array(); $GLOBALS['__widgets'] = array();
$GLOBALS['__http_calls'] = 0; $GLOBALS['__scans'] = 0; $GLOBALS['__uptime_calls'] = 0; $GLOBALS['__cap'] = 'manage_options';

function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $h ][] = $cb; }
$GLOBALS['__styles'] = array();
function wp_enqueue_style( $h, $src = '', $deps = array(), $ver = null ) { $GLOBALS['__styles'][ $h ] = $src; }
if ( ! defined( 'SNT_URL' ) ) { define( 'SNT_URL', 'https://x.test/wp-content/plugins/snt/' ); }
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', '11.30.2-test' ); }
function wp_add_dashboard_widget( $id, $title, $cb ) { $GLOBALS['__widgets'][ $id ] = array( $title, $cb ); }
function current_user_can( $c ) { return 'manage_options' === $GLOBALS['__cap'] ? true : ( 'view_stats' === $c ); }
function wp_remote_get( $u, $a = array() ) { $GLOBALS['__http_calls']++; return array(); }
function wp_remote_post( $u, $a = array() ) { $GLOBALS['__http_calls']++; return array(); }
function sn_health_run_scan() { $GLOBALS['__scans']++; return array(); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_html__( $t, $d = '' ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function __( $t, $d = '' ) { return $t; }
function _n( $s, $p, $n, $d = '' ) { return 1 === (int) $n ? $s : $p; }
function admin_url( $p = '' ) { return '/wp-admin/' . $p; }
require __DIR__ . '/../inc/admin-glance.php';
require __DIR__ . '/../inc/dash-verdict.php';
// Drive the REAL card sources rather than stubbing sn_dash_widget_cards() —
// a stub of the unit under test would assert nothing about it.
function sn_health_last_scan() { return array( 'scanned_at' => 1000, 'checks' => array() ); }
function sn_health_finding_total( $scan ) { return 0; }
function snt_cron_summary_for_localize() { return array( 'total' => 64, 'sn_count' => 12, 'orphans' => 0, 'state' => 'ok', 'note' => '' ); }
require __DIR__ . '/../inc/dash-signals.php';
// A stub measurement source — the widget must not require the whole
// analytics stack to be loadable in order to render.
function snt_dashboard_measurement_data() { return array(
	'views_7d' => 128, 'views_delta' => 39, 'views_prior' => 89,
	'search_clicks' => 5, 'search_clicks_days' => 28, 'search_impressions' => 1240,
	'anchored' => 33, 'anchored_total' => 33, 'citations' => 0,
	'views_strict' => array( 'visitor_days' => null, 'views' => 120, 'removed' => array( 'visitor_days' => 2, 'views' => 8 ), 'removed_no_engagement' => array( 'visitor_days' => 2, 'views' => 2 ), 'window' => array( 'from' => '2026-11-04', 'through' => '2026-11-10', 'partial' => false ) ),
); }
require __DIR__ . '/../inc/analytics-strict-human.php';
require __DIR__ . '/../inc/dash-widget.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function fire() { $GLOBALS['__widgets'] = array(); foreach ( $GLOBALS['__actions']['wp_dashboard_setup'] ?? array() as $cb ) { $cb(); } }
echo "the consolidated dashboard widget\n\n";

fire();

// ── ONE BOX ─────────────────────────────────────────────────────────────────
ok( isset( $GLOBALS['__widgets']['sn_dashboard'] ), 'the consolidated widget registers' );
ok( 1 === count( $GLOBALS['__widgets'] ), 'AND IT IS THE ONLY ONE THIS MODULE ADDS' );

// ── REMOVAL GUARDS — the four folded boxes stay gone ────────────────────────
echo "\nRemoval guards (v11.30.0 consolidation)\n";
// The analytics boxes' module (inc/analytics-widget.php) kept only a token
// enqueue nothing on index.php read, so the file itself is gone.
foreach ( array( 'sn_plausible_snapshot', 'sn_plausible_pages' ) as $id ) {
	ok( ! isset( $GLOBALS['__widgets'][ $id ] ), "no $id widget registered any more" );
}
ok( ! file_exists( __DIR__ . '/../inc/analytics-widget.php' ), 'inc/analytics-widget.php no longer exists (its last enqueue loaded a sheet nothing on index.php used)' );
// The fourth box's module (inc/site-health-widget.php) registered nothing since
// 11.30.0 and nothing called its render; the file itself is gone, not just the
// registration, so its guard is the file's absence.
ok( ! isset( $GLOBALS['__widgets']['sn_site_health'] ), 'no sn_site_health widget registered any more' );
ok( ! file_exists( __DIR__ . '/../inc/site-health-widget.php' ), 'inc/site-health-widget.php no longer exists (a module with no caller since 11.30.0)' );
// Same for the login-defense box: its module registered nothing since 11.30.0
// and nothing called its render, so the guard is the file's absence.
ok( ! isset( $GLOBALS['__widgets']['sn_login_defense'] ), 'no sn_login_defense widget registered any more' );
ok( ! file_exists( __DIR__ . '/../inc/login-defense-widget.php' ), 'inc/login-defense-widget.php no longer exists (a module with no caller since 11.30.0)' );

// ── ZERO COST. index.php renders on every admin login. ──────────────────────
echo "\nZero-cost render\n";
$GLOBALS['__http_calls'] = 0; $GLOBALS['__scans'] = 0;
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); $html = ob_get_clean();
ok( 0 === $GLOBALS['__http_calls'], 'THE RENDER MAKES ZERO HTTP CALLS' );
ok( 0 === $GLOBALS['__scans'], 'AND NEVER TRIGGERS A SCAN — it reads the cached scan only' );
ok( '' !== trim( $html ), 'it renders something' );

// ── the verdict leads, and links through ────────────────────────────────────
echo "\nContent\n";
ok( false !== strpos( $html, 'sn-dw' ), 'it uses its own markup vocabulary' );
ok( false !== strpos( $html, 'holding' ) || false !== strpos( $html, 'attention' ) || false !== strpos( $html, 'reported' ),
	'THE VERDICT LEADS — the one question a widget on the home screen should answer' );
ok( false !== strpos( $html, 'sn-theme-options' ), 'and it links through to the full screen' );

// ── capability: a stats-only user must not read admin findings ──────────────
echo "\nCapability tiers\n";
$GLOBALS['__cap'] = 'view_stats';
fire();
ok( isset( $GLOBALS['__widgets']['sn_dashboard'] ), 'a view_stats user still gets the widget (the analytics boxes it replaced were view_stats-gated)' );
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); $stats_html = ob_get_clean();
ok( false === strpos( $stats_html, 'sn-dw__exceptions' ),
	'BUT NOT THE EXCEPTION BAND — health findings and cron faults are manage_options business, and the folded Health widget was gated that way' );
$GLOBALS['__cap'] = 'manage_options';

// ── THE WIDGET MUST EARN ITS COLUMN ─────────────────────────────────────────
// v11.30.1. Shipped, this box was two lines of text sitting beside At a Glance,
// Activity, AI Status and Object Cache Pro — all of which carry real content.
// "One decision" was the right principle and the wrong amount: in a column of
// dense neighbours, restraint reads as an empty box rather than as calm.
//
// It still does NOT reproduce the full screen — a widget column is ~400px and
// the single-screen rule is what makes that layout work. It carries the verdict
// plus the evidence a glance actually needs.
echo "\nThe widget carries evidence, not just a verdict\n";
$GLOBALS['__cap'] = 'manage_options';
fire();
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); $w = ob_get_clean();

ok( false !== strpos( $w, 'sn-dw__signals' ), 'IT RENDERS SIGNALS, not just a sentence' );
ok( substr_count( $w, 'sn-dw__sig"' ) >= 4, 'at least four of them — enough to read the site at a glance' );
ok( false !== strpos( $w, 'sn-dw__sub' ), 'and a subline of standing facts under the verdict' );
ok( false !== strpos( $w, 'sn-dw__foot' ), 'and still links through to the full screen' );

// The zero-cost invariant is NOT relaxed to buy that density.
$GLOBALS['__http_calls'] = 0; $GLOBALS['__scans'] = 0;
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); ob_end_clean();
ok( 0 === $GLOBALS['__http_calls'], 'STILL ZERO HTTP — index.php renders on every admin login' );
ok( 0 === $GLOBALS['__scans'], 'STILL NO SCAN' );

// ── UPTIME MUST HAVE A CALLER ──────────────────────────────────────────────
// v8.3.0 folded S&N Uptime INTO the health widget. v11.30.0 then folded the
// health widget into THIS box but carried only its glance, so
// sn_uptime_status_health_section() was left with no production caller at all
// while its assets were still enqueued on index.php. Uptime had quietly left
// the dashboard, and the health widget's own suite (deleted with the module)
// asserted the render function still EXISTED, which stayed true the whole
// time it was unreachable.
echo "\nUptime is reachable from the box that absorbed it\n";
$GLOBALS['__uptime_calls'] = 0;
function sn_uptime_status_health_section() {
	$GLOBALS['__uptime_calls']++;
	return '<div class="sn-uw-section"><p class="sn-uw-head">Uptime</p></div>';
}
$GLOBALS['__caps'] = null; // unused here; the box gates on current_user_can()
fire();
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); $up = ob_get_clean();
ok( $GLOBALS['__uptime_calls'] > 0, 'THE BOX CALLS THE UPTIME SECTION — existence is not reachability' );
ok( false !== strpos( $up, 'sn-uw-section' ), 'and its markup lands in the rendered box' );

// ── THE WIDGET'S CSS MUST ACTUALLY REACH index.php ──────────────────────────
// v11.30.2. The .sn-dw-* rules were written into assets/admin.css, which is
// enqueued ONLY on S&N page hooks. On the WordPress home dashboard the widget
// therefore rendered completely unstyled — label, number and comparison running
// together on one line. Shipping CSS to a screen that never loads it is the
// same class of bug as the localize carrier that was never enqueued (v11.29.1).
echo "\nStylesheet reaches the screen that renders the widget\n";
$GLOBALS['__styles'] = array();
foreach ( $GLOBALS['__actions']['admin_enqueue_scripts'] ?? array() as $cb ) { $cb( 'index.php' ); }
ok( isset( $GLOBALS['__styles']['sn-dash-widget'] ), 'THE WIDGET STYLESHEET IS ENQUEUED ON index.php' );

$GLOBALS['__styles'] = array();
foreach ( $GLOBALS['__actions']['admin_enqueue_scripts'] ?? array() as $cb ) { $cb( 'edit.php' ); }
ok( ! isset( $GLOBALS['__styles']['sn-dash-widget'] ), 'and nowhere else — it is dead weight on every other screen' );

echo "\nStrictly human beside the presumed-human views (2026-11-11)\n";
fire();
ob_start(); call_user_func( $GLOBALS['__widgets']['sn_dashboard'][1] ); $sw = ob_get_clean();
ok( false !== strpos( $sw, '>128<' ) && false !== strpos( $sw, 'Strictly human: 120 views (8 removed: automation signals; 2 removed: no engagement recorded).' ), 'the box paints Views 128 and the strict line under it: both numbers' );
ok( false !== strpos( $sw, 'sn-dw__c sn-dw__c--wrap' ) && false !== strpos( (string) file_get_contents( __DIR__ . '/../assets/dash-widget.css' ), '.sn-dw__c--wrap { white-space: normal;' ), 'the strict line wraps, never trimmed by the column\'s ellipsis' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
