<?php
/**
 * A revision or an autosave has an empty password field of its own. The shared
 * text reader and the pair, link, phrase, in-post image and meta description
 * suggestions judge it by the post it belongs to: sn_post_has_password().
 *
 * Run: php tests/ai-revision-password.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

class WP_Error { public function __construct( public $code = '', public $message = '', public $data = array() ) {} }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function strip_shortcodes( $s ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_trim_words( $s, $n = 55, $more = null ) { return implode( ' ', array_slice( preg_split( '/\s+/', trim( (string) $s ) ), 0, $n ) ); }
function wp_basename( $p ) { return basename( (string) $p ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function get_permalink( $p ) { return 'https://example.test/' . ( is_object( $p ) ? $p->ID : $p ) . '/'; }
function get_option( $k, $d = false ) { return $d; }
function update_option() { return true; }
function sn_health_contains_note_link( $raw, $slug ) { return false; }
function snt_ai_require_text_generation() { return null; }
function snt_ai_generate_with_constraints( $prompt, ...$rest ) { $GLOBALS['__sent'] .= $prompt; return '{"verdict":"skip","reason":"r","anchor":""}'; }
function get_post( $id ) { return $GLOBALS['__posts'][ (int) $id ?: 1 ] ?? null; } // Core gives the page's own post for 0.
function is_post_publicly_viewable( $p ) { return 'publish' === $p->post_status; }
foreach ( array( 'ai-bootstrap/post-signal', 'ai-drift-phrase-suggest', 'ai-link-suggest', 'ai-pair-suggest', 'ai-alt-text-suggest', 'ai-alt-inline-suggest', 'ai-meta-description' ) as $inc ) {
	require_once __DIR__ . "/../inc/$inc.php";
}

function mk( $id, $extra = array() ) {
	$GLOBALS['__posts'][ $id ] = (object) ( $extra + array( 'ID' => $id, 'post_title' => "Title $id", 'post_name' => "slug-$id", 'post_content' => '<p>Body words on Title 2, recently written. <img src="/x.png"> And after it.</p>', 'post_excerpt' => 'Summary words.', 'post_status' => 'publish', 'post_type' => 'post', 'post_parent' => 0, 'post_password' => '', 'post_modified_gmt' => '2026-07-01 00:00:00' ) );
}
$rev = array( 'post_type' => 'revision', 'post_status' => 'inherit' );
mk( 1 );
mk( 2, array( 'post_content' => '<p>Target.</p>' ) );
mk( 3, array( 'post_password' => 'pw' ) );
mk( 10, array( 'post_parent' => 1 ) + $rev );
mk( 11, array( 'post_parent' => 3 ) + $rev );
mk( 12, array( 'post_parent' => 404 ) + $rev );
mk( 14, array( 'post_parent' => 0 ) + $rev );
mk( 13, array( 'post_parent' => 3, 'post_type' => 'page' ) );

$calls = array(
	'the shared reader'    => static function ( $id ) { $GLOBALS['__sent'] .= snt_ai_extract_post_text( $id ); },
	'the pair'             => static fn( $id ) => snt_ai_pair_suggest_impl( $id, 2 ),
	'the link'             => static fn( $id ) => snt_ai_link_suggest_impl( $id, 2 ),
	'the phrase'           => static fn( $id ) => snt_ai_drift_suggest_impl( $id, 'recently', 0, 'Body words on Title 2, recently written.' ),
	'the image'            => static fn( $id ) => snt_ai_alt_inline_suggest_impl( $id, '/x.png' ),
	'the meta description' => static fn( $id ) => snt_ai_meta_desc_impl( $id ),
);
foreach ( $calls as $what => $call ) {
	$text = static function ( $id ) use ( $call ) { $GLOBALS['__sent'] = ''; $call( $id ); return 1 === preg_match( '/Body words|Summary words/', $GLOBALS['__sent'] ); };
	ok( $text( 1 ) && $text( 10 ), "$what: an open post and its revision give their text" );
	ok( ! $text( 3 ) && ! $text( 11 ), "$what: a post with a password and its revision give none" );
	ok( ! $text( 12 ) && ! $text( 14 ), "$what: a revision whose post is gone, or that names none, gives none" );
	ok( $text( 13 ), "$what: a page under a parent with a password is judged by its own field" );
}
$GLOBALS['__sent'] = '';
snt_ai_meta_desc_impl( 11 );
ok( ! str_contains( $GLOBALS['__sent'], 'EXISTING EXCERPT' ), 'the meta description names no summary of such a revision either' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
