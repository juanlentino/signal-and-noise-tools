<?php
/**
 * Signal & Noise — first-party analytics dimension breakdowns (P3).
 *
 * The path-keyed daily rollup (inc/analytics-rollup.php) carries per-page
 * engagement; this companion table carries the visit-attribute breakdowns the
 * dashboard needs — referrer host, country, device — keyed (day, dim, value,
 * class). Fed by the SAME rollup cron (one extra AE query per dim). No Worker
 * change: blob3/blob4/blob5 are already written by the edge worker.
 *
 * Dormant until AE creds are configured (sn_analytics_query() → null), exactly
 * like the path rollup: the empty table is created but never written.
 *
 * @package SignalNoiseTools
 * @since 5.0.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-vid.php'; // SN_AE_VID: the visitor-day hash, the first 16 characters of index1.

require_once __DIR__ . '/analytics-generation.php'; // which dataset a read uses (legacy, or the second generation once verified).

require_once __DIR__ . '/analytics-human-rule.php'; // the ONE counted-human rule

require_once __DIR__ . '/rollup-chunks.php'; // adds up the rows of one key, in statements of 100.

const SN_ANALYTICS_DIMS_TABLE          = 'sn_analytics_dims';
const SN_ANALYTICS_DIMS_DB_VERSION     = '1';
const SN_ANALYTICS_DIMS_DB_VERSION_OPT = 'sn_analytics_dims_db_version';

// The dimensions this table aggregates, mapped to their AE blob columns.
// blob3/4/5 ship since v5.0.1; blob8–15 are the edge dimensions added by the
// analytics worker v1.1.0 (browser/os via UA parse, the rest from request.cf).
// The map is the single wiring point: sn_analytics_dims_run_rollup() iterates
// every key (one AE query per dim) and sn_analytics_top_dimension() is
// dim-agnostic, so a new entry here lights up both the rollup and the read path.
// The dims table keys on (day, dim, value, class), so new dims add rows, not
// columns — no schema or DB-version change.
const SN_ANALYTICS_DIM_COLUMNS = array(
	'referrer' => 'blob3',
	'country'  => 'blob4',
	'device'   => 'blob5',
	'browser'  => 'blob8',
	'os'       => 'blob9',
	'region'   => 'blob10',
	'city'     => 'blob11',
	'network'  => 'blob12',
	'colo'     => 'blob13',
	'protocol' => 'blob14',
	'tls'      => 'blob15',
	'timezone' => 'blob19', // v6.27.0: visitor IANA timezone (worker v1.7.0)
);

/**
 * dbDelta CREATE TABLE for the dimension breakdowns.
 *
 * `value` is VARCHAR(160); with `day` DATE (3B), `dim` VARCHAR(10) (40B),
 * `value` (640B) and `class` VARCHAR(10) (40B) the composite UNIQUE key is 723
 * bytes — inside InnoDB's 767-byte prefix. Over-long values truncate at write.
 *
 * @return string CREATE TABLE statement.
 */
function sn_analytics_dims_schema_sql() {
	global $wpdb;
	$table   = $wpdb->prefix . SN_ANALYTICS_DIMS_TABLE;
	$charset = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		dim VARCHAR(10) NOT NULL,
		value VARCHAR(160) NOT NULL,
		class VARCHAR(10) NOT NULL DEFAULT 'human',
		views INT UNSIGNED NOT NULL DEFAULT 0,
		visits INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY day_dim_value_class (day, dim, value, class)
	) {$charset};";
}

/**
 * Create the table via dbDelta. Brand-new dormant table — no migration path.
 */
function sn_analytics_dims_install() {
	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( sn_analytics_dims_schema_sql() );
	update_option( SN_ANALYTICS_DIMS_DB_VERSION_OPT, SN_ANALYTICS_DIMS_DB_VERSION );
}

/**
 * One autoloaded-option compare per request; install runs only on the delta.
 */
function sn_analytics_dims_maybe_install() {
	if ( get_option( SN_ANALYTICS_DIMS_DB_VERSION_OPT ) !== SN_ANALYTICS_DIMS_DB_VERSION ) {
		sn_analytics_dims_install();
	}
}
// NOTE: wired into the plugin loader (signal-and-noise-tools.php) in a later task; until then this module is loaded only by its CLI test.
add_action( 'init', 'sn_analytics_dims_maybe_install' );

/**
 * AE SQL aggregating the trailing $days into per-day-per-value-per-class rows
 * for ONE dimension. Returns '' for an unknown dim (caller issues no query).
 * $days is integer-cast + floored (defence in depth — callers pass a constant).
 *
 * @param string $dim  One of array_keys( SN_ANALYTICS_DIM_COLUMNS ).
 * @param int    $days Trailing window in days.
 * @return string AE SQL, or '' if $dim is unknown.
 */
function sn_analytics_dims_rollup_sql( $dim, $days, $tz = '' ) {
	if ( ! isset( SN_ANALYTICS_DIM_COLUMNS[ $dim ] ) ) {
		return '';
	}
	$source = sn_analytics_source( sn_analytics_trailing_from( $days ) );
	$col    = sn_analytics_col( SN_ANALYTICS_DIM_COLUMNS[ $dim ], $source ); // the timezone column moved in the second generation.
	// 20.8.0: the worker stores an internal click with a blank referrer,
	// which read "(direct)". From worker 1.23.0 on it is stored as its own
	// value (the one shared rule, inc/analytics-referrer-kind.php). Relabelled,
	// not dropped: every dim still totals the same pageviews.
	if ( 'referrer' === $dim ) {
		$col = sn_analytics_referrer_value_sql( $col );
	}
	// 20.4.1: the site's own day and the same lower bound as the daily
	// rollup (one helper builds both), and the excluded paths dropped in the
	// WHERE, so a dims total and a daily total describe the same pageviews.
	list( $day_col, $lower ) = sn_analytics_rollup_window_exprs( $days, $tz );

	// pv-only window: dimensions describe pageviews, so filtering to `pv` events
	// in the WHERE lets both aggregates use AE's documented forms — sum() over the
	// (now exclusively pv) sample interval, and count(DISTINCT <column>) on a bare
	// column. AE rejects count(DISTINCT <expression>) (the prior count(DISTINCT
	// if(...)) was undocumented) and count(*)/count(<arg>) ("COUNT() function must
	// have 0 arguments"); both are avoided here. Semantically identical to the
	// prior sumIf(pv)+count(DISTINCT if(pv)) form.
	return implode( ' ', array(
		"SELECT {$day_col} AS day,",
		"{$col} AS value,",
		sn_analytics_class_select() . ' AS class,',
		'sum(_sample_interval) AS views,',
		'count(DISTINCT ' . SN_AE_VID . ') AS visits',
		'FROM ' . $source,
		"WHERE blob1 = 'pv' AND timestamp >= {$lower}" . sn_analytics_excluded_path_sql() . sn_analytics_overcap_where() . sn_analytics_window_upper( $tz ),
		'GROUP BY day, value, class',
		'ORDER BY day DESC, views DESC',
	) );
}

/**
 * UPSERT dimension rows (each carrying day/dim/value/class/views/visits) into
 * the dims table. Malformed rows are skipped: a YYYY-MM-DD day, a known dim, and
 * a known class are required. A blank value becomes '(direct)' for referrer /
 * '(unknown)' otherwise; values truncate to 160 chars. Batched per 100.
 *
 * @param array $rows
 * @return int Rows written.
 */
function sn_analytics_dims_upsert( $rows ) {
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return 0;
	}

	$clean = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$day   = isset( $r['day'] ) ? trim( (string) $r['day'] ) : '';
		$dim   = isset( $r['dim'] ) ? (string) $r['dim'] : '';
		$class = isset( $r['class'] ) && '' !== (string) $r['class'] ? (string) $r['class'] : 'human';
		$value = isset( $r['value'] ) ? trim( (string) $r['value'] ) : '';
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			continue;
		}
		if ( ! isset( SN_ANALYTICS_DIM_COLUMNS[ $dim ] ) || ! in_array( $class, SN_ANALYTICS_CLASSES, true ) ) {
			continue;
		}
		if ( '' === $value ) {
			$value = ( 'referrer' === $dim ) ? '(direct)' : '(unknown)';
		}
		$clean[] = array(
			'day'    => $day,
			'dim'    => $dim,
			'value'  => mb_substr( $value, 0, 160, 'UTF-8' ), // characters, not bytes
			'class'  => $class,
			'views'  => max( 0, (int) round( (float) ( $r['views'] ?? 0 ) ) ),
			'visits' => max( 0, (int) round( (float) ( $r['visits'] ?? 0 ) ) ),
		);
	}
	if ( empty( $clean ) ) {
		return 0;
	}

	global $wpdb;
	$table   = $wpdb->prefix . SN_ANALYTICS_DIMS_TABLE;
	$written = 0;

	foreach ( sn_rollup_chunks( $clean, array( 'day', 'dim', 'value', 'class' ) ) as $chunk ) {
		$placeholders = array();
		$values       = array();
		foreach ( $chunk as $c ) {
			$placeholders[] = '(%s, %s, %s, %s, %d, %d)';
			array_push( $values, $c['day'], $c['dim'], $c['value'], $c['class'], $c['views'], $c['visits'] );
		}
		$sql = "INSERT INTO {$table} (day, dim, value, class, views, visits) VALUES "
			. implode( ', ', $placeholders )
			. ' ON DUPLICATE KEY UPDATE views=VALUES(views), visits=VALUES(visits)';

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is a static INSERT ... VALUES template with a generated %s/%d placeholder group per row; $table is $wpdb->prefix + a plugin constant and every value is bound via prepare().
		$result = $wpdb->query( $wpdb->prepare( $sql, $values ) );
		if ( false === $result && function_exists( 'sn_analytics_rollup_chunk_failed' ) ) {
			sn_analytics_rollup_chunk_failed( true ); // any failed chunk rolls back a day replace.
		}
		if ( false !== $result ) {
			$written += count( $chunk );
		}
	}

	return $written;
}

/**
 * Roll all three dimensions: one AE query per dim, tag each row with its dim,
 * merge, and UPSERT in one batch. Called from sn_analytics_run_rollup(). No-ops
 * when AE isn't configured; a per-dim query failure (null) is skipped, not fatal.
 */
function sn_analytics_dims_run_rollup() {
	if ( ! function_exists( 'sn_analytics_config' ) || ! function_exists( 'sn_analytics_query' ) ) {
		return;
	}
	if ( ! sn_analytics_config() ) {
		return;
	}

	// One batched write; the delete covers only the dims whose own read was complete.
	$all      = array();
	$complete = array();
	// The site's day, like the daily rollup; a zoned query that fails falls back
	// to UTC for the whole run, so every dim of one run keys its days one way
	// and the delete below names the same days the reads covered.
	$tz   = function_exists( 'sn_analytics_site_tz_name' ) ? sn_analytics_site_tz_name() : '';
	$days = sn_analytics_rollup_window()['days'];
	foreach ( array_keys( SN_ANALYTICS_DIM_COLUMNS ) as $dim ) {
		$rows = sn_analytics_query( sn_analytics_dims_rollup_sql( $dim, $days, $tz ) );
		if ( '' !== $tz && ! is_array( $rows ) && array() === $all ) {
			$tz   = '';
			$rows = sn_analytics_query( sn_analytics_dims_rollup_sql( $dim, $days, '' ) );
		}
		if ( ! is_array( $rows ) ) {
			continue;
		}
		if ( ! empty( $rows ) && ( ! function_exists( 'sn_analytics_last_result_truncated' ) || ! sn_analytics_last_result_truncated() ) ) {
			$complete[] = $dim;
		}
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$row['dim'] = $dim;
				$all[]      = $row;
			}
		}
	}

	$write = static function () use ( $all ) {
		if ( ! empty( $all ) ) {
			sn_analytics_dims_upsert( $all );
		}
	};
	function_exists( 'sn_analytics_rollup_replace' ) ? sn_analytics_rollup_replace( true, SN_ANALYTICS_DIMS_TABLE, $tz, $write, array( 'dim' => $complete ) ) : $write();
}

/**
 * Read accessor: top values for ONE dimension across an inclusive [$from,$to]
 * day range, filtered to a single class (default human), ordered by views.
 *
 * Request-scope memo (D5 §5 perf): sn_analytics_referrer_categories() and
 * sn_analytics_top_sources() (both call sn_analytics_top_dimension('referrer', …, 500))
 * pull the SAME window once per page load (QM: 2 reads per page) — cache it
 * per request so that costs one read, not two. $refresh is the re-prime seam
 * (the D2 sn_analytics_recommendations( true ) idiom, mirrored in
 * sn_analytics_range_totals()) for callers that must force a fresh read within
 * the same request (e.g. CLI/tests). Keyed on every arg (post-normalization),
 * so distinct dims/limits/classes each get their own read — only truly
 * identical calls dedupe.
 *
 * Contract (v9.68.1): null = the read FAILED ($wpdb->last_error set — a
 * missing/corrupt table must never impersonate a quiet window); [] = an empty
 * window, which is an ANSWER. An unknown $dim also returns [] (no query is
 * issued — a known-empty answer, not a failure). Failures are never memoized:
 * the next caller re-asks instead of inheriting a cached failure.
 *
 * @param string $dim     'referrer' | 'country' | 'device'.
 * @param string $from    Inclusive start day, YYYY-MM-DD.
 * @param string $to      Inclusive end day, YYYY-MM-DD.
 * @param string $class   Traffic class (default 'human').
 * @param int    $limit   Max rows (1..500).
 * @param bool   $refresh Bypass and re-prime the memo for this key.
 * @return array<int, array{value:string, views:int, visits:int}>|null
 */
function sn_analytics_top_dimension( $dim, $from, $to, $class = 'human', $limit = 25, $refresh = false ) {
	if ( ! isset( SN_ANALYTICS_DIM_COLUMNS[ $dim ] ) ) {
		return array();
	}
	if ( ! in_array( $class, SN_ANALYTICS_CLASSES, true ) ) {
		$class = 'human';
	}
	$limit = max( 1, min( 500, (int) $limit ) );

	static $memo = array();
	$key = $dim . '|' . $from . '|' . $to . '|' . $class . '|' . $limit;
	if ( ! $refresh && isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	global $wpdb;
	$table = $wpdb->prefix . SN_ANALYTICS_DIMS_TABLE;

	$results = $wpdb->get_results( $wpdb->prepare(
		"SELECT value, SUM(views) AS views, SUM(visits) AS visits
		 FROM {$table}
		 WHERE day >= %s AND day <= %s AND dim = %s AND class = %s
		 GROUP BY value
		 ORDER BY views DESC
		 LIMIT %d",
		(string) $from,
		(string) $to,
		$dim,
		$class,
		$limit
	), ARRAY_A );

	// v9.68.1 failure honesty: real wpdb reports a FAILED query as [] from
	// get_results(ARRAY_A) WITH $wpdb->last_error set (query() flush()es it
	// first, so after the call it reflects THIS read alone). Without this
	// consult a missing/corrupt table would be served as a quiet window (the
	// v9.65.0 conflation class). Not memoized — the next caller re-asks.
	if ( ! is_array( $results ) || '' !== (string) $wpdb->last_error ) {
		return null;
	}

	$out = array();
	foreach ( $results as $r ) {
		$out[] = array(
			'value'  => (string) $r['value'],
			'views'  => (int) $r['views'],
			'visits' => (int) $r['visits'],
		);
	}
	$memo[ $key ] = $out;
	return $memo[ $key ];
}
