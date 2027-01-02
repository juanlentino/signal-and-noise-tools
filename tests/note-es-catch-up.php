<?php
/**
 * Standalone test: the English of a Spanish note that a person edited changes
 * (inc/note-es-translate-catch-up.php). Only the texts that changed are asked
 * about, only one that no longer says the same is written, and all the rest
 * stays byte for byte.
 *
 * Run: php tests/note-es-catch-up.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';

// The common one: both corrected, Spanish first.
list( $en, $es ) = $make( 'both', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$set( $es, $p( $a ) . $p( str_replace( 'diez', 'doce', $b ) ) . $p( $c ) ); $set( $en, $p( $A ) . $p( str_replace( 'ten', 'twelve', $B ) ) . $p( $C ) );
ok( 'queued' === $state( $en ) && $stale( $es ) && 'publish' === get_post_status( $es ), 'the English changed: the Spanish stays out, marked, in the queue' );
$n = $count(); $s = $saves; $was = $body( $es ); $tick();
ok( 1 === $count() - $n && $was === $body( $es ) && $s === $saves && ! $stale( $es ) && 'done' === $state( $en ), 'the Spanish already says it: one request, nothing saved, the mark goes' );
$q = end( $w['checked'] )['prompt'];
ok( str_contains( $q, 'twelve' ) && ! str_contains( $q, 'The sea' ) && ! str_contains( $q, 'last fish' ) && ! str_contains( $q, 'Note both' ), 'only the text that changed was sent' );
ok( sn_note_es_hand_edited( $es ), 'it still counts as edited by hand' );
$n = $count(); $set( $en, str_replace( '<p>The sea', '<p class="x">The sea', $body( $en ) ) ); $tick();
ok( $n === $count() && ! $stale( $es ) && 'done' === $state( $en ), 'a class of a paragraph changed: no text to ask about, no request' );

// (a) A changed paragraph in a note with blocks that only the Spanish has.
list( $en, $es ) = $make( 'own', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $term( 'Red' ) . $term( 'Puerto' ) . $p( $b ) . $p( $c ) );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'thirteen', $B ) ) . $p( $C ) ); $w['still'] = $fix( 1, str_replace( 'diez', 'trece', $b ) ); $tick(); $w['still'] = null;
ok( $body( $es ) === $p( $a ) . $term( 'Red' ) . $term( 'Puerto' ) . $p( str_replace( 'diez', 'trece', $b ) ) . $p( $c ) && ! $stale( $es ), '(a) only that paragraph changes; both key terms and the other two stay byte for byte' );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'thirteen', $B ) ) . $p( 'A paragraph that was not there before, about the lighthouse.' ) . $p( $C ) ); $tick();
ok( str_starts_with( $body( $es ), $p( $a ) . $term( 'Red' ) . $term( 'Puerto' ) . $p( str_replace( 'diez', 'trece', $b ) ) ) && str_ends_with( $body( $es ), $p( $c ) ) && str_contains( $body( $es ), 'lighthouseo' ), 'and one added in English comes in its place, with the terms where they were' );

// (b) A paragraph split in two, on both sides by hand. In English only: tests/note-es-place.php.
list( $en, $es ) = $make( 'split2', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$h = array( 'La red sale diez monedas, a mano.', 'Aguanta dos inviernos si la secás bien, a mano.' );
$set( $es, $p( $a ) . $p( $h[0] ) . $p( $h[1] ) . $p( $c ) ); $set( $en, $p( $A ) . $p( 'The net costs ten coins.' ) . $p( 'It holds for two winters if it is dried well.' ) . $p( $C ) ); $n = $count(); $was = $body( $es ); $tick();
ok( $was === $body( $es ) && 1 === $count() - $n && ! $stale( $es ), 'split in both by hand: one request, nothing changes' );

// Removed in English.
$set( $en, $p( $A ) . $p( 'The net costs ten coins.' ) . $p( $C ) ); $n = $count(); $tick();
ok( $body( $es ) === $p( $a ) . $p( $h[0] ) . $p( $c ) && 1 === $count() - $n, 'a paragraph removed in English goes from the Spanish, once the check has read it' );

// (b2) A changed paragraph with a new one beside it, or beside one that went.
$fix_note = '<!-- wp:paragraph {"className":"sn-correction"} -->' . "\n" . '<p class="sn-correction">Correction, December 31, 2026. An earlier version gave another number of fish.</p>' . "\n<!-- /wp:paragraph -->\n\n"; $C2 = str_replace( 'last fish', 'last two fish', $C );
$kept = static function ( ...$note ) use ( $make, $set, $body ) { $ids = $make( ...$note ); $set( $ids[0], $body( $ids[0] ) ); return $ids; }; // Its first text is in a revision once it is saved again.
list( $en, $es ) = $kept( 'corrected', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$set( $en, $p( $A ) . $p( $B ) . $p( $C2 ) . $fix_note ); $n = $count(); $w['checked'] = array(); $tick();
ok( str_starts_with( $body( $es ), $p( $a ) . $p( $b ) . $p( $c ) ) && 4 === substr_count( $body( $es ), '<p' ) && str_contains( $body( $es ), 'Correctiono' ) && ! $stale( $es ), '(b2) the last paragraph changed and a correction came after it: its Spanish stays, and only the correction is translated' );
ok( str_contains( $w['checked'][0]['prompt'], "<was>$C</was><en>$C2</en><es>$c</es>" ) && 1 === substr_count( $w['checked'][0]['prompt'], '<item' ), 'the changed one is asked about beside its Spanish and what the English said before' );
list( $en, $es ) = $kept( 'gone', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$set( $en, $p( $A ) . $p( $C2 ) ); $n = $count(); $tick();
ok( $body( $es ) === $p( $a ) . $p( $c ) && 1 === $count() - $n && ! $stale( $es ), 'a paragraph went and the one after it changed: the Spanish of the first goes, that of the second is checked' );
$L2 = static fn( $one, $two ) => "<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>$one</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>$two</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->\n\n";
list( $en, $es ) = $kept( 'items', $p( $A ) . $L2( $B, $C ), $p( $a ) . $L2( $b, $c ) );
$set( $en, $p( $A ) . $L2( $B, $C2 ) . $L2( 'A lamp for the pier.', 'A rope for the boat.' ) ); $w['checked'] = array(); $tick();
ok( str_starts_with( $body( $es ), $p( $a ) . $L2( $b, $c ) ) && 1 === substr_count( $w['checked'][0]['prompt'], '<item' ) && str_contains( $w['checked'][0]['prompt'], "<was>$C</was><en>$C2</en><es>$c</es>" ), 'a list with one changed item and a new list after it: only that item is asked about' );

// (c) The English changed again while the answer was on its way.
list( $en, $es ) = $make( 'again', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'eleven', $B ) ) . $p( $C ) );
$w['still'] = static function ( $prompt ) use ( &$w, $set, $en, $p, $A, $B, $C, $b ) { $w['still'] = null; another_request( static fn() => $set( $en, $p( $A ) . $p( str_replace( 'ten', 'eleven', $B ) ) . $p( 'Nobody sells the last two fish of the day in this harbor.' ) ) ); return snt_test_same( $prompt, array( 1 => str_replace( 'diez', 'once', $b ) ) ); };
$tick();
ok( 'queued' === $state( $en ) && str_contains( $body( $es ), 'once' ) && str_contains( $body( $es ), $c ), '(c) the answer to what was sent is stored, and it is queued again for the rest' );
$w['still'] = static function ( $prompt ) use ( &$w, $c ) { $w['last'] = $prompt; return snt_test_same( $prompt, array( 1 => 'Nadie vende los dos últimos pescados del día en este puerto.' ) ); }; $tick(); $w['still'] = null;
ok( 'done' === $state( $en ) && ! $stale( $es ) && $body( $es ) === $p( $a ) . $p( str_replace( 'diez', 'once', $b ) ) . $p( 'Nadie vende los dos últimos pescados del día en este puerto.' ) && ! str_contains( $w['last'], 'eleven' ), 'and the next pass asks only about the second change' );

// Failures.
list( $en, $es ) = $make( 'fails', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) ); $was = $body( $es );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) . $p( $C ) );
$w['still'] = static fn() => new WP_Error( 'prompt_client_error', 'Too many requests', array( 'status' => 429 ) ); $tick();
ok( $was === $body( $es ) && $stale( $es ) && 'queued' === $state( $en ) && sn_note_es_queue()['resume_at'] > 0, 'the provider refuses: nothing changes, the mark stays, the queue waits' );
sn_note_es_start(); $w['still'] = $fix( 1, 'Con <a href="https://x.test">otro enlace</a> que no estaba.' ); $w['answer'] = static fn() => 'No.'; $tick();
ok( $was === $body( $es ) && $stale( $es ) && 'failed' === $state( $en ) && '' !== sn_note_es_state( $en )['reason'], 'a correction that does not pass, nor its translation: failed with the reason, the Spanish as it was' );
$w['answer'] = 'snt_test_spanish';
foreach ( array( '{"items":[]}', '{"items":[{"n":9,"is":"same","text":""}]}', '{"items":[{"n":1,"is":"fine","text":""}]}', 'no json' ) as $no ) {
	$w['still'] = static fn() => $no; sn_note_es_queue_note( $en ); $tick();
	ok( $was === $body( $es ) && $stale( $es ) && 'queued' === $state( $en ) && str_contains( sn_note_es_state( $en )['reason'], 'did not answer' ), "no answer about a text is no yes: $no" ); sn_note_es_start();
}
$w['still'] = $fix( 1, array( 'is' => 'other', 'text' => '' ) ); sn_note_es_queue_note( $en ); $tick();
ok( $was === $body( $es ) && $stale( $es ) && 'failed' === $state( $en ) && str_contains( sn_note_es_state( $en )['reason'], 'about something else' ), 'the Spanish beside it is about something else: nothing is changed, and the list says why' );
$w['still'] = static function ( $prompt ) use ( &$w, $set, $es, $was ) { $w['still'] = null; another_request( static fn() => $set( $es, str_replace( 'quieto', 'calmo', $was ) ) ); return snt_test_same( $prompt ); }; sn_note_es_queue_note( $en ); $tick();
ok( str_contains( $body( $es ), 'calmo' ) && 'queued' === $state( $en ) && $stale( $es ), 'the Spanish edited while the answer was on its way: the edit stays and it is compared again' );
$tick(); ok( str_contains( $body( $es ), 'calmo' ) && 'done' === $state( $en ) && ! $stale( $es ), 'and that is all it needed' );

list( $en, $es ) = $make( 'lost', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( 'Un párrafo de más.' ) . $p( $c ) ); $was = $body( $es ); $n = $count();
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) . $p( $C ) ); $tick();
ok( $was === $body( $es ) && $n === $count() && 'failed' === $state( $en ) && str_contains( sn_note_es_state_words( $es ), 'the Spanish stays as it is' ), 'a paragraph that is nobody\'s: not clear, nothing asked, nothing changed, and the list says why' );
$set( $en, $body( $en ) ); ok( 'failed' === $state( $en ), 'saved again with the same English: not asked again' );
$set( $es, $p( $a ) . $p( $b ) . $p( $c ) ); ok( 'queued' === $state( $en ), 'the Spanish put in order: it goes to the queue again' ); $tick(); ok( ! $stale( $es ), 'and it is in line' );
// What the words do not show: a link, a picture.
$L = static fn( $u, $t ) => '<a href="https://example.test/' . $u . '">' . $t . '</a>'; $img = static fn( $n, $alt ) => "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/$n.png\" alt=\"$alt\"/></figure>\n<!-- /wp:image -->\n\n";
list( $en, $es ) = $make( 'link', $p( $A . ' ' . $L( 'one', 'More' ) ) . $p( $B . ' ' . $L( 'two', 'More' ) ) . $img( 'a', 'A boat at sea' ), $p( $a . ' ' . $L( 'uno', 'Más' ) ) . $p( $b . ' ' . $L( 'two', 'Más' ) ) . $img( 'a', 'Un bote en el mar' ) );
$set( $en, str_replace( 'test/two', 'test/three', $body( $en ) ) ); $n = $count(); $tick();
ok( str_contains( $body( $es ), $p( $b . ' ' . $L( 'three', 'Más' ) ) ) && str_contains( $body( $es ), $p( $a . ' ' . $L( 'uno', 'Más' ) ) ) && $n === $count(), 'a link changed in English: followed, with no request; the link a person changed in Spanish stays' );
$set( $en, str_replace( 'test/a.png', 'test/b.png', $body( $en ) ) ); $n = $count(); $tick();
ok( str_contains( $body( $es ), 'test/b.png' ) && str_contains( $body( $es ), 'Un bote en el mar' ) && $n === $count() && ! $stale( $es ), 'another picture in English: it comes with the Spanish words, with no request' );
// Both moved the same way, in texts that share nothing a program can count: a person who saves it says that the order is right.
list( $en, $es ) = $make( 'order', $p( 'Up we go now.' ) . $p( 'Down it is.' ) . $p( $A ), $p( 'Ahora arriba.' ) . $p( 'Va para abajo.' ) . $p( $a ) );
$set( $es, $p( 'Va para abajo.' ) . $p( 'Ahora arriba.' ) . $p( $a ) ); $set( $en, $p( 'Down it is.' ) . $p( 'Up we go now.' ) . $p( $A ) ); $was = $body( $es ); $tick();
ok( 'failed' === $state( $en ) && $was === $body( $es ) && str_contains( sn_note_es_state( $en )['reason'], 'just save it' ), 'moved in both, and nothing to tell it by: it asks for a look, or only for a save' );
$n = $count(); $set( $es, $was ); $tick(); ok( 'done' === $state( $en ) && ! $stale( $es ) && $was === $body( $es ) && $n === $count(), 'saved by a person: taken as it stands, with no request' );

// The title, the summary and the search texts.
list( $en, $es ) = $make( 'fields', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
update_post_meta( $es, '_sn_seo_title', 'Redes, a mano' ); update_post_meta( $en, '_sn_seo_title', 'Nets' ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) ); $w['still'] = static fn( $prompt ) => snt_test_same( $prompt, array( 1 => 'Otro', 2 => 'Otro', 3 => 'Otro', 4 => str_replace( 'diez', 'seis', $b ) ) ); $was = get_post( $es )->post_title; $tick();
ok( $was === get_post( $es )->post_title && 'Redes, a mano' === get_post_meta( $es, '_sn_seo_title', true ) && str_contains( $body( $es ), 'seis' ) && 3 === count( get_post_meta( $es, '_sn_es_unapplied', true ) ) && 'done' === $state( $en ), 'when it is not known what they were, none is written, and the box names those to look at' );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'two', $B ) ) ); $w['still'] = null; $tick();
ok( 3 <= count( get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true )['fields'] ), 'once they say the same, they are known' );
update_post_meta( $en, '_sn_seo_title', 'Nets and boats' ); $w['still'] = $fix( 1, 'Redes y botes' ); $was = $body( $es ); $tick(); $w['still'] = null;
ok( 'Redes y botes' === get_post_meta( $es, '_sn_seo_title', true ) && $was === $body( $es ) && ! str_contains( end( $w['checked'] )['prompt'], 'The net' ) && 1 === substr_count( end( $w['checked'] )['prompt'], '<item' ), 'from then on the one that changed is asked about alone, and written' );

// One listed is asked about again with the next change, and stays listed until it says the same.
list( $en, $es ) = $make( 'listed', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
$list = static fn() => count( (array) ( get_post_meta( $es, '_sn_es_unapplied', true ) ?: array() ) );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) ); $w['still'] = $fix( 1, array( 'is' => 'changed', 'text' => 'Otro' ) ); $tick(); $one = $list();
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'two', $B ) ) ); $w['still'] = $fix( 1, array( 'is' => 'other', 'text' => '' ) ); $tick();
ok( 1 === $one && 1 === $list() && 'done' === $state( $en ), 'a second change of the body: the title listed before is still listed, and not written' );
$set( $en, $p( $A ) . $p( str_replace( 'ten', 'one', $B ) ) ); $w['still'] = null; $tick();
ok( 0 === $list() && isset( get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true )['fields']['title'] ), 'once it says the same it leaves the list, and it is known' );
wp_update_post( wp_slash( array( 'ID' => $en, 'post_title' => 'Another title' ) ) ); $w['still'] = $fix( 1, array( 'is' => 'other', 'text' => '' ) ); $was = $body( $es ); $old = get_post( $es )->post_title; $tick(); $w['still'] = null;
ok( 'done' === $state( $en ) && $old !== get_post( $es )->post_title && $was === $body( $es ), 'a title that is about something else is translated anew: it does not stop the note' );

// More texts than one request holds.
$long = static fn( $w, $k ) => rtrim( str_repeat( "$w $k ", 700 ) ) . '.'; $E = $S = '';
foreach ( range( 1, 9 ) as $k ) { $E .= $p( $long( 'tide', $k ) ); $S .= $p( $long( 'marea', $k ) ); }
list( $en, $es ) = $make( 'long', $E, $S ); $set( $en, str_replace( 'tide', 'wave', $E ) ); $n = count( $w['checked'] ); $sent = array();
$w['still'] = static function ( $prompt ) use ( &$sent, $long ) { $sent[] = $prompt; return snt_test_same( $prompt, str_contains( $prompt, '<item n="9"' ) ? array( 9 => $long( 'ola', 9 ) ) : array() ); }; $tick(); $w['still'] = null;
ok( count( $sent ) > 1 && 'done' === $state( $en ) && str_contains( $body( $es ), '<p>ola 9 ola 9' ) && 8 === substr_count( $body( $es ), '<p>marea' ), 'in ' . count( $sent ) . ' requests: every text gets its own answer' );

// Only what could not be placed takes a save as its order.
list( $en, $es ) = $make( 'why', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) ); $w['still'] = $fix( 1, 'Con <b>otra marca</b>.' ); $w['answer'] = static fn() => 'No.'; $tick();
$set( $es, $body( $es ) ); ok( 'queued' === $state( $en ) && sn_note_es_hash( $en ) !== get_post_meta( $es, SN_NOTE_ES_LOOKED, true ), 'failed for another reason and saved: it goes again, and nothing is taken for granted' ); $tick();
sn_note_es_save( array( 'ID' => $es, 'post_name' => 'renamed' ) ); ok( 'failed' === $state( $en ), "the engine's own save is not a person's" ); $w['still'] = null; $w['answer'] = 'snt_test_spanish';
done();
