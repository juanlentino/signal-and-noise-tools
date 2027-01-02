<?php
/**
 * Standalone test: the Spanish note follows its English one
 * (inc/note-es-translate-follow.php): scheduling, publishing, changing,
 * withdrawing, the Trash and back.
 *
 * Run: php tests/note-es-follow.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
$w = &$GLOBALS['w'];
$w['caps'][1] = true; wp_set_current_user( 1 );
$note  = static fn( $name, $status, $date ) => wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => $status, 'post_title' => "Note $name", 'post_name' => $name, 'post_excerpt' => 'Short.', 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $name comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => $date, 'post_date_gmt' => $date ) ) );
$set   = static fn( $id, $row ) => wp_update_post( wp_slash( array( 'ID' => $id ) + $row ) );
$state = static fn( $id ) => sn_note_es_state( $id )['state'];
$tick  = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$text  = static fn( $words ) => array( 'post_content' => "<!-- wp:paragraph -->\n<p>$words</p>\n<!-- /wp:paragraph -->" );

$early = $note( 'early', 'publish', '2026-01-01 10:00:00' );
ok( '' === $state( $early ), 'before the first Start a new note is not queued' );
sn_note_es_start(); $tick();
ok( 'done' === $state( $early ), 'Start takes it' );

// Scheduled, then published.
$s = $note( 'sched', 'future', '2099-01-01 10:00:00' );
ok( 'queued' === $state( $s ), 'scheduling a note queues it' );
$tick(); $es = sn_note_es_any( $s );
ok( $es && 'draft' === get_post_status( $es ) && 'done' === $state( $s ), 'its Spanish note waits as a draft' );
$GLOBALS['w']['posts'][ $s ]['post_date_gmt'] = $GLOBALS['w']['posts'][ $s ]['post_date'] = '2026-01-02 10:00:00'; new_request();
wp_set_current_user( 0 ); $set( $s, array( 'post_status' => 'publish' ) ); wp_set_current_user( 1 );
ok( $es === sn_note_es_for( $s ) && '2026-01-02 10:00:00' === get_post( $es )->post_date, 'and publishes in the same request, with the same date' );
ok( abs( time() - (int) get_post_meta( $es, '_sn_es_out_at', true ) ) < 60 && sn_note_es_open_since( $es ) === (int) get_post_meta( $es, '_sn_es_out_at', true ), 'and when it went out is written down' );
ok( 'done' === $state( $s ), 'nothing is translated twice' );

// Published at once.
$p = $note( 'now', 'publish', '2026-01-03 10:00:00' );
ok( 'queued' === $state( $p ) && 0 === sn_note_es_for( $p ), 'publishing without scheduling queues it' );
$tick();
ok( sn_note_es_for( $p ) > 0, 'and its Spanish note publishes when it is done' );
$d = $note( 'draft', 'draft', '2026-01-04 10:00:00' );
ok( '' === $state( $d ), 'a draft is not queued' );

// Published while the scheduled translation is out of date: the old text does not go out.
$o = $note( 'old', 'future', '2099-01-01 10:00:00' ); $tick(); $oe = sn_note_es_any( $o );
sn_note_es_stop(); $set( $o, $text( 'Another tide altogether.' ) );
$GLOBALS['w']['posts'][ $o ]['post_date_gmt'] = '2026-01-05 10:00:00'; new_request(); $set( $o, array( 'post_status' => 'publish' ) );
ok( 'queued' === $state( $o ) && 'draft' === get_post_status( $oe ), 'changed after its translation: it waits for the new one' );
sn_note_es_start(); $tick();
ok( $oe === sn_note_es_for( $o ) && str_contains( get_post( $oe )->post_content, 'Anothero tideo' ), 'and publishes with it' );

// Changes.
$n = count( $w['asked'] ); $set( $p, array( 'post_author' => 3 ) );
ok( 'done' === $state( $p ), 'saved with the same text: nothing to do' );
$set( $p, $text( 'The tide goes out.' ) );
ok( 'queued' === $state( $p ) && sn_note_es_for( $p ) > 0, 'another text: queued again; the Spanish note stays up meanwhile' );
$tick();
update_post_meta( $p, '_sn_seo_title', 'Tides' );
ok( 'queued' === $state( $p ), 'another search title too' );
$tick();
$pe = sn_note_es_for( $p );
$set( $pe, array( 'post_title' => 'La marea' ) );
$set( $p, $text( 'The tide stands still.' ) );
ok( 'queued' === $state( $p ) && '1' === get_post_meta( $pe, '_sn_es_stale', true ) && 'La marea' === get_post( $pe )->post_title, 'the Spanish one was edited by hand: marked out of date, and queued' );
$set( $p, $text( 'The tide goes out.' ) ); update_post_meta( $p, '_sn_seo_title', 'Tides' );
ok( '' === get_post_meta( $pe, '_sn_es_stale', true ), 'the English went back to the text it was made from: no longer out of date' ); $n = count( $w['checked'] ?? array() ) + count( $w['asked'] ); $tick(); ok( 'done' === $state( $p ) && $n === count( $w['checked'] ?? array() ) + count( $w['asked'] ), 'and its place in the queue costs nothing' );

// A failed note is tried again when it changes, not at every save.
$w['answer'] = static fn() => 'No.';
$f = $note( 'fails', 'publish', '2026-01-06 10:00:00' ); $tick();
$set( $f, array( 'post_author' => 3 ) );
ok( 'failed' === $state( $f ), 'failed: a save with the same text asks nothing' );
$set( $f, $text( 'A better text.' ) );
ok( 'queued' === $state( $f ), 'another text: queued again' );
$w['answer'] = 'snt_test_spanish'; $tick();

// Withdrawn and back.
$fe = sn_note_es_for( $f );
$set( $f, array( 'post_status' => 'draft' ) );
ok( 'draft' === get_post_status( $fe ), 'the English note leaves the site: the Spanish one goes back to draft' );
$set( $f, array( 'post_status' => 'publish' ) );
ok( $fe === sn_note_es_for( $f ), 'and comes back with it' );
$set( $f, array( 'post_password' => 'secret' ) );
ok( 'draft' === get_post_status( $fe ), 'a password on the English note withdraws the Spanish one' );
$set( $f, array( 'post_password' => '' ) );
ok( $fe === sn_note_es_for( $f ), 'and taking it off brings it back' );
wp_trash_post( $f );
ok( 'trash' === get_post_status( $fe ), 'the Trash follows the Trash' );
$n = count( $w['posts'] ); do_action( 'before_delete_post', $f, get_post( $f ) ); unset( $w['posts'][ $f ] );
ok( $n - 1 === count( $w['posts'] ) && 'trash' === get_post_status( $fe ), 'deleting the English note deletes no Spanish one' );
$g = $note( 'gone', 'publish', '2026-01-07 09:00:00' ); $tick(); $ge = sn_note_es_for( $g );
do_action( 'before_delete_post', $ge, get_post( $ge ) );
ok( $ge > 0 && 'publish' === get_post_status( $ge ), 'deleting a Spanish note is about that one only' );
do_action( 'before_delete_post', $g, get_post( $g ) ); unset( $w['posts'][ $g ], $w['meta'][ $g ] ); new_request();
ok( 'draft' === get_post_status( $ge ), 'an English note deleted without the Trash: its Spanish one leaves the site, as a draft' );
$t = $note( 'back', 'publish', '2026-01-07 10:00:00' ); $tick(); $te = sn_note_es_for( $t );
wp_trash_post( $t ); wp_untrash_post( $t );
ok( 'draft' === get_post_status( $te ), 'out of the Trash as a draft, as core does' );
$set( $t, array( 'post_status' => 'publish' ) );
ok( $te === sn_note_es_for( $t ) && 'done' === $state( $t ), 'and published with its English note, with no new request' );

// What a person did to the Spanish note stays.
$set( $te, array( 'post_status' => 'draft' ) );
$set( $t, array( 'post_author' => 3 ) ); $set( $t, array( 'post_status' => 'draft' ) ); $set( $t, array( 'post_status' => 'publish' ) );
ok( 'draft' === get_post_status( $te ), 'withdrawn by hand: it does not come back by itself' );
wp_trash_post( $te );
$set( $t, $text( 'One more text.' ) );
ok( 'queued' !== $state( $t ) && ! in_array( $t, sn_note_es_pending(), true ), 'moved to the Trash by hand: it is not made again' );
$set( $t, array( 'post_status' => 'draft' ) ); $set( $t, array( 'post_status' => 'publish' ) );
ok( 'trash' === get_post_status( $te ), 'nor taken out of it' );

// A Spanish note that a person scheduled is on its way to the site too.
$far = array( 'post_date' => '2099-01-01 10:00:00', 'post_date_gmt' => '2099-01-01 10:00:00' );
$out = array( 'post_status' => 'publish', 'post_password' => '', 'post_date' => '2026-01-09 10:00:00', 'post_date_gmt' => '2026-01-09 10:00:00' );
$k9 = $note( 'far', 'publish', '2026-01-08 10:00:00' ); $tick(); $k9e = sn_note_es_for( $k9 ); $set( $k9e, array( 'post_status' => 'future' ) + $far ); $set( $k9, array( 'post_author' => 4 ) );
ok( $k9e > 0 && 'future' === get_post_status( $k9e ) && '2099-01-01 10:00:00' === get_post( $k9e )->post_date_gmt, 'put off by hand: it keeps the date it was given when its English note is saved' );
foreach ( array( 'goes back to draft' => array( 'post_status' => 'draft' ), 'gets a password' => array( 'post_password' => 'secret' ), 'moves to a later date' => array( 'post_date' => '2099-06-01 10:00:00', 'post_date_gmt' => '2099-06-01 10:00:00' ), 'goes to the Trash' => null ) as $what => $row ) {
	$h = $note( sanitize_title( $what ), 'future', $far['post_date'] ); $tick(); $he = sn_note_es_any( $h );
	$set( $he, array( 'post_status' => 'publish' ) ); $was = get_post_status( $he );
	$row ? $set( $h, $row ) : wp_trash_post( $h );
	ok( 'future' === $was && ( $row ? 'draft' : 'trash' ) === get_post_status( $he ), "scheduled by hand, and its English note $what: it does not come out alone" );
	if ( ! $row ) { wp_untrash_post( $h ); }
	$set( $h, $out );
	ok( $he === sn_note_es_for( $h ) && '2026-01-09 10:00:00' === get_post( $he )->post_date, 'it comes out with its English note, with its date' );
}
foreach ( array( 'withdrawn' => static fn( $id ) => $set( $id, array( 'post_status' => 'draft' ) ), 'thrown away' => static function ( $id ) { wp_trash_post( $id ); wp_untrash_post( $id ); } ) as $what => $do ) {
	$h = $note( 'put off ' . $what, 'publish', '2026-01-09 10:00:00' ); $tick(); $he = sn_note_es_for( $h ); $set( $he, array( 'post_status' => 'future' ) + $far );
	$do( $h ); $was = get_post_status( $he ); $set( $h, array( 'post_status' => 'publish' ) );
	ok( $he > 0 && 'draft' === $was && 'draft' === get_post_status( $he ), "put off by hand after it was out, and its English note $what and back: it does not come out before its time" );
}
$h = $note( 'erased', 'future', $far['post_date'] ); $tick(); $he = sn_note_es_any( $h ); $set( $he, array( 'post_status' => 'publish' ) );
do_action( 'before_delete_post', $h, get_post( $h ) ); unset( $w['posts'][ $h ], $w['meta'][ $h ] ); new_request();
ok( 'draft' === get_post_status( $he ), 'scheduled by hand, and its English note deleted: a draft' );

// Two Spanish notes of one original leave the site together.
$b = $note( 'both', 'publish', '2026-01-10 10:00:00' ); $tick(); $b1 = sn_note_es_for( $b );
$b2 = sn_note_es_save( array( 'post_type' => 'sn_note_es', 'post_status' => 'publish', 'post_title' => 'Otra', 'post_date' => '2026-01-10 10:00:00', 'post_date_gmt' => '2026-01-10 10:00:00', 'meta_input' => array( SN_LANG_PAIR_META => $b ) ) );
$set( $b, array( 'post_status' => 'draft' ) );
ok( array( 'draft', 'draft' ) === array( get_post_status( $b1 ), get_post_status( $b2 ) ), 'both go back to draft' );

// The date follows as well.
$k = $note( 'moved', 'publish', '2026-01-11 10:00:00' ); $tick(); $ke = sn_note_es_for( $k ); $asked = count( $w['asked'] );
$set( $k, array( 'post_date' => '2025-12-01 10:00:00', 'post_date_gmt' => '2025-12-01 10:00:00' ) );
ok( '2025-12-01 10:00:00' === get_post( $ke )->post_date && '2025-12-01 10:00:00' === get_post( $ke )->post_date_gmt && $ke === sn_note_es_for( $k ), 'another date on a published note: its Spanish one gets it' );
ok( $asked === count( $w['asked'] ) && 'done' === $state( $k ) && ! sn_note_es_hand_edited( $ke ), 'and nothing is translated for it' );
$k = $note( 'later-on', 'future', $far['post_date'] ); $tick(); $ke = sn_note_es_any( $k );
$set( $k, array( 'post_date' => '2099-06-01 10:00:00', 'post_date_gmt' => '2099-06-01 10:00:00' ) );
ok( '2099-06-01 10:00:00' === get_post( $ke )->post_date_gmt && 'draft' === get_post_status( $ke ), 'a draft that waits gets it too' );

// Withdrawn while it waits in the queue, and back: the queue runs again.
$c = $note( 'waits', 'publish', '2026-01-12 10:00:00' ); $set( $c, array( 'post_status' => 'draft' ) ); $tick();
ok( false === wp_next_scheduled( 'sn_note_es_tick' ) && 'queued' === $state( $c ), 'withdrawn in the queue: no work, no event' );
$set( $c, array( 'post_status' => 'publish' ) );
ok( false !== wp_next_scheduled( 'sn_note_es_tick' ), 'published again: the event is there' );
$tick(); ok( sn_note_es_for( $c ) > 0, 'and it is translated' );
$ce = sn_note_es_for( $c ); sn_note_es_act( $c ); $set( $c, array( 'post_status' => 'draft' ) ); $tick(); $set( $c, array( 'post_status' => 'publish' ) );
ok( 'queued' === $state( $c ) && false !== wp_next_scheduled( 'sn_note_es_tick' ), 'the same for one that is translated again' );

// Without the theme nothing moves toward the public.
$w['theme'] = false;
$q = $note( 'later', 'publish', '2026-01-08 10:00:00' );
ok( '' === $state( $q ), 'a theme that cannot draw them: not queued' );
$set( $p, array( 'post_status' => 'draft' ) );
ok( 'draft' === get_post_status( $pe ), 'withdrawing works all the same' );
done();
