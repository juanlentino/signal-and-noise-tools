<?php
/**
 * Standalone test: the search title and the search description of a note have a
 * length of their own (inc/note-es-translate-voice.php). The translation and
 * both readings are told it, and which text each of the two is, wherever they
 * are among the others. An answer that is longer is stored, not refused.
 *
 * Run: php tests/note-es-lengths.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/../inc/health-check-search-titles.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$about = 'What the tide does to a boat that nobody tied, told from the pier in the order it happened, with the hours, the ropes and the names of all who saw it.';
$add   = static fn( $slug, array $meta ) => wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'The river has no rope', 'post_name' => $slug, 'post_excerpt' => 'A short note on tides.', 'post_content' => '<!-- wp:paragraph --><p>The tide comes in.</p><!-- /wp:paragraph -->', 'meta_input' => $meta ) ) );
$run   = static function ( int $en ) use ( &$w ) { $w['asked'] = array(); $w['checked'] = array(); return sn_note_es_translate( $en ); };

$both = $add( 'both', array( '_sn_seo_title' => 'Tides and boats: how to tie one', '_sn_meta_description' => $about ) );
$es   = $run( $both );
$sent = $w['asked'][0]['input']['content'];
ok( str_contains( $sent, '<p data-n="2" data-is="search title">Tides and boats' ) && str_contains( $sent, '<p data-n="3" data-is="search description">What the tide' ) && 2 === substr_count( $sent, 'data-is=' ), 'the request marks the search title and the description, and no other text' );
ok( str_contains( $w['checked'][0]['prompt'], '<item n="2" is="search title">' ) && str_contains( $w['checked'][1]['prompt'], '<item n="3" is="search description"><en>What the tide' ) && 2 === substr_count( $w['checked'][1]['prompt'], ' is="' ), 'so does each reading' );
ok( is_int( $es ) && 1 === count( $w['asked'] ) && str_starts_with( get_post_meta( $es, '_sn_seo_title', true ), 'Tideso ando boatso' ) && str_starts_with( get_post_meta( $es, '_sn_meta_description', true ), 'Whato theo tideo' ), 'an answer that keeps the mark is taken, each text in its place' );

$run( $add( 'one', array( '_sn_meta_description' => $about ) ) );
$sent = $w['asked'][0]['input']['content'];
ok( str_contains( $sent, '<p data-n="2" data-is="search description">What the tide' ) && ! str_contains( $sent, 'search title' ), 'a note without a search title: the description is marked where it is' );

foreach ( array( 'the translation' => $w['asked'][0]['instruction'], 'the reading of the Spanish alone' => sn_note_es_reads_well(), 'the reading beside the English' => sn_note_es_says_the_same() ) as $who => $text ) {
	ok( 1 === substr_count( $text, SN_NOTE_ES_LENGTHS ), "$who is told both lengths" );
}
ok( str_contains( SN_NOTE_ES_LENGTHS, 'at most ' . SN_HEALTH_SEARCH_TITLE_MAX . ' characters' ) && str_contains( SN_NOTE_ES_LENGTHS, '130 to 155' ) && str_word_count( SN_NOTE_ES_LENGTHS ) < 50, 'the title is held to the length that Content Health reads, and both are said in few words' );

$long = str_repeat( 'mareas ', 9 ) . 'y barcos'; // 71 characters.
$w['answer'] = static fn( $c ) => preg_replace( '~(<p data-n="2")[^>]*>.*?</p>~s', '$1>' . $long . '</p>', snt_test_spanish( $c ) );
$es = $run( $add( 'long', array( '_sn_seo_title' => 'Tides and boats: how to tie one' ) ) );
ok( is_int( $es ) && 1 === count( $w['asked'] ) && $long === get_post_meta( $es, '_sn_seo_title', true ), 'a search title that comes back longer, without its mark, is stored as it came' );
ok( sn_health_search_title_is_long( $long ), 'and Content Health lists it' );
done();
