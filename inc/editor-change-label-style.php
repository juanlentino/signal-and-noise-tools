<?php
/**
 * Signal & Noise Tools: style marks for the change-label dialog (2026-12-17).
 *
 * When an editor save is held (inc/editor-change-label.php), the lines it adds
 * are read for the house style: em dashes and the other tells a regex can see,
 * the banned phrases, and British spellings. The dialog lists what was found.
 *
 * Advisory only. A mark never holds, refuses or changes a save; it is there so
 * a rewrite, by hand or by a tool, is read before it is published.
 *
 * Two of the three readers already exist and are reused as they are: the
 * anti-tell pass's counter (inc/jev-tells.php, sn_jev_tells_deterministic) and
 * the banned-phrase lexicon (inc/sn-validate-checks.php). The British spelling
 * list is new and deliberately short: whole words only, so "our", "hour" and
 * "analysis" are never marked. A quoted British source is marked too; the
 * author is the judge.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** British spellings with an American form, as one case-insensitive pattern of whole words. */
const SNT_CHANGE_LABEL_BRITISH = '/\b(?:'
	. '(?:colour|favour|behaviour|honour|labour|neighbour|flavour|humour|rumour|harbour|endeavour|vigour|rigour|odour|armour)\w*'
	. '|(?:organis|realis|recognis|apologis|criticis|emphasis|summaris|prioritis|optimis|minimis|maximis|standardis|normalis|categoris|characteris|specialis|generalis|utilis|authoris|customis|capitalis|centralis|finalis|memoris|modernis|visualis)(?:e|es|ed|ing|ation|ations)'
	. '|analys(?:e|es|ed|ing)'
	. '|(?:centre|theatre|metre|litre|fibre|defence|offence|licence|programme|cheque|tyre|artefact)s?|centred|calibre|sombre|pretence'
	. '|(?:travell|cancell|modell|labell|signall|fuell|levell|counsell)(?:ed|ing|er|ers|or|ors)'
	. '|marvellous|jewellery|whilst|amongst|aluminium|ageing|judgement|acknowledgement|fulfil|fulfilment|enrol|enrolment|skilful|wilful|learnt|maths|manoeuvr\w+|sceptic\w*'
	. ')\b/iu';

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

	list( $n, $words ) = snt_change_label_word_hits( SNT_CHANGE_LABEL_BRITISH, $added );
	if ( $n > 0 ) {
		$marks[] = array( 'mark' => 'british_spelling', 'label' => __( 'British spelling', 'signal-and-noise-tools' ), 'count' => $n, 'detail' => $words );
	}

	// "not just" is the tells counter's to report, with its "but"; never twice.
	$phrases = defined( 'SNT_SN_VALIDATE_BANNED_PHRASES' ) ? array_diff( SNT_SN_VALIDATE_BANNED_PHRASES, array( 'not just' ) ) : array();
	if ( $phrases ) {
		$pattern = '/\b(?:' . implode( '|', array_map( static function ( $p ) { return preg_quote( $p, '/' ); }, $phrases ) ) . ')\b/iu';
		list( $n, $words ) = snt_change_label_word_hits( $pattern, $added );
		if ( $n > 0 ) {
			$marks[] = array( 'mark' => 'banned_phrase', 'label' => __( 'Banned phrase', 'signal-and-noise-tools' ), 'count' => $n, 'detail' => $words );
		}
	}
	return $marks;
}
