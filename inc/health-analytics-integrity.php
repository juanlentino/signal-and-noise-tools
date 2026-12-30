<?php
/**
 * Signal & Noise Tools — analytics-integrity health check (12th Content-Health check).
 *
 * Closes Phase A's P0.4 for real (v9.65.0). The never-invert guard — rollup
 * side (inc/analytics-rollup.php upsert) and read side (inc/analytics-read.php,
 * sn_analytics_read_integrity_guard) — has written a timestamped payload to the
 * `sn_analytics_integrity_alert` option since v9.63.0 whenever a human range
 * shows `views < pageview_visits` (arithmetically impossible by construction:
 * a genuine rollup/sampling bug, values served un-clamped). Until this check
 * existed NOTHING read that option — the docblocks said "the Health scan reads
 * it" while the alarm rang into a void. This is the reader.
 *
 * Behavior matrix:
 *   - option absent (get_option's false default) → check PASSES ("no
 *     violations recorded").
 *   - option present (any age) → check FLAGS, surfacing when (age + UTC stamp)
 *                                and what inverted (values + day/path or range).
 *   - option present but NOT an array (mangled import, serialized garbage)
 *     → check FLAGS as unreadable/corrupt. The alarm's only reader must never
 *       fail toward silence: present-but-unreadable is not "no alarm".
 *   - a violation record never expires by AGE: a stale record still flags, and
 *     the finding says "last violation Xd ago". It ends on evidence: every scan
 *     reads the same stored days again, and a record whose days are right now
 *     (a later run replaced them) is removed and the check passes, saying so.
 *     Days that cannot be read, or were not measured, keep the record.
 *
 * Detection-only — the fix is a rollup/worker investigation, not a post
 * mutation, so it is NOT in the AI-suggest set (mirrors the Cloudflare-headers
 * and edge-workers checks).
 *
 * @package SignalNoiseTools
 * @since 9.65.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the findings array from the stored alert payload. PURE (no I/O, clock
 * injected) so the shape + staleness wording is exhaustively testable.
 *
 * Handles both writer shapes:
 *   rollup guard: { time, day, path, class, views, pageview_visits }
 *   read guard:   { time, scope:'read-range', from, to, class, views, pageview_visits }
 *
 * @since 9.65.0
 * @param mixed $alert The stored sn_analytics_integrity_alert value (any type).
 * @param int   $now   Current unix time.
 * @return array[] Zero or one finding row.
 */
function sn_health_analytics_integrity_findings( $alert, $now ) {
	if ( false === $alert ) {
		// Absent — get_option's false default: nothing was ever recorded.
		return array();
	}
	if ( ! is_array( $alert ) ) {
		// PRESENT but not the array the guards write (mangled import,
		// serialized garbage): FLAG, never pass — a corrupt alarm record is
		// not "no alarm".
		return array(
			array(
				'subject_type'  => 'analytics_integrity',
				'subject_id'    => 0,
				'subject_url'   => '',
				'subject_label' => 'corrupt alert record',
				'edit_url'      => '',
				'note'          => 'integrity alert record present but unreadable (corrupt): investigate; clear with wp option delete sn_analytics_integrity_alert',
			),
		);
	}

	// Values, stated honestly: '?? 0' would fabricate "(0 < 0)" evidence when a
	// payload lacks the keys — mirror the timestamp path instead
	// (array_key_exists; absent renders "unknown", never an invented number).
	$views_s = array_key_exists( 'views', $alert ) ? (string) (int) $alert['views'] : 'unknown';
	$gated_s = array_key_exists( 'pageview_visits', $alert ) ? (string) (int) $alert['pageview_visits'] : 'unknown';
	$values  = ( 'unknown' === $views_s || 'unknown' === $gated_s )
		? sprintf( '(views %s, pageview_visits %s)', $views_s, $gated_s )
		: sprintf( '(%s < %s)', $views_s, $gated_s );
	$class   = (string) ( $alert['class'] ?? 'human' );

	// Scope: the read guard stamps scope=read-range with from/to; the rollup
	// guard carries day/path.
	if ( 'read-range' === (string) ( $alert['scope'] ?? '' ) ) {
		$scope = sprintf( 'range %s..%s', (string) ( $alert['from'] ?? '?' ), (string) ( $alert['to'] ?? '?' ) );
	} elseif ( isset( $alert['day'] ) ) {
		$scope = sprintf( 'day %s · %s', (string) $alert['day'], (string) ( $alert['path'] ?? '?' ) );
	} else {
		$scope = 'unknown scope';
	}

	// Staleness, stated honestly: the record never expires, so the age is part
	// of the finding — "last violation Xd ago", "today", or "unknown time" when
	// the payload carries no usable stamp (never a fabricated age).
	$ts = (int) ( $alert['time'] ?? 0 );
	if ( $ts > 0 ) {
		$days = max( 0, (int) floor( ( (int) $now - $ts ) / DAY_IN_SECONDS ) );
		$age  = ( 0 === $days )
			? sprintf( 'last violation today (%s)', gmdate( 'Y-m-d H:i \U\T\C', $ts ) )
			: sprintf( 'last violation %dd ago (%s)', $days, gmdate( 'Y-m-d H:i \U\T\C', $ts ) );
	} else {
		$age = 'recorded at an unknown time';
	}

	return array(
		array(
			'subject_type'  => 'analytics_integrity',
			'subject_id'    => 0,
			'subject_url'   => '',
			'subject_label' => $scope,
			'edit_url'      => '',
			'note'          => sprintf(
				'The never-invert guard recorded views < pageview_visits %1$s for %2$s (class %3$s). %4$s. That inequality is impossible by construction, so the stored days were not whole when they were read. The values were served as stored, and the record stays until those days read right.',
				$values,
				$scope,
				$class,
				$age
			),
		),
	);
}

/**
 * CHECK 12: analytics never-invert integrity.
 *
 * @since 9.65.0
 * @return array pack_check envelope.
 */
function sn_health_check_analytics_integrity() {
	$label = 'Analytics integrity';
	$opt   = defined( 'SN_ANALYTICS_INTEGRITY_ALERT_OPT' ) ? SN_ANALYTICS_INTEGRITY_ALERT_OPT : 'sn_analytics_integrity_alert';
	$alert = get_option( $opt );

	// Only ABSENT (get_option's false default) passes. A present-but-corrupt
	// value falls through to the findings builder, which flags it — the
	// alarm's only reader must never fail toward silence.
	if ( false === $alert ) {
		return sn_health_pack_check(
			$label,
			array(),
			'Analytics integrity: no violations recorded: the never-invert guard (views >= pageview_visits, rollup + read side) has not fired.', null
		);
	}

	$now = sn_health_analytics_integrity_now( $alert );
	if ( null !== $now && $now[0] >= $now[1] ) {
		delete_option( $opt );
		error_log( '[sn-analytics] integrity record ended: the stored days read right again. ' . sn_health_analytics_integrity_scope( $alert ) );
		return sn_health_pack_check(
			$label,
			array(),
			sn_health_analytics_integrity_scope( $alert ) . sprintf( ' A later run stored those days again and they now hold %d views and %d visits, so the record is over.', $now[0], $now[1] ), null
		);
	}

	// The scope leads the hint: get-health-scan and its remote twin return a
	// flagged check's label, count and fix_hint, not its findings, so a reader
	// saw "1 flagged" and needed wp-cli to learn which day and path. The stamp
	// is absolute (UTC) because the scan is cached and an age goes stale.
	$findings = sn_health_analytics_integrity_findings( $alert, time() );
	return sn_health_pack_check(
		$label,
		$findings,
		sn_health_analytics_integrity_scope( $alert ) . ' '
		. 'A visit with a page view implies a page view, so fewer views than visits means the stored days are not whole. The rollup reads the last seven days again several times an hour, and the days are read again on every scan: the finding ends when they are right. If it stays for a day, look at the rollup queries and the analytics worker for the recorded scope. Values are served as stored.'
	);
}

/**
 * The recorded days as they are stored now: [views, visits], or null when they
 * did not read, were not measured, or a range holds no page views to judge by.
 * A single row that a later run no longer has reads [0, 0].
 *
 * @param mixed $alert The stored record.
 * @return int[]|null
 */
function sn_health_analytics_integrity_now( $alert ) {
	if ( ! is_array( $alert ) ) {
		return null;
	}
	$class = (string) ( $alert['class'] ?? 'human' );
	if ( 'read-range' === (string) ( $alert['scope'] ?? '' ) ) {
		$t = sn_analytics_range_totals( (string) ( $alert['from'] ?? '' ), (string) ( $alert['to'] ?? '' ), $class, true );
		return isset( $t['pageview_visits'] ) && (int) $t['views'] > 0 ? array( (int) $t['views'], (int) $t['pageview_visits'] ) : null;
	}
	if ( ! isset( $alert['day'], $alert['path'] ) ) {
		return null;
	}
	global $wpdb;
	$table = $wpdb->prefix . SN_ANALYTICS_DAILY_TABLE;
	// phpcs:ignore WordPress.DB.PreparedSQL -- the table is prefix + a plugin constant, every value is bound.
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT views, pageview_visits FROM {$table} WHERE day = %s AND path = %s AND class = %s", (string) $alert['day'], (string) $alert['path'], $class ), ARRAY_A );
	if ( '' !== (string) $wpdb->last_error ) {
		return null;
	}
	if ( null === $row ) {
		return array( 0, 0 );
	}
	return isset( $row['pageview_visits'] ) ? array( (int) $row['views'], (int) $row['pageview_visits'] ) : null;
}

/**
 * One sentence naming what the stored record holds: day, path, views, visits,
 * class and when it was recorded (UTC). PURE. Absent values read "unknown",
 * never an invented number.
 *
 * @param mixed $alert The stored sn_analytics_integrity_alert value.
 * @return string
 */
function sn_health_analytics_integrity_scope( $alert ) {
	if ( ! is_array( $alert ) ) {
		return 'Recorded: the stored record is unreadable.';
	}
	$v  = static fn( $k ) => array_key_exists( $k, $alert ) ? (string) (int) $alert[ $k ] : 'unknown';
	$ts = (int) ( $alert['time'] ?? 0 );
	$at = $ts > 0 ? gmdate( 'Y-m-d H:i \U\T\C', $ts ) : 'an unknown time';
	$where = 'read-range' === (string) ( $alert['scope'] ?? '' )
		? sprintf( 'range %s..%s', (string) ( $alert['from'] ?? '?' ), (string) ( $alert['to'] ?? '?' ) )
		: sprintf( 'day %s, path %s', (string) ( $alert['day'] ?? 'unknown' ), (string) ( $alert['path'] ?? 'unknown' ) );
	return sprintf( 'Recorded %s: %s, class %s, views %s, pageview_visits %s.', $at, $where, (string) ( $alert['class'] ?? 'human' ), $v( 'views' ), $v( 'pageview_visits' ) );
}
