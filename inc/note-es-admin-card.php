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
		array( 'label' => __( 'Out of date', 'signal-and-noise-tools' ), 'value' => number_format_i18n( $f['stale'] ) ),
		array( 'label' => __( 'With a text to look at', 'signal-and-noise-tools' ), 'value' => number_format_i18n( $f['look'] ) ),
		array( 'label' => __( 'Failed', 'signal-and-noise-tools' ), 'value' => number_format_i18n( count( $f['failed'] ) ) ),
		array( 'label' => __( 'Spent this month', 'signal-and-noise-tools' ), 'value' => '$' . number_format_i18n( $f['spend'], 2 ) ),
	);
}

/** The notes and Pages with a text to look at: { id, title } of each Spanish one. */
function sn_note_es_card_look( array $f ): array {
	return array_merge( $f['look_at'] ?? array(), $f['pages']['look_at'] ?? array() );
}

/** What a Start would cost, called what it is; '' with nothing to take. */
function sn_note_es_card_cost( array $f ): string {
	if ( ! sn_note_es_sum( $f, 'pending' ) ) {
		return '';
	}
	$sum  = sn_note_es_sum( $f, 'estimate' );
	$cost = $sum > 0
		/* translators: %s: US dollars. */
		? sprintf( __( 'The translation would cost about $%s. This is an estimate from the length of the texts.', 'signal-and-noise-tools' ), number_format_i18n( $sum, $sum < 1 ? 2 : 0 ) )
		: __( 'The model in use has no price here, so there is no estimate of the cost.', 'signal-and-noise-tools' );
	return sn_note_es_limit_stops_it( $f )
		/* translators: 1: the sentence about the cost, 2: US dollars. */
		? sprintf( __( '%1$s The monthly AI limit of $%2$s would stop the run before the end.', 'signal-and-noise-tools' ), $cost, number_format_i18n( $f['limit'], 2 ) )
		: $cost;
}

/** What the card is about, once. */
function sn_note_es_card_intro(): string {
	return __( 'The AI plugin translates each note, a first reading checks that it reads as written in Spanish, a second compares it with the English, and it is published. Search engines are told about it then, unless its English one is unlisted. When the English changes, only what changed is checked in one you edited.', 'signal-and-noise-tools' );
}

/** What the part about the Pages says, once. */
function sn_note_es_card_pages_intro(): string {
	return __( 'Each page is translated after its English one changes; in one you edited, only what changed is checked. Search engines are told about it when it is published, unless its English one is unlisted.', 'signal-and-noise-tools' );
}

/** Core's list of the notes in Spanish. */
function sn_note_es_list_url(): string {
	return admin_url( 'edit.php?post_type=' . SN_NOTE_ES_TYPE );
}

/** The Pages, each with its address and where it stands. */
function sn_note_es_card_pages( array $rows ): void {
	if ( ! $rows ) {
		return;
	}
	echo '<h3>' . esc_html__( 'Pages in Spanish', 'signal-and-noise-tools' ) . '</h3><p class="sn-field-helper">' . esc_html( sn_note_es_card_pages_intro() ) . '</p><table class="widefat striped"><thead><tr>';
	foreach ( array( __( 'Page', 'signal-and-noise-tools' ), __( 'Spanish page', 'signal-and-noise-tools' ), __( 'State', 'signal-and-noise-tools' ) ) as $label ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$link = '' === $row['url'] ? esc_html__( 'None', 'signal-and-noise-tools' ) : '<a href="' . esc_url( $row['url'] ) . '">' . esc_html( (string) wp_parse_url( $row['url'], PHP_URL_PATH ) ) . '</a>';
		echo '<tr><th scope="row">' . esc_html( $row['title'] ) . '</th><td>' . $link . '</td><td>' . esc_html( $row['state'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped above.
	}
	echo '</tbody></table><p><a href="' . esc_url( sn_note_es_pages_url() ) . '">' . esc_html__( 'Open the list of translated pages', 'signal-and-noise-tools' ) . '</a></p>';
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
	sn_note_es_card_pages( $f['pages']['rows'] ?? array() );
	$look = sn_note_es_card_look( $f );
	if ( $look ) {
		echo '<h3>' . esc_html__( 'With a text to look at', 'signal-and-noise-tools' ) . '</h3><ul class="ul-disc">';
		foreach ( $look as $one ) {
			echo '<li><a href="' . esc_url( admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ) . '">' . esc_html( $one['title'] ) . '</a></li>';
		}
		echo '</ul>';
	}
	$failed = array_merge( $f['failed'], $f['pages']['failed'] ?? array(), $f['texts']['failed'] ?? array(), $f['moves'] ?? array() );
	if ( $failed ) {
		echo '<h3>' . esc_html__( 'Failed', 'signal-and-noise-tools' ) . '</h3><ul class="ul-disc">';
		foreach ( $failed as $one ) {
			$name = $one['id'] ? '<a href="' . esc_url( admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ) . '">' . esc_html( $one['title'] ) . '</a>' : esc_html( $one['title'] ); // A sentence has no editor of its own.
			$when = $one['at'] ? ' (' . wp_date( 'M j, H:i', $one['at'] ) . ')' : '';
			echo '<li>' . $name . ': ' . esc_html( $one['reason'] . $when ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $name is escaped above.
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
