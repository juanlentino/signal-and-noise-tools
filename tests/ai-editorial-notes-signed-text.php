<?php
/**
 * The official AI plugin's Editorial Notes leaves a note's signed text alone,
 * which is why it has no lock (docs/adr/adr-0003-ai-plugin-features.md).
 *
 * Read at the AI plugin 1.6.0, src/experiments/editorial-notes/utils/index.ts
 * (createNote, lines 141 to 187): the feature saves a comment of type `note`,
 * then writes that comment's id into the block's `metadata.noteId` in the
 * editor, a single id or a list (src/utils/notes.ts, addNoteId). It never
 * saves the post. Core does the same when a person adds a Note by hand.
 *
 * Two things are pinned on real code:
 *   1. the plugin's signing normalizer (sn-normalize-v2) reads the same text
 *      with and without a note id, on core blocks and on the theme's void
 *      signal-noise blocks;
 *   2. core's own block parser puts the id in the block's attributes and
 *      nowhere in the HTML the block carries, so a static block prints the
 *      same bytes.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/ai-editorial-notes-signed-text.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

require __DIR__ . '/lib/wp-core-blocks.php'; // core's real parser; fails, never skips, when core is absent.

function add_action() { return true; }
function add_filter() { return true; }
function apply_filters( $t, $v ) { return $v; }
function wp_json_encode( $d, $f = 0, $depth = 512 ) { return json_encode( $d, $f, $depth ); }
function wp_strip_all_tags( $s, $rb = false ) {
	return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) );
}
require_once SNT_PATH . 'inc/provenance-core.php';

/** One note body; $p and $h are the delimiter attributes of its two core blocks, $s the sidenote's extra attribute. */
function en_note( $p = '', $h = '', $s = '' ) {
	return "<!-- wp:heading$h -->\n<h2 class=\"wp-block-heading\">A heading</h2>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph$p -->\n<p>Signed words, <em>in order</em>, long enough to be reviewed.</p>\n<!-- /wp:paragraph -->\n\n"
		. '<!-- wp:signal-noise/sidenote {"content":"A side remark."' . $s . "} /-->\n\n"
		. '<!-- wp:signal-noise/pull-quote {"body":"A pulled line.","attribution":"Notes, 2026"' . $s . "} /-->";
}
$plain  = en_note();
$single = en_note( ' {"metadata":{"noteId":412}}', ' {"level":2,"metadata":{"noteId":413}}' );
$list   = en_note( ' {"metadata":{"noteId":[412,418]}}', ' {"metadata":{"noteId":[413]}}' );
$side   = en_note( '', '', ',"metadata":{"noteId":419}' );
$signed = sn_prov_normalize_v2( $plain );

ok( "A heading\n\nSigned words, in order, long enough to be reviewed.\n\nA side remark.\n\nA pulled line.\n\nNotes, 2026" === $signed, 'the fixture signs as its prose, the sidenote and pull-quote text included' );
ok( $signed === sn_prov_normalize_v2( $single ), 'a single note id on a paragraph and a heading leaves the signed text byte-identical' );
ok( $signed === sn_prov_normalize_v2( $list ), 'the list form core writes for several notes on one block leaves it byte-identical too' );
ok( $signed === sn_prov_normalize_v2( $side ), 'a note id on the theme\'s void sidenote and pull-quote blocks adds nothing to the signed text' );
ok( hash( 'sha256', $signed ) === hash( 'sha256', sn_prov_normalize_v2( $single ) ), 'so the content the version hash is built from does not move, and no new version is minted' );
ok( $signed !== sn_prov_normalize_v2( str_replace( 'Signed words', 'Changed words', $single ) ), 'a real edit to the words still changes the signed text (the check can fail)' );

// Core's own parser: the id is an attribute, never part of the HTML a block carries.
$parse = static function ( $doc ) {
	return array_values( array_filter( ( new WP_Block_Parser() )->parse( $doc ), static function ( $b ) { return null !== $b['blockName']; } ) );
};
$a = $parse( $plain );
$b = $parse( $single );
$c = $parse( $list );
ok( 4 === count( $a ) && 4 === count( $b ) && 4 === count( $c ), 'core parses four blocks in each version' );
ok( 412 === ( $b[1]['attrs']['metadata']['noteId'] ?? null ) && array( 412, 418 ) === ( $c[1]['attrs']['metadata']['noteId'] ?? null ), 'core reads the note id, single or list, as a block attribute' );
$html = static function ( $blocks ) { return implode( '|', array_column( $blocks, 'innerHTML' ) ); };
ok( $html( $a ) === $html( $b ) && $html( $a ) === $html( $c ), 'the HTML each block carries is byte-identical with and without a note id' );
ok( false === strpos( $html( $b ) . $html( $c ), 'noteId' ) && false === strpos( $html( $b ), '412' ), 'no note id appears anywhere in that HTML, so a static block prints nothing of it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
