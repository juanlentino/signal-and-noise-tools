<?php
/**
 * Signal & Noise Tools: the card of the notes in Spanish on the classic
 * Content page, the twin of apps/sn-dashboard/parts/leaves/content-spanish.php.
 * Same figures, same sentence, same buttons, through the same two actions.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The figures both twins show: { label, value }. */
function sn_note_es_card_rows( array $f ): array {
	/* translators: 1: translated notes, 2: all notes. */
	$done = sprintf( __( '%1$s of %2$s', 'signal-and-noise-tools' ), number_format_i18n( $f['translated'] ), number_format_i18n( $f['total'] ) );
	return array(
		array( 'label' => __( 'Published in Spanish', 'signal-and-noise-tools' ), 'value' => $done ),
		array( 'label' => __( 'Waiting for their date', 'signal-and-noise-tools' ), 'value' => number_format_i18n( $f['waiting'] ) ),
		array( 'label' => __( 'Read by you', 'signal-and-noise-tools' ), 'value' => number_format_i18n( $f['read'] ) ),
		array( 'label' => __( 'Out of date', 'signal-and-noise-tools' ), 'value' => number_format_i18n( $f['stale'] ) ),
		array( 'label' => __( 'Failed', 'signal-and-noise-tools' ), 'value' => number_format_i18n( count( $f['failed'] ) ) ),
		array( 'label' => __( 'Spent this month', 'signal-and-noise-tools' ), 'value' => '$' . number_format_i18n( $f['spend'], 2 ) ),
	);
}

/** What the notes a Start takes would cost, called what it is; '' with none. */
function sn_note_es_card_cost( array $f ): string {
	if ( ! $f['pending'] ) {
		return '';
	}
	$cost = $f['estimate'] > 0
		/* translators: %s: US dollars. */
		? sprintf( __( 'The translation would cost about $%s. This is an estimate from the length of the texts.', 'signal-and-noise-tools' ), number_format_i18n( $f['estimate'], $f['estimate'] < 1 ? 2 : 0 ) )
		: __( 'The model in use has no price here, so there is no estimate of the cost.', 'signal-and-noise-tools' );
	return sn_note_es_limit_stops_it( $f )
		/* translators: 1: the sentence about the cost, 2: US dollars. */
		? sprintf( __( '%1$s The monthly AI limit of $%2$s would stop the run before the end.', 'signal-and-noise-tools' ), $cost, number_format_i18n( $f['limit'], 2 ) )
		: $cost;
}

/** What the card is about, once. */
function sn_note_es_card_intro(): string {
	return __( 'The AI plugin translates each note, a first reading checks that it reads as written in Spanish, a second compares it with the English, and it is published. Search engines are told about it once you mark it as read, in the list of notes in Spanish.', 'signal-and-noise-tools' );
}

/** Core's list of the notes in Spanish. */
function sn_note_es_list_url(): string {
	return admin_url( 'edit.php?post_type=' . SN_NOTE_ES_TYPE );
}

/** Content > Notes in Spanish, classic. */
function sn_note_es_card(): void {
	$f = sn_note_es_facts();
	echo '<div class="sn-fieldset"><h2 class="sn-fieldset-h">' . esc_html__( 'Notes in Spanish', 'signal-and-noise-tools' ) . '</h2>';
	echo '<p class="sn-fieldset-intro">' . esc_html( sn_note_es_card_intro() ) . '</p>';
	echo '<p>' . esc_html( sn_note_es_status_line( $f ) ) . '</p><table class="widefat striped"><tbody>';
	foreach ( sn_note_es_card_rows( $f ) as $row ) {
		echo '<tr><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['value'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $f['failed'] ) {
		echo '<h3>' . esc_html__( 'Failed', 'signal-and-noise-tools' ) . '</h3><ul class="ul-disc">';
		foreach ( $f['failed'] as $one ) {
			echo '<li><a href="' . esc_url( admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ) . '">' . esc_html( $one['title'] ) . '</a>: ' . esc_html( $one['reason'] ) . ' (' . esc_html( wp_date( 'M j, H:i', $one['at'] ) ) . ')</li>';
		}
		echo '</ul>';
	}
	$cost    = sn_note_es_card_cost( $f );
	$buttons = sn_note_es_buttons( $f );
	if ( $cost && $buttons ) {
		echo '<p class="sn-field-helper">' . esc_html( $cost ) . '</p>';
	}
	foreach ( $buttons as $i => $b ) {
		echo '<form method="post" action="' . esc_url( sn_admin_post_url( $b[0] ) ) . '"><input type="hidden" name="action" value="sn_' . esc_attr( $b[0] ) . '" /><button type="submit" class="button' . ( 0 === $i ? ' button-primary' : '' ) . '">' . esc_html( $b[1] ) . '</button></form> ';
	}
	echo '<p><a href="' . esc_url( sn_note_es_list_url() ) . '">' . esc_html__( 'Open the list of notes in Spanish', 'signal-and-noise-tools' ) . '</a></p></div>';
}
add_action( 'sn_admin_note_es_tab', 'sn_note_es_card' );
