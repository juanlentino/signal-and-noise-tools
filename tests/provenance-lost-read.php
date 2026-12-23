<?php
/**
 * A read the database does not answer says nothing. A signed record and its uid
 * stay as they are stored, and the next save goes on. A version that waits stays
 * when the unanswered question is whether the post is still signed.
 * Run: php tests/provenance-lost-read.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/provenance-world.php';
$n      = 0;
$stored = fn( $id, $key ) => $GLOBALS['w']['meta'][ $id ][ $key ] ?? null;
$mute   = function ( $of, $times = 1 ) { $GLOBALS['w']['mute'][ $of ] = $times; };
/** The question a save puts at this priority, before or after the record is made. */
$first  = function ( callable $f ) { $GLOBALS['w']['hooks']['wp_after_insert_post'][5] = array( array( $f, 1 ) ); };
$none   = function () { unset( $GLOBALS['w']['hooks']['wp_after_insert_post'][5] ); };
/** Another request asks, or runs the event: it has kept nothing of what this one read. */
$later  = function ( callable $f ) { $r = null; elsewhere( function () use ( $f, &$r ) { $r = $f(); } ); return $r; };

echo "The chain\n";
$id = save( ++$n, array( 'post_content' => 'first' ) ); event( $id ); sent();
$chain = $stored( $id, SN_PROV_CHAIN_META ); $uid = $stored( $id, SN_PROV_UID_META );
$first( function () use ( $mute ) { $mute( 'post_meta' ); } ); save( $id, array( 'post_content' => 'second' ) ); $none();
ok( 0 === $GLOBALS['w']['mute']['post_meta'] && $chain === $stored( $id, SN_PROV_CHAIN_META ) && $uid === $stored( $id, SN_PROV_UID_META ), 'one read is not answered while a save records: the chain and the uid stay as stored', versions( $id ) );
event( $id ); ok( '' === ( $s = sent() ), 'and nothing is sent for it', $s );
save( $id, array( 'post_content' => 'second' ) ); event( $id );
ok( 'v2:second' === ( $s = sent() ) && 'v1:confirmed v2:confirmed' === versions( $id ), 'the next save records the text as the next version', $s . ' ' . versions( $id ) );
$first( function () use ( $mute ) { $mute( 'post_meta', 9 ); } ); $id = save( ++$n, array( 'post_content' => 'first' ) ); $none(); $mute( 'post_meta', 0 );
ok( null === $stored( $id, SN_PROV_CHAIN_META ) && null === $stored( $id, SN_PROV_UID_META ), 'a new note, and no read is answered: nothing is recorded' );
save( $id, array() ); event( $id ); ok( 'v1:first' === ( $s = sent() ), 'the next save makes version 1', $s );
$mute( 'add' ); $id = save( ++$n, array( 'post_content' => 'first' ) );
ok( 0 === $GLOBALS['w']['mute']['add'] && null === $stored( $id, SN_PROV_CHAIN_META ), 'a new note whose uid cannot be stored: nothing is recorded' );
save( $id, array() ); event( $id ); ok( 'v1:first' === ( $s = sent() ), 'the next save makes version 1', $s );

echo "The uid\n";
$id = save( ++$n, array( 'post_content' => 'first' ) ); $uid = $stored( $id, SN_PROV_UID_META );
elsewhere( function () use ( $id, $uid, $mute, $stored ) {
	$mute( 'post_meta' ); $got = sn_prov_note_uid( $id );
	ok( $uid === $got && $uid === $stored( $id, SN_PROV_UID_META ), 'one read is not answered on a page view: the stored uid is the answer, and it stays', $got );
} );
elsewhere( function () use ( $id, $uid, $mute, $stored ) {
	$mute( 'post_meta', 3 ); $got = sn_prov_note_uid( $id ); $mute( 'post_meta', 0 );
	ok( '' === $got && $uid === $stored( $id, SN_PROV_UID_META ), 'no read is answered: no uid is given out, and the stored one stays', $got . ' ' . $stored( $id, SN_PROV_UID_META ) );
} );
save( ++$n, array( 'post_status' => 'draft' ) ); get_post_meta( $n, SN_PROV_UID_META, true ); // read before another request makes one.
elsewhere( function () use ( $n, &$other ) { $other = sn_prov_note_uid( $n ); $GLOBALS['w']['meta'][0] = array(); } );
ok( $other === sn_prov_note_uid( $n ) && $other === $stored( $n, SN_PROV_UID_META ), 'two requests make one at once: both have the one that is stored' ); unset( $GLOBALS['w']['meta'][0] );
save( ++$n, array( 'post_status' => 'draft' ) );
$GLOBALS['w']['making'] = function () use ( $n, &$other ) { elsewhere( function () use ( $n, &$other ) { $other = sn_prov_note_uid( $n ); } ); };
$got = sn_prov_note_uid( $n );
ok( null === $GLOBALS['w']['making'] && '' !== $other && $other === $got && $other === $stored( $n, SN_PROV_UID_META ), 'the other request stores one after this one has looked: both have it', "$other $got" );

echo "A version that waits\n";
foreach ( array( 'a page' => array( 'page', 'post_meta' ), 'a note' => array( 'post', 'terms' ) ) as $what => $c ) {
	$new = function () use ( &$n, $c ) { $GLOBALS['w']['cron'] = array(); update_post_meta( ++$n, SN_PROV_SIGN_META, '1' ); save( $n, array( 'post_type' => $c[0], 'post_content' => 'first' ) ); wp_cache_delete( $n, 'post_meta' ); return $n; };
	$id  = $new(); $first( function () use ( $mute, $c ) { $mute( $c[1], 2 ); } ); save( $id, array() ); $none();
	ok( 0 === $GLOBALS['w']['mute'][ $c[1] ] && 'v1:unanchored' === ( $v = $later( fn() => versions( $id ) ) ), "$what: whether it is signed is asked twice and not answered, so its version stays", $v );
	$later( fn() => event( $id ) ); ok( 'v1:first' === ( $s = sent() ), 'and its event sends it', $s );
	$id  = $new(); $first( function () use ( $mute, $c ) { $mute( $c[1], 2 ); $mute( 'posts' ); } ); save( $id, array() ); $none();
	ok( 0 === $GLOBALS['w']['mute']['posts'] && 'v1:unanchored' === ( $v = $later( fn() => versions( $id ) ) ), "$what: the post is not read in between either: its version stays", $v );
	$id = $new(); $first( function ( $id ) use ( $mute, $c ) { $mute( $c[1] ); sn_prov_subject_kind( get_post( $id ) ); asks( 'other' ); } ); save( $id, array( 'post_content' => 'second' ) ); $none();
	ok( 0 === $GLOBALS['w']['mute'][ $c[1] ] && 'v1:unanchored' === ( $v = $later( fn() => versions( $id ) ) ), "$what: the read failed earlier in the same save, and other reads were answered since: its version stays", $v );
	$later( fn() => event( $id ) ); ok( 'v1:second' === ( $s = sent() ), 'and holds the text of that save', $s );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
