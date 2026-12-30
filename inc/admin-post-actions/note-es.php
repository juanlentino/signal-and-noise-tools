<?php
/**
 * Signal & Noise Tools: note_es_start and note_es_stop, the queue of the notes
 * in Spanish (Content > Notes in Spanish). Nonce and capability are the
 * dispatcher's (inc/admin-post-handler.php). Neither asks the AI provider for
 * anything itself; the queue runs from wp-cron.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Start, go on, or try now.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_note_es_start( $post ) {
	unset( $post );
	return 'note_es_' . sn_note_es_start();
}

/**
 * Stop.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_note_es_stop( $post ) {
	unset( $post );
	sn_note_es_stop();
	return 'note_es_stopped';
}
