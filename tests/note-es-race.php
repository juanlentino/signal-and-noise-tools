<?php
/**
 * Standalone test: what happens to the notes in Spanish while an answer is on
 * its way (inc/note-es-translate-write.php, -work.php, -queue.php). A request
 * waits for minutes and other requests go on: whatever they saved, it stands.
 *
 * $during( $f ) runs $f as another request in the middle of the next answer,
 * and $saving( $f ) while the Spanish note is being saved: the first time it is
 * saved, or the save number $nth.
 *
 * Run: php tests/note-es-race.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
$w = &$GLOBALS['w'];
$w['caps'] = array( 1 => true, 2 => true );
wp_set_current_user( 1 );
$note  = static fn( $n, $status = 'publish', $date = '2026-01-01 10:00:00' ) => wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => $status, 'post_title' => "Note $n", 'post_name' => $n, 'post_excerpt' => 'Short.', 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $n comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => $date, 'post_date_gmt' => $date ) ) );
$set   = static fn( $id, $row ) => wp_update_post( wp_slash( array( 'ID' => $id ) + $row ) );
$words = static fn( $t ) => array( 'post_content' => "<!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph -->" );
$state = static fn( $id ) => sn_note_es_state( $id )['state'];
$tick  = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$during = static function ( callable $f, $then = 'snt_test_spanish', $user = 1 ) use ( &$w ) {
	$w['answer'] = static function ( $c ) use ( &$w, $f, $then, $user ) { $w['answer'] = 'snt_test_spanish'; another_request( $f, $user ); return $then( $c ); };
};
$hold = null;
add_action( 'save_post_sn_note_es', static function () use ( &$hold ) { if ( $hold && 0 === --$hold[1] ) { $f = $hold[0]; $hold = null; another_request( $f ); } }, 99 );
$saving = static function ( callable $f, $nth = 1 ) use ( &$hold ) { $hold = array( $f, $nth ); };
/** An English note, its Spanish one published, and a change that makes the next pass translate it again. */
$pair = static function ( $n ) use ( $note, $set, $words, $tick ) {
	$en = $note( $n ); sn_note_es_queue_note( $en ); $tick();
	$es = sn_note_es_for( $en ); $set( $en, $words( "New words of $n." ) );
	return array( $en, $es );
};
$rate = static fn() => new WP_Error( 'prompt_client_error', 'Too many requests', array( 'status' => 429 ) );
sn_note_es_start();

// ── The Spanish note.
list( $en, $es ) = $pair( 'a' ); $during( static fn() => $set( $es, array( 'post_title' => 'A mano' ) ) ); $tick();
ok( 'A mano' === get_post( $es )->post_title && 'queued' === $state( $en ) && '1' === get_post_meta( $es, '_sn_es_stale', true ), 'edited by hand meanwhile: the edit stays, marked out of date' ); $tick(); ok( 'A mano' === get_post( $es )->post_title && 'done' === $state( $en ) && '' === get_post_meta( $es, '_sn_es_stale', true ), 'next pass brings it in line' );
list( $en, $es ) = $pair( 'b' ); $during( static fn() => $set( $es, array( 'post_status' => 'draft' ) ) ); $tick();
ok( 'draft' === get_post_status( $es ) && 'done' === $state( $en ), 'taken down by hand meanwhile: it stays down' );
list( $en, $es ) = $pair( 'c' ); $during( static fn() => wp_trash_post( $es ) ); $tick();
ok( 'trash' === get_post_status( $es ) && 0 === sn_note_es_any( $en ) && 'done' === $state( $en ), 'moved to the Trash by hand meanwhile: no other one is made' );

// ── The English note.
list( $en, $es ) = $pair( 'd' ); $during( static fn() => $set( $en, array( 'post_status' => 'draft' ) ) ); $tick();
ok( 'draft' === get_post_status( $es ) && '' === $state( $en ), 'the English one withdrawn meanwhile: the Spanish one is off the site' );
$set( $en, array( 'post_status' => 'publish' ) ); $tick();
ok( 'publish' === get_post_status( $es ) && str_contains( get_post( $es )->post_content, 'Newo wordso' ), 'and it comes back with it, with the new text' );
list( $en, $es ) = $pair( 'e' ); $during( static fn() => $set( $en, array( 'post_password' => 'x' ) ) ); $tick();
ok( 'draft' === get_post_status( $es ) && '' === $state( $en ), 'the English one given a password meanwhile: the same' );
$en = $note( 'f' ); sn_note_es_queue_note( $en ); $during( static fn() => $set( $en, array( 'post_status' => 'draft' ) ) ); $tick();
ok( 0 === sn_note_es_any( $en ) && '' === $state( $en ), 'withdrawn during its first translation: no Spanish note is made' );
$en = $note( 'g' ); sn_note_es_queue_note( $en );
$during( static function () use ( &$w, $en ) { unset( $w['posts'][ $en ], $w['meta'][ $en ] ); snt_test_changed(); } ); $tick();
ok( 0 === sn_note_es_any( $en ) && ! isset( $w['meta'][ $en ] ), 'deleted during its first translation: nothing is written' );

$out = array( 'post_status' => 'publish', 'post_date' => '2026-02-02 10:00:00', 'post_date_gmt' => '2026-02-02 10:00:00' );
$en  = $note( 'h', 'future', '2099-01-01 10:00:00' ); sn_note_es_queue_note( $en ); $during( static fn() => $set( $en, $out ) ); $tick();
$es  = sn_note_es_for( $en );
ok( $es > 0 && '2026-02-02 10:00:00' === get_post( $es )->post_date && '' === get_post_meta( $es, '_sn_es_follows', true ), 'a scheduled note that comes out meanwhile: its Spanish one comes out too, with its date' );
$en = $note( 'i', 'future', '2099-01-01 10:00:00' ); sn_note_es_queue_note( $en ); $tick(); $es = sn_note_es_any( $en ); $set( $en, $words( 'New words.' ) );
$during( static function () use ( $set, $en, $es, $out ) { $set( $en, $out ); $set( $es, array( 'post_title' => 'A mano' ) ); } ); $tick();
ok( 'publish' === get_post_status( $es ) && 'A mano' === get_post( $es )->post_title && 'queued' === $state( $en ), 'the same with a Spanish draft edited by hand: it comes out with the edit' ); $tick();

list( $en, $es ) = $pair( 'j' ); $during( static fn() => $set( $en, $words( 'Another text.' ) ) ); $tick();
ok( 'queued' === $state( $en ) && isset( $w['cron']['sn_note_es_tick'] ), 'the English one changed meanwhile: it is queued again' );
$tick();
ok( 'done' === $state( $en ) && str_contains( get_post( $es )->post_content, 'Anothero texto' ), 'and the next pass brings that text' );
$en = $note( 'k' ); sn_note_es_queue_note( $en ); $during( static fn() => $set( $en, $words( 'A better text.' ) ), static fn() => 'No.' ); $tick();
ok( 'queued' === $state( $en ), 'changed while an answer out of shape was on its way: queued, since that failure is about the old text' );
$tick();

// ── The same while the Spanish note is being saved.
$down  = static fn( $id ) => static fn() => $set( $id, array( 'post_status' => 'draft' ) );
$count = static fn() => sn_note_es_queue()['done'];
$en = $note( 'o', 'future', '2099-01-01 10:00:00' ); sn_note_es_queue_note( $en ); $n = $count(); $saving( static fn() => $set( $en, $out ) ); $tick(); $es = sn_note_es_for( $en );
ok( $es > 0 && '2026-02-02 10:00:00' === get_post( $es )->post_date && '' === get_post_meta( $es, '_sn_es_follows', true ), 'a scheduled note that comes out while its Spanish one is saved: that one comes out too, with its date' );
ok( 'done' === $state( $en ) && $n + 1 === $count(), 'and it is counted once' );
foreach ( array( 1 => 'saved', 2 => 'published' ) as $nth => $what ) {
	$en = $note( "p$nth" ); sn_note_es_queue_note( $en ); $saving( $down( $en ), $nth ); $tick(); $es = sn_note_es_any( $en );
	ok( null === $hold && 'draft' === get_post_status( $en ) && $es > 0 && 'draft' === get_post_status( $es ), "the English one withdrawn while its first Spanish one is $what: it is off the site" );
	$set( $en, array( 'post_status' => 'publish' ) );
	ok( $es === sn_note_es_for( $en ), 'and it comes back with it' );
}
list( $en, $es ) = $pair( 'q' ); $saving( $down( $en ) ); $tick();
ok( null === $hold && 'draft' === get_post_status( $es ) && str_contains( get_post( $es )->post_content, 'Newo wordso' ), 'withdrawn while a new text is saved: the same' );
$en = $note( 'r' ); sn_note_es_queue_note( $en ); $saving( static fn() => wp_trash_post( $en ) ); $tick();
$es = get_posts( array( 'post_type' => 'sn_note_es', 'post_status' => 'trash', 'fields' => 'ids', 'meta_key' => SN_LANG_PAIR_META, 'meta_value' => $en ) );
ok( null === $hold && 0 === sn_note_es_any( $en ) && 1 === count( $es ), 'moved to the Trash while its Spanish one is saved: both are there' );
list( $en, $es ) = $pair( 's' ); $saving( static fn() => $set( $en, $words( 'A third text.' ) ) ); $tick();
ok( 'queued' === $state( $en ), 'changed while the Spanish one is saved: queued again' );
$tick();
ok( 'done' === $state( $en ) && str_contains( get_post( $es )->post_content, 'thirdo texto' ), 'and the next pass brings that text' );

// ── The queue.
$en = $note( 'l' ); $last = $note( 'm' ); sn_note_es_queue_note( $en ); sn_note_es_queue_note( $last );
$during( 'sn_note_es_stop' ); $tick();
$q = sn_note_es_queue();
ok( 'stopped' === $q['state'] && ! isset( $w['cron']['sn_note_es_tick'] ) && 1 === count( sn_note_es_ids( 'queued' ) ), 'Stop meanwhile: it holds, and the notes left keep their place' );
do_action( 'admin_init' ); $n = count( $w['asked'] ); $tick();
ok( ! isset( $w['cron']['sn_note_es_tick'] ) && $n === count( $w['asked'] ), 'and nothing books the event again' );
sn_note_es_start(); $during( 'sn_note_es_stop', $rate ); $tick();
$q = sn_note_es_queue();
ok( 'stopped' === $q['state'] && '' === $q['reason'] && 0 === $q['resume_at'], 'Stop while a request that is refused is on its way: it holds, with no reason to wait for' );
sn_note_es_start(); $during( static function () { sn_note_es_stop(); sn_note_es_start(); }, $rate, 2 ); $tick();
ok( 2 === sn_note_es_queue()['user'] && 'on' === sn_note_es_queue()['state'], 'started again by another person meanwhile: it goes on as that person' );
sn_note_es_queue(); another_request( 'sn_note_es_stop' ); sn_note_es_queue_set( array( 'done' => sn_note_es_queue()['done'] ) );
ok( 'stopped' === $w['opt']['sn_note_es_queue']['state'], 'a change to one field of the queue leaves the others as they are stored' );

new_request(); sn_note_es_start(); $done = sn_note_es_queue()['done']; $booked = isset( $w['cron']['sn_note_es_tick'] );
$during( static fn() => wp_schedule_event( 5, 'once', 'publish_future_post' ) ); $tick();
ok( $booked && ! sn_note_es_ids( 'queued' ) && ! isset( $w['cron']['sn_note_es_tick'] ) && isset( $w['cron']['publish_future_post'] ), 'an event that another request booked meanwhile is still booked when ours is taken off' );
ok( $done + 1 === sn_note_es_queue()['done'], 'and the note is counted once' );

// The event. A run of the site's jobs stores the whole list of events as it was when that run began, with its own next round in it.
$round = static function () { new_request(); wp_set_current_user( 0 ); do_action( 'sn_schedule_reconcile' ); new_request(); wp_set_current_user( 1 ); };
$round();
ok( ! isset( $w['cron']['sn_note_es_tick'] ), 'with no note waiting, the round of the five-minute job books nothing' );
wp_next_scheduled( 'any' ); another_request( static fn() => $set( $en, $words( 'The fourth text.' ) ) ); $booked = isset( $w['cron']['sn_note_es_tick'] );
wp_schedule_event( 5, 'sn_five_minutes', 'sn_schedule_reconcile' );
ok( $booked && ! isset( $w['cron']['sn_note_es_tick'] ) && 'queued' === $state( $en ), 'an English note saved while the jobs run: it is queued, and the list is stored without the event' );
$round();
ok( isset( $w['cron']['sn_note_es_tick'] ), 'the next round of the five-minute job books it again, with nobody on an admin page' );
$at = $w['cron']['sn_note_es_tick']; $w['queries'] = 0; $round();
ok( $at === $w['cron']['sn_note_es_tick'] && 0 === $w['queries'], 'with the event booked that round moves nothing and looks no notes up' );
$w['cron'] = array(); new_request();
ok( 'running' === sn_note_es_start() && isset( $w['cron']['sn_note_es_tick'] ), 'Start on a queue that runs without its event: booked again' );
sn_note_es_stop(); $round();
ok( ! isset( $w['cron']['sn_note_es_tick'] ), 'a queue that was stopped stays without it' );
sn_note_es_start(); $tick();
ok( 'done' === $state( $en ) && ! isset( $w['cron']['sn_note_es_tick'] ), 'then the note is brought up to date and the event goes' );

$en = $note( 'one' ); sn_note_es_queue_note( $en ); new_request(); get_option( 'sn_note_es_lock' );
another_request( static fn() => update_option( 'sn_note_es_lock', time() - 1 ) ); $n = count( $w['asked'] ); sn_note_es_tick(); new_request();
ok( $n === count( $w['asked'] ) && 'queued' === $state( $en ) && isset( $w['opt']['sn_note_es_lock'] ), 'two passes at the same moment: one works, the other leaves' );
unset( $w['opt']['sn_note_es_lock'] ); $tick();

$en = $note( 'n' ); sn_note_es_queue_note( $en ); $theirs = time() + 5;
$during( static function () use ( &$w, $theirs ) { $w['opt']['sn_note_es_lock'] = $theirs; } ); $tick();
ok( $theirs === ( $w['opt']['sn_note_es_lock'] ?? 0 ), 'a pass that was taken over leaves the lock of the one that took it' );
done();
