<?php
/**
 * Signal & Noise Tools: the notes in Spanish, where a text of the English one
 * is in a Spanish one that was edited by hand.
 *
 * Block by block, never by guess: the Spanish has the blocks of the English as
 * it is now (a person changed both), or still those of the English it was made
 * from, and in both cases it may have key terms of its own. When neither fits,
 * or a text of each side is left with nobody to go with, there is no answer,
 * and nothing is written.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The one block a Spanish side may have more of than its English one: a word explained only to its readers. */
const SN_NOTE_ES_OWN = 'signal-noise/term';

/**
 * The top-level blocks of a body, each with the space after it.
 *
 * @param string $body Block markup.
 * @return array<int,array{html:string,name:string,values:array,marks:string[],rest:string[]}>|WP_Error rest: marks of its code and pictures.
 */
function sn_note_es_parts( string $body ) {
	$out  = array();
	$lead = ''; // The space before the first one, which is left when a block before it was cut out: it is no block.
	foreach ( parse_blocks( $body ) as $block ) {
		$html = $lead . serialize_block( $block );
		if ( null === $block['blockName'] && '' === trim( $html ) ) {
			$out ? $out[ count( $out ) - 1 ]['html'] .= $html : $lead = $html;
			continue;
		}
		$lead   = '';
		$values = sn_note_es_values( $html );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$marks = sn_note_es_marks( $html );
		$out[] = array( 'html' => $html, 'name' => (string) $block['blockName'], 'values' => $values, 'marks' => array_slice( $marks, 0, count( $values ) ), 'rest' => array_slice( $marks, count( $values ) ) );
	}
	return $out;
}

/** A block without its texts, as a mark: its type, its drawing or picture, its settings. */
function sn_note_es_frame( array $part ): string {
	return md5( sn_note_es_hash_of( array( '', '', '', '', (string) sn_note_es_put( $part['html'], array_fill( 0, count( $part['values'] ), 'x' ) ) ) ) ); // No error: its texts were read from it.
}

/** The first Spanish block each English one fits, in order: the same type with as many texts. Null when one has none. */
function sn_note_es_fit( array $en, array $es ): ?array {
	$out = array();
	$j   = 0;
	foreach ( $en as $part ) {
		while ( isset( $es[ $j ] ) && ( $es[ $j ]['name'] !== $part['name'] || count( $es[ $j ]['values'] ) !== count( $part['values'] ) ) ) {
			++$j;
		}
		if ( ! isset( $es[ $j ] ) ) {
			return null;
		}
		$out[] = $j++;
	}
	return $out;
}

/** What an English block and a Spanish one share that a translation keeps: how many figures and starts of words. 0 for two that do not fit. */
function sn_note_es_alike( array $en, ?array $es ): int {
	$roots = static function ( $value ) {
		preg_match_all( '~[a-z]{4,}|\d+~', strtolower( remove_accents( sn_note_es_plain( $value['text'] ) ) ), $m );
		return array_unique( array_map( static fn( $word ) => substr( $word, 0, 4 ), $m[0] ) );
	};
	return $es && sn_note_es_fit( array( $en ), array( $es ) ) ? array_sum( array_map( static fn( $a, $b ) => count( array_intersect( $roots( $a ), $roots( $b ) ) ), $en['values'], $es['values'] ) ) : 0;
}

/** Does a block whose English is the same say much more of what the Spanish one beside its own says? Then they were counted from the wrong place. */
function sn_note_es_is_shifted( array $en, array $es, array $of, array $made_of ): bool {
	foreach ( $en as $i => $part ) {
		$j = $of[ $i ];
		if ( null === $j || array_diff( $part['marks'], $made_of ) ) {
			continue;
		}
		$its    = sn_note_es_alike( $part, $es[ $j ] );
		$beside = max( sn_note_es_alike( $part, $es[ $j - 1 ] ?? null ), sn_note_es_alike( $part, $es[ $j + 1 ] ?? null ) );
		if ( $beside >= max( $its + 3, 2 * $its ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The Spanish block of each English one.
 *
 * @param array    $en      English blocks, from sn_note_es_parts().
 * @param array    $es      Spanish ones.
 * @param string[] $made_of Marks of the English that the Spanish says.
 * @param bool     $looked  A person saved the Spanish after this English could not be placed: its order is the English one's.
 * @param array    $words   Mark => English text, of now and of before, of those that are known.
 * @return array{of:array<int,?int>,own:int[],known:array<string,string[]>,run:array<int,string[]>,made:int[],grown:array<int,int>,gone:array<int,string[]>,fix?:int[],clear:bool,doubt:int[],unsure?:bool}|null of: null for a block with no Spanish one; own: the Spanish side's; known: mark => its Spanish texts; run: the marks of the block that each one was, [] when a person changed both; made: the Spanish block of each block of the English it was made from, [] when not known; grown: the Spanish one of a table or a list that grew or shrank; gone: Spanish block => the marks of its texts that left the English; fix: corrections that came; doubt: terms that changed beside one of its own, which may be the other one; unsure: one of its own may be the translation of a term that went.
 */
function sn_note_es_pairs( array $en, array $es, array $made_of, bool $looked = false, array $words = array() ): ?array {
	$size = static fn( $parts ) => array_sum( array_map( static fn( $p ) => count( $p['marks'] ) + count( $p['rest'] ), $parts ) );
	$more = $size( $es ) - count( $made_of );
	if ( ! $looked && $more < 0 && $size( $en ) < count( $made_of ) ) {
		return null; // Each side lost texts on its own, and nobody can tell if they are the same ones.
	}
	$fit = sn_note_es_fit( $en, $es );
	$own = null === $fit ? array() : array_diff( array_keys( $es ), $fit );
	$old = sn_note_es_pairs_before( $en, $es, $made_of, $more, $words );
	$now = null === $fit || array_filter( $own, static fn( $j ) => SN_NOTE_ES_OWN !== $es[ $j ]['name'] ) ? null : array( 'of' => $fit, 'own' => $own, 'known' => array(), 'run' => array(), 'made' => $old['made'] ?? array(), 'grown' => array(), 'gone' => array(), 'clear' => true );
	if ( $now && $old && $now['of'] === $old['of'] ) {
		$now = $old; // The same, and its marks say which terms are its own: any other that is left over is the translation of one that went.
	} elseif ( $size( array_intersect_key( $es, array_flip( $own ) ) ) > max( 0, $more ) ) { // One of those that seem its own may be such a translation.
		$now = $now && $looked ? array( 'unsure' => true ) + $now : null;
	}
	if ( $now && $old && ! $looked && $now['of'] !== $old['of'] ) { // Blocks were moved, or one left and another came. Both fit, and the texts whose English is the same tell which it is.
		$alike = array( 0, 0 );
		$came  = static fn( $i ) => in_array( $i, $old['fix'], true ) && ! sn_note_es_is_correction( sn_note_es_plain( $es[ $now['of'][ $i ] ]['values'][0]['text'] ?? '' ) ); // A correction that came is none of her texts, unless that one is a correction too.
		$other = array_filter( $en, static fn( $i ) => $now['of'][ $i ] !== $old['of'][ $i ] && ! $came( $i ), ARRAY_FILTER_USE_KEY );
		$same  = array_filter( $other, static fn( $part ) => ! array_diff( $part['marks'], $made_of ) ); // With none of those, the new ones tell.
		foreach ( $same ?: $other as $i => $part ) {
			$alike[0] += sn_note_es_alike( $part, $es[ $now['of'][ $i ] ] );
			$alike[1] += sn_note_es_alike( $part, $es[ $old['of'][ $i ] ?? -1 ] ?? null );
		}
		if ( $same && max( $alike ) < max( 3, 3 * min( $alike ) ) ) {
			return null;
		}
		$now = $alike[0] > max( 2, $alike[1] ) ? $now : $old;
	}
	$is = $now ?? $old ?? ( $looked ? sn_note_es_pairs_before( $en, $es, $made_of, $more, $words, true ) : null );
	if ( ! $is || ( ! ( $now && $looked ) && ( ! $is['clear'] || sn_note_es_is_shifted( $en, $es, $is['of'], $made_of ) ) ) ) {
		return null;
	}
	// Which terms are its own is sure when another block stands between them and the rest. It matters for one whose English changed or went.
	$beside = static fn( $j ) => (bool) array_filter( $is['own'], static fn( $k ) => array( SN_NOTE_ES_OWN ) === array_keys( array_column( array_slice( $es, min( $j, $k ), abs( $j - $k ) + 1 ), null, 'name' ) ) );
	$doubt  = array_keys( array_filter( $en, static fn( $part, $i ) => null !== $is['of'][ $i ] && array_diff( $part['marks'], $made_of ) && $beside( $is['of'][ $i ] ), ARRAY_FILTER_USE_BOTH ) );
	$gone   = array_filter( array_diff( array_keys( $es ), $is['own'], array_filter( $is['of'], 'is_int' ) ), $beside );
	return $gone || ( $doubt && ! $looked ) ? null : array( 'doubt' => $doubt ) + $is;
}

/** The same when the Spanish still has the blocks of the English it was made from: its texts and those marks go one to one. $more: how many texts it has beyond them. */
function sn_note_es_pairs_before( array $en, array $es, array $made_of, int $more, array $words, bool $looked = false ): ?array {
	$own  = $more > 0 ? sn_note_es_own_terms( $es, $made_of, array_map( static fn( $p ) => array( $p['name'], $p['marks'] ), $en ), $more )[1] : array();
	$left = array();
	$at   = 0;
	foreach ( array_diff_key( $es, array_flip( $own ) ) as $j => $part ) {
		$left[ $j ] = array_slice( $made_of, $at, count( $part['values'] ) );
		$at        += count( $left[ $j ] );
	}
	$terms = array_column( array_filter( $en, static fn( $p ) => SN_NOTE_ES_OWN === $p['name'] ), 'marks' );
	if ( array_sum( array_map( static fn( $j ) => count( $es[ $j ]['values'] ), $own ) ) !== $more || ( $own && ! $looked && array_filter( array_keys( $left ), static fn( $j ) => SN_NOTE_ES_OWN === $es[ $j ]['name'] && ! in_array( $left[ $j ], $terms, true ) ) ) ) {
		return null; // With terms of its own and one that English changed, only a person can tell which is which.
	}
	$made = $left;
	$of   = array();
	$last = -1;
	foreach ( $en as $i => $part ) {
		$ahead    = array_filter( $left, static fn( $j ) => $j > $last, ARRAY_FILTER_USE_KEY ); // Of two that say the same, the one that comes next.
		$j        = $part['marks'] ? array_search( $part['marks'], $ahead + $left, true ) : false;
		$of[ $i ] = false === $j || $es[ $j ]['name'] !== $part['name'] ? null : $j;
		$last     = $of[ $i ] ?? $last;
		$left     = array_diff_key( $left, null === $of[ $i ] ? array() : array( $of[ $i ] => 1 ) );
	}
	// Reworded where it stood: between the same two, as many are left on both sides or their words tell which is which, and each fits.
	$say = static fn( $marks ) => array_diff( $marks, array_keys( $words ) ) ? null : implode( ' ', array_map( static fn( $mark ) => sn_note_es_plain( $words[ $mark ] ), $marks ) );
	$was = array();
	$fix = array_filter( $en, static fn( $part, $i ) => null === $of[ $i ] && sn_note_es_is_correction( $say( $part['marks'] ) ), ARRAY_FILTER_USE_BOTH ); // A correction that came took no text's place, and may quote one.
	$fix = array_filter( $left, static fn( $marks ) => null === $say( $marks ) || sn_note_es_is_correction( $say( $marks ) ) ) ? array() : $fix;
	for ( $i = 0; $i < count( $en ); $i = $k + 1 ) {
		for ( $k = $i; $k < count( $en ) && null === $of[ $k ]; ) {
			++$k;
		}
		$gap = array_values( array_filter( array_keys( $left ), static fn( $j ) => $j > ( $of[ $i - 1 ] ?? -1 ) && $j < ( $of[ $k ] ?? PHP_INT_MAX ) ) );
		$at  = array_keys( array_diff_key( array_slice( $en, $i, $k - $i, true ), $fix ) );
		$new = array_map( static fn( $n ) => $en[ $n ], $at );
		$is  = count( $gap ) === count( $new ) ? array_keys( $gap ) : sn_note_es_reworded( array_map( $say, array_column( $new, 'marks' ) ), array_map( static fn( $j ) => $say( $left[ $j ] ), $gap ) );
		if ( null !== sn_note_es_fit( array_values( array_intersect_key( $new, $is ) ), array_map( static fn( $g ) => $es[ $gap[ $g ] ], array_values( $is ) ) ) ) {
			foreach ( $is as $n => $g ) {
				$of[ $at[ $n ] ]  = $gap[ $g ];
				$was[ $at[ $n ] ] = $left[ $gap[ $g ] ];
			}
		}
	}
	// A text of each side with nobody to go with may be the same one, split, joined, moved or in another block: not clear, but when their words say that one went and another came. A table or a list that only grew or shrank is.
	$left  = array_filter( array_diff_key( $left, array_flip( array_filter( $of, 'is_int' ) ) ) );
	$known = array();
	foreach ( array( $left, $made ) as $blocks ) { // First those of the blocks that no English one took.
		foreach ( $blocks as $j => $marks ) {
			foreach ( $marks as $v => $mark ) {
				$known[ $mark ][] = $es[ $j ]['values'][ $v ]['text'];
			}
		}
	}
	$grown = array();
	$new   = array_filter( array_diff_key( $en, $fix ), static fn( $part, $i ) => null === $of[ $i ] && $part['marks'], ARRAY_FILTER_USE_BOTH );
	foreach ( $new as $i => $part ) {
		foreach ( $left as $j => $marks ) {
			if ( $es[ $j ]['name'] === $part['name'] && ( ! array_diff( $marks, $part['marks'] ) || ! array_diff( $part['marks'], $marks ) ) ) {
				$grown[ $i ] = $j;
				unset( $new[ $i ], $left[ $j ] );
				break;
			}
		}
	}
	// Nor is it clear when a piece of one that changed is in another one now: a half would be translated anew beside the Spanish that has it.
	$had  = array_map( $say, $was + array_map( static fn( $j ) => $made[ $j ], $grown ) );
	$now  = array_map( static fn( $part ) => $say( $part['marks'] ), array_intersect_key( $en, $had + $new ) );
	$had += array_combine( array_map( static fn( $j ) => -1 - $j, array_keys( $left ) ), array_map( $say, $left ) );
	$same = array_filter( $new, static fn( $part ) => array_filter( $left, static fn( $marks ) => ! sn_note_es_is_apart( $say( $part['marks'] ), $say( $marks ) ) ) );
	$rest = static fn( $had, $now ) => array_filter( $had, static fn( $mark, $v ) => count( array_keys( array_slice( $had, 0, $v + 1 ), $mark, true ) ) > count( array_keys( $now, $mark, true ) ), ARRAY_FILTER_USE_BOTH ); // Of two that say the same, the second one goes.
	$gone = array_filter( $left + array_map( static fn( $i ) => $rest( $made[ $grown[ $i ] ], $en[ $i ]['marks'] ), array_flip( $grown ) ) );
	return array( 'of' => $of, 'own' => $own, 'known' => $known, 'run' => array_map( static fn( $j ) => $made[ $j ], array_filter( $of, 'is_int' ) ), 'made' => array_keys( $made ), 'grown' => $grown, 'gone' => $gone, 'fix' => array_keys( $fix ), 'clear' => ! $same && ! sn_note_es_has_moved( $had, $now ) );
}
