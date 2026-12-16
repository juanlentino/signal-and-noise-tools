<?php
/**
 * The official AI plugin's Text to Speech player sits outside the signed region
 * (inc/ai-tts-outside-signed-region.php), run through core's own hook API
 * (wp-includes/plugin.php) and core's own core/post-content render callback
 * (wp-includes/blocks/post-content.php).
 *
 * The upstream callback is simulated from the AI plugin at tag 1.6.0,
 * includes/Experiments/Text_To_Speech/Text_To_Speech.php: registered on
 * `the_content` at the default priority 10 (line 68), with the guards, the
 * markup, the `wpai_tts_player_markup` filter and the PREPEND of
 * render_audio_player() (lines 268 to 315). With the feature off the AI plugin
 * never calls register() (includes/Features/Loader.php, lines 223 to 228), so
 * "off" here is that callback not being hooked.
 *
 * The region is read the way the public ledger's checker reads it
 * (signal-and-noise-provenance, normalize/extract-content.mjs,
 * findPostContentOpeningTag): from the first div carrying both `entry-content`
 * and `wp-block-post-content` to that element's end.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/ai-tts-outside-signed-region.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
if ( ! is_file( "$inc/plugin.php" ) || ! is_file( "$inc/blocks/post-content.php" ) ) {
	echo "FAIL: core's plugin.php and blocks/post-content.php are not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n";
	echo "Result: 0 passed, 1 failed.\n";
	exit( 1 );
}
require "$inc/plugin.php";
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'SN_CIT_TEST', true ); // citations-render.php: load its functions, hook nothing.

// One signed note (7, the queried post) and one other post a query loop renders (9).
$GLOBALS['content'] = array( 7 => "<!-- wp:paragraph -->\n<p>Signed words, in order.</p>\n<!-- /wp:paragraph -->", 9 => '<p>Another note.</p>' );
$GLOBALS['audio']   = array( 7 => 'https://x.test/wp-content/uploads/post-audio-7.mp3' );
$GLOBALS['loop']    = null;  // the post a query loop has set up, if any.
$GLOBALS['block']   = true;  // wp_is_block_theme().
$GLOBALS['in_loop'] = true;
function __( $s, $d = null ) { return $s; }
function is_admin() { return false; }
function is_singular( $t = '' ) { return true; }
function in_the_loop() { return $GLOBALS['in_loop']; }
function is_main_query() { return true; }
function wp_is_block_theme() { return $GLOBALS['block']; }
function get_queried_object_id() { return 7; }
function get_the_ID() { return $GLOBALS['loop'] ?? 7; }
function get_the_content() { return $GLOBALS['content'][ get_the_ID() ] ?? ''; }
function has_block( $name ) { return false; }
function get_block_wrapper_attributes( $extra = array() ) { return 'class="' . $extra['class'] . ' wp-block-post-content"'; }
function wp_json_encode( $d, $f = 0, $depth = 512 ) { return json_encode( $d, $f, $depth ); }
function wp_strip_all_tags( $s, $rb = false ) { return trim( strip_tags( (string) $s ) ); }
require "$inc/blocks/post-content.php";
require SNT_PATH . 'inc/provenance-core.php';
require_once SNT_PATH . 'inc/provenance-integrity-fetch-parts.php';
require SNT_PATH . 'inc/citations-render.php';

/** Upstream's render_audio_player(), Text_To_Speech.php lines 268 to 315. */
function wpai_sim_render_audio_player( $content ) {
	if ( ! is_string( $content ) || is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() || doing_filter( 'get_the_excerpt' ) ) {
		return $content;
	}
	$post_id = (int) get_the_ID();
	if ( get_queried_object_id() !== $post_id || empty( $GLOBALS['audio'][ $post_id ] ) ) {
		return $content;
	}
	$player = sprintf( '<div class="wpai-tts-player"><span class="wpai-tts-player__label">%s</span><audio controls preload="metadata" src="%s"></audio></div>', 'Listen to this post', $GLOBALS['audio'][ $post_id ] );
	$player = (string) apply_filters( 'wpai_tts_player_markup', $player, $post_id, 55 );
	return $player . $content;
}

/** One core/post-content block, in core's hook order (see tests/bilingual-fallback-on-core.php). */
function render_post_content( $post_id ) {
	$parsed   = array( 'blockName' => 'core/post-content', 'attrs' => array() );
	$instance = (object) array( 'context' => array( 'postId' => $post_id ) );
	$GLOBALS['loop'] = 7 === $post_id ? null : $post_id;
	if ( null !== apply_filters( 'pre_render_block', null, $parsed, null ) ) { return 'SHORT-CIRCUITED'; }
	$html = render_block_core_post_content( array(), '', $instance );
	$html = apply_filters( 'render_block', $html, $parsed, $instance );
	$html = apply_filters( 'render_block_core/post-content', $html, $parsed, $instance );
	$GLOBALS['loop'] = null;
	return $html;
}

/** The ledger checker's region: inside the first div with both classes. Null when there is none. */
function signed_region( $html ) {
	if ( ! preg_match( '/<div\b[^>]*\bclass="[^"]*\bentry-content\b[^"]*\bwp-block-post-content\b[^"]*"[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$start = $m[0][1] + strlen( $m[0][0] );
	return substr( $html, $start, strrpos( $html, '</div>' ) - $start );
}
function region_hash( $text ) { return sn_prov_content_hash( sn_prov_canonical_json( array( 'content' => sn_prov_normalize_v2( (string) $text ) ) ) ); }

$player = '<div class="wpai-tts-player"><span class="wpai-tts-player__label">Listen to this post</span><audio controls preload="metadata" src="' . $GLOBALS['audio'][7] . '"></audio></div>';
$signed = $GLOBALS['content'][7];

echo "Feature off: nothing a visitor receives changes\n";
$before = render_post_content( 7 );
require SNT_PATH . 'inc/ai-tts-outside-signed-region.php';
$off = render_post_content( 7 );
ok( '<div class="entry-content wp-block-post-content">' . $signed . '</div>' === $before, 'the baseline is core\'s own element around the note' );
ok( $before === $off, 'with the feature off the rendered note is byte-identical with and without this change' );
ok( $before === apply_filters( 'render_block_core/post-content', $before, array(), null ), 'and a post-content block with nothing held is returned untouched' );

echo "Feature on: the player is a sibling before the element\n";
add_filter( 'the_content', 'wpai_sim_render_audio_player' ); // Text_To_Speech.php line 68: default priority 10.
$on = render_post_content( 7 );
ok( $player . $before === $on, 'the player lands immediately before the post-content element, and the element is byte-identical to the feature-off element' );
ok( $signed === signed_region( $on ), 'the region the ledger checker reads holds the signed bytes and nothing else' );
ok( sn_prov_integrity_flatten( $signed ) === sn_prov_integrity_flatten( (string) signed_region( $on ) ), 'flattened as the integrity sweep flattens it, the region equals the signed text' );
ok( region_hash( $signed ) === region_hash( signed_region( $on ) ) && region_hash( $signed ) === region_hash( signed_region( $off ) ), 'the content hash recomputed from the served region is the hash with the feature off' );
ok( 1 === substr_count( $on, 'wpai-tts-player"' ) && false !== strpos( $on, 'Listen to this post' ), 'the player is still served, once, with its label: moved, not hidden' );
ok( ! isset( $GLOBALS['snt_tts_held'] ) && 0 === $GLOBALS['snt_tts_armed'], 'after the block nothing is held and the hold is disarmed' );

echo "Outside a post-content block the AI plugin's output stands\n";
// A note's own content feed (/<note>/feed/?withoutcomments=1) runs the_content in the main loop with no post-content block.
ok( $player . $signed === apply_filters( 'the_content', $signed ) && ! isset( $GLOBALS['snt_tts_held'] ), 'the_content in the main loop with no post-content block (a content feed): the player stays where the AI plugin put it, and nothing is taken' );
ok( $player . $before === render_post_content( 7 ), 'and the next post-content block for the note still gets its player before the element' );
$sn_short = static fn() => '';
add_filter( 'pre_render_block', $sn_short, 5 );
$short = render_post_content( 7 );
remove_filter( 'pre_render_block', $sn_short, 5 );
ok( 'SHORT-CIRCUITED' === $short && 0 === $GLOBALS['snt_tts_armed'] && $player . $signed === apply_filters( 'the_content', $signed ), 'a block another filter short-circuits never arms the hold, so a later the_content loses no player' );

echo "Only the note the page is for\n";
$GLOBALS['snt_tts_held'] = array( 7, $player ); // As if a player were held for post 7 when a query loop renders post 9.
$other = render_post_content( 9 );
ok( '<div class="entry-content wp-block-post-content"><p>Another note.</p></div>' === $other, 'a query-loop post-content block for another post gets no player, even while one is held for the queried note' );
unset( $GLOBALS['snt_tts_held'] );
ok( $player . $before === render_post_content( 7 ) && 0 === $GLOBALS['snt_tts_armed'], 'and after that query-loop block the queried note still gets its own player, once' );
// A query loop INSIDE the note's own content: do_blocks runs in the_content at priority 9, before the player at 10.
$sn_nested = static function ( $c ) { static $in = false; if ( $in || 7 !== get_the_ID() ) { return $c; } $in = true; render_post_content( 9 ); $in = false; return $c; };
add_filter( 'the_content', $sn_nested, 9 );
$nested = render_post_content( 7 );
remove_filter( 'the_content', $sn_nested, 9 );
ok( $player . $before === $nested && $signed === signed_region( $nested ) && 0 === $GLOBALS['snt_tts_armed'], 'a post-content block for another post inside the note\'s own content does not disarm the note\'s hold: the player still lands outside the signed region' );

echo "Where nothing can be moved, nothing is taken\n";
ok( $player . $signed === apply_filters( 'the_content', $signed ), 'on a theme without blocks no post-content block ever arms the hold, so the AI plugin\'s own output stands' );
ok( '' === apply_filters( 'wpai_tts_player_markup', '', 7, 55 ) && $before === apply_filters( 'render_block_core/post-content', $before, array(), (object) array( 'context' => array( 'postId' => 7 ) ) ), 'an empty player (another plugin emptied it) is passed through and nothing is placed' );
$GLOBALS['in_loop'] = false;
ok( $signed === apply_filters( 'the_content', $signed ), 'outside the loop (the JSON twin, REST) the AI plugin adds no player and nothing is held' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
