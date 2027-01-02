<?php
/**
 * Standalone test: the notes in Spanish in the admin: the columns, the row and
 * bulk action, the box in the editor (inc/note-es-admin*.php). Every change
 * asks for a nonce, the capability and a POST; core's bulk menu brings its own
 * nonce.
 *
 * Run: php tests/note-es-admin.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
class SNT_Test_Exit extends Exception {}
$GLOBALS['nonce_ok'] = true;
function check_admin_referer( $a, $n = '_wpnonce' ) { $GLOBALS['nonce_asked'][] = $a; if ( ! $GLOBALS['nonce_ok'] ) { throw new SNT_Test_Exit( 'nonce' ); } return 1; }
function wp_nonce_field( $a, $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="good" />'; }
function wp_die( $m = '', $c = 0 ) { throw new SNT_Test_Exit( 'die ' . ( is_array( $c ) ? $c['response'] : $c ) ); }
function wp_safe_redirect( $u ) { throw new SNT_Test_Exit( $u ); }
function wp_get_referer() { return 'https://example.test/wp-admin/edit.php?post_type=sn_note_es&sn_note_es_result=queued:9'; }
function add_query_arg( $k, $v, $u ) { return $u . ( str_contains( $u, '?' ) ? '&' : '?' ) . $k . '=' . $v; }
function remove_query_arg( $k, $u ) { return preg_replace( '~[?&]' . $k . '=[^&]*~', '', $u ); }
function get_edit_post_link( $id ) { return admin_url( "post.php?post=$id&action=edit" ); }
function add_meta_box( ...$a ) { $GLOBALS['boxes'][] = $a; }
function wp_admin_notice( $m, $a = array() ) { echo '<div class="notice notice-' . $a['type'] . ( empty( $a['dismissible'] ) ? '' : ' is-dismissible' ) . '"><p>' . $m . '</p></div>'; } // Core's markup.
function get_current_screen() { return (object) array( 'id' => $GLOBALS['screen'] ); }
require __DIR__ . '/../inc/note-es-translate.php';
$w = &$GLOBALS['w'];
$w['caps'][1] = true; $w['caps'][2] = array( 'read' ); wp_set_current_user( 1 );
$html = static function ( $f, ...$a ) { ob_start(); $f( ...$a ); return ob_get_clean(); };
$trip = static function ( $f ) { try { $f(); } catch ( SNT_Test_Exit $e ) { return $e->getMessage(); } return 'returned'; };
$note = static fn( $name ) => wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $name, 'post_name' => sanitize_title( $name ), 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $name comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
$a = $note( 'Tides <b>& boats</b>' ); $b = $note( 'Harbor' );
sn_note_es_start(); sn_note_es_tick(); sn_note_es_tick();
$ea = sn_note_es_for( $a ); $eb = sn_note_es_for( $b );

// Columns.
$cols = apply_filters( 'manage_sn_note_es_posts_columns', array( 'cb' => '', 'title' => 'Title', 'date' => 'Date' ) );
ok( array( 'cb', 'title', 'sn_original', 'sn_state', 'date' ) === array_keys( $cols ), 'two columns before the date: Original, State' );
$cell = static fn( $c, $id ) => $html( 'do_action', 'manage_sn_note_es_posts_custom_column', $c, $id );
ok( str_contains( $cell( 'sn_original', $ea ), "post=$a&#038;action=edit" ) && ! str_contains( $cell( 'sn_original', $ea ), '<b>' ), 'the original links to its editor, its title escaped' );
ok( str_contains( $cell( 'sn_state', $ea ), 'Up to date' ), 'up to date' );
wp_update_post( wp_slash( array( 'ID' => $eb, 'post_title' => 'A mano' ) ) );
ok( str_contains( $cell( 'sn_state', $eb ), 'Edited by hand' ), 'edited by hand, in words' );
update_post_meta( $eb, '_sn_es_stale', '1' );
ok( str_contains( $cell( 'sn_state', $eb ), 'Out of date' ), 'out of date' );
sn_note_es_set_state( $a, 'failed', array( 'reason' => 'It <i>broke</i>' ) );
ok( str_contains( $cell( 'sn_state', $ea ), 'Failed' ) && str_contains( $cell( 'sn_state', $ea ), 'It &lt;i&gt;broke' ), 'failed, with the reason escaped' );
sn_note_es_set_state( $a, 'done' );
ok( '' === $cell( 'other', $ea ), 'no other column is touched' );

// Row actions: buttons of one POST form, printed outside the list's own form.
$row = apply_filters( 'post_row_actions', array( 'edit' => 'x' ), get_post( $ea ) );
ok( array( 'edit', 'sn_again' ) === array_keys( $row ), 'Translate again, and no other' );
ok( str_contains( $row['sn_again'], 'form="sn-note-es-row"' ) && str_contains( $row['sn_again'], 'value="again:' . $ea . '"' ) && str_contains( $row['sn_again'], '>Translate again<' ) && str_contains( $row['sn_again'], 'aria-label="Translate again: ' ), 'a submit button of that form, its name starting with its visible words' );
ok( array( 'edit' => 'x' ) === apply_filters( 'post_row_actions', array( 'edit' => 'x' ), get_post( $a ) ), 'an English note gets none' );
wp_set_current_user( 2 );
ok( array( 'edit' => 'x' ) === apply_filters( 'post_row_actions', array( 'edit' => 'x' ), get_post( $ea ) ), 'nor does a person who may not edit it' );
wp_set_current_user( 1 );
$GLOBALS['screen'] = 'edit-sn_note_es'; $form = $html( 'do_action', 'admin_footer-edit.php' );
ok( str_contains( $form, '<form id="sn-note-es-row" method="post"' ) && str_contains( $form, 'admin-post.php' ) && str_contains( $form, 'value="sn_note_es_row"' ) && str_contains( $form, '_wpnonce' ), 'the form: POST, to admin-post.php, with its nonce' );
$GLOBALS['screen'] = 'edit-post';
ok( '' === $html( 'do_action', 'admin_footer-edit.php' ), 'only on that list' );

$post = static function ( $v ) use ( $trip ) { $_POST = array( 'sn_note_es' => $v ); return $trip( static fn() => do_action( 'admin_post_sn_note_es_row' ) ); };
$at = static fn() => sn_note_es_state( $a )['state'];
$to = $post( "again:$ea" );
ok( 'queued' === $at() && str_ends_with( $to, 'post_type=sn_note_es&sn_note_es_result=queued:1' ) && array( 'sn_note_es_row' ) === $GLOBALS['nonce_asked'], 'the row button puts it in the queue and goes back to the list with the outcome' );
ok( str_ends_with( $post( "again:$eb" ), 'sn_note_es_result=hand:1' ), 'one edited by hand is not translated again, and the answer says it' );
sn_note_es_set_state( $a, 'done' );
ok( 'die 400' === $post( 'erase:1' ) && 'die 400' === $post( 'again:' ) && 'die 400' === $post( "read:$ea" ) && 'die 400' === $post( "unread:$ea" ) && 'die 400' === $post( array( 'x' ) ), 'anything else is refused' );
$GLOBALS['nonce_ok'] = false; ok( 'nonce' === $post( "again:$ea" ) && 'done' === $at(), 'no nonce: nothing changes' ); $GLOBALS['nonce_ok'] = true;
wp_set_current_user( 2 ); ok( 'die 403' === $post( "again:$ea" ) && 'done' === $at(), 'no capability: nothing changes' ); wp_set_current_user( 1 );
ok( 'die 400' === $post( "again:$a" ) && 'done' === $at(), 'an English note is not one of these' );

// Bulk.
$bulk = apply_filters( 'bulk_actions-edit-sn_note_es', array( 'trash' => 'Trash' ) );
ok( array( 'trash', 'sn_note_es_again' ) === array_keys( $bulk ), 'the same one in the bulk menu' );
$ask = static fn( $ids, $do = 'sn_note_es_again' ) => apply_filters( 'handle_bulk_actions-edit-sn_note_es', 'https://example.test/l', $do, $ids );
ok( 'https://example.test/l?sn_note_es_result=queued:1,hand:1,not_open:1' === $ask( array( $ea, $eb, $a ) ) && 'queued' === $at(), 'each id answers for itself; nothing is called done that was not' );
sn_note_es_set_state( $a, 'done' );
ok( 'https://example.test/l' === $ask( array( $ea ), 'trash' ) && 'https://example.test/l' === $ask( array( $ea ), 'sn_note_es_read' ) && 'done' === $at(), 'core\'s own actions pass through, and so does one that is not in the menu' );
wp_set_current_user( 2 );
$ask( array( $ea ) );
ok( 'done' === $at(), 'the capability is asked again for each note' );
wp_set_current_user( 1 );
$GLOBALS['screen'] = 'edit-sn_note_es'; $_GET = array( 'sn_note_es_result' => 'queued:2,hand:1,read:4,<script>:3,nope:1' );
$msg = $html( 'do_action', 'admin_notices' );
ok( str_contains( $msg, 'In the queue for a new translation. (2)' ) && str_contains( $msg, 'edited by hand' ) && ! str_contains( $msg, '(4)' ) && ! str_contains( $msg, 'script' ) && ! str_contains( $msg, 'nope' ) && str_contains( $msg, 'notice-warning' ), 'the notice says what happened to how many, in known words only' );
$_GET = array( 'sn_note_es_result' => 'queued:2' );
ok( str_contains( $html( 'do_action', 'admin_notices' ), 'notice-success' ), 'all done: a success' );
$_GET = array();
ok( '' === $html( 'do_action', 'admin_notices' ), 'nothing to say: nothing is said' );

// The box in the editor.
update_post_meta( $ea, '_sn_es_corrections', 4 ); update_post_meta( $ea, '_sn_es_unapplied', array( array( 'n' => 3, 'reason' => 'A <b>name</b>' ) ) );
do_action( 'add_meta_boxes_sn_note_es', get_post( $ea ) );
ok( 1 === count( $GLOBALS['boxes'] ) && 'side' === $GLOBALS['boxes'][0][4], 'one box, at the side' );
$box = $html( $GLOBALS['boxes'][0][2], get_post( $ea ) );
ok( str_contains( $box, "post=$a&#038;action=edit" ) && str_contains( $box, 'Up to date' ) && str_contains( $box, '4' ) && str_contains( $box, 'A &lt;b&gt;name' ), 'the original, the state, the corrections and the one not applied' );
ok( ! preg_match( '~<(input|button|select|textarea)\b~', $box ), 'it is there to read: nothing in it is filled in or saved' );
done();
