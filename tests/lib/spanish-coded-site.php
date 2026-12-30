<?php
/**
 * What the other coded pages read, for the tests that draw them in Spanish.
 * Needs tests/lib/spanish-page.php first.
 */
$GLOBALS['paths'] = array( 'workflow' => 55 );
$GLOBALS['links'] = array( 55 => 'https://example.com/workflow/', 77 => 'https://example.com/notes/alpha/' );
function get_page_by_path( $path, $output = 'OBJECT', $type = 'page' ) { return isset( $GLOBALS['paths'][ $path ] ) ? (object) array( 'ID' => $GLOBALS['paths'][ $path ], 'post_status' => 'publish' ) : null; }
function sn_theme_served_fonts() { return $GLOBALS['fonts'] ?? array(); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function get_post_time( $f, $gmt, $id ) { return '2026-10-01'; }
$GLOBALS['posts'] = array( (object) array( 'ID' => 77 ) );
function sn_prov_get_chain( $id ) {
	return array( array( 'version' => 3, 'status' => 'confirmed', 'bitcoin_block' => 912345, 'signature' => 'c2ln', 'content_hash' => str_repeat( 'ab12', 16 ), 'committed_at' => '2026-10-01T10:00:00Z' ) );
}
function shortcode_atts( $pairs, $atts, $tag = '' ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); }
// A measurement of three days ago, with every answer the give-back list can give.
$GLOBALS['options']['sn_mr_snapshot'] = array(
	'captured_at' => time() - 3 * DAY_IN_SECONDS,
	'days'        => 30,
	'by_family'   => array( 'openai' => 13000, 'anthropic' => 12 ),
	'by_surface'  => array( 'robots' => 7, 'llms' => 5 ),
	'referrals'   => array( 'Claude' => 3 ),
);
const OPERATORS = array( 'OpenAI', 'Anthropic', 'Google', 'Perplexity', 'Mistral', 'Microsoft', 'DeepSeek', 'xAI', 'Meta', 'Amazon', 'Apple', 'ByteDance', 'Cohere', 'Allen Institute', 'Common Crawl', 'Diffbot' );
foreach ( array( 'colophon-front', 'colophon-page', 'maturity-roadmap-merge', 'maturity-roadmap-shortcode', 'maturity-index-page', 'maturity-page', 'machine-readers-snapshot', 'machine-readers-operators', 'machine-readers-giveback', 'machine-readers-rights-reads', 'analytics-maturity-page', 'provenance-maturity-page', 'ai-maturity-page', 'machine-maturity-page', 'ops-maturity-page', 'a11y-maturity-page', 'ml-maturity-page' ) as $file ) {
	require_once SNT_PATH . "inc/$file.php";
}
