<?php
/**
 * Standalone test: what a changed English text said before
 * (inc/note-es-translate-before.php). It comes from the revisions of WordPress,
 * stands beside the text that took its place, and is sent only when it was
 * among the texts that the Spanish was made from.
 *
 * Run: php tests/note-es-before.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';

echo "Group: which text took the place of which\n";
/** Texts as letters: those of now, those of before, and which of the earlier ones no revision has. Gives new => earlier. */
$took = static function ( $now, $old, $lost = '' ) {
	$now = explode( ' ', $now ); $old = explode( ' ', $old );
	$got = sn_note_es_was( $now, $old, array_diff_key( array_combine( $old, $old ), array_flip( explode( ' ', $lost ) ) ) );
	return array_combine( array_map( static fn( $i ) => $now[ $i ], array_keys( $got ) ), $got );
};
ok( array( 'b2' => 'b' ) === $took( 'a b2 c', 'a b c' ), 'one changed: the one it was' );
ok( array( 'b2' => 'b', 'c2' => 'c' ) === $took( 'a b2 c2 d', 'a b c d' ), 'two in a row: each with its own' );
ok( array() === $took( 'a n b', 'a b' ) && array() === $took( 'a n b2 c', 'a b c' ), 'one added, alone or beside a changed one: nobody can tell, so none' );
ok( array() === $took( 'a c', 'a b c' ) && array( 'd2' => 'd' ) === $took( 'a c d2', 'a b c d' ), 'one removed: none for it, and the next one that changed keeps its own' );
ok( array( 't2' => 't', 't3' => 't' ) === $took( 't2 a t3', 't a t' ) && array( 't2' => 't' ) === $took( 't a t2', 't a t' ), 'the same text twice: both changed, or only the second' );
ok( array( 'c2' => 'c' ) === $took( 'a c2', 'a c code picture', 'code picture' ), 'code and pictures stand last and have no words: the last text is found all the same' );
ok( array() === $took( 'a n d', 'a x y d', 'x' ) && array( 'm' => 'y' ) === $took( 'a n m d', 'a x y d', 'x' ), 'one of the earlier ones is not known: its place counts, and no other text is taken for it' );
ok( array() === $took( 'a n c b', 'a b c' ), 'one that only moved is still said elsewhere: it is not what another one was' );

echo "\nGroup: more came than went, or the other way\n";
$C2 = str_replace( 'last fish', 'last two fish', $C ); $new = 'Correction, December 31, 2026. An earlier version gave another number.'; $half = explode( '. ', $B );
ok( array( 0 => 0 ) === sn_note_es_reworded( array( $C2, $new ), array( $C ) ) && array( 1 => 0 ) === sn_note_es_reworded( array( $new, $C2 ), array( $C ) ), 'one changed and one came, after it or before it: the changed one is known by its words' );
ok( array( 0 => 1 ) === sn_note_es_reworded( array( $C2 ), array( $B, $C ) ), 'one changed and one went: the same' );
ok( array( 0 => 0, 2 => 1 ) === sn_note_es_reworded( array( str_replace( 'ten', 'six', $B ), $new, $C2 ), array( $B, $C ) ), 'two changed with a new one between them: each with its own' );
ok( array() === sn_note_es_reworded( array( $new ), array( $C ) ), 'less than half in common: another text, not that one' );
ok( array() === sn_note_es_reworded( array( "$half[0].", $half[1] ), array( $B ) ) && array() === sn_note_es_reworded( array( $B ), array( "$half[0].", $half[1] ) ), 'one split in two, or two joined: both have half of it, so it is not clear' );
ok( array() === sn_note_es_reworded( array( $C2, $new, $B ), array( $B, $C ) ), 'in another order: not clear' );
ok( array() === sn_note_es_reworded( array( $C2, $new, $A ), array( $C, null ) ), 'the words of an earlier one are not known: not clear' );

echo "\nGroup: a piece of one text in another\n";
ok( sn_note_es_is_part( "$half[0].", $B ) && sn_note_es_is_part( str_replace( 'two', 'three', $half[1] ), $B ) && ! sn_note_es_is_part( $B, "$half[0]." ), 'a half is in the whole one, with a word changed too; the whole one is not in its half' );
ok( sn_note_es_is_part( 'The net.', $B ) && ! sn_note_es_is_part( 'The boat.', $B ) && ! sn_note_es_is_part( 'He net', $B ) && ! sn_note_es_is_part( '', $B ) && ! sn_note_es_is_part( '...', $B ) && ! sn_note_es_is_part( $B, '' ), 'two words are, as they stand; a piece of a word, no words, or in nothing, is not' );
ok( ! sn_note_es_is_part( "$new It said “the last fish of the day”.", $C ) && ! sn_note_es_is_part( $A, $C ), 'a correction that quotes a few words is not, nor is another text' );
ok( sn_note_es_has_moved( array( 0 => $B ), array( 0 => "$half[0].", 1 => $half[1] ) ) && sn_note_es_has_moved( array( 0 => "$half[0].", -2 => $half[1] ), array( 0 => $B ) ), 'split, and joined: a piece went to another place' );
ok( ! sn_note_es_has_moved( array( 0 => $B ), array( 0 => str_replace( 'ten', 'six', $B ), 1 => $half[1] ) ) && ! sn_note_es_has_moved( array( 0 => "$A $half[1]", -2 => $half[1] ), array( 0 => "$A Yes. $half[1]" ) ), 'it is still where it was, or it was in both before: nothing went anywhere' );
ok( sn_note_es_has_moved( array( 0 => "$A $C", 1 => $B ), array( 0 => $A, 1 => "$B $C" ) ) && ! sn_note_es_has_moved( array( 0 => "$A It is so.", 1 => $B ), array( 0 => $A, 1 => "$B It is so." ) ) && ! sn_note_es_has_moved( array( 0 => "$A $C", 1 => "$B $C" ), array( 0 => $A, 1 => "$B $C" ) ), 'a whole sentence went to another one; not one of five words or fewer, nor one that both had' );
ok( ! sn_note_es_has_moved( array( 0 => null ), array( 0 => "$half[0].", 1 => $half[1] ) ), 'the words of before are not known: nothing to go by' );

ok( sn_note_es_is_apart( $A, $B ) && ! sn_note_es_is_apart( $B, "$half[0]. Nothing else in it is about the nets." ) && ! sn_note_es_is_apart( $A, 'The boats leave late.' ) && ! sn_note_es_is_apart( $A, null ), 'two others share no four neighboring words; a half does, a short one is too short to say, and one that is not known too' );
ok( sn_note_es_is_correction( $new ) && ! sn_note_es_is_correction( 'Corrections are free.' ) && ! sn_note_es_is_correction( null ), 'a correction is known by how it begins: the word and its date' );

echo "\nGroup: what is sent\n";
$img = "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.png\" alt=\"A boat at sea\"/></figure>\n<!-- /wp:image -->\n\n";
$sent = static fn() => end( $GLOBALS['w']['checked'] )['prompt'];
$secret = 'An early draft that says what the owner paid for the boat.';
list( $en, $es ) = $make( 'draft', $p( $A ) . $p( $B ) . $img, $p( $a ) . $p( $b ) . str_replace( 'A boat at sea', 'Un bote en el mar', $img ) );
$B2 = str_replace( 'ten', 'twelve', $B ); $B3 = str_replace( 'ten', 'thirteen', $B );
$made = get_post_meta( $es, SN_NOTE_ES_SOURCE_TEXTS, true );
foreach ( array( $p( $A ) . $p( $secret ) . $img, $p( $A ) . $p( $B ) . $img, $p( $A ) . $p( $B2 ) . $img, $p( $A ) . $p( $B3 ) . $img ) as $text ) { $set( $en, $text ); }
ok( array( sn_note_es_mark( $B ) => $B ) === sn_note_es_gone_words( $en, $made, sn_note_es_marks( $body( $en ) ) ), 'of all that the revisions hold, only a text that the Spanish was made from is taken' );
$tick();
ok( str_contains( $sent(), "<was>$B</was><en>$B3</en><es>$b</es>" ) && 1 === substr_count( $sent(), '<item' ), 'the text as it was, as it is, and the Spanish, in one item' );
ok( ! str_contains( $sent(), 'owner paid' ) && ! str_contains( $sent(), 'twelve' ) && ! str_contains( $sent(), $A ), 'an early draft, a wording in between and a text that did not change are not sent' );

list( $en, $es ) = $make( 'twice', $p( $C ) . $p( $A ) . $p( $C ), $p( $c ) . $p( $a ) . $p( $c ) );
$set( $en, $p( $C ) . $p( $A ) . $p( str_replace( 'last', 'first', $C ) ) ); $tick();
ok( str_contains( $sent(), "<was>$C</was><en>" . str_replace( 'last', 'first', $C ) . '</en>' ), 'the same text twice and one of them changed: it is still in the English, so it needs no revision' );

list( $en, $es ) = $make( 'none', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $w['revisions'] = array();
$set( $en, $p( $A ) . $p( $B2 ) ); $w['revisions'] = array(); $w['still'] = $fix( 1, str_replace( 'diez', 'doce', $b ) ); $tick(); $w['still'] = null;
ok( ! str_contains( $sent(), '<was>' ) && str_contains( $sent(), "<en>$B2</en>" ) && 'done' === $state( $en ) && str_contains( $body( $es ), 'doce monedas' ), 'no revision: the check runs without the earlier text, and what it says is written' );

echo "\nGroup: the title, the summary and the search texts\n";
$odd = 'The "old" net in C:\\nets \\ and it\'s dry';
$row = static fn( $id, $title ) => wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $title ) ) );
$kept = static fn( $es ) => get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true )['fields']['title'];
foreach ( array( 'kept with the translation' => false, 'added later to one that did not have them' => true ) as $how => $later ) {
	list( $en, $es ) = $make( 'odd' . (int) $later, $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
	$row( $en, $odd ); $tick();
	if ( $later ) { delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE ); sn_note_es_remember( $en, $es ); }
	$set( $en, $p( $A ) . $p( $B2 ) ); $tick();
	ok( $odd === $kept( $es ) && 1 === substr_count( $sent(), '<item' ) && ! str_contains( $sent(), 'C:' ), "a title with quotes and backslashes, $how: it comes back as it was, so it is not asked about" );
	$row( $en, 'A new net' ); $tick();
	ok( str_contains( $sent(), '<was>' . esc_html( $odd ) . '</was><en>A new net</en>' ), 'and when it changes, that wording is sent beside the new one' );
}
done();
