<?php
/**
 * The editor's change-label step, server side (inc/editor-change-label.php),
 * on the real signing normalizer, the real label rules
 * (inc/provenance-change-class.php), core's block parser and core's own
 * WP_Error and WP_REST_Request.
 *
 * The contract: a save is held (409) only when the editor asked for the check
 * AND the signed words of a published subject would change. Every other save
 * passes exactly as it did before this module existed.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/editor-change-label.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

define( 'SNT_TEST_WITH_BLOCKS_PHP', true );
require __DIR__ . '/lib/wp-core-blocks.php';
$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
require_once "$inc/class-wp-error.php";
require_once "$inc/rest-api/class-wp-rest-request.php";

function add_action() { return true; }
function do_action() {}
function add_filter() { return true; }
function apply_filters( $t, $v ) { return $v; }
function __( $s, $d = null ) { return $s; }
function wp_strip_all_tags( $s, $rb = false ) { return trim( strip_tags( (string) $s ) ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function wp_is_numeric_array( $d ) { return is_array( $d ) && array_is_list( $d ); }
function rest_get_server() { return null; }
function wp_is_json_media_type( $m ) { return 1 === preg_match( '#(^|\\s|,)application/([\\w!\#\$&-\^\.\+]+\+)?json(\+oembed)?($|\\s|;|,)#i', (string) $m ); } // core's, wp-includes/functions.php
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function sn_prov_subject_post_types() { return array( 'post', 'page' ); }
function sn_prov_subject_kind( $post ) { if ( 6 === (int) $post->ID ) { throw new Error( 'a bug' ); } return 5 === (int) $post->ID ? '' : 'note'; }
require_once SNT_PATH . 'inc/provenance-core-normalize-parts.php';
require_once SNT_PATH . 'inc/provenance-change-class.php';
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
require_once SNT_PATH . 'inc/jev-tells.php';
require_once SNT_PATH . 'inc/sn-validate-checks.php';
require_once SNT_PATH . 'inc/editor-change-label-style.php';
$excerpt_throws = (bool) getenv( 'SNT_EXCERPT_THROWS' ); // the same suite, run again below with the excerpt failing.
if ( $excerpt_throws ) { function snt_change_label_excerpts() { throw new Error( 'a bug' ); } } else { require_once SNT_PATH . 'inc/editor-change-label-excerpt.php'; }
require_once SNT_PATH . 'inc/editor-change-label.php';

$p     = static function ( $text, $attrs = '' ) { return "<!-- wp:paragraph$attrs -->\n<p>$text</p>\n<!-- /wp:paragraph -->"; };
$body  = $p( 'First signed line.' ) . "\n\n" . $p( 'Second signed line.' );
$post  = static function ( $id, $status = 'publish', $pw = '' ) use ( $body ) {
	return (object) array( 'ID' => $id, 'post_status' => $status, 'post_password' => $pw, 'post_title' => 'A title', 'post_content' => $body );
};
$GLOBALS['posts'] = array( 7 => $post( 7 ), 6 => $post( 6 ), 5 => $post( 5 ), 8 => $post( 8, 'draft' ), 9 => $post( 9, 'publish', 'secret' ) );

/** Run the filter as core's posts controller would: $change is what the save alters, $mode the editor's request. */
function run( $id, array $change, $mode = null, $route = '' ) {
	$request = new WP_REST_Request( 'PUT', $route ? $route : "/wp/v2/posts/$id" );
	if ( null !== $mode ) { $request->set_param( 'sn_change_label', $mode ); }
	sn_prov_change_class_clear_pending( $id );
	return snt_change_label_on_rest_save( (object) array_merge( array( 'ID' => $id ), $change ), $request );
}
$edited  = array( 'post_content' => str_replace( 'Second signed', 'Second edited', $body ) );
$note_id = array( 'post_content' => $p( 'First signed line.', ' {"metadata":{"noteId":41}}' ) . "\n\n" . $p( 'Second signed line.' ) );
$notice  = array( 'post_content' => $body . "\n\n" . $p( 'Correction, 17 December: the second line was wrong.' ) );

$r = run( 7, $edited );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 7 ), 'a save that does not ask (Quick Edit, an API caller, a broken script) passes untouched, as before' );
$r = run( 7, $edited, 'ask' );
ok( is_wp_error( $r ) && 'sn_change_label_needed' === $r->get_error_code() && 409 === ( $r->get_error_data()['status'] ?? 0 ), 'the editor asked and the signed words change: the save is held with a 409' );
$d = is_wp_error( $r ) ? $r->get_error_data() : array();
ok( array( 'Second signed line.' ) === ( $d['removed'] ?? null ) && array( 'Second edited line.' ) === ( $d['added'] ?? null ), 'the hold says which signed lines go and which arrive' );
ok( array() === ( $d['blocked'] ?? null ) && 'copy edit' === ( $d['labels']['copy'] ?? '' ) && 4 === count( $d['labels'] ?? array() ), 'and offers the four labels by their reader-facing names, none blocked' );
ok( ! is_wp_error( run( 7, $note_id, 'ask' ) ), 'a save whose only change is a note id in a block delimiter is not held' );
ok( ! is_wp_error( run( 7, array( 'post_excerpt' => 'x' ), 'ask' ) ), 'a save that sends no content and no title is not held' );
ok( is_wp_error( run( 7, array( 'post_title' => 'A new title' ), 'ask' ) ), 'a changed title is a changed signed field: held' );
ok( ! is_wp_error( run( 5, $edited, 'ask' ) ), 'a post that is not a signed subject is never held' );
ok( ! is_wp_error( run( 8, $edited, 'ask' ) ), 'a draft is never held' );
ok( ! is_wp_error( run( 9, $edited, 'ask' ) ), 'a password-protected post, which is not signed, is never held' );
ok( ! is_wp_error( run( 7, array_merge( $edited, array( 'post_status' => 'draft' ) ), 'ask' ) ), 'a save that takes the note out of publish is never held' );
ok( ! is_wp_error( run( 7, $edited, 'ask', '/wp/v2/posts/7/autosaves' ) ), 'an autosave is never held' );

$r = run( 7, $edited, 'copy' );
ok( ! is_wp_error( $r ) && 'copy' === sn_prov_change_class_pending( 7 ), 'a chosen label passes the save and is held for the version this save mints' );
$r = run( 7, $edited, 'unclassified' );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 7 ), '"no label" passes the save and stores nothing' );
$r = run( 7, $edited, 'made-up' );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 7 ), 'an unknown label never refuses the save: it is recorded unlabeled' );
$r = run( 7, $notice, 'copy' );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 7 ), 'a copy-edit label on a save that adds a correction notice is not stored (the existing rule)' );
$r = run( 7, $notice, 'correction' );
ok( ! is_wp_error( $r ) && 'correction' === sn_prov_change_class_pending( 7 ), 'the correction label on that same save is stored' );
$d = run( 7, $notice, 'ask' )->get_error_data();
ok( array( 'reading_aid', 'copy' ) === $d['blocked'], 'and the hold tells the panel which labels that save cannot carry' );
$r = run( 6, $edited, 'ask' );
ok( is_object( $r ) && ! is_wp_error( $r ) && 6 === $r->ID, 'an error thrown inside the check fails open: the save is written as if nothing had asked' );
$moved = array( 'post_content' => $p( 'Second signed line.' ) . "\n\n" . $p( 'First signed line.' ) );
$d = run( 7, $moved, 'ask' )->get_error_data();
ok( array() === $d['removed'] && array() === $d['added'] && false === $d['title_changed'], 'reordered paragraphs are held with no lines to list, which the panel says in words' );
$styled = array( 'post_content' => $body . "\n\n" . $p( "A new line \u{2014} with the colour of a rewrite." ) );
$d = run( 7, $styled, 'ask' )->get_error_data();
ok( array( 'em_dash', 'not_american' ) === array_column( $d['style'], 'mark' ) && 'colour' === $d['style'][1]['detail'], 'the hold carries style marks for the added lines: here an em dash and a spelling that is not American' );
ok( array() === run( 7, $edited, 'ask' )->get_error_data()['style'], 'and none when the added lines are clean' );
$long = array( 'post_content' => $body . "\n\n" . $p( str_repeat( 'word ', 60 ) . "then a late dash \u{2014} past the cut." ) );
$d = run( 7, $long, 'ask' )->get_error_data();
ok( false === strpos( $d['added'][0], "\u{2014}" ) && 'em_dash' === ( $d['style'][0]['mark'] ?? '' ), 'a mark is read from the whole line, even past the 240 characters the dialog shows' );
ok( 'copy' === ( run( 7, $styled, 'copy' ) ? sn_prov_change_class_pending( 7 ) : '' ), 'a style mark never refuses a save or a label' );
$para = str_repeat( 'A long signed sentence that does not change. ', 8 ) . 'The last words.';
$post_long = array( 'post_content' => $p( 'First signed line.' ) . "\n\n" . $p( $para ) );
$GLOBALS['posts'][7]->post_content = $post_long['post_content'];
$d = run( 7, array( 'post_content' => $p( 'First signed line.' ) . "\n\n" . $p( $para . ' One more.' ) ), 'ask' )->get_error_data();
if ( $excerpt_throws ) {
	ok( mb_substr( $para, 0, 240 ) === $d['removed'][0] && $d['removed'][0] === $d['added'][0], 'with the excerpt failing, the hold shows the first 240 characters of each line, as before' );
} else {
	ok( $d['removed'][0] !== $d['added'][0] && false !== strpos( $d['added'][0], 'One more.' ) && false === strpos( $d['removed'][0], 'One more.' ), 'a word added at the end of a long paragraph is what the hold shows, on the added side only' );
	exec( 'SNT_EXCERPT_THROWS=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ), $sub, $code );
	ok( 0 === $code && 1 === preg_match( '/^Result: \\d+ passed, 0 failed\\./m', implode( "\n", $sub ) ), 'and with the excerpt throwing, every assertion in this file still passes: the hold is not lost' );
}
$GLOBALS['posts'][7]->post_content = $body;
// Editorial Updates (AI plugin 1.6.0, src/experiments/editorial-updates/hooks/useEditorialUpdates.ts):
// it rewrites the `content` of a block that carries a Note, keeps the note id in
// the block's metadata, then calls the editor's savePost, so the save asks.
$noted   = $p( 'First signed line.' ) . "\n\n" . $p( 'Second signed line.', ' {"metadata":{"noteId":41}}' );
$refined = $p( 'First signed line.' ) . "\n\n" . $p( 'Second line, rewritten from its Note.', ' {"metadata":{"noteId":41}}' );
$GLOBALS['posts'][7]->post_content = $noted;
$r = run( 7, array( 'post_content' => $refined ), 'ask' );
ok( is_wp_error( $r ) && array( 'Second line, rewritten from its Note.' ) === $r->get_error_data()['added'] && array( 'Second signed line.' ) === $r->get_error_data()['removed'], 'a block rewritten from its Note, saved the way Editorial Updates saves, is held and shown like a hand edit' );
ok( 'copy' === ( run( 7, array( 'post_content' => $refined ), 'copy' ) ? sn_prov_change_class_pending( 7 ) : '' ), 'and the label picked in the dialog rides the save that follows' );
$img = static function ( $alt ) { return "<!-- wp:image {\"id\":9,\"metadata\":{\"noteId\":42}} -->\n<figure class=\"wp-block-image\"><img src=\"a.jpg\" alt=\"$alt\" class=\"wp-image-9\"/></figure>\n<!-- /wp:image -->"; };
$GLOBALS['posts'][7]->post_content = $noted . "\n\n" . $img( 'An old description' );
$r = run( 7, array( 'post_content' => $noted . "\n\n" . $img( 'A rewritten description' ) ), 'ask' );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 7 ), 'an image description it rewrites is not signed text: that save passes with no dialog' );
$GLOBALS['posts'][7]->post_content = $body;
// WebMCP (AI plugin 1.6.0, src/experiments/webmcp/editor-tools.ts): `editor-save`
// calls savePost as it stands; `editor-publish` sets status to publish first.
$r = run( 7, array_merge( $edited, array( 'post_status' => 'publish' ) ), 'ask' );
ok( is_wp_error( $r ) && 409 === $r->get_error_data()['status'], 'the publish tool on a note that is already published keeps it published, so its changed words are held like a hand save' );
$r = run( 8, array_merge( $edited, array( 'post_status' => 'publish' ) ), 'ask' );
ok( ! is_wp_error( $r ) && '' === sn_prov_change_class_pending( 8 ), 'the publish tool on a draft is NOT held: a first publication has no earlier signed text to compare, so no dialog stands between an agent and a public note' );
foreach ( array( 'private', 'pending', 'future' ) as $i => $status ) {
	$GLOBALS['posts'][ 20 + $i ] = $post( 20 + $i, $status );
	$r = run( 20 + $i, array_merge( $edited, array( 'post_status' => 'publish' ) ), 'ask' );
	ok( ! is_wp_error( $r ), "nor on a $status post: whatever is not published at the time goes public with no dialog" );
}
$json = new WP_REST_Request( 'PUT', '/wp/v2/posts/7' );
$json->set_header( 'Content-Type', 'application/json' );
$json->set_body( '{"id":7,"content":"x","sn_change_label":"ask"}' );
ok( is_wp_error( snt_change_label_on_rest_save( (object) array_merge( array( 'ID' => 7 ), $edited ), $json ) ), 'the request is read from a JSON body, the way the editor sends it, though core registers no such argument' );
$r = run( 5, $edited, 'copy' );
ok( '' === sn_prov_change_class_pending( 5 ), 'a label sent for a post that is not a subject is held for nothing' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
