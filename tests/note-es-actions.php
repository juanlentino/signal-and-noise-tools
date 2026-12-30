<?php
/**
 * Standalone test: what a person can ask for (inc/note-es-translate-actions.php),
 * the figures of the card (inc/note-es-translate-facts.php) and the same
 * actions through signal-noise/spanish-notes (inc/abilities-spanish-notes.php).
 *
 * Run: php tests/note-es-actions.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
$GLOBALS['abilities'] = array();
function wp_register_ability( $n, $a ) { $GLOBALS['abilities'][ $n ] = $a; }
function snt_ability_perm_manage_options() { return current_user_can( 'manage_options' ); }
function snt_ai_spend_this_month_by_feature() { return array( 'note_es_translate' => 1.25, 'note_es_check' => 0.5, 'insights' => 9.0 ); }
function snt_ai_estimate_cost( $model, $in, $out ) { return 'unpriced' === $model ? 0.0 : ( $in * 3 + $out * 15 ) / 1e6; }
function get_permalink( $id ) { return 'https://example.test/' . ( 'sn_note_es' === get_post_type( $id ) ? 'notas' : 'notes' ) . '/' . get_post( $id )->post_name . '/'; }
require __DIR__ . '/../inc/note-es-translate.php';
do_action( 'wp_abilities_api_init' );
$w = &$GLOBALS['w'];
$w['caps'][1] = true; wp_set_current_user( 1 );
$note = static fn( $name, $status = 'publish', $date = '2026-01-01 10:00:00' ) => wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => $status, 'post_title' => "Note $name", 'post_name' => $name, 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $name comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => $date, 'post_date_gmt' => $date ) ) );
$act  = static fn( $do, $id, $dry = false ) => sn_note_es_act( $do, $id, $dry )['code'];
$tick = static function () { sn_note_es_tick(); };

$a = $note( 'a' ); $b = $note( 'b' ); $c = $note( 'c', 'future', '2099-01-01 10:00:00' ); $d = $note( 'd', 'draft' );
$f = sn_note_es_facts();
ok( 3 === $f['total'] && 0 === $f['translated'] && 3 === $f['pending'] && 1.75 === $f['spend'] && $f['estimate'] > 0 && '' === $f['queue']['state'], 'the figures before the first Start: three notes, a price that is an estimate, and the month\'s spend of both requests' );
ok( str_contains( sn_note_es_status_line( $f ), 'Nothing is translated until you press Start' ), 'and it says that nothing runs' );
ok( array( array( 'note_es_start', 'Translate 3 notes' ) ) === sn_note_es_buttons( $f ), 'one button, with how many' );
ok( 'not_started' === $act( 'again', $a ) && 'none' === $act( 'read', $a ), 'before the first Start there is nothing to repeat or to read' );
$dear = sn_note_es_estimate( array( $a, $b ) );
ok( $dear > sn_note_es_estimate( array( $a ) ) && 0.0 === sn_note_es_estimate( array() ), 'the estimate grows with the text' );

sn_note_es_start(); $f = sn_note_es_facts();
ok( 3 === $f['queued'] && str_contains( sn_note_es_status_line( $f ), '3 notes are waiting' ) && array( array( 'note_es_stop', 'Stop' ) ) === sn_note_es_buttons( $f ), 'running: how many wait, and Stop' );
$tick(); $tick(); $tick(); $f = sn_note_es_facts();
ok( 2 === $f['translated'] && 1 === $f['waiting'] && 0 === $f['read'] && 0 === $f['pending'] && array() === sn_note_es_buttons( $f ) && str_contains( sn_note_es_status_line( $f ), 'Up to date' ), 'done: two published, one waits for its date, nothing left to press' );
new_request(); $w['alone'] = 0;
ok( 2 === sn_note_es_facts()['translated'] && 0 === $w['alone'], 'however many there are, the Spanish notes are read together, none by itself' );

// Read, unread.
ok( 'read' === $act( 'read', $a ) && sn_note_es_is_read( sn_note_es_for( $a ) ) && 'already_read' === $act( 'read', $a ), 'read; twice says it already was' );
ok( 'unread' === $act( 'unread', $a, true ) && sn_note_es_is_read( sn_note_es_for( $a ) ), 'a dry run says what it would do and does not' );
ok( 1 === sn_note_es_facts()['read'], 'and it is counted' );
ok( 'unread' === $act( 'unread', $a ) && ! sn_note_es_is_read( sn_note_es_for( $a ) ) && 'already_unread' === $act( 'unread', $a ), 'unread' );

// Again.
ok( 'queued' === $act( 'again', $a, true ) && 'done' === sn_note_es_state( $a )['state'], 'again, dry: nothing is queued' );
ok( 'queued' === $act( 'again', $a ) && 'waiting' === $act( 'again', $a ), 'again: queued; twice says it already waits' );
$n = count( $w['asked'] ); $tick();
ok( $n + 1 === count( $w['asked'] ), 'and it is translated again though the English is the same' );
wp_update_post( wp_slash( array( 'ID' => sn_note_es_for( $b ), 'post_title' => 'A mano' ) ) );
ok( 'hand' === $act( 'again', $b ) && 'done' === sn_note_es_state( $b )['state'], 'edited by hand: not repeated' );
wp_trash_post( sn_note_es_for( $b ) );
ok( 'queued' === $act( 'again', $b ), 'and with the edited one in the Trash it is made anew' );
$tick();
ok( 'Noteo bo' === get_the_title( sn_note_es_for( $b ) ), 'as a new note' );
ok( 'not_open' === $act( 'again', $d ) && 'not_open' === $act( 'again', 9999 ), 'a draft or no note at all: it says so' );
sn_note_es_stop();
ok( 'queued_stopped' === $act( 'again', $a ), 'with the queue stopped it says that it waits' );
foreach ( array( 'queued', 'queued_stopped', 'read', 'unread', 'already_read', 'already_unread', 'none', 'not_open', 'theme', 'not_started', 'hand', 'waiting' ) as $code ) { if ( '' === sn_note_es_act_words( $code ) ) { ok( false, "words for $code" ); } }
ok( '' === sn_note_es_act_words( '<b>' ), 'an unknown code has no words' );

// The card says why.
sn_note_es_start(); sn_note_es_set_state( $c, 'failed', array( 'reason' => 'A reason' ) ); sn_note_es_hold( new WP_Error( 'x', 'The key was refused' ) );
$f = sn_note_es_facts();
ok( 1 === count( $f['failed'] ) && 'A reason' === $f['failed'][0]['reason'] && 'Note c' === $f['failed'][0]['title'], 'a failed note with its reason' );
ok( str_contains( sn_note_es_status_line( $f ), 'The key was refused' ) && array( 'note_es_start', 'note_es_stop' ) === array_column( sn_note_es_buttons( $f ), 0 ), 'a hold: the reason, Try now and Stop' );
update_post_meta( sn_note_es_for( $a ), '_sn_es_stale', '1' );
ok( 1 === sn_note_es_facts()['stale'], 'one out of date' );

// The ability.
$ab = $GLOBALS['abilities']['signal-noise/spanish-notes'] ?? null;
ok( is_array( $ab ) && 'snt_ability_perm_manage_options' === $ab['permission_callback'] && array( 'manage_options' ) === $ab['required_capabilities'] && false === $ab['input_schema']['additionalProperties'], 'the ability asks for manage_options and takes no other fields' );
$run = $ab['execute_callback'];
$before = serialize( array( $w['posts'], $w['meta'], $w['opt'], $w['cron'] ) );
foreach ( array( 'start', 'stop' ) as $do ) { $r = $run( array( 'do' => $do ) ); ok( true === $r['dry_run'] && false === $r['done'] && '' !== $r['what'], "$do without dry_run false: a dry run, and it says so" ); }
$r = $run( array( 'do' => 'read', 'ids' => array( $a, $d ) ) );
ok( $before === serialize( array( $w['posts'], $w['meta'], $w['opt'], $w['cron'] ) ), 'a dry run changes nothing' );
ok( array( true, false ) === array_column( $r['notes'], 'would' ) && array( false, false ) === array_column( $r['notes'], 'done' ), 'and tells the good id from the wrong one' );
$r = $run( array( 'do' => 'read', 'ids' => array( $a, $d, 9999 ), 'dry_run' => false ) );
ok( array( true, false, false ) === array_column( $r['notes'], 'done' ) && sn_note_es_is_read( sn_note_es_for( $a ) ) && '' !== $r['notes'][1]['what'], 'a mixed list: done for the one that changed, the reason for the others' );
$r = $run( array( 'do' => 'read', 'ids' => array( $a ), 'dry_run' => false ) );
ok( false === $r['notes'][0]['done'], 'never done for an id it did not change' );
$r = $run( array( 'do' => 'stop', 'dry_run' => false ) );
ok( true === $r['done'] && 'stopped' === sn_note_es_queue()['state'], 'stop' );
$r = $run( array( 'do' => 'start', 'dry_run' => false ) );
ok( true === $r['done'] && 'on' === sn_note_es_queue()['state'] && 1 === sn_note_es_queue()['user'], 'start, as the person asking' );
$r = $run( array( 'do' => 'start', 'dry_run' => false ) );
ok( false === $r['done'], 'a second start did nothing, and says so' );
ok( is_wp_error( $run( array( 'do' => 'read' ) ) ) && is_wp_error( $run( array( 'do' => 'erase', 'ids' => array( $a ) ) ) ) && is_wp_error( $run( array() ) ), 'no ids, an unknown word or nothing: refused' );
// The posts tool and the write tool take a Spanish note like any other public one; the draft pair does not.
function post_type_exists( $t ) { return in_array( $t, array( 'post', 'sn_note_es', 'revision' ), true ); }
function get_post_type_object( $t ) { return (object) array( 'public' => 'revision' !== $t ); }
require __DIR__ . '/../inc/corpus-inspect.php';
ok( snt_corpus_post_type_allowed( 'sn_note_es' ) && ! snt_corpus_post_type_allowed( 'revision' ), 'sn-posts and sn-apply reach a Spanish note' );
ok( str_contains( (string) file_get_contents( SNT_PATH . 'inc/sn-apply/delete-draft.php' ), "'post' !== (string) \$post->post_type" ) && str_contains( (string) file_get_contents( SNT_PATH . 'inc/sn-apply/create-draft.php' ), "'post_type'    => 'post'" ), 'drafts are made and deleted for English notes only' );
$es = sn_note_es_for( $a );
wp_update_post( wp_slash( array( 'ID' => $es, 'post_content' => str_replace( 'tideo', 'marea', get_post( $es )->post_content ) ) ) );
ok( 'hand' === $act( 'again', $a, true ), 'and what they write counts as an edit by hand' );

// One note is one note.
foreach ( array_keys( $w['posts'] ) as $id ) { if ( 'post' === get_post_type( $id ) && $id !== $a && 'trash' !== get_post_status( $id ) ) { wp_trash_post( $id ); } }
sn_note_es_set_state( $a, 'queued' );
ok( str_contains( $run( array( 'do' => 'start' ) )['what'], 'It would queue 1 note. ' ) && str_contains( $run( array( 'do' => 'stop' ) )['what'], '; 1 note would keep its place.' ), 'a dry run counts one note' );
sn_note_es_stop();
ok( 'Started: 1 note in the queue.' === $run( array( 'do' => 'start', 'dry_run' => false ) )['what'], 'and Start too' );

done();
