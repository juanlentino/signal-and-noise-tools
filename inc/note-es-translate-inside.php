<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the texts inside one block: a
 * table, a list, a section, a drawing.
 *
 * Each text of now is compared with the one that stood in its place when the
 * Spanish was made, and not with the whole note: a figure can change into one
 * that another row has. Where texts changed places, the Spanish ones go along.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where each text of a block stood before: one that is there once in both, its
 * place then; the one that follows it, the next; the rest, their own place, or
 * one with the same words that nobody took. One that changed has the place it
 * stands at, or one that is left.
 *
 * @param string[] $now Marks of the texts of the English block.
 * @param string[] $had Those of the block that it was, as many.
 * @return int[] Place of now => place of before.
 */
function sn_note_es_from( array $now, array $had ): array {
	$from = array();
	$take = static function ( $v, $u ) use ( $now, $had, &$from ) {
		if ( ! isset( $from[ $v ] ) && $now[ $v ] === ( $had[ $u ] ?? null ) && ! in_array( $u, $from, true ) ) {
			$from[ $v ] = $u;
		}
	};
	$once = static fn( $marks ) => array_keys( array_count_values( $marks ), 1, true );
	foreach ( array_intersect( $once( $now ), $once( $had ) ) as $mark ) {
		$take( array_search( $mark, $now, true ), array_search( $mark, $had, true ) );
	}
	foreach ( array_keys( $now ) as $v ) {
		$take( $v, ( $from[ $v - 1 ] ?? -2 ) + 1 );
		$take( $v, $v );
	}
	foreach ( array_keys( $now ) as $v ) {
		foreach ( array_keys( $had ) as $u ) {
			$take( $v, $u );
		}
	}
	foreach ( array_keys( array_diff_key( $now, $from ) ) as $v ) { // It changed.
		$free       = array_diff( array_keys( $had ), $from );
		$from[ $v ] = current( array_intersect( array( ( $from[ $v - 1 ] ?? -2 ) + 1, $v ), $free ) ?: $free );
	}
	return $from;
}

/**
 * The Spanish text of each English one of a block, and whether that is known.
 *
 * A person may have put hers in the new order already. What a translation keeps
 * tells, as it does for whole blocks: figures and the starts of words. When it
 * does not, the moved ones are asked about.
 *
 * @param array    $en     English block, from sn_note_es_parts().
 * @param array    $es     Its Spanish one.
 * @param string[] $had    Marks of the English block that the Spanish says.
 * @param bool     $stays  Hers is set in another way, so its texts stay where they are.
 * @param bool     $looked As in sn_note_es_pairs().
 * @return array<int,array{0:int,1:int,2:bool}> By place: where its Spanish one is, where its English stood, and whether its words are those of then.
 */
function sn_note_es_inside( array $en, array $es, array $had, bool $stays, bool $looked ): array {
	$from  = sn_note_es_from( $en['marks'], $had );
	$moved = array_filter( $from, static fn( $u, $v ) => $u !== $v && $en['marks'][ $v ] === $had[ $u ], ARRAY_FILTER_USE_BOTH );
	$some  = static fn( $part, $at ) => array( 'name' => $part['name'], 'values' => array_map( static fn( $k ) => $part['values'][ $k ], array_values( $at ) ) );
	$goes  = sn_note_es_alike( $some( $en, array_keys( $moved ) ), $some( $es, $moved ) );
	$rests = sn_note_es_alike( $some( $en, array_keys( $moved ) ), $some( $es, array_keys( $moved ) ) );
	$clear = $stays || max( $goes, $rests ) >= max( 3, 3 * min( $goes, $rests ) );
	$own   = $stays || ( $clear ? $rests > $goes : $looked );
	$out   = array();
	foreach ( $from as $v => $u ) {
		$out[ $v ] = array( $own ? $v : $u, $u, $en['marks'][ $v ] === $had[ $u ] && ( $clear || ! isset( $moved[ $v ] ) ) );
	}
	return $out;
}

/**
 * The Spanish texts whose English left, each to be read beside that English
 * before it goes: a person may have put hers in another order. Of both, the
 * words: a link is no difference here, and an address may be one of a draft.
 *
 * @param array $gone  Spanish block => the marks of its texts that left.
 * @param array $es    Spanish blocks.
 * @param array $words Mark => English text, of now and of before.
 * @return ?array By place, for sn_note_es_answers(); sure: it shares more figures and starts of words with that English than any other block does. Null when it is not known what one of them said.
 */
function sn_note_es_gone( array $gone, array $es, array $words ): ?array {
	$ask = array();
	foreach ( $gone as $j => $marks ) {
		if ( array_diff( $marks, array_keys( $words ) ) ) {
			return null;
		}
		$then  = array( 'values' => array_map( static fn( $mark ) => array( 'text' => $words[ $mark ] ), $marks ) ) + $es[ $j ];
		$alike = array_map( static fn( $part ) => sn_note_es_alike( $then, array( 'values' => array_intersect_key( $part['values'], $marks ) ) + $part ), $es );
		foreach ( $marks as $v => $mark ) {
			$value           = $es[ $j ]['values'][ $v ];
			$ask[ "-$j-$v" ] = array( 'en' => array( 'text' => esc_html( sn_note_es_plain( $words[ $mark ] ) ) ) + $value, 'es' => esc_html( sn_note_es_plain( $value['text'] ) ), 'hers' => $value['text'], 'sure' => $alike[ $j ] > max( array( 0, ...array_diff_key( $alike, array( $j => 1 ) ) ) ), 'was' => '', 'had' => '', 'said' => false, 'gone' => $mark . sn_note_es_tags_mark( $words[ $mark ] ) );
		}
	}
	return $ask;
}
