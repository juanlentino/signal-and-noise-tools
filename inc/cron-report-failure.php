<?php
/**
 * Signal & Noise Tools: a scheduled job says that it failed.
 *
 * WordPress drops what a scheduled callback returns, so a job that was refused
 * and ended normally looks like one that did its work. A job (or the read or the
 * send it makes) calls snt_cron_report_failure( $reason ) in its failing branch,
 * and its row in the job history is stored as failed with the reason. "Run now"
 * answers with it too.
 *
 * Callers guard with function_exists(): outside a scheduled run the reasons are
 * dropped with the request.
 *
 * Loaded by inc/cron-history.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_CRON_FAILURES_KEPT = 10;  // reasons a run keeps, the first ones.
const SNT_CRON_FAILURE_CHARS = 300; // characters of each.

/** @return string[] The reasons reported since the last take, by reference. */
function &snt_cron_failures_ref() {
	static $reasons = array();
	return $reasons;
}

/**
 * Report why the running job did not do its work.
 *
 * @param string $reason Plain words. The same reason counts once.
 * @return void
 */
function snt_cron_report_failure( $reason ) {
	$reasons =& snt_cron_failures_ref();
	$reason  = mb_substr( trim( (string) $reason ), 0, SNT_CRON_FAILURE_CHARS, 'UTF-8' );
	if ( '' !== $reason && count( $reasons ) < SNT_CRON_FAILURES_KEPT && ! in_array( $reason, $reasons, true ) ) {
		$reasons[] = $reason;
	}
}

/**
 * The reasons reported so far as one line, and forget them. Taken before a run
 * so that it answers for its own, and after it for its row.
 *
 * @return string '' when nothing was reported.
 */
function snt_cron_take_failures() {
	$reasons =& snt_cron_failures_ref();
	$line    = implode( '; ', $reasons );
	$reasons = array();
	return $line;
}

/**
 * Whether a job's last recorded run failed. PURE.
 *
 * A clean run ends an earlier failure, except one written in the same request
 * just before it (WordPress could not reschedule the event): that run proves
 * nothing about the next. The same five seconds as snt_desktop_cron_24h_shape().
 *
 * @param array $firings snt_cron_history_for_hook() rows, newest first.
 * @return bool|null Null when the job has no recorded run.
 */
function snt_cron_last_run_failed( array $firings ) {
	if ( ! $firings ) {
		return null;
	}
	$last   = $firings[0];
	$before = $firings[1] ?? array( 'success' => true );
	$start  = (int) ( $last['fired_at_ts'] ?? 0 ) - (int) floor( (int) ( $last['elapsed_ms'] ?? 0 ) / 1000 );
	return empty( $last['success'] ) || ( empty( $before['success'] ) && $start < (int) ( $before['fired_at_ts'] ?? 0 ) + 5 );
}
