<?php
/**
 * Signal & Noise Tools: style marks for the change-label dialog (2026-12-17).
 *
 * When an editor save is held (inc/editor-change-label.php), the lines it adds
 * are read for the house style: em dashes and the other tells a regex can see,
 * the banned phrases, and spellings that are not American. The dialog lists what was found.
 *
 * Advisory only. A mark never holds, refuses or changes a save; it is there so
 * a rewrite, by hand or by a tool, is read before it is published.
 *
 * Two of the three readers already exist and are reused as they are: the
 * anti-tell pass's counter (inc/jev-tells.php, sn_jev_tells_deterministic) and
 * the banned-phrase lexicon (inc/sn-validate-checks.php). Spelling is read
 * against a word list built from the spelling dictionaries themselves: every
 * word the British or Canadian dictionary accepts and the American one does
 * not, less the words it rates as equal American variants (data/spelling/). A quoted British source is marked too; the author is
 * the judge.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marked by the owner's word (2026-12-17) though a dictionary passes them: two the
 * American dictionary accepts outright, then four families it rates as equal variants.
 */
const SNT_CHANGE_LABEL_NOT_AMERICAN_EXTRA = array(
	'whilst', 'amongst',
	'cancelled', 'cancelling', 'catalogue', 'catalogued', 'catalogues', 'cataloguing',
	'sombre', 'sombrely', 'sombreness', 'ageing', 'ageings',
);

/**
 * The words another English dictionary accepts and the American one does not
 * (data/spelling/not-american.txt, built from the Aspell dictionaries: see the
 * README beside it), as a lookup. Read once per request, and only when a save
 * is held.
 *
 * @return array<string,bool>
 */
function snt_change_label_not_american_words() {
	static $words = null;
	if ( null === $words ) {
		$file  = SNT_PATH . 'data/spelling/not-american.txt';
		$list  = is_readable( $file ) ? file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array();
		$words = array_fill_keys( array_merge( (array) $list, SNT_CHANGE_LABEL_NOT_AMERICAN_EXTRA ), true );
	}
	return $words;
}

/**
 * The words in the lines whose spelling is not American: how many, and each
 * distinct word once, as first written, in the order found.
 *
 * @param string[] $lines
 * @return array{0:int,1:string}
 */
function snt_change_label_not_american_hits( array $lines ) {
	$known = snt_change_label_not_american_words();
	$count = 0;
	$seen  = array();
	foreach ( $lines as $line ) {
		if ( ! preg_match_all( '/\p{L}{4,}/u', (string) $line, $m ) ) { // whole words, so "organisé" is not read as "organis".
			continue;
		}
		foreach ( $m[0] as $word ) {
			$key = strtolower( $word );
			if ( isset( $known[ $key ] ) ) {
				++$count;
				$seen[ $key ] = $seen[ $key ] ?? $word;
			}
		}
	}
	return array( $count, implode( ', ', $seen ) );
}

/**
 * Every match of a pattern across the lines: how many, and each distinct word
 * once, as first written, in the order found.
 *
 * @param string   $pattern
 * @param string[] $lines
 * @return array{0:int,1:string}
 */
function snt_change_label_word_hits( $pattern, array $lines ) {
	$count = 0;
	$seen  = array();
	foreach ( $lines as $line ) {
		if ( preg_match_all( $pattern, (string) $line, $m ) ) {
			foreach ( $m[0] as $word ) {
				++$count;
				$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = $word;
				}
			}
		}
	}
	return array( $count, implode( ', ', $seen ) );
}

/**
 * The style marks for the lines a save adds.
 *
 * @param string[] $added Every added signed line, uncut.
 * @return array<int,array{mark:string,label:string,count:int,detail:string}>
 */
function snt_change_label_style_marks( array $added ) {
	try {
		return snt_change_label_style_read( $added );
	} catch ( \Throwable $e ) {
		return array(); // advice must never cost the hold that carries it.
	}
}

/** The reading behind snt_change_label_style_marks(). */
function snt_change_label_style_read( array $added ) {
	$added = array_values( array_filter( array_map( 'strval', $added ), 'strlen' ) );
	if ( ! $added ) {
		return array();
	}
	$marks  = array();
	$labels = array(
		'em_dash'        => __( 'Em dash', 'signal-and-noise-tools' ),
		'quietly'        => __( '"Quietly"', 'signal-and-noise-tools' ),
		'not_just'       => __( '"Not just X but Y"', 'signal-and-noise-tools' ),
		'hedge_cluster'  => __( 'Hedge cluster', 'signal-and-noise-tools' ),
		'uniform_rhythm' => __( 'Three sentences of the same length in a row', 'signal-and-noise-tools' ),
	);
	foreach ( function_exists( 'sn_jev_tells_deterministic' ) ? sn_jev_tells_deterministic( $added ) : array() as $row ) {
		if ( isset( $labels[ $row['tell'] ] ) ) {
			$marks[] = array( 'mark' => $row['tell'], 'label' => $labels[ $row['tell'] ], 'count' => (int) $row['count'], 'detail' => '' );
		}
	}

	list( $n, $words ) = snt_change_label_not_american_hits( $added );
	if ( $n > 0 ) {
		$marks[] = array( 'mark' => 'not_american', 'label' => __( 'Spelling that is not American', 'signal-and-noise-tools' ), 'count' => $n, 'detail' => $words );
	}

	// "not just" is the tells counter's to report, with its "but"; never twice.
	$phrases = defined( 'SNT_SN_VALIDATE_BANNED_PHRASES' ) ? array_diff( SNT_SN_VALIDATE_BANNED_PHRASES, array( 'not just' ) ) : array();
	if ( $phrases ) {
		$pattern = '/\b(?:' . implode( '|', array_map( static function ( $p ) { return preg_quote( $p, '/' ); }, $phrases ) ) . ')\b/iu';
		list( $n, $words ) = snt_change_label_word_hits( $pattern, str_replace( "\u{2019}", "'", $added ) ); // the lexicon is typed with straight apostrophes.
		if ( $n > 0 ) {
			$marks[] = array( 'mark' => 'banned_phrase', 'label' => __( 'Banned phrase', 'signal-and-noise-tools' ), 'count' => $n, 'detail' => $words );
		}
	}
	return $marks;
}
