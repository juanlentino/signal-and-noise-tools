<?php
/**
 * Signal & Noise Tools: schedule-engine.php, the fire and reconcile
 * callbacks, their hooks and the cron schedule.
 *
 * Loaded by inc/schedule-engine.php. The file header there describes the
 * module.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flip one schedule row across its window boundaries and surgically purge the
 * affected Cloudflare URLs. Called by sn_schedule_reconcile() for each row with
 * a boundary that is due, and by the owner's buttons.
 *
 * State machine (status: queued -> active -> done; `error` is a retry holding
 * state, NOT a terminal one). $now is UTC unix via current_time('timestamp',
 * true) so tests can stub it:
 *
 *   - REVEAL (queued/error, with no start OR start already reached): the window
 *     has opened. Purge; on a dispatched purge advance to `active`.
 *   - HIDE (active/error/just-revealed, with an end that has been reached): the
 *     window has closed. Purge; on a dispatched purge advance to `done`.
 *   - BOTH boundaries already past on a single (late/missed) fire: advance all
 *     the way to `done` with exactly ONE purge. The net visible change is "now
 *     hidden", and one purge covers the same copies either way, so a second
 *     would be redundant work for no additional invalidation.
 *
 * Purge / retry coupling: every transition calls sn_schedule_purge_urls with the
 * row's purge_urls. That wrapper returns FALSE when Cloudflare is unconfigured,
 * refuses the purge, or the URL list is empty. On FALSE the boundary is NOT
 * advanced: the status is set to `error` and last_run is stamped, so the row is
 * held for a later re-fire / reconcile to retry. On TRUE the status advances as
 * above.
 *
 * Persistence is by id via sn_schedule_update_status (NOT upsert): the handler
 * mutates an existing row, and empty-schedule_id rows would duplicate under
 * upsert. last_run is always stamped, even on the error path, so "last attempt"
 * is recorded.
 *
 * The clock decides which boundary is due.
 *
 * @param int $row_id The schedule row id.
 * @return string The status the row was moved to (active, done, or error when the
 *                purge did not go out), or '' when nothing was due. For the
 *                owner's buttons; the check ignores it.
 */
function sn_schedule_fire( $row_id ) {
	$row = sn_schedule_get( (int) $row_id );
	if ( null === $row ) {
		return ''; // row swept meanwhile: nothing to do.
	}

	$now      = (int) current_time( 'timestamp', true ); // UTC unix; stubbable.
	$last_run = gmdate( 'Y-m-d H:i:s', $now );

	$start_ts = sn_schedule_boundary_ts( $row['starts_at'] ?? null );
	$end_ts   = sn_schedule_boundary_ts( $row['ends_at'] ?? null );
	$status   = (string) ( $row['status'] ?? 'queued' );

	// Has the reveal boundary been reached? A null start means "open from the
	// start of time", so a queued/error row with no start is already revealed.
	$reveal_due = ( null === $start_ts || $now >= $start_ts );
	// Has the hide boundary been reached? A null end never closes.
	$hide_due   = ( null !== $end_ts && $now >= $end_ts );

	// HIDE wins when its boundary has passed, regardless of the reveal step: the
	// net state is "now hidden". This single branch covers both the plain
	// active->done hide AND the both-boundaries-past missed-event case (a queued
	// row whose start AND end are both in the past advances straight to done),
	// firing exactly ONE purge for the one fire call. v7.3.0: purging goes
	// through sn_schedule_fire_purge (inc/schedule-cache.php) — snapshot ∪
	// current permalink for post fragments, zone escalation for reused
	// containers — same TRUE=dispatched / FALSE=retry contract.
	if ( $hide_due && in_array( $status, array( 'queued', 'active', 'error' ), true ) ) {
		$moved = sn_schedule_try_purge( $row, $end_ts ) ? 'done' : 'error';
		sn_schedule_update_status( (int) $row['id'], $moved, $last_run );
		return $moved;
	}

	// REVEAL: the window has opened but not yet closed. Only a not-yet-active row
	// (queued, or an error row retrying the reveal) transitions here.
	if ( $reveal_due && in_array( $status, array( 'queued', 'error' ), true ) ) {
		if ( 'queued' === $status && 'fragment' === ( $row['target_type'] ?? '' ) ) { // the first try, whatever the purge answers.
			sn_schedule_queue_enclosures( (int) $row['target_ref'] );
		}
		$moved = sn_schedule_try_purge( $row, $start_ts ) ? 'active' : 'error';
		sn_schedule_update_status( (int) $row['id'], $moved, $last_run );
		return $moved;
	}

	// No boundary is due for this row's current status (a button pressed early, or
	// the row already reached its terminal state). Stamp last_run only, leaving
	// the status untouched, so the attempt is recorded without a spurious flip.
	sn_schedule_update_status( (int) $row['id'], $status, $last_run );
	return '';
}

/**
 * Purge for the boundary that is due. One that Cloudflare refused is tried
 * again on every tick: the first try moved the date pages and feeds send as
 * Last-Modified, so a repeat leaves it.
 *
 * Boundaries that had passed when a purge was sent share it. One that passes
 * later in the same request, and one whose turn comes after a repeat, sends its
 * own. A window with no start shares any purge the request has sent (the memo is
 * in schedule-cache.php).
 *
 * @param array    $row A schedule row.
 * @param int|null $due When the boundary passed (Unix time); null for a window with no start.
 * @return bool As sn_schedule_fire_purge().
 */
function sn_schedule_try_purge( array $row, $due ) {
	static $covers = 0; // boundaries up to this moment share the purge sent for the first of them.
	$repeat        = 'error' === (string) ( $row['status'] ?? '' ) && (int) sn_schedule_boundary_ts( $row['last_run'] ?? null ) >= (int) $due;
	if ( ! $repeat && (int) $due > $covers ) {
		sn_schedule_purge_memo_reset();
		$covers = (int) current_time( 'timestamp', true );
	}
	$GLOBALS['sn_cf_send_keeps_date'] = $repeat;
	$sent                             = sn_schedule_fire_purge( $row );
	unset( $GLOBALS['sn_cf_send_keeps_date'] );
	return $sent;
}

/**
 * The check of the whole list, run at the next boundary (SN_SCHEDULE_FIRE_HOOK)
 * and every five minutes (SN_SCHEDULE_RECONCILE_HOOK):
 *
 *   1. SWEEP. Blocks whose post is gone or not live any more leave the list.
 *   2. CATCH UP. For every row whose boundary has passed but whose status has
 *      not advanced to match, call sn_schedule_fire( id ) to run the transition
 *      now. The predicate is the inverse of the fire state machine's "is
 *      anything due":
 *        - a queued/error row with no start, or whose start has passed (reveal
 *          due), OR
 *        - an active/error row whose end has passed (hide due), OR
 *        - a queued row whose end has passed (both passed).
 *      A `done` row is terminal and never fires again; an `active` row with no
 *      end (or a future end) is correctly open and is left alone. fire() is
 *      itself idempotent on a caught-up row (its status no longer matches a due
 *      branch), so a second pass is a no-op.
 *   3. ARM the one event for the next boundary.
 *
 * @return void
 */
function sn_schedule_reconcile() {
	$now = (int) current_time( 'timestamp', true );
	sn_schedule_sweep_unlisted();

	foreach ( sn_schedule_all() as $row ) {
		$row_id   = (int) ( $row['id'] ?? 0 );
		if ( $row_id <= 0 ) {
			continue;
		}
		$status   = (string) ( $row['status'] ?? 'queued' );
		$start_ts = sn_schedule_boundary_ts( $row['starts_at'] ?? null );
		$end_ts   = sn_schedule_boundary_ts( $row['ends_at'] ?? null );

		// CATCH UP a missed boundary: is anything due that the status has not
		// advanced past? Mirrors the fire state machine's due-tests.
		$reveal_overdue = ( null === $start_ts || $now >= $start_ts ) && in_array( $status, array( 'queued', 'error' ), true );
		$hide_overdue   = ( null !== $end_ts && $now >= $end_ts && in_array( $status, array( 'queued', 'active', 'error' ), true ) );
		if ( $reveal_overdue || $hide_overdue ) {
			sn_schedule_fire( $row_id );
		}
	}
	sn_schedule_arm_next( $now );
}
add_action( SN_SCHEDULE_FIRE_HOOK, 'sn_schedule_reconcile', 10, 0 );
add_action( SN_SCHEDULE_RECONCILE_HOOK, 'sn_schedule_reconcile' );

/**
 * Schedule the recurring reconcile tick, idempotently, on init. The
 * wp_next_scheduled guard prevents a second event from stacking on re-run. Like
 * sn_schedules_maybe_install above, this is dormant until the plugin bootstrap
 * require's this file (Task 9) and is stubbed in CLI tests.
 *
 * @return void
 */
function sn_schedule_reconcile_schedule() {
	if ( ! wp_next_scheduled( SN_SCHEDULE_RECONCILE_HOOK ) ) {
		wp_schedule_event( time(), 'sn_five_minutes', SN_SCHEDULE_RECONCILE_HOOK );
	}
}
add_action( 'init', 'sn_schedule_reconcile_schedule' );
