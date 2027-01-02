<?php
/**
 * Standalone test: the check of the texts that changed in English beside a
 * Spanish that a person edited (inc/note-es-translate-still.php): its model,
 * its spend and its price, a "changed" that names no fact, an answer that
 * leaves a text out, and a provider that refuses.
 *
 * Run: php tests/note-es-still.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
$GLOBALS['spent'] = array( 'note_es_translate' => 1.0, 'note_es_check' => 0.5, 'insights' => 9.0 );
$GLOBALS['priced'] = array();
function snt_ai_spend_this_month_by_feature() { return $GLOBALS['spent']; }
function snt_ai_estimate_cost( $model, $in, $out ) { $GLOBALS['priced'][] = array( $model, $in, $out ); return ( $in * 4 + $out * 20 ) / 1e6; }
require __DIR__ . '/lib/note-es-edited.php';
add_filter( 'snt_ai_model_preference', static fn() => 'owner-model', 10 ); // The owner's setting, where inc/theme-filters.php has it.
$used = static fn( $feature ) => array_values( array_unique( array_column( array_filter( $GLOBALS['w']['checked'], static fn( $c ) => $feature === $c['feature'] ), 'model' ) ) );
$B2   = str_replace( 'ten', 'twelve', $B );

echo "Group: its model and its money\n";
list( $en, $es ) = $make( 'model', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
$set( $en, $p( $A ) . $p( $B2 ) );
$GLOBALS['priced'] = array();
sn_note_es_estimate( array( $en ) ); sn_note_es_cost( $B2 );
list( $check, $whole ) = $GLOBALS['priced'] + array( 1 => array( '', 0, 0 ) );
ok( 'claude-opus-5-6' === $check[0] && 2 === count( $GLOBALS['priced'] ), 'one edited by hand is priced at the model of its check' );
ok( $check[1] > 0 && $check[2] > 0 && $check[1] < $whole[1] / 2 && $check[2] < $whole[2] / 2, 'as one request, for the same words, and not as the three of a translation' );
ok( 'owner-model' === $whole[0], 'a translation is priced at the model that the owner chose' );
$tick();
ok( array( 'claude-opus-5-6' ) === $used( 'note_es_still' ), 'the check asks for its own model, whatever the owner chose for the rest' );
ok( array( 'owner-model' ) === $used( 'note_es_check' ) && 'owner-model' === sn_note_es_models()[0] && 'owner-model' === apply_filters( 'snt_ai_model_preference', 'x', '', '', 'insights' ), 'the translation, its readings and every other feature keep the owner\'s' );
$was = sn_note_es_facts()['spend']; $GLOBALS['spent']['note_es_still'] = 0.25;
ok( 1.5 === $was && 1.75 === sn_note_es_facts()['spend'], 'what it spends counts in the figure of the notes in Spanish' );

echo "\nGroup: a changed that names no fact\n";
foreach ( array( '""' => array( 'differs' => '' ), 'only spaces' => array( 'differs' => "  \n" ), 'no text' => array( 'differs' => null ) ) as $how => $says ) {
	list( $en, $es ) = $make( 'fact' . md5( $how ), $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $s = $saves;
	$set( $en, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, $says + array( 'is' => 'changed', 'text' => 'Otra manera de decirlo.' ) ); $tick();
	ok( $p( $a ) . $p( $b ) === $body( $es ) && $s === $saves && 'done' === $state( $en ) && ! $stale( $es ), "the fact is $how: the Spanish stays as its author wrote it" );
}

echo "\nGroup: a provider that is down, and an answer that says nothing about a text\n";
$w['still'] = static fn() => new WP_Error( 'prompt_server_error', 'The provider is down', array( 'status' => 500 ) );
$n = 0;
/** Passes until it is no longer in the queue: the wait that each one left, in seconds. */
$waits = static function ( $en, callable $meanwhile ) use ( $tick, $state ) {
	$out = array();
	while ( 'queued' === $state( $en ) && count( $out ) < 40 ) {
		sn_note_es_queue_set( array( 'resume_at' => 0 ) ); // Its time has come.
		$meanwhile(); $tick();
		$out[] = max( 0, sn_note_es_queue()['resume_at'] - time() );
	}
	return $out;
};
list( $en, $es ) = $make( 'down', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $was = $body( $es );
$set( $en, $p( $A ) . $p( $B2 ) ); $n = $count(); $got = $waits( $en, static fn() => null );
ok( 4 * SN_NOTE_ES_TRIES === count( $got ) && count( $got ) === $count() - $n && 'failed' === $state( $en ), 'with no other note to compare it with, it is asked ' . count( $got ) . ' times and stops as failed' );
$hours = array_map( static fn( $s ) => (int) round( $s / 900 ), array_slice( $got, 0, -1 ) );
ok( array( 1, 2, 4, 8, 16, 24 ) === array_slice( $hours, 0, 6 ) && array( 24 ) === array_values( array_unique( array_slice( $hours, 5 ) ) ), 'each wait is twice the one before it, from 15 minutes to six hours' );
ok( $was === $body( $es ) && $stale( $es ) && str_contains( sn_note_es_state( $en )['reason'], 'is down' ), 'nothing was written, and the list says why' );
$n = $count(); foreach ( range( 1, 5 ) as $k ) { sn_note_es_queue_set( array( 'resume_at' => 0 ) ); $tick(); }
ok( $n === $count() && 'failed' === $state( $en ), 'and it is not asked again by itself' );
list( $en, $es ) = $make( 'alone', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
$set( $en, $p( $A ) . $p( $B2 ) ); $got = $waits( $en, static fn() => sn_note_es_queue_set( array( 'done' => sn_note_es_queue()['done'] + 1 ) ) );
ok( SN_NOTE_ES_TRIES === count( $got ) && 'failed' === $state( $en ), 'while other notes pass it stops after ' . count( $got ) );
list( $en, $es ) = $make( 'silent', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $was = $body( $es ); $w['still'] = static fn() => '{"items":[]}';
$set( $en, $p( $A ) . $p( $B2 ) ); $got = $waits( $en, static fn() => null );
ok( array_fill( 0, SN_NOTE_ES_TRIES, 0 ) === $got && 'failed' === $state( $en ) && $was === $body( $es ) && $stale( $es ) && str_contains( sn_note_es_state( $en )['reason'], 'did not answer' ), 'an answer that says nothing: three times, with no wait for the others, and the list says why' );

echo "\nGroup: the provider refuses\n";
$all = static fn( $id ) => array( $GLOBALS['w']['posts'][ $id ], $GLOBALS['w']['meta'][ $id ] );
list( $en, $es ) = $make( 'refused', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
$set( $en, $p( $A ) . $p( $B2 ) ); $was = $all( $es ); $s = $saves; $n = count( $w['asked'] );
foreach ( array( 429, 403, 500 ) as $status ) {
	$w['still'] = static fn() => new WP_Error( 'prompt_client_error', "Refused $status", array( 'status' => $status ) );
	sn_note_es_queue_set( array( 'resume_at' => 0 ) ); $tick();
	ok( $was === $all( $es ) && $s === $saves && $n === count( $w['asked'] ) && 'queued' === $state( $en ) && sn_note_es_queue()['resume_at'] > time() && "Refused $status" === sn_note_es_queue()['reason'], "refused with $status: the Spanish note and all that is kept with it stay as they were, and the queue waits and gives that reason" );
}
$w['still'] = null; sn_note_es_queue_set( array( 'resume_at' => 0 ) ); $tick();
ok( 'done' === $state( $en ) && ! $stale( $es ), 'and when the provider answers, it is in line' );
done();
