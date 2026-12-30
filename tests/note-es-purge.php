<?php
/**
 * The edge cache and the notes in Spanish (inc/note-es-purge.php): what a save,
 * a removal and the read mark clear.
 *
 * Run: php tests/note-es-purge.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-site.php';
function sn_cf_is_configured() { return $GLOBALS['configured'] ?? true; }
function sn_cf_note_tags_supported() { return $GLOBALS['tags'] ?? true; }
function sn_cf_purge_note( $id, $post, $also ) { $GLOBALS['cleared'][] = array( 'note', $id, ...$also ); }
function sn_cf_listed_fields( $post, array $extra ) { return array( $post->post_title, $post->post_name, $post->post_excerpt ); } // tests/cloudflare-purge-save.php has the real one.
function sn_cf_purge_post_copies( $id, $post ) { $GLOBALS['cleared'][] = array( 'copies', $id ); }
function sn_cf_purge_urls( $urls ) { $GLOBALS['cleared'][] = array( 'urls', array_values( $urls ) ); }
function update_post_meta( $id, $k, $v ) {} // The dates are tests/note-es-dates.php's.
function delete_post_meta( $id, $k ) {}
function sn_seo_record_render_change() { $GLOBALS['moved'] = ( $GLOBALS['moved'] ?? 0 ) + 1; }
function sn_indexnow_on_insert( $id, $post, $update, $before ) { if ( sn_note_es_is_read( $id ) ) { $GLOBALS['cleared'][] = array( 'ping', $id ); } }
require __DIR__ . '/../inc/bilingual.php';
note_es_site();

/** What one event cleared. */
$did  = static function ( $fn ) { $GLOBALS['cleared'] = array(); $fn(); return $GLOBALS['cleared']; };
$save = static fn( $id, $before = null ) => static fn() => do_action( 'wp_after_insert_post', $id, get_post( $id ), true, $before );
$was  = static function ( $id, $more ) { $p = clone get_post( $id ); foreach ( $more as $k => $v ) { $p->$k = $v; } return $p; };
$es   = 'https://x.test/notas/leida/';
$en   = 'https://x.test/notes/read-one/';

echo "Group: a Spanish note is saved\n";
ok( array( array( 'note', 20, 10 ), array( 'urls', array( $es, $en ) ) ) === $did( $save( 20, get_post( 20 ) ) ), 'its tag and its original\'s, whose switch names it, with the lists\' tag, and both addresses' );
ok( array( array( 'copies', 20 ), array( 'urls', array( $es, 'https://x.test/notas/antes/', $en ) ) ) === $did( $save( 20, $was( 20, array( 'post_name' => 'antes' ) ) ) ), 'with a new address: every page, since the search list of each Spanish one has it, and the old address too' );
ok( array( 'copies', 20 ) === $did( $save( 20, $was( 20, array( 'post_title' => 'Antes' ) ) ) )[0] && array( 'copies', 20 ) === $did( $save( 20, $was( 20, array( 'post_status' => 'draft' ) ) ) )[0], 'with a new title, or published for the first time: every page' );
ok( array( 'copies', 20 ) === $did( $save( 20, $was( 20, array( 'post_excerpt' => 'Antes.' ) ) ) )[0] && array( 'note', 20, 10 ) === $did( $save( 20, $was( 20, array( 'post_content' => 'Antes.' ) ) ) )[0], 'with a new summary, which the lists show: every page; a change only the note shows: the two notes and the lists' );
ok( array() === $did( $save( 22, $was( 22, array() ) ) ), 'a draft was never at the edge' );
$GLOBALS['tags'] = false;
ok( array( 'copies', 20 ) === $did( $save( 20, get_post( 20 ) ) )[0], 'a theme that does not tag single notes: the whole set' );
$GLOBALS['tags'] = true;

echo "\nGroup: a Spanish note leaves the site\n";
$published = $was( 20, array() );
$GLOBALS['site'][20]->post_status = 'draft'; $GLOBALS['changed']++;
ok( array( array( 'copies', 20 ), array( 'urls', array( $es, $en ) ) ) === $did( $save( 20, $published ) ), 'every page, since the search list of each Spanish one links to it, and the address it had while it was published' );
$GLOBALS['site'][20]->post_status = 'publish'; $GLOBALS['changed']++;
ok( array( 'copies', 20 ) === $did( static fn() => do_action( 'after_delete_post', 20, get_post( 20 ) ) )[0], 'a permanent delete as well' );
ok( array() === $did( static fn() => do_action( 'after_delete_post', 22, get_post( 22 ) ) ) && array() === $did( static fn() => do_action( 'after_delete_post', 10, get_post( 10 ) ) ), 'not for a draft, nor for an English note, which has its own' );

echo "\nGroup: an English note is saved\n";
ok( array( array( 'urls', array( $es ) ) ) === $did( $save( 10, get_post( 10 ) ) ), 'its Spanish note is cleared too' );
ok( array() === $did( $save( 13, get_post( 13 ) ) ) && array() === $did( $save( 12, get_post( 12 ) ) ), 'nothing more when it has none published' );

echo "\nGroup: the read mark\n";
$mark = static fn( $hook, $id, $key = '_sn_es_read', $value = '1' ) => static fn() => do_action( $hook, 1, $id, $key, $value );
meta( 21, '_sn_es_read', '1' );
$out = $did( $mark( 'added_post_meta', 21 ) );
ok( array( 'note', 21, 11 ) === $out[0] && array( 'https://x.test/notas/sin-leer/', 'https://x.test/notes/unread-one/' ) === $out[1][1] && array( 'ping', 21 ) === $out[2], 'both pages say something else now: cleared, and IndexNow is told' );
meta( 21, '_sn_es_read', '' );
ok( array( 'note', 'urls' ) === array_column( $did( $mark( 'updated_post_meta', 21 ) ), 0 ) && array( 'note', 'urls' ) === array_column( $did( $mark( 'deleted_post_meta', 21 ) ), 0 ), 'taken away: cleared, nobody is told' );
ok( array() === $did( $mark( 'added_post_meta', 21, '_sn_es_read', '' ) ) && array() === $did( $mark( 'added_post_meta', 21, '_sn_es_read', false ) ), 'a first row that says not read changes no page' );
$said = array();
set_error_handler( static function ( $n, $m ) use ( &$said ) { $said[] = $m; return true; } );
$out = $did( $mark( 'added_post_meta', 21, '_other', array( 'a' ) ) );
restore_error_handler();
ok( array() === $out && array() === $said, 'another row, which may hold a list, passes by without a word' );
ok( array() === $did( $mark( 'updated_post_meta', 21, '_other' ) ) && array() === $did( $mark( 'added_post_meta', 22 ) ) && array() === $did( $mark( 'added_post_meta', 10 ) ), 'no other row, no draft, no English note' );

echo "\nGroup: a Page in Spanish\n";
put( 30, 'page', 'publish', 'accessibility' ); put( 31, 'page', 'publish', 'accesibilidad', array( '_sn_en_counterpart' => 30, '_sn_es_text_hash' => 'x', '_sn_es_read' => '1' ) );
$dated = static function ( $fn ) use ( $did ) { $GLOBALS['moved'] = 0; $did( $fn ); return $GLOBALS['moved']; };
$out   = $did( $mark( 'added_post_meta', 31 ) );
ok( array( array( 'copies', 31 ), array( 'urls', array( 'https://x.test/accesibilidad/', 'https://x.test/accessibility/' ) ), array( 'ping', 31 ) ) === $out && 1 === $dated( $mark( 'added_post_meta', 31 ) ), 'read: every page, since any of them may link to it, both addresses, and IndexNow is told' );
ok( array() === $did( $mark( 'added_post_meta', 2 ) ) && array() === $did( $mark( 'added_post_meta', 30 ) ), 'a Page the owner wrote in Spanish waits for no mark, and an English one has none' );
$turns = static fn( $id, $status ) => $dated( $save( $id, $was( $id, array( 'post_status' => $status ) ) ) );
ok( 1 === $turns( 31, 'draft' ) && 0 === $turns( 31, 'publish' ) && 0 === $turns( 30, 'draft' ), 'it comes out: the pages that now lead to it are sent again; a later save, or an English Page, moves its own date' );
ok( array( 'copies', 31 ) === $did( static fn() => sn_note_es_purge( get_post( 31 ) ) )[0], 'a window of it that turns: every page as well, since only a note has a tag of its own' );
ok( array() === $did( $save( 31, get_post( 31 ) ) ), 'the save itself clears the edge as any Page does' );
$GLOBALS['site'][31]->post_status = 'trash'; $GLOBALS['changed']++;
ok( 1 === $turns( 31, 'publish' ) && 0 === $turns( 31, 'draft' ), 'it leaves: the same' );

echo "\nGroup: without an edge\n";
$GLOBALS['configured'] = false;
meta( 21, '_sn_es_read', '1' );
ok( array() === $did( $save( 20 ) ) && array() === $did( $save( 10 ) ) && array( array( 'ping', 21 ) ) === $did( $mark( 'added_post_meta', 21 ) ), 'nothing to clear, and IndexNow is still told' );

done();
