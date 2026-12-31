<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the two readings after the
 * translation.
 *
 * The first reads the Spanish alone, so that nothing of the English order
 * passes for natural. The second puts every text beside its English one, for
 * what it says. Both answer only with corrections (note-es-translate-voice.php),
 * and each goes through the same check as the translation did. Without both
 * answers nothing is stored. A correction that does not pass, and a long text
 * that is still as in the original, are listed for the box in the editor.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The shape of the answer. */
const SN_NOTE_ES_REVIEW_SCHEMA = array(
	'type'                 => 'object',
	'properties'           => array(
		'corrections' => array(
			'type'  => 'array',
			'items' => array(
				'type'                 => 'object',
				'properties'           => array(
					'n'      => array( 'type' => 'integer' ),
					'reason' => array( 'type' => 'string' ),
					'text'   => array( 'type' => 'string' ),
				),
				'required'             => array( 'n', 'reason', 'text' ),
				'additionalProperties' => false,
			),
		),
	),
	'required'             => array( 'corrections' ),
	'additionalProperties' => false,
);

/** The request options of the readings: those of the other features, with more room to think. */
function sn_note_es_reading_options( $models ) {
	$more = static fn() => 'medium';
	add_filter( 'snt_insights_anthropic_effort', $more, 100 );
	try {
		$options = snt_insights_budget_options( $models );
	} finally {
		remove_filter( 'snt_insights_anthropic_effort', $more, 100 );
	}
	return $options ? array( 'max_tokens' => SN_NOTE_ES_CEILING ) + $options : $options;
}

/**
 * The texts after both readings.
 *
 * @param array    $values English values.
 * @param string[] $texts  Spanish ones, in the same order.
 * @return array{texts:string[],applied:int,unapplied:array}|WP_Error
 */
function sn_note_es_review( array $values, array $texts ) {
	$out = array( 'texts' => $texts, 'unapplied' => array() );
	foreach ( array( 'sn_note_es_reads_well', 'sn_note_es_says_the_same' ) as $reading ) {
		$out = sn_note_es_read( $values, $out, $reading );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
	}
	$out['applied'] = count( array_diff_assoc( $out['texts'], $texts ) );
	foreach ( sn_note_es_unchanged( $values, $out['texts'] ) as $i ) { // Names, or a text left in English: a person can tell.
		/* translators: %s: the start of the text. */
		$out['unapplied'][] = array( 'n' => $i + 1, 'reason' => sprintf( __( 'The same as in the original: %s', 'signal-and-noise-tools' ), mb_substr( sn_note_es_plain( $values[ $i ]['text'] ), 0, 80 ) ) );
	}
	return $out;
}

/**
 * One reading: its corrections in the texts.
 *
 * @param array    $values  English values.
 * @param array    $out     The texts so far, and what was not applied.
 * @param callable $reading Its instruction, by name.
 * @return array|WP_Error
 */
function sn_note_es_read( array $values, array $out, $reading ) {
	$items = array();
	foreach ( $out['texts'] as $i => $text ) {
		$both    = 'sn_note_es_reads_well' === $reading ? $text : '<en>' . $values[ $i ]['text'] . '</en><es>' . $text . '</es>';
		$items[] = '<item n="' . ( $i + 1 ) . '"' . sn_note_es_label( $values[ $i ], 'is' ) . '>' . $both . '</item>';
	}
	foreach ( sn_note_es_review_parts( $items ) as $part ) {
		$answer = snt_ai_generate_with_constraints( implode( "\n", $part ), $reading(), 4096, 'note_es_check', '', '', 'sn_note_es_reading_options', SN_NOTE_ES_REVIEW_SCHEMA );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$found = snt_ai_parse_verdict_json( $answer );
		if ( ! is_array( $found ) || ! is_array( $found['corrections'] ?? null ) ) {
			return new WP_Error( 'sn_note_es_review', __( 'A reading after the translation gave no answer that can be used, so nothing was published.', 'signal-and-noise-tools' ) );
		}
		foreach ( $found['corrections'] as $c ) {
			$i   = is_array( $c ) ? (int) ( $c['n'] ?? 0 ) - 1 : -1;
			$new = isset( $part[ $i ] ) && is_string( $c['text'] ?? null ) ? sn_note_es_accept( $values[ $i ]['text'], $c['text'], $values[ $i ]['kind'] ) : new WP_Error( 'sn_note_es_value', '' );
			if ( is_wp_error( $new ) ) {
				$out['unapplied'][] = array( 'n' => $i + 1, 'reason' => sanitize_text_field( is_array( $c ) && is_string( $c['reason'] ?? null ) ? $c['reason'] : '' ) );
			} else {
				$out['texts'][ $i ] = $new;
			}
		}
	}
	return $out;
}

/** Items in as few requests as they fit, each at its place in the note: twice a translation's size, for the reading that gets both texts. */
function sn_note_es_review_parts( array $items ) {
	$parts = array( array() );
	$size  = 0;
	foreach ( $items as $i => $item ) {
		$size += strlen( $item );
		if ( $size > 2 * SN_NOTE_ES_CHUNK && end( $parts ) ) {
			$parts[] = array();
			$size    = strlen( $item );
		}
		$parts[ count( $parts ) - 1 ][ $i ] = $item;
	}
	return $parts;
}
