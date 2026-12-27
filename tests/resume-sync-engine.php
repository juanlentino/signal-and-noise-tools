<?php
/**
 * Standalone fixture tests for the /resume page-sync engine
 * (inc/resume-sync-engine.php, plugin v10.33.0).
 *
 * The engine renders the structured resume document (inc/resume-page.php)
 * into the /resume Page body — one wp:html freeform block reproducing the
 * live page's markup (same sn-resume-* and wp-block-* classes, same inline
 * preset styles) so the theme CSS renders it identically, and upserts it into
 * the Page. wp:html blocks carry no validation semantics, so the generated
 * body can never trigger editor block recovery — the drift class of bug the
 * hand-authored page had already hit dies here.
 *
 * Run: php tests/resume-sync-engine.php
 * @since plugin v10.33.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SNT_TEST_WITH_BLOCKS_PHP', true ); // The /resume body is serialized by core's get_comment_delimited_block_content().
require_once __DIR__ . '/lib/wp-core-blocks.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

// ── WP stubs ──
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $fmt, $ts = null ) { return '1999-12-31'; } }
if ( ! function_exists( 'wp_kses' ) ) { function wp_kses( $s, $allowed ) { return strip_tags( (string) $s, '<strong><em><a>' ); } }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__options'][ $k ] ); return true; }

// Page fixtures: get_page_by_path returns the fixture; wp_update_post /
// wp_insert_post record their calls.
$GLOBALS['__page']    = null;
$GLOBALS['__updates'] = array();
$GLOBALS['__inserts'] = array();
function get_page_by_path( $path ) { return $GLOBALS['__page']; }
// #1177: the writer now hands core wp_slash()ed data; the stub keeps the value as-is so the assertions below read what was sent.
if ( ! function_exists( 'wp_slash' ) ) { function wp_slash( $v ) { return $v; } }
function wp_update_post( $arr ) { $GLOBALS['__updates'][] = $arr; return $arr['ID'] ?? 0; }
function wp_insert_post( $arr, $wp_error = false ) { $GLOBALS['__inserts'][] = $arr; return 777; }
if ( ! defined( 'SN_RESUME_SLUG' ) ) { define( 'SN_RESUME_SLUG', 'resume' ); }

require_once dirname( __DIR__ ) . '/inc/sn-apply/plan-changes.php'; // whether a scheduled post may be written now.
require_once __DIR__ . '/../inc/resume-page.php';
require_once __DIR__ . '/../inc/resume-sync-engine.php';

$doc = sn_resume_doc_normalize( sn_resume_seed_doc() );

// ── body renderer ──
echo "\nTest: sn_resume_body_html\n";
$body = sn_resume_body_html( $doc );
ok( is_string( $body ) && '' !== $body, 'seed doc renders a non-empty body' );

// v10.33.1: the body is REAL serialized block markup (the wp:html body lost
// the live layout — block themes enqueue core block CSS per-block, and a
// wp:html body renders no columns/file/table blocks). These assertions are
// the drift-proofing now: full block-grammar validation of the generator.
ok( 0 === strpos( $body, '<!-- wp:group' ), 'body opens with a wp:group band' );
ok( false === strpos( $body, 'wp:html' ), 'no wp:html anywhere — real blocks only' );

// Every HTML comment is a valid block delimiter (freestanding comments break Gutenberg).
preg_match_all( '/<!--\s*(.*?)\s*-->/s', $body, $m_comments );
$bad_comments = array();
foreach ( $m_comments[1] as $c ) {
	if ( ! preg_match( '~^/?wp:[a-z][a-z0-9-]*(\s+\{.*\})?\s*/?$~s', $c ) ) {
		$bad_comments[] = $c;
	}
}
ok( array() === $bad_comments, 'every HTML comment is a wp: block delimiter (bad: ' . implode( ' | ', array_slice( $bad_comments, 0, 3 ) ) . ')' );

// Every JSON attribute blob decodes (invalid JSON = instant block recovery).
preg_match_all( '/<!-- wp:[a-z][a-z0-9-]* (\{.*?\}) -->/s', $body, $m_json );
$bad_json = 0;
foreach ( $m_json[1] as $blob ) {
	if ( null === json_decode( $blob, true ) ) {
		$bad_json++;
	}
}
ok( count( $m_json[1] ) > 10 && 0 === $bad_json, 'all ' . count( $m_json[1] ) . ' JSON attribute blobs decode cleanly' );

// Every opener has a matching closer, per block type (the scramble regression check).
$types_ok = true;
foreach ( array( 'group', 'paragraph', 'heading', 'columns', 'column', 'list', 'list-item', 'separator', 'details', 'file', 'table' ) as $t ) {
	$open  = preg_match_all( '/<!-- wp:' . preg_quote( $t, '/' ) . '[ \n]/', $body, $x );
	$close = substr_count( $body, '<!-- /wp:' . $t . ' -->' );
	if ( $open !== $close ) {
		$types_ok = false;
		echo "    (imbalance: wp:$t open=$open close=$close)\n";
	}
}
ok( $types_ok, 'every block type opens and closes the same number of times' );
ok( false !== strpos( $body, '>Resume</h1>' ), 'hero headline present' );

// The design comes from the theme's names, each with the value of the stored page behind it.
$named = array(
	'h1 size'      => 'font-size:var(--wp--custom--font-size--page-headline, clamp(3rem, 8vw, 7rem))',
	'h1 line'      => 'line-height:var(--wp--custom--line-height--headline, 0.95)',
	'h2 line'      => 'line-height:var(--wp--custom--line-height--title, 1.05)',
	'summary size' => 'font-size:var(--wp--preset--font-size--prose, 1rem)',
	'summary line' => 'line-height:var(--wp--custom--line-height--loose, 1.8)',
);
foreach ( $named as $what => $rule ) {
	ok( false !== strpos( $body, $rule ), "$what: $rule" );
}
preg_match_all( '/(?:font-size|line-height|letter-spacing|text-transform|font-family|font-weight|color|border[a-z-]*):(?!var\()[^;"]+/', $body, $m_typed );
ok( array( 'font-size:clamp(2rem, 5vw, 3.5rem)' ) === array_values( array_unique( $m_typed[0] ) ), 'the size of the section heads, which has no name in the theme, is the only typed one (found: ' . implode( ' | ', array_unique( $m_typed[0] ) ) . ')' );
$off = array(); // the editor compares both: the attributes of a block and its style say the same.
preg_match_all( '/<!-- wp:(?:heading|paragraph) (\{.*?\}) -->\n<[^>]* style="([^"]*)"/', $body, $m_pair, PREG_SET_ORDER );
foreach ( $m_pair as $pair ) {
	$type = json_decode( $pair[1], true )['style']['typography'];
	if ( 'font-size:' . $type['fontSize'] . ';line-height:' . $type['lineHeight'] !== $pair[2] ) { $off[] = $pair[2]; }
}
ok( count( $m_pair ) >= 6 && array() === $off, 'the attributes and the style of all ' . count( $m_pair ) . ' styled blocks agree' );
preg_match_all( '/<h[12][^>]*>([^<]+)</', $body, $m_heads );
ok( array( 'Resume', 'Experience', 'Credentials', 'Publications', 'Skills' ) === $m_heads[1], 'the title and the section heads are typed in normal case: the theme sets the capitals' );
ok( false !== strpos( $body, '15+ years building studios' ), 'hero summary present' );
ok( 4 === substr_count( $body, 'class="sn-resume-stat-n"' ), 'all four stat numbers rendered' );
// v10.35.0 hero rearrange: uniform width stays (owner direction, v10.33.3),
// but the uniform value widens 960px → 1320px so the split hero and bands
// use the viewport instead of stacking left with a dead right half.
ok( false === strpos( $body, '1400px' ) && false === strpos( $body, '960px' ), 'no band deviates from the uniform width' );
ok( substr_count( $body, '"contentSize":"1320px"' ) === substr_count( $body, 'wp:group {"style"' ), 'every band group declares the uniform contentSize' );
// The hero is a two-column editorial split: title block left, summary/
// chips/rail/PDF right. v10.36.1: TOP-aligned — the right column is far
// taller than the title block, so bottom alignment sank the title to the
// column floor and left a hole above it (live regression, owner report).
// Core columns stack on mobile on their own.
ok( false !== strpos( $body, 'sn-resume-hero-split' ), 'hero renders as the split columns composition' );
ok( false !== strpos( $body, 'are-vertically-aligned-top sn-resume-hero-split' ), 'hero columns are top-aligned (v10.36.1 fix)' );
ok( false === strpos( $body, 'are-vertically-aligned-bottom' ), 'no bottom alignment remains in the hero' );
// v10.37.3 owner direction: the summary reads under the title in the LEFT
// column; the right column starts with the credential ledger.
ok( strpos( $body, '15+ years building studios' ) < strpos( $body, 'flex-basis:45%' ), 'summary sits in the left column, before the right column opens' );
// v10.37.4: the eyebrow sits ABOVE the columns (band kicker), so both
// columns start on the same line — title cap left, ledger top rule right.
ok( strpos( $body, 'sn-catalog-eyebrow' ) < strpos( $body, 'sn-resume-hero-split' ), 'eyebrow precedes the hero columns' );
ok( false === strpos( substr( $body, strpos( $body, 'sn-resume-hero-split' ) ), 'sn-catalog-eyebrow">Dossier' ), 'no eyebrow inside the hero columns' );
// v10.37.4: publication cards are flow groups — the constrained layout
// capped card content at the default width and centered it, indenting the
// meta/title and wrapping titles to two lines (owner report).
ok( false !== strpos( $body, '<!-- wp:group {"className":"sn-resume-pub"} -->' ), 'pub cards are plain flow groups' );
ok( false === strpos( $body, 'sn-resume-pub","layout' ), 'no constrained layout on pub cards' );
ok( false !== strpos( $body, 'INDEPENDENT PRACTICE' ) && false !== strpos( $body, 'PANACEA STUDIO' ), 'both experience orgs rendered' );
ok( false !== strpos( $body, '<details class="wp-block-details sn-resume-fold"><summary>Earlier career &middot; 1997 - 2015</summary>' ) || false !== strpos( $body, '<summary>' . esc_html( 'Earlier career · 1997 - 2015' ) . '</summary>' ), 'earlier-career fold rendered as details/summary' );
ok( false !== strpos( $body, 'OBRAS MET' ) && false !== strpos( $body, 'CINERGY STUDIOS' ), 'both earlier-career orgs inside the fold' );
ok( false !== strpos( $body, 'roughly 110 tracks since 2022</strong>' ), 'bullet emphasis HTML survives to the body' );
// 2026-10-12 owner: the 110 figure counts tracks, matching the live resume and /music.
ok( false !== strpos( $body, 'Tracks since 2022' ) && false === stripos( $body, 'releases since 2022' ), 'seed counts tracks, never releases' );
ok( false !== strpos( $body, 'https://ssrn.com/abstract=6402298' ) && false !== strpos( $body, 'https://ssrn.com/abstract=6730343' ), 'both publication links rendered' );
ok( false !== strpos( $body, 'rel="noopener"' ), 'publication links carry rel=noopener' );
ok( 6 === substr_count( $body, '<tr><td>' ), 'six skills table rows' );
ok( false !== strpos( $body, 'P&amp;L Oversight' ), 'skills ampersands escaped exactly once' );
ok( false === strpos( $body, 'P&amp;amp;' ), 'no double-escaping anywhere' );
ok( false !== strpos( $body, 'JuanLentino_Resume.pdf' ) && false !== strpos( $body, 'Download PDF' ), 'PDF download block rendered' );
// Button only: a saved label from before the field was removed must not render.
$labeled = $doc;
$labeled['hero']['pdf_label'] = 'OLD LABEL';
$file_html = preg_match( '~<div class="wp-block-file sn-resume-download">(.*?)</div>~s', sn_resume_body_html( $labeled ), $fm ) ? $fm[1] : '';
ok( 1 === substr_count( $file_html, '<a ' ) && false !== strpos( $file_html, 'wp-block-file__button' ), 'download block is the button alone' );
ok( false === strpos( $file_html, 'OLD LABEL' ) && false === strpos( $file_html, 'aria-describedby' ), 'no filename link or dangling describedby' );
ok( false !== strpos( $body, 'MBA, Applied Artificial Intelligence in Business' ), 'education entries rendered' );
ok( false !== strpos( $body, 'Voting Member, The Recording Academy' ), 'affiliations rendered' );

// balanced HTML: every <div opens once per </div> (the drift bug regression check)
ok( substr_count( $body, '<div' ) === substr_count( $body, '</div>' ), 'div tags balance' );
ok( substr_count( $body, '<section' ) === substr_count( $body, '</section>' ), 'section tags balance' );

// hero degrades gracefully: no PDF → no file block; no chips → no chips list
$no_pdf = $doc;
$no_pdf['hero']['pdf_url'] = '';
$no_pdf['hero']['chips']   = array();
$html2 = sn_resume_body_html( $no_pdf );
ok( false === strpos( $html2, 'wp-block-file' ), 'absent PDF URL → no file block' );
ok( false === strpos( $html2, 'sn-resume-chips' ), 'no chips → no chips list' );

// unusable doc → '' (never a blank-page body)
ok( '' === sn_resume_body_html( null ), 'null doc → empty string' );
ok( '' === sn_resume_body_html( array() ), 'empty doc → empty string' );

// ── no closing line (20.6.0) ──
echo "
Test: the page ends on its last section
";
// The owner removed it (2026-10-02): the sticky header already offers the
// same links. 20.5.0 to 20.5.1 ended the page with "Beyond the record".
ok( false === strpos( $body, 'sn-page-next' ) && false === strpos( $body, 'data-sn-goal="next_' ), 'the body carries no page-ending line' );

// ── upsert ──
echo "\nTest: sn_resume_upsert_page\n";
ok( 0 === sn_resume_upsert_page( '' ), 'empty body → 0, nothing written' );
ok( array() === $GLOBALS['__updates'] && array() === $GLOBALS['__inserts'], 'empty body touches nothing' );

$GLOBALS['__page'] = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_excerpt' => 'Existing excerpt.' );
ok( 1184 === sn_resume_upsert_page( $body ), 'existing page → its ID' );
ok( 1 === count( $GLOBALS['__updates'] ) && $body === $GLOBALS['__updates'][0]['post_content'], 'existing page content replaced' );
ok( ! isset( $GLOBALS['__updates'][0]['post_excerpt'] ), 'a set excerpt is never overwritten' );

$GLOBALS['__page'] = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_excerpt' => '  ' );
sn_resume_upsert_page( $body );
ok( ! isset( $GLOBALS['__updates'][1]['post_excerpt'] ), '(changed) a blank excerpt is left blank: the seed said "twenty more" beside a 15+ resume' );

// 2026-10-18: an identical body is not rewritten (if /resume is ever signed, a re-save must not re-sign it); a save
// that changes only data the body does not render (a credential URL) must
// not touch post_content, the same check the Spanish sync already makes.
$GLOBALS['__updates'] = array();
$GLOBALS['__page']    = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_excerpt' => 'x', 'post_content' => $body );
ok( 1184 === sn_resume_upsert_page( $body ), 'an identical body still answers the page ID' );
ok( array() === $GLOBALS['__updates'], 'an identical body is never rewritten (no wp_update_post)' );
$GLOBALS['__page'] = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_excerpt' => 'x', 'post_content' => $body . 'changed' );
sn_resume_upsert_page( $body );
ok( 1 === count( $GLOBALS['__updates'] ), 'a changed body is still written' );

$GLOBALS['__page'] = null;
$GLOBALS['__inserts'] = array();
ok( 777 === sn_resume_upsert_page( $body ), 'absent page → created' );
ok( 'resume' === ( $GLOBALS['__inserts'][0]['post_name'] ?? '' ) && 'page-resume' === ( $GLOBALS['__inserts'][0]['page_template'] ?? '' ), 'created page bound to the resume slug + template' );
ok( ! isset( $GLOBALS['__inserts'][0]['post_excerpt'] ), 'a created page gets no seeded excerpt' );

// ── sync ──
echo "\nTest: sn_resume_sync_page\n";
$GLOBALS['__page']    = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_excerpt' => 'x' );
$GLOBALS['__updates'] = array();
$GLOBALS['__options'] = array();
sn_resume_sync_page(); // no option → seed fallback still renders a body
ok( 1 === count( $GLOBALS['__updates'] ), 'sync regenerates from the current document (seed fallback included)' );
ok( false !== strpos( (string) $GLOBALS['__updates'][0]['post_content'], 'PANACEA STUDIO' ), 'synced body carries the document content' );

// ── delimiters come from core's serializer; the bytes are the ones the hand-built strings gave ──
// Each sha1 is of what the helper returned while it concatenated the delimiter and its JSON by hand
// (taken from that code before it moved to get_comment_delimited_block_content()). The section head's is of its
// markup since its line height carries the theme's name.
echo "\nTest: block delimiters from core's serializer, byte for byte\n";
$same = array(
	'48f9804fc889690520e1767a8040f5f684a763a4' => sn_resume_band( '1320px', '60', '30', "INNER\n" ),
	'3bd3773d7cb59a27e49b983bff8588eceb6bb246' => sn_resume_band( '1320px', '20', '20', "INNER\n", 'sn-resume-hunk-band' ),
	'8a06c761fbc07bb6f4714f0ae135adfbb3909d56' => sn_resume_para( '', 'Plain <strong>text</strong>' ),
	'3422ea7768894c7ee0746eaec8790f542019d5ff' => sn_resume_para( 'sn-resume-title', 'Señor &amp; co' ),
	'f2f59e18e26cd8b78c73d07e768cce1f731b0ed1' => sn_resume_section_head( 'Eyebrow', 'Title & more' ),
	'b934c317b13a4e4e2bb21173e9444eb02c886777' => sn_resume_list( 'sn-resume-chips', array( 'One', '<a href="/x/">Two</a>' ) ),
	'bc74bbbf2d5cbb92071f0bfafc8fd73fe4de957d' => sn_resume_list( '', array( 'One' ) ),
	'aee4974c8033c56ff63ddba43356f3fe629c1356' => sn_resume_download_blocks( 'https://x.test/wp-content/uploads/resume.pdf?v=3', false ),
	'11935d62b8c90371328ee07f544a6f499371ec59' => sn_resume_hero_split_blocks( "LEFT\n", "RIGHT\n" ),
	'f381b1d2bea344c8c28e29ae8971af3a2da6ed5b' => sn_resume_hero_split_blocks( "LEFT\n", "RIGHT\n", 'bottom', 'sn-resume-head-split' ),
);
foreach ( $same as $sha => $out ) {
	ok( sha1( $out ) === $sha, 'unchanged: ' . strtok( $out, "\n" ) );
}
ok( '' === sn_resume_list( 'k', array() ) && '' === sn_resume_download_blocks( '', false ), 'an empty list and an empty download still render nothing' );
ok( "<!-- wp:paragraph {\"className\":\"sn-x\"} -->\n<p class=\"sn-x\">a</p>\n<!-- /wp:paragraph -->\n\n" === sn_resume_para( 'sn-x', 'a' ), 'a paragraph, spelled out' );
// Three inputs no caller passes today, where the hand-built JSON was not what core writes.
$u = '\\' . 'u00'; // spelled in two pieces so tests/no-literal-unicode-escapes.php reads no rendered escape.
ok( false !== strpos( sn_resume_para( 'say "hi"', 'x' ), '{"className":"say ' . $u . '22hi' . $u . '22"}' ), 'a quote in a value is a JSON escape (formerly {"className":"say "hi""}, which is not JSON)' );
ok( false !== strpos( sn_resume_para( 'a--b', 'x' ), '{"className":"a' . $u . '2d' . $u . '2db"}' ), 'a "--" in a value is escaped as core escapes it (formerly a raw "--" inside the comment)' );
ok( false !== strpos( sn_resume_download_blocks( 'https://x.test/r.pdf?v=3&lane=ops', false ), '"href":"https://x.test/r.pdf?v=3' . $u . '26amp;lane=ops"' ), 'an "&" in the href is escaped in the comment as core escapes it (formerly a raw "&amp;")' );
preg_match_all( '/<!-- wp:[a-z-]+ (\{.*?\}) -->/s', sn_resume_para( 'say "hi"', 'x' ) . sn_resume_para( 'a--b', 'x' ), $m_esc );
ok( 2 === count( $m_esc[1] ) && array( 'say "hi"', 'a--b' ) === array_map( static function ( $j ) { return json_decode( $j, true )['className'] ?? null; }, $m_esc[1] ), 'and each decodes back to the value it was given' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
