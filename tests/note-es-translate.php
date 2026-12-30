<?php
/**
 * Standalone test: one note, from English to a stored Spanish note
 * (inc/note-es-translate.php and its parts): the fields, the second reading,
 * the write past kses for a signed-out request, the hashes and the read mark.
 *
 * Run: php tests/note-es-translate.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$why  = static fn( $r ) => is_wp_error( $r ) ? $r->get_error_code() : 'no error';
$body = (string) file_get_contents( __DIR__ . '/fixtures/note-es/note.html' );
$add  = static function ( $slug, $status = 'publish', $more = array() ) use ( $body ) {
	return wp_insert_post( wp_slash( $more + array( 'post_type' => 'post', 'post_status' => $status, 'post_title' => 'Tides & "boats"', 'post_name' => $slug, 'post_excerpt' => 'A short note on tides.', 'post_content' => $body, 'post_author' => 7, 'post_date' => '2026-03-04 05:06:07', 'post_date_gmt' => '2026-03-04 08:06:07', 'meta_input' => array( '_sn_seo_title' => 'Tides, a guide', '_sn_meta_description' => 'What the tide does.' ) ) ) );
};

$en = $add( 'an-invented-note' );
$es = sn_note_es_translate( $en );
ok( is_int( $es ) && 'sn_note_es' === get_post_type( $es ) && $en === sn_note_es_original( $es ), 'a Spanish note is made and names its original' );
$p = get_post( $es );
ok( 'Tideso & "boats"' === $p->post_title && 'tideso-boats' === $p->post_name, 'the title, and an address from the Spanish title' );
ok( 'publish' === $p->post_status && '2026-03-04 05:06:07' === $p->post_date && '2026-03-04 08:06:07' === $p->post_date_gmt && 7 === (int) $p->post_author, 'published with the date and the author of the English one' );
ok( 'A shorto noteo ono tideso.' === $p->post_excerpt && 'Tideso, ao guideo' === get_post_meta( $es, '_sn_seo_title', true ) && 'Whato theo tideo doeso.' === get_post_meta( $es, '_sn_meta_description', true ), 'summary, search title and description too' );
ok( str_contains( $p->post_content, 'href="https://example.test/notes/first-stone/"' ) && str_contains( $p->post_content, '<svg viewBox="0 0 700 400"' ) && str_contains( $p->post_content, 'BOATS &amp; TIDES' ) && ! str_contains( $p->post_content, '>Where the river bends<' ), 'the text in Spanish, links and drawings in their places' );
ok( 'publish' === get_post( $en )->post_status && $body === get_post( $en )->post_content, 'the English note is not touched' );
ok( 1 === count( $w['asked'] ) && 2 === count( $w['checked'] ) && array( 'note_es_check' ) === array_unique( array_column( $w['checked'], 'feature' ) ) && 2 === count( array_filter( array_column( $w['checked'], 'schema' ) ) ), 'one translation and two readings, each with a schema' );
ok( str_contains( $w['checked'][0]['prompt'], 'Whereo theo rivero bendso' ) && ! str_contains( $w['checked'][0]['prompt'], 'Where the river bends' ), 'the first reads the Spanish alone, with no English beside it' );
ok( array( 'medium', 'medium' ) === array_map( static fn( $c ) => $c['options']['custom_options']['effort'], $w['checked'] ) && 'low' === apply_filters( 'snt_insights_anthropic_effort', 'low' ), 'both have room to think, and only they' );
ok( str_contains( $w['checked'][1]['prompt'], '<en>Where the river bends</en>' ) && str_contains( $w['checked'][1]['prompt'], '<es>Whereo theo rivero bendso</es>' ), 'the second sees both texts, side by side' );
ok( '0' === (string) get_post_meta( $es, '_sn_es_corrections', true ) && ! sn_note_es_hand_edited( $es ) && ! sn_note_es_is_read( $es ), 'no corrections, not edited by hand, not read yet' );
ok( str_contains( $w['checked'][0]['system'], 'reads as a translation' ) && str_contains( $w['checked'][1]['system'], 'more or less sure than the English' ), 'the first corrects Spanish that reads as a translation, the second what the text says' );

// A request whose saves core filters, as a signed-out one is: the filter would take the drawing out.
$en2 = $add( 'second-note', 'future', array( 'post_date' => '2099-01-01 00:00:00', 'post_date_gmt' => '2099-01-01 03:00:00' ) );
$w['caps'][2] = array( 'edit_posts' );
wp_set_current_user( 2 );
$es2 = sn_note_es_translate( $en2 );
ok( is_int( $es2 ) && 'draft' === get_post_status( $es2 ) && '2099-01-01 00:00:00' === get_post( $es2 )->post_date, 'a scheduled note gives a draft with its date' );
ok( str_contains( get_post( $es2 )->post_content, '<svg viewBox' ) && (bool) has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'the drawing survives a filtered request, and the filter is back afterwards' );
wp_set_current_user( 1 );

// The summary written by hand wins over the engine's.
$known = json_decode( (string) file_get_contents( __DIR__ . '/../data/notes-es.json' ), true );
ok( is_array( $known ) && 73 === count( $known ) && count( $known ) === count( array_filter( $known, 'is_string' ) ), 'the summaries already written: 73, by English slug' );
ok( ! preg_grep( '/—/u', $known ), 'and none has an em dash' );
$slug = array_key_first( $known );
$en3  = $add( $slug );
$w['asked'] = array();
$es3  = sn_note_es_translate( $en3 );
ok( $known[ $slug ] === get_post( $es3 )->post_excerpt && ! str_contains( $w['asked'][0]['input']['content'], 'A short note on tides.' ), 'a note that has one keeps it, and the summary is not asked for' );

// The reading of the Spanish alone: its correction is what the second one is given to compare.
$w['spanish_only'] = static fn( $prompt ) => preg_match( '~<item n="(\d+)">Whereo theo rivero bendso</item>~', $prompt, $m ) ? (string) json_encode( array( 'corrections' => array( array( 'n' => (int) $m[1], 'reason' => 'Reads as a translation', 'text' => 'La curva del río' ), array( 'n' => (int) $m[1], 'reason' => 'Has a tag', 'text' => 'La <b>curva</b>' ) ) ) ) : '{"corrections":[]}';
$w['checked'] = array(); $es = sn_note_es_translate( $en );
ok( str_contains( $w['checked'][1]['prompt'], '<en>Where the river bends</en><es>La curva del río</es>' ) && str_contains( get_post( $es )->post_content, '>La curva del río</h2>' ) && 1 === (int) get_post_meta( $es, '_sn_es_corrections', true ), 'a correction of the first reading goes on to the second, is stored and counted' );
ok( array( 'Has a tag' ) === array_column( (array) get_post_meta( $es, '_sn_es_unapplied', true ), 'reason' ), 'and one that adds a tag is named for the box and not applied' );
// A note in two parts: an answer to the second that names a text of the first changes nothing.
$big   = str_repeat( 'The harbor closes at night and opens in the morning. ', 260 );
$parts = sn_note_es_review_parts( array( 'a' . $big, 'b' . $big, 'c' ) );
ok( array( array( 0 ), array( 1, 2 ) ) === array_map( 'array_keys', $parts ), 'each part knows which texts it holds' );
$three = array_map( static fn( $t ) => array( 'text' => $t, 'kind' => 'plain' ), array( "First $big", "Second $big", 'Third' ) );
$w['spanish_only'] = static fn( $prompt ) => str_contains( $prompt, 'item n="2"' ) ? '{"corrections":[{"n":1,"reason":"Not in this part","text":"' . trim( $big ) . '"},{"n":3,"reason":"Fine","text":"Tercero"}]}' : '{"corrections":[]}';
$read = sn_note_es_review( $three, array( "Primero $big", "Segundo $big", 'Tercera' ) );
ok( "Primero $big" === $read['texts'][0] && 'Tercero' === $read['texts'][2] && 1 === $read['applied'] && array( 'Not in this part' ) === array_column( $read['unapplied'], 'reason' ), 'a correction holds for the texts that were sent with it, and for no other' );
$w['spanish_only'] = static fn() => 'Looks fine to me!';
ok( 'sn_note_es_review' === $why( sn_note_es_translate( $en ) ) && str_contains( get_post( $es )->post_content, '>La curva del río</h2>' ), 'without an answer from the first reading nothing is written' );
$w['spanish_only'] = null;

// The second reading: applied when it passes the same check, counted when not.
$n_of = static fn( $prompt, $en_text ) => preg_match( '~<item n="(\d+)"><en>' . preg_quote( $en_text, '~' ) . '</en>~', $prompt, $m ) ? (int) $m[1] : 0;
$w['check'] = static fn( $prompt ) => (string) json_encode( array( 'corrections' => array(
	array( 'n' => $n_of( $prompt, 'Where the river bends' ), 'reason' => 'It was left in the wrong tense', 'text' => 'Donde dobla el río' ),
	array( 'n' => $n_of( $prompt, 'South<br>pier' ), 'reason' => 'Lost a <b>word</b>', 'text' => 'Muelle sur' ),
	array( 'n' => $n_of( $prompt, 'Where the river bends' ), 'reason' => 'Adds a link', 'text' => 'Donde dobla <a href="https://evil.test/x"' ),
	array( 'n' => 999, 'reason' => 'No such text', 'text' => 'Nada' ),
	array( 'n' => $n_of( $prompt, 'Port' ), 'reason' => 'Same', 'text' => 'Porto' ),
) ) );
$es = sn_note_es_translate( $en );
ok( str_contains( get_post( $es )->post_content, '>Donde dobla el río</h2>' ) && 1 === (int) get_post_meta( $es, '_sn_es_corrections', true ), 'a correction that keeps the tags is applied and counted; one that changes nothing is not' );
$left = get_post_meta( $es, '_sn_es_unapplied', true );
ok( is_array( $left ) && array( 'Lost a word', 'Adds a link', 'No such text' ) === array_column( $left, 'reason' ) && ! str_contains( get_post( $es )->post_content, 'evil.test' ) && str_contains( get_post( $es )->post_content, 'Southo<br>piero' ), 'one that loses a tag, adds a link without its end or names no text is kept as a note and not applied' );
ok( 'tideso-boats' === get_post( $es )->post_name && 3 === count( get_posts( array( 'post_type' => 'sn_note_es', 'post_status' => array( 'publish', 'draft' ) ) ) ), 'a refresh writes the same note and keeps its address' );
$before = get_post( $es )->post_content;
foreach ( array( 'snt_ai_over_budget' => new WP_Error( 'snt_ai_over_budget', 'Monthly AI budget reached' ), 'sn_note_es_review' => 'Looks fine to me!' ) as $code => $answer ) {
	$w['check'] = static fn() => $answer;
	$fresh      = $add( 'fresh-' . strlen( $code ) );
	ok( $code === $why( sn_note_es_translate( $fresh ) ) && 0 === sn_note_es_any( $fresh ), "the second reading gives no answer ($code): nothing is published" );
	ok( $code === $why( sn_note_es_translate( $en ) ) && $before === get_post( $es )->post_content, 'and a note that was there stays as it was' );
}
$w['check'] = null;

// Long texts that stay in English through both requests: published, and the box names each one.
$line = static fn( $k ) => "Paragraph $k is a long one &amp; it says how a record moves from one place to another.";
$half = $add( 'half', 'publish', array( 'post_content' => implode( "\n\n", array_map( static fn( $k ) => "<!-- wp:paragraph -->\n<p>{$line( $k )}</p>\n<!-- /wp:paragraph -->", range( 1, 4 ) ) ) ) );
$w['answer'] = static fn( $c ) => preg_replace_callback( '~<p data-n="\d+">(.*?)</p>~s', static fn( $m ) => preg_match( '/^Paragraph [12] /', $m[1] ) ? $m[0] : snt_test_spanish( $m[0] ), $c );
$w['check']  = static fn( $prompt ) => (string) json_encode( array( 'corrections' => array( array( 'n' => $n_of( $prompt, $line( 2 ) ), 'reason' => 'Left in English', 'text' => 'El párrafo 2 es largo &amp; dice cómo un registro pasa de un lugar a otro.' ) ) ) );
$he = sn_note_es_translate( $half ); $left = (array) get_post_meta( $he, '_sn_es_unapplied', true );
ok( 1 === count( $left ) && str_contains( $left[0]['reason'], ': Paragraph 1 is a long one & it says how' ) && str_contains( get_post( $he )->post_content, "<p>{$line( 1 )}</p>" ), 'a long text left in English is named for the box; one that the second reading put in Spanish is not' );
$w['answer'] = 'snt_test_spanish'; $w['check'] = null;

// The read mark falls only with the text.
update_post_meta( $es, '_sn_es_read', '1' );
$same = sn_note_es_translate( $en ); $same = sn_note_es_translate( $en );
update_post_meta( $es, '_sn_es_read', '1' );
sn_note_es_translate( $en );
ok( sn_note_es_is_read( $es ), 'the same text again: it stays read' );
$told = array(); add_action( 'wp_after_insert_post', static function ( $id ) use ( &$told, $es ) { if ( $id === $es ) { $told[] = sn_note_es_is_read( $es ); } } );
sn_note_es_translate( $en );
ok( array( true ) === $told, 'what hears of that save finds it read' );
$told = array(); $mark = 0;
foreach ( array( 'updated_post_meta', 'deleted_post_meta' ) as $hook ) { add_action( $hook, static function ( $m, $id, $key ) use ( &$mark, $es ) { $mark += (int) ( $id === $es && '_sn_es_read' === $key ); }, 10, 3 ); }
wp_update_post( wp_slash( array( 'ID' => $en, 'post_title' => 'High water' ) ) );
sn_note_es_translate( $en );
ok( ! sn_note_es_is_read( $es ) && 'Higho watero' === get_post( $es )->post_title && 'tideso-boats' === get_post( $es )->post_name, 'another text: it has to be read again; the address stays' );
ok( array( false ) === $told, 'and what hears of the save finds it unread already: that is when search engines are told' );
wp_update_post( wp_slash( array( 'ID' => $en, 'post_title' => 'Low water' ) ) ); sn_note_es_translate( $en );
ok( 1 === $mark && 'Lowo watero' === get_post( $es )->post_title, 'the mark changes once, and not at all on a note nobody has read: each change clears the page' );

// Edited by hand: never written over.
$hash = sn_note_es_hash( $es );
wp_update_post( wp_slash( array( 'ID' => $es, 'post_content' => str_replace( array( '<br/>', '&amp;' ), array( '<br>', '&#038;' ), get_post( $es )->post_content ) ) ) );
ok( $hash === sn_note_es_hash( $es ) && ! sn_note_es_hand_edited( $es ), 'markup saved another way is not an edit' );
wp_update_post( wp_slash( array( 'ID' => $es, 'post_content' => str_replace( 'x.test', 'x.test', str_replace( 'first-stone', 'other-stone', get_post( $es )->post_content ) ) ) ) );
ok( sn_note_es_hand_edited( $es ), 'another address in a link is an edit' );
$w['asked'] = array();
ok( 'sn_note_es_hand' === $why( sn_note_es_translate( $en ) ) && ! $w['asked'] && str_contains( get_post( $es )->post_content, 'other-stone' ), 'edited by hand: not written over, and nothing is asked' );
$en4 = $add( 'fourth-note' ); $es4 = sn_note_es_translate( $en4 );
$w['check'] = static function () use ( $es4 ) { wp_update_post( wp_slash( array( 'ID' => $es4, 'post_title' => 'Mi título' ) ) ); return '{"corrections":[]}'; };
ok( 'sn_note_es_hand' === $why( sn_note_es_translate( $en4 ) ) && 'Mi título' === get_post( $es4 )->post_title, 'edited while the answer was on its way: the edit stays' );
$w['check'] = null;

// What is not translated.
$w['asked'] = array();
ok( 'sn_note_es_source' === $why( sn_note_es_translate( $add( 'a-draft', 'draft' ) ) ) && 'sn_note_es_source' === $why( sn_note_es_translate( $add( 'locked', 'publish', array( 'post_password' => 'x' ) ) ) ) && 'sn_note_es_source' === $why( sn_note_es_translate( $es ) ) && 'sn_note_es_source' === $why( sn_note_es_translate( 9999 ) ), 'a draft, a note with a password, a Spanish note, no note' );
ok( 'sn_note_es_unreadable' === $why( sn_note_es_translate( $add( 'odd', 'publish', array( 'post_content' => '<!-- wp:signal-noise/mystery /-->' ) ) ) ), 'a block that cannot be read stops the note' );
$w['theme'] = false;
ok( 'sn_note_es_theme' === $why( sn_note_es_translate( $en2 ) ) && ! $w['asked'], 'a theme that cannot draw them: nothing is made' );
done();
