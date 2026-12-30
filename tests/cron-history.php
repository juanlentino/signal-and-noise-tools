<?php
/**
 * Standalone fixture tests for inc/cron-history.php.
 *
 * Stubs the wpdb global with an in-memory backing store so we can
 * exercise the INSERT / SELECT / DELETE pure-logic without a live DB.
 * The retention logic + per-hook cap pass are both verified.
 *
 * Run: php tests/cron-history.php
 *
 * @since plugin v3.2.0
 */

// SECURITY: Prevent web access. This file is a test fixture, not a runtime
// module. Direct HTTP GET to this path would either bootstrap WordPress
// (contracts-smoke.php) or leak internal structure (all others). Allow only
// CLI / WP-CLI invocations.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
    http_response_code( 404 );
    exit;
}

define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
// wpdb output-type constants (WP defines these in wp-db.php).
if ( ! defined( 'OBJECT' )   ) define( 'OBJECT',   'OBJECT' );
if ( ! defined( 'OBJECT_K' ) ) define( 'OBJECT_K', 'OBJECT_K' );
if ( ! defined( 'ARRAY_A' )  ) define( 'ARRAY_A',  'ARRAY_A' );
if ( ! defined( 'ARRAY_N' )  ) define( 'ARRAY_N',  'ARRAY_N' );

$GLOBALS['__test_added_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $cb = null, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__test_added_actions'][ $hook ] = array( $cb, $accepted_args );
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $cb = null, $priority = 10, $accepted_args = 1 ) {}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook ) { return false; }
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event() {}
}

$GLOBALS['__test_options'] = array();
function get_option( $key, $default = false ) {
	return isset( $GLOBALS['__test_options'][ $key ] ) ? $GLOBALS['__test_options'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['__test_options'][ $key ] = $value;
	return true;
}

// The process cache, which the settled check must NOT trust: it can hold the
// list from before the other runner saved. The stored row is __test_cron.
function _get_cron_array() { return $GLOBALS['__test_cron_cache'] ?? array(); }
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) { return is_string( $v ) && '' !== $v ? @unserialize( $v ) : $v; }
}
function current_action() {
	return isset( $GLOBALS['__test_current_action'] ) ? $GLOBALS['__test_current_action'] : '';
}

class WP_Error {
	public $code; public $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

// ─── wpdb stub ────────────────────────────────────────────────────────
class Stub_wpdb {
	public $prefix = 'wp_';
	public $options = 'wp_options';

	public function get_var( $query ) {
		// The stored cron row (the settled check reads it uncached).
		return false !== strpos( $query, "option_name = 'cron'" ) ? serialize( $GLOBALS['__test_cron'] ?? array() ) : null;
	}
	public $last_error = '';
	public $rows = array(); // table => array of row arrays
	private $auto_id = 1;

	public function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }

	public function prepare( $query, ...$args ) {
		// Args were unpacked already if they came as ...$args; if a
		// single array was passed (wp's old call pattern), re-flatten.
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$out = $query;
		foreach ( $args as $a ) {
			$rep = is_int( $a ) ? (string) $a
				: ( is_float( $a ) ? (string) $a
				: "'" . addslashes( (string) $a ) . "'" );
			$out = preg_replace( '/%s|%d|%f/', $rep, $out, 1 );
		}
		return $out;
	}

	public function insert( $table, $row, $formats = null ) {
		if ( ! isset( $this->rows[ $table ] ) ) {
			$this->rows[ $table ] = array();
		}
		$row = array_merge( array( 'id' => $this->auto_id++ ), $row );
		$this->rows[ $table ][] = $row;
		return 1;
	}

	public function get_results( $query, $output = OBJECT_K ) {
		// Crude parse of "SELECT ... FROM <table> WHERE hook = '<hook>' ORDER BY ... LIMIT <n>"
		if ( ! preg_match( '/FROM\s+(\S+)/', $query, $tm ) ) return array();
		$table = $tm[1];
		$rows = isset( $this->rows[ $table ] ) ? $this->rows[ $table ] : array();

		if ( preg_match( "/WHERE hook = '([^']*)'/", $query, $hm ) ) {
			$rows = array_values( array_filter( $rows, function( $r ) use ( $hm ) {
				return isset( $r['hook'] ) && $r['hook'] === $hm[1];
			} ) );
		}
		// Sort by fired_at desc + id desc (mirrors the impl's ORDER BY).
		usort( $rows, function( $a, $b ) {
			$cmp = strcmp( $b['fired_at'], $a['fired_at'] );
			if ( $cmp !== 0 ) return $cmp;
			return $b['id'] - $a['id'];
		} );
		if ( preg_match( '/LIMIT (\d+)/', $query, $lm ) ) {
			$rows = array_slice( $rows, 0, (int) $lm[1] );
		}
		return $rows;
	}

	public function get_col( $query ) {
		// Distinct-hooks query OR id-keep query.
		if ( strpos( $query, 'SELECT DISTINCT hook' ) === 0 ) {
			if ( ! preg_match( '/FROM\s+(\S+)/', $query, $tm ) ) return array();
			$rows = isset( $this->rows[ $tm[1] ] ) ? $this->rows[ $tm[1] ] : array();
			$out = array();
			foreach ( $rows as $r ) { $out[ $r['hook'] ] = true; }
			return array_keys( $out );
		}
		if ( strpos( $query, 'SELECT id FROM' ) === 0 ) {
			$rows = $this->get_results( $query, ARRAY_A );
			return array_map( function( $r ) { return $r['id']; }, $rows );
		}
		return array();
	}

	public function query( $query ) {
		// Handle DELETE only — that's all the impl uses query() for.
		if ( strpos( $query, 'DELETE FROM' ) !== 0 ) return false;
		if ( ! preg_match( '/DELETE FROM\s+(\S+)/', $query, $tm ) ) return false;
		$table = $tm[1];
		if ( ! isset( $this->rows[ $table ] ) ) return 0;

		// Two delete shapes the impl uses:
		//   a. window: WHERE fired_at < ( UTC_TIMESTAMP() - INTERVAL N DAY )
		//   b. cap:    WHERE hook = '<h>' AND id NOT IN ( id1,id2,... )
		$before = count( $this->rows[ $table ] );

		if ( preg_match( '/INTERVAL (\d+) DAY/', $query, $dm ) ) {
			$cutoff = strtotime( gmdate( 'Y-m-d H:i:s' ) ) - ( (int) $dm[1] * DAY_IN_SECONDS );
			$this->rows[ $table ] = array_values( array_filter( $this->rows[ $table ], function( $r ) use ( $cutoff ) {
				return strtotime( $r['fired_at'] . ' UTC' ) >= $cutoff;
			} ) );
		} elseif ( preg_match( "/WHERE hook = '([^']*)' AND id NOT IN \( ([^)]+) \)/", $query, $m ) ) {
			$hook = $m[1];
			$keep_ids = array_map( 'intval', explode( ',', $m[2] ) );
			$this->rows[ $table ] = array_values( array_filter( $this->rows[ $table ], function( $r ) use ( $hook, $keep_ids ) {
				if ( $r['hook'] !== $hook ) return true;
				return in_array( (int) $r['id'], $keep_ids, true );
			} ) );
		}
		return $before - count( $this->rows[ $table ] );
	}
}

$GLOBALS['wpdb'] = new Stub_wpdb();
// Pretend the install already ran so maybe_install short-circuits.
$GLOBALS['__test_options']['snt_cron_history_db_version'] = '1';

require_once __DIR__ . '/../inc/cron-history.php';

// ─── Harness ──────────────────────────────────────────────────────────
$pass = 0; $fail = 0;
function ch_assert_eq( $expected, $actual, $msg ) {
	global $pass, $fail;
	if ( $expected === $actual ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $expected, true ) . "\n    Actual:   " . var_export( $actual, true ) . "\n"; }
}
function ch_assert_true( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  PASS: $msg\n"; } else { $fail++; echo "  FAIL: $msg\n"; }
}

// ─── Test 1: record + read round-trip ────────────────────────────────
echo "\nTest 1: snt_cron_history_record + snt_cron_history_for_hook\n";
ch_assert_true( snt_cron_history_record( 'my_hook', array(), 42.7 ), 'record returns true' );
$rows = snt_cron_history_for_hook( 'my_hook' );
ch_assert_eq( 1, count( $rows ), 'one row read back' );
ch_assert_eq( 'my_hook', $rows[0]['hook'], 'hook echoed' );
ch_assert_eq( 43, $rows[0]['elapsed_ms'], 'elapsed_ms rounded from 42.7 → 43' );
ch_assert_eq( true, $rows[0]['success'], 'success defaults true' );
ch_assert_eq( null, $rows[0]['error_message'], 'no error_message on success' );

// ─── Test 2: failure path captures error ──────────────────────────────
echo "\nTest 2: failure path captures error_message\n";
snt_cron_history_record( 'fail_hook', array(), 12.0, false, 'boom' );
$rows = snt_cron_history_for_hook( 'fail_hook' );
ch_assert_eq( 1, count( $rows ), 'one fail row' );
ch_assert_eq( false, $rows[0]['success'], 'success=false' );
ch_assert_eq( 'boom', $rows[0]['error_message'], 'error_message captured' );

// ─── Test 3: empty hook rejected ──────────────────────────────────────
echo "\nTest 3: empty hook is rejected\n";
ch_assert_eq( false, snt_cron_history_record( '', array(), 1.0 ), 'empty hook returns false' );
ch_assert_eq( false, snt_cron_history_record( null, array(), 1.0 ), 'null hook returns false' );

// ─── Test 4: elapsed_ms boundary clamp ────────────────────────────────
echo "\nTest 4: elapsed_ms clamps to mediumint range\n";
snt_cron_history_record( 'big_hook', array(), 99999999 );
$rows = snt_cron_history_for_hook( 'big_hook' );
ch_assert_eq( 16777215, $rows[0]['elapsed_ms'], 'huge elapsed clamps to mediumint max' );
snt_cron_history_record( 'neg_hook', array(), -50 );
$rows = snt_cron_history_for_hook( 'neg_hook' );
ch_assert_eq( 0, $rows[0]['elapsed_ms'], 'negative elapsed clamps to 0' );

// ─── Test 5: error_message truncation ─────────────────────────────────
echo "\nTest 5: error_message truncates to 4096\n";
$huge = str_repeat( 'x', 5000 );
snt_cron_history_record( 'msg_hook', array(), null, false, $huge );
$rows = snt_cron_history_for_hook( 'msg_hook' );
ch_assert_eq( 4096, strlen( $rows[0]['error_message'] ), 'message truncated at 4096 chars' );

// ─── Test 6: limit bounds ─────────────────────────────────────────────
echo "\nTest 6: snt_cron_history_for_hook limit bounds (1–100)\n";
// Seed 15 rows for one hook.
for ( $i = 0; $i < 15; $i++ ) {
	snt_cron_history_record( 'paged_hook', array(), $i );
}
ch_assert_eq( 10, count( snt_cron_history_for_hook( 'paged_hook' ) ), 'default limit is 10' );
ch_assert_eq( 15, count( snt_cron_history_for_hook( 'paged_hook', 50 ) ), 'limit 50 returns all 15' );
ch_assert_eq( 1, count( snt_cron_history_for_hook( 'paged_hook', 0 ) ), 'limit 0 clamps to 1' );
ch_assert_eq( 15, count( snt_cron_history_for_hook( 'paged_hook', 9999 ) ), 'limit 9999 clamps to 100 (only 15 rows exist)' );

// ─── Test 7: newest-first ordering ────────────────────────────────────
echo "\nTest 7: rows returned newest-first\n";
$rows = snt_cron_history_for_hook( 'paged_hook', 3 );
ch_assert_true( $rows[0]['id'] > $rows[1]['id'] && $rows[1]['id'] > $rows[2]['id'], 'ids descend (newest first)' );

// ─── Test 8: per-hook isolation ───────────────────────────────────────
echo "\nTest 8: per-hook isolation in SELECT\n";
ch_assert_eq( 1, count( snt_cron_history_for_hook( 'my_hook' ) ), 'my_hook still has 1 row after paged_hook seeded 15' );

// ─── Test 9: prune — 30-day window ────────────────────────────────────
echo "\nTest 9: snt_cron_history_prune drops rows older than 30 days\n";
// Inject a row 60 days old.
$old_table = $GLOBALS['wpdb']->prefix . 'snt_cron_history';
$GLOBALS['wpdb']->rows[ $old_table ][] = array(
	'id'             => 9999,
	'hook'           => 'paged_hook',
	'args_signature' => '',
	'fired_at'       => gmdate( 'Y-m-d H:i:s', time() - ( 60 * DAY_IN_SECONDS ) ),
	'elapsed_ms'     => 1,
	'success'        => 1,
	'error_message'  => null,
);
$before_prune = count( $GLOBALS['wpdb']->rows[ $old_table ] );
snt_cron_history_prune();
$after_prune  = count( $GLOBALS['wpdb']->rows[ $old_table ] );
ch_assert_true( $after_prune < $before_prune, 'prune removed at least one row' );
$has_old = false;
foreach ( $GLOBALS['wpdb']->rows[ $old_table ] as $r ) {
	if ( $r['id'] === 9999 ) { $has_old = true; break; }
}
ch_assert_eq( false, $has_old, '60-day-old row no longer present' );

// ─── Test 10: prune — per-hook cap ────────────────────────────────────
echo "\nTest 10: snt_cron_history_prune enforces per-hook cap\n";
// Reset table; seed 1010 rows for one hook with fresh timestamps.
$GLOBALS['wpdb']->rows[ $old_table ] = array();
for ( $i = 0; $i < 1010; $i++ ) {
	snt_cron_history_record( 'noisy_hook', array(), $i );
}
ch_assert_eq( 1010, count( snt_cron_history_for_hook( 'noisy_hook', 100 ) ) >= 100 ? count( $GLOBALS['wpdb']->rows[ $old_table ] ) : -1, 'fixture seeded 1010 rows' );
snt_cron_history_prune();
$remaining = count( $GLOBALS['wpdb']->rows[ $old_table ] );
ch_assert_eq( 1000, $remaining, 'cap pass trims to exactly 1000 rows' );

// ─── Test 11: #1228 — post_cb records the REAL args, not always empty ──
echo "\nTest 11: snt_cron_history_post_cb() records the real args\n";
$GLOBALS['wpdb']->rows[ $old_table ] = array();
$GLOBALS['__test_current_action'] = 'sn_some_cron_hook';
snt_cron_history_pre_cb();
// WP invokes the do_action callback with the hook's real scheduled args —
// simulated here by calling post_cb with them directly (accepted_args on
// the real add_action() is what makes WP do this on a live site).
snt_cron_history_post_cb( 'post-id-42', 'some-arg' );
$rows = snt_cron_history_for_hook( 'sn_some_cron_hook', 1 );
$expected_sig = md5( serialize( array( 'post-id-42', 'some-arg' ) ) );
$empty_sig    = md5( serialize( array() ) );
ch_assert_eq( $expected_sig, $rows[0]['args_signature'] ?? null, 'args_signature reflects the REAL args the hook fired with' );
ok_ne( $empty_sig, $rows[0]['args_signature'] ?? null, 'args_signature is NOT the always-empty-args hash (#1228)' );
// ─── Test 11b: a job that says it failed leaves a failed row with its reasons ──
echo "\nTest 11b: a job that reports a failure is a failed row, and only that job\n";
$report = static function ( $why ) { if ( function_exists( 'snt_cron_report_failure' ) ) { snt_cron_report_failure( $why ); } };
$report( 'left over from a page view' );
$GLOBALS['__test_current_action'] = 'sn_refused_hook';
snt_cron_history_pre_cb();
$report( 'HTTP 503' );
$report( ' HTTP 503 ' );
$report( '' );
$report( 'the list was not read' );
snt_cron_history_post_cb();
$row = snt_cron_history_for_hook( 'sn_refused_hook', 1 )[0] ?? array();
ch_assert_eq( false, $row['success'] ?? null, 'the row is failed' );
ch_assert_eq( 'HTTP 503; the list was not read', $row['error_message'] ?? null, 'with every reason once, and none from before the run' );
$GLOBALS['__test_current_action'] = 'sn_next_hook';
snt_cron_history_pre_cb();
snt_cron_history_post_cb();
$row = snt_cron_history_for_hook( 'sn_next_hook', 1 )[0] ?? array();
ch_assert_true( true === ( $row['success'] ?? null ) && null === $row['error_message'], 'the next job in the same request is not blamed for it' );
$GLOBALS['__test_current_action'] = 'sn_long_hook';
snt_cron_history_pre_cb();
for ( $i = 0; $i < 40; $i++ ) { $report( $i . str_repeat( 'x', 900 ) ); }
snt_cron_history_post_cb();
$row = snt_cron_history_for_hook( 'sn_long_hook', 1 )[0] ?? array();
ch_assert_true( false === ( $row['success'] ?? null ) && strlen( (string) $row['error_message'] ) <= 4096 && 0 === strpos( (string) $row['error_message'], '0xxx' ), 'a job that reports without end stays within the column' );

echo "\nTest 11c: whether a job's last run failed\n";
$last = static fn( $rows ) => function_exists( 'snt_cron_last_run_failed' ) ? snt_cron_last_run_failed( $rows ) : 'missing';
$run  = static fn( $ok, $ts, $ms = 1000 ) => array( 'success' => $ok, 'fired_at_ts' => $ts, 'elapsed_ms' => $ms );
ch_assert_eq( null, $last( array() ), 'no recorded run: nothing to say' );
ch_assert_eq( true, $last( array( $run( false, 500 ), $run( true, 100 ) ) ), 'the last run failed' );
ch_assert_eq( false, $last( array( $run( true, 500 ), $run( false, 100 ) ) ), 'a clean run after a failed one: over' );
ch_assert_eq( true, $last( array( $run( true, 500, 2000 ), $run( false, 498 ) ) ), 'WordPress could not reschedule it in the same request as this clean run: still failed' );

// ─── Test 12: a run that dies leaves a failed row, not nothing ──
echo "\nTest 12: a hook that starts and never finishes is recorded as died mid-run\n";
$GLOBALS['__test_current_action'] = 'sn_dies_hook';
snt_cron_history_pre_cb();
snt_cron_history_shutdown_cb(); // what PHP runs after a fatal or the time limit
$died = snt_cron_history_for_hook( 'sn_dies_hook', 1 );
ch_assert_true( isset( $died[0] ) && empty( $died[0]['success'] ) && 0 === strpos( (string) ( $died[0]['error_message'] ?? '' ), 'Died mid-run' ), 'a failed row naming the death' );
$before = count( snt_cron_history_for_hook( 'sn_some_cron_hook', 100 ) );
snt_cron_history_shutdown_cb();
ch_assert_eq( $before, count( snt_cron_history_for_hook( 'sn_some_cron_hook', 100 ) ), 'a hook that finished is not recorded again at shutdown' );
ch_assert_eq( 1, count( snt_cron_history_for_hook( 'sn_dies_hook', 100 ) ), 'the death is recorded once' );

// ─── Test 13: core's cron event errors (wp-cron.php, since 6.1) ──
// wp-cron.php reschedules a recurring event, then unschedules it, then runs it.
// Either step can fail (the cron option could not be saved, the schedule no
// longer exists); core logs it and fires an action, and nothing listened.
echo "\nTest 13: core's cron_reschedule_event_error and cron_unschedule_event_error are failed rows\n";
foreach ( array( 'cron_reschedule_event_error', 'cron_unschedule_event_error' ) as $h ) {
	$reg = $GLOBALS['__test_added_actions'][ $h ] ?? null;
	ch_assert_true( is_array( $reg ) && is_callable( $reg[0] ) && 3 === $reg[1], "hooked with three arguments: $h" );
}
$reg = $GLOBALS['__test_added_actions']['cron_reschedule_event_error'] ?? null;
if ( is_array( $reg ) && is_callable( $reg[0] ) ) {
	$GLOBALS['__test_current_action'] = 'cron_reschedule_event_error';
	call_user_func( $reg[0], new WP_Error( 'invalid_schedule', 'Event schedule does not exist.' ), 'sn_resched_hook', array( 'schedule' => 'gone', 'args' => array( 7 ), 'interval' => 60 ) );
	$r = snt_cron_history_for_hook( 'sn_resched_hook', 1 );
	ch_assert_true( isset( $r[0] ) && false === $r[0]['success'], 'a reschedule error is a failed row for the hook' );
	ch_assert_true( false !== strpos( (string) ( $r[0]['error_message'] ?? '' ), 'invalid_schedule: Event schedule does not exist.' ) && false !== stripos( (string) ( $r[0]['error_message'] ?? '' ), 'reschedule' ), 'the row names the step, the code and the message' );
	ch_assert_eq( md5( serialize( array( 7 ) ) ), $r[0]['args_signature'] ?? null, 'the row carries the event args signature, so it lines up with the dashboard row' );
}
$reg = $GLOBALS['__test_added_actions']['cron_unschedule_event_error'] ?? null;
if ( is_array( $reg ) && is_callable( $reg[0] ) ) {
	$GLOBALS['__test_current_action'] = 'cron_unschedule_event_error';
	$GLOBALS['__test_cron'] = array( time() - 30 => array( 'sn_unsched_hook' => array( md5( serialize( array() ) ) => array() ) ) ); // the due copy is still there: the save really failed
	call_user_func( $reg[0], new WP_Error( 'could_not_set', 'The cron event list could not be saved.' ), 'sn_unsched_hook', array( 'schedule' => false, 'args' => array() ) );
	$r = snt_cron_history_for_hook( 'sn_unsched_hook', 1 );
	ch_assert_true( isset( $r[0] ) && false === $r[0]['success'] && false !== stripos( (string) $r[0]['error_message'], 'unschedule' ) && false !== strpos( (string) $r[0]['error_message'], 'could_not_set' ), 'an unschedule error is a failed row naming the step and the code' );
}

// ─── Test 14: an overlapping runner's could_not_set is not a failure (2026-10-25) ──
// Two cron runners overlapped during a plugin install; the second rescheduled
// an event the first had already saved, update_option() saw no change, and
// core reported could_not_set. The list was right; the row was a false alarm.
echo "\nTest 14: could_not_set is a failure only when the list is not as the step wanted\n";
$resched = $GLOBALS['__test_added_actions']['cron_reschedule_event_error'][0] ?? null;
$unsched = $GLOBALS['__test_added_actions']['cron_unschedule_event_error'][0] ?? null;
$sig     = md5( serialize( array() ) );
$nset    = static fn() => new WP_Error( 'could_not_set', 'The cron event list could not be saved.' );
$rows    = static fn( $h ) => count( snt_cron_history_for_hook( $h, 100 ) );
if ( is_callable( $resched ) && is_callable( $unsched ) ) {
	$GLOBALS['__test_current_action'] = 'cron_reschedule_event_error';
	$GLOBALS['__test_cron'] = array( time() - 5 => array( 'sn_race_hook' => array( $sig => array() ) ), time() + 295 => array( 'sn_race_hook' => array( $sig => array() ) ) );
	call_user_func( $resched, $nset(), 'sn_race_hook', array( 'schedule' => 'sn_five_minutes', 'args' => array(), 'interval' => 300 ) );
	ch_assert_eq( 0, $rows( 'sn_race_hook' ), 'reschedule could_not_set with the next copy already in the list: no failed row' );

	$GLOBALS['__test_current_action'] = 'cron_unschedule_event_error';
	$GLOBALS['__test_cron'] = array( time() + 295 => array( 'sn_race_hook' => array( $sig => array() ) ) );
	call_user_func( $unsched, $nset(), 'sn_race_hook', array( 'schedule' => 'sn_five_minutes', 'args' => array() ) );
	ch_assert_eq( 0, $rows( 'sn_race_hook' ), 'unschedule could_not_set with the due copy already gone: no failed row' );

	$GLOBALS['__test_current_action'] = 'cron_reschedule_event_error';
	$GLOBALS['__test_cron'] = array( time() - 5 => array( 'sn_lost_hook' => array( $sig => array() ) ) );
	call_user_func( $resched, $nset(), 'sn_lost_hook', array( 'schedule' => 'sn_five_minutes', 'args' => array(), 'interval' => 300 ) );
	ch_assert_eq( 1, $rows( 'sn_lost_hook' ), 'reschedule could_not_set with no future copy: the job would not come back, so it IS a failed row' );

	$GLOBALS['__test_cron'] = array( time() + 295 => array( 'sn_other_args' => array( md5( serialize( array( 9 ) ) ) => array() ) ) );
	call_user_func( $resched, $nset(), 'sn_other_args', array( 'schedule' => 'sn_five_minutes', 'args' => array(), 'interval' => 300 ) );
	ch_assert_eq( 1, $rows( 'sn_other_args' ), 'a future copy with other args does not settle it' );

	// The reviewer's case: this runner cached the options before the other one
	// saved, so its cache has no future copy while the stored row does.
	$GLOBALS['__test_cron_cache'] = array( time() - 5 => array( 'sn_stale_cache' => array( $sig => array() ) ) );
	$GLOBALS['__test_cron']       = array( time() + 295 => array( 'sn_stale_cache' => array( $sig => array() ) ) );
	call_user_func( $resched, $nset(), 'sn_stale_cache', array( 'schedule' => 'sn_five_minutes', 'args' => array(), 'interval' => 300 ) );
	ch_assert_eq( 0, $rows( 'sn_stale_cache' ), 'a stale process cache does not matter: the stored row decides' );
	$GLOBALS['__test_cron_cache'] = array();
	$GLOBALS['__test_cron'] = array();
}

function ok_ne( $not_expected, $actual, $label ) {
	global $pass, $fail;
	if ( $not_expected !== $actual ) { $pass++; echo "PASS: $label\n"; }
	else { $fail++; echo "FAIL: $label — got the excluded value " . var_export( $actual, true ) . "\n"; }
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
