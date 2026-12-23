<?php
/**
 * Signal & Noise — durable entry/exit page-roles table (analytics queue 04).
 *
 * One table, two roles:
 *   role='entry' — landing pages: a pageview whose referrer (blob3) is external
 *                  or direct, and not an internal click (double10 = 1, worker
 *                  1.23.0 on; inc/analytics-referrer-kind.php). Fed live by a daily AE rollup (see Task 2) wired
 *                  into the existing rollup cron, AND (historically) back-
 *                  filled from Plausible CSV (importer retired at 9.0.0).
 *   role='exit'  — last page of a visit. Fed live since v9.66.0 by the nightly
 *                  session-rollup bridge (sn_session_rollup_run →
 *                  sn_session_exit_page_rows in inc/analytics-session-rollup.php):
 *                  the cookieless session model gap-splits within-day visits and
 *                  each visit's last pageview is its exit — views == visits ==
 *                  exit count per path/day. UTC-day-keyed like the entry feed
 *                  below (both bucket at UTC midnight — the engine via
 *                  gmdate('Y-m-d'), the entry SQL via toStartOfDay with no tz
 *                  arg). Older rows: Plausible CSV history (importer retired
 *                  at 9.0.0).
 *
 * Entry/exit are HUMAN-ONLY (no traffic-class column): the dashboard class pill
 * does not apply, consistent with the Events tab and the human-only Plausible
 * history, so live + historical merge cleanly into one report.
 *
 * Install pattern mirrors inc/analytics-events.php exactly: constants → schema_sql
 * → install → version-gated maybe_install (init) → idempotent ON DUPLICATE KEY
 * upsert → read accessors.
 *
 * @package SignalNoiseTools
 * @since 6.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-vid.php'; // SN_AE_VID: the visitor-day hash, the first 16 characters of index1.

require_once __DIR__ . '/analytics-generation.php'; // which dataset a read uses (legacy, or the second generation once verified).

require_once __DIR__ . '/analytics-human-rule.php'; // the ONE counted-human rule

require_once __DIR__ . '/rollup-chunks.php'; // adds up the rows of one key, in statements of 100.

// sn_analytics_canonical_path_sql() — pure, zero WP calls, safe to require both
// under the plugin loader and in the standalone CLI harness.
require_once __DIR__ . '/analytics-derive.php';

const SN_ANALYTICS_PAGEROLES_TABLE          = 'sn_analytics_page_roles';
const SN_ANALYTICS_PAGEROLES_DB_VERSION     = '1';
const SN_ANALYTICS_PAGEROLES_DB_VERSION_OPT = 'sn_analytics_page_roles_db_version';

// The two roles this table stores. Used to validate upsert rows.
const SN_ANALYTICS_PAGEROLES_ROLES = array( 'entry', 'exit' );

/**
 * dbDelta CREATE TABLE for the page-roles aggregate.
 *
 * `day` DATE (3B) + `role` VARCHAR(8) (32B) + `path` VARCHAR(190) (760B) →
 * composite UNIQUE key 795 bytes under utf8mb4, inside InnoDB's 3072-byte
 * large-prefix limit (default since MySQL 5.7 / MariaDB 10.3). Paths over 190
 * chars truncate at write.
 *
 * @return string CREATE TABLE statement.
 */
function sn_analytics_pageroles_schema_sql() {
	global $wpdb;
	$table   = $wpdb->prefix . SN_ANALYTICS_PAGEROLES_TABLE;
	$charset = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		role VARCHAR(8) NOT NULL,
		path VARCHAR(190) NOT NULL,
		views INT UNSIGNED NOT NULL DEFAULT 0,
		visits INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY day_role_path (day, role, path)
	) {$charset};";
}

/**
 * Create the table via dbDelta. Brand-new dormant table — no migration path.
 */
function sn_analytics_pageroles_install() {
	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( sn_analytics_pageroles_schema_sql() );
	update_option( SN_ANALYTICS_PAGEROLES_DB_VERSION_OPT, SN_ANALYTICS_PAGEROLES_DB_VERSION );
}

/**
 * One autoloaded-option compare per request; install runs only on the delta.
 */
function sn_analytics_pageroles_maybe_install() {
	if ( get_option( SN_ANALYTICS_PAGEROLES_DB_VERSION_OPT ) !== SN_ANALYTICS_PAGEROLES_DB_VERSION ) {
		sn_analytics_pageroles_install();
	}
}
add_action( 'init', 'sn_analytics_pageroles_maybe_install' );

/**
 * UPSERT page-role rows (each carrying day/role/path/views/visits). Rows with a
 * malformed day (not YYYY-MM-DD), a role outside {entry,exit}, or a blank path
 * are skipped. Paths truncate to 190 chars. Batched per 100.
 *
 * @param array $rows Array of assoc arrays with keys: day, role, path, views, visits.
 * @return int Rows written; every valid row given counts when all of them are stored.
 */
function sn_analytics_pageroles_upsert( $rows ) {
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return 0;
	}

	$clean = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$day  = isset( $r['day'] ) ? trim( (string) $r['day'] ) : '';
		$role = isset( $r['role'] ) ? trim( (string) $r['role'] ) : '';
		$path = isset( $r['path'] ) ? trim( (string) $r['path'] ) : '';
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			continue;
		}
		if ( ! in_array( $role, SN_ANALYTICS_PAGEROLES_ROLES, true ) || '' === $path ) {
			continue;
		}
		$clean[] = array(
			'day'    => $day,
			'role'   => $role,
			'path'   => mb_substr( $path, 0, 190, 'UTF-8' ), // characters, not bytes (#1207)
			'views'  => max( 0, (int) round( (float) ( $r['views'] ?? 0 ) ) ),
			'visits' => max( 0, (int) round( (float) ( $r['visits'] ?? 0 ) ) ),
		);
	}
	if ( empty( $clean ) ) {
		return 0;
	}

	global $wpdb;
	$table   = $wpdb->prefix . SN_ANALYTICS_PAGEROLES_TABLE;
	$written = 0;
	$chunks  = sn_rollup_chunks( $clean, array( 'day', 'role', 'path' ) );

	foreach ( $chunks as $chunk ) {
		$placeholders = array();
		$values       = array();
		foreach ( $chunk as $c ) {
			$placeholders[] = '(%s, %s, %s, %d, %d)';
			array_push( $values, $c['day'], $c['role'], $c['path'], $c['views'], $c['visits'] );
		}
		$sql = "INSERT INTO {$table} (day, role, path, views, visits) VALUES "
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

	return array_sum( array_map( 'count', $chunks ) ) === $written ? count( $clean ) : $written; // callers compare with the rows they gave.
}

/**
 * Read accessor: top paths for one $role across an inclusive [$from,$to] day
 * range, ordered by views descending.
 *
 * Contract (v9.68.1): null = the read FAILED ($wpdb->last_error set — never
 * served as an empty window); [] = an empty window, which is an ANSWER. An
 * unknown $role also returns [] (no query — a known-empty answer).
 *
 * @param string $role  'entry' | 'exit'.
 * @param string $from  Inclusive start day, YYYY-MM-DD.
 * @param string $to    Inclusive end day, YYYY-MM-DD.
 * @param int    $limit Max rows (1..500).
 * @return array<int, array{path:string, views:int, visits:int}>|null
 */
function sn_analytics_pageroles_top( $role, $from, $to, $limit = 25 ) {
	if ( ! in_array( $role, SN_ANALYTICS_PAGEROLES_ROLES, true ) ) {
		return array();
	}
	$limit = max( 1, min( 500, (int) $limit ) );

	global $wpdb;
	$table = $wpdb->prefix . SN_ANALYTICS_PAGEROLES_TABLE;

	// A trailing slash is a spelling, not a page — group by the CANONICAL path
	// so the ORDER BY and LIMIT rank and truncate one entry page, not two
	// halves of one. Same rule as sn_analytics_top_paths().
	$path_expr = sn_analytics_canonical_path_sql( 'path' );

	$results = $wpdb->get_results( $wpdb->prepare(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $path_expr is a constant expression over a literal column name; no input reaches it.
		"SELECT {$path_expr} AS path, SUM(views) AS views, SUM(visits) AS visits
		 FROM {$table}
		 WHERE day >= %s AND day <= %s AND role = %s
		 GROUP BY {$path_expr}
		 ORDER BY views DESC
		 LIMIT %d",
		(string) $from,
		(string) $to,
		(string) $role,
		$limit
	), ARRAY_A );

	// v9.68.1 failure honesty: a FAILED query is [] + $wpdb->last_error set
	// (flush-per-query, so it reflects THIS read) — never an empty window.
	if ( ! is_array( $results ) || '' !== (string) $wpdb->last_error ) {
		return null;
	}

	$out = array();
	foreach ( $results as $r ) {
		$out[] = array(
			'path'   => (string) $r['path'],
			'views'  => (int) $r['views'],
			'visits' => (int) $r['visits'],
		);
	}
	return $out;
}

/**
 * Top entry (landing) pages — convenience wrapper over sn_analytics_pageroles_top()
 * (v9.68.1 contract propagated: null = failed read, [] = empty window).
 *
 * @param string $from  Inclusive start day, YYYY-MM-DD.
 * @param string $to    Inclusive end day, YYYY-MM-DD.
 * @param int    $limit Max rows (1..500), default 25.
 * @return array<int, array{path:string, views:int, visits:int}>|null
 */
function sn_analytics_top_entry_pages( $from, $to, $limit = 25 ) {
	return sn_analytics_pageroles_top( 'entry', $from, $to, $limit );
}

/**
 * Top exit pages — convenience wrapper over sn_analytics_pageroles_top()
 * (v9.68.1 contract propagated: null = failed read, [] = empty window).
 *
 * @param string $from  Inclusive start day, YYYY-MM-DD.
 * @param string $to    Inclusive end day, YYYY-MM-DD.
 * @param int    $limit Max rows (1..500), default 25.
 * @return array<int, array{path:string, views:int, visits:int}>|null
 */
function sn_analytics_top_exit_pages( $from, $to, $limit = 25 ) {
	return sn_analytics_pageroles_top( 'exit', $from, $to, $limit );
}

/**
 * AE SQL aggregating the trailing $days of ENTRY pageviews into per-day-per-path
 * rows. An entry/landing pageview = referrer (blob3) is external or direct:
 * blob3 empty (direct/bookmark) OR not the site's own host. Human-only.
 *
 * Mirrors the proven sn_analytics_rollup_sql / sn_analytics_dims_rollup_sql form:
 * day-grouped trailing window, lower bound FLOORED to a day boundary so re-rolls
 * are idempotent (the oldest in-window bucket is a complete calendar day).
 *
 * $days is integer-cast + floored at 1 (defence in depth; the caller passes a
 * constant). The own-host value is server-derived from home_url(), lowercased,
 * and backslash/quote-escaped — there is NO user input in this query.
 *
 * ⚠ LIVE-AE GATE: the `( blob3 = '' OR blob3 NOT IN (...) )` clause is the one
 * unproven AE shape in this module. Stubbed tests cannot catch a 422 — the owner
 * MUST run this query once against live AE after deploy (v5.3.0 lesson).
 *
 * 20.8.0: the worker folds a self-referral to blob3 = '', so that clause
 * counted every internal click as a landing. sn_analytics_not_internal_click_sql()
 * drops them from the worker 1.23.0 cutover on (double10 = 1); earlier rows
 * cannot be told apart and count as before. The same live-AE gate applies to
 * the new clause: run the built string once after deploy.
 *
 * @param int    $days Trailing window in days (floored to >= 1).
 * @param string $tz   Optional IANA zone (sn_analytics_site_tz_name()); '' = UTC.
 * @return string AE SQL.
 */
function sn_analytics_pageroles_rollup_sql( $days, $tz = '' ) {
	$days = max( 1, (int) $days );
	list( $day_col, $lower ) = sn_analytics_rollup_day_exprs( $days, $tz );

	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	// Backslash-then-quote escape so the host can never break out of the literal.
	$host = str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $host );

	return implode( ' ', array(
		"SELECT {$day_col} AS day,",
		'blob2 AS path,',
		'sum(_sample_interval) AS views,',
		'count(DISTINCT ' . SN_AE_VID . ') AS visits',
		'FROM ' . sn_analytics_source( sn_analytics_trailing_from( $days ) ),
		"WHERE blob1 = 'pv' AND " . sn_analytics_class_where( 'human' ) . sn_analytics_excluded_path_sql(),
		"AND ( blob3 = '' OR blob3 NOT IN ('{$host}','www.{$host}') )" . sn_analytics_not_internal_click_sql(),
		"AND timestamp >= {$lower}" . sn_analytics_window_upper( $tz ),
		'GROUP BY day, path',
		'ORDER BY day DESC, views DESC',
	) );
}

/**
 * Roll the entry pages: query AE for the trailing window, tag each row
 * role='entry', and UPSERT. Called from sn_analytics_run_rollup() (the existing
 * cron callback — no new cron). No-ops when AE isn't configured; a query failure
 * (null) is skipped, not fatal. A complete, non-empty read REPLACES the entry
 * rows of the days the window covers (sn_analytics_rollup_replace); the import
 * history predates the ~92-day AE window, so it is never in reach.
 *
 * Rolls by the SITE-LOCAL day like the pageview rollup (#1201), with the same
 * fall-back to UTC within the run when the zoned query fails.
 */
function sn_analytics_pageroles_run_rollup() {
	if ( ! function_exists( 'sn_analytics_config' ) || ! function_exists( 'sn_analytics_query' ) ) {
		return;
	}
	if ( ! sn_analytics_config() ) {
		return;
	}

	$tz   = function_exists( 'sn_analytics_site_tz_name' ) ? sn_analytics_site_tz_name() : '';
	$rows = sn_analytics_query( sn_analytics_pageroles_rollup_sql( sn_analytics_rollup_window()['days'], $tz ) );
	if ( '' !== $tz && ! is_array( $rows ) ) {
		$tz   = '';
		$rows = sn_analytics_query( sn_analytics_pageroles_rollup_sql( sn_analytics_rollup_window()['days'], '' ) );
	}
	if ( ! is_array( $rows ) ) {
		return;
	}
	$complete = ! empty( $rows ) && ( ! function_exists( 'sn_analytics_last_result_truncated' ) || ! sn_analytics_last_result_truncated() );

	$tagged = array();
	foreach ( $rows as $row ) {
		if ( is_array( $row ) ) {
			$row['role'] = 'entry';
			$tagged[]    = $row;
		}
	}

	$write = static function () use ( $tagged ) {
		if ( ! empty( $tagged ) ) {
			sn_analytics_pageroles_upsert( $tagged );
		}
	};
	// Entry rows only: exit rows are the session rollup's, keyed by UTC day.
	function_exists( 'sn_analytics_rollup_replace' ) ? sn_analytics_rollup_replace( $complete, SN_ANALYTICS_PAGEROLES_TABLE, $tz, $write, array( 'role' => 'entry' ) ) : $write();
}
