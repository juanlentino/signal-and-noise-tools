<?php
/**
 * The forms spam rules on very long values: a field is read to its end, an
 * entry title up to SNT_FS_TITLE_MAX characters, and the time grows in
 * proportion to the length of the text. The regex JIT is off here, so what is
 * timed is the patterns, the same on every server.
 */

ini_set( 'pcre.jit', '0' ); // Before the first pattern of this process is compiled.
define( 'ABSPATH', __DIR__ . '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $h, $v ) { return $v; }
require __DIR__ . '/../inc/forms-spam.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
/** Seconds a call takes. */
function seconds( callable $call ) { $start = hrtime( true ); $call(); return ( hrtime( true ) - $start ) / 1e9; }

const BUDGET = 1.0; // Seconds. Each case below stays far under it.
$schema  = array( 'fields' => array( array( 'id' => 'name', 'type' => 'name', 'label' => 'Your name' ), array( 'id' => 'message', 'type' => 'textarea', 'label' => 'Message' ) ) );
$signals = static function ( array $values ) use ( $schema ) { return snt_fs_signals( $values, $schema ); };
$reason  = static function ( array $values ) use ( $signals ) { return snt_fs_reason( $signals( $values ) ); };

echo "Forms spam rules, long values\n\n";

echo "Group: a long value is read to its end\n";
$pitch = 'Best quality seo backlinks';
$whole = str_repeat( 'é', 20000 );
ok( array( 'message' => $whole, 'name.first' => $whole, 'name.last' => 'Ruiz' ) === snt_fs_flatten( array( 'message' => " $whole\n", 'name' => array( 'first' => $whole, 'last' => 'Ruiz' ) ) ), 'a field and a sub-field are read whole, without the space around them' );
ok( 'snt:pitch' === $reason( array( 'message' => $pitch ) ), 'a pitch in a short message is caught' );
foreach ( array( 20000, 1000000 ) as $length ) {
	$real = str_repeat( 'A real sentence. ', intdiv( $length, 17 ) );
	ok( 'snt:pitch' === $reason( array( 'message' => $real . $pitch ) ), sprintf( 'the same pitch after %s characters of real text is caught', number_format( $length ) ) );
	ok( '' === $reason( array( 'message' => $real ) ), 'and that text alone is clean' );
}
ok( 'snt:link_in_name' === $reason( array( 'name' => str_repeat( 'a', 300 ) . '.com/' ) ) && 'snt:bot_name' === $reason( array( 'name' => str_repeat( 'A', 300 ) . str_repeat( '7', 300 ) . 'NEHT' ) ), 'a long link and a long bot name are caught' );
ok( '' === $reason( array( 'name' => 'NEHT475080NEHT' ) ) && '' === $reason( array( 'name' => 'NATREG47NEHT' ) ) && '' === $reason( array( 'name' => 'NATREG475NE' ) ), 'four capitals, two digits or two closing capitals are not a bot name' );
ok( 'v***@example.com' === snt_fs_mask_hint( 'visitor@example.com' . str_repeat( ' x', 40000 ) ), 'the masked hint of a long title names its email' );

echo "\nGroup: the time grows with the length\n";
foreach ( array( // About 200,000 characters each.
	'capitals'               => str_repeat( 'A', 200000 ),
	'capitals, then digits'  => str_repeat( 'A', 100000 ) . str_repeat( '7', 100000 ),
	'letters and hyphens'    => str_repeat( 'a-', 100000 ),
	'one capitalized word'   => 'A' . str_repeat( 'a', 79999 ) . str_repeat( 'Aa', 60000 ),
	'at signs'               => str_repeat( '@a', 100000 ),
	'the word backlink'      => str_repeat( 'backlink ', 22222 ),
) as $what => $value ) {
	$verdict = '';
	$took    = seconds( static function () use ( $reason, $value, $pitch, &$verdict ) { $verdict = $reason( array( 'name' => $value, 'message' => "$value $pitch" ) ); } );
	ok( 'snt:pitch' === $verdict && $took < BUDGET, "a name of $what, and a message of the same with a pitch at its end" . ( $took < BUDGET ? '' : sprintf( ' (%.1f s)', $took ) ) );
}
foreach ( array( 'letters and a dot' => str_repeat( 'a', 300000 ) . '.', 'letters, an at sign and dots' => str_repeat( 'a', 20000 ) . '@' . str_repeat( '.', 20000 ) ) as $what => $title ) {
	$took = seconds( static function () use ( $title ) { snt_fs_mask_hint( $title ); } );
	ok( $took < BUDGET, "a title of $what" . ( $took < BUDGET ? '' : sprintf( ' (%.1f s)', $took ) ) );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
