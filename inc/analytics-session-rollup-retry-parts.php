<?php
/**
 * Signal & Noise: a session day that was not read is read again.
 *
 * The nightly run writes yesterday once. After it, every day of the last 90
 * with no stored human row is queued once more on the same hook, with the day
 * as its argument (the run already takes one and replaces the day), so a short
 * failure is made good an hour later and a longer one on a later night, while
 * the source still holds the day. A quiet day stores 0 visits, so it is never
 * queued.
 *
 * Loaded by inc/analytics-session-rollup.php, which owns the hook and the run.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-days-read.php'; // the day arithmetic and the words for a read error.

const SN_SESSION_ROLLUP_FAILED_OPT = 'sn_session_rollup_failed'; // day => {at, why}, the last failure of each.
const SN_SESSION_ROLLUP_RETRY_DAYS = 90; // the source holds about 92.
const SN_SESSION_ROLLUP_RETRY_MAX  = 7;  // days queued a night.

/**
 * Keep when and why a day was not stored. The history recompute keeps its own
 * status: it stops at that day.
 *
 * @param string   $day     UTC day.
 * @param string   $what    What was not read, in plain words.
 * @param int|null $started When the run began. Null when the source did answer.
 * @return void
 */
function sn_session_rollup_failed( $day, $what, $started = null ) {
	if ( function_exists( 'sn_analytics_strict' ) && sn_analytics_strict()['on'] ) {
		sn_analytics_strict( $what );
		return;
	}
	$all         = (array) get_option( SN_SESSION_ROLLUP_FAILED_OPT, array() );
	$all[ $day ] = array( 'at' => time(), 'why' => $what . ( null === $started ? '' : sn_analytics_error_words( $started ) ) );
	ksort( $all );
	update_option( SN_SESSION_ROLLUP_FAILED_OPT, array_slice( $all, -SN_SESSION_ROLLUP_RETRY_DAYS, null, true ), false );
}

/**
 * The days with no stored human row, up to $to. The first day known in the
 * last 90 (stored, or tried and failed) is where holes begin to count.
 *
 * @param string $to  Last UTC day to look at.
 * @param int    $now Unix time.
 * @return string[]|null Oldest first; null when the stored rows could not be read.
 */
function sn_session_rollup_missing( $to, $now ) {
	$from = gmdate( 'Y-m-d', (int) $now - SN_SESSION_ROLLUP_RETRY_DAYS * DAY_IN_SECONDS );
	$rows = sn_session_rollup_read( $from, $to, 'human' );
	if ( ! is_array( $rows ) ) {
		return null;
	}
	$have  = array_column( $rows, 'day' );
	$known = array_filter( array_merge( $have, array_keys( (array) get_option( SN_SESSION_ROLLUP_FAILED_OPT, array() ) ) ), static fn( $d ) => $d >= $from );
	$out   = array();
	for ( $d = $known ? min( $known ) : ''; '' !== $d && $d <= $to; $d = sn_analytics_day_after( $d ) ) {
		if ( ! in_array( $d, $have, true ) ) {
			$out[] = $d;
		}
	}
	return $out;
}

/**
 * After the nightly run (no argument): queue the missing days, the newest first,
 * from an hour on, five minutes apart. A run that names a day queues nothing.
 *
 * @param string $day The run's day argument.
 * @return void
 */
function sn_session_rollup_queue_missing( $day = '' ) {
	if ( '' !== (string) $day || ! sn_analytics_config() ) {
		return;
	}
	$now     = time();
	$missing = (array) sn_session_rollup_missing( gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ), $now );
	foreach ( array_slice( array_reverse( $missing ), 0, SN_SESSION_ROLLUP_RETRY_MAX ) as $i => $d ) {
		wp_schedule_single_event( $now + HOUR_IN_SECONDS + $i * 5 * MINUTE_IN_SECONDS, SN_SESSION_ROLLUP_HOOK, array( $d ) );
	}
}
add_action( SN_SESSION_ROLLUP_HOOK, 'sn_session_rollup_queue_missing', 20 );

/**
 * The run that makes a failed nightly run good: the queued one that names its
 * day, as the args signature the job history stores. PURE.
 *
 * @param string $signature The failed run's own args signature.
 * @param int    $failed_at When it failed, Unix time.
 * @return string '' for a run that named a day: that one answers for itself.
 */
function sn_session_rollup_retry_signature( $signature, $failed_at ) {
	return md5( serialize( array() ) ) === (string) $signature ? md5( serialize( array( gmdate( 'Y-m-d', (int) $failed_at - DAY_IN_SECONDS ) ) ) ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- core's own event key.
}

/**
 * The missing days a nightly run has already come round for, and the last
 * failure of each.
 *
 * @param int $now Unix time.
 * @return array{days:string[]|null,failures:array<int,array{day:string,at:int,why:string}>} days null when the stored rows could not be read.
 */
function sn_session_rollup_not_read( $now ) {
	$days = sn_session_rollup_missing( gmdate( 'Y-m-d', sn_session_rollup_next_run( $now ) - 2 * DAY_IN_SECONDS ), $now );
	$out  = array();
	foreach ( (array) get_option( SN_SESSION_ROLLUP_FAILED_OPT, array() ) as $d => $f ) {
		if ( in_array( (string) $d, (array) $days, true ) && is_array( $f ) ) {
			$out[] = array( 'day' => (string) $d, 'at' => (int) ( $f['at'] ?? 0 ), 'why' => (string) ( $f['why'] ?? '' ) );
		}
	}
	return array( 'days' => $days, 'failures' => $out );
}
