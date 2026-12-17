<?php
/**
 * Tests for inc/ai-ai-dedupe.php: the wpai_feature_*_enabled filters that lock
 * two of the AI plugin's features off, and the ones that are left to it.
 *
 * @package SignalNoiseTools
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

// ─── add_filter / apply_filters registry stub ───
$GLOBALS['__test_filters'] = array();
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $cb, $priority = 10, $args = 1 ) {
		$GLOBALS['__test_filters'][ $tag ][] = $cb;
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		if ( empty( $GLOBALS['__test_filters'][ $tag ] ) ) {
			return $value;
		}
		foreach ( $GLOBALS['__test_filters'][ $tag ] as $cb ) {
			$value = call_user_func( $cb, $value );
		}
		return $value;
	}
}
if ( ! function_exists( '__return_false' ) ) {
	function __return_false() {
		return false;
	}
}

require_once __DIR__ . '/../inc/ai-ai-dedupe.php';

$pass = 0; $fail = 0;
function dd_true( $c, $msg ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "  PASS: $msg\n"; } else { $fail++; echo "  FAIL: $msg\n"; }
}

dd_true(
	true === apply_filters( 'wpai_feature_meta-description_enabled', true ),
	'ai/ai meta-description is no longer switched off: the official generator runs, S&N attached (2026-11-09)'
);
dd_true(
	true === apply_filters( 'wpai_feature_excerpt-generation_enabled', true ),
	'ai/ai excerpt-generation is no longer switched off either'
);
// 2026-12-17: webmcp is no longer locked, the last of the four. Its two write
// tools end in the editor's savePost (inc/editor-change-label.php holds a change
// to published signed text; publishing a draft is not held, by design).
dd_true(
	true === apply_filters( 'wpai_feature_webmcp_enabled', true ),
	'ai/ai webmcp is no longer locked: switched on in the AI plugin, it stays on'
);
dd_true(
	false === apply_filters( 'wpai_feature_webmcp_enabled', false ),
	'and left off in the AI plugin, it stays off: removing the lock turns nothing on'
);
// 2026-12-17: editorial-updates is no longer locked. Its save goes through the
// editor's savePost, which the change-label step holds (inc/editor-change-label.php;
// the held save is pinned in tests/editor-change-label.php).
dd_true(
	true === apply_filters( 'wpai_feature_editorial-updates_enabled', true ),
	'ai/ai editorial-updates is no longer locked: switched on in the AI plugin, it stays on'
);
dd_true(
	false === apply_filters( 'wpai_feature_editorial-updates_enabled', false ),
	'and left off in the AI plugin, it stays off: removing the lock turns nothing on'
);
// 2026-12-16: text-to-speech is protected in place, no longer locked. The AI
// plugin's own setting decides, in both directions; its stored default is off.
dd_true(
	true === apply_filters( 'wpai_feature_text-to-speech_enabled', true ),
	'ai/ai text-to-speech is no longer locked: switched on in the AI plugin, it stays on'
);
dd_true(
	false === apply_filters( 'wpai_feature_text-to-speech_enabled', false ),
	'and left off in the AI plugin, it stays off: removing the lock turns nothing on'
);
// 2026-12-17: editorial-notes is no longer locked either. It writes comments of
// type `note` and a note id in a block's delimiter, never the signed words
// (tests/ai-editorial-notes-signed-text.php).
dd_true(
	true === apply_filters( 'wpai_feature_editorial-notes_enabled', true ),
	'ai/ai editorial-notes is no longer locked: switched on in the AI plugin, it stays on'
);
dd_true(
	false === apply_filters( 'wpai_feature_editorial-notes_enabled', false ),
	'and left off in the AI plugin, it stays off'
);
dd_true(
	true === apply_filters( 'wpai_feature_title-generation_enabled', true ),
	'ai/ai features that touch nothing signed are left untouched'
);

// The revisit trigger must not call an existing-vocab tag mode future: the AI
// plugin's Content Classification has offered "Only suggest existing terms"
// since it landed (read at the 0.7.0 and 1.0.2 tags). Docblock only; the two
// filters above are the behavior and stay as they are.
$dd_src = (string) file_get_contents( __DIR__ . '/../inc/ai-ai-dedupe.php' );
dd_true(
	0 === substr_count( $dd_src, "add_filter( 'wpai_feature_" ) && false !== strpos( $dd_src, 'inc/ai-tts-outside-signed-region.php' ) && false !== strpos( $dd_src, 'tests/ai-editorial-notes-signed-text.php' ) && false !== strpos( $dd_src, 'inc/editor-change-label.php' ) && false !== strpos( $dd_src, 'WEBMCP IS NO LONGER LOCKED' ),
	'no lock is wired any more, and the docblock says where text-to-speech is protected, where editorial notes is proven harmless, what holds an editorial update and what does and does not hold a WebMCP save'
);
dd_true(
	false === strpos( $dd_src, 'or an existing-vocab tag mode, revisit' ) && false !== strpos( $dd_src, 'Only suggest existing terms' ),
	'the docblock names the existing-terms strategy as shipped, not as a future revisit trigger'
);

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
