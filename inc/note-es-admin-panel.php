<?php
/**
 * Signal & Noise Tools: the box beside a Spanish note in its editor: its
 * original, where it stands, what the readings after it corrected, and the
 * owner's "Read" mark.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'add_meta_boxes_sn_note_es', static function () {
	add_meta_box( 'sn-note-es', __( 'Translation', 'signal-and-noise-tools' ), 'sn_note_es_box', null, 'side', 'high' );
} );

/** The box. */
function sn_note_es_box( $post ): void {
	$left = get_post_meta( $post->ID, SN_NOTE_ES_UNAPPLIED, true );
	wp_nonce_field( 'sn_note_es_box_' . $post->ID, 'sn_note_es_box', false );
	echo '<input type="hidden" name="sn_note_es_text" value="' . esc_attr( get_post_meta( $post->ID, SN_NOTE_ES_TEXT_HASH, true ) ) . '" />'; // The translation this box is drawn beside.
	echo '<p><strong>' . esc_html__( 'Original:', 'signal-and-noise-tools' ) . '</strong> ' . sn_note_es_original_link( $post->ID ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
	echo '<p><strong>' . esc_html__( 'State:', 'signal-and-noise-tools' ) . '</strong> ' . esc_html( sn_note_es_state_words( $post->ID ) ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Texts corrected after the translation:', 'signal-and-noise-tools' ) . '</strong> ' . esc_html( number_format_i18n( (int) get_post_meta( $post->ID, SN_NOTE_ES_CORRECTIONS, true ) ) ) . '</p>';
	if ( is_array( $left ) && $left ) {
		echo '<p>' . esc_html__( 'Look at these, which were not changed:', 'signal-and-noise-tools' ) . '</p><ul class="ul-disc">';
		foreach ( $left as $one ) {
			echo '<li>' . esc_html( (string) ( $one['reason'] ?? '' ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '<p><input type="checkbox" id="sn-note-es-read" name="sn_note_es_read" value="1"';
	checked( sn_note_es_is_read( $post->ID ) );
	echo ' aria-describedby="sn-note-es-read-help" /> <label for="sn-note-es-read">' . esc_html__( 'Read', 'signal-and-noise-tools' ) . '</label></p>';
	echo '<p class="description" id="sn-note-es-read-help">' . esc_html__( 'Search engines are told about it once you have read it.', 'signal-and-noise-tools' ) . '</p>';
}

add_action( 'save_post_sn_note_es', static function ( $id ) {
	$nonce = isset( $_POST['sn_note_es_box'] ) && is_string( $_POST['sn_note_es_box'] ) ? sanitize_text_field( wp_unslash( $_POST['sn_note_es_box'] ) ) : '';
	if ( '' === $nonce || absint( wp_unslash( $_POST['post_ID'] ?? 0 ) ) !== (int) $id || ! wp_verify_nonce( $nonce, 'sn_note_es_box_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	// The mark is about the text a person had in front of them: one translated again since then keeps its own.
	$text = isset( $_POST['sn_note_es_text'] ) && is_string( $_POST['sn_note_es_text'] ) ? sanitize_text_field( wp_unslash( $_POST['sn_note_es_text'] ) ) : '';
	$read = ! empty( $_POST['sn_note_es_read'] );
	if ( (string) get_post_meta( $id, SN_NOTE_ES_TEXT_HASH, true ) === $text && sn_note_es_is_read( (int) $id ) !== $read ) {
		sn_note_es_set_read( (int) $id, $read );
	}
} );
