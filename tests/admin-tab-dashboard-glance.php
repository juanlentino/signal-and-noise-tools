<?php
/**
 * Standalone test: Dashboard tab first-glance grid + attention strip
 * (Phase 1 "open and wide" redesign).
 *
 * The Dashboard now opens with a glance grid (sourced ONLY from accessors the
 * plugin already computes) and a CONDITIONAL attention strip that appears only
 * when something is off (health findings, DB overrides, cron orphans, etc.).
 * This drives snt_dashboard_glance_cards() (the conditional card builder) and
 * snt_dashboard_render_attention_strip() with stubbed accessors and asserts on
 * captured markup.
 *
 * Standalone — no PHPUnit. Run: php tests/admin-tab-dashboard-glance.php
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {


	http_response_code( 404 );
	exit;
}

$pass = 0;
$fail = 0;

// ─── WP + plugin stubs ───────────────────────────────────────────────
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return (string) $s; } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $s, $d = null ) { return (string) $s; } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return (string) $s; } }
if ( ! function_exists( 'wp_kses_post' ) ) { function wp_kses_post( $s ) { return preg_replace( '!<script\b[^>]*>.*?</script>!is', '', (string) $s ); } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); } }
if ( ! function_exists( 'human_time_diff' ) ) { function human_time_diff( $a, $b = 0 ) { return '3 hours'; } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; } }
// v8.7.0: the freshness card now reads sn_last_purge_report; default = no report → no line.
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return $d; } }

// ── Stubbed plugin accessors (the card builder is function_exists-guarded) ──
$GLOBALS['__d'] = array(
	'health'  => array(
		'scanned_at' => time() - 3600,
		'elapsed_ms' => 900,
		'checks'     => array(
			'missing_alt'  => array( 'count' => 2 ),
			'broken_links' => array( 'count' => 1 ),
		),
	),
	'ai'      => array( 'calls' => 4, 'total' => 6000, 'cost' => 0.0123 ),
	'cron'    => array( 'total' => 9, 'sn_count' => 3, 'orphans' => 0 ),
	'login'   => array( 'configured' => true, 'blocked' => 42, 'block_rate' => 18, 'top_network' => 'AS1234' ),
	'config'  => true,
	'deltas'  => array( 'views' => array( 'current' => 1204, 'previous' => 1100, 'pct' => 9, 'dir' => 'up' ) ),
	'overrides_ids' => array(),
	'prov'    => array(
		'active'     => true,
		'worker_url' => 'https://w',
		// The card reads snt_prov_anchor_overview() — each note's LATEST
		// anchor, the anchor-status ability's own source — never the
		// all-versions commit tally. One v1 pending (a new note) + one v2
		// pending (an UPDATE of a published note re-anchoring).
		'overview'   => array(
			'pending'   => array(
				array( 'post_id' => 10, 'title' => 'New note', 'version' => 1, 'bitcoin_txid' => '', 'confirmations' => null ),
				array( 'post_id' => 11, 'title' => 'Edited note', 'version' => 2, 'bitcoin_txid' => '', 'confirmations' => null ),
			),
			'confirmed' => 1,
			'total'     => 3,
		),
		'config'     => array( 'worker_url' => true ),
	),
);

function sn_health_last_scan() { return $GLOBALS['__d']['health']; }
function snt_ai_usage_summary( $days = 30 ) { return $GLOBALS['__d']['ai']; }
function snt_cron_summary_for_localize() { return $GLOBALS['__d']['cron']; }
function sn_login_defense_headline() { return $GLOBALS['__d']['login']; }
function sn_analytics_config() { return $GLOBALS['__d']['config']; }
function sn_analytics_period_deltas( $from, $to, $class = 'human' ) { return $GLOBALS['__d']['deltas']; }
// Provenance accessors (provenance-*.php not loaded here → safe to stub, no redeclare).
function sn_prov_active() { return ! empty( $GLOBALS['__d']['prov']['active'] ); }
function sn_prov_worker_url() { return (string) ( $GLOBALS['__d']['prov']['worker_url'] ?? '' ); }
function sn_prov_admin_system_status() { return $GLOBALS['__d']['prov']; }
function snt_prov_anchor_overview() { return $GLOBALS['__d']['prov']['overview']; }
// snt_dashboard_override_count() is defined inside the file under test; it calls
// get_posts() with fields=ids. Drive the override count via this stub so we
// don't redeclare the real function.
function get_posts( $a = array() ) { return $GLOBALS['__d']['overrides_ids']; }
// Deploy-status accessor the file relies on (snt_deploy_status_for is defined
// in the file; it calls these two).
function wp_get_theme( $s = null ) { return new class { public function get( $k ) { return '10.18.0'; } }; }
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', '6.42.0' ); }
function apply_filters( $t, $v = null ) { return $v; }

// v12.10.0 seam: the Analytics screen moved to its own top-level menu and its
// URL is now an accessor owned by inc/analytics-dashboard-page.php. Placed
// immediately before the requires — an earlier version of this stub landed
// inside the non-CLI guard block above, which never executes under `php
// tests/...`, so the function stayed undefined and the suite fataled.
if ( ! function_exists( 'snt_analytics_page_url' ) ) {
	function snt_analytics_page_url( $args = array() ) {
		$url = 'https://example.test/wp-admin/admin.php?page=sn-analytics';
		if ( is_array( $args ) && array() !== $args ) {
			foreach ( $args as $k => $v ) { $url .= '&' . $k . '=' . $v; }
		}
		return $url;
	}
}

require_once __DIR__ . '/../inc/health-summary.php'; // real finding-total accessor the glance card + attention strip now share
require_once __DIR__ . '/../inc/admin-glance.php';
if ( ! function_exists( '_n' ) ) { function _n( $s, $pl, $n, $d = '' ) { return 1 === (int) $n ? $s : $pl; } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
if ( ! function_exists( 'get_user_meta' ) ) { function get_user_meta( $u, $k, $s = false ) { return $s ? '' : array(); } }
require_once __DIR__ . '/../inc/dash-zones.php';          // v11.28.0: zone contract + renderer
// v11.29.1: the console — band + rail + stage.
require_once __DIR__ . '/../inc/dash-trend.php';
require_once __DIR__ . '/../inc/dash-ops-render.php';
require_once __DIR__ . '/../inc/dash-console.php';
require_once __DIR__ . '/../inc/dash-zone-fleet.php';     // v11.28.0
require_once __DIR__ . '/../inc/dash-zone-measurement.php'; // v11.28.0: the five figures + strip
// v11.28.0: split out of admin-tab-dashboard.php.
require_once __DIR__ . '/../inc/dash-deploy-rows.php';
require_once __DIR__ . '/lib/admin-post-url-stub.php';
require_once __DIR__ . '/lib/wp-admin-notice-stub.php'; // 17.4.4: every classic notice is wp_admin_notice() (#1618).
require_once __DIR__ . '/../inc/dash-verdict.php';      // v11.30.0: the shared verdict
require_once __DIR__ . '/../inc/dash-signals.php';      // v11.30.0: signals with comparisons
require_once __DIR__ . '/../inc/dash-systems.php';      // v11.30.0: the systems grid
require_once __DIR__ . '/../inc/dash-ops-panels.php';    // v11.30.0: the wall's panels
require_once __DIR__ . '/../inc/admin-tab-dashboard.php';

function dg_contains( $h, $n, $msg ) {
	global $pass, $fail;
	if ( false !== strpos( $h, $n ) ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Missing: $n\n"; }
}
function dg_absent( $h, $n, $msg ) {
	global $pass, $fail;
	if ( false === strpos( $h, $n ) ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Unexpectedly present: $n\n"; }
}
function dg_assert( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n"; }
}

$theme  = snt_deploy_status_for( 'theme' );
$plugin = snt_deploy_status_for( 'plugin' );

// ─── Test A: card builder emits the expected cards ───────────────────
echo "Test A: glance card builder (all sources available)\n";
$cards = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$labels = array_map( function ( $c ) { return $c['label'] ?? ''; }, $cards );
dg_assert( in_array( 'Theme', $labels, true ), 'includes a Theme card' );
dg_assert( in_array( 'Plugin', $labels, true ), 'includes a Plugin card' );
dg_assert( in_array( 'Health', $labels, true ), 'includes a Health card (sn_health_last_scan present)' );
dg_assert( in_array( 'AI spend 30d', $labels, true ), 'includes an AI spend card (snt_ai_usage_summary present)' );
dg_assert( in_array( 'Cron', $labels, true ), 'includes a Cron card (snt_cron_summary_for_localize present)' );
// v11.28.0: the Login blocks card is CUT. The Security tab already owns it and
// it has read 0 since it shipped, so it fails the earning rule on both counts.
dg_assert( ! in_array( 'Login blocks 7d', $labels, true ), 'LOGIN BLOCKS IS CUT — the Security tab owns it' );
dg_assert( in_array( 'Views 7d', $labels, true ), 'includes a Views card (analytics configured)' );
$card_ids = array_filter( array_map( static function ( $c ) { return is_array( $c ) ? (string) ( $c['id'] ?? '' ) : ''; }, $cards ) );
dg_assert( ! in_array( 'Caches', $labels, true ) && array() === $card_ids, 'NO Caches card: the wall carries no always-on cache readout, and no card waits on a script to fill it' );
dg_assert( in_array( 'Provenance', $labels, true ), 'includes a Provenance card (configured)' );

// Grouped order: release/integrity then runtime/audience. v11.28.0 drops the
// Login blocks slot; the rest of the deliberate reading order is unchanged.
$expected_order = array( 'Theme', 'Plugin', 'Deploys', 'Provenance', 'Health', 'Cron', 'Views 7d', 'AI spend 30d' );
dg_assert( $labels === $expected_order, 'cards render in the grouped order (release/integrity, then runtime/audience)' );

// Provenance card content: confirmed count + pending pill.
$prov_card = null;
foreach ( $cards as $c ) { if ( 'Provenance' === ( $c['label'] ?? '' ) ) { $prov_card = $c; break; } }
dg_assert( null !== $prov_card && '1 confirmed' === ( $prov_card['value'] ?? '' ), 'Provenance value = confirmed count ("1 confirmed")' );
dg_assert( null !== $prov_card && 'warn' === ( $prov_card['pill']['kind'] ?? '' ) && false !== strpos( (string) ( $prov_card['pill']['text'] ?? '' ), '1 pending' ), 'Provenance pill names the NEW-note pending count (warn)' );
dg_assert( null !== $prov_card && false !== strpos( (string) ( $prov_card['pill']['text'] ?? '' ), '1 update anchoring' ), 'Provenance pill names an in-flight UPDATE of a published note separately (version >= 2)' );

// pending = 0 → ok "all anchored".
$GLOBALS['__d']['prov']['overview']['pending'] = array();
$cards_anch = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$prov_anch  = null;
foreach ( $cards_anch as $c ) { if ( 'Provenance' === ( $c['label'] ?? '' ) ) { $prov_anch = $c; break; } }
dg_assert( null !== $prov_anch && 'ok' === ( $prov_anch['pill']['kind'] ?? '' ) && 'all anchored' === ( $prov_anch['pill']['text'] ?? '' ), 'Provenance pill = "all anchored" (ok) when nothing pending' );
$GLOBALS['__d']['prov']['overview']['pending'] = array( array( 'post_id' => 10, 'title' => 'New note', 'version' => 1 ) ); // restore

// The grid renders via sn_admin_glance_grid.
ob_start();
sn_admin_glance_grid( $cards );
$grid = ob_get_clean();
dg_contains( $grid, '<div class="sn-glance">', 'cards render through the glance grid helper' );
dg_contains( $grid, '42', 'login blocks value (42) rendered' );

// ─── Test B: a missing accessor OMITS its card (never fabricated) ────
echo "\nTest B: absent accessor omits its card\n";
// Re-evaluate the builder behaviour: with login NOT configured, no login card.
$GLOBALS['__d']['login'] = array( 'configured' => false, 'blocked' => 0, 'block_rate' => 0, 'top_network' => '' );
$cards_b = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$labels_b = array_map( function ( $c ) { return $c['label'] ?? ''; }, $cards_b );
dg_assert( ! in_array( 'Login blocks 7d', $labels_b, true ), 'login card omitted when not configured' );
// Analytics not configured → no Views card.
$GLOBALS['__d']['config'] = false;
$cards_b2 = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$labels_b2 = array_map( function ( $c ) { return $c['label'] ?? ''; }, $cards_b2 );
dg_assert( ! in_array( 'Views 7d', $labels_b2, true ), 'views card omitted when analytics not configured' );
// Provenance not configured (empty worker_url) → no Provenance card.
$GLOBALS['__d']['prov']['worker_url'] = '';
$cards_bp  = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$labels_bp = array_map( function ( $c ) { return $c['label'] ?? ''; }, $cards_bp );
dg_assert( ! in_array( 'Provenance', $labels_bp, true ), 'Provenance card omitted when the worker is not configured' );
$GLOBALS['__d']['prov']['worker_url'] = 'https://w';
// Restore.
$GLOBALS['__d']['login']  = array( 'configured' => true, 'blocked' => 42, 'block_rate' => 18, 'top_network' => 'AS1234' );
$GLOBALS['__d']['config'] = true;

// ─── Test C: attention strip ABSENT when nothing is off ──────────────
echo "\nTest C: attention strip hidden when all clear\n";
$GLOBALS['__d']['health']['checks'] = array( 'missing_alt' => array( 'count' => 0 ) );
$GLOBALS['__d']['cron']['orphans']  = 0;
ob_start();
snt_dashboard_render_attention_strip( array() /* runs */, 0 /* overrides */ );
$strip_clear = ob_get_clean();
dg_assert( '' === trim( $strip_clear ), 'no attention strip when nothing is off' );

// ─── Test D: attention strip SHOWN when something is off ─────────────
echo "\nTest D: attention strip shown on findings / overrides / orphans\n";
$GLOBALS['__d']['health']['checks'] = array( 'missing_alt' => array( 'count' => 3 ) );
ob_start();
snt_dashboard_render_attention_strip( array(), 5 /* overrides */ );
$strip = ob_get_clean();
dg_assert( '' !== trim( $strip ), 'attention strip renders when something is off' );
dg_contains( $strip, 'notice-warning', 'attention strip uses a warning treatment' );
dg_contains( $strip, '5', 'attention strip mentions the override count' );

// ─── Test D2: attention strip STALE-SCAN branch ──────────────────────
// 0 findings, 0 orphans, 0 overrides — the ONLY trigger is a scan older than
// the health cache TTL (defaults to DAY_IN_SECONDS when the const is absent).
echo "\nTest D2: attention strip — stale-scan branch\n";
$GLOBALS['__d']['health'] = array(
	'scanned_at' => time() - ( DAY_IN_SECONDS + 1 ),
	'elapsed_ms' => 900,
	'checks'     => array( 'missing_alt' => array( 'count' => 0 ) ),
);
$GLOBALS['__d']['cron']['orphans'] = 0;
ob_start();
snt_dashboard_render_attention_strip( array() /* runs */, 0 /* overrides */ );
$strip_stale = ob_get_clean();
dg_assert( '' !== trim( $strip_stale ), 'attention strip renders when the scan is stale' );
dg_contains( $strip_stale, 'stale', 'stale-scan message is surfaced' );
// And a FRESH scan with 0 findings/orphans/overrides shows nothing.
$GLOBALS['__d']['health']['scanned_at'] = time() - 60;
ob_start();
snt_dashboard_render_attention_strip( array(), 0 );
$strip_fresh = ob_get_clean();
dg_assert( '' === trim( $strip_fresh ), 'a fresh clean scan does not trigger the strip' );

// ─── Test D3: attention strip FAILED-DEPLOY branch ───────────────────
echo "\nTest D3: attention strip — failed-deploy branch\n";
$GLOBALS['__d']['health'] = array(
	'scanned_at' => time() - 60,
	'elapsed_ms' => 900,
	'checks'     => array( 'missing_alt' => array( 'count' => 0 ) ),
);
$failed_runs = array(
	array( 'status' => 'completed', 'conclusion' => 'failure' ),
);
ob_start();
snt_dashboard_render_attention_strip( $failed_runs, 0 );
$strip_deploy = ob_get_clean();
dg_assert( '' !== trim( $strip_deploy ), 'attention strip renders when a recent deploy failed' );
dg_contains( $strip_deploy, 'deploy failed', 'failed-deploy message is surfaced' );
// A successful run does NOT trigger the failed-deploy item.
ob_start();
snt_dashboard_render_attention_strip( array( array( 'status' => 'completed', 'conclusion' => 'success' ) ), 0 );
$strip_ok_run = ob_get_clean();
dg_assert( '' === trim( $strip_ok_run ), 'a successful deploy does not trigger the strip' );

// ─── Test D4: glance Health card — no-scan (null) path ───────────────
echo "\nTest D4: glance Health card when sn_health_last_scan returns null\n";
$GLOBALS['__d']['health'] = null;
$cards_noscan = snt_dashboard_glance_cards( $theme, $plugin, array(), '—' );
$health_card  = null;
foreach ( $cards_noscan as $c ) {
	if ( 'Health' === ( $c['label'] ?? '' ) ) { $health_card = $c; break; }
}
dg_assert( null !== $health_card, 'a Health card is still emitted when no scan has run' );
dg_assert( null !== $health_card && 'no scan' === ( $health_card['value'] ?? '' ), 'no-scan Health card reads "no scan"' );
dg_assert( null !== $health_card && 'warn' === ( $health_card['pill']['kind'] ?? '' ), 'no-scan Health card carries a warn pill' );
// Restore a healthy scan for Test E.
$GLOBALS['__d']['health'] = array(
	'scanned_at' => time() - 3600,
	'elapsed_ms' => 900,
	'checks'     => array( 'missing_alt' => array( 'count' => 0 ) ),
);

// ─── Test E: full tab render still works + opens with the glance grid ─
echo "\nTest E: full dashboard render includes the glance grid\n";
function current_user_can( $c ) { return true; }
function wp_nonce_field( $a = -1 ) { echo '<input type="hidden" name="_wpnonce">'; }
function wp_nonce_url( $u, $a = -1, $n = '_wpnonce' ) { return $u . '&_n=1'; }
function esc_attr__( $s, $d = null ) { return (string) $s; }
ob_start();
snt_dashboard_tab_render();
$tab = ob_get_clean();
// v11.30.0: the tab opens with the SCREEN — verdict first, then the evidence.
// The left rail is gone; the same cards render as a systems grid, which is what
// lets a healthy screen be monochrome (a rail row per card meant a state dot
// per card, and seventeen green dots make green meaningless).
dg_contains( $tab, 'sn-scr__verdict', 'THE TAB OPENS WITH THE VERDICT — one page, one decision' );
dg_contains( $tab, 'sn-scr__systems', 'the systems grid renders' );
dg_contains( $tab, '<div class="sn-sys"', 'one cell per card, at rest, not behind a disclosure' );
dg_assert( false === strpos( $tab, '<details class="sn-dash-zone' ), 'NOTHING ON THE SCREEN COLLAPSES — the v11.28.0 zones stay gone' );
dg_assert( false === strpos( $tab, 'sn-rail__row' ), 'and the v11.29.1 rail stays gone too' );

// The signals never collapse, so they are always in the markup — and each one
// carries a comparison slot, because a bare number cannot be judged.
dg_contains( $tab, 'sn-scr__signals', 'v11.30.0: the five signals render' );
dg_contains( $tab, 'sn-sig__compare', 'EVERY SIGNAL CARRIES ITS COMPARISON SLOT' );
// Search Console is not wired here, so its signal MUST read unknown, not 0.
dg_assert( false !== strpos( $tab, 'sn-sig--unmeasured' ),
	'AN UNWIRED SIGNAL RENDERS UNMEASURED, NOT ZERO' );

echo "\nTest Z: v9.54.0 — an \"unknown\" version card must say WHY\n";
// THE INCIDENT (2026-07-16): both cards showed a red "unknown" and nothing
// anywhere said why. A dead SNT_GITHUB_TOKEN (401), a rate limit (403), a
// deleted repo (404) and a 5s timeout were indistinguishable on screen. The
// pill is the alarm; without a reason it's an alarm with no address.
$why = 'GitHub rejected the credential (401) — SNT_GITHUB_TOKEN in wp-config.php is invalid, expired, or revoked';

$unknown_card = snt_dashboard_version_card( 'Plugin', array(
	'current' => '9.53.1',
	'latest'  => '',
	'state'   => 'unknown',
	'reason'  => $why,
) );
dg_assert( 'unknown' === ( $unknown_card['pill']['text'] ?? '' ), 'an unresolved fetch still reads "unknown" (pill unchanged)' );
dg_assert( 'err' === ( $unknown_card['pill']['kind'] ?? '' ), 'and still renders as an error pill' );
dg_contains( (string) ( $unknown_card['meta_html'] ?? '' ), '401', 'the card now carries the REASON, not just the alarm' );
dg_contains( (string) ( $unknown_card['meta_html'] ?? '' ), 'SNT_GITHUB_TOKEN', 'the reason names the exact constant to rotate' );

// A healthy card must stay clean — the reason line is an exception surface, not
// permanent furniture on a working dashboard.
$ok_card = snt_dashboard_version_card( 'Plugin', array(
	'current' => '9.53.1',
	'latest'  => '9.53.1',
	'state'   => 'ok',
	'reason'  => '',
) );
dg_assert( ! isset( $ok_card['meta_html'] ), 'an up-to-date card renders NO reason line (no permanent clutter)' );

// An unknown state with no recorded reason must not print an empty line.
$bare = snt_dashboard_version_card( 'Theme', array(
	'current' => '10.42.2',
	'latest'  => '',
	'state'   => 'unknown',
) );
dg_assert( ! isset( $bare['meta_html'] ), 'unknown with no recorded reason degrades to the old bare card (no empty meta line)' );

// snt_deploy_status_for() must never leak a reason onto a resolved package:
// a stale error from an hour ago must not caption a card that just succeeded.
dg_assert( '' === ( $theme['reason'] ?? 'MISSING' ), 'deploy_status_for always returns a reason key (empty when there is nothing to say)' );

// ─── the warming worker card opts out of leading (v11.16.0) ───
//
// The sort's own suite covers the RULE; this covers the WIRING, which is the
// half that was missing: tests/admin-glance.php passes with or without the
// dashboard setting the flag, because it drives the sort directly. Without an
// assertion here, the fix could be reverted in this file and every suite would
// still be green.
echo "\nwarming worker card\n";
$cold = snt_dashboard_worker_card( array(
	'label'  => 'Provenance edge',
	'live'   => '',
	'latest' => '1.10.3',
	'state'  => 'unknown',
	'reason' => 'warming',
) );
dg_assert( 'warn' === ( $cold['pill']['kind'] ?? '' ), 'a cold probe is amber — unknown, not healthy and not broken' );
dg_assert( isset( $cold['attention'] ) && false === $cold['attention'], 'and it declines to lead: a purge clears every worker transient at once, so four cold caches must not outrank a real finding' );

$hot = snt_dashboard_worker_card( array(
	'label'  => 'Provenance edge',
	'live'   => '1.10.3',
	'latest' => '1.10.3',
	'state'  => 'ok',
	'reason' => '',
) );
dg_assert( ! isset( $hot['attention'] ) || false !== $hot['attention'], 'a probed card is untouched — the opt-out is scoped to the warming branch' );

// ─── 2026.10.4 audit (batch 4): each problem once, as a sentence ───
echo "\nattention items: the newest run per repo, sentences, both twins\n";
$GLOBALS['__d']['health'] = array( 'scanned_at' => time() - 60, 'elapsed_ms' => 900, 'checks' => array( 'missing_alt' => array( 'count' => 0 ) ) );
$GLOBALS['__d']['cron']['orphans'] = 0;
$plug = 'juanlentino/signal-and-noise-tools';
$fail_run = array( 'repo' => $plug, 'status' => 'completed', 'conclusion' => 'failure', 'html_url' => 'https://github.com/' . $plug . '/actions/runs/1', 'created_at' => '2026-10-10T10:00:00Z' );
$ok_run   = array( 'repo' => $plug, 'status' => 'completed', 'conclusion' => 'success', 'html_url' => 'https://github.com/' . $plug . '/actions/runs/2', 'created_at' => '2026-10-11T10:00:00Z' );
dg_assert( array() === snt_dashboard_attention_items( array( $ok_run, $fail_run ), 0 ), 'a failure a later success fixed raises nothing: only the newest run per repo counts' );
$items = snt_dashboard_attention_items( array( $fail_run, $ok_run ), 0 );
dg_assert( 1 === count( $items ) && 'Deploys' === $items[0]['label'] && 'The newest plugin deploy failed.' === $items[0]['text'], 'the newest run failed: one item, "The newest plugin deploy failed."' );
dg_assert( 'https://github.com/' . $plug . '/actions/runs/1' === $items[0]['href'], 'it links the failed run, never back to the Dashboard' );
$install = snt_dashboard_attention_items( array( array( 'repo' => $plug, 'status' => 'completed', 'conclusion' => 'timed_out' ) ), 0 );
dg_assert( 'https://github.com/' . $plug . '/actions' === $install[0]['href'] && 'The newest plugin deploy did not succeed: timed out.' === $install[0]['text'], 'a run with no page links its repo\'s Actions list, and says how it ended in words' );
// Review on #2020 (P3-3): a cancelled or skipped newest run fixed nothing; the failure under it stands.
$cancelled = array( 'repo' => $plug, 'status' => 'completed', 'conclusion' => 'cancelled', 'created_at' => '2026-10-11T12:00:00Z' );
$skipped   = array( 'repo' => $plug, 'status' => 'completed', 'conclusion' => 'skipped', 'created_at' => '2026-10-11T12:00:00Z' );
dg_assert( 1 === count( snt_dashboard_attention_items( array( $cancelled, $fail_run ), 0 ) ) && 1 === count( snt_dashboard_attention_items( array( $skipped, $cancelled, $fail_run ), 0 ) ), 'a cancelled or skipped newest run keeps the failure under it: only a success or a failure decides' );
dg_assert( array() === snt_dashboard_attention_items( array( $cancelled, $ok_run, $fail_run ), 0 ), '...and a success under a cancelled run still clears it' );
dg_assert( array() === snt_dashboard_attention_items( array( array( 'repo' => $plug, 'status' => 'in_progress', 'conclusion' => '' ), $fail_run ), 0 ), 'a run still going raises nothing yet (unchanged)' );
dg_assert( 'err' === ( $items[0]['severity'] ?? '' ), 'a failed deploy item carries its own error severity (review on #2020, P2-1)' );
$theme_fail = $fail_run;
$theme_fail['repo'] = 'juanlentino/signal-and-noise';
dg_assert( 2 === count( snt_dashboard_attention_items( array( $theme_fail, $fail_run ), 0 ) ), 'two repos whose newest run failed: two items' );
ob_start();
snt_dashboard_render_attention_strip( array( $fail_run ), 3 );
$strip_list = ob_get_clean();
dg_contains( $strip_list, '<li><a href="https://example.test/wp-admin/admin.php?page=sn-theme-options&tab=dashboard#sn-dash-diagnostics">3 theme items are served from the database, not from the theme files.</a></li>', 'the classic strip lists the same sentence Home prints for the overrides' );
dg_contains( $strip_list, '<a href="https://github.com/' . $plug . '/actions/runs/1" target="_blank" rel="noopener noreferrer">The newest plugin deploy failed.</a>', 'the failed run opens on GitHub in a new tab' );
$GLOBALS['__d']['cron']['orphans'] = 2;
$GLOBALS['__d']['health'] = array( 'scanned_at' => time() - 3 * DAY_IN_SECONDS, 'elapsed_ms' => 900, 'checks' => array( 'missing_alt' => array( 'count' => 3 ) ) );
$texts = array_column( snt_dashboard_attention_items( array(), 0 ), 'text', 'label' );
$all   = array_column( snt_dashboard_attention_items( array(), 0 ), 'text' );
dg_assert( in_array( '3 health findings in the last scan.', $all, true ) && in_array( 'The health scan is stale: it last ran 3 hours ago.', $all, true ) && '2 scheduled cron events have no handler, so nothing runs when they fire.' === ( $texts['Cron'] ?? '' ), 'each item is the problem as a sentence, and names its system (Health, Cron)' );
$GLOBALS['__d']['cron']['orphans'] = 0;

// The classic diagnostics: a heading, the sentence Home says, the names open.
$GLOBALS['__d']['overrides_ids'] = array( (object) array( 'post_type' => 'wp_template', 'post_name' => 'home' ), (object) array( 'post_type' => 'wp_navigation', 'post_name' => 'navigation' ) );
ob_start();
snt_dashboard_render_diagnostics();
$diag = ob_get_clean();
$GLOBALS['__d']['overrides_ids'] = array();
dg_assert( false === strpos( $diag, '<details' ) && false === strpos( $diag, 'click to expand' ), 'the classic overrides are no fold, and nothing says "click to expand" over an open box' );
dg_contains( $diag, '<h2 class="sn-section-h" id="sn-dash-diagnostics">Database overrides</h2><p class="sn-prose">2 theme items are served from the database, not from the theme files.</p>', 'a heading and the same sentence as the native twin, the #sn-dash-diagnostics anchor kept' );
dg_contains( $diag, '<li><code>wp_template/home</code></li>', 'every name listed, open' );

// ─── the audience lists read the tiles' seven days, the trend the app's thirty ───
echo "\naudience detail and trend windows\n";
if ( ! function_exists( 'current_user_can' ) ) { function current_user_can( $c ) { return true; } }
function sn_analytics_top_paths( $from, $to, $class, $n ) { $GLOBALS['__top_from'] = $from; return array(); }
function sn_analytics_top_sources( $from, $to, $class, $n ) { $GLOBALS['__src_from'] = $from; return array(); }
function sn_analytics_daily_series( $from, $to, $class = 'human', $granularity = 'day' ) { $GLOBALS['__trend'] = array( $from, $to, $class, $granularity ); return array(); }
// Review on #2020 (P3-5): the Analytics app's 7d and 30d, site-zone days (stubbed here; tests/dashboard-home-week.php pins the zone).
function snt_analytics_range_dates( $range, $now = null ) { return array( 7 => array( '2026-10-05', '2026-10-11' ), 30 => array( '2026-09-12', '2026-10-11' ) )[ (int) $range ]; }
ob_start();
snt_dashboard_tab_render();
ob_end_clean();
dg_assert( '2026-10-05' === ( $GLOBALS['__top_from'] ?? '' ) && '2026-10-05' === ( $GLOBALS['__src_from'] ?? '' ), 'Top pages and Top sources read the same seven days as the Audience tiles (was thirty), the app\'s 7d window' );
dg_assert( array( '2026-09-12', '2026-10-11', 'human', 'day' ) === ( $GLOBALS['__trend'] ?? null ), 'the 30-day trend reads the app\'s 30d window: ' . json_encode( $GLOBALS['__trend'] ?? null ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
