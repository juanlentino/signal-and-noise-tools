<?php
/**
 * Standalone fixture tests for inc/cron-dashboard.php.
 *
 * Matches the bot-detection.php precedent: bare-PHP, no PHPUnit, no
 * composer. Runnable as:
 *
 *     php tests/cron-dashboard.php
 *
 * Exits 0 on all-pass, 1 on any failure.
 *
 * Stubs only the WP functions the impl module actually calls. Tests
 * pure logic — REST + abilities + admin render layers get exercised
 * by the manual smoke test on live (per spec § 10.2).
 *
 * @since plugin v3.0.0
 */

// SECURITY: Prevent web access. This file is a test fixture, not a runtime
// module. Direct HTTP GET to this path would either bootstrap WordPress
// (contracts-smoke.php) or leak internal structure (all others). Allow only
// CLI / WP-CLI invocations.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
    http_response_code( 404 );
    exit;
}

require_once __DIR__ . '/lib/inc-population.php'; // #987: inc/ is walked, not top-level-globbed.
// ─── WP stubs ─────────────────────────────────────────────────────────
define( 'ABSPATH', '/' );

// In-memory option store the stubs read/write.
$GLOBALS['__test_options'] = array();
$GLOBALS['__test_actions'] = array(); // hook => bool (has_action)
$GLOBALS['__test_cron_array'] = array();
$GLOBALS['__test_current_user_can'] = true;
$GLOBALS['__test_current_action'] = '';
$GLOBALS['__test_action_callbacks'] = array();

function add_action( $hook, $cb = null, $priority = 10, $accepted_args = 1 ) {
	// No-op for module load; specific tests can override via globals.
}

// v4.9.0: cron-dashboard.php now registers a Site Health filter + REST route
// at module scope (Task 2). These stubs let the module load under the harness.
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
if ( ! function_exists( 'register_rest_route' ) ) { function register_rest_route() {} }
if ( ! function_exists( 'rest_url' ) ) { function rest_url( $p = '' ) { return 'https://x/wp-json/' . ltrim( $p, '/' ); } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }
if ( ! function_exists( '_n' ) ) { function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; } } // 15.8.2: the orphan note's plural; the summary now runs with orphans in the fixture

// (render hardening FIX 4): stubs for snt_cron_site_health_result(),
// previously untested by this suite. wp_next_scheduled / wp_get_schedule /
// wp_get_schedules are fixture-controllable maps so each scenario can pin a
// hook's "next run" and recurrence independently.
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $s, $d = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return (string) $s; } }
if ( ! function_exists( 'wp_kses_post' ) ) { function wp_kses_post( $s ) { return (string) $s; } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return '/wp-admin/' . $p; } }
if ( ! function_exists( 'human_time_diff' ) ) { function human_time_diff( $a, $b = 0 ) { return abs( (int) $b - (int) $a ) . 's'; } }
$GLOBALS['__test_apply_filters'] = array(); // tag => return value (default-false unless set)
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value = null ) {
		return array_key_exists( $tag, $GLOBALS['__test_apply_filters'] ) ? $GLOBALS['__test_apply_filters'][ $tag ] : $value;
	}
}
$GLOBALS['__test_next_scheduled'] = array(); // hook => timestamp|false
$GLOBALS['__gate_morning'] = true; // 15.8.2: seeded early; the opt-in group below flips it
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['__test_next_scheduled'][ $hook ] ?? false; }
}
$GLOBALS['__test_schedule_slug'] = array(); // hook => schedule slug
$GLOBALS['__test_schedules']     = array(); // slug => array( 'interval' => N )
if ( ! function_exists( 'wp_get_schedule' ) ) {
	function wp_get_schedule( $hook ) { return $GLOBALS['__test_schedule_slug'][ $hook ] ?? false; }
}
if ( ! function_exists( 'wp_get_schedules' ) ) {
	function wp_get_schedules() { return $GLOBALS['__test_schedules']; }
}

function _get_cron_array() {
	return $GLOBALS['__test_cron_array'];
}

function has_action( $hook ) {
	return isset( $GLOBALS['__test_actions'][ $hook ] ) && $GLOBALS['__test_actions'][ $hook ];
}

// v3.1.0: stubs for unschedule path. wp_clear_scheduled_hook returns
// the count of events cleared (WP 6.1+) or false/null on failure.
// We model the test fixture as a flat map of "hook|md5(args)" => count.
$GLOBALS['__test_scheduled'] = array();

function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$key = $hook . '|' . md5( wp_json_encode( $args ) );
	$count = isset( $GLOBALS['__test_scheduled'][ $key ] ) ? (int) $GLOBALS['__test_scheduled'][ $key ] : 0;
	if ( $count > 0 && ! empty( $GLOBALS['__test_clear_fails'] ) ) { return false; } // core: one or more events could not be unscheduled.
	unset( $GLOBALS['__test_scheduled'][ $key ] );
	return $count;
}

// PHP's json_encode is sufficient for the test fixture; the impl itself
// doesn't reach wp_json_encode (only the test stub does, for keying).
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $val ) {
		return json_encode( $val );
	}
}

function get_option( $key, $default = false ) {
	return isset( $GLOBALS['__test_options'][ $key ] ) ? $GLOBALS['__test_options'][ $key ] : $default;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['__test_options'][ $key ] = $value;
	return true;
}

function current_user_can( $cap ) {
	return $GLOBALS['__test_current_user_can'];
}

function current_action() {
	return $GLOBALS['__test_current_action'];
}

function do_action_ref_array( $hook, $args ) {
	// Test stub: invoke a registered callable if present.
	if ( isset( $GLOBALS['__test_action_callbacks'][ $hook ] ) ) {
		call_user_func_array( $GLOBALS['__test_action_callbacks'][ $hook ], $args );
	}
}

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_message() { return $this->message; }
	// v13.49.0: the stub carried only get_error_message(), so a test asserting
	// WHICH refusal fired could not be written against it — and "returns some
	// WP_Error" is a much weaker claim than "returns snt_cron_not_sn_owned".
	// Modelling the real class's accessors, per the stub-parity rule.
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

// v13.49.0: snt_cron_schedule_event_impl() checks wp_schedule_single_event()'s
// WP_Error return (WP 5.7+ returns one when a pre-filter blocks the booking),
// so the harness needs the real predicate rather than leaving the module to
// fatal on it.
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
}

require_once __DIR__ . '/../inc/cron-dashboard.php';

// ─── Test harness ─────────────────────────────────────────────────────
$pass = 0;
$fail = 0;

function assert_eq( $expected, $actual, $msg ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		echo "  PASS: $msg\n";
	} else {
		$fail++;
		echo "  FAIL: $msg\n";
		echo "    Expected: " . var_export( $expected, true ) . "\n";
		echo "    Actual:   " . var_export( $actual, true ) . "\n";
	}
}

function assert_true( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
		echo "  PASS: $msg\n";
	} else {
		$fail++;
		echo "  FAIL: $msg\n";
	}
}

// ─── Test 1: snt_cron_is_sn_owned ───────────────────────────────────
echo "\nTest 1: snt_cron_is_sn_owned\n";
assert_true( snt_cron_is_sn_owned( 'sn_rss_tracker_daily_prune' ), 'SN-owned RSS hook recognized' );
assert_eq( false, snt_cron_is_sn_owned( 'sn_plausible_refresh_dashboard' ), 'v6.0.0: retired Plausible hook is no longer SN-owned (stays cleanable)' );
assert_eq( false, snt_cron_is_sn_owned( 'wp_version_check' ), 'WP core hook is not SN-owned' );
assert_eq( false, snt_cron_is_sn_owned( '' ), 'Empty string is not SN-owned' );
// v6.39.5: the guard is now authoritative — EVERY active recurring SN hook is
// refused, not just RSS (a docblock claimed this but the list omitted 8 of 9).
// Retired hooks (sn_plausible_*, asserted above) stay cleanable.
assert_true( snt_cron_is_sn_owned( 'sn_analytics_rollup_daily' ), 'analytics daily rollup is SN-owned' );
// v11.32.1: the fleet warm became RECURRING in v11.32.0 and was not added to
// the list, so the unschedule ability would have cheerfully removed it — and
// the only symptom would have been worker cells drifting back to "warming…"
// with nothing on any screen explaining why. This registry is the guard; a
// recurring hook that is not in it is unprotected.
assert_true( snt_cron_is_sn_owned( 'snt_deploy_workers_warm' ), 'THE FLEET WARM IS SN-OWNED — a recurring hook we own must be refused by the unschedule guard' );
assert_true( snt_cron_is_sn_owned( 'sn_analytics_rollup' ), 'analytics on-demand warmer is SN-owned' );
assert_true( snt_cron_is_sn_owned( 'snt_cron_history_prune' ), 'cron-history prune is SN-owned (snt_ prefix)' );
assert_true( snt_cron_is_sn_owned( 'sn_audit_log_prune' ), 'audit-log prune is SN-owned' );
assert_true( snt_cron_is_sn_owned( 'sn_edge_rollup_cron' ), 'edge rollup is SN-owned' );
assert_true( snt_cron_is_sn_owned( 'sn_insights_weekly_scan' ), 'insights scan is SN-owned' );
// v9.5.0 (R2): the weekly-digest cron was retired, so it is no longer an SN-owned
// live hook — the unschedule-cron-event ability may now clear the orphan.
assert_true( ! snt_cron_is_sn_owned( 'sn_insights_narration_weekly' ), 'R2: retired narration cron is NOT SN-owned (orphan is removable)' );
// v12.19.0: sn_uptime_kuma_heartbeat was removed with the push heartbeat. Its
// ownership assertion is replaced by a hook that still ships.
assert_true( snt_cron_is_sn_owned( 'sn_analytics_rollup_daily' ), 'analytics rollup is SN-owned' );
assert_true( snt_cron_is_sn_owned( 'sn_discography_cron' ), 'discography sync is SN-owned' );

// ─── Test 2: last-fired round trip ───────────────────────────────────
echo "\nTest 2: last-fired round trip\n";
$GLOBALS['__test_options'] = array(); // reset
$now = time();
snt_cron_record_last_fired( 'my_test_hook' );
$got = snt_cron_last_fired_for( 'my_test_hook' );
assert_true( is_int( $got ) && $got >= $now, 'record + read round-trips an int >= now' );
assert_eq( null, snt_cron_last_fired_for( 'never_fired_hook' ), 'unknown hook returns null' );
assert_eq( null, snt_cron_last_fired_for( '' ), 'empty hook name returns null' );

// ─── Test 3: snt_cron_get_events_impl flat structure ─────────────────
echo "\nTest 3: snt_cron_get_events_impl flat structure\n";
$GLOBALS['__test_cron_array'] = array(
	1747936800 => array(
		'wp_version_check' => array(
			'sig_wp_version_check_a' => array( 'schedule' => 'twicedaily', 'args' => array(), 'interval' => 43200 ),
		),
	),
	1747940000 => array(
		'sn_rss_tracker_daily_prune' => array(
			'sig_sn_rss_a' => array( 'schedule' => 'daily', 'args' => array(), 'interval' => 86400 ),
		),
	),
);
$GLOBALS['__test_actions'] = array( 'wp_version_check' => true, 'sn_rss_tracker_daily_prune' => true );

$rows = snt_cron_get_events_impl();
assert_eq( 2, count( $rows ), 'returns 2 rows from 2-event fixture' );

// ─── Test 4: SN-owned events sort first ──────────────────────────────
echo "\nTest 4: SN-owned events sort first\n";
assert_eq( 'sn_rss_tracker_daily_prune', $rows[0]['hook'], 'SN-owned row sorts before wp_version_check despite later next_run_ts' );
assert_eq( true, $rows[0]['is_sn_owned'], 'first row is_sn_owned=true' );
assert_eq( false, $rows[1]['is_sn_owned'], 'second row is_sn_owned=false' );

// ─── Test 5: row schema ──────────────────────────────────────────────
echo "\nTest 5: row schema\n";
$row = $rows[0];
$required_keys = array( 'hook', 'args_signature', 'next_run_ts', 'schedule', 'interval_s', 'args', 'last_fired_ts', 'has_handler', 'is_sn_owned' );
foreach ( $required_keys as $k ) {
	assert_true( array_key_exists( $k, $row ), "row has '$k' key" );
}
assert_eq( true, $row['has_handler'], 'has_handler reflects has_action()' );

// ─── Test 6: sn_only filter ──────────────────────────────────────────
echo "\nTest 6: sn_only filter\n";
$sn_rows = snt_cron_get_events_impl( true );
assert_eq( 1, count( $sn_rows ), 'sn_only=true filters to 1 SN-owned row' );
assert_eq( 'sn_rss_tracker_daily_prune', $sn_rows[0]['hook'], 'filtered row is the SN hook' );

$__cron_fixture = $GLOBALS['__test_cron_array'];

// ─── Test 7: empty cron array ────────────────────────────────────────
echo "\nTest 7: empty cron array\n";
$GLOBALS['__test_cron_array'] = array();
$empty = snt_cron_get_events_impl();
assert_eq( array(), $empty, 'empty cron returns empty array' );

// ─── Test 7b: ZERO SCHEDULED EVENTS IS NOT A HEALTHY SITE ────────────
// v11.29.2. A WordPress install always carries core events (wp_version_check,
// wp_scheduled_delete, ...). A total of ZERO means the scheduler is disabled
// or the array was wiped — and the desktop widget rendered that green, because
// nothing was wrong with any event it could see. Absence of faults is not the
// same as evidence of running, which is the same mistake the purge verifier
// made for three months.
echo "\nTest 7b: zero scheduled events reads amber, not green\n";
$GLOBALS['__test_cron_array'] = array();
$sum_zero = snt_cron_summary_for_localize();
assert_eq( 0, $sum_zero['total'], 'the empty install reports zero events' );
assert_eq( 'warn', $sum_zero['state'], 'ZERO EVENTS IS AMBER — a scheduler with nothing scheduled is not a working scheduler' );
assert_true( '' !== (string) ( $sum_zero['note'] ?? '' ), 'and it says why, rather than showing a bare amber dot' );

$GLOBALS['__test_cron_array'] = $__cron_fixture;
$sum_ok = snt_cron_summary_for_localize();
assert_true( $sum_ok['total'] > 0, 'the populated fixture reports events' );
assert_eq( 'ok', $sum_ok['state'], 'a populated schedule with handlers reads ok' );
assert_eq( '', (string) ( $sum_ok['note'] ?? '' ), 'and carries no note' );

// ─── Test 8: snt_cron_run_event_impl permission gate ─────────────────
echo "\nTest 8: snt_cron_run_event_impl permission gate\n";
$GLOBALS['__test_current_user_can'] = false;
$res = snt_cron_run_event_impl( 'any_hook' );
assert_true( $res instanceof WP_Error, 'non-admin gets WP_Error' );
assert_eq( 'snt_cron_forbidden', $res->code, 'error code is snt_cron_forbidden' );
$GLOBALS['__test_current_user_can'] = true;

// ─── Test 9: snt_cron_run_event_impl orphan-hook rejection ───────────
echo "\nTest 9: snt_cron_run_event_impl orphan-hook rejection\n";
$GLOBALS['__test_actions'] = array(); // no actions registered
$res = snt_cron_run_event_impl( 'no_such_handler_hook' );
assert_true( $res instanceof WP_Error, 'orphan hook gets WP_Error' );
assert_eq( 'snt_cron_no_handler', $res->code, 'error code is snt_cron_no_handler' );

// ─── Test 10: snt_cron_run_event_impl successful dispatch ────────────
echo "\nTest 10: snt_cron_run_event_impl successful dispatch\n";
$GLOBALS['__test_actions'] = array( 'sn_rss_tracker_daily_prune' => true );
$fired = false;
$GLOBALS['__test_action_callbacks']['sn_rss_tracker_daily_prune'] = function() use ( &$fired ) { $fired = true; };
$res = snt_cron_run_event_impl( 'sn_rss_tracker_daily_prune' );
assert_true( $fired, 'handler was invoked' );
assert_eq( true, $res['success'], 'success=true' );
assert_eq( 'sn_rss_tracker_daily_prune', $res['hook'], 'hook echoed back' );
// v3.0.1: response shape includes a server-formatted last_fired string
// for the JS to render without timezone drift. In this test scenario the
// stub's add_action is a no-op so last_fired_ts stays null after dispatch,
// meaning last_fired_formatted is also null — but the key MUST exist.
assert_true( array_key_exists( 'last_fired_formatted', $res ), 'response has last_fired_formatted key (v3.0.1)' );
assert_true( is_float( $res['elapsed_ms'] ) || is_int( $res['elapsed_ms'] ), 'elapsed_ms is numeric' );

// ─── Test 11: snt_cron_run_event_impl catches Throwable ──────────────
echo "\nTest 11: snt_cron_run_event_impl catches Throwable\n";
$GLOBALS['__test_actions'] = array( 'boom_hook' => true );
$GLOBALS['__test_action_callbacks']['boom_hook'] = function() { throw new RuntimeException( 'simulated handler failure' ); };
$res = snt_cron_run_event_impl( 'boom_hook' );
assert_eq( false, $res['success'], 'success=false on Throwable' );
assert_true( strpos( (string) $res['error'], 'simulated handler failure' ) !== false, 'error message captured' );

echo "\nTest 11b: Run now says what the job said about itself\n";
if ( is_file( __DIR__ . '/../inc/cron-report-failure.php' ) ) { require_once __DIR__ . '/../inc/cron-report-failure.php'; } else { function snt_cron_report_failure( $r ) {} }
snt_cron_report_failure( 'left over from this request' );
$GLOBALS['__test_actions'] = array( 'refused_hook' => true, 'fine_hook' => true );
$GLOBALS['__test_action_callbacks']['refused_hook'] = function() { snt_cron_report_failure( 'HTTP 503' ); };
$GLOBALS['__test_action_callbacks']['fine_hook']    = function() {};
$res = snt_cron_run_event_impl( 'refused_hook' );
assert_eq( false, $res['success'], 'a job that reports a failure did not succeed' );
assert_eq( 'HTTP 503', $res['error'], 'and its reason is the answer, without what was there before the run' );
$res = snt_cron_run_event_impl( 'fine_hook' );
assert_true( true === $res['success'] && null === $res['error'], 'the next Run now is not blamed for it' );

// ─── Test 12: snt_cron_unschedule_event_impl permission gate ─────────
echo "\nTest 12: snt_cron_unschedule_event_impl permission gate (v3.1.0)\n";
$GLOBALS['__test_current_user_can'] = false;
$res = snt_cron_unschedule_event_impl( 'any_hook' );
assert_true( $res instanceof WP_Error, 'non-admin gets WP_Error' );
assert_eq( 'snt_cron_forbidden', $res->code, 'forbidden error code' );
$GLOBALS['__test_current_user_can'] = true;

// ─── Test 13: invalid hook validation ────────────────────────────────
echo "\nTest 13: snt_cron_unschedule_event_impl invalid hook (v3.1.0)\n";
$res = snt_cron_unschedule_event_impl( '' );
assert_true( $res instanceof WP_Error, 'empty hook returns WP_Error' );
assert_eq( 'snt_cron_invalid_hook', $res->code, 'invalid-hook error code' );

// ─── Test 14: SN-owned refusal (the critical safety check) ───────────
echo "\nTest 14: snt_cron_unschedule_event_impl refuses SN-owned hooks (v3.1.0)\n";
$res = snt_cron_unschedule_event_impl( 'sn_rss_tracker_daily_prune' );
assert_true( $res instanceof WP_Error, 'SN-owned hook returns WP_Error' );
assert_eq( 'snt_cron_sn_owned_refused', $res->code, 'sn-owned-refused error code' );

// ─── Test 15: successful unschedule (cleared > 0) ────────────────────
echo "\nTest 15: snt_cron_unschedule_event_impl clears scheduled events (v3.1.0)\n";
$GLOBALS['__test_scheduled'] = array(
	'some_plugin_hook|' . md5( '[]' )    => 1,
	'another_hook|'    . md5( '[]' )    => 1,
);
$res = snt_cron_unschedule_event_impl( 'some_plugin_hook' );
assert_eq( true, $res['success'], 'success=true' );
assert_eq( 'some_plugin_hook', $res['hook'], 'hook echoed back' );
assert_eq( 1, $res['cleared'], 'cleared=1 (one event removed)' );
assert_true( ! isset( $GLOBALS['__test_scheduled']['some_plugin_hook|' . md5( '[]' ) ] ), 'event removed from fixture store' );

// ─── Test 16: no-match unschedule returns cleared=0, NOT an error ────
echo "\nTest 16: snt_cron_unschedule_event_impl no-match returns success/0 (v3.1.0)\n";
$res = snt_cron_unschedule_event_impl( 'never_scheduled_hook' );
assert_eq( true, $res['success'], 'no-match is still success=true (idempotency)' );
assert_eq( 0, $res['cleared'], 'cleared=0 when nothing matched' );

// ─── Test 17: orphan-allow path — unschedule works WITHOUT has_action ─
echo "\nTest 17: snt_cron_unschedule_event_impl works on orphan hooks (v3.1.0)\n";
// Orphan = present in cron but no registered handler. We must NOT refuse
// — pruning orphans is the whole point of having this op.
$GLOBALS['__test_actions'] = array(); // explicitly no handlers
$GLOBALS['__test_scheduled'] = array(
	'orphan_hook|' . md5( '[]' ) => 1,
);
$res = snt_cron_unschedule_event_impl( 'orphan_hook' );
assert_eq( true, $res['success'], 'orphan unschedule succeeds (no has_action gate)' );
assert_eq( 1, $res['cleared'], 'orphan event was cleared' );

// ─── Test 18: args round-trip ────────────────────────────────────────
echo "\nTest 18: snt_cron_unschedule_event_impl args round-trip (v3.1.0)\n";
$GLOBALS['__test_scheduled'] = array(
	'do_pings|' . md5( '[1587]' ) => 1,
);
$res = snt_cron_unschedule_event_impl( 'do_pings', array( 1587 ) );
assert_eq( 1, $res['cleared'], 'matching-args invocation clears the row' );
assert_eq( array( 1587 ), $res['args'], 'args echoed back in response' );

// ─── Test 19: args mismatch — different args = different signature ───
echo "\nTest 19: snt_cron_unschedule_event_impl args mismatch returns cleared=0 (v3.1.0)\n";
$GLOBALS['__test_scheduled'] = array(
	'do_pings|' . md5( '[1587]' ) => 1,
);
$res = snt_cron_unschedule_event_impl( 'do_pings', array( 9999 ) );
assert_eq( 0, $res['cleared'], 'wrong-args call does not clear the [1587] event' );
assert_true( isset( $GLOBALS['__test_scheduled']['do_pings|' . md5( '[1587]' ) ] ), 'original event still scheduled' );

// ─── Test 19b: by the row's own signature ────────────────────────────
// The key cron files an event under names it whatever its args are made of:
// numbers, true/false and keyed args do not survive a trip through the page.
echo "\nTest 19b: snt_cron_unschedule_event_impl by args_signature\n";
$typed = array( 1587, true, 'x' );
$keyed = array( 'post' => 12 );
$GLOBALS['__test_cron_array'] = array( 1800000000 => array( 'plugin_hook' => array(
	md5( serialize( $typed ) ) => array( 'schedule' => false, 'args' => $typed ),
	md5( serialize( $keyed ) ) => array( 'schedule' => false, 'args' => $keyed ),
) ) );
$GLOBALS['__test_scheduled'] = array( 'plugin_hook|' . md5( json_encode( $typed ) ) => 1, 'plugin_hook|' . md5( json_encode( $keyed ) ) => 1, 'plugin_hook|' . md5( '[]' ) => 1 );
$res = snt_cron_unschedule_event_impl( 'plugin_hook', array(), md5( serialize( $typed ) ) );
assert_eq( 1, $res['cleared'], 'numbers and true/false: the event is cleared' );
assert_eq( $typed, $res['args'], 'and the args it was scheduled with come back' );
$res = snt_cron_unschedule_event_impl( 'plugin_hook', array(), md5( serialize( $keyed ) ) );
assert_eq( 1, $res['cleared'], 'keyed args: the event is cleared' );
$res = snt_cron_unschedule_event_impl( 'plugin_hook', array(), md5( 'gone' ) );
assert_eq( 0, $res['cleared'], 'a signature the schedule does not hold clears nothing' );
assert_true( isset( $GLOBALS['__test_scheduled'][ 'plugin_hook|' . md5( '[]' ) ] ), 'and never falls back to the event without args' );
$res = snt_cron_unschedule_event_impl( 'other_hook', array(), md5( serialize( $typed ) ) );
assert_eq( 0, $res['cleared'], 'nor to another hook\'s event' );
$GLOBALS['__test_clear_fails'] = true;
$res = snt_cron_unschedule_event_impl( 'plugin_hook' );
assert_true( $res instanceof WP_Error && 'snt_cron_unschedule_failed' === $res->code, 'a schedule that could not be saved is an error, never "nothing matched"' );
$GLOBALS['__test_clear_fails'] = false;
$GLOBALS['__test_cron_array']  = $__cron_fixture;

// ─── Test 20-25: snt_cron_site_health_result — 'critical' elevation (FIX 4) ───
// DISABLE_WP_CRON is defined ONCE (PHP constants can't be redefined); every
// scenario that needs to prove "NOT silently disabled" does so via the two
// other legs of the condition — a recent firing (hard evidence) or the
// sn_cron_system_cron_configured filter — exercising the full branch matrix
// without needing to toggle the constant itself.
if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }

function fix4_reset_healthy_fixture() {
	$GLOBALS['__test_options']        = array();
	$GLOBALS['__test_next_scheduled'] = array();
	$GLOBALS['__test_schedule_slug']  = array();
	$GLOBALS['__test_schedules']      = array();
	$GLOBALS['__test_apply_filters']  = array();
	$now = time();
	foreach ( snt_cron_sn_owned_hooks() as $hook ) {
		$GLOBALS['__test_next_scheduled'][ $hook ] = $now + 3600; // scheduled, healthy, no interval tracked
	}
}

echo "\nTest 20: snt_cron_site_health_result — baseline good (all scheduled, system cron declared)\n";
fix4_reset_healthy_fixture();
$GLOBALS['__test_apply_filters']['sn_cron_system_cron_configured'] = true; // escapes silent-disabled despite DISABLE_WP_CRON=true
$r20 = snt_cron_site_health_result();
assert_eq( 'good', $r20['status'], 'all hooks scheduled + a declared system cron → good' );
assert_eq( 'Performance', $r20['badge']['label'] ?? null, 'badge stays Performance (unchanged by the elevation)' );

echo "\nTest 21: snt_cron_site_health_result — a NOT-scheduled expected hook → recommended, not critical\n";
fix4_reset_healthy_fixture();
$GLOBALS['__test_apply_filters']['sn_cron_system_cron_configured'] = true;
$hooks21 = snt_cron_sn_owned_hooks();
unset( $GLOBALS['__test_next_scheduled'][ $hooks21[0] ] ); // now reads false = not scheduled
$r21 = snt_cron_site_health_result();
assert_eq( 'recommended', $r21['status'], 'an unscheduled expected hook → recommended' );
assert_true( false !== strpos( $r21['description'], 'NOT scheduled' ), 'description names the unscheduled hook' );

echo "\nTest 22: snt_cron_site_health_result — silently disabled but nothing overdue yet → recommended, not critical\n";
fix4_reset_healthy_fixture(); // no filter set → sn_cron_system_cron_configured defaults false; nothing has ever fired
$r22 = snt_cron_site_health_result();
assert_eq( 'recommended', $r22['status'], 'DISABLE_WP_CRON silently starving with zero overdue evidence → recommended, not critical' );
assert_true( false === strpos( $r22['description'], 'appears to be running' ), 'the critical copy is withheld when nothing is actually overdue yet' );

echo "\nTest 23: snt_cron_site_health_result — silently disabled + an overdue scheduled hook → CRITICAL\n";
fix4_reset_healthy_fixture();
$hooks23  = snt_cron_sn_owned_hooks();
$target23 = $hooks23[0];
$GLOBALS['__test_schedule_slug'][ $target23 ]    = 'sn_test_5min';
$GLOBALS['__test_schedules']['sn_test_5min']     = array( 'interval' => 300 ); // 5 min cadence
$GLOBALS['__test_next_scheduled'][ $target23 ]   = time() + 300; // WP still THINKS it's scheduled
$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $target23 ) ] = time() - 1000; // 1000s ago > 2*300s=600s → overdue
$r23 = snt_cron_site_health_result();
assert_eq( 'critical', $r23['status'], 'DISABLE_WP_CRON starved + an overdue scheduled hook (>2x cadence) → critical' );
assert_true(
	false !== strpos( $r23['description'], 'DISABLE_WP_CRON is set but no system cron appears to be running wp-cron.php' ),
	'description names the fix with the exact required copy'
);

echo "\nTest 24: snt_cron_site_health_result — a declared system cron escapes critical even with an overdue hook\n";
fix4_reset_healthy_fixture();
$hooks24  = snt_cron_sn_owned_hooks();
$target24 = $hooks24[0];
$GLOBALS['__test_schedule_slug'][ $target24 ]  = 'sn_test_5min';
$GLOBALS['__test_schedules']['sn_test_5min']   = array( 'interval' => 300 );
$GLOBALS['__test_next_scheduled'][ $target24 ] = time() + 300;
$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $target24 ) ] = time() - 1000;
$GLOBALS['__test_apply_filters']['sn_cron_system_cron_configured'] = true;
$r24 = snt_cron_site_health_result();
assert_eq( 'recommended', $r24['status'], 'a declared system cron escapes critical (the overdue hook still reads as a plain issue)' );

echo "\nTest 25: snt_cron_site_health_result — a recently-fired hook proves cron works, escaping critical for a separate overdue hook\n";
fix4_reset_healthy_fixture();
$hooks25   = snt_cron_sn_owned_hooks();
$overdue25 = $hooks25[0];
$healthy25 = $hooks25[1];
$GLOBALS['__test_schedule_slug'][ $overdue25 ]  = 'sn_test_5min';
$GLOBALS['__test_schedules']['sn_test_5min']    = array( 'interval' => 300 );
$GLOBALS['__test_next_scheduled'][ $overdue25 ] = time() + 300;
$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $overdue25 ) ] = time() - 1000; // overdue
$GLOBALS['__test_schedule_slug'][ $healthy25 ]  = 'sn_test_5min';
$GLOBALS['__test_next_scheduled'][ $healthy25 ] = time() + 300;
$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $healthy25 ) ] = time() - 60; // fired 60s ago — hard evidence cron IS running
$r25 = snt_cron_site_health_result();
assert_eq( 'recommended', $r25['status'], 'evidence cron IS firing escapes critical even with a separately overdue hook' );

echo "\nTest 26: snt_cron_site_health_result — a next_run_ts in the PAST reads 'overdue', not 'in <time>' (#1222)\n";
fix4_reset_healthy_fixture();
$hooks26 = snt_cron_sn_owned_hooks();
$past26  = $hooks26[0];
// human_time_diff() takes the ABSOLUTE difference of its two args, so a
// next_run_ts 300s in the PAST reads identically to one 300s in the future
// unless the caller branches on which side of "now" it falls.
$GLOBALS['__test_next_scheduled'][ $past26 ] = time() - 300;
$r26      = snt_cron_site_health_result();
$line26   = substr( $r26['description'], (int) strpos( $r26['description'], esc_html( $past26 ) ), 60 );
assert_true( false !== strpos( $line26, 'overdue' ), 'a past next_run_ts is reported as overdue: ' . $line26 );
assert_true( false === strpos( $line26, 'next run in' ), 'a past next_run_ts is never reported as "next run in <time>": ' . $line26 );

echo "\nTest 27: snt_cron_health_model, a job booked again after a pause counts from its first round, and one whose runs do not finish is late\n";
fix4_reset_healthy_fixture();
$GLOBALS['__test_schedules']['sn_test_5min'] = array( 'interval' => 300 );
$now27  = time();
// $next: when it is booked for. Core books the round after this one before the handler runs, so a job that dies in every run has it ahead too.
// $first: when the first round after its last booking was due, for a job that records it.
$late27 = static function ( $hook, $next, $fired, $first = null ) use ( $now27 ) {
	$GLOBALS['__test_schedule_slug'][ $hook ]                           = 'sn_test_5min';
	$GLOBALS['__test_next_scheduled'][ $hook ]                          = $now27 + $next;
	$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $hook ) ] = $now27 + $fired;
	$GLOBALS['__test_options']['snt_cron_first_rounds']                 = null === $first ? array() : array( $hook => $now27 + $first );
	$by = array_column( snt_cron_health_summary_impl( $now27 )['overdue'], 'overdue_by', 'job' );
	unset( $GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $hook ) ] );
	return $by[ $hook ] ?? null;
};
assert_eq( null, $late27( 'sn_note_es_tick', 60, -57600, 60 ), 'booked again after 16 hours without work, first round ahead: not late' );
assert_eq( null, $late27( 'sn_note_es_tick', -299, -57600, -299 ), 'its first round is due and cron is on its way: not late' );
assert_eq( 301, $late27( 'sn_note_es_tick', -301, -57600, -301 ), 'its first round is missed by over one interval: late, counted from when that round was due' );
assert_eq( null, $late27( 'sn_note_es_tick', -300, -600, -9000 ), 'a running job that stops is not late at twice its interval' );
assert_eq( 301, $late27( 'sn_note_es_tick', -301, -601, -9000 ), 'and is late one second after, the same moment as a job that records no booking' );
assert_eq( 10500, $late27( 'sn_note_es_tick', 120, -10800, -20000 ), 'it ran, and then no run finished for three hours: late, with its next round ahead' );
assert_eq( 10800, $late27( 'sn_note_es_tick', 120, -57600, -10800 ), 'no run finished since it was booked again: late, counted from its first round' );
foreach ( array_keys( snt_cron_opt_in_gates() ) as $hook27 ) {
	assert_eq( 57300, $late27( $hook27, 60, -57600 ), "$hook27: with no booking recorded it is late by its last firing alone, whatever its next run says" );
}
assert_eq( 57300, $late27( 'sn_rss_tracker_daily_prune', 60, -57600 ), 'a job that always has a schedule: the same' );


/* ════════════════════════════════════════════════════════════════════════
 * v13.49.0 — snt_cron_schedule_event_impl(): booking, not dispatching.
 *
 * The bound's POLARITY is the property under test. snt_cron_sn_owned_hooks()
 * is one predicate read in two directions: unscheduling REFUSES an SN-owned
 * hook (stopping our own maintenance is the harm there), scheduling accepts
 * ONLY them (deferred dispatch of third-party code is the harm here). A test
 * that only proved "an SN hook schedules" would pass on an implementation with
 * no bound at all, so the refusal is pinned first.
 * ════════════════════════════════════════════════════════════════════════ */

if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
$GLOBALS['__test_scheduled_single'] = array();
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( $ts, $hook, $args = array(), $wp_error = false ) {
		$GLOBALS['__test_scheduled_single'][] = array( 'ts' => $ts, 'hook' => $hook, 'args' => $args );
		return true;
	}
}

$GLOBALS['__test_current_user_can'] = true;
$sn_owned_hook = 'sn_health_scan_daily';
$GLOBALS['__test_actions'][ $sn_owned_hook ] = true;

// THE BOUND, refusing direction first.
$GLOBALS['__test_actions']['some_other_plugin_hook'] = true;
$r_foreign = snt_cron_schedule_event_impl( 'some_other_plugin_hook', array(), 0 );
assert_true( $r_foreign instanceof WP_Error, 'schedule: a NON-SN hook refuses, even with a registered handler' );
assert_eq( 'snt_cron_not_sn_owned', ( $r_foreign instanceof WP_Error ) ? $r_foreign->get_error_code() : '(not a WP_Error)', 'schedule: the refusal names the bound rather than failing vaguely' );
assert_true( ( $r_foreign instanceof WP_Error ) && false !== strpos( $r_foreign->get_error_message(), 'sn_health_scan_daily' ), 'schedule: the refusal LISTS what is schedulable, so a caller can correct it' );

// A hook with no handler is refused rather than booked into nothing.
$GLOBALS['__test_actions']['sn_analytics_rollup'] = false;
$r_nohandler = snt_cron_schedule_event_impl( 'sn_analytics_rollup', array(), 0 );
assert_true( $r_nohandler instanceof WP_Error, 'schedule: an SN hook with NO registered handler refuses' );
assert_eq( 'snt_cron_no_handler', ( $r_nohandler instanceof WP_Error ) ? $r_nohandler->get_error_code() : '(not a WP_Error)', 'schedule: the no-handler refusal is its own code — a booked run that fires into nothing is the honest-null rule applied to cron' );

// Permission, ahead of everything else.
$GLOBALS['__test_current_user_can'] = false;
$r_perm = snt_cron_schedule_event_impl( $sn_owned_hook, array(), 0 );
assert_eq( 'snt_cron_forbidden', ( $r_perm instanceof WP_Error ) ? $r_perm->get_error_code() : '(not a WP_Error)', 'schedule: refuses without manage_options' );
$GLOBALS['__test_current_user_can'] = true;

// Empty hook.
$r_empty = snt_cron_schedule_event_impl( '', array(), 0 );
assert_eq( 'snt_cron_invalid_hook', ( $r_empty instanceof WP_Error ) ? $r_empty->get_error_code() : '(not a WP_Error)', 'schedule: an empty hook refuses' );

// THE HAPPY PATH: books one event and returns immediately.
unset( $GLOBALS['__test_next_scheduled'][ $sn_owned_hook ] );
$GLOBALS['__test_scheduled_single'] = array();
$r_ok = snt_cron_schedule_event_impl( $sn_owned_hook, array(), 0 );
assert_true( ! ( $r_ok instanceof WP_Error ), 'schedule: an SN-owned hook with a handler books' );
assert_true( is_array( $r_ok ) && ! empty( $r_ok['success'] ), 'schedule: reports success' );
assert_true( is_array( $r_ok ) && false === ( $r_ok['already_scheduled'] ?? null ), 'schedule: a fresh booking is not reported as pre-existing' );
assert_eq( 1, count( $GLOBALS['__test_scheduled_single'] ), 'schedule: exactly ONE event was booked' );
assert_eq( $sn_owned_hook, $GLOBALS['__test_scheduled_single'][0]['hook'], 'schedule: booked the requested hook' );

// IDEMPOTENCE: an identical pending event is reported, never duplicated —
// otherwise the same maintenance runs twice.
$GLOBALS['__test_next_scheduled'][ $sn_owned_hook ] = 1893456000;
$GLOBALS['__test_scheduled_single'] = array();
$r_dupe = snt_cron_schedule_event_impl( $sn_owned_hook, array(), 0 );
assert_true( is_array( $r_dupe ) && true === ( $r_dupe['already_scheduled'] ?? null ), 'schedule: an identical pending event is REPORTED as already scheduled' );
assert_eq( 1893456000, is_array( $r_dupe ) ? ( $r_dupe['scheduled_for'] ?? null ) : null, 'schedule: and reports the EXISTING run time, not a new one' );
assert_eq( 0, count( $GLOBALS['__test_scheduled_single'] ), 'schedule: nothing was booked a second time' );
unset( $GLOBALS['__test_next_scheduled'][ $sn_owned_hook ] );

// The delay clamp, matching the validation gate's ceiling.
$GLOBALS['__test_scheduled_single'] = array();
$r_clamp = snt_cron_schedule_event_impl( $sn_owned_hook, array(), 99999 );
assert_true( is_array( $r_clamp ) && ( $r_clamp['scheduled_for'] - time() ) <= HOUR_IN_SECONDS, 'schedule: an over-long delay clamps to the one-hour ceiling' );
$GLOBALS['__test_scheduled_single'] = array();
$r_neg = snt_cron_schedule_event_impl( $sn_owned_hook, array(), -500 );
assert_true( is_array( $r_neg ) && $r_neg['scheduled_for'] >= time() - 1, 'schedule: a negative delay clamps to now, never into the past' );

// THE REGRESSION THIS RELEASE FIXES, exercised rather than grepped: the health
// hook must be SN-owned, so the rw-doored unschedule-cron-event refuses it.
assert_true( snt_cron_is_sn_owned( 'sn_health_scan_daily' ), 'the daily health hook is SN-owned (MISSING until v13.49.0)' );
$GLOBALS['__test_current_user_can'] = true;
$r_unsched_health = snt_cron_unschedule_event_impl( 'sn_health_scan_daily', array() );
assert_true( $r_unsched_health instanceof WP_Error, 'REGRESSION: unschedule now REFUSES the health hook — before v13.49.0 it would have silently stopped the daily scan' );


/* ════════════════════════════════════════════════════════════════════════
 * v13.49.0 — THE OWNED LIST IS DERIVABLE, SO DERIVE IT.
 *
 * snt_cron_sn_owned_hooks() is the guard that stops the rw-doored
 * unschedule-cron-event from silently killing this plugin's own recurring
 * work. It was hand-maintained against a fact that is fully derivable from
 * source, and it had drifted by TEN entries — every one of them a hook that
 * could be stopped with no error and no visible cause.
 *
 * This pin walks every wp_schedule_event() call site under inc/, resolves the
 * hook constant, and asserts the resulting name is in the list. It would have
 * caught all ten on the commit that introduced each.
 *
 * VACUITY GUARDS FIRST, and they are the point: a scanner that silently stops
 * matching reports a clean sweep. Both the call-site count and the resolution
 * count are asserted non-zero BEFORE any coverage claim, so a regex that rots
 * fails loudly instead of passing.
 * ════════════════════════════════════════════════════════════════════════ */

$sn_inc_dir   = __DIR__ . '/../inc';
$sn_sched_re  = '/wp_schedule_event\(\s*[^,]+,\s*[^,]+,\s*([A-Za-z_][A-Za-z0-9_]*|\'[^\']+\')\s*\)/';
$sn_call_toks = array();
foreach ( (array) snt_test_inc_files() as $sn_f ) {
	$sn_src = (string) file_get_contents( $sn_f );
	if ( preg_match_all( $sn_sched_re, $sn_src, $sn_m ) ) {
		foreach ( $sn_m[1] as $sn_tok ) {
			$sn_call_toks[ $sn_tok ] = basename( $sn_f );
		}
	}
}
assert_true( count( $sn_call_toks ) > 0, 'VACUITY GUARD: the wp_schedule_event() scan found call sites at all — a rotted regex must fail here, never report a clean sweep' );
assert_true( count( $sn_call_toks ) >= 15, 'VACUITY GUARD: the scan found the expected ORDER of magnitude of call sites (>=15), so a regex matching only a couple cannot pass' );

// Resolve each token to its hook string: a quoted literal is itself, a constant
// is looked up in inc/'s own const/define declarations.
$sn_const_vals = array();
foreach ( (array) snt_test_inc_files() as $sn_f ) {
	$sn_src = (string) file_get_contents( $sn_f );
	if ( preg_match_all( '/const\s+([A-Z_][A-Z0-9_]*)\s*=\s*\'([^\']+)\'/', $sn_src, $sn_c ) ) {
		foreach ( $sn_c[1] as $sn_i => $sn_n ) { $sn_const_vals[ $sn_n ] = $sn_c[2][ $sn_i ]; }
	}
	if ( preg_match_all( '/define\(\s*\'([A-Z_][A-Z0-9_]*)\'\s*,\s*\'([^\']+)\'/', $sn_src, $sn_d ) ) {
		foreach ( $sn_d[1] as $sn_i => $sn_n ) { $sn_const_vals[ $sn_n ] = $sn_d[2][ $sn_i ]; }
	}
}
assert_true( count( $sn_const_vals ) > 0, 'VACUITY GUARD: the constant resolver found declarations at all' );

$sn_owned_now  = snt_cron_sn_owned_hooks();
$sn_unresolved = array();
$sn_uncovered  = array();
$sn_checked    = 0;
foreach ( $sn_call_toks as $sn_tok => $sn_file ) {
	$sn_hook = ( 0 === strpos( $sn_tok, "'" ) ) ? trim( $sn_tok, "'" ) : ( $sn_const_vals[ $sn_tok ] ?? null );
	if ( null === $sn_hook ) {
		$sn_unresolved[] = $sn_tok . ' (' . $sn_file . ')';
		continue;
	}
	$sn_checked++;
	if ( ! in_array( $sn_hook, $sn_owned_now, true ) ) {
		$sn_uncovered[] = $sn_hook . ' (' . $sn_file . ')';
	}
}
assert_true( $sn_checked > 0, 'VACUITY GUARD: at least one call site actually RESOLVED to a hook name — an all-unresolved run must not read as full coverage' );
assert_eq( array(), $sn_unresolved, 'every scheduled hook token resolves to a name (an unresolvable one is a HOLE in this pin, not a pass)' );
assert_eq( array(), $sn_uncovered, 'PARITY: every recurring hook this plugin schedules is in snt_cron_sn_owned_hooks(), so the rw-doored unschedule refuses it' );


/* ════════════════════════════════════════════════════════════════════════
 * v13.56.1 — opt-in modules are not "missing" when they are OFF.
 * ════════════════════════════════════════════════════════════════════════ */
// (the global is seeded near the top of the file since 15.8.2: the localize
// summary now runs the health model, which reads this gate)
$GLOBALS['__gate_morning'] = false;
function snt_morning_brief_enabled() { return $GLOBALS['__gate_morning']; }
$GLOBALS['__test_actions']['snt_morning_brief_daily'] = true;

assert_true( false === snt_cron_hook_is_expected( 'snt_morning_brief_daily' ), 'opt-in OFF: the hook is NOT expected, so its absence is not a gap' );
$GLOBALS['__gate_morning'] = true;
assert_true( true === snt_cron_hook_is_expected( 'snt_morning_brief_daily' ), 'opt-in ON: the hook IS expected — the gate cannot hide a real gap' );
assert_true( true === snt_cron_hook_is_expected( 'sn_health_scan_daily' ), 'a hook with no gate stays expected (unchanged behaviour)' );
assert_true( true === snt_cron_hook_is_expected( 'snt_scheduled_reads_daily' ), 'a gated hook whose module is NOT LOADED stays expected — absence of the predicate never reads as OFF' );

// Through the summary: OFF must not appear in missing; ON + unscheduled MUST.
$GLOBALS['__gate_morning'] = false;
unset( $GLOBALS['__test_next_scheduled']['snt_morning_brief_daily'] );
$sum = snt_cron_health_summary_impl( time() );
assert_true( ! in_array( 'snt_morning_brief_daily', $sum['missing'], true ), 'summary: an OFF opt-in module is not reported missing (the false alarm this fixes)' );
$GLOBALS['__gate_morning'] = true;
$sum = snt_cron_health_summary_impl( time() );
assert_true( in_array( 'snt_morning_brief_daily', $sum['missing'], true ), 'summary: the SAME module switched ON with no schedule IS reported missing — the negative control' );

// 15.8.2 — sn_gsc_inspect_one is an on-demand single event (day 3 / day 10
// after a publish) and was never in the on-demand list, so it read as an
// expected recurring job with no schedule: "1 expected but not scheduled" on
// every cron-health read since 14.7.0.
echo "\n15.8.2: single-event hooks are on-demand, never missing\n";
assert_true( snt_cron_hook_is_on_demand( 'sn_gsc_inspect_one' ), 'sn_gsc_inspect_one is on-demand' );
unset( $GLOBALS['__test_next_scheduled']['sn_gsc_inspect_one'] );
$sum = snt_cron_health_summary_impl( time() );
assert_true( ! in_array( 'sn_gsc_inspect_one', $sum['missing'], true ), 'an unscheduled sn_gsc_inspect_one is NOT reported missing (the false alarm this fixes)' );
// DERIVED: every owned hook whose registry comment calls it a single event
// must be on-demand. Scans the list's own source so the next single event
// cannot repeat this.
require_once __DIR__ . '/lib/inc-population.php';
$sn_owned_src = snt_test_cron_dashboard_src(); // 2026-10-14: read every part of the split module.
preg_match_all( "/array\( '[A-Z_]+', '([a-z_]+)' \),[^\n]*single event/", $sn_owned_src, $sn_single_m );
assert_true( count( $sn_single_m[1] ) >= 2, 'vacuity: the scan found the single-event hooks in the registry (' . count( $sn_single_m[1] ) . ', floor 2)' );
foreach ( $sn_single_m[1] as $sn_single_hook ) {
	assert_true( snt_cron_hook_is_on_demand( $sn_single_hook ), "registry says single event, so on-demand: $sn_single_hook" );
}

// 15.8.2 — the localize summary carries the verdict and the next SN job.
echo "\n15.8.2: the localize summary judges, not only counts\n";
$GLOBALS['__test_cron_array'] = $__cron_fixture;
$sum_l = snt_cron_summary_for_localize();
assert_true( isset( $sum_l['health']['ok'] ) && isset( $sum_l['health']['summary'] ), 'health carries ok + summary' );
assert_true( is_array( $sum_l['next'] ) && '' !== (string) $sum_l['next']['hook'] && is_int( $sum_l['next']['in_s'] ), 'next names the soonest SN job with its seconds-until' );
assert_true( snt_cron_is_sn_owned( $sum_l['next']['hook'] ), 'and it is one of ours' );

// PARITY, derived: every module that unschedules its own hook beside an
// enable predicate must have a gate entry. Vacuity guards first.
$sn_src_files = snt_test_inc_files();
$sn_gated_modules = array();
foreach ( $sn_src_files as $f ) {
	$src = (string) file_get_contents( $f );
	if ( false === strpos( $src, 'wp_unschedule_event(' ) ) { continue; }
	if ( preg_match( '/function (snt?_[a-z_]+_(?:enabled|is_ready))\(\)/', $src, $m ) && preg_match( '/wp_schedule_event\([^;]*,\s*([A-Z_]+)\s*\)/', $src, $h ) ) {
		$sn_gated_modules[ $h[1] ] = $m[1];
	}
}
assert_true( count( $sn_gated_modules ) >= 4, 'vacuity: the opt-in scan found the expected order of magnitude of gated modules (>=4)' );
$sn_gate_consts = array();
foreach ( (array) snt_test_inc_files() as $f ) {
	// BOTH declaration forms, resolved to VALUES. A resolver that knows only
	// `const` leaves every define()'d hook unresolved — and unresolved must
	// FAIL, never skip, or the pin reports parity over a partial set.
	$src_c = (string) file_get_contents( $f );
	if ( preg_match_all( "/const\s+([A-Z_]+)\s*=\s*'([a-z_]+)'/", $src_c, $c ) ) {
		foreach ( $c[1] as $i => $n ) { $sn_gate_consts[ $n ] = $c[2][ $i ]; }
	}
	if ( preg_match_all( "/define\(\s*'([A-Z_]+)'\s*,\s*'([a-z_]+)'/", $src_c, $d ) ) {
		foreach ( $d[1] as $i => $n ) { $sn_gate_consts[ $n ] = $d[2][ $i ]; }
	}
}
$sn_gates_declared = snt_cron_opt_in_gates();
$sn_uncovered = array();
foreach ( $sn_gated_modules as $const => $pred ) {
	$hook = $sn_gate_consts[ $const ] ?? null;
	if ( null === $hook ) { $sn_uncovered[] = "$const (unresolved)"; continue; }
	if ( ( $sn_gates_declared[ $hook ] ?? '' ) !== $pred ) { $sn_uncovered[] = "$hook -> $pred"; }
}
assert_eq( array(), $sn_uncovered, 'PARITY: every self-unscheduling opt-in module has its gate declared, with the RIGHT predicate' );

// The alarm and the constant, split. Four combinations, plus the system-cron escape.
echo "\ncron_stalled_no_runner vs disable_wp_cron\n";
foreach ( array(
	array( true, false, false, true, true ),   // constant on, nothing fired: alarm
	array( true, true, false, true, false ),   // constant on, fired: constant true, no alarm (the misread case)
	array( false, false, false, false, false ),
	array( false, true, false, false, false ),
	array( true, false, true, true, false ),   // constant on, stale, system cron declared: no alarm
) as $c ) {
	$f = snt_cron_constant_flags( $c[0], $c[1], $c[2] );
	assert_eq( $c[3], $f['disable_wp_cron'], sprintf( 'disable_wp_cron: const=%d fired=%d sys=%d', $c[0], $c[1], $c[2] ) );
	assert_eq( $c[4], $f['cron_stalled_no_runner'], sprintf( 'cron_stalled_no_runner: const=%d fired=%d sys=%d', $c[0], $c[1], $c[2] ) );
}
$sum = snt_cron_health_summary_impl( time() );
assert_true( array_key_exists( 'disable_wp_cron', $sum ) && array_key_exists( 'cron_stalled_no_runner', $sum ), 'the payload carries both new fields' );
assert_eq( $sum['cron_stalled_no_runner'], $sum['cron_disabled_constant'], 'the deprecated field keeps the alarm value' );
assert_eq( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON, $sum['disable_wp_cron'], 'disable_wp_cron is the constant, nothing else' );

// 2026-12-16: cron-health-summary is declared to the AI Workspace
// (inc/ai-workspace-tools-data.php), so its output can go to a model
// provider. Every field it returns is pinned here: a count, a status word, a
// timestamp, a flag, a cron hook name, or the sentence built from counts. A
// new field fails this until someone reads what it carries.
echo "\ncron-health-summary: every returned field is on the verified list\n";
$sn_ws_allowed = array( 'ok', 'status', 'checked_at', 'recurring', 'on_schedule', 'overdue', 'job', 'cadence', 'overdue_by', 'missing', 'cron_disabled_constant', 'cron_stalled_no_runner', 'disable_wp_cron', 'summary' );
$sn_ws_top     = array( 'ok', 'status', 'checked_at', 'recurring', 'on_schedule', 'overdue', 'missing', 'cron_disabled_constant', 'cron_stalled_no_runner', 'disable_wp_cron', 'summary' );
// One pattern each, held in a variable, so the pattern asserted on is the pattern applied.
$sn_ws_id_re   = '/\\A[A-Za-z0-9_]+\\z/';
$sn_ws_sum_re  = '/\\A(All \\d+ recurring jobs are firing on schedule\\.|\\d+ of \\d+ recurring jobs on schedule; (\\d+ overdue|\\d+ expected but not scheduled|DISABLE_WP_CRON is set, nothing fired recently, and no system cron is declared)(, (\\d+ expected but not scheduled|DISABLE_WP_CRON is set, nothing fired recently, and no system cron is declared))*\\.)\\z/';
$sn_ws_typed   = static function ( $s ) {
	foreach ( $s['overdue'] as $row ) {
		if ( ! is_string( $row['job'] ?? null ) || ! is_int( $row['cadence'] ?? null ) || ! is_int( $row['overdue_by'] ?? null ) ) { return false; }
	}
	return is_bool( $s['ok'] ) && is_bool( $s['cron_disabled_constant'] ) && is_bool( $s['cron_stalled_no_runner'] ) && is_bool( $s['disable_wp_cron'] )
		&& is_int( $s['checked_at'] ) && is_int( $s['recurring'] ) && is_int( $s['on_schedule'] )
		&& in_array( $s['status'], array( 'good', 'recommended', 'critical' ), true )
		&& is_string( $s['summary'] ) && array() === array_filter( $s['missing'], static function ( $n ) { return ! is_string( $n ); } );
};
$sn_ws_named   = static function ( $s ) use ( $sn_ws_id_re ) {
	return array_values( array_filter( array_merge( $s['missing'], array_column( $s['overdue'], 'job' ) ), static function ( $n ) use ( $sn_ws_id_re ) { return 1 !== preg_match( $sn_ws_id_re, (string) $n ); } ) );
};
unset( $GLOBALS['__test_next_scheduled']['sn_health_scan_daily'] );
// One overdue job, so a BUILT overdue row is walked, not just read from the code:
// scheduled, on a 5 minute cadence, last fired 1000 s ago (more than twice it).
$sn_ws_od_hook = '';
foreach ( snt_cron_sn_owned_hooks() as $sn_ws_h ) {
	if ( ! snt_cron_hook_is_on_demand( $sn_ws_h ) && snt_cron_hook_is_expected( $sn_ws_h ) && 'sn_health_scan_daily' !== $sn_ws_h ) { $sn_ws_od_hook = $sn_ws_h; break; }
}
$GLOBALS['__test_schedules']['sn_test_5min']                                 = array( 'interval' => 300 );
$GLOBALS['__test_schedule_slug'][ $sn_ws_od_hook ]                           = 'sn_test_5min';
$GLOBALS['__test_next_scheduled'][ $sn_ws_od_hook ]                          = time() + 300;
$GLOBALS['__test_options'][ 'snt_cron_last_fired_' . md5( $sn_ws_od_hook ) ] = time() - 1000;
// Through the REGISTERED execute callback, the function the Workspace would run.
require_once __DIR__ . '/../inc/abilities-cron.php';
assert_true( 1 === preg_match( "/wp_register_ability\( 'signal-noise\/cron-health-summary'.{0,2500}?'execute_callback'\s*=>\s*'snt_ability_cron_health_summary'/s", (string) file_get_contents( __DIR__ . '/../inc/abilities-cron.php' ) ), 'the registration names snt_ability_cron_health_summary as its execute callback' );
$sum = snt_ability_cron_health_summary( null );
assert_true( is_array( $sum ) && 1 === count( $sum['overdue'] ) && $sn_ws_od_hook === $sum['overdue'][0]['job'], 'the fixture has one overdue job, so a built overdue row was walked' );
assert_eq( array( 'job', 'cadence', 'overdue_by' ), array_keys( $sum['overdue'][0] ?? array() ), 'the built overdue row is exactly job, cadence, overdue_by' );
assert_eq( $sn_ws_top, array_keys( $sum ), 'the payload has exactly these top-level keys, in this order: a new key fails here even when it holds nothing' );
assert_true( $sn_ws_typed( $sum ), 'status is one of three fixed words, the flags are booleans, the counts and timestamp are integers, an overdue row is a hook name and two integers, summary is a string and missing is a list of strings' );
$sn_ws_keys = array();
$sn_ws_walk = static function ( $v, $key ) use ( &$sn_ws_walk, &$sn_ws_keys ) {
	if ( ! is_array( $v ) ) { $sn_ws_keys[ $key ] = true; return; }
	foreach ( $v as $k => $child ) { $sn_ws_walk( $child, is_int( $k ) ? $key : $k ); }
};
$sn_ws_walk( $sum, '' );
assert_eq( array(), array_values( array_diff( array_keys( $sn_ws_keys ), $sn_ws_allowed ) ), 'no leaf value sits under a key that is not on the list' );
assert_true( count( $sum['missing'] ) > 0, 'the fixture has missing jobs (' . count( $sum['missing'] ) . '), so the list branch was walked' );
assert_true( 1 !== preg_match( $sn_ws_id_re, "sn_hook\n" ) && 1 === preg_match( $sn_ws_id_re, 'sn_hook' ), 'the identifier pattern takes a hook name and refuses one with a trailing newline' );
assert_eq( array(), $sn_ws_named( $sum ), 'every job named is a cron hook identifier, not free text' );
assert_true( 1 !== preg_match( $sn_ws_sum_re, $sum['summary'] . "\n" ), 'the summary pattern refuses a trailing newline' );
assert_true( 1 === preg_match( $sn_ws_sum_re, $sum['summary'] ), 'the summary sentence is counts and fixed words: ' . $sum['summary'] );

// The `good` branch builds its own sentence and could grow its own key: the
// same pins on a fixture with nothing overdue and nothing missing.
echo "\ncron-health-summary: the good branch is pinned to the same list\n";
fix4_reset_healthy_fixture();
$GLOBALS['__test_apply_filters']['sn_cron_system_cron_configured'] = true;
$sum_good = snt_ability_cron_health_summary( null );
assert_true( is_array( $sum_good ) && 'good' === $sum_good['status'] && true === $sum_good['ok'] && array() === $sum_good['overdue'] && array() === $sum_good['missing'], 'the fixture is good: nothing overdue, nothing missing' );
assert_eq( $sn_ws_top, array_keys( $sum_good ), 'the good payload has exactly the same top-level keys, in the same order' );
assert_true( $sn_ws_typed( $sum_good ), 'the good payload has the same types' );
assert_eq( array(), $sn_ws_named( $sum_good ), 'the good payload names no job that is not a hook identifier' );
$sn_ws_keys = array();
$sn_ws_walk( $sum_good, '' );
assert_eq( array(), array_values( array_diff( array_keys( $sn_ws_keys ), $sn_ws_allowed ) ), 'no leaf value of the good payload sits under a key that is not on the list' );
assert_true( 1 === preg_match( $sn_ws_sum_re, $sum_good['summary'] ) && 0 === strpos( $sum_good['summary'], 'All ' ), 'the good summary is the fixed sentence with one count: ' . $sum_good['summary'] );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
