<?php
/**
 * Signal & Noise Tools: scheduled-content save_post sync.
 *
 * Task 5 of the scheduled-content subsystem: the bridge from the editor to the
 * queue. When a post is saved, its live signal-noise/scheduled blocks are
 * mirrored into wp_sn_schedules (one fragment row per block, keyed on the
 * block's scheduleId), rows for blocks that were removed are swept, and the
 * site's one event is armed at the next window edge. Which posts and how many
 * blocks are listed is in inc/schedule-limits.php.
 *
 * This file does NOT fire or purge. The sn_schedule_fire() handler that flips a
 * row and purges its Cloudflare URLs is in inc/schedule-engine-cron-parts.php.
 * Here we only translate "what the post says" into "what the queue holds" and
 * "when WP-Cron should wake".
 *
 * Cache-coherence note: the render gate (Task 3) is what actually reveals or
 * withholds a fragment on each un-cached render, so the queue rows are NOT the
 * thing that gates content. The rows exist so the boundary purge can fire a
 * surgical Cloudflare purge at the exact instant a window opens or closes,
 * rather than waiting for a TTL. A missing or stale row never leaks content (the
 * gate still runs); it only means a purge might be late, which Task 6's
 * reconcile tick repairs.
 *
 * Dormant-until-wired pattern: the save_post add_action at the foot of this file
 * is skipped under SN_SCHEDULE_SYNC_TEST so the contract test can require the
 * module without registering a live hook against a stubbed add_action. The hook
 * goes live only when the plugin bootstrap require's this file (Task 9), the
 * same pattern inc/schedule-block.php uses for its init registration.
 *
 * @package SignalNoiseTools
 * @since 6.40.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * save_post handler: mirror a post's signal-noise/scheduled blocks into the
 * queue and arm the event for the next boundary.
 *
 * Guards (conservative, each an early return):
 *   - autosave  : wp_is_post_autosave(). An autosave is not an authored save;
 *                 acting on it would churn the queue on every keystroke-driven
 *                 autosave tick.
 *   - revision  : wp_is_post_revision(). A revision is a historical copy, not
 *                 the live post; its blocks must not register their own rows.
 *   - capability: ! current_user_can( 'edit_post', $post_id ). save_post can
 *                 fire for a user without edit rights (e.g. a crafted REST
 *                 write); a queue mutation is an edit, so it is gated on the
 *                 same cap the editor enforces.
 *
 * A post that is not published, scheduled or private has no block listed
 * (SN_SCHEDULE_LIVE_STATUSES): the rows it had are swept.
 *
 * The handler is hooked with 2 args so $post is available without a second
 * get_post() round-trip; $post->post_content is the source the blocks are
 * parsed from and $post->post_status drives the status guard.
 *
 * @param int          $post_id The post being saved.
 * @param WP_Post|null $post    The post object (save_post's 2nd arg). When
 *                              absent (a caller firing the hook with one arg),
 *                              we fetch it so the handler is robust.
 * @return void
 */
function sn_schedule_sync_post( $post_id, $post = null ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return;
	}

	// Guard: autosave + revision. Neither represents an authored, live save.
	if ( wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	// Guard: capability. A queue mutation is an edit; gate it on edit_post.
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Resolve the post object if the hook fired with one arg.
	if ( ! is_object( $post ) ) {
		$post = get_post( $post_id );
	}
	if ( ! is_object( $post ) ) {
		return;
	}

	$now    = (int) current_time( 'timestamp', true );
	$status = isset( $post->post_status ) ? (string) $post->post_status : '';
	$blocks = in_array( $status, SN_SCHEDULE_LIVE_STATUSES, true ) ? sn_schedule_blocks_by_id( (string) ( $post->post_content ?? '' ) ) : array();
	$blocks = array_slice( $blocks, 0, SN_SCHEDULE_MAX_PER_POST, true );

	// Sweep the rows of blocks that are not in the post any more, first: they
	// make room for the new ones.
	$swept = sn_schedule_delete_missing( $post_id, array_keys( $blocks ) );
	if ( ! $blocks && ! $swept ) {
		return;
	}

	$purge_urls = wp_json_encode( array( (string) get_permalink( $post_id ) ) );

	// A boundary the tick has not purged for yet, or whose purge Cloudflare
	// refused, stays on its list, whatever is saved meanwhile.
	$stored = array();
	$rows   = $blocks ? sn_schedule_all() : array();
	foreach ( $rows as $row ) {
		if ( (string) $post_id === (string) $row['target_ref'] ) {
			$stored[ (string) $row['schedule_id'] ] = (string) $row['status'];
		}
	}
	$room = SN_SCHEDULE_MAX_ROWS - count( $rows );

	foreach ( $blocks as $schedule_id => $attrs ) {
		if ( ! isset( $stored[ $schedule_id ] ) && --$room < 0 ) {
			continue; // The list is full: the Scheduled screens say so.
		}
		$starts_at = sn_schedule_normalize_boundary( $attrs['from'] ?? '' );
		$ends_at   = sn_schedule_normalize_boundary( $attrs['until'] ?? '' );
		$window    = sn_schedule_status_now( $starts_at, $ends_at );
		$was       = $stored[ $schedule_id ] ?? 'done';

		sn_schedule_upsert( array(
			'schedule_id' => (string) $schedule_id,
			'target_type' => 'fragment',
			'target_ref'  => (string) $post_id,
			'action'      => 'reveal',
			'starts_at'   => $starts_at,
			'ends_at'     => $ends_at,
			'purge_urls'  => $purge_urls,
			'status'      => 'queued' === $window || 'done' === $was ? $window : $was,
		) );
	}

	sn_schedule_arm_next( $now );
}

/**
 * The Scheduled blocks of a post's text, nested ones included: scheduleId =>
 * attributes. A block with no scheduleId has not been initialized by the
 * editor yet (it stamps a uuid on insert), and a row for it could never be
 * matched or swept, so it is left out. An id used twice is one entry, with the
 * attributes of the last.
 *
 * @param string $content Raw post content.
 * @return array<string,array<string,mixed>>
 */
function sn_schedule_blocks_by_id( $content ) {
	$found = array();
	foreach ( sn_schedule_collect_scheduled_blocks( parse_blocks( $content ) ) as $block ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$id    = (string) ( $attrs['scheduleId'] ?? '' );
		if ( '' !== $id ) {
			$found[ $id ] = $attrs;
		}
	}
	return $found;
}

/**
 * Where a window is now, in the fire handler's words: how a new row starts. The
 * save that adds it clears the caches, so a boundary that passed before has
 * nothing left to do.
 *
 * @param string|null $starts_at UTC DATETIME, or null.
 * @param string|null $ends_at   UTC DATETIME, or null.
 * @return string queued, active or done.
 */
function sn_schedule_status_now( $starts_at, $ends_at ) {
	$now = (int) current_time( 'timestamp', true );
	$end = sn_schedule_boundary_ts( $ends_at );
	if ( null !== $end && $now >= $end ) {
		return 'done';
	}
	return $now >= (int) sn_schedule_boundary_ts( $starts_at ) ? 'active' : 'queued';
}

/**
 * Recursively collect every signal-noise/scheduled block from a parse_blocks
 * tree, descending into each block's innerBlocks so a scheduled block nested
 * inside a group/columns/any wrapper is found.
 *
 * Order is a depth-first pre-order walk, but callers must not depend on the
 * order: the rows are keyed on scheduleId, not position.
 *
 * @param array<int, array<string, mixed>> $blocks A parse_blocks node list.
 * @return array<int, array<string, mixed>> The flat list of scheduled blocks.
 */
function sn_schedule_collect_scheduled_blocks( array $blocks ) {
	$found = array();
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$name = isset( $block['blockName'] ) ? $block['blockName'] : null;
		if ( 'signal-noise/scheduled' === $name ) {
			$found[] = $block;
		}
		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$found = array_merge( $found, sn_schedule_collect_scheduled_blocks( $block['innerBlocks'] ) );
		}
	}
	return $found;
}

/**
 * Normalize a block's wall-clock boundary attribute to a canonical MySQL UTC
 * DATETIME string for the queue's starts_at / ends_at columns.
 *
 * The editor stores from/until as an ISO-ish wall-clock value (e.g.
 * '2026-07-01T00:00:00'), interpreted as UTC. We trim it, then parse it
 * EXPLICITLY as UTC via strtotime( $value . ' UTC' ) and re-emit it with
 * gmdate( 'Y-m-d H:i:s' ). This is the EXACT inverse of how the render gate
 * (sn_schedule_is_open) reads the column back: it parses the stored string with
 * strtotime( $s . ' UTC' ) too, so sync and gate agree on the same instant.
 *
 * An empty / whitespace-only / unparseable value normalizes to NULL (the
 * column's unbounded case), matching the gate's "absent boundary = unbounded"
 * reading. Trimming first guards the strtotime( ' UTC' ) trap where a lone
 * space resolves to the CURRENT time.
 *
 * @param mixed $value The raw block attribute (string or absent).
 * @return string|null MySQL UTC DATETIME 'Y-m-d H:i:s', or null when empty /
 *                     unparseable.
 */
function sn_schedule_normalize_boundary( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return null;
	}
	$ts = strtotime( $value . ' UTC' );
	if ( ! $ts ) {
		return null;
	}
	return gmdate( 'Y-m-d H:i:s', $ts );
}

/**
 * before_delete_post handler: a post that is deleted for good takes its rows
 * with it, and the event for the next boundary follows. It fires on a real
 * delete only, so no autosave or revision guard is needed here.
 *
 * @param int $post_id The post being permanently deleted.
 * @return void
 */
function sn_schedule_before_delete_post( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id > 0 && sn_schedule_delete_all_fragments( (string) $post_id ) ) {
		sn_schedule_arm_next( (int) current_time( 'timestamp', true ) );
	}
}

// Hook on save_post with 2 args so $post is available, and on before_delete_post
// for orphan cleanup. Both are skipped under the contract-test constant so the
// test can require this file without registering live hooks against the stubbed
// add_action. They go live when the plugin bootstrap require's this module.
if ( ! defined( 'SN_SCHEDULE_SYNC_TEST' ) || ! SN_SCHEDULE_SYNC_TEST ) {
	add_action( 'save_post', 'sn_schedule_sync_post', 10, 2 );
	add_action( 'before_delete_post', 'sn_schedule_before_delete_post', 10, 1 );
}
