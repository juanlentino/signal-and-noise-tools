<?php
/**
 * Standalone test: a Page whose parent has no Spanish one. It keeps its place
 * in the queue and is made once the parent is there. While no pass is about to
 * make that parent it is no work: the event goes, the card says what it waits
 * for, and Start takes the parent again.
 *
 * Run: php tests/page-es-parent.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return 0.01; }
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
require __DIR__ . '/lib/pages-with-papers.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$booked = static fn() => isset( $GLOBALS['w']['cron'][ SN_NOTE_ES_HOOK ] );
$line   = static fn() => sn_note_es_status_line( sn_note_es_facts() );
$press  = static fn() => sn_note_es_buttons( sn_note_es_facts() );
$cell   = static fn( $id ) => array_column( sn_note_es_facts()['pages']['rows'], 'state', 'id' )[ $id ] ?? '';
$under  = static fn( $id ) => (int) ( get_post( sn_note_es_any( $id ) )->post_parent ?? 0 );

echo "Group: the parent fails\n";
$hub    = $page( 'provenance', $p( 'Where a song comes from.' ) );
$paper  = $page( 'provenance/over-detection', $p( 'Too many flags.' ) );
$object = $page( 'provenance/objections', $p( 'Some say no.' ) );
new_request(); do_action( 'admin_init' ); new_request(); // The first one, which gives each its place.
$w['answer'] = static fn() => '<p data-n="99">nada</p>';
sn_note_es_start();
ok( $booked() && str_contains( $line(), '3 pages are waiting' ), 'while the parent has its place all three are work' );
$tick(); $tick();
$w['answer'] = 'snt_test_spanish';
ok( 'failed' === $state( $hub ) && 'queued' === $state( $paper ) && 'queued' === $state( $object ), 'it failed; the two below it keep their place' );
ok( ! $booked(), 'nothing can be taken, so there is no event' );
ok( 'Nothing is running. 2 pages wait for the Spanish page above them.' === $line(), 'and the card says so' );
ok( str_contains( $cell( $paper ), 'no parent page: /firma-de-origen/' ) && str_contains( $cell( $object ), 'no parent page' ), 'so does the row of each' );
ok( array( array( 'note_es_start', 'Translate 3 pages' ) ) === $press(), 'one button, for the three' );
new_request(); do_action( 'admin_init' );
ok( ! $booked(), 'an admin page books no event for them' );
ok( 'started' === sn_note_es_start() && 'queued' === $state( $hub ) && $booked(), 'Start takes the parent again' );
ok( str_contains( $line(), 'Running. 3 pages are waiting' ) && array( array( 'note_es_stop', 'Stop' ) ) === $press(), 'and it runs' );
$tick(); $tick(); $tick();
$es = sn_note_es_any( $hub );
ok( $es && $es === $under( $paper ) && $es === $under( $object ) && ! $booked(), 'the parent first, then both below it' );

echo "\nGroup: a parent that the engine does not make\n";
$uses = $page( 'about/uses', $p( 'A desk.' ) );
sn_note_es_queue_note( $uses );
ok( 'queued' === $state( $uses ) && ! $booked() && 'Nothing is running. 1 page waits for the Spanish page above it.' === $line(), 'it has its place and is no work' );
ok( str_contains( $cell( $uses ), 'no parent page: /sobre-mi/' ), 'its row says what it waits for, before any pass' );
ok( array() === $press() && 'nothing' === sn_note_es_start() && ! $booked(), 'nothing to press: Start would not make it' );
$flow = $page( 'workflow', $p( 'First, read.' ) ); sn_note_es_queue_note( $flow );
ok( $booked() && str_contains( $line(), 'Running. 1 page is waiting' ), 'beside other work only the other is counted' );
$tick();
ok( 'done' === $state( $flow ) && 'queued' === $state( $uses ) && ! $booked(), 'which is made, and the event goes' );
$me = $page( 'sobre-mi', 'x', array( 'meta_input' => array( '_sn_en_counterpart' => get_page_by_path( 'about' )->ID ) ) );
new_request(); do_action( 'admin_init' );
ok( $booked(), 'the owner made the parent: the next admin page books the event' );
$tick();
ok( 'done' === $state( $uses ) && $me === $under( $uses ) && ! $booked() && str_contains( $line(), 'Up to date' ), 'and it is made below it' );

echo "\nGroup: stopped, and never asked for\n";
wp_trash_post( sn_note_es_any( $uses ) ); wp_trash_post( $me ); sn_note_es_queue_note( $uses ); sn_note_es_stop();
ok( 'Stopped. 1 page waits for the Spanish page above it.' === $line(), 'stopped, the card still says what waits' );
$first = $page( 'notes/start-here', $p( 'Read these.' ) ); sn_note_es_set_state( $first, '' );
ok( 'nothing' === sn_note_es_start() && 'queued' === $state( $first ) && ! $booked(), 'Start gives one with no place its place, and does not say that it runs' );

echo "\nGroup: a parent in the Trash\n";
wp_trash_post( sn_note_es_any( $paper ) ); wp_trash_post( sn_note_es_any( $object ) ); wp_trash_post( $es );
sn_note_es_act( 'again', $paper );
ok( 'queued' === $state( $paper ) && ! $booked() && array() === $press(), 'one the owner threw away is not made again by a button' );
ok( 'queued' === sn_note_es_act( 'again', $hub )['code'] && $booked() && str_contains( $line(), '2 pages are waiting' ), 'asked for by name it is, and the one below it is work again' );
$tick(); $tick();
ok( 'done' === $state( $paper ) && sn_note_es_any( $hub ) === $under( $paper ), 'and both are made' );
done();
