<?php
/**
 * Tests: inc/abilities-remote-set.php — the remote set widens 1 -> 8, and the
 * owed test becomes real.
 *
 * THE MATRIX is the point of this suite. Increment 1's own test recorded that
 * with one remote slug, a per-slug callback carrying the WRONG member's literal
 * was untestable: every wrong literal was either the same string or a
 * non-member, so it passed every assertion anyway. With eight members that gap
 * is live — a callback carrying a SIBLING's literal now passes an ordinary
 * "switch on + capability -> true" check, because the sibling's slug is ALSO a
 * member of the same list. Catching that requires narrowing "the list" to one
 * member at a time, which a hardcoded PHP array offers no seam to do without a
 * function-mocking extension this harness does not have.
 *
 * THE TEST DOUBLE below is that seam. It stands in for
 * inc/mcp/mcp-remote-guard.php's sn_remote_analytics_allows()/
 * sn_mcp_remote_slugs() — that file's OWN correctness (kill switch precedence,
 * capability gate) is tested on its own terms by tests/mcp-remote-guard.php.
 * This suite's job is the SEVEN callbacks + registrations in
 * inc/abilities-remote-set.php (plus Increment 1's summary callback, needed to
 * complete the 8x8), so the double mirrors the guard's real semantics —
 * switch, then capability, then membership against a MUTABLE list — closely
 * enough that a bug in the double would look exactly like a bug in the guard
 * it replaces.
 *
 * WHEN sn_mcp_remote_slugs() GROWS, THIS FILE MUST GROW WITH IT. The guard
 * suite's verbatim-array pin is the tripwire that brings you here: it reds on
 * any widening, and updating it WITHOUT extending $FULL_SET + $MAP below
 * leaves the new callback's literal unexercised — a wrong literal would then
 * survive every suite. There is no mechanical link between the two lists and
 * there cannot be one (requiring the real guard here fatals on redeclare —
 * see test-unguarded-fn-declarations); this sentence is the link.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

function __( $s, $d = null ) { return (string) $s; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
function apply_filters( $h, $v ) { return $v; }

$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $k ] : $d; }

$GLOBALS['__caps'] = array();
function current_user_can( $c ) { return ! empty( $GLOBALS['__caps'][ $c ] ); }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }

$GLOBALS['__abilities'] = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; return true; }
$GLOBALS['__actions'] = array();
function add_action( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $hook ][] = $cb; return true; }

// The eight-member list, mutable for the matrix's single-member iterations.
// Restored to the full eight before every group that follows the matrix.
$FULL_SET = array(
	'signal-noise/remote-get-analytics-summary',
	'signal-noise/remote-get-analytics-events',
	'signal-noise/remote-uptime-status',
	'signal-noise/remote-get-health-scan',
	'signal-noise/remote-get-rss-stats',
	'signal-noise/remote-get-deploy-status',
	// v13.52.0 — the three ratified twins.
	'signal-noise/remote-provenance-integrity-status',
	'signal-noise/remote-machine-readers-summary',
	'signal-noise/remote-cron-health-summary',
	'signal-noise/remote-search-performance', // v13.61.0
	'signal-noise/remote-search-drift',       // v13.61.0
	'signal-noise/remote-search-crossexam',   // v13.67.0
	'signal-noise/remote-edge-errors-summary', // 18.0.0
	'signal-noise/remote-bot-signals',              // contract 14
	'signal-noise/remote-machine-readers-networks', // contract 14
	'signal-noise/remote-analytics-rows',           // contract 15
	'signal-noise/remote-indexing-requests',        // contract 22
	'signal-noise/remote-analytics-fields',         // contract 26
	'signal-noise/remote-analytics-sessions',       // contract 28
	'signal-noise/remote-watches',                  // contract 38
);
$GLOBALS['__remote_slugs'] = $FULL_SET;

function sn_mcp_remote_slugs() { return $GLOBALS['__remote_slugs']; }

function sn_remote_analytics_allows( $slug ) {
	if ( empty( $GLOBALS['__options']['sn_mcp_remote_enabled'] ) ) {
		return false;
	}
	if ( empty( $GLOBALS['__caps']['sn_read_remote_analytics'] ) ) {
		return false;
	}
	return is_string( $slug ) && '' !== $slug && in_array( $slug, $GLOBALS['__remote_slugs'], true );
}

// Increment 1's file, for the summary callback that completes the 8x8.
require __DIR__ . '/../inc/abilities-remote-analytics.php';
// This increment's seven callbacks + registrations.
require __DIR__ . '/../inc/abilities-remote-set.php';
// Admin registrations, required for the parity + execute-sharing groups.
require __DIR__ . '/../inc/abilities-analytics.php';
require __DIR__ . '/../inc/abilities-insights.php';
require __DIR__ . '/../inc/uptime-status.php';
require __DIR__ . '/../inc/abilities-health.php';
require __DIR__ . '/../inc/abilities-content.php';
require __DIR__ . '/../inc/abilities-system.php';
// v13.52.0 admin registrations for the three new twins' parity pairs. The
// cron pair needs the dashboard module for the impl the callback names.
require __DIR__ . '/../inc/provenance-integrity.php';
require __DIR__ . '/../inc/abilities-machine-readers.php';
require __DIR__ . '/../inc/cron-dashboard.php';
require __DIR__ . '/../inc/abilities-cron.php';
// v13.61.0 — the two Search Console twins read their schema from the admin table.
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = null ) { return $d; } }
require __DIR__ . '/../inc/search-console-store.php';
require __DIR__ . '/../inc/search-console-derive.php';
require __DIR__ . '/../inc/abilities-search-console.php';
require __DIR__ . '/../inc/abilities-edge-errors.php'; // 18.0.0
require __DIR__ . '/../inc/analytics-rows.php'; // the validator, which refuses the local-only breakdown first.
require __DIR__ . '/../inc/abilities-analytics-rows.php'; // contract 15: admin ability and twin in one file.
require __DIR__ . '/../inc/analytics-fields.php'; // contract 26: the fields read and its twin.
require __DIR__ . '/../inc/analytics-sessions-list.php'; // contract 28: the per-page constants the sessions read registers with.
require __DIR__ . '/../inc/abilities-analytics-sessions.php'; // contract 28: the sessions read and its twin.
// Contract 14: the bot-signals admin + the crosstab the networks twin slices.
// The sensor read is stubbed so the wrapper runs over a fixed crosstab.
if ( ! function_exists( 'snt_mr_fetch' ) ) {
	function snt_mr_fetch( $days = 30, $view = 'aggregate' ) { return $GLOBALS['__mr_read'] ?? array( 'ok' => false, 'error' => 'stub' ); }
}
require __DIR__ . '/../inc/analytics-bot-signals.php';
require __DIR__ . '/../inc/abilities-bot-signals.php';
require_once __DIR__ . '/../inc/machine-readers-taxonomy.php';
require __DIR__ . '/../inc/machine-readers-ledger.php';
require __DIR__ . '/../inc/abilities-machine-readers-ledger.php';
// The read/write allowlists, for the negative-space group.
require __DIR__ . '/../inc/mcp/mcp-capabilities.php';

foreach ( $GLOBALS['__actions']['wp_abilities_api_init'] as $cb ) { $cb(); }

$REMOTE_SUMMARY = 'signal-noise/remote-get-analytics-summary';
$REMOTE_EVENTS  = 'signal-noise/remote-get-analytics-events';
$REMOTE_UPTIME  = 'signal-noise/remote-uptime-status';
$REMOTE_HEALTH  = 'signal-noise/remote-get-health-scan';
$REMOTE_RSS     = 'signal-noise/remote-get-rss-stats';
$REMOTE_DEPLOY  = 'signal-noise/remote-get-deploy-status';

$ADMIN_EVENTS   = 'signal-noise/get-analytics-events';
$ADMIN_UPTIME   = 'signal-noise/uptime-status';
$ADMIN_HEALTH   = 'signal-noise/get-health-scan';
$ADMIN_RSS      = 'signal-noise/get-rss-stats';
$ADMIN_DEPLOY   = 'signal-noise/get-deploy-status';

// v13.52.0 pairs.
$REMOTE_PROV = 'signal-noise/remote-provenance-integrity-status';
$REMOTE_MR   = 'signal-noise/remote-machine-readers-summary';
$REMOTE_CRON = 'signal-noise/remote-cron-health-summary';
// v13.61.0 pairs.
$REMOTE_SP = 'signal-noise/remote-search-performance'; $ADMIN_SP = 'signal-noise/search-performance';
$REMOTE_SD = 'signal-noise/remote-search-drift';       $ADMIN_SD = 'signal-noise/search-drift';
$REMOTE_SX = 'signal-noise/remote-search-crossexam';   $ADMIN_SX = 'signal-noise/search-crossexam'; // v13.67.0
$REMOTE_EE = 'signal-noise/remote-edge-errors-summary';   $ADMIN_EE = 'signal-noise/edge-errors-summary'; // 18.0.0
$REMOTE_BS = 'signal-noise/remote-bot-signals';              $ADMIN_BS = 'signal-noise/bot-signals';                    // contract 14
$REMOTE_AN = 'signal-noise/remote-machine-readers-networks'; $ADMIN_AN = 'signal-noise/get-machine-readers-crosstab'; // contract 14
$REMOTE_AR = 'signal-noise/remote-analytics-rows';           $ADMIN_AR = 'signal-noise/analytics-rows';                 // contract 15
$REMOTE_IR = 'signal-noise/remote-indexing-requests';        $ADMIN_IR = 'signal-noise/indexing-requests';              // contract 22
$REMOTE_AF = 'signal-noise/remote-analytics-fields';         $ADMIN_AF = 'signal-noise/analytics-fields';               // contract 26
$REMOTE_AS = 'signal-noise/remote-analytics-sessions';       $ADMIN_AS = 'signal-noise/analytics-sessions';             // contract 28
$ADMIN_PROV  = 'signal-noise/provenance-integrity-status';
$ADMIN_MR    = 'signal-noise/get-machine-readers-summary';
$ADMIN_CRON  = 'signal-noise/cron-health-summary';

// slug => permission callback name, ALL EIGHT — the matrix's map.
$MAP = array(
	$REMOTE_SUMMARY   => 'snt_ability_perm_remote_analytics_summary',
	$REMOTE_EVENTS    => 'snt_ability_perm_remote_analytics_events',
	$REMOTE_UPTIME    => 'snt_ability_perm_remote_uptime_status',
	$REMOTE_HEALTH    => 'snt_ability_perm_remote_health_scan',
	$REMOTE_RSS       => 'snt_ability_perm_remote_rss_stats',
	$REMOTE_DEPLOY    => 'snt_ability_perm_remote_deploy_status',
	$REMOTE_PROV      => 'snt_ability_perm_remote_provenance_integrity',
	$REMOTE_MR        => 'snt_ability_perm_remote_machine_readers',
	$REMOTE_CRON      => 'snt_ability_perm_remote_cron_health',
	$REMOTE_EE        => 'snt_ability_perm_remote_edge_errors',
	$REMOTE_BS        => 'snt_ability_perm_remote_bot_signals',
	$REMOTE_AN        => 'snt_ability_perm_remote_agent_networks',
	$REMOTE_AR        => 'snt_ability_perm_remote_analytics_rows',
	$REMOTE_IR        => 'snt_ability_perm_remote_indexing_requests',
	$REMOTE_AF        => 'snt_ability_perm_remote_analytics_fields',
	$REMOTE_AS        => 'snt_ability_perm_remote_analytics_sessions',
	'signal-noise/remote-watches' => 'snt_ability_perm_remote_watches', // contract 38; not byte-identical, pinned in tests/abilities-remote-watches.php.
);

$GLOBALS['__options'] = array( 'sn_mcp_remote_enabled' => true );
$GLOBALS['__caps']    = array( 'sn_read_remote_analytics' => true );

echo "Group: THE MATRIX — each of the eight callbacks answers for its own name and no other (8x8, loop-generated)\n";
foreach ( $MAP as $solo_slug => $ignored_cb ) {
	$GLOBALS['__remote_slugs'] = array( $solo_slug );
	foreach ( $MAP as $owner_slug => $callback ) {
		$expected = ( $owner_slug === $solo_slug );
		$actual   = $callback();
		$label    = $expected
			? "solo list [$solo_slug]: $callback() is true — it is this callback's own name"
			: "solo list [$solo_slug]: $callback() is false — $owner_slug is not the solo member";
		ok( $expected === $actual, $label );
	}
}
$GLOBALS['__remote_slugs'] = $FULL_SET;

echo "Group: PARITY, output — every twin's output_schema copies the admin's byte-identically\n";
$pairs_output = array(
	array( $REMOTE_EVENTS, $ADMIN_EVENTS ),
	array( $REMOTE_UPTIME, $ADMIN_UPTIME ),
	array( $REMOTE_PROV, $ADMIN_PROV ),
	array( $REMOTE_MR, $ADMIN_MR ),
	array( $REMOTE_CRON, $ADMIN_CRON ),
	array( $REMOTE_SP, $ADMIN_SP ),
	array( $REMOTE_SD, $ADMIN_SD ),
	array( $REMOTE_SX, $ADMIN_SX ),
	array( $REMOTE_BS, $ADMIN_BS ),
	array( $REMOTE_IR, $ADMIN_IR ), // contract 22
	array( $REMOTE_AF, $ADMIN_AF ), // contract 26
	array( $REMOTE_AS, $ADMIN_AS ), // contract 28
);
foreach ( $pairs_output as $pair ) {
	list( $remote, $admin ) = $pair;
	ok(
		$GLOBALS['__abilities'][ $remote ]['output_schema'] === $GLOBALS['__abilities'][ $admin ]['output_schema'],
		"$remote output_schema === $admin's"
	);
}

// Contract 13: the deploy twin is the admin schema MINUS runtime, and runs a
// wrapper that unsets runtime. Pinned as a strip, not skipped.
$sn_admin_deploy_out = $GLOBALS['__abilities'][ $ADMIN_DEPLOY ]['output_schema'];
unset( $sn_admin_deploy_out['properties']['runtime'], $sn_admin_deploy_out['properties']['last_worker_deploy'], $sn_admin_deploy_out['properties']['last_deploy_at'] );
ok( isset( $GLOBALS['__abilities'][ $ADMIN_DEPLOY ]['output_schema']['properties']['runtime'] ), 'THE STRIP PIN: get-deploy-status declares runtime' );
ok( isset( $GLOBALS['__abilities'][ $ADMIN_DEPLOY ]['output_schema']['properties']['last_worker_deploy'] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['output_schema']['properties']['last_worker_deploy'] ), 'last_worker_deploy is local-door only: the remote contract shape does not move' );
ok( isset( $GLOBALS['__abilities'][ $ADMIN_DEPLOY ]['output_schema']['properties']['last_deploy_at'] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['output_schema']['properties']['last_deploy_at'] ), 'last_deploy_at is local-door only (2026-10-25): the remote contract shape does not move' );
ok( $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['output_schema'] === $sn_admin_deploy_out, "$REMOTE_DEPLOY output_schema === $ADMIN_DEPLOY's minus runtime, last_worker_deploy and last_deploy_at" );
ok( 'snt_ability_remote_get_deploy_status' === $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['execute_callback'], "$REMOTE_DEPLOY runs the runtime-stripping wrapper" );

// Contract 14: the networks twin is the crosstab schema MINUS the crosstab
// itself (cells, total, families, taxonomy_absent), and runs a wrapper that
// keeps only agent_networks and its envelope. Pinned as a strip.
$sn_admin_an_out = $GLOBALS['__abilities'][ $ADMIN_AN ]['output_schema'];
foreach ( array( 'cells', 'total', 'families', 'taxonomy_absent', 'unnamed', 'unnamed_note' ) as $k ) {
	ok( isset( $sn_admin_an_out['properties'][ $k ] ), "THE STRIP PIN: get-machine-readers-crosstab declares $k" );
	unset( $sn_admin_an_out['properties'][ $k ] );
}
ok( $GLOBALS['__abilities'][ $REMOTE_AN ]['output_schema'] === $sn_admin_an_out, "$REMOTE_AN output_schema === $ADMIN_AN's minus the crosstab" );
ok( $GLOBALS['__abilities'][ $REMOTE_AN ]['input_schema'] === $GLOBALS['__abilities'][ $ADMIN_AN ]['input_schema'], "$REMOTE_AN input_schema === $ADMIN_AN's (days is a window, not a lever)" );
ok( 'snt_ability_remote_agent_networks' === $GLOBALS['__abilities'][ $REMOTE_AN ]['execute_callback'], "$REMOTE_AN runs the slicing wrapper" );
$GLOBALS['__mr_read'] = array( 'ok' => true, 'truncated' => false, 'rows' => array(
	array( 'family' => 'openai', 'purpose' => 'train', 'agent' => 'GPTBot', 'surface' => 'note', 'day' => '2026-09-28', 'hits' => 4, 'network' => 'Microsoft', 'verified_bot' => '1' ),
	array( 'family' => 'openai', 'purpose' => 'train', 'agent' => 'GPTBot', 'surface' => 'note', 'day' => '2026-09-28', 'hits' => 2, 'network' => 'Hetzner', 'verified_bot' => '' ),
) );
$sn_an = snt_ability_remote_agent_networks( array( 'days' => 7 ) );
ok( array( 'ok', 'days', 'agent_networks', 'truncated', 'error' ) === array_keys( $sn_an ), 'the networks wrapper returns exactly ok, days, agent_networks, truncated, error' );
ok( 7 === $sn_an['days'] && 'GPTBot' === ( $sn_an['agent_networks'][0]['agent'] ?? '' ) && 6 === $sn_an['agent_networks'][0]['hits'] && 4 === $sn_an['agent_networks'][0]['verified_hits'], 'the networks wrapper carries the admin fold unchanged (6 hits, 4 verified)' );
$GLOBALS['__mr_read'] = array( 'ok' => false, 'error' => 'timeout' );
$sn_an = snt_ability_remote_agent_networks( null );
ok( false === $sn_an['ok'] && 'timeout' === $sn_an['error'] && ! isset( $sn_an['agent_networks'] ), 'a sensor that did not answer is ok:false with the error and no rows, never a zero' );

echo "Group: PARITY, input — the twin schemas match the admin's, EXCEPT the two deliberate strips\n";
ok(
	$GLOBALS['__abilities'][ $REMOTE_EVENTS ]['input_schema'] === $GLOBALS['__abilities'][ $ADMIN_EVENTS ]['input_schema'],
	"$REMOTE_EVENTS input_schema === $ADMIN_EVENTS's"
);
ok( $GLOBALS['__abilities'][ $REMOTE_AR ]['input_schema'] === $GLOBALS['__abilities'][ $ADMIN_AR ]['input_schema'], "$REMOTE_AR input_schema === $ADMIN_AR's (contract 15: one input definition)" );
ok( $GLOBALS['__abilities'][ $REMOTE_AS ]['input_schema'] === $GLOBALS['__abilities'][ $ADMIN_AS ]['input_schema'] && $GLOBALS['__abilities'][ $REMOTE_AS ]['execute_callback'] === $GLOBALS['__abilities'][ $ADMIN_AS ]['execute_callback'], "$REMOTE_AS takes $ADMIN_AS's input and runs its callback (contract 28: the Sessions tab's rows)" );
$empty_pairs = array(
	array( $REMOTE_HEALTH, $ADMIN_HEALTH ),
	array( $REMOTE_RSS, $ADMIN_RSS ),
	array( $REMOTE_EE, $ADMIN_EE ),
	array( $REMOTE_BS, $ADMIN_BS ),
	array( $REMOTE_IR, $ADMIN_IR ),
);
foreach ( $empty_pairs as $pair ) {
	list( $remote, $admin ) = $pair;
	ok(
		$GLOBALS['__abilities'][ $remote ]['input_schema'] === $GLOBALS['__abilities'][ $admin ]['input_schema'],
		"$remote input_schema === $admin's (both empty)"
	);
}
// THE STRIP PINS. A bare === parity pin here would be WRONG and must not be
// written: the twins deliberately differ from their admin originals.
ok(
	array_key_exists( 'force_refresh', $GLOBALS['__abilities'][ $ADMIN_UPTIME ]['input_schema']['properties'] ),
	'THE STRIP PIN: remote-uptime-status — the admin ability HAS force_refresh'
);
ok(
	! array_key_exists( 'force_refresh', $GLOBALS['__abilities'][ $REMOTE_UPTIME ]['input_schema']['properties'] ),
	'THE STRIP PIN: remote-uptime-status — the twin refuses what the admin accepts'
);
ok(
	array_key_exists( 'force_refresh', $GLOBALS['__abilities'][ $ADMIN_DEPLOY ]['input_schema']['properties'] ),
	'THE STRIP PIN: remote-get-deploy-status — the admin ability HAS force_refresh'
);
ok(
	! array_key_exists( 'force_refresh', $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['input_schema']['properties'] ),
	'THE STRIP PIN: remote-get-deploy-status — the twin refuses what the admin accepts'
);
// THE STRIP PINS, STRENGTHENED (Grok adversarial pass): the admin uptime
// ability ALSO reads `detail` — a bigger quota amplifier than force_refresh
// (SLA + response times + incidents, not just a cache bypass). A pin naming
// only force_refresh would stay green if `detail` (or any FUTURE admin key)
// were ever added to a twin. Assert `properties === array()` outright on
// both stripped twins: it subsumes force_refresh, detail, and anything not
// yet invented.
ok(
	array_key_exists( 'detail', $GLOBALS['__abilities'][ $ADMIN_UPTIME ]['input_schema']['properties'] ),
	'THE STRIP PIN (context): the admin uptime-status ability ALSO has `detail` — a bigger quota amplifier than force_refresh'
);
ok(
	array() === $GLOBALS['__abilities'][ $REMOTE_UPTIME ]['input_schema']['properties'],
	'THE STRIP PIN, STRENGTHENED: remote-uptime-status properties === array() — pins force_refresh, detail, and anything future, not just the one named key'
);
ok(
	array() === $GLOBALS['__abilities'][ $REMOTE_DEPLOY ]['input_schema']['properties'],
	'THE STRIP PIN, STRENGTHENED: remote-get-deploy-status properties === array() — pins force_refresh and anything future, not just the one named key'
);

echo "Group: show_in_rest is false for EVERY twin — #641, applied at birth; #1215 widened this to the full set\n";
// Derived from the full remote set, not a hand-kept list: a twin added later
// is held to the rule the day it lands, not the day someone remembers to add
// it here (the three search twins shipped with `true` under a seven-slug pin).
foreach ( $FULL_SET as $slug ) {
	ok( isset( $GLOBALS['__abilities'][ $slug ] ) && false === $GLOBALS['__abilities'][ $slug ]['meta']['show_in_rest'], "#641: $slug carries no public run route (show_in_rest: false)" );
}

echo "Group: READ-DOOR ABSENCE — all eight remote slugs stay off the laptop door's lists\n";
$read_count_before = count( sn_mcp_allowlist() );
foreach ( $MAP as $remote_slug => $ignored_cb ) {
	ok( ! in_array( $remote_slug, sn_mcp_allowlist(), true ), "$remote_slug is absent from the READ allowlist" );
	ok( ! in_array( $remote_slug, sn_mcp_rw_allowlist(), true ), "$remote_slug is absent from the WRITE allowlist" );
}
ok( $read_count_before === count( sn_mcp_allowlist() ), "the read list's cardinality pin is unchanged by widening the remote set ($read_count_before members)" );

echo "Group: RETIRED 2026-11-17 — insights and narration are off the remote door\n";
foreach ( array( 'signal-noise/remote-get-insights', 'signal-noise/remote-get-narration' ) as $gone ) {
	ok( ! in_array( $gone, sn_mcp_remote_slugs(), true ), "$gone is not on the remote list" );
	ok( ! function_exists( 'snt_ability_perm_remote_' . substr( $gone, strlen( 'signal-noise/remote-get-' ) ) ), "$gone has no permission callback left" );
}

echo "Group: EXECUTE SHARING — each twin dispatches to the SAME reader as its admin twin\n";
$execute_pairs = array(
	array( $REMOTE_EVENTS, $ADMIN_EVENTS ),
	array( $REMOTE_UPTIME, $ADMIN_UPTIME ),
	array( $REMOTE_PROV, $ADMIN_PROV ),
	array( $REMOTE_MR, $ADMIN_MR ),
	array( $REMOTE_CRON, $ADMIN_CRON ),
	array( $REMOTE_BS, $ADMIN_BS ),
);
// 2026-10-29: analytics-rows' "(unmatched)" breakdown is local-door only. The
// twin is the admin schema MINUS the breakdown's five row fields, and runs a
// shared callback, which refuses the breakdown; the local one opts in (fails closed).
$sn_ar_fields   = array( 'visitor_path', 'probe', 'suggested_target', 'status', 'referrer_host' );
$sn_admin_ar_out = $GLOBALS['__abilities'][ $ADMIN_AR ]['output_schema'];
foreach ( $sn_ar_fields as $k ) {
	ok( isset( $sn_admin_ar_out['properties']['rows']['items']['properties'][ $k ] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_AR ]['output_schema']['properties']['rows']['items']['properties'][ $k ] ), "THE STRIP PIN: $k is local-door only, the remote contract shape does not move" );
	unset( $sn_admin_ar_out['properties']['rows']['items']['properties'][ $k ] );
}
ok( $GLOBALS['__abilities'][ $REMOTE_AR ]['output_schema'] === $sn_admin_ar_out, "$REMOTE_AR output_schema === $ADMIN_AR's minus the breakdown's fields" );
ok( 'snt_ability_analytics_rows' === $GLOBALS['__abilities'][ $REMOTE_AR ]['execute_callback'] && 'snt_ability_analytics_rows_local' === $GLOBALS['__abilities'][ $ADMIN_AR ]['execute_callback'], "$REMOTE_AR runs the shared callback; $ADMIN_AR runs the local wrapper over it" );
$sn_ar_refused = call_user_func( $GLOBALS['__abilities'][ $REMOTE_AR ]['execute_callback'], array( 'dimensions' => array( 'path' ), 'path' => '(unmatched)' ) );
ok( is_wp_error( $sn_ar_refused ) && 400 === ( $sn_ar_refused->data['status'] ?? null ) && false !== strpos( (string) $sn_ar_refused->message, 'local door only' ), "$REMOTE_AR refuses path \"(unmatched)\" with a 400, before any read: the shared callback fails closed" );
// 2026-10-17: edge-errors-summary's installs_by_day is local-door only. The
// twin is the admin schema MINUS that key and runs the shared callback the
// admin one wraps, so the remote contract does not move. Pinned as a strip.
$sn_admin_ee_out = $GLOBALS['__abilities'][ $ADMIN_EE ]['output_schema'];
ok( isset( $sn_admin_ee_out['properties']['installs_by_day'] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_EE ]['output_schema']['properties']['installs_by_day'] ), 'installs_by_day is local-door only: the remote contract shape does not move' );
unset( $sn_admin_ee_out['properties']['installs_by_day'] );
ok( $GLOBALS['__abilities'][ $REMOTE_EE ]['output_schema'] === $sn_admin_ee_out, "$REMOTE_EE output_schema === $ADMIN_EE's minus installs_by_day" );
ok( 'snt_ability_edge_errors_summary' === $GLOBALS['__abilities'][ $REMOTE_EE ]['execute_callback'] && 'snt_ability_edge_errors_summary_local' === $GLOBALS['__abilities'][ $ADMIN_EE ]['execute_callback'], "$REMOTE_EE runs the shared callback; $ADMIN_EE runs the local wrapper over it" );
// 2026-10-24: get-rss-stats' data.counts_304_since (the day 304s began to be
// counted) is local-door only, the same strip, so the remote contract stays.
$sn_admin_rss_out = $GLOBALS['__abilities'][ $ADMIN_RSS ]['output_schema'];
ok( isset( $sn_admin_rss_out['properties']['data']['properties']['counts_304_since'] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_RSS ]['output_schema']['properties']['data']['properties']['counts_304_since'] ), 'counts_304_since is local-door only: the remote contract shape does not move' );
unset( $sn_admin_rss_out['properties']['data']['properties']['counts_304_since'] );
ok( $GLOBALS['__abilities'][ $REMOTE_RSS ]['output_schema'] === $sn_admin_rss_out, "$REMOTE_RSS output_schema === $ADMIN_RSS's minus counts_304_since" );
ok( 'snt_ability_get_rss_stats' === $GLOBALS['__abilities'][ $REMOTE_RSS ]['execute_callback'] && 'snt_ability_get_rss_stats_local' === $GLOBALS['__abilities'][ $ADMIN_RSS ]['execute_callback'], "$REMOTE_RSS runs the shared callback; $ADMIN_RSS runs the local wrapper over it" );
// 2026-12-29: get-health-scan's skipped_elsewhere (the checks other screens
// show) is local-door only, the same strip, so the remote contract stays.
$sn_admin_health_out = $GLOBALS['__abilities'][ $ADMIN_HEALTH ]['output_schema'];
ok( isset( $sn_admin_health_out['properties']['skipped_elsewhere'] ) && ! isset( $GLOBALS['__abilities'][ $REMOTE_HEALTH ]['output_schema']['properties']['skipped_elsewhere'] ), 'skipped_elsewhere is local-door only: the remote contract shape does not move' );
unset( $sn_admin_health_out['properties']['skipped_elsewhere'] );
ok( $GLOBALS['__abilities'][ $REMOTE_HEALTH ]['output_schema'] === $sn_admin_health_out, "$REMOTE_HEALTH output_schema === $ADMIN_HEALTH's minus skipped_elsewhere" );
ok( 'snt_ability_get_health_scan' === $GLOBALS['__abilities'][ $REMOTE_HEALTH ]['execute_callback'] && 'snt_ability_get_health_scan_local' === $GLOBALS['__abilities'][ $ADMIN_HEALTH ]['execute_callback'], "$REMOTE_HEALTH runs the shared callback; $ADMIN_HEALTH runs the local wrapper over it" );
foreach ( $execute_pairs as $pair ) {
	list( $remote, $admin ) = $pair;
	ok(
		$GLOBALS['__abilities'][ $remote ]['execute_callback'] === $GLOBALS['__abilities'][ $admin ]['execute_callback'],
		"$remote execute_callback string-equals $admin's"
	);
}

echo ( 0 === $fail )
	? "\nOK ($pass passed, $fail failed): abilities-remote-set.php\n"
	: "\nFAILURES ($pass passed, $fail failed): abilities-remote-set.php\n";
exit( $fail > 0 ? 1 : 0 );
