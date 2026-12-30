<?php
/**
 * Signal & Noise Tools: which Scheduled blocks the list holds, how many, and
 * the one WP-Cron event for the next boundary.
 *
 * Loaded by inc/schedule-engine.php. The dates of a block decide what a page
 * shows at every render (inc/schedule-block.php); the list only clears the
 * cached copies at that moment. So a block that is not listed still opens and
 * closes on its dates: a cached copy of its page can be late, and a feed attaches
 * its audio and video after the next save.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks listed for one post. A version swap uses two, so this is 25 swaps on
 * one page, more than a page needs.
 */
const SN_SCHEDULE_MAX_PER_POST = 50;

/**
 * Blocks listed for the whole site: twenty posts at their limit, and a list the
 * five-minute check can still read whole.
 */
const SN_SCHEDULE_MAX_ROWS = 1000;

/**
 * The statuses whose blocks are listed: a draft has no public page to clear,
 * and its blocks are listed when it is published or scheduled.
 */
const SN_SCHEDULE_LIVE_STATUSES = array( 'publish', 'future', 'private' );

/**
 * Take off the list the blocks of posts that are gone or not live any more,
 * whatever changed their status.
 *
 * @return void
 */
function sn_schedule_sweep_unlisted() {
	global $wpdb;
	$table = $wpdb->prefix . SN_SCHEDULES_TABLE;
	$live  = "'" . implode( "', '", SN_SCHEDULE_LIVE_STATUSES ) . "'";
	$wpdb->query( "DELETE FROM {$table} WHERE target_type = 'fragment' AND CAST( target_ref AS UNSIGNED ) NOT IN ( SELECT ID FROM {$wpdb->posts} WHERE post_status IN ({$live}) )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and the constant above; no value to bind.
}

/**
 * Hold one event for the whole site, at the next boundary. It runs
 * sn_schedule_reconcile(), which purges for every boundary that is due and
 * calls this again. An event that is due already stays for WP-Cron to run. A
 * list that could not be read changes nothing: the five-minute check asks again.
 *
 * @param int $since Unix time up to which boundaries are done with.
 * @return void
 */
function sn_schedule_arm_next( $since ) {
	global $wpdb;
	$rows = sn_schedule_all();
	if ( '' !== (string) $wpdb->last_error ) {
		return;
	}
	$next = null;
	foreach ( $rows as $row ) {
		foreach ( array( $row['starts_at'] ?? null, $row['ends_at'] ?? null ) as $boundary ) {
			$ts = sn_schedule_boundary_ts( $boundary );
			if ( null !== $ts && $ts > $since && ( null === $next || $ts < $next ) ) {
				$next = $ts;
			}
		}
	}
	$armed = wp_next_scheduled( SN_SCHEDULE_FIRE_HOOK );
	if ( $armed && ( $armed === $next || $armed <= $since ) ) {
		return;
	}
	wp_unschedule_hook( SN_SCHEDULE_FIRE_HOOK ); // Also the events armed per block by earlier versions.
	if ( null !== $next ) {
		wp_schedule_single_event( $next, SN_SCHEDULE_FIRE_HOOK );
	}
}

/**
 * What it means that a block is not listed.
 *
 * @return string Unescaped.
 */
function sn_schedule_unlisted_words() {
	return __( 'The others still open and close on their dates, but a visitor can see a cached copy until the cache renews it.', 'signal-and-noise-tools' );
}

/**
 * What the Scheduled screens say when a limit is reached, as plain sentences.
 *
 * @param array<int,array<string,mixed>> $rows sn_schedule_all() rows.
 * @return string[] Unescaped; empty when every block is listed.
 */
function sn_schedule_limit_notes( array $rows ) {
	$notes = array();
	$late  = sn_schedule_unlisted_words();
	if ( count( $rows ) >= SN_SCHEDULE_MAX_ROWS ) {
		/* translators: %s: number of blocks. */
		$notes[] = sprintf( __( 'This list is full: it holds %s Scheduled blocks.', 'signal-and-noise-tools' ), number_format_i18n( SN_SCHEDULE_MAX_ROWS ) ) . ' ' . $late;
	}
	foreach ( array_count_values( array_map( 'strval', array_column( $rows, 'target_ref' ) ) ) as $post_id => $listed ) {
		$post = $listed >= SN_SCHEDULE_MAX_PER_POST ? get_post( (int) $post_id ) : null;
		$has  = $post ? count( sn_schedule_blocks_by_id( (string) $post->post_content ) ) : 0;
		if ( $has > SN_SCHEDULE_MAX_PER_POST ) {
			/* translators: 1: post title, 2: blocks in the post, 3: blocks listed. */
			$notes[] = sprintf( __( '“%1$s” has %2$s Scheduled blocks, and the first %3$s are listed here.', 'signal-and-noise-tools' ), get_the_title( (int) $post_id ), number_format_i18n( $has ), number_format_i18n( SN_SCHEDULE_MAX_PER_POST ) ) . ' ' . $late;
		}
	}
	return $notes;
}
