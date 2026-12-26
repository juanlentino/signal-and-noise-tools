<?php
/**
 * Signal & Noise Tools: which Analytics Engine dataset a read uses.
 *
 * The analytics worker wrote two generations until its 2.0.0, which writes only
 * the second. A read uses the second generation when BOTH hold:
 *   - the stored verdict of the comparison between the two is good
 *     (SN_ANALYTICS_V2_VERIFIED_OPT);
 *   - the read's window starts on or after the clean day: the first full UTC
 *     day both generations hold (SN_ANALYTICS_V2_FROM), or the day after the
 *     latest mismatch the comparison found. A window reaching further back is
 *     split at that day (sn_analytics_stitch()) or stays on the legacy dataset.
 * The comparison is over and no code writes the verdict. Without a good one
 * the reads fall back to the legacy dataset, which receives nothing new, and
 * the analytics_v2_frozen_bad watch ripens.
 *
 * Column map. In `sn_pageviews_v2` blobs 1..15 and doubles 1..10 are where the
 * legacy row has them; the visitor timezone moved from blob19 to blob16, and
 * a custom event's NAME (legacy blob16) is blob17 on its `ce` row. In
 * `sn_events_v2` the name, property and value (legacy blob16..18) are
 * blob17..19 and the timezone is blob16.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_ANALYTICS_V2_FROM         = '2026-10-05';
// The analytics worker's SN_ROTATE_TZ: index1 rotates at midnight here. The
// split follows THIS zone, the hash rotation, which is what keeps every
// visitor-day on one side; the site's own zone (sn_analytics_site_tz_name())
// is the same today, so its rollup day does not straddle the split either.
const SN_ANALYTICS_SPLIT_TZ        = 'America/New_York';
const SN_ANALYTICS_V2_VERIFIED_OPT = 'sn_analytics_v2_verified'; // { ok, day, clean_from, events_ok, at, why, frozen }.

/**
 * Whether the second generation is verified. Request-scoped; `$set` is the
 * test seam.
 *
 * @param bool|null $set A verdict to hold for this request.
 * @return bool
 */
function sn_analytics_v2_verified( $set = null ) {
	return '' !== sn_analytics_v2_clean_from( null === $set ? null : ( $set ? SN_ANALYTICS_V2_FROM : '' ) );
}

/**
 * The first day from which the second generation may be read: the first full
 * day, or the day after the latest mismatch, whichever is later. '' while it
 * is not verified. Request-scoped; `$set` is the test seam.
 *
 * @param string|null $set A day to hold for this request, '' for "not verified".
 * @return string Y-m-d or ''.
 */
function sn_analytics_v2_clean_from( $set = null ) {
	static $memo = null;
	if ( null !== $set ) {
		$memo = (string) $set;
	}
	if ( null === $memo ) {
		$v    = function_exists( 'get_option' ) ? get_option( SN_ANALYTICS_V2_VERIFIED_OPT, array() ) : array();
		$memo = is_array( $v ) && ! empty( $v['ok'] ) ? max( SN_ANALYTICS_V2_FROM, (string) ( $v['clean_from'] ?? '' ) ) : '';
	}
	return $memo;
}

/**
 * Whether the events dataset has been proven. Request-scoped; `$set` is the
 * test seam.
 *
 * @param bool|null $set A value to hold for this request.
 * @return bool
 */
function sn_analytics_v2_events_proven( $set = null ) {
	static $memo = null;
	if ( null !== $set ) {
		$memo = (bool) $set;
	}
	if ( null === $memo ) {
		$v    = function_exists( 'get_option' ) ? get_option( SN_ANALYTICS_V2_VERIFIED_OPT, array() ) : array();
		$memo = is_array( $v ) && ! empty( $v['ok'] ) && ! empty( $v['events_ok'] );
	}
	return $memo;
}

/**
 * The dataset for a read. PURE given the verdict.
 *
 * @param string $from_day The first UTC day the read's window can touch, Y-m-d.
 * @param string $kind     'pageviews' (everything but property rows) or 'events' (ce and cp).
 * @return string Dataset name.
 */
function sn_analytics_source( $from_day, $kind = 'pageviews' ) {
	$legacy = defined( 'SN_ANALYTICS_DATASET' ) ? SN_ANALYTICS_DATASET : 'sn_pageviews';
	// A window is served by the second generation only when every day in it
	// was dual-written AND none of them is a day the two generations disagreed
	// on: it must start at or after the clean day.
	$clean = sn_analytics_v2_clean_from();
	if ( '' === $clean || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from_day ) || (string) $from_day < $clean ) {
		return $legacy;
	}
	if ( 'events' === $kind ) {
		// The events dataset needs its own evidence (a custom event counted
		// exactly in both generations) from a day inside the same clean range.
		return sn_analytics_v2_events_proven() ? 'sn_events_v2' : $legacy;
	}
	return 'sn_pageviews_v2';
}

/**
 * Where a read that crosses the clean day is split between the generations:
 * the first America/New_York midnight on the clean day, as a UTC
 * 'Y-m-d H:i:s' (04:00 or 05:00 UTC that date). Both generations hold every
 * row from the clean day's UTC start until the legacy write stops, so the cut
 * can sit at any instant in that span; at this one no visitor-day straddles
 * it (the worker rotates index1 at that midnight) and no site-local rollup
 * day does either, so per-key sums and distinct counts merge exactly. ''
 * while the second generation is not verified.
 *
 * @return string
 */
function sn_analytics_split_at() {
	$clean = sn_analytics_v2_clean_from();
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $clean ) ) {
		return '';
	}
	$at = new DateTimeImmutable( $clean . ' 00:00:00', new DateTimeZone( SN_ANALYTICS_SPLIT_TZ ) );
	return $at->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}

/**
 * The two halves of a read whose window starts before the clean day, or null
 * when one dataset answers it whole (not verified: legacy; starts on or after
 * the clean day: the second generation, through sn_analytics_source()). PURE
 * given the verdict. The legacy half reads rows before `at`, the other from
 * it; when the legacy rows age out, the legacy half is simply empty.
 *
 * @param string $from_day The first UTC day the read's window can touch.
 * @param string $kind     'pageviews' or 'events'.
 * @return array{legacy:string,v2:string,at:string}|null
 */
function sn_analytics_stitch( $from_day, $kind = 'pageviews' ) {
	$at = sn_analytics_split_at();
	if ( '' === $at || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from_day ) || (string) $from_day >= sn_analytics_v2_clean_from() ) {
		return null;
	}
	if ( 'events' === $kind && ! sn_analytics_v2_events_proven() ) {
		return null; // the events dataset has no evidence yet: legacy answers whole, as before.
	}
	return array(
		'legacy' => defined( 'SN_ANALYTICS_DATASET' ) ? SN_ANALYTICS_DATASET : 'sn_pageviews',
		'v2'     => 'events' === $kind ? 'sn_events_v2' : 'sn_pageviews_v2',
		'at'     => $at,
	);
}

/**
 * Whether a range clause is exactly one side of the split, the only shape the
 * stitched builders interpolate. PURE.
 *
 * @param string $range ' AND timestamp < toDateTime(...)' or '>='.
 * @return bool
 */
function sn_analytics_split_range_ok( $range ) {
	return 1 === preg_match( "/^ AND timestamp (<|>=) toDateTime\\('\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}'\\)$/", (string) $range );
}

/**
 * Run one read whose window may cross the clean day. `$build( $source, $range )`
 * returns the SQL for one dataset, `$range` being '' (the whole window) or one
 * side of the split. Returns the row sets to merge: one when a dataset answers
 * the window whole, two (legacy, then the second generation) when it crosses
 * the split. Null when any read failed, so a caller never shows half a window.
 *
 * @param callable $build    fn( string $source, string $range ): string.
 * @param string   $from_day The first UTC day the window touches, Y-m-d.
 * @param string   $to_utc   The window's last instant, UTC 'Y-m-d H:i:s'; a window that ends before the split is the legacy dataset's alone.
 * @param string   $kind     'pageviews' or 'events'.
 * @return array<int,array>|null
 */
function sn_analytics_stitched_rows( callable $build, $from_day, $to_utc, $kind = 'pageviews' ) {
	$halves = sn_analytics_stitch( $from_day, $kind );
	$parts  = ( null === $halves || (string) $to_utc < $halves['at'] )
		? array( array( sn_analytics_source( $from_day, $kind ), '' ) )
		: array(
			array( $halves['legacy'], " AND timestamp < toDateTime('{$halves['at']}')" ),
			array( $halves['v2'], " AND timestamp >= toDateTime('{$halves['at']}')" ),
		);
	$out = array();
	foreach ( $parts as $p ) {
		$sql  = (string) $build( $p[0], $p[1] );
		$rows = '' === $sql ? null : sn_analytics_query( $sql );
		if ( ! is_array( $rows ) ) {
			return null;
		}
		$out[] = $rows;
	}
	return $out;
}

/**
 * The part of a cache key that names what answers a window: '' for the legacy
 * dataset whole (the keys cached before 2.0 stay valid), the dataset when the
 * second generation answers whole, 'stitch@<split>' when the window crosses
 * it. A verdict that moves the window never serves an answer from the source
 * just left. PURE given the verdict.
 *
 * @param string $from_day First UTC day the window touches.
 * @param string $to_utc   The window's last instant, UTC.
 * @param string $kind     'pageviews' or 'events'.
 * @return string
 */
function sn_analytics_read_key( $from_day, $to_utc, $kind = 'pageviews' ) {
	$halves = sn_analytics_stitch( $from_day, $kind );
	if ( null !== $halves && (string) $to_utc >= $halves['at'] ) {
		return '|stitch@' . $halves['at'];
	}
	$source = sn_analytics_source( $from_day, $kind );
	return ( defined( 'SN_ANALYTICS_DATASET' ) ? SN_ANALYTICS_DATASET : 'sn_pageviews' ) === $source ? '' : '|' . $source;
}

/**
 * The first UTC day a trailing window of `$days` can touch. One day of slack:
 * the rollups floor to a LOCAL day start, which can sit up to 14 hours before
 * the UTC one.
 *
 * @param int      $days Trailing days.
 * @param int|null $now  Unix time; null reads the clock.
 * @return string Y-m-d.
 */
function sn_analytics_trailing_from( $days, $now = null ) {
	return gmdate( 'Y-m-d', ( null === $now ? sn_analytics_clock() : (int) $now ) - ( max( 0, (int) $days ) + 1 ) * 86400 );
}

/**
 * The clock the dataset choice reads. `$set` pins it for a test.
 *
 * @param int|null $set Unix time to hold; 0 releases it.
 * @return int
 */
function sn_analytics_clock( $set = null ) {
	static $pinned = 0;
	if ( null !== $set ) {
		$pinned = (int) $set;
	}
	return $pinned > 0 ? $pinned : time();
}

/**
 * A legacy column name as the given dataset spells it. PURE.
 *
 * @param string $col     Legacy column (blob16..blob19 are the ones that moved).
 * @param string $dataset From sn_analytics_source().
 * @return string
 */
function sn_analytics_col( $col, $dataset ) {
	// The pageviews dataset has no entry for blob17/blob18: those are a property
	// row's columns, and property rows are only ever read from the events dataset.
	$map = array(
		'sn_pageviews_v2' => array( 'blob19' => 'blob16', 'blob16' => 'blob17' ),
		'sn_events_v2'    => array( 'blob19' => 'blob16', 'blob16' => 'blob17', 'blob17' => 'blob18', 'blob18' => 'blob19' ),
	);
	return $map[ (string) $dataset ][ (string) $col ] ?? (string) $col;
}

/**
 * Watch: ripe while a read falls back to the legacy dataset, which receives
 * nothing new: the stored verdict is missing or not ok (every read), or its
 * events dataset is not proven (the custom-event reads).
 *
 * @param array      $watch The watch row.
 * @param int        $now   Unix time (unused).
 * @param array|null $state Test seam; null reads the option.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_analytics_v2_freeze( $watch, $now, $state = null ) {
	$v = null === $state ? (array) get_option( SN_ANALYTICS_V2_VERIFIED_OPT, array() ) : (array) $state;
	if ( ! empty( $v['ok'] ) && ! empty( $v['events_ok'] ) ) {
		return array( 'ripe' => false, 'note' => '' );
	}
	return array( 'ripe' => true, 'note' => empty( $v['ok'] )
		? 'the stored verdict is missing or not ok: every read uses the legacy dataset, which receives nothing new'
		: 'the stored verdict does not hold the events dataset as proven: custom-event reads use the legacy dataset, which receives nothing new' );
}
