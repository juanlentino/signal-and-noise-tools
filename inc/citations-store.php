<?php
/**
 * Signal & Noise — the verified citation graph: storage.
 *
 * One row per (source, target) pair, keyed on a hash of the NORMALIZED pair so a
 * re-ping updates rather than duplicates.
 *
 * `last_checked_gmt` is NULLABLE ON PURPOSE. NULL means never measured; a
 * datetime means measured. Had it defaulted to the row's creation time, "we have
 * not looked yet" and "we looked and found nothing" would collapse into the same
 * value and no amount of careful rendering downstream could separate them again.
 * That is the zero-vs-null rule, applied in the schema where it cannot be lost.
 *
 * @package SignalNoiseTools
 * @since 11.27.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/citations-expiry.php'; // sn_cit_count_check(), sn_cit_remove_old(), sn_cit_make_place().
require_once __DIR__ . '/mcp/mcp-rw-lock.php';  // sn_mcp_rw_alone(): one new claim at a time.

const SN_CIT_TABLE          = 'sn_citations';
const SN_CIT_DB_VERSION     = '4'; // 2: the approved column. 3: approved_tier. 4: failed_checks.
const SN_CIT_DB_VERSION_OPT = 'sn_citations_db_version';
const SN_CIT_UNVERIFIED_CAP = 2000; // at this many unverified claims that can still leave by themselves, a new claim needs the place of one of them.
const SN_CIT_RECHECK_DAYS   = 7;    // days after a check until the claim is due again.

/** @return string The prefixed table name. */
function sn_cit_table() {
	global $wpdb;
	return $wpdb->prefix . SN_CIT_TABLE;
}

/**
 * Stable identity for a (source, target) pair. Hashing the normalized pair means
 * https://x.com/a and https://X.com/a/ are the SAME citation, not two. Pure.
 *
 * @param string $source
 * @param string $target
 * @return string 40-char sha1, or '' when either URL is unusable.
 */
function sn_cit_pair_hash( $source, $target ) {
	$s = sn_cit_normalize_url( $source );
	$t = sn_cit_normalize_url( $target );
	if ( '' === $s || '' === $t ) {
		return '';
	}
	return sha1( $s . "\n" . $t );
}

function sn_cit_install() {
	global $wpdb;
	$table   = sn_cit_table();
	$charset = $wpdb->get_charset_collate();

	// last_checked_gmt is NULL DEFAULT NULL: never-measured is a distinct answer.
	// approved is the owner's choice to show a citation on its note; 0 until made.
	// approved_tier is the tier the row had when the owner approved it: a row is
	// public only while its tier is still that one.
	// failed_checks counts the checks of a claim that has not verified yet. NULL,
	// as for every row stored before it: verified once, or not known.
	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		pair_hash CHAR(40) NOT NULL,
		source_url VARCHAR(500) NOT NULL DEFAULT '',
		target_url VARCHAR(500) NOT NULL DEFAULT '',
		target_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		source_title VARCHAR(255) NOT NULL DEFAULT '',
		tier VARCHAR(20) NOT NULL DEFAULT 'unverified',
		first_seen_gmt DATETIME NOT NULL,
		last_checked_gmt DATETIME NULL DEFAULT NULL,
		last_status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		approved TINYINT(1) NOT NULL DEFAULT 0,
		approved_tier VARCHAR(20) NOT NULL DEFAULT '',
		failed_checks SMALLINT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY pair_hash (pair_hash),
		KEY target_post_id (target_post_id),
		KEY tier (tier)
	) {$charset};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );
	// The version is recorded only once the added columns are really there,
	// so a column add that did not land is tried again on the next request.
	$columns = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( array() === array_diff( array( 'approved', 'approved_tier', 'failed_checks' ), $columns ) ) {
		update_option( SN_CIT_DB_VERSION_OPT, SN_CIT_DB_VERSION );
	}
}

/** Install on init so the table exists before the endpoint can be hit. */
function sn_cit_maybe_install() {
	if ( get_option( SN_CIT_DB_VERSION_OPT ) !== SN_CIT_DB_VERSION ) {
		sn_cit_install();
	}
}

/**
 * Whether a pair is stored already.
 *
 * @param string $hash The pair's identity.
 * @return bool
 */
function sn_cit_has_pair( $hash ) {
	global $wpdb;
	$table = sn_cit_table();
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE pair_hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Record an inbound claim. A claim is NOT a verdict: the row lands as
 * `unverified` with a NULL check time, and only the verifier may promote it.
 *
 * @param string $source
 * @param string $target
 * @param int    $post_id
 * @return string 'created' | 'exists' | 'invalid' | 'capped'
 */
function sn_cit_record( $source, $target, $post_id = 0 ) {
	$hash = sn_cit_pair_hash( $source, $target );
	if ( '' === $hash ) {
		return 'invalid';
	}
	if ( sn_cit_has_pair( $hash ) ) {
		return 'exists';
	}
	// Counted and written under one lock, so claims that overlap stay within the cap.
	return sn_mcp_rw_alone( SN_CIT_TABLE, 'sn_cit', static fn( $held, $answered ) => $answered ? sn_cit_insert_claim( $hash, $source, $target, $post_id ) : 'capped' );
}

/**
 * Store a new claim when the inbox has a place for it. For sn_cit_record(), which
 * holds the lock.
 *
 * @param string $hash    The pair's identity.
 * @param string $source
 * @param string $target
 * @param int    $post_id
 * @return string 'created' | 'exists' | 'capped'
 */
function sn_cit_insert_claim( $hash, $source, $target, $post_id ) {
	global $wpdb;
	$table = sn_cit_table();
	// The public inbox adds claims that have not verified yet, so their count is
	// what a flood grows. At the cap a NEW claim takes the place of another one
	// (sn_cit_make_place()). When none can leave, or they cannot be counted, it is
	// refused (the endpoint answers 429); a re-ping of a known pair still answers
	// 'exists'. A claim that stays for good (sn_cit_remove_old()) is not counted, so
	// every place in the count can come free again.
	$unverified = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE tier = 'unverified' AND failed_checks IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( null === $unverified ) {
		return 'capped';
	}
	$full = (int) $unverified >= SN_CIT_UNVERIFIED_CAP;
	if ( $full && sn_cit_has_pair( $hash ) ) {
		return 'exists'; // stored while this claim waited for the lock: no other one leaves for it.
	}
	if ( $full && ! sn_cit_make_place() ) {
		error_log( '[sn-cit] unverified cap reached (' . $unverified . ' rows); refusing a new claim from ' . (string) wp_parse_url( $source, PHP_URL_HOST ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return 'capped';
	}
	// #1226: SELECT-then-INSERT has a TOCTOU race — a concurrent request can
	// insert the same pair_hash between the SELECT above and this INSERT. The
	// UNIQUE key on pair_hash then rejects this insert (returns false), which
	// was never checked, so the race loser still reported 'created'.
	$inserted = $wpdb->insert(
		$table,
		array(
			'pair_hash'      => $hash,
			'source_url'     => substr( sn_cit_normalize_url( $source ), 0, 500 ),
			'target_url'     => substr( sn_cit_normalize_url( $target ), 0, 500 ),
			'target_post_id' => (int) $post_id,
			'tier'           => 'unverified',
			'first_seen_gmt' => gmdate( 'Y-m-d H:i:s' ),
			'failed_checks'  => 0,
		)
	);
	if ( false === $inserted ) {
		return 'exists';
	}
	return 'created';
}

/**
 * Store that a claim has had its turn, and count the check, before its page is
 * asked for: whatever happens to the rest of the check, the queue moves on. The
 * status goes with the time: no response, until one came to this check.
 *
 * @param int $id Row id.
 * @return bool Whether to check it: false when it has left the inbox.
 */
function sn_cit_mark_checked( $id ) {
	global $wpdb;
	if ( 0 === $wpdb->update( sn_cit_table(), array( 'last_checked_gmt' => gmdate( 'Y-m-d H:i:s' ), 'last_status' => 0 ), array( 'id' => (int) $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false;
	}
	sn_cit_count_check( $id );
	return true;
}

/**
 * Write a verdict. The ONLY place tier is persisted. It writes nothing else of
 * the owner's: whether a citation is shown is sn_cit_set_approved()'s alone.
 * A title the column cannot hold is left out, and the verdict is stored. A
 * verdict that verifies the claim marks it to stay, in the same write
 * (inc/citations-expiry.php).
 *
 * @param int         $id
 * @param string      $tier   One of SN_CIT_TIERS.
 * @param int         $status HTTP status observed, 0 when no response.
 * @param string|null $title  Source page title, best effort; null keeps the stored one.
 * @return bool Whether the verdict was written.
 */
function sn_cit_update_verdict( $id, $tier, $status = 0, $title = null ) {
	global $wpdb;
	if ( ! in_array( $tier, SN_CIT_TIERS, true ) ) {
		return false;
	}
	$set   = array(
		'tier'             => $tier,
		'last_status'      => (int) $status,
		'source_title'     => mb_substr( (string) $title, 0, 255, 'UTF-8' ),
		'last_checked_gmt' => gmdate( 'Y-m-d H:i:s' ),
	);
	$where = array( 'id' => (int) $id );
	if ( sn_cit_tier_is_public( $tier ) ) {
		$set['failed_checks'] = null;
	}
	if ( null !== $title && false !== $wpdb->update( sn_cit_table(), $set, $where ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return true;
	}
	unset( $set['source_title'] );
	return false !== $wpdb->update( sn_cit_table(), $set, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Citations for one note. `$public_only` applies both gates, a public tier and
 * the owner's approval of that same tier, so a caller cannot accidentally
 * render an `asserted` claim, or one the owner has not chosen to show at its
 * current tier, as a citation.
 *
 * @param int  $post_id
 * @param bool $public_only
 * @return array<int,object>
 */
function sn_cit_for_post( $post_id, $public_only = true ) {
	global $wpdb;
	$table = sn_cit_table();
	if ( $public_only ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE target_post_id = %d AND tier IN ( 'verified', 'unattributed' ) AND approved = 1 AND approved_tier = tier ORDER BY first_seen_gmt DESC", (int) $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE target_post_id = %d ORDER BY first_seen_gmt DESC", (int) $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	return is_array( $rows ) ? $rows : array();
}

/**
 * The owner's choice for one citation: show it on its note, or hide it.
 *
 * Approving needs a public tier and records which one, both in the UPDATE
 * itself (`approved_tier = tier`): the hourly verifier may move a tier between
 * any read and this statement. An approval holds for the tier it was given at;
 * when the verifier changes the tier the row waits for the owner again. Hiding
 * is allowed on any tier.
 *
 * @param int  $id       Row id.
 * @param bool $approved True to show, false to hide.
 * @return bool Whether a row changed.
 */
function sn_cit_set_approved( $id, $approved ) {
	global $wpdb;
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$table = sn_cit_table();
	$sql   = $approved
		? $wpdb->prepare( "UPDATE {$table} SET approved = 1, approved_tier = tier WHERE id = %d AND tier IN ('verified', 'unattributed')", $id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		: $wpdb->prepare( "UPDATE {$table} SET approved = 0, approved_tier = '' WHERE id = %d", $id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return 1 === (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared two lines up.
}

/**
 * Every citation, newest claim first, bounded by the caller.
 *
 * Ordered by first_seen_gmt, NOT by last_checked_gmt: when a claim arrived is
 * a fact about every row, when it was last checked is NULL for a row nobody
 * has looked at yet, and ordering on it would sort "never measured" as if it
 * were a date.
 *
 * @param int $limit Maximum rows. Values below 1 are floored to 1.
 * @return array<int,object>
 */
function sn_cit_all( $limit = 100 ) {
	global $wpdb;
	$table = sn_cit_table();
	$limit = max( 1, (int) $limit );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY first_seen_gmt DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	return is_array( $rows ) ? $rows : array();
}

/**
 * The claims the owner may forget: the ones shown to nobody. PURE. A citation
 * the site displays (verified, unattributed) is evidence a reader can see and
 * is never offered here.
 *
 * @param array<int,object> $rows Rows of the citations table.
 * @return array<int,string> Row id => "host/path, cites /path (tier)".
 */
function sn_cit_forgettable( array $rows ) {
	$out = array();
	foreach ( $rows as $r ) {
		$tier = (string) ( $r->tier ?? '' );
		if ( (int) ( $r->id ?? 0 ) < 1 || sn_cit_tier_is_public( $tier ) ) {
			continue;
		}
		// The source without its scheme: two pages of one host must not read alike.
		$host = (string) preg_replace( '#^https?://#i', '', (string) $r->source_url );
		$path = (string) parse_url( (string) $r->target_url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- same.
		$out[ (int) $r->id ] = sprintf( '%s, cites %s (%s)', '' !== $host ? $host : (string) $r->source_url, '' !== $path ? $path : '/', $tier );
	}
	return $out;
}

/**
 * Forget one claim: delete its row, only when it is one shown to nobody. The
 * source can send its webmention again; a forgotten claim is then a new claim.
 *
 * @param int $id Row id.
 * @return bool Whether a row was deleted.
 */
function sn_cit_forget( $id ) {
	global $wpdb;
	$table = sn_cit_table();
	// The tier is part of the DELETE itself: the hourly verifier may promote a
	// claim between any read and this statement, and a displayed citation must
	// not go with it.
	return 1 === (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d AND tier IN ('asserted', 'unverified')", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Every claim that may be forgotten, newest first: its own read, because the
 * listed table stops at 100 rows and an older claim must still be reachable.
 *
 * @return array<int,string> See sn_cit_forgettable().
 */
function sn_cit_forgettable_all() {
	global $wpdb;
	$table = sn_cit_table();
	$rows  = $wpdb->get_results( "SELECT id, tier, source_url, target_url FROM {$table} WHERE tier IN ('asserted', 'unverified') ORDER BY first_seen_gmt DESC LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	return sn_cit_forgettable( is_array( $rows ) ? $rows : array() );
}

/**
 * Rows due for a check: never checked, or checked longer ago than the window.
 * Ordered never-checked first so a new claim is adjudicated before an old one is
 * re-adjudicated, then the one checked longest ago.
 *
 * @param int $limit
 * @param int $stale_days
 * @return array<int,object>
 */
function sn_cit_due_for_check( $limit = 10, $stale_days = SN_CIT_RECHECK_DAYS ) {
	global $wpdb;
	$table = sn_cit_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is a
	// constant-derived identifier from sn_cit_table(); the VALUES are placeholders.
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table}
			  WHERE last_checked_gmt IS NULL
			     OR last_checked_gmt < ( UTC_TIMESTAMP() - INTERVAL %d DAY )
			  ORDER BY ( last_checked_gmt IS NOT NULL ), last_checked_gmt ASC, first_seen_gmt ASC
			  LIMIT %d",
			(int) $stale_days,
			(int) $limit
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return is_array( $rows ) ? $rows : array();
}

/**
 * Tier counts, plus `never_checked` and `waiting` (public tier, not approved
 * by the owner at that tier) as their own figures. Every declared tier is
 * present with an explicit 0: a tier missing from the readout would be
 * indistinguishable from a tier nobody has measured.
 *
 * @return array<string,int>
 */
function sn_cit_counts() {
	global $wpdb;
	$table = sn_cit_table();
	$out   = array_fill_keys( SN_CIT_TIERS, 0 );
	$rows  = $wpdb->get_results( "SELECT tier, COUNT(*) AS n FROM {$table} GROUP BY tier" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	foreach ( (array) $rows as $r ) {
		if ( isset( $out[ $r->tier ] ) ) {
			$out[ $r->tier ] = (int) $r->n;
		}
	}
	$out['never_checked'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE last_checked_gmt IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	$out['waiting']       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE tier IN ('verified', 'unattributed') AND NOT ( approved = 1 AND approved_tier = tier )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	return $out;
}
