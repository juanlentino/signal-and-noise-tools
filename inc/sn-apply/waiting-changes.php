<?php
/**
 * Signal & Noise Tools: the staged changes of a post that wait to be accepted.
 *
 * Read by signal-noise/sn-posts (include_staged_changes, local only). Whether a
 * change can still be accepted, and why not, is the write door's own answer:
 * snt_sn_apply_restore_revision_precheck(), the check that runs before an accept.
 * Staged search fields make no revision: sn-posts reads them from their own queue,
 * snt_sn_apply_pending_staged_meta_for_post().
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The staged changes that wait, newest first. An accepted change is left out,
 * also after a rollback, and so is one whose text the post already has, such as
 * a change restored on the Revisions screen in wp-admin. A revision that keeps
 * no note of what it proposes cannot be told from an earlier save, so it is not
 * listed.
 *
 * @param int $post_id
 * @return array<int,array{revision_id:int,staged_at:string,fields:string[],can_accept:bool,reason:string|null}>
 */
function snt_sn_apply_waiting_changes( $post_id ) {
	$waiting = array();
	foreach ( snt_sn_apply_revisions_newest_first( $post_id ) as $row ) {
		$revision_id = (int) $row['ID'];
		$note        = snt_sn_apply_staged_note( $revision_id );
		if ( empty( $note['fields'] ) || ! empty( $note['accepted'] ) ) {
			continue;
		}
		$diff = snt_sn_apply_revision_diff( $revision_id );
		if ( ! is_wp_error( $diff ) && array() === $diff['fields_changed'] ) {
			continue;
		}
		$check     = snt_sn_apply_restore_revision_precheck( $post_id, array( 'revision_id' => $revision_id ) );
		$waiting[] = array(
			'revision_id' => $revision_id,
			'staged_at'   => (string) ( $row['post_date_gmt'] ?? '' ),
			'fields'      => snt_sn_apply_revision_fields( $revision_id ),
			'can_accept'  => true === $check,
			'reason'      => is_wp_error( $check ) ? $check->get_error_message() : null,
		);
	}
	return $waiting;
}

/**
 * Mark a staged change as accepted. The accept itself is already written, so a
 * mark that cannot be stored only leaves the change in the list.
 *
 * @param int $revision_id
 */
function snt_sn_apply_mark_accepted( $revision_id ) {
	$note = snt_sn_apply_staged_note( $revision_id );
	if ( ! empty( $note['fields'] ) ) {
		snt_sn_apply_keep_staged_note( $revision_id, array( 'accepted' => true ) + $note );
	}
}
