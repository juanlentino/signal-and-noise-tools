<?php
/**
 * Tests: the Now, Uses and Workflow forms of S&N > Content say where the
 * Spanish Page stands, in one line with a link to it once it is published. The
 * classic form and the native leaf say the same sentence.
 *
 * Run: php tests/page-es-forms.php
 */
require_once __DIR__ . '/lib/os-leaf-harness.php';

foreach ( array( 'NOW' => 'now', 'ABOUT' => 'about', 'USES' => 'uses' ) as $page => $slug ) { define( "SN_{$page}_SLUG", $slug ); }
const PATHS = array( 'now' => 10, 'about/uses' => 11, 'workflow' => 12 );
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }
function get_page_by_path( $path, $o = OBJECT, $t = 'page' ) { return isset( PATHS[ $path ] ) && empty( $GLOBALS['no_pages'] ) ? (object) array( 'ID' => PATHS[ $path ], 'post_status' => 'publish', 'post_modified_gmt' => '2026-12-01 10:00:00' ) : null; }
if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
foreach ( array( 'now-page', 'uses-page', 'workflow-page', 'admin-forms/resume-page', 'admin-forms/now-page', 'admin-forms/uses-page', 'admin-forms/workflow-page', 'admin-post-actions/content' ) as $file ) { require_once SNT_PATH . "inc/$file.php"; }
foreach ( array( 'now', 'uses', 'workflow' ) as $leaf ) { require_once SNT_PATH . "apps/sn-dashboard/parts/leaves/content-$leaf.php"; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
/** The two paints of a form. */
$paint = static fn( $form ) => array( 'classic' => snt_leaf_classic_html( "sn_admin_render_{$form}_section" ), 'native' => snt_leaf_paint( 'content', $form ) );
$ids   = array( 'now' => 10, 'uses' => 11, 'workflow' => 12 );

echo "Group: without the engine\n";
foreach ( $ids as $form => $id ) {
	foreach ( $paint( $form ) as $twin => $html ) { ok( '' !== $html && ! str_contains( $html, 'Spanish' ), "$form, $twin: the form is painted and has no such line" ); }
}

/** The engine's sentence, as the contract has it: plain text, and the address once the Spanish Page is published. */
if ( ! function_exists( 'sn_note_es_page_line' ) ) { function sn_note_es_page_line( int $id ): array { $GLOBALS['asked'][] = $id; return $GLOBALS['line']; } } // from here on, not when the file is read.

echo "\nGroup: each state\n";
foreach ( array(
	'done'    => array( 'The Spanish page is up to date.', 'https://example.test/es/ahora/' ),
	'working' => array( 'The Spanish page is being translated.', '' ),
	'edited'  => array( 'The Spanish page was edited by hand and is out of date.', 'https://example.test/es/ahora/' ),
	'failed'  => array( 'The Spanish page was not updated: the <b>"limit"</b> & more', '' ),
	'none'    => array( 'This page has no Spanish version yet.', '' ),
	'off'     => array( 'The installed theme cannot show this page in Spanish yet.', '' ),
) as $state => list( $text, $url ) ) {
	$GLOBALS['line'] = array( 'state' => $state, 'text' => $text, 'url' => $url );
	$safe            = htmlspecialchars( $text, ENT_QUOTES );
	foreach ( $ids as $form => $id ) {
		$GLOBALS['asked'] = array();
		foreach ( $paint( $form ) as $twin => $html ) {
			ok( 1 === substr_count( $html, $safe ) && ! str_contains( $html, '<b>"limit' ), "$form, $twin, $state: the sentence is there once, escaped" );
			ok( ( '' !== $url ) === str_contains( $html, 'https://example.test/es/ahora/' ) && ( '' === $url || str_contains( $html, '>/es/ahora/</' ) ), '...' . ( '' === $url ? 'with no link' : 'with a link that says the address' ) );
		}
		ok( array( $id, $id ) === $GLOBALS['asked'], "...both ask about the Page of $form" );
	}
}
$GLOBALS['line'] = array( 'state' => 'done', 'text' => 'Up to date.', 'url' => 'https://example.test/es/ahora/' );
ok( 1 === preg_match( '#<p class="sn-field-helper">Up to date\. <a href="https://example\.test/es/ahora/" hreflang="es"[^>]*>/es/ahora/</a></p>#', $paint( 'now' )['classic'] ), 'the classic link says that it leads to Spanish' );
foreach ( $ids as $form => $id ) {
	$html = $paint( $form );
	ok( strpos( $html['classic'], 'Up to date.' ) < strpos( $html['classic'], 'sn-rsm-list' ) && strpos( $html['native'], 'Up to date.' ) < strpos( $html['native'], '<os-card' ), "$form: the line comes before the fields" );
	ok( array() === snt_leaf_classic_markers( $html['native'] ), "$form: the native line is from the kit" );
}

echo "\nGroup: before the Page exists\n";
$GLOBALS['no_pages'] = true;
foreach ( $ids as $form => $id ) {
	foreach ( $paint( $form ) as $twin => $html ) { ok( '' !== $html && ! str_contains( $html, 'Up to date.' ), "$form, $twin: no line" ); }
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
