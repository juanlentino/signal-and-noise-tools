<?php
/**
 * Standalone test: what counts as a change to a note
 * (sn_note_es_hash() in inc/note-es-translate-write.php). Everything a person
 * can edit does, also what is not a text: on the Spanish side it is never
 * written over, on the English side it queues the note. The same markup saved
 * another way does not.
 *
 * Run: php tests/note-es-hash.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
wp_set_current_user( 1 );
$tick = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$text = (string) file_get_contents( __DIR__ . '/fixtures/note-es/note.html' )
	. "\n\n<!-- wp:image {\"id\":7} -->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.png\" alt=\"A boat\" class=\"wp-image-7\"/></figure>\n<!-- /wp:image -->"
	. "\n\n<!-- wp:signal-noise/scheduled {\"scheduleId\":\"abc\",\"until\":\"2099-01-01T00:00:00\"} -->\n<!-- wp:paragraph -->\n<p>Write &lt;b&gt;boat&lt;/b&gt; for a boat.</p>\n<!-- /wp:paragraph -->\n<!-- /wp:signal-noise/scheduled -->";
$make = static function ( $slug ) use ( $text, $tick ) {
	$en = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Tides', 'post_name' => $slug, 'post_content' => $text, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
	sn_note_es_queue_note( $en ); $tick();
	return array( $en, sn_note_es_for( $en ) );
};
$edit = static function ( $id, $from, $to ) {
	$was = get_post( $id )->post_content;
	wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => str_replace( $from, $to, $was ) ) ) );
	return $was !== get_post( $id )->post_content;
};
sn_note_es_start();

$edits = array(
	'the size of a label in a drawing' => array( 'font-size="13">BOATS', 'font-size="9">BOATS' ),
	'the place of a label'             => array( 'x="350" y="40"', 'x="300" y="52"' ),
	'a line of a drawing'              => array( 'x2="5" y2="5"', 'x2="8" y2="5"' ),
	'another picture'                  => array( 'https://example.test/a.png', 'https://example.test/b.png' ),
	'a setting of a block'             => array( '"until":"2099-01-01T00:00:00"', '"until":"2099-06-01T00:00:00"' ),
	'a class'                          => array( 'has-fixed-layout', 'is-wide' ),
	'a sign that becomes a tag'        => array( '&lt;b&gt;boat&lt;/b&gt;', '<b>boat</b>', '<b>boato</b>' ),
);
$i = 0;
foreach ( $edits as $label => $e ) {
	list( $en, $es ) = $make( 'one-' . ++$i );
	$changed = $edit( $es, $e[0], $e[1] );
	ok( $changed && sn_note_es_hand_edited( $es ), "Spanish side, $label: an edit by hand" );
	$kept = get_post( $es )->post_content;
	$code = sn_note_es_act( $en )['code'];
	$edit( $en, 'Two lines that meet', 'Two lines that cross' ); $tick();
	ok( 'hand' === $code && $kept === get_post( $es )->post_content && '' === get_post_meta( $es, '_sn_es_stale', true ) && sn_note_es_hand_edited( $es ), $label . ': and neither "Translate again" nor a new English text writes over it' );
	list( $en, $es ) = $make( 'two-' . $i );
	$changed = $edit( $en, $e[0], $e[1] );
	ok( $changed && 'queued' === sn_note_es_state( $en )['state'], "English side, $label: queued" );
	$tick();
	ok( 'done' === sn_note_es_state( $en )['state'] && str_contains( get_post( $es )->post_content, $e[2] ?? $e[1] ), 'and the Spanish one gets it' );
}

list( $en, $es ) = $make( 'same' );
$ways = array(
	'the end of an empty tag'  => array( array( '<br/>', 'class="wp-image-7"/>', 'y2="5"/>' ), array( '<br />', 'class="wp-image-7" />', 'y2="5" />' ) ),
	'signs as entities'        => array( array( '&amp;', '·' ), array( '&#038;', '&middot;' ) ),
	'the space between blocks' => array( "-->\n\n<!--", "-->\n<!--" ),
	'the space in a setting'   => array( '{"id":7}', '{ "id": 7 }' ),
);
foreach ( $ways as $label => $way ) {
	$changed = $edit( $es, $way[0], $way[1] ) && $edit( $en, $way[0], $way[1] );
	ok( $changed && ! sn_note_es_hand_edited( $es ) && 'done' === sn_note_es_state( $en )['state'], "saved another way, $label: no change on either side" );
}

// A site that updates may not take each of its notes as changed.
$pin = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Tides & boats', 'post_name' => 'pin', 'post_excerpt' => 'Short.', 'post_content' => (string) file_get_contents( __DIR__ . '/fixtures/note-es/note.html' ), 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00', 'meta_input' => array( '_sn_seo_title' => 'Tides', '_sn_meta_description' => 'About tides.' ) ) ) );
ok( 'b79cba4dc79c4fefca5f7307c29a6dbcbe318c0477c396eb4f168deca9b72dae' === sn_note_es_hash( $pin ), 'the mark of a note is the one that earlier versions stored' );
done();
