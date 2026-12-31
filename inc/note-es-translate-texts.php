<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the values of a note through the
 * request (note-es-translate-call.php): numbered, checked one by one, and a few
 * of them asked a second time.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_CHUNK   = 12000; // Characters in one request. The answer to it fits SN_NOTE_ES_CEILING with room to think.
const SN_NOTE_ES_RETRIES = 8;     // Values of one note asked again alone; more than that is an answer out of shape.

/** The mark of a text that has a length of its own (SN_NOTE_ES_LENGTHS), as an attribute; '' for any other. */
function sn_note_es_label( array $value, string $attribute ): string {
	$is = array( 'seo_title' => 'search title', 'description' => 'search description' )[ $value['is'] ?? '' ] ?? '';
	return '' === $is ? '' : " $attribute=\"$is\"";
}

/** One value as the numbered paragraph that is sent. */
function sn_note_es_paragraph( array $value, int $n ) {
	return '<p data-n="' . $n . '"' . sn_note_es_label( $value, 'data-is' ) . '>' . $value['text'] . '</p>';
}

/** Numbered paragraphs, in as few requests as they fit; a value is never cut. */
function sn_note_es_chunks( array $values ) {
	$chunks = array( array() );
	$size   = 0;
	foreach ( array_values( $values ) as $i => $v ) {
		$p     = sn_note_es_paragraph( $v, $i + 1 );
		$size += strlen( $p ) + 1;
		if ( $size > SN_NOTE_ES_CHUNK && end( $chunks ) ) {
			$chunks[] = array();
			$size     = strlen( $p ) + 1;
		}
		$chunks[ count( $chunks ) - 1 ][ $i + 1 ] = $p;
	}
	return array_filter( $chunks );
}

/** One value asked alone: its Spanish text, the provider's error, or 'sn_note_es_value' when it does not pass the check. */
function sn_note_es_alone( array $value, int $n ) {
	$answer = sn_note_es_ask( sn_note_es_paragraph( $value, $n ) );
	return is_wp_error( $answer ) ? $answer : sn_note_es_accept( $value['text'], sn_note_es_numbered( $answer )[ $n ] ?? '', $value['kind'] );
}

/**
 * Values in Spanish, each in the place of its original.
 *
 * @param array<int,array{text:string,kind:string}> $values From sn_note_es_values().
 * @return string[]|WP_Error
 */
function sn_note_es_texts( array $values ) {
	$out  = array();
	$left = SN_NOTE_ES_RETRIES;
	foreach ( sn_note_es_chunks( $values ) as $chunk ) {
		$answer = sn_note_es_ask( implode( "\n", $chunk ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$found = sn_note_es_numbered( $answer );
		$again = array();
		foreach ( array_keys( $chunk ) as $n ) {
			$one = sn_note_es_accept( $values[ $n - 1 ]['text'], $found[ $n ] ?? '', $values[ $n - 1 ]['kind'] );
			if ( is_wp_error( $one ) ) {
				$again[] = $n;
			} else {
				$out[ $n - 1 ] = $one;
			}
		}
		$left -= count( $again );
		if ( $left < 0 || ( count( $chunk ) > 1 && count( $again ) === count( $chunk ) ) ) {
			/* translators: 1: number of texts that failed, 2: number of texts sent. */
			return new WP_Error( 'sn_note_es_shape', sprintf( __( 'The answer came back cut or out of shape: %1$d of %2$d texts did not pass the check.', 'signal-and-noise-tools' ), count( $again ), count( $chunk ) ) );
		}
		foreach ( $again as $n ) {
			$one = sn_note_es_alone( $values[ $n - 1 ], $n );
			if ( is_wp_error( $one ) ) {
				/* translators: 1: why, 2: the start of the English text. */
				return 'sn_note_es_value' !== $one->get_error_code() ? $one : new WP_Error( 'sn_note_es_shape', sprintf( __( 'A text did not pass the check twice (%1$s): %2$s', 'signal-and-noise-tools' ), $one->get_error_message(), mb_substr( sn_note_es_plain( $values[ $n - 1 ]['text'] ), 0, 80 ) ) );
			}
			$out[ $n - 1 ] = $one;
		}
	}
	ksort( $out );
	if ( sn_note_es_still_english( $values, $out ) ) {
		return new WP_Error( 'sn_note_es_english', __( 'The answer came back in English.', 'signal-and-noise-tools' ) );
	}
	// A long text that came back as it was sent is asked once more. The same again may be right: a list of names.
	foreach ( array_slice( sn_note_es_unchanged( $values, $out ), 0, $left ) as $i ) {
		$one = sn_note_es_alone( $values[ $i ], $i + 1 );
		if ( is_wp_error( $one ) && 'sn_note_es_value' !== $one->get_error_code() ) {
			return $one;
		}
		$out[ $i ] = is_wp_error( $one ) ? $out[ $i ] : $one;
	}
	return $out;
}
