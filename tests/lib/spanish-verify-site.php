<?php
/**
 * What the verify page reads, for the tests that draw it in both languages.
 * Needs tests/lib/spanish-page.php first. The engine's side is stood in for:
 * $GLOBALS['route'] is what sn_lang_route() answers, $GLOBALS['pair'] the two
 * addresses.
 */
define( 'SN_PROV_VERIFY_TEST', true ); // no route is hooked: verify_page() draws it.
$GLOBALS['route'] = '';
$GLOBALS['pair']  = array( 'en' => 'https://example.com/verify/', 'es' => 'https://example.com/verificar/' );
function sn_lang_route() { return $GLOBALS['route']; }
function sn_lang_pair_urls() { return $GLOBALS['pair']; }
$GLOBALS['ready'] = true;
function sn_lang_pages_ready() { return $GLOBALS['ready']; }
function sn_lang_links_in_spanish( $html ) {
	$GLOBALS['rewritten'] = ( $GLOBALS['rewritten'] ?? 0 ) + 1;
	return $html;
}
function add_query_arg( $args, $url ) { return $args ? $url . '?' . http_build_query( $args ) : $url; }
if ( ! function_exists( 'rest_url' ) ) { // tests/lib/spanish-stats-site.php has one too.
	function rest_url( $p = '' ) { return 'https://example.com/wp-json/' . $p; }
}
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $s ) { return $s; }
function status_header( $code ) { $GLOBALS['status'] = $code; }
function get_bloginfo( $what = '' ) { return 'Signal & Noise'; }
function language_attributes() { echo 'lang="' . ( sn_es_drawing() ? 'es-AR' : 'en-US' ) . '"'; }
require_once SNT_PATH . 'inc/provenance-verify.php';

const VERIFY_NAMES = array( 'Signal & Noise', 'juanlentino.com', 'VERIFY.md', "git clone https://github.com/juanlentino/signal-and-noise-provenance.git\ncd signal-and-noise-provenance\nnode verify.mjs", '<note_uid>' );

/** The document, asked for with these query parameters. */
function verify_page( array $query = array() ) {
	$_GET = $query;
	ob_start();
	@sn_prov_verify_send(); // header() has nowhere to go in a test that already printed.
	return (string) ob_get_clean();
}
