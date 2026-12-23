<?php
/**
 * What an AI prompt may carry of a post.
 *
 *   - A prompt made for a post with a password leaves its text out. The editor's
 *     generators then write from the title, the theme's description and the slug.
 *   - A pair is judged only against a target a visitor can open.
 *   - The title of an attachment's parent post is added for a caller who may
 *     read that post, and a stored verdict is shared among those callers only.
 *
 * Run: php tests/ai-prompt-text-rule.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
}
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
function get_permalink( $p ) { return 'https://example.test/' . ( is_object( $p ) ? $p->ID : $p ) . '/'; }
function get_attached_file( $id ) { return false; }
function image_get_intermediate_size( $id, $s ) { return false; }
function get_post_mime_type( $id ) { return 'image/png'; }
function wp_get_attachment_image_url( $id, $s = '' ) { return ''; }
function sn_health_contains_note_link( $raw, $slug ) { return false; }
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function snt_ai_verdict_lookup_pair( $s, $t, $sm, $tm ) { return $GLOBALS['__pair_row'] ?? null; }
function snt_ai_pair_verdict_key( $s, $t ) { return "$s|$t"; }
function snt_ai_verdict_store_set( $k, $v ) {}
function snt_ai_parse_verdict_json( $s ) { return json_decode( $s, true ); }
function snt_ai_require_text_generation() { return null; }
function snt_ai_generate_with_constraints( $prompt, ...$rest ) { $GLOBALS['__prompts'][] = $prompt; return $GLOBALS['__answer']; }
function get_post( $id ) { return $GLOBALS['__posts'][ (int) $id ] ?? null; }
// Core's two rules, reduced to what these fixtures need.
function is_post_publicly_viewable( $p ) { return 'publish' === $p->post_status && 'post' === $p->post_type; }
function current_user_can( $cap, $id = 0 ) { $GLOBALS['__asked'][] = array( $cap, $id ); return 'read_post' !== $cap || ! in_array( (int) $id, $GLOBALS['__unreadable'], true ); }
$GLOBALS['wpdb'] = new class() {
	public $posts = 'wp_posts';
	public function prepare( $q, ...$a ) { return $q; }
	public function esc_like( $s ) { return $s; }
	public function get_var( $q ) { return ''; }
};
$GLOBALS['__transients'] = $GLOBALS['__prompts'] = $GLOBALS['__unreadable'] = $GLOBALS['__posts'] = array();
$GLOBALS['__answer']     = '{"verdict":"skip","reason":"r","anchor":""}';
function mk( $id, $body, $extra = array() ) {
	return $GLOBALS['__posts'][ $id ] = (object) ( $extra + array( 'ID' => $id, 'post_title' => "Title $id", 'post_name' => "slug-$id", 'post_content' => $body, 'post_status' => 'publish', 'post_type' => 'post', 'post_password' => '', 'post_modified_gmt' => '2026-07-01 00:00:00' ) );
}
/** The prompts one call sends, as one string. */
function sent( callable $call, &$result = null ) { $GLOBALS['__prompts'] = array(); $result = $call(); return implode( "\n", $GLOBALS['__prompts'] ); }

require_once __DIR__ . '/../inc/ai-bootstrap/post-signal.php';
require_once __DIR__ . '/../inc/ai-drift-phrase-suggest.php';
require_once __DIR__ . '/../inc/ai-pair-suggest.php';
require_once __DIR__ . '/../inc/ai-alt-text-suggest.php';
require_once __DIR__ . '/../inc/ai-orphan-suggest.php';

mk( 1, '<p>Open source text, recently written.</p>' );
mk( 2, '<p>Open target text.</p>' );
mk( 3, '<p>Kept words, recently written.</p>', array( 'post_password' => 'pw' ) );
mk( 4, '<p>A published row with no page.</p>', array( 'post_type' => 'wp_template' ) );
mk( 5, '<p>A draft being written.</p>', array( 'post_status' => 'draft' ) );

// ── The shared reader of a post's text ──
ok( false !== strpos( snt_ai_extract_post_text( 1 ), 'Open source text' ) && false !== strpos( snt_ai_extract_post_text( 5 ), 'A draft being written' ), 'a published post and a draft give their text' );
ok( '' === snt_ai_extract_post_text( 3 ), 'a post with a password gives none' );
ok( "TITLE: Title 3\nSLUG: slug-3" === snt_ai_post_signal( 3 ), 'so its generators write from the title and the slug' );

// ── The pair ──
$sent = sent( static function () { return snt_ai_pair_suggest_impl( 1, 2 ); }, $r );
ok( is_array( $r ) && false !== strpos( $sent, 'Open source text' ) && false !== strpos( $sent, 'Open target text' ), 'two open posts are judged on their opening text' );
ok( false !== strpos( sent( static function () { return snt_ai_pair_suggest_impl( 5, 2 ); } ), 'A draft being written' ), 'a draft can be the source' );
$GLOBALS['__pair_row'] = array( 'verdict' => 'skip', 'reason' => 'a stored reason', 'anchor' => '' );
foreach ( array( 'a target with a password' => array( 1, 3 ), 'a source with a password' => array( 3, 2 ), 'a target with no page of its own' => array( 1, 4 ), 'a draft as the target' => array( 1, 5 ) ) as $what => $pair ) {
	$sent = sent( static function () use ( $pair ) { return snt_ai_pair_suggest_impl( $pair[0], $pair[1] ); }, $r );
	ok( is_wp_error( $r ) && 'snt_ai_post_not_found' === $r->get_error_code() && 404 === $r->data['status'] && '' === $sent, "$what: 404, no prompt, and no stored verdict either" );
}
unset( $GLOBALS['__pair_row'] );

// ── The phrase suggester ──
$GLOBALS['__answer'] = 'in 2025';
$sent = sent( static function () { return snt_ai_drift_suggest_impl( 1, 'recently', 0, 'Open source text, recently written.' ); }, $r );
ok( is_array( $r ) && false !== strpos( $sent, 'recently' ), 'an open post: the phrase and its sentence are sent' );
$sent = sent( static function () { return snt_ai_drift_suggest_impl( 3, 'recently', 0, 'Kept words, recently written.' ); }, $r );
ok( is_wp_error( $r ) && 'snt_ai_post_not_found' === $r->get_error_code() && '' === $sent, 'a post with a password: refused, nothing sent' );

// ── The parent post's title, in the two attachment prompts ──
$image = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/png', 'post_excerpt' => '', 'post_date_gmt' => '2026-01-01 00:00:00', 'guid' => 'https://example.test/a.png', 'post_parent' => 9 );
mk( 9, '', array( 'post_title' => 'Parent title', 'post_status' => 'private' ) );
mk( 20, '', $image );
mk( 21, '', array( 'post_parent' => 0 ) + $image );
$alt    = static function () { return snt_ai_alt_suggest_impl( 20 ); };
$orphan = static function () { return snt_ai_orphan_suggest_impl( 20 ); };

$GLOBALS['__answer'] = 'A chart.';
ok( false !== strpos( sent( $alt ), 'Parent post: Parent title' ), 'alt text: a caller who may read the parent has its title in the prompt' );
$GLOBALS['__answer'] = '{"verdict":"keep","reason":"for a caller who may read the parent"}';
ok( false !== strpos( sent( $orphan, $r ), 'Parent post: Parent title' ) && 'keep' === $r['verdict'], 'orphan verdict: the same' );
ok( '' === sent( $orphan, $r ) && 'keep' === $r['verdict'], 'and that verdict is stored for the next such caller' );

$GLOBALS['__unreadable'] = array( 9 );
$GLOBALS['__asked']      = array();
$GLOBALS['__answer']     = 'A chart.';
$sent = sent( $alt, $r );
ok( false === strpos( $sent, 'Parent' ) && false !== strpos( $sent, 'Filename: a.png' ) && is_array( $r ), 'alt text: a caller who may not read the parent gets a suggestion without its title' );
ok( in_array( array( 'read_post', 9 ), $GLOBALS['__asked'], true ), 'core is asked about that very post' );
$GLOBALS['__answer'] = '{"verdict":"unsure","reason":"for the other caller"}';
$sent = sent( $orphan, $r );
ok( false === strpos( $sent, 'Parent' ) && 'for the other caller' === $r['reason'], 'orphan verdict: judged without the title, not read from the stored row' );
$GLOBALS['__unreadable'] = array();
ok( '' === sent( $orphan, $r ) && 'for a caller who may read the parent' === $r['reason'], 'and the stored row stays the first caller\'s' );
$none = static function () { return snt_ai_orphan_suggest_impl( 21 ); };
ok( '' !== sent( $none ) && '' === sent( $none ), 'an attachment with no parent: one verdict, stored for everyone' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
