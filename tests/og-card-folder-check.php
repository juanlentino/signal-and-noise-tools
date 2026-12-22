<?php
/**
 * The five-minute check keeps the card folder in step with the posts: it removes
 * a card whose post is gone, unpublished or behind a password, and clears the
 * folder at the edge.
 *
 * Run: php tests/og-card-folder-check.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

require __DIR__ . '/lib/og-card-fixture.php';

$GLOBALS['__edge']  = array();
$GLOBALS['__posts'] = array();
$keep = array( card_on_disk( 10 ), sn_og_upload_dir()['path'] . '/notes.png', sn_og_upload_dir()['path'] . '/post-11-wide.png' );
post_in( 10, 'publish' );
array_map( static fn( $f ) => file_put_contents( $f, 'PNG' ), array_slice( $keep, 1 ) );
$gone = array( card_on_disk( 999 ) ); // No post has this id.
foreach ( $others as $i => $status ) { post_in( 20 + $i, $status ); $gone[] = card_on_disk( 20 + $i ); }
post_in( 40, 'publish', 'pw' )->post_type = 'wp_block'; // Any type can have had a card.
$gone[] = card_on_disk( 40 );
$here   = static fn( $files ) => array_values( array_filter( $files, 'file_exists' ) );
ok( 'sn_og_check_card_folder' === ( $GLOBALS['__hooks']['sn_schedule_reconcile'][0] ?? '' ) && 1 === preg_match( "/SN_SCHEDULE_RECONCILE_HOOK\s*=\s*'sn_schedule_reconcile'/", (string) file_get_contents( __DIR__ . '/../inc/schedule-engine.php' ) ), 'it runs on the five-minute cron tick, so no signed-in visit is needed' );
$GLOBALS['__up_err'] = 'offline';
sn_og_check_card_folder();
$GLOBALS['__up_err']   = false;
$GLOBALS['wpdb']->down = true;
sn_og_check_card_folder();
$GLOBALS['wpdb']->down = false;
ok( $gone === $here( $gone ) && $keep === $here( $keep ) && array() === $GLOBALS['__edge'], 'no uploads folder, or a read that fails: it removes nothing and waits for the next tick' );
$GLOBALS['__keep']  = $gone[0];
$GLOBALS['__reads'] = 0;
sn_og_check_card_folder();
ok( array( $gone[0] ) === $here( $gone ), 'every card goes whose post is missing, unpublished or behind a password' );
ok( $keep === $here( $keep ), 'control: a published card and files with other names stay' );
ok( array( $folder ) === $GLOBALS['__edge'] && 1 === $GLOBALS['__reads'], 'the edge drops the whole folder in one request, after one read of the posts' );
ok( array() === array_intersect( array_slice( $gone, 1 ), $GLOBALS['__then'] ), 'and it is asked once the files are gone' );
sn_og_check_card_folder();
ok( 1 === count( $GLOBALS['__edge'] ), 'a file the disk will not delete is tried again on the next tick; with nothing removed the edge is asked nothing' );
$GLOBALS['__keep'] = '';
sn_og_check_card_folder();
ok( ! file_exists( $gone[0] ) && 2 === count( $GLOBALS['__edge'] ), 'and it goes, at the edge too, as soon as the disk lets it' );
$late = card_on_disk( 20 );
sn_og_check_card_folder();
ok( ! file_exists( $late ) && 3 === count( $GLOBALS['__edge'] ), 'a card that turns up later goes on the next tick' );
array_map( 'unlink', $keep );
$GLOBALS['__reads'] = 0;
sn_og_check_card_folder();
ok( 0 === $GLOBALS['__reads'], 'an empty folder needs no read' );

cards_done();
