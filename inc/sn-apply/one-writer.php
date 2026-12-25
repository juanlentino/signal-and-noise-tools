<?php
/**
 * Signal & Noise Tools: an edit writes only over the text its checks read.
 *
 * The gates read a post, and the write stores it whole a moment later. In that
 * moment a call has the post for itself (inc/mcp/mcp-rw-lock.php), reads the
 * stored row again, and writes when the row still says what the gates read.
 * If it does not, the answer is the one for a fingerprint that no longer
 * matches. A call that waits too long for its turn writes nothing, and says
 * that another write is still running. A save in the editor does not take the
 * post's lock.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../mcp/mcp-rw-lock.php';

/**
 * The words of a post that a write replaces, and whether readers see them.
 *
 * @param int $post_id
 * @return array<string,string> Empty when there is no such post.
 */
function snt_sn_apply_stored_words( $post_id ) {
	return array_intersect_key( (array) get_post( $post_id ), array_flip( array( 'post_title', 'post_content', 'post_excerpt', 'post_status' ) ) );
}

/**
 * snt_sn_apply_execute_write(), alone on its post. A change without a post is
 * written as it is.
 *
 * @param array  $read     snt_sn_apply_stored_words() from before the gates.
 * @param string $type
 * @param array  $resolved
 * @param array  $change
 * @param string $mode     'revision'|'publish'.
 * @return array|WP_Error What the write returns; snt_sn_apply_fingerprint_stale (409) when the post is not as the gates read it; snt_sn_apply_post_busy (409) when another call kept the post past the wait.
 */
function snt_sn_apply_write_alone( array $read, $type, array $resolved, array $change, $mode ) {
	$post_id = (int) ( $resolved['post_id'] ?? 0 );
	if ( $post_id < 1 ) {
		return snt_sn_apply_execute_write( $type, $resolved, $change, $mode );
	}
	return sn_mcp_rw_alone(
		$post_id,
		'posts',
		static function ( $held ) use ( $post_id, $read, $type, $resolved, $change, $mode ) {
			if ( ! $held ) {
				return new WP_Error( 'snt_sn_apply_post_busy', __( 'Another write to this post is still running, and this call wrote nothing to it. Try again with this post alone, not in a list.', 'signal-and-noise-tools' ), array( 'status' => 409 ) );
			}
			if ( snt_sn_apply_stored_words( $post_id ) !== $read ) {
				return new WP_Error( 'snt_sn_apply_fingerprint_stale', __( 'The post changed after this call read it, and this call wrote nothing to it. Read it again for a new fingerprint (for sn-apply, the content_hash of sn_posts, or a new scan for a fingerprint that came from one), then retry with this post alone, not in a list.', 'signal-and-noise-tools' ), array( 'status' => 409 ) );
			}
			return snt_sn_apply_execute_write( $type, $resolved, $change, $mode );
		}
	);
}
