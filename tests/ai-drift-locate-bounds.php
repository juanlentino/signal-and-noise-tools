<?php
/**
 * The work snt_ai_drift_locate_in_raw() does is bounded, and what it finds is
 * the same: it compares the part of the snippet around the phrase, and a phrase
 * too common to place by its surroundings is not placed.
 *
 * Run: php tests/ai-drift-locate-bounds.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

require_once __DIR__ . '/../inc/ai-drift-phrase-suggest.php';

// Prose that never repeats itself, so each place in it is recognizable.
$prose = static function ( $from, $to ) {
	$out = array();
	for ( $i = $from; $i < $to; $i++ ) { $out[] = substr( strtr( md5( "w$i" ), '0123456789', 'ghijklmnop' ), 0, 3 + $i % 6 ); }
	return implode( ' ', $out );
};
$post = "<!-- wp:paragraph -->\n<p>" . $prose( 0, 90 ) . ' the ledger ' . $prose( 90, 180 ) . "</p>\n<!-- /wp:paragraph -->\n<p>"
	. $prose( 200, 290 ) . ' the ledger ' . $prose( 290, 380 ) . '</p><p>' . $prose( 400, 490 ) . ' the ledger ' . $prose( 490, 580 ) . '</p>';
$at = array( strpos( $post, 'the ledger' ) );
$at[] = strpos( $post, 'the ledger', $at[0] + 1 );
$at[] = strpos( $post, 'the ledger', $at[1] + 1 );

foreach ( array( 0 => array( 0, 180 ), 1 => array( 200, 380 ), 2 => array( 400, 580 ) ) as $n => $r ) {
	$mid  = $r[0] + 90;
	$near = $prose( $mid - 12, $mid ) . ' the ledger ' . $prose( $mid, $mid + 14 );
	$wide = $prose( $r[0], $mid ) . ' the ledger ' . $prose( $mid, $r[1] );
	ok( strlen( $near ) < 250 && $at[ $n ] === snt_ai_drift_locate_in_raw( $post, 'the ledger', $near ), "place $n: found from the sentence around it" );
	ok( strlen( $wide ) > SNT_AI_DRIFT_SNIPPET_MAX && $at[ $n ] === snt_ai_drift_locate_in_raw( $post, 'the ledger', $wide ), "place $n: found from a whole paragraph (" . strlen( $wide ) . ' bytes)' );
	ok( $at[ $n ] === snt_ai_drift_locate_in_raw( $post, 'the ledger', $prose( 2000, 2600 ) . ' ' . $wide . ' ' . $prose( 3000, 3600 ) ), "place $n: found when the paragraph sits in a much longer text" );
}

// Text far from the phrase is not compared: here it is the whole context of
// another place, and the few words beside the phrase decide.
$beside = $prose( 87, 90 ) . ' the ledger ' . $prose( 90, 94 );
ok( $at[0] === snt_ai_drift_locate_in_raw( $post, 'the ledger', $beside . ' ' . $prose( 4000, 4300 ) . ' ' . $prose( 275, 290 ) . ' ' . $prose( 290, 310 ) ), 'the words beside the phrase decide, not text a long way after it' );

// A window of the post is cut by bytes, so it can begin inside a character.
$quoted = $prose( 0, 60 ) . ' the ledger ' . $prose( 60, 120 ) . '. ';
$before = str_pad( '', 78, $prose( 700, 730 ) );
$second = strlen( $quoted ) + strlen( "\u{2019}" ) + strlen( $before );
$inside = $quoted . "\u{2019}" . $before . 'the ledger ' . $prose( 730, 760 );
ok( $second === strpos( $inside, 'the ledger', 400 ) && 1 !== preg_match( '//u', substr( $inside, $second - 80, 200 ) ), 'the fixture: the window of the second place begins inside a quotation mark' );
ok( $second === snt_ai_drift_locate_in_raw( $inside, 'the ledger', substr( $before, -40 ) . 'the ledger ' . $prose( 730, 740 ) ), 'and that place is compared like any other' );

$start = microtime( true );
$found = snt_ai_drift_locate_in_raw( str_repeat( $post, 12 ), 'the ledger', $near . str_repeat( ' ' . $prose( 5000, 6000 ), 90 ) );
$ms    = 1000 * ( microtime( true ) - $start );
ok( $at[2] === $found && $ms < 1000, sprintf( '36 places against a snippet of half a megabyte: the right one, in %d ms', $ms ) );

// A phrase in more places than its surroundings can tell apart.
$most = str_repeat( 'word, ', SNT_AI_DRIFT_OCCURRENCES_MAX );
ok( -1 < snt_ai_drift_locate_in_raw( $most, 'word', 'word, word' ), 'a phrase at the limit is still placed' );
ok( -1 === snt_ai_drift_locate_in_raw( $most . 'word', 'word', 'word, word' ), 'one more, and it is not placed: nothing is written on a guess' );
ok( 0 === snt_ai_drift_locate_in_raw( $most . 'word', 'word', '' ), 'with no snippet there is nothing to compare: the first place, as for any phrase' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
