<?php
/**
 * Signal & Noise Tools: which site days the page-view totals were read in full.
 *
 * Every rollup run reads the trailing week from the source and replaces it, so
 * a day is whole once a good run comes after its end. When the source does not
 * answer, or answers with no rows or with a list cut at the row limit, the run is
 * not a good one; this record is what tells a day that was not read from a day
 * without readers. A day that leaves the window before the next good run stays on
 * the list until the history recompute reads it.
 *
 * Written by the rollup (inc/analytics-rollup-run-parts.php). Read by /stats,
 * the Analytics notice on both twins, the watch and analytics-recompute-status.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_ANALYTICS_DAYS_READ_OPT   = 'sn_analytics_days_read';
const SN_ANALYTICS_DAYS_READ_KEEP  = 365;             // unread days kept, the newest.
const SN_ANALYTICS_DAYS_READ_GRACE = 3600;            // seconds after a day ends, for the next run: the refresh request asks for one several times an hour.

/**
 * The record: the last good trailing run, when the record began, the days on
 * the list and the last failure (null once a run was good).
 *
 * @return array{at:int,since:int,not_read:string[],failed:array{at:int,why:string}|null}|null Null before the first run on record.
 */
function sn_analytics_days_read_state() {
	$s = get_option( SN_ANALYTICS_DAYS_READ_OPT );
	if ( ! is_array( $s ) ) {
		return null;
	}
	return array(
		'at'       => (int) ( $s['at'] ?? 0 ),
		'since'    => (int) ( $s['since'] ?? 0 ),
		'not_read' => array_values( array_filter( (array) ( $s['not_read'] ?? array() ), 'is_string' ) ),
		'failed'   => is_array( $s['failed'] ?? null ) ? array( 'at' => (int) ( $s['failed']['at'] ?? 0 ), 'why' => (string) ( $s['failed']['why'] ?? '' ) ) : null,
	);
}

/** The record, or a new one that begins now. */
function sn_analytics_days_read_begin() {
	return sn_analytics_days_read_state() ?? array( 'at' => 0, 'since' => time(), 'not_read' => array(), 'failed' => null );
}

/** The day after a Y-m-d day. PURE. */
function sn_analytics_day_after( $day ) {
	return gmdate( 'Y-m-d', strtotime( $day . ' 12:00:00 UTC' ) + DAY_IN_SECONDS );
}

/**
 * A run read its window in full and stored it: those days are read. The trailing run
 * also ends a failure, and the days that ended since the last good one and lie
 * before its window join the list.
 *
 * @param string $tz The zone the read ran with ('' = UTC).
 * @return void
 */
function sn_analytics_days_read_ok( $tz ) {
	$days = sn_analytics_rollup_window_days( $tz );
	if ( array() === $days ) {
		return;
	}
	$s = sn_analytics_days_read_begin();
	if ( 0 === (int) sn_analytics_rollup_window()['until'] ) {
		$from = ( new DateTimeImmutable( '@' . max( $s['at'], $s['since'] ) ) )->setTimezone( new DateTimeZone( '' !== $tz ? $tz : 'UTC' ) );
		for ( $d = $from->format( 'Y-m-d' ); $d < $days[0]; $d = sn_analytics_day_after( $d ) ) {
			$s['not_read'][] = $d;
		}
		$s['at']     = time();
		$s['failed'] = null;
	}
	$list = array_unique( array_diff( $s['not_read'], $days ) );
	sort( $list );
	$s['not_read'] = array_slice( $list, -SN_ANALYTICS_DAYS_READ_KEEP );
	update_option( SN_ANALYTICS_DAYS_READ_OPT, $s, false );
}

/**
 * The trailing run was not a good one: keep when and why, beside the last good run.
 * A recompute batch keeps its own status (inc/analytics-recompute.php).
 *
 * @param string   $what    What was not read, in plain words.
 * @param int|null $started When the run began: only an error recorded since then is its own. Null when the source did answer.
 * @return void
 */
function sn_analytics_days_read_failed( $what, $started = null ) {
	if ( 0 !== (int) sn_analytics_rollup_window()['until'] ) {
		return;
	}
	$s           = sn_analytics_days_read_begin();
	$s['failed'] = array( 'at' => time(), 'why' => $what . ( null === $started ? '' : sn_analytics_error_words( $started ) ) );
	update_option( SN_ANALYTICS_DAYS_READ_OPT, $s, false );
}

/**
 * ": HTTP 503, its message" for an error recorded since $started, or ''. The
 * request address is never part of it.
 *
 * @param int $started Unix time.
 * @return string
 */
function sn_analytics_error_words( $started ) {
	$err = sn_analytics_last_error( $started );
	if ( ! is_array( $err ) ) {
		return '';
	}
	$text = mb_substr( wp_strip_all_tags( (string) ( $err['message'] ?? '' ) ), 0, 200, 'UTF-8' );
	return ': ' . ( (int) ( $err['code'] ?? 0 ) > 0 ? 'HTTP ' . (int) $err['code'] : 'network error' ) . ( '' !== $text ? ', ' . $text : '' );
}

/**
 * The days of a range that were not read in full. A day still open, or over for
 * less than an hour, is not on it.
 *
 * @param string   $from First day, Y-m-d.
 * @param string   $to   Last day, inclusive.
 * @param int|null $now  Test seam; null reads the clock.
 * @return string[] Oldest first.
 */
function sn_analytics_days_not_read( $from, $to, $now = null ) {
	$s = sn_analytics_days_read_state();
	if ( null === $s ) {
		return array();
	}
	$now  = null === $now ? time() : (int) $now;
	$tz   = sn_analytics_site_tz_name();
	$zone = new DateTimeZone( '' !== $tz ? $tz : 'UTC' );
	$good = max( $s['at'], $s['since'] );
	$out  = array();
	for ( $d = (string) $from; $d <= (string) $to; $d = sn_analytics_day_after( $d ) ) {
		$end = ( new DateTimeImmutable( sn_analytics_day_after( $d ) . ' 00:00:00', $zone ) )->getTimestamp();
		if ( in_array( $d, $s['not_read'], true ) || ( $end > $good && $end + SN_ANALYTICS_DAYS_READ_GRACE <= $now ) ) {
			$out[] = $d;
		}
	}
	return $out;
}
