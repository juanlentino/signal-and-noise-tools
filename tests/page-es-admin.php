<?php
/**
 * Standalone test: the Pages the engine translated, on core's own list of
 * Pages (inc/note-es-admin.php, inc/note-es-admin-pages.php): the button of a
 * row, the list of only those, and what the card shows.
 *
 * Run: php tests/page-es-admin.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
class SNT_Test_Exit extends Exception {}
$GLOBALS['nonce_ok'] = true;
function check_admin_referer( $a, $n = '_wpnonce' ) { if ( ! $GLOBALS['nonce_ok'] ) { throw new SNT_Test_Exit( 'nonce' ); } return 1; }
function wp_nonce_field( $a, $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="good" />'; }
function wp_die( $m = '', $c = 0 ) { throw new SNT_Test_Exit( "die $c" ); }
function wp_safe_redirect( $u ) { throw new SNT_Test_Exit( $u ); }
function wp_get_referer() { return $GLOBALS['from'] ?? false; }
function add_query_arg( $k, $v, $u ) { return $u . ( str_contains( $u, '?' ) ? '&' : '?' ) . $k . '=' . $v; }
function remove_query_arg( $k, $u ) { return preg_replace( '~[?&]' . $k . '=[^&]*~', '', $u ); }
function wp_admin_notice( $m, $a = array() ) { echo '<div class="notice notice-' . $a['type'] . '"><p>' . $m . '</p></div>'; }
function get_current_screen() { return (object) array( 'id' => $GLOBALS['screen'] ); }
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return 0.01; }
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
$w = &$GLOBALS['w'];
$w['caps'][2] = array( 'read' );
wp_set_current_user( 1 );
$html = static function ( $f, ...$a ) { ob_start(); $f( ...$a ); return ob_get_clean(); };
$post = static function ( $v ) { $_POST = array( 'sn_note_es' => $v ); try { do_action( 'admin_post_sn_note_es_row' ); } catch ( SNT_Test_Exit $e ) { return $e->getMessage(); } finally { $_POST = array(); } return 'returned'; };
$access = $page( 'accessibility', $p( 'Big letters.' ), array( 'post_title' => 'Accessibility' ) );
$now    = $page( 'now', $p( 'Reading a book.' ), array( 'post_title' => 'Now' ) );
$music  = $page( 'music', $p( 'Songs.' ) ); $musica = $page( 'musica', $p( 'Canciones.' ), array( 'meta_input' => array( '_sn_en_counterpart' => $music ) ) );
sn_note_es_start(); $tick();
$es  = sn_note_es_any( $access );
$row = static fn( $id ) => array_keys( apply_filters( 'page_row_actions', array( 'edit' => 'x' ), get_post( $id ) ) );

echo "Group: the list of Pages\n";
ok( array( 'edit', 'sn_again' ) === $row( $es ), 'a translated Page: Translate again' );
ok( array( 'edit' ) === $row( $musica ) && array( 'edit' ) === $row( $access ), 'not one the owner wrote, nor the English one' );
$states = static fn( $id ) => apply_filters( 'display_post_states', array( 'x' => 'X' ), get_post( $id ) );
ok( array( 'x' => 'X' ) === $states( $es ) && array( 'x' => 'X' ) === $states( $musica ) && array( 'x' => 'X' ) === $states( $access ), 'nothing is added beside a title' );
$GLOBALS['screen'] = 'edit-page';
ok( str_contains( $html( 'do_action', 'admin_footer-edit.php' ), '<form id="sn-note-es-row" method="post"' ), 'the form its buttons belong to' );
$GLOBALS['screen'] = 'edit-page'; $_GET = array( 'sn_note_es_result' => 'queued:1' );
ok( str_contains( $html( 'do_action', 'admin_notices' ), 'In the queue for a new translation. (1)' ), 'and the notice with the outcome' );
$GLOBALS['screen'] = 'edit-post';
ok( '' === $html( 'do_action', 'admin_notices' ) && '' === $html( 'do_action', 'admin_footer-edit.php' ), 'on no other list' );
$_GET = array();

echo "\nGroup: a button of a row\n";
$GLOBALS['from'] = 'https://example.test/wp-admin/edit.php?post_type=page&sn_es_made=1';
$at = static fn() => sn_note_es_state( $access )['state'];
ok( str_ends_with( $post( "again:$es" ), 'post_type=page&sn_es_made=1&sn_note_es_result=queued:1' ) && 'queued' === $at(), 'puts it in the queue and goes back to the list' );
sn_note_es_set_state( $access, 'done' );
$GLOBALS['from'] = false;
ok( str_contains( $post( "again:$es" ), 'edit.php?post_type=page' ) && 'queued' === $at(), 'with no page to go back to: the list of Pages' );
sn_note_es_set_state( $access, 'done' );
ok( 'die 400' === $post( "again:$musica" ) && 'die 400' === $post( "again:$access" ) && 'die 400' === $post( "read:$es" ) && 'done' === $at(), 'one the owner wrote, an English one, or another word is refused' );
wp_set_current_user( 2 );
ok( 'die 403' === $post( "again:$es" ) && array( 'edit' ) === $row( $es ) && 'done' === $at(), 'no capability: no button, and nothing changes' );
wp_set_current_user( 1 );
$GLOBALS['nonce_ok'] = false;
ok( 'nonce' === $post( "again:$es" ) && 'done' === $at(), 'no nonce: nothing changes' );
$GLOBALS['nonce_ok'] = true;

echo "\nGroup: only the translated ones\n";
$vars = array( 'post_type' => 'page' );
$GLOBALS['pagenow'] = 'edit.php';
ok( $vars === apply_filters( 'request', $vars ), 'the list as it is' );
$_GET = array( 'sn_es_made' => '1' );
ok( array( 'post_type' => 'page', 'meta_key' => '_sn_es_text_hash' ) === apply_filters( 'request', $vars ), 'asked for: those the engine wrote' );
ok( array( 'post_type' => 'post' ) === apply_filters( 'request', array( 'post_type' => 'post' ) ), 'of no other type' );
$GLOBALS['pagenow'] = 'index.php';
ok( $vars === apply_filters( 'request', $vars ), 'and on no other screen' );
$_GET = array();

echo "\nGroup: the card\n";
sn_note_es_set_state( $now, 'failed', array( 'reason' => 'It <i>broke</i>' ) );
$rows = array_column( sn_note_es_facts()['pages']['rows'], null, 'id' );
ok( array( 'id' => $access, 'title' => 'Accessibility', 'url' => get_permalink( $es ), 'state' => 'Up to date' ) === $rows[ $access ], 'one row for each: its English title, its Spanish address, where it stands' );
ok( '' === $rows[ $now ]['url'] && 'Failed: It <i>broke</i>' === $rows[ $now ]['state'] && ! isset( $rows[ $music ] ), 'one that failed has no address yet, and one the owner wrote is not here' );
sn_note_es_set_state( $now, 'queued' );
ok( 'In the queue' === array_column( sn_note_es_facts()['pages']['rows'], 'state', 'id' )[ $now ], 'one that waits' );
sn_note_es_set_state( $now, '' );
ok( 'Not made yet' === array_column( sn_note_es_facts()['pages']['rows'], 'state', 'id' )[ $now ], 'one that was never asked for' );
done();
