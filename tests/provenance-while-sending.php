<?php
/**
 * A send takes seconds, and another request may save the post meanwhile. What
 * goes to the ledger is asked of the database at that moment, and no version
 * the other request recorded is lost.
 * Run: php tests/provenance-while-sending.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/provenance-world.php';
$n = 0;
/** Version 1 is signed and waits for Bitcoin; version 2 waits for its event. */
$two = function () use ( &$n ) {
	$GLOBALS['w']['ots'] = 'pending';
	$id = save( ++$n, array( 'post_content' => 'first' ) ); event( $id ); sent();
	$GLOBALS['w']['ots'] = 'confirmed';
	return save( $id, array( 'post_content' => 'second' ) );
};

echo "While the ledger is asked about version 1\n";
foreach ( array( 'a draft' => array( 'post_status' => 'draft' ), 'a password' => array( 'post_password' => 'x' ) ) as $how => $f ) {
	$id = $two(); $GLOBALS['w']['during'] = fn() => save( $id, $f ); event( $id );
	ok( '' === ( $s = sent() ) && str_ends_with( versions( $id ), 'v2:unanchored' ), "$how: version 2 is not sent", $s . ' ' . versions( $id ) );
}
$id = $two(); $GLOBALS['w']['during'] = fn() => save( $id, array( 'post_content' => 'third' ) ); event( $id ); sent();
ok( 'v1:confirmed v2:confirmed v3:unanchored' === versions( $id ), 'a new text: its version is kept', versions( $id ) ); event( $id );
ok( 'v3:third' === ( $s = sent() ), 'and goes with its own event', $s );

echo "While version 1 is sent again\n";
$GLOBALS['w']['code'] = 502; $id = save( ++$n, array( 'post_content' => 'first' ) ); event( $id ); $GLOBALS['w']['code'] = 202;
save( $id, array( 'post_content' => 'second' ) ); sent();
$GLOBALS['w']['during'] = function () use ( $id ) { save( $id, array( 'post_status' => 'draft' ) ); save( $id, array( 'post_content' => 'third' ) ); save( $id, array( 'post_status' => 'publish' ) ); };
event( $id );
ok( 'v1:first' === ( $s = sent() ), 'withdrawn, edited, public again: the version it replaced is not sent', $s ); event( $id );
ok( 'v2:third' === ( $s = sent() ) && 'v1:confirmed v2:confirmed' === versions( $id ), 'the new one takes its number', $s . ' ' . versions( $id ) );
$same = true;
foreach ( sn_prov_get_chain( $id ) as $c ) { $same = $same && sn_prov_canonical_json( $c['payload'] ) === ( $GLOBALS['w']['ledger'][ sn_prov_note_uid( $id ) . '/v' . $c['version'] ] ?? '' ); }
ok( $same, 'and the site and the ledger hold the same text under every number' );
$chain = sn_prov_get_chain( $id );
ok( false === sn_prov_update_commit( $id, 2, array( 'status' => 'pending' ), 'another hash' ) && $chain === sn_prov_get_chain( $id ), 'an answer about another text under the same number is not stored' );

echo "A save that began before the send\n";
$id = save( ++$n, array( 'post_content' => 'first' ) ); $waiting = $GLOBALS['w']['cron'];
sn_prov_get_chain( $id ); elsewhere( fn() => event( $id ) ); $GLOBALS['w']['cron'] = $waiting; // it read the chain and the event list first.
save( $id, array( 'post_content' => 'second' ) );
ok( 'v1:confirmed v2:unanchored' === versions( $id ), 'version 1 stays as it was sent, and the new text is version 2', versions( $id ) );

$id = save( ++$n, array( 'post_type' => 'page', 'post_content' => 'first' ) ); update_post_meta( $id, SN_PROV_SIGN_META, '1' ); save( $id, array() );
sn_prov_get_chain( $id ); elsewhere( fn() => event( $id ) ); $GLOBALS['w']['meta'][ $id ][ SN_PROV_SIGN_META ] = ''; $GLOBALS['w']['seen']['post_meta'][ $id ][ SN_PROV_SIGN_META ] = '';
save( $id, array() );
ok( 'v1:confirmed' === versions( $id ), 'taken out of signing in that save: the version that was sent stays', versions( $id ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
