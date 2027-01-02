<?php
/**
 * Standalone test: what the follower of the English notes leaves for a person,
 * and what a person's own save, or move to the Trash, of a Spanish one does
 * (inc/note-es-translate-follow.php, -page.php, -state.php and the screens).
 *
 * Run: php tests/note-es-person.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return ( $in * 4 + $out * 20 ) / 1e6; }
function add_meta_box( ...$a ) { $GLOBALS['boxes'][] = $a; }
function get_edit_post_link( $id ) { return 'https://example.test/edit/' . ( is_object( $id ) ? $id->ID : $id ); }
require __DIR__ . '/lib/note-es-edited.php';
$w['pages'] = true; $w['set']['indexnow.enabled'] = true; update_option( SN_INDEXNOW_KEY_OPT, str_repeat( 'a', 32 ) );
$B2     = str_replace( 'ten', 'twelve', $B ); $b2 = str_replace( 'diez', 'doce', $b );
$listed = static fn( $es ) => array_column( (array) ( get_post_meta( $es, '_sn_es_unapplied', true ) ?: array() ), 'reason' );
$first  = static function () { new_request(); do_action( 'admin_init' ); new_request(); };
$lost   = static function ( $name ) use ( $make, $set, $tick, $p, $A, $B, $B2, $C, $a, $b, $c ) { // One whose passages cannot be placed.
	list( $en, $es ) = $make( $name, $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( 'Un párrafo de más.' ) . $p( $c ) );
	$set( $en, $p( $A ) . $p( $B2 ) . $p( $C ) ); $tick(); return array( $en, $es );
};
$calm   = static function () use ( &$w ) { foreach ( array( 'queued', 'working', 'failed' ) as $is ) { foreach ( sn_note_es_ids( $is ) as $id ) { sn_note_es_set_state( $id, 'done' ); } } sn_note_es_queue_set( array( 'state' => 'on', 'resume_at' => 0, 'reason' => '' ) ); $w['still'] = null; }; // The cases before are over.
$first();

echo "Group: the Trash is no save\n";
list( $en, $es ) = $lost( 'thrown' ); $was = $state( $en ); $n = $count();
wp_trash_post( $es ); $tick();
ok( 'failed' === $was && 'failed' === $state( $en ) && $n === $count() && 0 === sn_note_es_any( $en ), 'one that could not be placed goes to the Trash by hand: nothing is asked and none is made in its place' );
$calm(); list( $en, $es ) = $make( 'both', $p( 'Up we go now.' ) . $p( 'Down it is.' ) . $p( $A ), $p( 'Va para abajo.' ) . $p( 'Ahora arriba.' ) . $p( $a ) );
$set( $en, $p( 'Down it is.' ) . $p( 'Up we go now.' ) . $p( $A ) ); $tick(); $n = $count(); // Moved in both, and nothing to tell it by.
wp_trash_post( $en ); wp_untrash_post( $en ); wp_update_post( array( 'ID' => $en, 'post_status' => 'publish' ) ); $tick();
ok( $stale( $es ) && 'failed' === $state( $en ) && $n === $count(), 'the English one goes to the Trash and comes back: nobody put the Spanish in order, so it still waits for that' );
$calm(); list( $en, $es ) = $make( 'engine', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, $b2 ); $tick(); $w['still'] = null; // This engine saved it, in this request.
$set( $en, $p( $A ) . $p( $B ) . $p( $C ) . $p( 'One more, about the pier at night.' ) ); sn_note_es_set_state( $en, 'failed', array( 'hash' => sn_note_es_hash( $en ) ) ); sn_note_es_save( array( 'ID' => $es, 'post_name' => 'otra' ) ); wp_trash_post( $es );
ok( 'failed' === $state( $en ), 'and the same after the engine has saved it in the same request' );

$calm();
echo "\nGroup: what there is to look at\n";
list( $en, $es ) = $make( 'doubt', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
$before = array( sn_note_es_state_words( $es ), sn_note_es_facts()['look'] ?? null );
$set( $en, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, array( 'is' => 'changed', 'text' => 'Otro' ) ); $tick(); $w['still'] = null;
ok( array( 'Edited by hand', 0 ) === $before && 'Edited by hand, with 1 text to look at' === sn_note_es_state_words( $es ) && 1 === count( $listed( $es ) ), 'the list of notes says that there is one' );
$f = sn_note_es_facts(); ok( 1 === ( $f['look'] ?? 0 ) && array( array( 'id' => $es, 'title' => get_post( $es )->post_title ) ) === ( $f['look_at'] ?? null ) && array( array( 'label' => 'With a text to look at', 'value' => '1' ) ) === array_values( array_filter( sn_note_es_card_rows( $f ), static fn( $r ) => str_contains( $r['label'], 'look at' ) ) ), 'the card counts it' );
ok( str_contains( sn_note_es_status_line( $f ), '1 note has a text for you to look at' ), 'and its sentence says so' );
$n = $count(); wp_update_post( wp_slash( array( 'ID' => $es, 'post_title' => 'Una nota sobre el invierno' ) ) );
ok( array() === $listed( $es ) && 'Edited by hand' === sn_note_es_state_words( $es ) && 'Note doubt' === ( get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true )['fields']['title'] ?? '' ), 'a person corrects it: the list is empty, and that title is known from now on' );
$set( $en, $p( $A ) . $p( $B ) ); $w['checked'] = array(); $tick(); ok( ! str_contains( $w['checked'][0]['prompt'] ?? '', 'Note doubt' ) && array() === $listed( $es ) && 'done' === $state( $en ), 'the next change does not ask about it again' );
update_post_meta( $es, '_sn_es_unapplied', array( array( 'n' => 1, 'reason' => 'x' ) ) ); wp_update_post( array( 'ID' => $es ) );
ok( array() === $listed( $es ), 'saved as it is: that is an answer too' );
update_post_meta( $es, '_sn_es_unapplied', array( array( 'n' => 1, 'reason' => 'x' ) ) ); $set( $en, $p( $A ) . $p( $B2 ) ); $more = get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true ); wp_update_post( array( 'ID' => $es ) );
ok( array() === $listed( $es ) && $more === get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true ), 'with another change of the English on its way, what it was made from stays as it is known' ); $tick();

$one = static fn( $t ) => array( 'n' => 1, 'reason' => $t, 'es' => sn_note_es_mark( sn_note_es_plain( $t ) ) ); update_post_meta( $es, '_sn_meta_description', 'La de antes.' );
update_post_meta( $es, '_sn_es_unapplied', array( $one( 'La de antes.' ), $one( $a ), array( 'n' => 3, 'reason' => 'A link', 'had' => '' ) ) ); update_post_meta( $es, '_sn_meta_description', 'La de ahora.' );
ok( array( $a, 'A link' ) === $listed( $es ), 'its search description is rewritten by itself: that one leaves the list, and the others stay' ); delete_post_meta( $es, '_sn_es_unapplied' );

$page = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Now', 'post_name' => 'now', 'post_content' => $p( $A ) ) ) ); $tick(); $pe = sn_note_es_any( $page );
$set( $pe, $p( $a ) ); update_post_meta( $pe, '_sn_es_unapplied', array( array( 'n' => 1, 'reason' => 'It may no longer say: <b>Ahora</b>' ) ) );
ok( array( 'done', 'The Spanish page has something for you to look at. It may no longer say: <b>Ahora</b>' ) === array_slice( array_values( sn_note_es_page_line( $page ) ), 0, 2 ), 'a page: the form in S&N > Content says what' );
$GLOBALS['boxes'] = array(); do_action( 'add_meta_boxes_page', get_post( $page ) ); $none = count( $GLOBALS['boxes'] ); do_action( 'add_meta_boxes_page', get_post( $pe ) );
ob_start(); $GLOBALS['boxes'] ? sn_note_es_box( get_post( $pe ) ) : null; $box = ob_get_clean();
ok( 0 === $none && 1 === count( $GLOBALS['boxes'] ) && str_contains( $box, '&lt;b&gt;Ahora' ) && str_contains( $box, '>Now</a>' ) && str_contains( $box, '<p>Look at these. Once you save' ), 'its editor has the Translation box, with its original, and the English page has none' );

$calm();
echo "\nGroup: one that waits for a person is not offered\n";
list( $en, $es ) = $lost( 'order' ); $f = sn_note_es_facts(); $n = $count();
ok( ! in_array( $en, sn_note_es_pending(), true ) && array() === sn_note_es_buttons( $f ) && '' === sn_note_es_card_cost( $f ) && in_array( $es, array_column( $f['failed'], 'id' ), true ), 'no button, no price, and its reason stays in the list, which leads to the Spanish one' );
ok( 'nothing' === sn_note_es_start() && 'failed' === $state( $en ), 'a Start does not take it' );
$set( $es, $p( $a ) . $p( $b ) . $p( $c ) ); ok( 'queued' === $state( $en ), 'put in order and saved: it goes again' ); $tick();

foreach ( array( 'a draft' => array( array( 'post_status' => 'draft' ), array( 'post_status' => 'publish' ) ), 'private' => array( array( 'post_status' => 'private' ), array( 'post_status' => 'publish' ) ), 'behind a password' => array( array( 'post_password' => 'x' ), array( 'post_password' => '' ) ) ) as $how => list( $closed, $opened ) ) {
	$calm(); list( $en, $es ) = $make( 'closed' . md5( $how ), $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); wp_update_post( array( 'ID' => $es ) + $closed ); $set( $en, $p( $A ) . $p( $B2 ) ); $n = $count(); $tick(); $f = sn_note_es_facts();
	ok( 'failed' === $state( $en ) && $n === $count() && array() === sn_note_es_buttons( $f ) && '' === sn_note_es_card_cost( $f ) && in_array( $es, array_column( $f['failed'], 'id' ), true ), "the Spanish one is $how: no button, no price, and its reason is in the list, which leads to the Spanish one" );
	ok( 'nothing' === sn_note_es_start() && 'failed' === $state( $en ), "$how: a Start does not take it" );
	wp_update_post( array( 'ID' => $es ) + $opened ); $was = $state( $en ); $w['still'] = $fix( 1, $b2 ); $tick(); $w['still'] = null;
	ok( 'queued' === $was && 'done' === $state( $en ) && 1 === $count() - $n && $p( $a ) . $p( $b2 ) === $body( $es ), "$how, and then published with no password: taken by itself, with one request" );
}
$calm(); list( $en, $es ) = $make( 'openfailed', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B2 ) ); sn_note_es_set_state( $en, 'failed', array( 'hash' => sn_note_es_hash( $en ) ) );
ok( in_array( $en, sn_note_es_pending(), true ) && in_array( $en, array_column( sn_note_es_facts()['failed'], 'id' ), true ), 'one that is published and failed for another reason is offered, and its line leads to the English one' ); delete_post_meta( $es, '_sn_es_stale' );

$calm();
echo "\nGroup: marked out of date, and in no queue\n";
$marked = static function ( $name, $was = 'done' ) use ( $make, $set, $p, $A, $B, $B2, $a, $b ) { // As an earlier version leaves it.
	list( $en, $es ) = $make( $name, $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B2 ) ); sn_note_es_set_state( $en, $was, 'failed' === $was ? array( 'hash' => sn_note_es_hash( $en ) ) : array() ); return array( $en, $es );
};
list( $e1, $s1 ) = $marked( 'old1' ); list( $e2, $s2 ) = $marked( 'old2', 'failed' ); sn_note_es_arm(); $w['still'] = $fix( 1, $b2 );
$first(); ok( 'queued' === $state( $e1 ) && 'failed' === $state( $e2 ), 'the first admin page with an empty queue takes it, and leaves one that failed' );
$n = $count(); $tick(); $first(); $tick(); $first(); ok( 1 === $count() - $n && 'done' === $state( $e1 ) && ! $stale( $s1 ) && str_contains( $body( $s1 ), 'doce' ), 'it is asked about once' );
$w['queries'] = 0; $first(); ok( $w['queries'] <= 6, 'with none left an admin page costs few reads: ' . $w['queries'] );
$calm(); unset( $w['opt'][ SN_LANG_SEED_OPT ]['stale'] ); list( $e3, $s3 ) = $marked( 'half1' ); list( $e4, $s4 ) = $marked( 'half2' ); $w['cron'] = array();
$stop = static function ( $row, $id, $key ) { if ( SN_NOTE_ES_STATE === $key ) { throw new Exception( 'the request ends here' ); } }; add_action( 'updated_post_meta', $stop, 10, 3 ); // With the first of them in the queue.
try { $first(); } catch ( Exception $e ) { $cut = true; } remove_action( 'updated_post_meta', $stop );
$w['still'] = $fix( 1, $b2 ); for ( $i = 0; $i < 8; $i++ ) { $first(); $tick(); }
ok( ! empty( $cut ) && ! $stale( $s3 ) && ! $stale( $s4 ), 'the first time stopped half way: the next admin page goes on' );
$calm(); list( $e5, $s5 ) = $marked( 'never', '' ); $w['opt'][ SN_NOTE_ES_QUEUE ]['state'] = ''; unset( $w['opt'][ SN_LANG_SEED_OPT ]['stale'] ); $w['cron'] = array(); $first(); $was = $state( $e5 ); sn_note_es_start(); $w['still'] = $fix( 1, $b2 ); for ( $i = 0; $i < 3; $i++ ) { $first(); $tick(); }
ok( '' === $was && ! $stale( $s5 ) && 'done' === $state( $e5 ), 'never started at the update: taken once a person starts it' ); $w['still'] = null;

$calm(); unset( $w['opt'][ SN_LANG_SEED_OPT ]['stale'] ); list( $e6, $s6 ) = $marked( 'beside' ); $w['cron'] = array();
$aside = static function ( $row, $id, $key ) { if ( SN_NOTE_ES_STATE === $key ) { update_option( SN_LANG_SEED_OPT, array( 'aside' => 1 ) + (array) get_option( SN_LANG_SEED_OPT, array() ) ); } }; add_action( 'updated_post_meta', $aside, 10, 3 );
$first(); remove_action( 'updated_post_meta', $aside );
ok( isset( $w['opt'][ SN_LANG_SEED_OPT ]['aside'], $w['opt'][ SN_LANG_SEED_OPT ]['stale'] ), 'what another step wrote down in the same option while it ran is kept' );
$calm(); delete_post_meta( $s6, '_sn_es_stale' ); list( $e7, $s7 ) = $marked( 'quiet' ); list( $e8, $s8 ) = $marked( 'draft' ); wp_update_post( array( 'ID' => $s8, 'post_status' => 'draft' ) ); list( $e9, $s9 ) = $marked( 'alone' ); update_post_meta( $s9, SN_LANG_PAIR_META, 999999 ); sn_note_es_arm();
$rounds = static function ( $times ) use ( $first, $tick, $count ) { for ( $i = 0; $i < $times; $i++ ) { $first(); $tick(); } return $count(); };
$n = $count(); $after = $rounds( 6 );
ok( $after === $n + 1 && $after === $rounds( 6 ) && ! $stale( $s7 ) && 'failed' === $state( $e8 ) && $stale( $s9 ), 'it ends: one that says the same is asked about once, a draft and one whose English is gone never: ' . ( $after - $n ) );
$calm();
echo "\nGroup: listed again\n";
list( $en, $es ) = $make( 'hide', $p( $A ), $p( $a ) ); $told = static fn() => array_merge( array(), ...array_map( static fn( $o ) => SN_INDEXNOW_CRON_HOOK === $o[0] ? $o[1][0] : array(), $GLOBALS['w']['once'] ?? array() ) );
$w['once'] = array(); update_post_meta( $en, '_sn_noindex', '1' ); $hid = $told(); delete_post_meta( $en, '_sn_noindex' );
ok( ! in_array( get_permalink( $es ), $hid, true ) && in_array( get_permalink( $es ), $told(), true ), 'IndexNow is told of the Spanish note when its English one is listed again, and not when it is unlisted' );
done();
