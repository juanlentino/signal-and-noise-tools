<?php
/**
 * Standalone test: what a person can ask for one Page in Spanish, where the
 * Pages are counted, and the same through the two abilities. The rules are the
 * notes' (tests/note-es-actions.php); here is what is a Page's own.
 *
 * Run: php tests/page-es-actions.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
$GLOBALS['abilities'] = array();
function wp_register_ability( $n, $a ) { $GLOBALS['abilities'][ $n ] = $a; }
function snt_ability_perm_manage_options() { return current_user_can( 'manage_options' ); }
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return ( $in * 3 + $out * 15 ) / 1e6; }
function sn_es_missing() { return array( array( 'en' => 'A line of the board.', 'where' => 'roadmap' ) ); } // inc/spanish-text.php.
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
add_shortcode( 'sn_stamp', '__return_empty_string' );
do_action( 'wp_abilities_api_init' );
$act  = static fn( $do, $id, $dry = false ) => sn_note_es_act( $do, $id, $dry )['code'];
$run  = $GLOBALS['abilities']['signal-noise/spanish-notes']['execute_callback'];
$read = $GLOBALS['abilities']['signal-noise/spanish-notes-status']['execute_callback'];

echo "Group: the figures\n";
$note = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A note', 'post_name' => 'a-note', 'post_content' => $p( 'Tides.' ), 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
$w['pages'] = false;
$access = $page( 'accessibility', $p( 'Big letters.' ) . '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} --><p>' . str_repeat( 'Not shown. ', 400 ) . '</p><!-- /wp:paragraph -->', array( 'post_title' => 'Accessibility' ) );
$now    = $page( 'now', $p( 'Reading a book.' ), array( 'post_title' => 'Now' ) );
$stats  = $page( 'stats', '[sn_stamp]', array( 'post_title' => 'Stats' ) );
$music  = $page( 'music', $p( 'Songs.' ) ); $musica = $page( 'musica', $p( 'Canciones.' ), array( 'meta_input' => array( '_sn_en_counterpart' => $music ) ) );
$f = sn_note_es_facts();
ok( 0 === $f['pages']['total'] && array( array( 'note_es_start', 'Translate 1 note' ) ) === sn_note_es_buttons( $f ), 'a theme that cannot show the Pages: none is counted, none is offered' );
$w['pages'] = true; $f = sn_note_es_facts();
ok( 1 === $f['total'] && 1 === $f['pending'] && 2 === $f['pages']['total'] && 2 === $f['pages']['pending'], 'the notes and the Pages the engine translates, each on its own' );
ok( array( array( 'note_es_start', 'Translate 1 note and 2 pages' ) ) === sn_note_es_buttons( $f ), 'one button for both' );
ok( $f['pages']['estimate'] > 0 && $f['pages']['estimate'] < 2 * snt_ai_estimate_cost( '', 3600, 4100 ), 'the estimate reads what may be sent, not what is hidden' );
$w['budget'] = 5.0; $w['month'] = 5.0 - $f['estimate'] - $f['pages']['estimate'] / 2;
ok( true === sn_note_es_limit_stops_it( sn_note_es_facts() ), 'and a limit near counts both' );
$w['budget'] = 0.0; $w['month'] = 0.0;
ok( 'Dry run, nothing changed. It would queue 1 note and 2 pages.' === substr( $run( array( 'do' => 'start' ) )['what'], 0, 60 ), 'a dry start says both' );
ok( 'Started: 1 note and 2 pages in the queue.' === $run( array( 'do' => 'start', 'dry_run' => false ) )['what'], 'and the start' );
ok( str_contains( sn_note_es_status_line( sn_note_es_facts() ), 'Running. 1 note and 2 pages are waiting' ), 'how many wait' );
$tick(); $f = sn_note_es_facts();
ok( 0 === $f['queued'] && 2 === $f['pages']['queued'] && array( array( 'note_es_stop', 'Stop' ) ) === sn_note_es_buttons( $f ) && str_contains( sn_note_es_status_line( $f ), '2 pages are waiting' ), 'only Pages left: it still runs, and can be stopped' );
ok( str_contains( $run( array( 'do' => 'stop' ) )['what'], '; 2 pages would keep their place.' ), 'a dry stop too' );
$tick(); $tick(); $f = sn_note_es_facts();
ok( 1 === $f['translated'] && 2 === $f['pages']['translated'] && 0 === $f['pages']['read'] && 0 === $f['pages']['pending'], 'done' );

echo "\nGroup: one Page\n";
$es = sn_note_es_any( $access );
ok( 'read' === $act( 'read', $access, true ) && ! sn_note_es_is_read( $es ) && 'read' === $act( 'read', $access ) && sn_note_es_is_read( $es ) && 'already_read' === $act( 'read', $access ) && 1 === sn_note_es_facts()['pages']['read'], 'read, by its English id, and counted' );
ok( 'unread' === $act( 'unread', $access ) && ! sn_note_es_is_read( $es ), 'unread' );
ok( 'no_mark' === $act( 'read', $music ) && 'none' === $act( 'read', $stats ) && ! sn_note_es_is_read( $musica ), 'one the owner wrote waits for no mark' );
ok( 'written' === $act( 'again', $music ) && '' === $state( $music ), 'nor is it ever translated over' );
ok( 'queued' === $act( 'again', $access ) && 'waiting' === $act( 'again', $access ), 'again: queued' );
$tick();
$w['pages'] = false;
ok( 'theme' === $act( 'again', $access ), 'not with a theme that cannot show it' );
$w['pages'] = true;
$save( $es, array( 'post_content' => $p( 'A mano.' ) ) );
ok( 'hand' === $act( 'again', $access ), 'nor over an edit by hand' );
$contact = $page( 'contact', $p( 'Write.' ) );
ok( 'not_open' === $act( 'again', $contact ) && 'none' === $act( 'read', $contact ), 'a Page with no Spanish side' );

echo "\nGroup: one whose words code prints\n";
$other = $page( 'estadisticas', $p( 'Otra.' ) );
$page( 'colofon', $p( 'Otra.' ) ); $colophon = $page( 'colophon', '[sn_stamp]' );
new_request(); sn_lang_seed_pages(); new_request();
ok( 'slug taken' === ( get_option( SN_LANG_SEED_OPT )['skipped']['estadisticas'] ?? '' ), 'its address was taken, which is written down' );
ok( 'address' === $act( 'again', $stats, true ) && 'address' === $act( 'again', $stats ) && 0 === sn_note_es_any( $stats ), 'asked again while it still is: refused' );
wp_trash_post( $other ); new_request(); sn_lang_seed_pages(); new_request();
ok( 0 === sn_note_es_any( $stats ), 'free again: the seed does not come back by itself' );
$before = serialize( array( $w['posts'], $w['meta'], $w['opt'] ) );
ok( 'made' === $act( 'again', $stats, true ) && $before === serialize( array( $w['posts'], $w['meta'], $w['opt'] ) ), 'a dry run says what it would do' );
ok( 'made' === $act( 'again', $stats ) && 'coded' === sn_lang_page_kind( sn_note_es_any( $stats ) ) && ! isset( get_option( SN_LANG_SEED_OPT )['skipped']['estadisticas'] ), 'and then it is made, and the record goes' );
ok( 'not_open' === $act( 'again', sn_note_es_any( $stats ) ), 'its Spanish id is not the one to ask by' );
$save( $colophon, array( 'post_status' => 'draft' ) );
ok( 'not_open' === $act( 'again', $colophon ), 'nor is an English page that is a draft' );
$save( $colophon, array( 'post_status' => 'publish' ) );
ok( 'coded' === $act( 'again', $stats ) && 'no_mark' === $act( 'read', $stats ), 'made: there is nothing to translate, and nothing to read first' );
wp_trash_post( sn_note_es_any( $stats ) ); new_request();
ok( 'made' === $act( 'again', $stats ) && 'publish' === get_post_status( sn_note_es_any( $stats ) ), 'moved to the Trash and asked for: made anew' );
foreach ( array( 'no_mark', 'written', 'address', 'made', 'coded' ) as $code ) { if ( '' === sn_note_es_act_words( $code ) ) { ok( false, "words for $code" ); } }

echo "\nGroup: the abilities\n";
$r = $run( array( 'do' => 'read', 'ids' => array( $access, $music, $note ), 'dry_run' => false ) );
ok( array( true, false, true ) === array_column( $r['notes'], 'done' ), 'one list may hold notes and Pages' );
sn_note_es_set_state( $now, 'failed', array( 'reason' => 'A reason' ) );
$s   = $read();
$row = array_column( $s['pages'], null, 'id' );
ok( array( 'id', 'title', 'kind', 'state', 'reason', 'spanish_id', 'spanish_url', 'published', 'corrections', 'read', 'out_of_date', 'edited_by_hand' ) === array_keys( $row[ $access ] ), 'per Page: its kind, state, reason, address, corrections, read, out of date' );
ok( 'translated' === $row[ $access ]['kind'] && true === $row[ $access ]['read'] && true === $row[ $access ]['edited_by_hand'] && '/accesibilidad/' === parse_url( $row[ $access ]['spanish_url'], PHP_URL_PATH ), 'a translated one' );
ok( 'failed' === $row[ $now ]['state'] && 'A reason' === $row[ $now ]['reason'], 'one that failed' );
ok( 'coded' === $row[ $stats ]['kind'] && 'done' === $row[ $stats ]['state'] && true === $row[ $stats ]['published'] && null === $row[ $stats ]['read'] && false === $row[ $stats ]['edited_by_hand'], 'one that code prints: made, with nothing to read or to edit' );
ok( 'coded' === $row[ $colophon ]['kind'] && 'failed' === $row[ $colophon ]['state'] && 'slug taken' === $row[ $colophon ]['reason'] && 0 === $row[ $colophon ]['spanish_id'], 'one the seed could not make, with the reason' );
ok( 'written' === $row[ $music ]['kind'] && null === $row[ $music ]['read'] && ! isset( $row[ $contact ] ), 'one the owner wrote; not one with no Spanish side' );
ok( array( array( 'en' => 'A line of the board.', 'where' => 'roadmap', 'reason' => '' ) ) === $s['missing'], 'and the sentences with no Spanish yet' );
update_option( 'sn_text_es_store', array( md5( 'A line of the board.' ) => array( 'state' => 'failed', 'reason' => 'Cut' ) ) );
ok( 'Cut' === $read()['missing'][0]['reason'], 'and why' );
ok( 1 === $s['totals']['notes'] && 2 === $s['totals']['pages']['pages'] && 1 === $s['totals']['pages']['failed'] && 1 === $s['totals']['pages']['left'], 'the totals keep them apart' );

done();
