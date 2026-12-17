<?php
/**
 * What the change-label dialog shows of a long line (inc/editor-change-label-excerpt.php):
 * the part around the change, not the line's first 240 characters. Found on the
 * live site 2026-12-17: one word added at the end of a long paragraph showed
 * the same opening under Removed and under Added.
 *
 * Run: php tests/editor-change-label-excerpt.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }
$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}
require_once SNT_PATH . 'inc/editor-change-label-excerpt.php';

$long = str_repeat( 'Pull up the credits for a current release and count the names. ', 8 ) . 'Four fields is still the ordinary form.';
list( $rm, $ad ) = snt_change_label_excerpts( array( $long ), array( $long . ' Colour.' ), 12 );
ok( $rm[0] !== $ad[0], 'a word added at the end of a long line: the two sides no longer read the same' );
ok( false !== strpos( $ad[0], 'Colour.' ) && 0 === strpos( $ad[0], "\u{2026}" ), 'the added side shows the new word, after a mark that text was left out before it' );
ok( false !== strpos( $rm[0], 'ordinary form.' ) && false === strpos( $rm[0], 'Colour' ), 'the removed side shows the same place without it' );
ok( mb_strlen( $rm[0] ) <= 242 && mb_strlen( $ad[0] ) <= 242, 'each side stays within 240 characters plus its marks' );

$mid = str_repeat( 'alpha ', 60 ) . 'the OLD word here ' . str_repeat( 'omega ', 60 );
list( $rm, $ad ) = snt_change_label_excerpts( array( $mid ), array( str_replace( 'OLD', 'NEW', $mid ) ), 12 );
ok( false !== strpos( $rm[0], 'OLD' ) && false !== strpos( $ad[0], 'NEW' ) && "\u{2026}" === mb_substr( $rm[0], 0, 1 ) && "\u{2026}" === mb_substr( $rm[0], -1 ), 'a change in the middle is shown with text left out on both sides, and marked so' );
ok( mb_strlen( $rm[0] ) < 200, 'and only its surroundings are shown, not 240 characters of sameness' );

list( $rm, $ad ) = snt_change_label_excerpts( array( 'Second signed line.' ), array( 'Second edited line.' ), 12 );
ok( array( 'Second signed line.' ) === $rm && array( 'Second edited line.' ) === $ad, 'a line that fits is shown whole, unmarked' );

list( $rm, $ad ) = snt_change_label_excerpts( array(), array( str_repeat( 'word ', 80 ) ), 12 );
ok( array() === $rm && 241 === mb_strlen( $ad[0] ) && "\u{2026}" === mb_substr( $ad[0], -1 ), 'a long line with no counterpart is cut from its start, and now says it was cut' );

$acc = str_repeat( "canci\u{f3}n ", 50 ) . "ac\u{e1}";
list( $rm, $ad ) = snt_change_label_excerpts( array( $acc ), array( $acc . " tambi\u{e9}n" ), 12 );
ok( 1 === preg_match( '//u', $ad[0] ) && false !== strpos( $ad[0], "tambi\u{e9}n" ), 'accented text is cut between code points, never inside one' );

list( $rm, $ad ) = snt_change_label_excerpts( array( str_repeat( 'x', 300 ) ), array( str_repeat( 'x', 301 ) ), 12 );
ok( mb_strlen( $rm[0] ) > 50 && mb_strlen( $ad[0] ) > 50, 'one more of a repeated character: the shared start and the shared end are not counted twice' );
list( $rm, $ad ) = snt_change_label_excerpts( array( str_repeat( 'n', 100 ) . 'q' . str_repeat( 'n', 100 ) ), array( str_repeat( 'n', 100 ) . str_repeat( 'Z', 400 ) . str_repeat( 'n', 100 ) ), 12 );
ok( 242 === mb_strlen( $ad[0] ) && false !== strpos( $ad[0], 'ZZZ' ), 'a change longer than 240 characters is cut to 240, with a mark at each end' );
list( $rm, $ad ) = snt_change_label_excerpts( array( "bad \xff " . str_repeat( 'y', 300 ) ), array( str_repeat( "\u{e9}", 200 ) ), 12 );
ok( str_repeat( "\u{e9}", 200 ) === $ad[0], 'a line that fits is shown whole even when its counterpart is broken bytes' );

list( $rm, $ad ) = snt_change_label_excerpts( array_fill( 0, 20, 'x' ), array( "bad \xff\xfe bytes " . str_repeat( 'y', 300 ) ), 12 );
ok( 12 === count( $rm ) && 1 === count( $ad ) && strlen( $ad[0] ) <= 244, 'at most twelve lines a side, and broken bytes are cut plainly instead of failing' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
