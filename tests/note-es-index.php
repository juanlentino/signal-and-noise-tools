<?php
/**
 * Where a Spanish note is announced: the indexable predicate, core's sitemap
 * and IndexNow, all three only after the owner has read it.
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
ok( true === sn_post_is_indexable( 20 ) && false === sn_post_is_indexable( 21 ) && false === sn_post_is_indexable( 22 ), 'a read note is, an unread one and a draft are not' );
ok( true === sn_post_is_indexable( 11 ), 'the original of an unread note is' );
meta( 20, '_sn_noindex', '1' );
ok( false === sn_post_is_indexable( 20 ), 'the page\'s own noindex still wins' );
meta( 20, '_sn_noindex', '' );

echo "\nGroup: core's sitemap\n";
$left_out = static fn( $type ) => apply_filters( 'wp_sitemaps_posts_query_args', array(), $type )['post__not_in'] ?? array();
ok( array( 21 ) === $left_out( 'sn_note_es' ), 'the unread note is left out and the read one is in' );
ok( array() === $left_out( 'post' ), 'the English notes are all in' );
meta( 21, '_sn_es_read', '1' );
ok( array() === $left_out( 'sn_note_es' ), 'once read, it is in' );
meta( 21, '_sn_es_read', '' );

echo "\nGroup: IndexNow\n";
$ping = static function ( $fn ) { $GLOBALS['sent'] = array(); $fn(); return $GLOBALS['sent']; };
$read = get_post( 20 ); $unread = get_post( 21 );
ok( array( 'https://x.test/notas/leida/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_insert( 20, $read, true, null ) ), 'a read note and its list are sent' );
ok( array() === $ping( static fn() => sn_indexnow_on_insert( 21, $unread, true, null ) ), 'an unread one is not' );
ok( array( 'https://x.test/notas/leida/', 'https://x.test/notas/' ) === $ping( static fn() => sn_indexnow_on_transition( 'draft', 'publish', $read ) ), 'a read note that leaves the site is sent once more' );
ok( array() === $ping( static fn() => sn_indexnow_on_transition( 'draft', 'publish', $unread ) ) && array() === $ping( static fn() => sn_indexnow_on_delete( 21, $unread ) ), 'an unread one was never announced, so nothing is sent' );
ok( array( 'https://x.test/notes/read-one/', 'https://x.test/notes/' ) === $ping( static fn() => sn_indexnow_on_insert( 10, get_post( 10 ), true, null ) ), 'an English note sends its own list' );
unset( $GLOBALS['site'][4] ); // As when the list's page is older than the 100 newest: the button names it itself.
$all = $ping( static fn() => sn_handle_indexnow_ping_now( array() ) );
ok( array( 'https://x.test/notas/leida/' ) === array_values( preg_grep( '~/notas/.~', $all ) ) && in_array( 'https://x.test/notas/', $all, true ) && in_array( 'https://x.test/notes/unread-one/', $all, true ), 'the button that sends the recent content: the read note and its list, not the unread one' );

done();
