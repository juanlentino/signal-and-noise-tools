<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the question about the texts that
 * changed in English when a person had edited the Spanish: does it still say it?
 *
 * The answer names the first fact that differs before it says that one does, so
 * a text that is only worded another way stays as its author wrote it. Every
 * text gets an answer of its own. One without any is no "yes": nothing is
 * stored, and the queue asks again.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The model of this check, whatever the other features use: it was tried on the
 * edited texts of the site, and it is the one that left them all alone and
 * missed no change. An id the provider does not have falls back as for any call.
 */
const SN_NOTE_ES_STILL_MODEL = 'claude-opus-5-6';

/** Its name in the month's spend. */
const SN_NOTE_ES_STILL = 'note_es_still';

add_filter( 'snt_ai_model_preference', 'sn_note_es_still_model', 20, 4 ); // After the owner's choice for all of them, at 10.

/** @param string $model Model so far. */
function sn_note_es_still_model( $model, $prompt = '', $system = '', $feature = '' ) {
	return SN_NOTE_ES_STILL === $feature ? SN_NOTE_ES_STILL_MODEL : $model;
}

/** The shape of the answer. `differs` stands before `is`: the fact is looked for first, and the word follows from it. */
const SN_NOTE_ES_STILL_SCHEMA = array(
	'type'                 => 'object',
	'properties'           => array(
		'items' => array(
			'type'  => 'array',
			'items' => array(
				'type'                 => 'object',
				'properties'           => array(
					'n'       => array( 'type' => 'integer' ),
					'differs' => array( 'type' => 'string' ),
					'is'      => array( 'type' => 'string', 'enum' => array( 'same', 'changed', 'other' ) ),
					'text'    => array( 'type' => 'string' ),
				),
				'required'             => array( 'n', 'differs', 'is', 'text' ),
				'additionalProperties' => false,
			),
		),
	),
	'required'             => array( 'items' ),
	'additionalProperties' => false,
);

/**
 * Nobody can tell which Spanish text is the one of an English one.
 *
 * @param string $block From sn_note_es_in_the_way().
 */
function sn_note_es_no_pair( string $block = '' ): WP_Error {
	$why = __( 'The English has other paragraphs now, and it is not clear which Spanish ones they are, so the Spanish stays as it is.', 'signal-and-noise-tools' ) . ' ';
	return new WP_Error(
		'sn_note_es_place',
		$why . ( '' === $block
			? __( 'Give it the same paragraphs, in the same order, and save it. If it has them already, just save it.', 'signal-and-noise-tools' )
			/* translators: %s: the type of a block and its first text. */
			: sprintf( __( 'The English has no block like this Spanish one. Take its text out of it, or take it away, and save the Spanish: %s', 'signal-and-noise-tools' ), $block ) )
	);
}

/**
 * The Spanish block that keeps the two from fitting: the English has none like
 * it, though its texts are there as they were, or the Spanish has more texts.
 * As its type and its first text, or '' for none.
 */
function sn_note_es_in_the_way( array $en, array $es, array $made_of ): string {
	$now  = array_merge( ...array_column( $en, 'marks' ) );
	$more = array_sum( array_map( static fn( $p ) => count( $p['marks'] ) + count( $p['rest'] ), $es ) ) > count( $made_of );
	foreach ( $es as $part ) {
		$marks   = array_slice( $made_of, 0, count( $part['values'] ) );
		$made_of = array_slice( $made_of, count( $marks ) );
		if ( $marks && SN_NOTE_ES_OWN !== $part['name'] && ( $more || ! array_diff( $marks, $now ) ) && ! array_filter( $en, static fn( $p ) => sn_note_es_fit( array( $p ), array( $part ) ) ) ) {
			return sprintf( '(%s) %s', preg_replace( '~^.*/~', '', $part['name'] ), sn_note_es_plain( $part['values'][0]['text'] ) );
		}
	}
	return '';
}

/**
 * What the check says of each text that has a Spanish one.
 *
 * @param array<string,array{en:array,es:string,was?:string}> $ask By place; `was` is the English before, when it is known.
 * @return array<string,array{is:string,text:string}>|WP_Error By place, every one of them.
 */
function sn_note_es_verdicts( array $ask ) {
	$keys  = array_keys( $ask );
	$items = array();
	foreach ( $keys as $i => $key ) {
		$was     = esc_html( sn_note_es_plain( $ask[ $key ]['was'] ?? '' ) ); // Its words: an address that is gone from the page stays here.
		$items[] = '<item n="' . ( $i + 1 ) . '"' . sn_note_es_label( $ask[ $key ]['en'], 'is' ) . '>' . ( '' === $was ? '' : "<was>$was</was>" ) . '<en>' . $ask[ $key ]['en']['text'] . '</en><es>' . $ask[ $key ]['es'] . '</es></item>';
	}
	$out  = array();
	$told = array();
	foreach ( $items ? sn_note_es_review_parts( $items ) : array() as $part ) {
		$answer = snt_ai_generate_with_constraints( implode( "\n", $part ), sn_note_es_still_says(), 4096, SN_NOTE_ES_STILL, '', '', 'sn_note_es_reading_options', SN_NOTE_ES_STILL_SCHEMA );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$found = snt_ai_parse_verdict_json( $answer );
		foreach ( is_array( $found['items'] ?? null ) ? $found['items'] : array() as $one ) {
			$i = is_array( $one ) ? (int) ( $one['n'] ?? 0 ) - 1 : -1;
			if ( isset( $part[ $i ] ) && in_array( $i, $told, true ) ) {
				unset( $out[ $keys[ $i ] ] ); // Told twice: no answer, as in sn_note_es_numbered().
			} elseif ( isset( $part[ $i ] ) && in_array( $one['is'] ?? '', array( 'same', 'changed', 'other' ), true ) ) {
				$fact = is_string( $one['differs'] ?? null ) ? trim( $one['differs'] ) : '';
				$is   = 'changed' === $one['is'] && '' === $fact ? 'same' : $one['is']; // No fact named: only another wording.
				$told[] = $i;
				$out   += array( $keys[ $i ] => array( 'is' => $is, 'text' => is_string( $one['text'] ?? null ) ? $one['text'] : '' ) );
			}
		}
	}
	return count( $out ) === count( $ask ) ? $out : new WP_Error( 'sn_note_es_silent', __( 'The check did not answer about every text that changed, so nothing was written.', 'signal-and-noise-tools' ) );
}

/**
 * The Spanish of each text whose English changed.
 *
 * One whose words did not change is not asked about: the new link or mark goes
 * in the place of the one before. A text that says the same stays as it is,
 * with the links and the emphasis that a person gave it. One with such tags of
 * its own, or with no place for a new one, is never translated over: a person
 * looks at it.
 *
 * @param array $ask    Place => { en, es, sure, had, said, turned }: es null with none yet; sure false when its English may be the same as before; had from sn_note_es_tags_mark() for the English before, null when not known; said when its words are those of before; turned when only the place of its links or marks is another; gone when en is an English text that left.
 * @param array $look   Out: what a person should look at, by place, { n, reason, had? }: had for one that does not follow a link or a mark of its English.
 * @param bool  $looked A person saved the Spanish since, so each text of the body is in its place.
 * @return array<string,string>|WP_Error
 */
function sn_note_es_answers( array $ask, array &$look, bool $looked = false ) {
	$has = array_filter( $ask, static fn( $a ) => null !== $a['es'] );
	$off = $has === $ask ? null : sn_note_es_off(); // Before the check is paid for.
	if ( $off ) {
		return $off;
	}
	$out  = array();
	/* translators: %s: the Spanish text. */
	$link = __( 'The English has another link or mark here, and it is not certain where it goes in the Spanish: %s', 'signal-and-noise-tools' );
	$keep = static function ( $key, $why ) use ( $ask, $link, &$look, &$out ) { // It may be how the person wanted it: said, not written.
		$out[ $key ]  = $ask[ $key ]['es'];
		$look[ $key ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( $why, sn_note_es_plain( $out[ $key ] ) ) ) + ( $link === $why && empty( $ask[ $key ]['turned'] ) ? array( 'had' => $ask[ $key ]['had'] ) : array() );
	};
	$hers = static fn( $is ) => sn_note_es_tags_mark( $is['es'] ) === sn_note_es_tags_mark( $is['en']['text'] ) ? $is['es'] : sn_note_es_retag( $is['es'], $is['en'], $is['had'] ); // It may have the new link already.
	foreach ( $has as $key => $is ) {
		$text = empty( $is['said'] ) || ! $is['sure'] || ! empty( $is['turned'] ) ? null : $hers( $is );
		if ( null !== $text ) {
			$out[ $key ] = $text;
		} elseif ( ! empty( $is['said'] ) ) {
			$keep( $key, $link );
		}
	}
	$says = sn_note_es_verdicts( array_diff_key( $has, $out ) );
	if ( is_wp_error( $says ) ) {
		return $says;
	}
	foreach ( $says as $key => $one ) {
		$is    = $ask[ $key ];
		if ( isset( $is['gone'] ) ) { // Its English left. It goes too, when it is the one that says it.
			if ( 'same' !== $one['is'] && ! ( $looked && 'changed' === $one['is'] ) ) {
				/* translators: %s: the Spanish text. */
				return new WP_Error( 'sn_note_es_place', sprintf( __( 'A text left the English, and the Spanish one in its place does not seem to say the same, so nothing was written. Take the one that has no English now out of the Spanish, and save it. This one stands there: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $is['es'] ) ) );
			}
			$out[ $key ] = '';
			continue;
		}
		$body  = str_contains( $key, '.' ); // A title or a summary has one place, so one about something else is translated anew.
		$tags  = sn_note_es_tags_mark( $is['en']['text'] );
		$moved = $tags !== ( $is['had'] ?? $tags ); // A link of the English is another one now.
		$text  = 'changed' === $one['is'] ? sn_note_es_accept( $is['en']['text'], $one['text'], $is['en']['kind'] ) : new WP_Error();
		if ( 'changed' === $one['is'] && is_wp_error( $text ) ) { // With the new link in the place of the one before; or with the tags, or as short, as the person had it.
			$text = $moved ? sn_note_es_retag( $one['text'], $is['en'], $is['had'] ) ?? $text : sn_note_es_accept( $is['es'], $one['text'], $is['en']['kind'] );
		}
		if ( 'other' === $one['is'] && $body && ! $looked ) {
			/* translators: %s: the Spanish text. */
			return new WP_Error( 'sn_note_es_place', sprintf( __( 'This Spanish text seems to be about something else than the English one in its place, so nothing was written. Put it in order, or leave it if it is right, and save the Spanish: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $is['es'] ) ) );
		}
		$same = 'same' !== $one['is'] ? null : ( $moved ? $hers( $is ) : $is['es'] );
		if ( null !== $same ) {
			$out[ $key ] = $same;
		} elseif ( $is['sure'] && ! is_wp_error( $text ) ) {
			$out[ $key ] = $text;
			$tags        = static fn( $html ) => array_count_values( sn_note_es_tags( $html ) ?? array() );
			if ( array_filter( $tags( $is['es'] ), static fn( $n, $tag ) => $n > max( $tags( $text )[ $tag ] ?? 0, $tags( $is['was'] ?? '' )[ $tag ] ?? 0 ), ARRAY_FILTER_USE_BOTH ) && sn_note_es_tags_mark( $is['es'] ) !== $is['had'] ) {
				/* translators: %s: the Spanish text. */
				$look[ $key ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( __( 'This text was corrected, and a link or an emphasis that only the Spanish had is not in it now: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $text ) ) );
			}
		} elseif ( 'same' === $one['is'] ) {
			$keep( $key, $link );
		} elseif ( ! $is['sure'] || ( $body && ( $moved || 'other' === $one['is'] || sn_note_es_tags_mark( $is['es'] ) !== $tags ) ) ) {
			/* translators: %s: the Spanish text. */
			$keep( $key, __( 'It may no longer say what the English says: %s', 'signal-and-noise-tools' ) );
		}
	}
	foreach ( array_intersect_key( $out, $says ) as $key => $text ) { // What its links were before is not known, so one that stays may be one that left.
		if ( str_contains( $key, '.' ) && empty( $look[ $key ] ) && null === ( $ask[ $key ]['had'] ?? null ) && sn_note_es_tags_mark( $text ) !== sn_note_es_tags_mark( $ask[ $key ]['en']['text'] ) ) {
			$look[ $key ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( $link, sn_note_es_plain( $text ) ) );
		}
	}
	$new = array_diff_key( $ask, $out ); // With no Spanish yet, or with an answer that did not pass: translated, as a whole note is, and the second kind is listed.
	if ( ! $new ) {
		return $out;
	}
	$values = array_column( $new, 'en' );
	$texts  = sn_note_es_texts( $values );
	$texts  = is_wp_error( $texts ) ? $texts : sn_note_es_review( $values, $texts );
	$texts  = is_wp_error( $texts ) ? $texts : array_combine( array_keys( $new ), $texts['texts'] );
	foreach ( is_wp_error( $texts ) ? array() : array_intersect_key( $texts, $has ) as $key => $text ) { // It had words of a person.
		/* translators: %s: the Spanish text. */
		$look[ $key ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( __( 'The English of this text changed, and no correction of the Spanish could be used, so it was translated again: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $text ) ) );
	}
	return is_wp_error( $texts ) ? $texts : $out + $texts;
}
