<?php
/**
 * Tests for inc/maturity-layout.php + assets/maturity-layout-front.css — the
 * maturity pages on the page track as a spec sheet (2026-10-06), and for the
 * selectors of assets/maturity-front.css, the look of the seven system pages.
 * Run: php tests/maturity-layout.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
function has_shortcode( $c, $t ) { return false !== strpos( $c, '[' . $t ); }
$GLOBALS['__hooks'] = array(); $GLOBALS['__enq'] = array();
function add_action( $h, $cb ) { $GLOBALS['__hooks'][ $h ] = $cb; }
function add_filter( $h, $cb ) { $GLOBALS['__hooks'][ $h ] = $cb; }
function wp_register_style() {}
function plugins_url( $p ) { return $p; }
function wp_enqueue_style( $h ) { $GLOBALS['__enq'][] = $h; }
define( 'SNT_PATH', '/' ); define( 'SNT_VERSION', 't' );
require dirname( __DIR__ ) . '/inc/maturity-layout.php';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

ok( sn_maturity_layout_wanted( 'x [sn_maturity_index] y' ), 'the hub takes the layout' );
ok( sn_maturity_layout_wanted( '[sn_a11y_maturity format="full"]' ), 'a system page takes the layout' );
ok( ! sn_maturity_layout_wanted( '[sn_maturity_roadmap]' ), 'the roadmap keeps its own wide layout' );
ok( ! sn_maturity_layout_wanted( 'plain prose' ), 'a page without a maturity shortcode does not load the sheet' );

$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/maturity-layout-front.css' );
ok( false !== strpos( $css, 'var(--wp--custom--page-track,1320px)' ), 'the page, title and rule take the shared page track' );
$roots = array( 'sn-maturity', 'sn-a11y-maturity', 'sn-ai-maturity', 'sn-ops-maturity', 'sn-ml-maturity', 'sn-machine-maturity', 'sn-prov-maturity' );
$missing = array();
foreach ( $roots as $r ) {
	if ( false === strpos( $css, '.' . $r . '--full' ) || false === strpos( $css, '.' . $r . '-principles' ) ) { $missing[] = $r; }
}
ok( array() === $missing, 'all seven system pages are in the band and principles selectors' . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
ok( 1 === preg_match( '/>h3\{grid-column:1;/', $css ) && 1 === preg_match( '/>h3\+\*\{grid-column:2;/', $css ), 'each later heading takes the left column and its block the right: the band' );
ok( 1 === preg_match( '/@media \(max-width:900px\)\{[^@]*display:block/', $css ) && 1 === preg_match( '/@media \(max-width:640px\)\{[^@]*display:block/', $css ), 'bands stack under 900px and lists go to one column under 640px' );
ok( false === strpos( $css, 'opacity' ), 'no text is faded' );
ok( 'sn_maturity_layout_on_render' === ( $GLOBALS['__hooks']['do_shortcode_tag'] ?? '' ), 'a render-time fallback is hooked on do_shortcode_tag (pattern, template, filter)' );
ok( 'x' === sn_maturity_layout_on_render( 'x', 'sn_ops_maturity' ) && in_array( 'sn-maturity-layout-front', $GLOBALS['__enq'], true ), 'a maturity shortcode rendering enqueues the sheet and returns its output unchanged' );
$GLOBALS['__enq'] = array();
sn_maturity_layout_on_render( 'x', 'sn_maturity_roadmap' );
ok( array() === $GLOBALS['__enq'], 'the roadmap rendering does not' );
ok( 0 === preg_match( '/(^|\})\s*body :is\(\.sn-maturity-principles/', $css ) && 2 === substr_count( $css, 'body [class*="maturity--full"] > :is(.sn-maturity-principles' ), 'the two-across lists apply only inside a full page, never to an embedded format' );

// Each page keeps its own class prefix, so every selector list of the shared sheet must name them all.
$look  = (string) file_get_contents( dirname( __DIR__ ) . '/assets/maturity-front.css' );
$short = array();
foreach ( array( '', '-table', '-principles', '-compact-intro', '-strip', '-badge', '-scope', '-scope-badge', '-scope-badge--planned', '-scope-badge--never' ) as $part ) {
	$uses = array();
	foreach ( $roots as $r ) {
		if ( 'sn-maturity' === $r && 0 === strpos( $part, '-scope' ) ) { continue; } // The analytics page has no coverage map.
		$uses[ $r ] = preg_match_all( '/\.' . $r . $part . '(?![\w-])/', $look );
	}
	if ( 0 === min( $uses ) || 1 !== count( array_unique( $uses ) ) ) { $short[] = $part . ' ' . json_encode( $uses ); }
}
ok( array() === $short, 'every rule of the shared sheet reaches every system page' . ( $short ? ' (uneven: ' . implode( '; ', $short ) . ')' : '' ) );
// On a narrow screen each row is a block, so a long Spanish word cannot push the table past the screen. The width
// is in em, which follows the reader's own text size. The heads stay for a screen reader.
$phone = preg_match( '/@media \(max-width:48em\)\{\n(.*?)\n\}/s', $look, $m ) ? $m[1] : '';
ok( 1 === preg_match( '/^(:is\([^()]+-table\)),\1 :is\(tbody,tr,td\)\{display:block\b/m', $phone ) && 1 === preg_match( '/ thead\{position:absolute;[^}]*clip-path:inset\(50%\)/', $phone ) && ! str_contains( $phone, 'display:none' ), 'on a narrow screen the layer table is a stack of rows, and its heads stay for a screen reader' );
// The compact intro is a paragraph too: its margin wins only with the root and the element in the selector (0,2,1 against 0,1,1).
ok( 1 === preg_match( '/^:is\([^()]+\) p\{margin:0 0 1\.25rem\}$/m', $look ) && 1 === preg_match( '/^:is\([^()]+\) p:is\([^()]+-compact-intro\)\{margin:0 0 \.75rem\}$/m', $look ), 'the compact intro keeps its own margin over the generic paragraph rule' );
echo "Result: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
