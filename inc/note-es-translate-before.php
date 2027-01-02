<?php
/**
 * Signal & Noise Tools: the notes in Spanish, what a changed English text said
 * before. The check of an edited one reads it beside the new one, so a word
 * that English took out is seen as well as one that it put in.
 *
 * Only marks of the earlier texts are kept with the Spanish. The words come
 * from the revisions of WordPress, and only those that were sent when the
 * Spanish was made: the marks say which. With no revision, there are none.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words of the texts that are gone from the English body.
 *
 * @param int      $en_id   English note or Page.
 * @param string[] $made_of Marks of the English that the Spanish says.
 * @param string[] $now     Marks of the English of now.
 * @return array<string,string> Mark => text.
 */
function sn_note_es_gone_words( int $en_id, array $made_of, array $now ): array {
	$gone = array_diff( $made_of, $now );
	$out  = array();
	foreach ( $gone ? wp_get_post_revisions( $en_id, array( 'posts_per_page' => 30 ) ) : array() as $revision ) { // Newest first.
		$values = sn_note_es_values( (string) $revision->post_content );
		foreach ( is_wp_error( $values ) ? array() : $values as $value ) {
			$mark = sn_note_es_mark( sn_note_es_plain( $value['text'] ) );
			if ( in_array( $mark, $gone, true ) ) {
				$out += array( $mark => $value['text'] );
			}
		}
		if ( ! array_diff( $gone, array_keys( $out ) ) ) {
			break;
		}
	}
	return $out;
}

/**
 * Which of them each new text took the place of: between two texts that did not
 * change, as many went as came. With another count, none from here: a block that
 * sn_note_es_reworded() placed brings its own (sn_note_es_pairs()). One whose
 * words are not known keeps its place, so no other is taken for it.
 *
 * @param string[]             $now     Marks of the English texts of now, in reading order.
 * @param string[]             $made_of Those of before.
 * @param array<string,string> $words   Mark => text, of those that are known.
 * @return array<int,string> Position in $now => the text before.
 */
function sn_note_es_was( array $now, array $made_of, array $words ): array {
	$old = array_values( $made_of );
	while ( $old && ! isset( $words[ end( $old ) ] ) && ! in_array( end( $old ), $now, true ) ) {
		array_pop( $old ); // Code and pictures stand last, and are no texts.
	}
	$words = array_filter( $words, static fn( $mark ) => count( array_keys( $old, $mark, true ) ) > count( array_keys( $now, $mark, true ) ), ARRAY_FILTER_USE_KEY ); // One that is there as often as before did not change: it only moved.
	$out   = array();
	$new   = array();
	$at    = 0;
	foreach ( array_merge( array_values( $now ), array( null ) ) as $i => $mark ) {
		$here = null === $mark ? count( $old ) : array_search( $mark, array_slice( $old, $at, null, true ), true );
		if ( false === $here ) {
			$new[] = $i;
			continue;
		}
		$went = array_slice( $old, $at, $here - $at );
		if ( count( $went ) === count( $new ) ) {
			foreach ( $new as $k => $n ) {
				$out[ $n ] = $words[ $went[ $k ] ] ?? '';
			}
		}
		$new = array();
		$at  = $here + 1;
	}
	return array_filter( $out );
}

/**
 * Which earlier text each new one is, where more came than went or the other
 * way. Two are the same one reworded when they have at least half of their
 * letters in common, in order, and neither has that with another one here.
 * All of that in reading order, or none: the caller then takes them as new.
 *
 * @param string[]           $new Texts of now, without tags.
 * @param array<int,?string> $old Those of before. null: its words are not known.
 * @return array<int,int> Position in $new => position in $old.
 */
function sn_note_es_reworded( array $new, array $old ): array {
	$is    = array();
	$found = 0;
	foreach ( in_array( null, $old, true ) ? array() : $new as $i => $text ) {
		foreach ( $old as $j => $was ) {
			similar_text( $text, $was, $share );
			if ( $share >= 50 ) {
				$is[ $i ] = $j;
				++$found;
			}
		}
	}
	$order = array_unique( $is );
	sort( $order );
	return count( $is ) === $found && array_values( $is ) === $order ? $is : array();
}

/**
 * Is one text mostly in another, as each half of a paragraph is in the whole
 * one? Two in three of its pairs of neighboring words are there. On the notes
 * of the site a half of seven words or more is over that with a word changed
 * too, and no correction is, whether it quotes the text it corrects or not.
 */
function sn_note_es_is_part( string $text, string $of ): bool {
	$of    = sn_note_es_runs( $of, PHP_INT_MAX )[0] ?? '';
	$pairs = sn_note_es_runs( $text, 2 );
	return $pairs && 3 * count( array_filter( $pairs, static fn( $pair ) => str_contains( $of, $pair ) ) ) >= 2 * count( $pairs );
}

/** Every run of so many neighboring words of a text, or all of it when it has fewer. */
function sn_note_es_runs( string $text, int $size ): array {
	$words = preg_split( '~[^\p{L}\p{N}]+~u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
	return $words ? array_map( static fn( $i ) => ' ' . implode( ' ', array_slice( $words, $i, $size ) ) . ' ', range( 0, max( 0, count( $words ) - $size ) ) ) : array();
}

/**
 * Are these two other texts, and not one reworded? They have no four
 * neighboring words in common, and eight words or more each: fewer cannot tell.
 * On the notes of the site 98 in 100 pairs of paragraphs are so, and no half of
 * one with the whole. null: its words are not known.
 */
function sn_note_es_is_apart( ?string $one, ?string $two ): bool {
	$runs = array_map( static fn( $text ) => sn_note_es_runs( (string) $text, 4 ), array( $one, $two ) );
	return min( array_map( 'count', $runs ) ) >= 5 && ! array_intersect( ...$runs );
}

/** Is it one of the site's corrections, which begin with the word and the date, in either language? */
function sn_note_es_is_correction( ?string $text ): bool {
	return 1 === preg_match( '~^(Correction, \p{L}+ \d{1,2}, \d{4}|Corrección, \d{1,2} de \p{L}+ de \d{4})\b~u', (string) $text );
}

/**
 * Did a piece of one text go to another, as when one is split or two are
 * joined, or a sentence of six words or more moves? Then it is in the other one
 * now, was not there before, and is gone from where it was.
 *
 * @param array<int,?string> $had Texts of before, by place; one that has no place now by a number below zero. null: its words are not known.
 * @param array<int,?string> $now Texts of now, by place.
 */
function sn_note_es_has_moved( array $had, array $now ): bool {
	foreach ( array_filter( $now, 'is_string' ) as $i => $is ) {
		foreach ( array_diff_key( array_filter( $had, 'is_string' ), array( $i => 1 ) ) as $k => $was ) {
			$long = array_filter( preg_split( '~(?<=[.?!])[”"’)]*\s+~u', $was ), static fn( $sentence ) => count( sn_note_es_runs( $sentence, 1 ) ) > 5 );
			foreach ( array_merge( array( array( $is, $was ), array( $was, $is ) ), array_map( static fn( $sentence ) => array( $sentence, $is ), $long ) ) as list( $piece, $whole ) ) {
				if ( sn_note_es_is_part( $piece, $whole ) && ! sn_note_es_is_part( $piece, $now[ $k ] ?? '' ) && ! sn_note_es_is_part( $piece, $had[ $i ] ?? '' ) ) {
					return true;
				}
			}
		}
	}
	return false;
}

/**
 * Which terms are the Spanish side's own when it has $more texts than the marks
 * it was made from: without them, as many of its blocks as can be are beside an
 * English one that is as it was.
 *
 * @param array    $es      Spanish blocks, from sn_note_es_parts().
 * @param string[] $made_of Marks of the English that the Spanish says.
 * @param array    $now     Name and marks of each English block of now.
 * @param int      $more    How many texts are its own.
 * @param int      $j       The block to go on from.
 * @param int      $at      The mark to go on from.
 * @param array    $seen    What is known from there, so each place is asked once.
 * @return array{0:int,1:int[]} How many are, and the places of its own; of two that say as much, the first.
 */
function sn_note_es_own_terms( array $es, array $made_of, array $now, int $more, int $j = 0, int $at = 0, array &$seen = array() ): array {
	if ( ! isset( $es[ $j ] ) ) {
		return array( 0 === $more ? 0 : -count( $es ) - 1, array() );
	}
	if ( isset( $seen[ $j ][ $more ] ) ) {
		return $seen[ $j ][ $more ];
	}
	$size = count( $es[ $j ]['values'] );
	list( $many, $own ) = sn_note_es_own_terms( $es, $made_of, $now, $more, $j + 1, $at + $size, $seen );
	$many += (int) in_array( array( $es[ $j ]['name'], array_slice( $made_of, $at, $size ) ), $now, true );
	if ( $more > 0 && SN_NOTE_ES_OWN === $es[ $j ]['name'] ) {
		$its = sn_note_es_own_terms( $es, $made_of, $now, $more - $size, $j + 1, $at, $seen );
		if ( $its[0] >= $many ) {
			list( $many, $own ) = array( $its[0], array_merge( array( $j ), $its[1] ) );
		}
	}
	$seen[ $j ][ $more ] = array( $many, $own );
	return $seen[ $j ][ $more ];
}
