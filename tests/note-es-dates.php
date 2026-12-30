<?php
/**
 * The date a page sends (Last-Modified) and the notes in Spanish: whoever read
 * a page before one of them changed gets the new page, not a 304. The two
 * validator files are the real ones; the edge is replaced.
 *
 * Run: php tests/note-es-dates.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-site.php';
$old = time() - 3600; // every page was last changed, and read, an hour ago.
function get_post_modified_time( $f, $gmt, $p ) { return $GLOBALS['edited'][ get_post( $p )->ID ?? 0 ] ?? $GLOBALS['old']; }
function update_post_meta( $id, $k, $v ) { meta( $id, $k, $v ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['post_rows'][ $id ][ $k ] ); $GLOBALS['changed']++; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; }
function has_shortcode( $c, $t ) { return false; }
function sn_cf_is_configured() { return $GLOBALS['configured'] ?? true; }
function sn_cf_note_tags_supported() { return true; }
function sn_cf_purge_note( $id, $post, $also ) { $GLOBALS['at_purge'] = get_post( $id ) && fresh( $id ); }
function sn_cf_purge_post_copies( $id, $post ) { sn_cf_purge_note( $id, $post, array() ); }
function sn_cf_listed_fields( $post, array $extra ) { return array( $post->post_title, $post->post_name, $post->post_excerpt ); } // tests/cloudflare-purge-save.php has the real one.
function sn_cf_purge_urls( $urls ) {}
function sn_indexnow_on_insert( ...$a ) {}
require __DIR__ . '/../inc/seo-validators.php';
require __DIR__ . '/../inc/seo-delivery-parts.php';
require __DIR__ . '/../inc/bilingual.php';

/** Does a visitor who read this page a minute after it last changed get it again? */
function fresh( $id ) {
	return ! sn_seo_singular_not_modified( $GLOBALS['old'] + 60, sn_seo_singular_last_modified_gmt( get_post( $id ) ), sn_seo_render_changed_gmt() );
}
/** The pages of a new site that are sent again after an event, of those asked about. */
$after = static function ( $event, array $ids ) {
	note_es_site();
	$GLOBALS['edited'] = array();
	unset( $GLOBALS['at_purge'] );
	$GLOBALS['options']['sn_render_changed_gmt'] = $GLOBALS['old'];
	if ( array_filter( $ids, 'fresh' ) ) { return 'sent again before anything happened'; }
	$event();
	return array_values( array_filter( $ids, 'fresh' ) );
};
$save = static function ( $id, array $now ) {
	$before = clone get_post( $id );
	foreach ( $now as $k => $v ) { get_post( $id )->$k = $v; }
	$GLOBALS['changed']++;
	do_action( 'wp_after_insert_post', $id, get_post( $id ), true, $before );
};

echo "Group: the read mark\n";
$mark = static function () { meta( 21, '_sn_es_read', '1' ); do_action( 'added_post_meta', 1, 21, '_sn_es_read', '1' ); };
ok( array( 21, 11 ) === $after( $mark, array( 21, 11, 20, 10, 13, 2 ) ), 'set: the Spanish note and its English one are sent again, no other page' );
ok( true === ( $GLOBALS['at_purge'] ?? null ), 'the date moves before the edge is cleared' );
$unmark = static function () { delete_post_meta( 20, '_sn_es_read' ); do_action( 'deleted_post_meta', array( 1 ), 20, '_sn_es_read', '' ); };
ok( array( 20, 10 ) === $after( $unmark, array( 20, 10, 21, 11, 13, 2 ) ), 'removed: the same two' );
ok( array() === $after( static function () { meta( 22, '_sn_es_read', '1' ); do_action( 'added_post_meta', 1, 22, '_sn_es_read', '1' ); }, array( 12, 13, 2 ) ), 'on a draft: nothing' );

echo "\nGroup: a Spanish note is published, renamed, taken off\n";
$pages = array( 12, 2, 20 ); // its English note, the home page in Spanish, another Spanish note.
ok( $pages === $after( static fn() => $save( 22, array( 'post_status' => 'publish' ) ), $pages ), 'first published: its English note, whose switch leads to it, and the pages that list it' );
ok( true === ( $GLOBALS['at_purge'] ?? null ), 'the date moves before the edge is cleared' );
ok( array( 10, 2, 21 ) === $after( static fn() => $save( 20, array( 'post_title' => 'Otra' ) ), array( 10, 2, 21 ) ), 'a new title: the same pages' );
ok( array( 4, 2 ) === $after( static fn() => $save( 20, array( 'post_excerpt' => 'Otro resumen.' ) ), array( 4, 2 ) ), 'a new summary: the list and the home page in Spanish, which show it' );
ok( array( 20, 10 ) === $after( static fn() => $save( 20, array( 'post_content' => 'Otro final.' ) ), array( 20, 10, 4, 2 ) ), 'a change no other page shows: the note and its English one' );
ok( array( 10, 2, 21 ) === $after( static fn() => $save( 20, array( 'post_status' => 'draft' ) ), array( 10, 2, 21 ) ), 'back to draft: the same pages' );
ok( array() === $after( static fn() => $save( 22, array( 'post_title' => 'Otra' ) ), array( 12, 2, 20 ) ), 'a draft that stays one: nothing' );
$delete = static function () { // what core does with a published post deleted without the trash: its rows, then the post.
	delete_post_meta( 20, '_sn_es_read' );
	do_action( 'deleted_post_meta', array( 1 ), 20, '_sn_es_read', '' );
	$post = get_post( 20 );
	unset( $GLOBALS['site'][20] );
	$GLOBALS['changed']++;
	do_action( 'after_delete_post', 20, $post );
};
ok( array( 10, 2, 21 ) === $after( $delete, array( 10, 2, 21 ) ), 'deleted: the same pages' );
ok( ! isset( $GLOBALS['post_rows'][20]['_sn_head_touched'] ), 'and no row of it stays behind' );

echo "\nGroup: an English note is edited\n";
ok( array( 20 ) === $after( static function () { $GLOBALS['edited'][10] = time(); }, array( 20, 21, 2 ) ), 'its Spanish note, which names it, sends the later date of the two' );

echo "\nGroup: without an edge\n";
$GLOBALS['configured'] = false;
ok( array( 21, 11 ) === $after( $mark, array( 21, 11, 13 ) ) && $pages === $after( static fn() => $save( 22, array( 'post_status' => 'publish' ) ), $pages ) && array( 10, 2 ) === $after( static fn() => $save( 20, array( 'post_status' => 'trash' ) ), array( 10, 2 ) ), 'the dates move all the same' );

done();
