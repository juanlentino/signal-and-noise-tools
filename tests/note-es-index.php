<?php
/**
 * Where a Spanish note is announced: the indexable predicate, core's sitemap
 * and IndexNow, from the day it is published and while its English one is listed.
 *
 * Run: php tests/note-es-index.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
function sn_setting( $k, $d = '' ) { return 'indexnow.enabled' === $k ? true : $d; }
require __DIR__ . '/lib/note-es-site.php';
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; }
function wp_schedule_single_event( $at, $hook, $args = array() ) { $GLOBALS['sent'] = array_merge( $GLOBALS['sent'] ?? array(), $args[0] ); return true; }
function sn_schema_date_modified( $p ) { return '2026-12-29'; }
require __DIR__ . '/../inc/bilingual.php';
require __DIR__ . '/../inc/sitemap.php';
require __DIR__ . '/../inc/indexnow.php';
require __DIR__ . '/../inc/admin-post-actions/indexnow.php';
note_es_site();
$GLOBALS['options']['sn_indexnow_key'] = str_repeat( 'a', 32 );

echo "Group: indexable\n";
ok( true === sn_post_is_indexable( 20 ) && true === sn_post_is_indexable( 21 ) && false === sn_post_is_indexable( 22 ), 'every published note is, and a draft is not' );
meta( 20, '_sn_noindex', '1' );
ok( false === sn_post_is_indexable( 20 ), 'the page\'s own noindex still wins' );
meta( 20, '_sn_noindex', '' );

echo "\nGroup: core's sitemap\n";
$left_out = static fn( $type ) => apply_filters( 'wp_sitemaps_posts_query_args', array(), $type )['post__not_in'] ?? array();
ok( array() === $left_out( 'sn_note_es' ) && array() === $left_out( 'post' ), 'the notes are all in, in both languages' );
meta( 11, '_sn_noindex', '1' );
ok( array( 21 ) === $left_out( 'sn_note_es' ) && array( 11 ) === $left_out( 'post' ), 'an unlisted one is left out with its Spanish one' );

echo "\nGroup: IndexNow\n";
$ping = static function ( $fn ) { $GLOBALS['sent'] = array(); $fn(); return $GLOBALS['sent']; };
$read = get_post( 20 ); $shut = get_post( 21 ); // The English one of the second is unlisted.
ok( array( 'https://x.test/notas/leida/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_insert( 20, $read, true, null ) ), 'a note and its list are sent' );
ok( array() === $ping( static fn() => sn_indexnow_on_insert( 21, $shut, true, null ) ), 'one whose English one is unlisted is not' );
ok( array( 'https://x.test/notas/leida/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_transition( 'draft', 'publish', $read ) ), 'a note that leaves the site is sent once more' );
ok( array( 'https://x.test/notas/sin-leer/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_transition( 'draft', 'publish', $shut ) ) && array( 'https://x.test/notas/sin-leer/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_delete( 21, $shut ) ), 'so is the other: that an address is gone is told whatever its English one says' );
ok( array( 'https://x.test/notes/read-one/', 'https://x.test/notes/' ) === $ping( static fn() => sn_indexnow_on_insert( 10, get_post( 10 ), true, null ) ), 'an English note sends its own list' );
unset( $GLOBALS['site'][4] ); // As when the list's page is older than the 100 newest: the button names it itself.
$all = $ping( static fn() => sn_handle_indexnow_ping_now( array() ) );
ok( array( 'https://x.test/notas/leida/' ) === array_values( preg_grep( '~/notas/.~', $all ) ) && in_array( 'https://x.test/notas/', $all, true ) && in_array( 'https://x.test/notes/read-one/', $all, true ), 'the button that sends the recent content: the note and its list, not the one that is out of search' );

done();
