<?php
/**
 * Standalone test: the queue of the notes in Spanish
 * (inc/note-es-translate-queue.php). One note at a time from wp-cron, newest
 * first, as the person who pressed Start; it holds with a reason and goes on by
 * itself; a request that stops half way is taken over; nothing that failed is
 * ever called done.
 *
 * Run: php tests/note-es-queue.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/../inc/cron-dashboard.php';
require __DIR__ . '/../inc/cron-report-failure.php'; // the job history stores a run as failed with what is reported here.
$w = &$GLOBALS['w'];
$w['caps'][1] = true;
$note = static function ( $day, $status = 'publish' ) { return wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => $status, 'post_title' => "Note of $day", 'post_name' => "note-$day", 'post_excerpt' => 'Short.', 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $day comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => "$day 10:00:00", 'post_date_gmt' => "$day 13:00:00" ) ) ); };
$state = static fn( $id ) => sn_note_es_state( $id )['state'];
$tick  = static function () { new_request(); wp_set_current_user( 0 ); snt_cron_take_failures(); sn_note_es_tick(); new_request(); };
$later = static function () use ( &$w ) { $w['opt']['sn_note_es_queue']['resume_at'] = time() - 1; };

$a = $note( '2026-01-01' ); $b = $note( '2026-02-02' ); $c = $note( '2099-05-05', 'future' ); $d = $note( '2099-03-03', 'future' );

// Nothing starts by itself.
sn_note_es_arm(); $tick();
ok( array() === $w['cron'] && ! $w['asked'] && '' === $state( $a ), 'before the first Start nothing is queued, scheduled or asked' );
ok( 4 === count( sn_note_es_pending() ), 'and the four notes without a Spanish one are counted' );

wp_set_current_user( 1 );
$r = sn_note_es_start();
ok( 'started' === $r && 'queued' === $state( $a ) && 'queued' === $state( $d ) && isset( $w['cron']['sn_note_es_tick'] ), 'Start queues every one of them and books the event' );
ok( 'running' === sn_note_es_start(), 'a second Start says it already runs' );

$tick();
ok( 'done' === $state( $b ) && 'queued' === $state( $a ) && sn_note_es_for( $b ) > 0 && 1 === count( $w['asked'] ), 'one tick, one note: the newest published one' );
ok( '' === snt_cron_take_failures(), 'and its run is a good one in the job history' );
ok( 1 === $w['asked'][0]['user'] && 1 === $w['checked'][0]['user'] && 0 === get_current_user_id(), 'asked as the person who pressed Start; the request goes back to nobody' );
$tick();
ok( 'done' === $state( $a ), 'then the one before it' );
$tick();
ok( 'done' === $state( $d ) && 'queued' === $state( $c ) && 0 === sn_note_es_for( $d ) && sn_note_es_any( $d ) > 0, 'then the scheduled ones, the next to publish first, as drafts' );
$tick();
ok( 'done' === $state( $c ) && ! isset( $w['cron']['sn_note_es_tick'] ), 'with nothing left the event is taken off' );
$n = count( $w['asked'] ); $tick();
ok( $n === count( $w['asked'] ), 'and a late tick asks nothing' );

// A hold: the reason is kept, nothing is lost, it goes on by itself.
$hold = static function ( $label, $code, $set, $unset, $day ) use ( &$w, $note, $state, $tick, $later ) {
	$id = $note( $day ); sn_note_es_queue_note( $id );
	$set(); $n = count( $w['asked'] ); $tick();
	$q = sn_note_es_queue();
	ok( 'queued' === $state( $id ) && 0 === sn_note_es_any( $id ) && 'on' === $q['state'] && '' !== $q['reason'] && $q['resume_at'] >= time() + 14 * 60, "$label: the queue holds with the reason; the note stays queued" );
	ok( $q['reason'] === snt_cron_take_failures(), "$label: that run is a failed one, with the reason" );
	$unset(); $n = count( $w['asked'] ); $tick();
	ok( $n === count( $w['asked'] ), "$label: until its time comes nothing is asked" );
	ok( $q['reason'] === snt_cron_take_failures(), "$label: and each of those runs is a failed one too" );
	$later(); $tick();
	ok( '' === snt_cron_take_failures(), "$label: the run that works is a good one" );
	ok( 'done' === $state( $id ) && '' === sn_note_es_queue()['reason'] && 0 === sn_note_es_queue()['fails'], "$label: then it goes on by itself" );
};
$hold( 'the feature is off', 'sn_note_es_off', static function () use ( &$w ) { $w['ability'] = false; }, static function () use ( &$w ) { $w['ability'] = true; }, '2026-03-01' );
$hold( 'the budget is spent', 'snt_ai_over_budget', static function () use ( &$w ) { $w['budget'] = 5; $w['month'] = 5; }, static function () use ( &$w ) { $w['budget'] = 0; }, '2026-03-02' );
$hold( 'a rate limit', 'prompt_client_error', static function () use ( &$w ) { $w['answer'] = static fn() => new WP_Error( 'prompt_client_error', 'Too many requests', array( 'status' => 429 ) ); }, static function () use ( &$w ) { $w['answer'] = 'snt_test_spanish'; }, '2026-03-03' );
$hold( 'the person can no longer edit', 'sn_note_es_user', static function () use ( &$w ) { $w['caps'][1] = false; }, static function () use ( &$w ) { $w['caps'][1] = true; }, '2026-03-04' );
$hold( 'the theme cannot draw them', 'sn_note_es_theme', static function () use ( &$w ) { $w['theme'] = false; }, static function () use ( &$w ) { $w['theme'] = true; }, '2026-03-05' );

// The wait grows and has a ceiling.
$x = $note( '2026-03-06' ); sn_note_es_queue_note( $x );
$w['answer'] = static fn() => new WP_Error( 'prompt_network_error', '' );
$waits = array();
foreach ( range( 1, 8 ) as $i ) { $later(); $tick(); $waits[] = (int) round( ( sn_note_es_queue()['resume_at'] - time() ) / 60 ); }
ok( array( 15, 30, 60, 120, 240, 360, 360, 360 ) === $waits, 'the wait doubles from 15 minutes up to six hours' );
ok( 'queued' === $state( $x ) && str_contains( sn_note_es_queue()['reason'], 'prompt_network_error' ), 'with no other note to compare it stays queued, and an error without words shows its code' );
// Another note goes first, and when that one works the first is the problem.
$y = $note( '2026-02-20' ); sn_note_es_queue_note( $y );
$w['answer'] = static fn( $c ) => str_contains( $c, '2026-03-06' ) ? new WP_Error( 'prompt_client_error', 'Bad request', array( 'status' => 400 ) ) : snt_test_spanish( $c );
$later(); $tick();
ok( 'done' === $state( $y ) && 'queued' === $state( $x ), 'a note that was refused gives way to the others' );
$later(); $tick();
ok( 'failed' === $state( $x ) && 'Bad request' === sn_note_es_state( $x )['reason'] && '' === sn_note_es_queue()['reason'], 'refused again while others pass: that note failed, with its reason, and the queue goes on' );
$w['answer'] = 'snt_test_spanish';

// A failure of the note itself.
$bad = $note( '2026-03-07' ); $good = $note( '2026-02-07' ); sn_note_es_queue_note( $bad ); sn_note_es_queue_note( $good );
$w['answer'] = static fn( $c ) => str_contains( $c, '2026-03-07' ) ? 'No.' : snt_test_spanish( $c );
$tick();
$s = sn_note_es_state( $bad );
ok( 'failed' === $s['state'] && str_contains( $s['reason'], 'out of shape' ) && abs( time() - $s['at'] ) < 5 && 0 === sn_note_es_any( $bad ), 'an answer out of shape: failed, with the reason and the time, and no Spanish note' );
ok( $s['reason'] === snt_cron_take_failures(), 'the run says so too' );
$tick();
ok( 'done' === $state( $good ) && '' === snt_cron_take_failures(), 'and the next note follows, in a good run' );
$w['answer'] = 'snt_test_spanish';

// Alone in the queue there is no other note to compare it with: twelve answers, two days, and it is called failed.
$z = $note( '2026-03-10' ); sn_note_es_queue_note( $z );
$again = static function ( $times, $status ) use ( &$w, $later, $tick ) { $w['answer'] = static fn() => new WP_Error( 'prompt_client_error', 'Bad request', array( 'status' => $status ) ); while ( $times-- ) { $later(); $tick(); } };
$again( 15, 429 );
ok( 'queued' === $state( $z ) && 0 === sn_note_es_state( $z )['tries'], 'a refusal about the site is never counted against the note' );
$again( 11, 400 );
ok( 'queued' === $state( $z ) && isset( $w['cron']['sn_note_es_tick'] ), 'alone, refused eleven times: it is still tried' );
$n = count( $w['asked'] ); $again( 5, 400 );
ok( 'failed' === $state( $z ) && 'Bad request' === sn_note_es_state( $z )['reason'] && $n + 1 === count( $w['asked'] ) && ! isset( $w['cron']['sn_note_es_tick'] ) && '' === sn_note_es_queue()['reason'], 'the twelfth time: failed, with its reason, and nothing more is asked' );
$w['answer'] = 'snt_test_spanish';

// A request that stops half way.
$k = $note( '2026-03-08' ); sn_note_es_queue_note( $k );
$w['opt']['sn_note_es_lock'] = time() - 60; update_post_meta( $k, '_sn_es_state', 'working' );
$n = count( $w['asked'] ); $tick();
ok( $n === count( $w['asked'] ) && 'working' === $state( $k ), 'another request is at work: this one does nothing' );
foreach ( array( 1, 2 ) as $i ) {
	$w['opt']['sn_note_es_lock'] = time() - 3 * 3600; update_post_meta( $k, '_sn_es_state', 'working' ); update_post_meta( $k, '_sn_es_state_info', array( 'tries' => $i, 'at' => 1 ) );
	$w['theme'] = false; $w['opt']['sn_note_es_queue']['resume_at'] = 0; $tick(); $w['theme'] = true;
	ok( 'queued' === $state( $k ) && ! isset( $w['opt']['sn_note_es_lock'] ), "stopped half way $i of 3: an old lock is taken over and the note is queued again" );
}
$w['opt']['sn_note_es_lock'] = time() - 3 * 3600; update_post_meta( $k, '_sn_es_state', 'working' ); update_post_meta( $k, '_sn_es_state_info', array( 'tries' => 3, 'at' => 1 ) );
$later(); $tick();
ok( 'failed' === $state( $k ) && str_contains( sn_note_es_state( $k )['reason'], '3 times' ), 'three times: failed, and it says so' );

// Stop and Start.
$m = $note( '2026-03-09' ); sn_note_es_queue_note( $m );
sn_note_es_stop();
$n = count( $w['asked'] ); $tick();
ok( 'stopped' === sn_note_es_queue()['state'] && ! isset( $w['cron']['sn_note_es_tick'] ) && $n === count( $w['asked'] ) && 'queued' === $state( $m ), 'Stop: the event goes, the note keeps its place' );
wp_set_current_user( 1 );
ok( 'started' === sn_note_es_start() && 'queued' === $state( $k ) && 'queued' === $state( $bad ), 'Start again: it goes on, with the failed ones too' );
sn_note_es_hold( new WP_Error( 'x', 'A reason' ) );
ok( 'started' === sn_note_es_start() && 0 === sn_note_es_queue()['resume_at'], 'Start during a hold: tried now' );
$w['theme'] = false;
ok( 'theme' === sn_note_es_start(), 'a theme that cannot draw them: Start says so' );
$w['theme'] = true; $w['ability'] = false;
ok( 'off' === sn_note_es_start(), 'the feature switched off: Start says so' );
$w['ability'] = true;

// The event and an admin page.
do_action( 'admin_init' ); // The first one after an update looks at the titles and addresses, once.
new_request(); $w['queries'] = 0; do_action( 'admin_init' );
ok( isset( $w['cron']['sn_note_es_tick'] ) && 0 === $w['queries'], 'with the event booked an admin page looks no notes up' );
$w['cron'] = array(); new_request(); do_action( 'admin_init' );
ok( isset( $w['cron']['sn_note_es_tick'] ), 'an event that got lost is booked again by the next admin page' );

// Cron health counts from the first round of a job that was booked again (snt_cron_health_model()).
$first = static fn() => $GLOBALS['w']['opt']['snt_cron_first_rounds']['sn_note_es_tick'] ?? 0;
function wp_get_schedule( $h, $a = array() ) { return wp_next_scheduled( $h ) ? 'sn_five_minutes' : false; }
function wp_get_schedules() { return array( 'sn_five_minutes' => array( 'interval' => 5 * MINUTE_IN_SECONDS ) ); }
$late  = static function ( $now ) { new_request(); return array_column( snt_cron_health_summary_impl( $now )['overdue'], 'overdue_by', 'job' )['sn_note_es_tick'] ?? null; };
$w['opt'][ 'snt_cron_last_fired_' . md5( 'sn_note_es_tick' ) ] = time() - 16 * HOUR_IN_SECONDS;
$round = $first();
ok( $round > time() && $round === $w['cron']['sn_note_es_tick'], 'the booking records when its first round is due' );
ok( null === $late( time() ) && null === $late( $round + 300 ) && 301 === $late( $round + 301 ), 'booked again 16 hours after its last run: late once that round is missed by more than one interval' );
$w['opt']['snt_cron_first_rounds']['sn_note_es_tick'] = $round -= 10800; new_request(); sn_note_es_arm();
ok( $round === $first() && 10740 === $late( $round + 10740 ), 'three hours on, with no run finished and the next one ahead: asking for the event again moves nothing, and it is late' );
$w['cron'] = array(); $w['opt']['snt_cron_first_rounds']['sn_note_es_tick'] = 1; new_request(); sn_note_es_arm();
ok( $w['cron']['sn_note_es_tick'] === $first(), 'booked again: the new first round is recorded' );

$w['opt']['sn_note_es_queue']['state'] = 'stopped'; $tick();
ok( ! isset( $w['cron']['sn_note_es_tick'] ), 'a pass that finds the queue stopped takes the event off' );
ok( ( 2 + SN_NOTE_ES_RETRIES + ( 2 + 3 ) * 2 ) * SN_NOTE_ES_WAIT < SN_NOTE_ES_TTL, 'the lock lasts longer than a long note at its slowest: two requests, its retries, and two and three parts of the two readings, each asked twice' );
done();
