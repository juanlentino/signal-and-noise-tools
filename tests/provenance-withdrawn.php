<?php
/**
 * Only a post that is published without a password is sent for signing, and a
 * version that never left the site gives way when the post comes back.
 * Run: php tests/provenance-withdrawn.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/provenance-world.php';
$away = array( 'draft' => array( 'post_status' => 'draft' ), 'private' => array( 'post_status' => 'private' ), 'pending' => array( 'post_status' => 'pending' ), 'future' => array( 'post_status' => 'future' ), 'trash' => array( 'post_status' => 'trash' ), 'a password' => array( 'post_password' => 'x' ) );
$back = array( 'post_status' => 'publish', 'post_password' => '' );
$n    = 0;

echo "Away from public when the event runs\n";
foreach ( $away as $how => $f ) {
	$id = save( ++$n, array( 'post_content' => 'first text' ) ); save( $id, $f ); event( $id );
	ok( '' === ( $s = sent() ), "$how: nothing is sent", $s );
	ok( '' === versions( $id ), "$how: nothing is left waiting", versions( $id ) );
	save( $id, array( 'post_content' => 'second text' ) ); save( $id, $back ); event( $id );
	ok( 'v1:second text' === ( $s = sent() ), "$how, edited, public again: only the new text goes, as version 1", $s );
}
echo "Public again before the event runs, and when the event was lost\n";
$id = save( ++$n, array( 'post_content' => 'first text' ) ); save( $id, $away['draft'] ); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $back ); event( $id );
ok( 'v1:second text' === ( $s = sent() ), 'one window: only the new text goes', $s );
$id = save( ++$n, array( 'post_content' => 'first text' ) ); save( $id, $away['a password'] ); $GLOBALS['w']['cron'] = array(); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $back ); $GLOBALS['w']['cron'] = array(); age( $id, 300 ); sn_prov_reconcile_sweep();
ok( 'v1:second text' === ( $s = sent() ), 'both events were lost and the hourly sweep sends: only the new text goes', $s );
$id = save( ++$n, array( 'post_content' => 'first text' ) ); $GLOBALS['w']['cron'] = array(); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $away['draft'] ); save( $id, array( 'post_content' => 'third text' ) );
ok( 'v1:unanchored v2:unanchored' === versions( $id ), 'two versions were waiting', versions( $id ) ); $GLOBALS['w']['cron'] = array(); save( $id, $back ); event( $id );
ok( 'v1:third text' === ( $s = sent() ), 'both give way: only the new text goes', $s );
$id = save( ++$n, array( 'post_content' => 'first text' ) ); ok( '' !== get_post_meta( $id, SN_PROV_LAST_COMMIT_META ), 'the time of the last version is kept beside the post' ); save( $id, $away['draft'] ); event( $id );
ok( '' === get_post_meta( $id, SN_PROV_LAST_COMMIT_META ), 'and goes with it' );
$id = save( ++$n, array( 'post_content' => 'same text' ) ); save( $id, $away['draft'] ); event( $id ); save( $id, $back ); ok( '' === sent(), 'unchanged and public again: it waits its own settle window' ); event( $id );
ok( 'v1:same text' === ( $s = sent() ), 'then goes once, as version 1', $s );
$id = save( ++$n, array( 'post_content' => 'first text' ) ); sn_prov_reconcile_sweep();
ok( '' === ( $s = sent() ), 'the hourly sweep leaves a post in its settle window to its own event', $s ); event( $id );
ok( 'v1:first text' === ( $s = sent() ), 'which sends it', $s );
$id = save( ++$n, array( 'post_content' => 'late' ) ); $at = wp_next_scheduled( 'sn_prov_dispatch_async', array( $id ) ); age( $id, 300 ); sn_prov_reconcile_sweep();
ok( '' === ( $s = sent() ) && $at === wp_next_scheduled( 'sn_prov_dispatch_async', array( $id ) ), 'its window is over and WP-Cron is late: the event still sends it, at its own time', $s ); event( $id ); sent();
$id = save( ++$n, $away['draft'] + array( 'post_content' => 'read as a draft' ) ); get_post( $id ); elsewhere( fn() => save( $id, $back ) ); event( $id );
ok( 'v1:read as a draft' === ( $s = sent() ), 'published by another request after this one read it: its event sends it', $s );
$id = save( ++$n, array( 'post_content' => 'typo' ) ); $GLOBALS['w']['cron'] = array(); age( $id, 200 ); sn_prov_reconcile_sweep();
ok( '' === ( $s = sent() ) && sn_prov_dispatch_pending( $id ), 'still in its window and its event is gone: the sweep gives it the event back', $s );
save( $id, array( 'post_content' => 'fixed' ) ); event( $id );
ok( 'v1:fixed' === ( $s = sent() ), 'so a fix in the window is what gets signed, as version 1', $s );
$id = save( ++$n, array( 'post_content' => 'old' ) ); $GLOBALS['w']['cron'] = array(); age( $id, 300 ); sn_prov_get_chain( $id );
elsewhere( function () use ( $id ) { save( $id, array( 'post_content' => 'typo' ) ); $GLOBALS['w']['cron'] = array(); } ); sn_prov_reconcile_sweep();
ok( '' === ( $s = sent() ) && sn_prov_dispatch_pending( $id ), 'the sweep had read the record before another request saved: it looks again, and the new version keeps its window', $s ); $GLOBALS['w']['cron'] = array(); age( $id, 300 );
echo "The database does not answer one read\n";
$id = save( ++$n, array( 'post_content' => 'first text' ) ); wp_cache_delete( $id, 'posts' ); $GLOBALS['w']['mute']['posts'] = 1; event( $id );
ok( 0 === $GLOBALS['w']['mute']['posts'] && '' === ( $s = sent() ) && 'v1:unanchored' === versions( $id ), 'nothing is known about the post: nothing is sent, and its version stays', versions( $id ) ); age( $id, 300 ); sn_prov_reconcile_sweep();
ok( str_contains( $s = sent(), 'v1:first text' ), 'the next sweep sends it', $s );
echo "Taken out of signing, and put back\n";
foreach ( array( 'a page' => 'page', 'a note' => 'post' ) as $what => $type ) {
	$sign = function ( $id, $on ) use ( $type ) { 'page' === $type ? update_post_meta( $id, SN_PROV_SIGN_META, $on ? '1' : '' ) : $GLOBALS['w']['notes'] = $on; };
	$sign( ++$n, true ); $id = save( $n, array( 'post_type' => $type, 'post_content' => 'first text' ) );
	$sign( $id, false ); save( $id, array() ); event( $id );
	ok( '' === ( $s = sent() ) && '' === versions( $id ), "$what taken out: nothing is sent and nothing waits", $s . versions( $id ) );
	save( $id, array( 'post_content' => 'second text' ) ); $sign( $id, true ); save( $id, array() ); event( $id );
	ok( 'v1:second text' === ( $s = sent() ), "$what put back: only the text it has now goes, as version 1", $s );
}
echo "The label of an edit\n";
foreach ( array( 'unchanged' => array( 'second text', 'correction' ), 'edited' => array( 'third text', '' ) ) as $how => $c ) {
	$id = save( ++$n, array( 'post_content' => 'first text' ) ); event( $id ); sent();
	sn_prov_change_class_set_pending( $id, 'correction' ); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $away['draft'] ); save( $id, array( 'post_content' => $c[0] ) ); save( $id, $back );
	$head = array_slice( sn_prov_get_chain( $id ), -1 )[0];
	ok( 2 === $head['version'] && $c[1] === (string) ( $head['change_class'] ?? '' ), "away and back, $how: " . ( $c[1] ? 'the label stays on the version it describes' : 'the label does not move to another text' ), (string) ( $head['change_class'] ?? '' ) );
	$GLOBALS['w']['cron'] = array();
}
$id = save( ++$n, array( 'post_content' => 'first text' ) ); event( $id ); sent();
sn_prov_change_class_set_pending( $id, 'correction' ); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $away['draft'] );
sn_prov_change_class_set_pending( $id, 'copy' ); save( $id, $back );
ok( 'copy' === ( array_slice( sn_prov_get_chain( $id ), -1 )[0]['change_class'] ?? '' ), 'a label chosen for this save is the one it gets' ); $GLOBALS['w']['cron'] = array();
$id = save( ++$n, array( 'post_content' => 'first text' ) ); event( $id ); sent();
foreach ( array( 'copy' => 'second text', 'correction' => 'third text' ) as $class => $text ) { sn_prov_change_class_set_pending( $id, $class ); save( $id, array( 'post_content' => $text ) ); $GLOBALS['w']['cron'] = array(); }
ok( 'v1:confirmed v2:unanchored v3:unanchored' === versions( $id ), 'two labeled versions were waiting', versions( $id ) ); save( $id, $away['draft'] ); save( $id, $back );
$head = array_slice( sn_prov_get_chain( $id ), -1 )[0]; ok( 2 === $head['version'] && 'correction' === ( $head['change_class'] ?? '' ), 'both give way, and the text keeps the newest label', (string) ( $head['change_class'] ?? '' ) ); $GLOBALS['w']['cron'] = array();
echo "What was sent, or tried, stays\n";
$id = save( ++$n, array( 'post_content' => 'first text' ) ); event( $id ); sent(); save( $id, $away['draft'] ); event( $id ); save( $id, $back ); event( $id );
ok( '' === sent() && 'v1:confirmed' === versions( $id ), 'signed, withdrawn, back unchanged: nothing new', versions( $id ) );
save( $id, $away['draft'] ); save( $id, array( 'post_content' => 'second text' ) ); save( $id, $back ); event( $id );
ok( 'v2:second text' === ( $s = sent() ) && 'v1:confirmed v2:confirmed' === versions( $id ), 'signed, withdrawn, back edited: version 2 follows version 1', $s );
$GLOBALS['w']['code'] = 502; $id = save( ++$n, array( 'post_content' => 'first text' ) ); event( $id ); sent(); $GLOBALS['w']['code'] = 202; save( $id, $away['draft'] ); sn_prov_reconcile_post( $id );
ok( '' === sent() && 'v1:unanchored' === versions( $id ), 'a send that got no answer is kept, and waits while the post is away', versions( $id ) );
save( $id, array( 'post_content' => 'second text' ) ); save( $id, $back ); event( $id );
ok( 'v1:first text v2:second text' === ( $s = sent() ), 'public again: version 1 is sent again before version 2, so the ledger has no gap', $s );
$id = save( ++$n, array( 'post_content' => 'first text' ) ); unset( $GLOBALS['w']['posts'][ $id ], $GLOBALS['w']['meta'][ $id ] ); wp_cache_delete( $id, 'posts' ); wp_cache_delete( $id, 'post_meta' ); event( $id );
ok( '' === sent() && ! isset( $GLOBALS['w']['meta'][ $id ] ), 'deleted for good before its event: nothing is sent, and nothing is written for it' );
ok( false === sn_prov_reconcile_post( save( ++$n, $away['draft'] + array( 'post_content' => 'x' ) ) ), 'the sender answers false for a post that is not public' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
