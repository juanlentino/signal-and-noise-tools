<?php
/**
 * The notes in Spanish (inc/note-es.php): the post type, the pair, the read
 * mark, the tag names, and what the language helpers answer for them.
 *
 * Run: php tests/note-es.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-site.php';
require __DIR__ . '/../inc/bilingual.php';
note_es_site();
do_action( 'init' );

echo "Group: the post type\n";
$t = $GLOBALS['registered_type']['sn_note_es'] ?? array();
ok( SN_NOTE_ES_TYPE === 'sn_note_es' && true === ( $t['public'] ?? null ) && true === $t['show_in_rest'], 'public, and the block editor opens it' );
ok( true === ( $t['exclude_from_search'] ?? null ) && false === ( $t['has_archive'] ?? null ), 'out of the site search, no archive of its own' );
ok( array( 'slug' => 'notas', 'with_front' => false, 'feeds' => false ) === ( $t['rewrite'] ?? null ), '/notas/<slug>/, no feed addresses' );
ok( 'edit.php' === ( $t['show_in_menu'] ?? null ) && 'post' === $t['capability_type'] && true === $t['map_meta_cap'], 'under Posts, with the capabilities of a post' );
ok( array( 'create_posts' => 'do_not_allow' ) === ( $t['capabilities'] ?? null ), 'made by the translation only: no Add button, no New item' );
$s = (array) ( $t['supports'] ?? array() );
ok( ! array_diff( array( 'title', 'editor', 'excerpt', 'revisions', 'custom-fields' ), $s ) && ! array_intersect( array( 'comments', 'trackbacks' ), $s ), 'title, text, excerpt, revisions and its rows; no comments, no pings' );
$m = $GLOBALS['registered_meta'];
ok( isset( $m['page']['_sn_en_counterpart'], $m['sn_note_es']['_sn_en_counterpart'], $m['sn_note_es']['_sn_es_read'] ) && ! isset( $m['page']['_sn_es_read'], $m['post'] ), 'the pair row on both kinds, the read mark on the Spanish note alone' );
$may = static fn( $type, $key ) => ( $m[ $type ][ $key ]['auth_callback'] )( true, $key, 4 );
ok( ! $may( 'sn_note_es', '_sn_en_counterpart' ) && $may( 'page', '_sn_en_counterpart' ) && $may( 'sn_note_es', '_sn_es_read' ), 'the pair row of a note is set by the translation only; on a page, and for the read mark, whoever may edit it can' );

echo "\nGroup: the pair\n";
ok( 20 === sn_note_es_for( 10 ) && 20 === sn_note_es_any( 10 ), 'an English note finds its published Spanish one' );
ok( 0 === sn_note_es_for( 12 ) && 22 === sn_note_es_any( 12 ), 'a draft is found only by the call that asks for any status' );
ok( 0 === sn_note_es_for( 13 ) && 0 === sn_note_es_any( 13 ) && 0 === sn_note_es_for( 3 ) && 0 === sn_note_es_for( 0 ), 'none without one, for a page, or for no id' );
ok( 10 === sn_note_es_original( 20 ) && 12 === sn_note_es_original( 22 ) && 0 === sn_note_es_original( 10 ) && 0 === sn_note_es_original( 2 ), 'the Spanish note names its original; nothing else does' );
put( 23, 'sn_note_es', 'publish', 'mal', array( '_sn_en_counterpart' => 3 ) );
put( 5, 'page', 'publish', 'otra', array( '_sn_en_counterpart' => 13 ) );
ok( 0 === sn_note_es_original( 23 ) && 0 === sn_lang_en_counterpart( 5 ) && 0 === sn_lang_es_counterpart( 3 ) - 4, 'a note pairs with a note and a page with a page' );
put( 40, 'page', 'publish', 'essay' );
put( 41, 'page', 'publish', 'ensayo', array( '_sn_en_counterpart' => 40 ) );
foreach ( array( 20, 41 ) as $id ) { $GLOBALS['site'][ $id ]->post_password = 'x'; }
$GLOBALS['changed']++;
ok( 0 === sn_note_es_for( 10 ) && 0 === sn_lang_es_counterpart( 10 ) && 0 === sn_lang_es_counterpart( 40 ) && 20 === sn_note_es_any( 10 ), 'one with a password is not named to a visitor; the translation still knows it' );
$GLOBALS['site'][20]->post_password = ''; $GLOBALS['changed']++;
ok( true === sn_note_es_is_read( 20 ) && false === sn_note_es_is_read( 21 ), 'the read mark' );

echo "\nGroup: one request\n";
$GLOBALS['queries'] = 0;
foreach ( array( 10, 11, 12, 13, 10, 11 ) as $id ) { sn_note_es_for( $id ); }
ok( 1 === $GLOBALS['queries'], 'one query answers for every note of a page' );
$GLOBALS['site'][22]->post_status = 'publish'; $GLOBALS['changed']++;
ok( 22 === sn_note_es_for( 12 ), 'a note published in this request is found in this request' );
$GLOBALS['site'][22]->post_status = 'trash'; $GLOBALS['changed']++;
ok( 0 === sn_note_es_for( 12 ) && 0 === sn_note_es_any( 12 ), 'a note in the trash is not' );

echo "\nGroup: the viewed page\n";
$pair = static fn( $en, $es ) => array( 'en' => "https://x.test/notes/$en/", 'es' => "https://x.test/notas/$es/" );
$GLOBALS['q'] = 20;
ok( 'es' === sn_lang_current() && 'es_AR' === sn_lang_og_locale() && 'es-AR' === sn_lang_schema_language(), 'a Spanish note is in Spanish' );
ok( $pair( 'read-one', 'leida' ) === sn_lang_pair_urls(), 'and knows both addresses' );
$GLOBALS['q'] = 10;
ok( 'en' === sn_lang_current() && $pair( 'read-one', 'leida' ) === sn_lang_pair_urls(), 'its original is in English and knows the same two' );
$GLOBALS['q'] = 11;
ok( $pair( 'unread-one', 'sin-leer' ) === sn_lang_pair_urls(), 'the switch works before the note is read' );
$GLOBALS['q'] = 13;
ok( array() === sn_lang_pair_urls(), 'no pair without a Spanish note' );
$GLOBALS['q'] = $GLOBALS['posts_page'] = 3;
$both = array( 'en' => 'https://x.test/notes/', 'es' => 'https://x.test/notas/' );
ok( is_home() && ! is_singular() && 'en' === sn_lang_current() && $both === sn_lang_pair_urls() && $both === sn_note_es_hreflang_pair( $both ), '/notes/, the page of the posts, knows /notas/, in the switch and in hreflang' );
meta( 3, '_sn_noindex', '1' );
ok( array() === sn_note_es_hreflang_pair( $both ), 'and names no pair in hreflang while it stays out of search' );
meta( 3, '_sn_noindex', '' );
$GLOBALS['posts_page'] = 0;
put( 24, 'sn_note_es', 'publish', 'huerfana' );
$GLOBALS['q'] = 24;
ok( 'es' === sn_lang_current() && array() === sn_lang_pair_urls(), 'a Spanish note without its original is still in Spanish' );
ok( 'https://x.test/notas/' === get_permalink( 4 ) && 4 === sn_lang_es_counterpart( 3 ), 'the list is an ordinary pair of pages' );

$spanish = static fn( ...$ids ) => array_map( 'sn_lang_is_spanish_post', $ids );
ok( array( true, true, true ) === $spanish( 2, 4, 20 ) && array( false, false, false ) === $spanish( 1, 3, 10 ), 'a paired page and a note in Spanish are Spanish; the pages and notes they translate are not' );

echo "\nGroup: links on a Spanish page\n";
$go = static fn( $href ) => sn_lang_link_target( $href );
ok( array( 'lang' => 'es', 'url' => 'https://x.test/notas/leida/' ) === $go( '/notes/read-one/' ), 'a link to an English note goes to its Spanish one' );
ok( 'https://x.test/notas/leida/?a=1#fin' === $go( 'https://x.test/notes/read-one?a=1#fin' )['url'], 'with its query and its place' );
ok( 'en' === $go( '/notes/english-only/' )['lang'] && 'en' === $go( '/notes/tags/' )['lang'] && 'en' === $go( '/tag/x/' )['lang'], 'a note only in English says so' );
ok( array( 'lang' => 'es', 'url' => '/notas/leida/' ) === $go( '/notas/leida/' ), 'a link to a Spanish note is left as it is' );
ok( 'https://x.test/notas/' === $go( '/notes/' )['url'], 'the list goes to the list' );

echo "\nGroup: tag names\n";
$tag = static function ( $slug, $name ) { $t = new WP_Term(); $t->slug = $slug; $t->name = $name; return sn_note_es_tag_label( $t ); };
ok( 'Autoría' === $tag( 'authorship', 'Authorship' ) && 'New Tag' === $tag( 'new-tag', 'New Tag' ), 'the Spanish name, or the English one when there is none' );
$in_use = explode( ' ', 'ai-detection ai-disclosure ai-music ai-training artist-verification authorship black-box-royalties c2pa content-authenticity creation-time-capture cryptographic-signatures digital-identity fair-use freelance-business independent-artists legacy-catalog music-distribution music-industry music-metadata music-production music-rights music-royalties practical provenance-adoption standards verification-limits writing' );
ok( 27 === count( $in_use ) && ! array_diff( $in_use, array_keys( sn_note_es_tag_labels() ) ), 'every tag in use has one' );
ok( ! preg_grep( '~[<>&]|\x{2014}~u', sn_note_es_tag_labels() ), 'plain text' );
ok( 'Regalías black box' === $tag( 'black-box-royalties', 'Black Box Royalties' ), 'the royalties nobody could match keep the name the trade gives them' );
ok( 'Adopción de la Firma de Origen' === $tag( 'provenance-adoption', 'Provenance Adoption' ), 'and the tag about provenance has its Spanish name' );

echo "\nGroup: the address rule\n";
$GLOBALS['options']['rewrite_rules'] = array( 'notes/([^/]+)/?$' => 'index.php?name=$matches[1]' );
sn_note_es_flush_rules();
ok( array( false ) === $GLOBALS['flushed'], 'stored rules without /notas/ are made again, .htaccess untouched' );
$GLOBALS['options']['rewrite_rules']['notas/([^/]+)(?:/([0-9]+))?/?$'] = 'index.php?sn_note_es=$matches[1]&page=$matches[2]';
sn_note_es_flush_rules();
ok( 1 === count( $GLOBALS['flushed'] ), 'and only then' );

done();
