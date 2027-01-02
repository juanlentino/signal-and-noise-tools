<?php
/**
 * Standalone test: the stored sentences a visitor reads (roadmap lines, tag
 * descriptions) in Spanish (inc/text-es-store.php): which ones are asked for,
 * when, what is stored, and what happens to one that does not come out well.
 *
 * Run: php tests/text-es-store.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return ( $in * 3 + $out * 15 ) / 1e6; }
function sn_es_catalog() { return array( 'In a file.' => 'En un archivo.', 'Empty there.' => '' ); } // inc/spanish-text-lookup.php.
function sn_seo_record_render_change() { $GLOBALS['w']['cleared'][] = 'date'; }
function sn_cf_purge_tag() { $GLOBALS['w']['cleared'][] = 'tag'; }
require __DIR__ . '/../inc/cron-report-failure.php'; // the job history stores a run as failed with what is reported here.
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$lines = array( 'In a file.', 'Empty there.', 'The tide comes in & "goes".', '...', '' );
add_filter( 'sn_text_es_sources', static function ( $rows ) use ( &$lines ) { foreach ( $lines as $line ) { $rows[] = array( 'en' => $line, 'where' => 'Roadmap' ); } $rows[] = 'not a row'; return $rows; } );
$store = static fn( $en ) => ( get_option( 'sn_text_es_store', array() )[ md5( $en ) ] ?? array() ) + array( 'state' => '', 'reason' => '' );
$left  = static fn() => array_column( sn_text_es_left(), 'en' );

echo "Group: which ones\n";
ok( array( 'Empty there.', 'The tide comes in & "goes".' ) === $left(), 'those with words that the files lack' );
$w['pages'] = false;
ok( array() === $left() && ! sn_note_es_due(), 'none with a theme that cannot show them' );
$w['pages'] = true;
ok( '' === sn_text_es_stored( 'Empty there.' ) && ! isset( $w['opt']['sn_text_es_store'] ) && array() === $w['asked'], 'asking for one that has none answers nothing, writes nothing and sends nothing' );
$f = sn_note_es_facts();
ok( array( array( 'note_es_start', 'Translate 2 sentences' ) ) === sn_note_es_buttons( $f ) && $f['texts']['estimate'] > 0, 'they are offered on the card, with their cost' );
sn_note_es_tick();
ok( array() === $w['asked'], 'nothing runs before the owner starts it' );

echo "\nGroup: when\n";
$note = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A note', 'post_name' => 'a-note', 'post_content' => $p( 'Tides.' ), 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
sn_note_es_start(); $tick();
ok( 'done' === $state( $note ) && 2 === count( $left() ) && sn_note_es_due(), 'a note goes first, and the queue stays on for them' );
$w['cleared'] = array();
$tick();
ok( 'Emptyo thereo.' === sn_text_es_stored( 'Empty there.' ) && 'Theo tideo comeso ino & "goes".' === sn_text_es_stored( 'The tide comes in & "goes".' ), 'then all of them in one pass, stored as plain text' );
$last = end( $w['asked'] )['input']['content'];
ok( 2 === substr_count( $last, '<p data-n=' ) && ! str_contains( $last, 'In a file' ) && 1 === count( array_filter( $w['checked'], static fn( $c ) => str_contains( $c['prompt'], 'Empty there.' ) ) ), 'in one request, with its two readings, and nothing the files have' );
ok( 'done' === $store( 'Empty there.' )['state'] && 'Roadmap' === $store( 'Empty there.' )['where'] && array() === $left() && ! sn_note_es_due() && ! wp_next_scheduled( SN_NOTE_ES_HOOK ), 'nothing is left, and the event goes' );
ok( array( 'date', 'tag' ) === $w['cleared'], 'and the pages that show them are sent again' );

echo "\nGroup: a sentence that changes\n";
$n = count( $w['asked'] );
$lines = array( 'Empty there.', 'A new line.' );
do_action( 'admin_init' );
ok( false !== wp_next_scheduled( SN_NOTE_ES_HOOK ), 'the next admin page books the event' );
$tick();
ok( $n + 1 === count( $w['asked'] ) && ! str_contains( end( $w['asked'] )['input']['content'], 'Empty' ) && 'A newo lineo.' === sn_text_es_stored( 'A new line.' ), 'only the new one is asked for' );
ok( '' === sn_text_es_stored( 'The tide comes in & "goes".' ) && 2 === count( get_option( 'sn_text_es_store' ) ), 'and one that nobody reads any more is dropped' );

echo "\nGroup: one that does not come out\n";
$lines = array( 'Good one.', 'Bad one.', 'Good two.' );
$w['answer'] = static fn( $c ) => preg_replace( '~(<p data-n="\d+">)Bado oneo\.~', '$1', snt_test_spanish( $c ) );
snt_cron_take_failures(); $tick();
ok( $store( 'Bad one.' )['reason'] === snt_cron_take_failures() && '' !== $store( 'Bad one.' )['reason'], 'a pass that stores nothing is a failed run in the job history, with the reason' );
ok( array( 'alone', 'alone', 'alone' ) === array_map( static fn( $l ) => $store( $l )['state'], $lines ) && '' === sn_text_es_stored( 'Good one.' ), 'one of three fails twice: nothing is stored, and each is asked by itself' );
$tick(); $tick(); $tick();
ok( 'Goodo oneo.' === sn_text_es_stored( 'Good one.' ) && 'Goodo twoo.' === sn_text_es_stored( 'Good two.' ) && 'failed' === $store( 'Bad one.' )['state'] && '' !== $store( 'Bad one.' )['reason'], 'the good ones are stored; the other is marked, with the reason' );
ok( ! sn_note_es_due() && '' === sn_note_es_queue()['reason'], 'it holds nothing up' );
$f = sn_note_es_facts();
ok( array( 'Bad one.' ) === array_column( $f['texts']['failed'], 'title' ) && array( array( 'note_es_start', 'Try 1 sentence again' ) ) === sn_note_es_buttons( $f ) && 0 === strpos( sn_note_es_status_line( $f ), '1 sentence could not be translated.' ), 'the card says which, and offers it again' );
$w['answer'] = 'snt_test_spanish';
ok( 'started' === sn_note_es_start() && 1 === count( $left() ), 'Start takes it once more' );
snt_cron_take_failures(); $tick();
ok( 'Bado oneo.' === sn_text_es_stored( 'Bad one.' ) && '' === snt_cron_take_failures(), 'and now it is there, in a good run' );

echo "\nGroup: a provider that refuses\n";
$lines[] = 'Later one.';
$w['answer'] = static fn() => new WP_Error( 'x', 'The key was refused', array( 'status' => 401 ) );
$tick();
ok( 'The key was refused' === sn_note_es_queue()['reason'] && '' === $store( 'Later one.' )['state'] && 1 === count( $left() ), 'the queue waits with the reason, and the sentence keeps its place' );
$w['answer'] = static fn() => new WP_Error( 'y', 'Not now' );
for ( $i = 0; $i < 11; $i++ ) { sn_note_es_queue_set( array( 'resume_at' => 0 ) ); $tick(); }
ok( 'failed' !== $store( 'Later one.' )['state'], 'an error of another kind is tried again, longer each time' );
sn_note_es_queue_set( array( 'resume_at' => 0 ) ); $tick();
ok( 'failed' === $store( 'Later one.' )['state'] && 'Not now' === $store( 'Later one.' )['reason'] && '' === sn_note_es_queue()['reason'], 'and not for ever: it is marked, and the queue goes on' );
$w['answer'] = 'snt_test_spanish'; sn_note_es_start();
$w['caps'][1] = false; $tick(); $w['caps'][1] = true;
ok( '' === sn_text_es_stored( 'Later one.' ) && str_contains( sn_note_es_queue()['reason'], 'can no longer do this' ), 'it is asked as the person who pressed Start, who must still be allowed' );

echo "\nGroup: another request in the middle\n";
sn_note_es_start();
$w['answer'] = static function ( $c ) { another_request( static fn() => update_option( 'sn_text_es_store', array( md5( 'Bad one.' ) => array( 'es' => 'De otro pedido.' ) + get_option( 'sn_text_es_store' )[ md5( 'Bad one.' ) ] ) + get_option( 'sn_text_es_store' ), false ) ); return snt_test_spanish( $c ); };
snt_cron_take_failures(); $tick();
ok( 'De otro pedido.' === sn_text_es_stored( 'Bad one.' ) && 'Latero oneo.' === sn_text_es_stored( 'Later one.' ) && '' === snt_cron_take_failures(), 'what it stored stays, beside the new one, in a good run' );
$lines[] = 'Last one.';

echo "\nGroup: a sentence that changes while the answer is on its way\n";
sn_note_es_start();
$w['answer'] = static function ( $c ) use ( &$lines ) { $lines = array( 'Another one.' ); return snt_test_spanish( $c ); };
snt_cron_take_failures(); $tick();
ok( '' === sn_text_es_stored( 'Last one.' ) && array( 'Another one.' ) === $left() && '' === snt_cron_take_failures(), 'what is no longer read is not stored, and that is no failure' );
echo "\nGroup: a sentence brings nothing of its own\n";
$lines = array( 'The boats, by [author].' ); $w['answer'] = static fn( $content ) => preg_replace( '~(<p data-n="\d+"[^>]*>).*?(</p>)~s', '$1Los botes, de [gal%41lery].$2', $content );
for ( $i = 0; $i < 20 && in_array( $lines[0], $left(), true ); ++$i ) { sn_note_es_queue_set( array( 'state' => 'on', 'resume_at' => 0 ) ); sn_text_es_work( 1 ); }
ok( 'failed' === $store( $lines[0] )['state'] && str_contains( $store( $lines[0] )['reason'], '[gallery]' ) && '' === (string) ( $store( $lines[0] )['es'] ?? '' ), 'one that would is not stored, and its reason says what it is' );
$w['answer'] = 'snt_test_spanish';

done();
