<?php
/**
 * Signal & Noise Tools: the box beside a Spanish note, or a Page the engine
 * translated, in its editor: its original, where it stands, and what the readings after it corrected.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The box, where there is something to say in it. */
function sn_note_es_add_box( $post ): void {
	if ( sn_note_es_is_ours( (int) $post->ID ) ) {
		add_meta_box( 'sn-note-es', __( 'Translation', 'signal-and-noise-tools' ), 'sn_note_es_box', null, 'side', 'high' );
	}
}
add_action( 'add_meta_boxes_sn_note_es', 'sn_note_es_add_box' );
add_action( 'add_meta_boxes_page', 'sn_note_es_add_box' );

/** The box. */
function sn_note_es_box( $post ): void {
	$left = sn_note_es_to_look_at( $post->ID );
	echo '<p><strong>' . esc_html__( 'Original:', 'signal-and-noise-tools' ) . '</strong> ' . sn_note_es_original_link( $post->ID ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
	echo '<p><strong>' . esc_html__( 'State:', 'signal-and-noise-tools' ) . '</strong> ' . esc_html( sn_note_es_state_words( $post->ID ) ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Texts corrected after the translation:', 'signal-and-noise-tools' ) . '</strong> ' . esc_html( number_format_i18n( (int) get_post_meta( $post->ID, SN_NOTE_ES_CORRECTIONS, true ) ) ) . '</p>';
	if ( $left ) {
		echo '<p>' . esc_html__( 'Look at these. Once you save, they leave this list:', 'signal-and-noise-tools' ) . '</p><ul class="ul-disc">';
		foreach ( $left as $one ) {
			echo '<li>' . esc_html( $one ) . '</li>';
		}
		echo '</ul>';
	}
}
