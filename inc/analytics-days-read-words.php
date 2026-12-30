<?php
/**
 * Signal & Noise Tools: the days that were not read, for the owner: in words for the
 * Analytics notice on both twins and the watch, as data for analytics-recompute-status.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_ANALYTICS_DAYS_READ_LOOKBACK = 90;    // days: what the history recompute can still read.
const SN_ANALYTICS_DAYS_READ_STALE    = 93600; // 26 hours: the daily run is the backstop when nothing else asks for one, and it can be a little late.

/** The first day the owner's line looks back to, Y-m-d in site time. */
function sn_analytics_days_lookback( $now ) {
	return wp_date( 'Y-m-d', $now - SN_ANALYTICS_DAYS_READ_LOOKBACK * DAY_IN_SECONDS );
}

/**
 * Days as text, days in a row as one range: "2026-12-26 to 2026-12-28, 2026-12-30". PURE.
 *
 * @param string[] $days Y-m-d, oldest first.
 * @return string
 */
function sn_analytics_day_ranges( array $days ) {
	$runs = array();
	foreach ( $days as $d ) {
		$i = count( $runs ) - 1;
		if ( $i >= 0 && sn_analytics_day_after( $runs[ $i ][1] ) === $d ) {
			$runs[ $i ][1] = $d;
		} else {
			$runs[] = array( $d, $d );
		}
	}
	/* translators: 1: first day, 2: last day of a range. */
	return implode( ', ', array_map( static fn( $r ) => $r[0] === $r[1] ? $r[0] : sprintf( __( '%1$s to %2$s', 'signal-and-noise-tools' ), $r[0], $r[1] ), $runs ) );
}

/**
 * Which days have no complete page-view totals or no session figures, since
 * when and why. '' when every day was read.
 *
 * @param int|null $now Test seam; null reads the clock.
 * @param bool     $why Whether to end with the last failure and its reason.
 * @return string Plain text, site time.
 */
function sn_analytics_days_not_read_line( $now = null, $why = true ) {
	$now  = null === $now ? time() : (int) $now;
	return trim( sn_analytics_views_not_read_line( $now, $why ) . ' ' . sn_analytics_sessions_not_read_line( sn_session_rollup_not_read( $now ), $why ) );
}

/** The page-view part of the line above. */
function sn_analytics_views_not_read_line( $now, $why ) {
	$days = sn_analytics_days_not_read( sn_analytics_days_lookback( $now ), wp_date( 'Y-m-d', $now ), $now );
	if ( array() === $days ) {
		return '';
	}
	$s = sn_analytics_days_read_state();
	/* translators: %s: days, e.g. "2026-12-26 to 2026-12-28". */
	$line = sprintf( __( 'Page views were not read in full for %s; their stored totals are too low.', 'signal-and-noise-tools' ), sn_analytics_day_ranges( $days ) );
	if ( $s['at'] > 0 ) {
		/* translators: %s: date and time, site time. */
		$line .= ' ' . sprintf( __( 'Last good read: %s.', 'signal-and-noise-tools' ), wp_date( 'Y-m-d H:i', $s['at'] ) );
	}
	if ( $why && null !== $s['failed'] ) {
		/* translators: 1: date and time, site time, 2: the reason. */
		$line .= ' ' . sprintf( __( 'Last try: %1$s, %2$s.', 'signal-and-noise-tools' ), wp_date( 'Y-m-d H:i', $s['failed']['at'] ), $s['failed']['why'] );
	}
	return $line;
}

/**
 * The session part: UTC days. PURE but for the date format.
 *
 * @param array $sessions sn_session_rollup_not_read().
 * @param bool  $why      Whether to end with the last failure.
 * @return string
 */
function sn_analytics_sessions_not_read_line( array $sessions, $why ) {
	if ( ! $sessions['days'] ) {
		return '';
	}
	/* translators: %s: days, e.g. "2026-12-26 to 2026-12-28". */
	$line = sprintf( __( 'Sessions were not read for %s; the nightly run reads those days again.', 'signal-and-noise-tools' ), sn_analytics_day_ranges( $sessions['days'] ) );
	$last = end( $sessions['failures'] );
	if ( $why && $last ) {
		/* translators: 1: date and time, site time, 2: the reason. */
		$line .= ' ' . sprintf( __( 'Last try: %1$s, %2$s.', 'signal-and-noise-tools' ), wp_date( 'Y-m-d H:i', $last['at'] ), $last['why'] );
	}
	return $line;
}

/**
 * Watch: due when no trailing run was good for more than a day, while a day the
 * source still holds is missing after the reads came back (the history
 * recompute reads it), or while a session day is missing after another night.
 * The note carries no provider text: the reason is in the local read.
 *
 * @param array $watch The watch row.
 * @param int   $now   Unix time.
 * @return array{ripe:bool,note:string,key:string}
 */
function snt_watch_ripe_analytics_not_read( $watch, $now ) {
	unset( $watch );
	$now  = (int) $now;
	$s    = sn_analytics_days_read_state();
	$note = array();
	$key  = array();
	if ( null !== $s ) {
		$oldest = sn_analytics_days_lookback( $now );
		$left   = array_filter( $s['not_read'], static fn( $d ) => $d >= $oldest );
		$good   = max( $s['at'], $s['since'] );
		$stale  = $now - $good > SN_ANALYTICS_DAYS_READ_STALE;
		if ( $stale || array() !== $left ) {
			$note[] = sn_analytics_views_not_read_line( $now, false );
			$key[]  = ( $stale ? $good : 'back' ) . '|' . implode( ',', $left ); // one key per outage: its days grow while it lasts.
		}
	}
	// The day the last nightly run was for is read again an hour later: not due yet.
	$last = gmdate( 'Y-m-d', sn_session_rollup_next_run( $now ) - 2 * DAY_IN_SECONDS );
	$old  = array_filter( (array) sn_session_rollup_not_read( $now )['days'], static fn( $d ) => $d < $last );
	if ( array() !== $old ) {
		$note[] = sn_analytics_sessions_not_read_line( array( 'days' => $old, 'failures' => array() ), false );
		$key[]  = 'sessions|' . implode( ',', $old );
	}
	$note = trim( implode( ' ', $note ) );
	return array( 'ripe' => '' !== $note, 'note' => $note, 'key' => implode( ' ', $key ) );
}

/**
 * The same as data, over the days the owner can still have read: the `not_read`
 * field of analytics-recompute-status, beside the run that reads them.
 *
 * @param int|null $now Test seam; null reads the clock.
 * @return array{page_views:array{days:string[],last_read:int|null,last_failure:array|null},sessions:array{days:string[]|null,failures:array}}
 */
function sn_analytics_not_read_figure( $now = null ) {
	$now = null === $now ? time() : (int) $now;
	$s   = sn_analytics_days_read_state();
	return array(
		'page_views' => array(
			'days'         => sn_analytics_days_not_read( sn_analytics_days_lookback( $now ), wp_date( 'Y-m-d', $now ), $now ),
			'last_read'    => null === $s || $s['at'] < 1 ? null : $s['at'],
			'last_failure' => $s['failed'] ?? null,
		),
		'sessions'   => sn_session_rollup_not_read( $now ),
	);
}
