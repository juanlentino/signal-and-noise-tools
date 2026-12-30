<?php
/**
 * Signal & Noise Tools: what a staged change proposes, kept with its revision.
 *
 * A revision holds a post's title, body and excerpt together, whichever of
 * them was proposed. So the revision keeps a note: the fields that were
 * proposed, and a hash of the live text each of them would replace. Accepting
 * the change writes those fields only, and only over that text.
 *
 * A rollback snapshot is marked whole: it puts all three fields back.
 *
 * A revision without a note can be an earlier save, or a change staged before
 * the note existed. It is restored whole, unless that would replace live text
 * in a field that the earlier revisions do not show as its own change.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_SN_APPLY_STAGED_NOTE = '_sn_apply_staged';

/**
 * The note of a revision. Read and written with the metadata API, because
 * update_post_meta() on a revision writes to its post.
 *
 * @param int $revision_id
 * @return array{fields:string[],base:array<string,string>}|array{whole:true}|null Null: the revision has none.
 */
function snt_sn_apply_staged_note( $revision_id ) {
	$note = get_metadata( 'post', (int) $revision_id, SNT_SN_APPLY_STAGED_NOTE, true );
	return is_array( $note ) && $note ? $note : null;
}

/**
 * Keep a note with a revision.
 *
 * @param int   $revision_id
 * @param array $note
 * @return true|WP_Error snt_sn_apply_write_failed (500) when it could not be stored.
 */
function snt_sn_apply_keep_staged_note( $revision_id, array $note ) {
	// update_metadata() answers false for a value that is already stored, too.
	if ( snt_sn_apply_staged_note( $revision_id ) === $note || update_metadata( 'post', (int) $revision_id, SNT_SN_APPLY_STAGED_NOTE, $note ) ) {
		return true;
	}
	return new WP_Error( 'snt_sn_apply_write_failed', __( 'What the revision proposes could not be stored.', 'signal-and-noise-tools' ), array( 'status' => 500 ) );
}

/**
 * The note for a change staged now.
 *
 * @param array    $live   The live post row.
 * @param string[] $fields The fields proposed.
 * @return array{fields:string[],base:array<string,string>}
 */
function snt_sn_apply_staged_note_for( array $live, array $fields ) {
	$base = array();
	foreach ( $fields as $field ) {
		$base[ $field ] = hash( 'sha256', (string) ( $live[ $field ] ?? '' ) );
	}
	return array( 'fields' => array_values( $fields ), 'base' => $base );
}

/**
 * The fields that restoring a revision writes.
 *
 * @param int $revision_id
 * @return string[]
 */
function snt_sn_apply_revision_fields( $revision_id ) {
	$fields = snt_sn_apply_staged_note( $revision_id )['fields'] ?? null;
	return is_array( $fields ) ? array_values( array_intersect( SNT_SN_APPLY_REVISION_CONTENT_FIELDS, $fields ) ) : SNT_SN_APPLY_REVISION_CONTENT_FIELDS;
}

/**
 * Why a revision cannot be accepted over the live text, or null when it can.
 *
 * @param int   $post_id
 * @param int   $revision_id One of its revisions.
 * @param array $diff        snt_sn_apply_revision_diff() of that revision.
 * @return WP_Error|null snt_sn_apply_staged_change_outdated (409), naming the fields.
 */
function snt_sn_apply_staged_change_error( $post_id, $revision_id, array $diff ) {
	$note = snt_sn_apply_staged_note( $revision_id );
	if ( ! empty( $note['whole'] ) ) {
		return null;
	}
	if ( null === $note ) {
		$fields = snt_sn_apply_carried_fields( $post_id, $revision_id, $diff );
		/* translators: 1: revision ID, 2: comma-separated field names. */
		$text = __( 'Revision %1$d would replace live text that the earlier revisions do not show as its own change: %2$s. Nothing was written. Stage the change again, or restore the whole revision from the post\'s Revisions screen in wp-admin.', 'signal-and-noise-tools' );
	} else {
		$fields = array_values( array_filter( $diff['fields_changed'], static fn( $field ) => hash( 'sha256', $diff['before'][ $field ] ) !== ( $note['base'][ $field ] ?? '' ) ) );
		/* translators: 1: revision ID, 2: comma-separated field names. */
		$text = __( 'The change in revision %1$d was staged over an earlier %2$s: the live text was edited since. Nothing was written. Stage the change again on the text as it is now.', 'signal-and-noise-tools' );
	}
	return $fields ? new WP_Error( 'snt_sn_apply_staged_change_outdated', sprintf( $text, (int) $revision_id, implode( ', ', $fields ) ), array( 'status' => 409 ) ) : null;
}

/**
 * The live fields that a revision without a note would replace, and that are
 * not known to be its own change. An empty live field has nothing to lose and
 * is left out.
 *
 * The door has only ever staged one field at a time, the body or the excerpt.
 * So the text such a change was staged on is the newest earlier revision that
 * differs from it in one field, and that field is its own. One that differs in
 * more is another change that waited, or an older save. With no such revision,
 * a single replaced field counts as its own, and of several none does.
 *
 * @param int   $post_id
 * @param int   $revision_id
 * @param array $diff
 * @return string[]
 */
function snt_sn_apply_carried_fields( $post_id, $revision_id, array $diff ) {
	$replaced = array_values( array_filter( $diff['fields_changed'], static fn( $field ) => '' !== trim( $diff['before'][ $field ] ) ) );
	$rows     = snt_sn_apply_revisions_newest_first( $post_id );
	$at       = array_search( (int) $revision_id, array_map( 'intval', array_column( $rows, 'ID' ) ), true );
	$earlier  = false === $at ? array() : array_filter( array_slice( $rows, $at + 1 ), 'snt_sn_apply_is_saved_revision' );
	foreach ( $earlier as $row ) {
		$own = array_filter( SNT_SN_APPLY_REVISION_CONTENT_FIELDS, static fn( $field ) => (string) ( $row[ $field ] ?? '' ) !== $diff['after'][ $field ] );
		if ( 1 === count( $own ) ) {
			return array_values( array_diff( $replaced, $own ) );
		}
	}
	return count( $replaced ) > 1 ? $replaced : array();
}

/**
 * A post's revisions, newest first, whether or not it still keeps new ones.
 *
 * @param int $post_id
 * @return array<int,array<string,mixed>>
 */
function snt_sn_apply_revisions_newest_first( $post_id ) {
	$revisions = wp_get_post_revisions( (int) $post_id, array( 'check_enabled' => false ) );
	return array_map( static fn( $row ) => (array) $row, is_array( $revisions ) ? array_values( $revisions ) : array() );
}

/**
 * Whether a revision is a save, as core tells it from an autosave, whose row
 * the next autosave writes over.
 *
 * @param array $row
 * @return bool
 */
function snt_sn_apply_is_saved_revision( array $row ) {
	return str_contains( (string) ( $row['post_name'] ?? '' ), (int) ( $row['post_parent'] ?? 0 ) . '-revision' );
}
