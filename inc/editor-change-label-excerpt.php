<?php
/**
 * Signal & Noise Tools: what the change-label dialog shows of a long line (2026-12-17).
 *
 * The dialog lists the signed lines a held save removes and adds
 * (inc/editor-change-label.php). A line is a whole paragraph, and the dialog
 * shows at most 240 characters of it. Cutting from the start hid the change
 * itself whenever the edit sat later in the paragraph: both sides showed the
 * same opening. This file cuts around the change instead.
 *
 * A removed line is compared with the added line at the same position in the
 * lists. What the two share at the start and at the end is left out, apart
 * from some context, and each cut is marked with an ellipsis. A line that fits
 * is shown whole.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_CHANGE_LABEL_SHOWN   = 240; // characters shown of one line.
const SNT_CHANGE_LABEL_CONTEXT = 60;  // unchanged characters kept on each side of a change.

/**
 * One line cut for the dialog, around the change when $other is its counterpart.
 *
 * @param string $line
 * @param string $other The line on the other side, or '' when there is none.
 * @return string
 */
function snt_change_label_excerpt( $line, $other ) {
	$a = preg_split( '//u', (string) $line, -1, PREG_SPLIT_NO_EMPTY );
	$b = preg_split( '//u', (string) $other, -1, PREG_SPLIT_NO_EMPTY );
	if ( false === $a ) {
		return substr( (string) $line, 0, SNT_CHANGE_LABEL_SHOWN ); // not UTF-8: a plain cut.
	}
	$b = false === $b ? array() : $b; // a counterpart that is not UTF-8 is no counterpart.
	$len = count( $a );
	if ( $len <= SNT_CHANGE_LABEL_SHOWN ) {
		return (string) $line;
	}
	$start = 0;
	$end   = $len;
	if ( $b ) {
		$max = min( $len, count( $b ) );
		$pre = 0;
		while ( $pre < $max && $a[ $pre ] === $b[ $pre ] ) {
			++$pre;
		}
		$suf = 0;
		while ( $suf < $max - $pre && $a[ $len - 1 - $suf ] === $b[ count( $b ) - 1 - $suf ] ) {
			++$suf;
		}
		$start = max( 0, $pre - SNT_CHANGE_LABEL_CONTEXT );
		$end   = min( $len, $len - $suf + SNT_CHANGE_LABEL_CONTEXT );
	}
	$end = min( $end, $start + SNT_CHANGE_LABEL_SHOWN );
	return ( $start > 0 ? "\u{2026}" : '' ) . implode( '', array_slice( $a, $start, $end - $start ) ) . ( $end < $len ? "\u{2026}" : '' );
}

/**
 * The removed and the added lines as the dialog shows them.
 *
 * ponytail: lines are paired by position, which is right when one paragraph is
 * edited in place and merely unhelpful (a cut from the start) when a paragraph
 * is removed in one place and another added elsewhere. Pair by similarity if
 * that case turns out to matter.
 *
 * @param string[] $removed Every removed line, whole.
 * @param string[] $added   Every added line, whole.
 * @param int      $max     Lines shown per side.
 * @return array{0:string[],1:string[]}
 */
function snt_change_label_excerpts( array $removed, array $added, $max ) {
	$removed = array_slice( array_values( $removed ), 0, $max );
	$added   = array_slice( array_values( $added ), 0, $max );
	$out     = array( array(), array() );
	foreach ( $removed as $i => $line ) {
		$out[0][] = snt_change_label_excerpt( $line, $added[ $i ] ?? '' );
	}
	foreach ( $added as $i => $line ) {
		$out[1][] = snt_change_label_excerpt( $line, $removed[ $i ] ?? '' );
	}
	return $out;
}
