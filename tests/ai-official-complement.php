<?php
/**
 * Tests for inc/ai-official-complement.php: the bulk summary action is gone
 * and a note advertises one Markdown copy.
 *
 * @package SignalNoiseTools
 */
namespace WordPress\AI\Experiments\Summarization { class Summarization { public function handle_bulk_action( $r ) { return $r; } public function other() {} } }
namespace WordPress\AI\Experiments\Markdown_Feeds { class Markdown_Feeds { public function add_discovery_links() { echo 'OFFICIAL'; } } }
namespace WordPress\AI\Experiments\Content_Translation { class Content_Translation { public function enqueue_assets( $h ) {} } }
namespace {
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$GLOBALS['wp_filter'] = array(); $GLOBALS['singular_post'] = true;
function add_filter( $h, $cb, $p = 10, $a = 1 ) { if ( ! isset( $GLOBALS['wp_filter'][ $h ] ) ) { $GLOBALS['wp_filter'][ $h ] = (object) array( 'callbacks' => array() ); } $GLOBALS['wp_filter'][ $h ]->callbacks[ $p ][] = array( 'function' => $cb ); return true; }
function add_action( $h, $cb, $p = 10, $a = 1 ) { return add_filter( $h, $cb, $p, $a ); }
function remove_filter( $h, $cb, $p = 10 ) { foreach ( $GLOBALS['wp_filter'][ $h ]->callbacks[ $p ] ?? array() as $i => $c ) { if ( $c['function'] === $cb ) { unset( $GLOBALS['wp_filter'][ $h ]->callbacks[ $p ][ $i ] ); return true; } } return false; }
function is_singular( $t = '' ) { return $GLOBALS['singular_post']; }
function hooked( $h ) { $n = array(); foreach ( $GLOBALS['wp_filter'][ $h ]->callbacks ?? array() as $p => $cbs ) { foreach ( $cbs as $c ) { $n[] = $p . ':' . ( is_array( $c['function'] ) ? $c['function'][1] : ( is_string( $c['function'] ) ? $c['function'] : 'closure' ) ); } } return $n; }
require __DIR__ . '/../inc/ai-official-complement.php';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

ok( array( 'trash' => 'Trash' ) === snt_ai_no_bulk_summary( array( 'trash' => 'Trash', 'wpai_generate_summary' => 'Generate Summary' ) ), 'the bulk menu loses Generate Summary and nothing else' );

$sum = new \WordPress\AI\Experiments\Summarization\Summarization();
add_filter( 'handle_bulk_actions-edit-post', array( $sum, 'handle_bulk_action' ), 10, 3 );
add_filter( 'handle_bulk_actions-edit-post', array( $sum, 'other' ), 10 );
add_filter( 'handle_bulk_actions-edit-post', 'someone_else', 10 );
ok( 10 === snt_ai_unhook_official( 'handle_bulk_actions-edit-post', 'WordPress\\AI\\Experiments\\Summarization\\Summarization', 'handle_bulk_action' ) && array( '10:other', '10:someone_else' ) === hooked( 'handle_bulk_actions-edit-post' ), 'the bulk handler is unhooked by class and method; its other methods and other plugins stay' );
ok( null === snt_ai_unhook_official( 'handle_bulk_actions-edit-post', 'WordPress\\AI\\Experiments\\Summarization\\Summarization', 'handle_bulk_action' ) && null === snt_ai_unhook_official( 'never_hooked', 'X', 'y' ), 'not found is null, with or without the hook' );

$md = new \WordPress\AI\Experiments\Markdown_Feeds\Markdown_Feeds();
$GLOBALS['wp_filter']['wp_head']->callbacks[10] = array( array( 'function' => array( $md, 'add_discovery_links' ) ) );
snt_ai_notes_one_markdown_alternate();
ok( in_array( '10:snt_ai_markdown_feed_link', hooked( 'wp_head' ), true ) && ! in_array( '10:add_discovery_links', hooked( 'wp_head' ), true ), 'on a note: the official tags are unhooked and the feed link alone takes their place, same priority' );

$GLOBALS['wp_filter']['wp_head']->callbacks[10] = array( array( 'function' => array( $md, 'add_discovery_links' ) ) );
$GLOBALS['singular_post'] = false;
snt_ai_notes_one_markdown_alternate();
ok( array( '0:snt_ai_notes_one_markdown_alternate', '10:add_discovery_links' ) === hooked( 'wp_head' ), 'on a page or an archive nothing is touched' );

// The button that writes a translation over the text on screen.
function get_post() { return $GLOBALS['editing']; }
function sn_lang_en_counterpart( $id ) { return 30 === $id ? 3 : 0; }
$ct    = new \WordPress\AI\Experiments\Content_Translation\Content_Translation();
$loads = static function ( $type, $id = 5 ) use ( $ct ) {
	$GLOBALS['editing'] = $type ? (object) array( 'ID' => $id, 'post_type' => $type ) : null;
	$GLOBALS['wp_filter']['admin_enqueue_scripts']->callbacks[10] = array( array( 'function' => array( $ct, 'enqueue_assets' ) ), array( 'function' => 'someone_else' ) );
	snt_ai_no_translate_button_on_originals();
	return in_array( '10:enqueue_assets', hooked( 'admin_enqueue_scripts' ), true );
};
ok( in_array( '1:snt_ai_no_translate_button_on_originals', hooked( 'admin_enqueue_scripts' ), true ), 'it runs before the AI plugin puts its script on the page' );
ok( ! $loads( 'post' ) && ! $loads( 'page' ) && array( '1:snt_ai_no_translate_button_on_originals', '10:someone_else' ) === hooked( 'admin_enqueue_scripts' ), 'in the editor of an English note or page the translate button is left out, and nothing else' );
ok( $loads( 'page', 30 ) && $loads( 'sn_note_es' ) && $loads( 'track' ) && $loads( '' ), 'a Spanish page, a Spanish note, other types and other screens keep it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
}
