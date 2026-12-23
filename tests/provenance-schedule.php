<?php
/**
 * A signed record holds what the page holds: a Scheduled block's text while its
 * window is open, and the next version when the window opens or closes.
 * Run: php tests/provenance-schedule.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/provenance-world.php';
$at   = fn( $s ) => gmdate( 'Y-m-d H:i:s', $GLOBALS['w']['now'] + $s );
$p    = fn( $t ) => "<!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph -->";
$s    = fn( $a, $in ) => '<!-- wp:signal-noise/scheduled ' . json_encode( $a ) . " -->\n$in\n<!-- /wp:signal-noise/scheduled -->";
$note = fn( $b ) => $p( 'One' ) . "\n\n" . $b . "\n\n" . $p( 'Two' );
$tick = fn() => do_action( 'sn_schedule_reconcile' );
$go   = function ( $sec ) { $GLOBALS['w']['now'] += $sec; };
$side = '<!-- wp:signal-noise/sidenote {"content":"Aside"} /-->';
$body = fn( $raw ) => preg_replace( '/\s+/', ' ', sn_prov_bearing_fields( (object) array( 'ID' => 900, 'post_type' => 'post', 'post_title' => 'T', 'post_content' => $raw, 'post_date_gmt' => '2026-01-01 00:00:00' ), 'A' )['content'] );
$n    = 0;

echo "What is signed now\n";
foreach ( array(
	'before it opens'                      => array( $note( $s( array( 'from' => $at( 60 ) ), $p( 'BLOCK' ) ) ), 'One Two' ),
	'while it is open'                     => array( $note( $s( array( 'until' => $at( 60 ) ), $p( 'BLOCK' ) ) ), 'One BLOCK Two' ),
	'after it closed'                      => array( $note( $s( array( 'until' => $at( -60 ) ), $p( 'BLOCK' ) ) ), 'One Two' ),
	'a closed block inside an open one'    => array( $note( $s( array( 'until' => $at( 60 ) ), $p( 'A' ) . $s( array( 'from' => $at( 60 ) ), $p( 'B' ) ) ) ), 'One A Two' ),
	'an open block with nothing in it'     => array( $note( '<!-- wp:signal-noise/scheduled {"until":"' . $at( 60 ) . '","scheduleId":"abc"} /-->' ), 'One Two' ),
	'an open block, then a sidenote'       => array( $note( $s( array( 'until' => $at( 60 ) ), $p( 'BLOCK' ) ) ) . "\n\n" . $side, 'One BLOCK Two Aside' ),
	'a date that cannot be read'           => array( $note( $s( array( 'from' => 'soon' ), $p( 'BLOCK' ) ) ), 'One Two' ),
) as $name => $c ) {
	ok( $c[1] === ( $got = $body( $c[0] ) ), "$name: $c[1]", $got );
	$doc = sn_prov_twin_content_signed( array(), (object) array( 'ID' => 900, 'post_type' => 'post', 'post_content' => $c[0] ) );
	ok( $c[1] === ( $got = preg_replace( '/\s+/', ' ', $doc['content_signed'] ) ), "$name: the twin says the same", $got );
}
echo "The record follows the clock\n";
$id = save( ++$n, array( 'post_content' => $note( $s( array( 'from' => $at( 600 ), 'until' => $at( 1200 ) ), $p( 'BLOCK' ) ) ) ) ); event( $id );
ok( 'v1:One Two' === ( $got = sent() ), 'signed before it opens, without its text', $got );
$tick(); ok( '' === sent(), 'nothing opened: the check sends nothing' );
ok( 'publish' === $GLOBALS['w']['asked']['post_status'] && false === $GLOBALS['w']['asked']['has_password'], 'it asks for the posts published without a password' );
$go( 700 ); $tick(); ok( 'v2:One BLOCK Two' === ( $got = sent() ), 'it opened: version 2 has the text', $got );
$tick(); event( $id ); sn_prov_reconcile_sweep(); ok( '' === ( $got = sent() ), 'once', $got );
$go( 700 ); $tick(); ok( 'v3:One Two' === ( $got = sent() ), 'it closed: version 3 has it no more', $got );
save( $id, array( 'post_content' => $p( 'One' ) . "\n\n" . $p( 'Two' ) ) ); event( $id ); ok( '' === ( $got = sent() ), 'the author deletes the expired block: nothing new to sign', $got );
$t = $at( 600 ); $id = save( ++$n, array( 'post_content' => $note( $s( array( 'until' => $t ), $p( 'OLD' ) ) . $s( array( 'from' => $t ), $p( 'NEW' ) ) ) ) ); event( $id ); sent(); $go( 700 ); $tick(); $tick();
ok( 'v2:One NEW Two' === ( $got = sent() ), 'a version swap makes one version', $got );
echo "It closed between the record and the send\n";
$id = save( ++$n, array( 'post_content' => $note( $s( array( 'until' => $at( 60 ) ), $p( 'BLOCK' ) ) ) ) ); $go( 300 ); $tick();
ok( '' === ( $got = sent() ), 'the check leaves a waiting dispatch alone', $got );
event( $id ); ok( 'v1:One Two' === ( $got = sent() ) && 'v1:confirmed' === versions( $id ), 'only the text the page holds now goes, as version 1', $got );
$id = save( ++$n, array( 'post_content' => $note( $s( array( 'from' => $at( 60 ) ), $p( 'BLOCK' ) ) ) ) ); $GLOBALS['w']['cron'] = array(); $go( 120 ); $tick();
ok( '' === ( $got = sent() ) && sn_prov_dispatch_pending( $id ), 'it opened in the settle window of a save whose event is gone: the check gives it the event back', $got );
event( $id ); ok( 'v1:One BLOCK Two' === ( $got = sent() ), 'which sends what the page holds, as version 1', $got );
echo "A post without the block\n";
$id = save( ++$n, array( 'post_content' => $p( 'One' ) ) ); event( $id ); sent();
$GLOBALS['w']['posts'][ $id ]->post_title = 'Changed without a save'; $GLOBALS['w']['posts'][ $id ]->post_content = $p( 'Changed without a save' ); $tick(); sn_prov_reconcile_sweep(); sn_prov_reconcile_post( $id );
ok( '' === sent() && 'v1:confirmed' === versions( $id ), 'no sweep ever records it again', versions( $id ) );
$id = save( ++$n, array( 'post_type' => 'page', 'post_content' => $note( $s( array( 'from' => $at( 60 ) ), $p( 'BLOCK' ) ) ) ) );
update_post_meta( $id, SN_PROV_SIGN_META, '1' ); save( $id, array() ); event( $id ); sent(); $go( 120 ); $tick();
ok( 'v2:One BLOCK Two' === ( $got = sent() ), 'a signed page follows the clock too', $got );
echo "What the check leaves alone\n";
$open  = fn( $id ) => $GLOBALS['w']['posts'][ $id ]->post_content = $note( $s( array( 'until' => $at( 60 ) ), $p( 'BLOCK' ) ) );
$id    = save( ++$n, array( 'post_type' => 'page', 'post_content' => $p( 'One' ) ) );
update_post_meta( $id, SN_PROV_SIGN_META, '1' ); save( $id, array() ); event( $id ); sent(); update_post_meta( $id, SN_PROV_SIGN_META, '' ); $open( $id ); $tick();
ok( '' === ( $got = sent() ) && 'v1:confirmed' === versions( $id ), 'a page taken out of signing', versions( $id ) );
$GLOBALS['w']['posts'][ ++$n ] = (object) ( array( 'ID' => $n, 'post_title' => 'T' ) + (array) $GLOBALS['w']['posts'][1] ); $open( $n );
sn_prov_put_chain( $n, array( array( 'version' => 0, 'status' => 'genesis', 'content_hash' => 'h' ) ) ); $tick();
ok( '' === ( $got = sent() ) && 'v0:genesis' === versions( $n ), 'a note with only its founding entry', versions( $n ) );
$ids = array(); foreach ( range( 1, 7 ) as $i ) { $ids[] = $id = save( ++$n, array( 'post_content' => $note( $s( array( 'from' => $at( 60 ) ), $p( "B$i" ) ) ) ) ); event( $id ); } sent(); $go( 120 ); $tick();
ok( 7 === substr_count( $got = sent(), 'v2:' ), 'however many blocks open together, each note gets its version', $got );
echo "A record made with the first normalizer\n";
$id = save( ++$n, array( 'post_content' => $note( $s( array( 'from' => $at( 6000 ) ), $p( 'BLOCK' ) ) ) ) ); event( $id ); sent();
$chain = sn_prov_get_chain( $id ); $f = array( 'algo' => 'sn-normalize-v1', 'content' => sn_prov_normalize_v1( sn_scheduled_visible_content( get_post( $id )->post_content ) ) ) + sn_prov_bearing_fields( get_post( $id ), 'Author' );
$chain[0]['payload'] = $f + $chain[0]['payload']; $chain[0]['bearing_hash'] = sn_prov_content_hash( sn_prov_canonical_json( $f ) ); sn_prov_put_chain( $id, $chain ); save( $id, array() ); event( $id );
ok( '' === ( $got = sent() ) && 'v1:confirmed' === versions( $id ), 'saved again while its block is closed: nothing new to sign', $got );
$raw = $p( 'The block signal-noise/scheduled, by name' ) . "\r\n\r\n" . $side . 'loose <b>html</b> &amp;';
ok( function_exists( 'sn_scheduled_visible_content' ) && $raw === sn_scheduled_visible_content( $raw ), 'a body that only names the block comes back byte for byte' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
