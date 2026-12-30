<?php
/**
 * What the short pieces a page places by shortcode read: the steps and the DOI
 * line of /provenance/, the reading time and the reading path. For the tests
 * that draw them in both languages; needs the other tests/lib/spanish-*.php
 * first.
 */
const SN_ZENODO_ORCID = '0000-0000-0000-0000';
defined( 'SN_PROVENANCE_SLUG' ) || define( 'SN_PROVENANCE_SLUG', 'provenance' );
function wp_kses( $s, $allowed = array() ) { return strip_tags( $s, array_keys( $allowed ) ); }
function strip_shortcodes( $s ) { return $s; }
function get_post( $p = null ) { return (object) array( 'ID' => 77, 'post_type' => 'post', 'post_content' => '' ); }
function is_singular( $type = '' ) { return true; }
function get_the_ID() { return 77; }
function snt_word_count( $s ) { return 900; }
function sn_prov_pubkey_b64() { return 'KEY='; }
function snt_ml_path_for_post( $id ) { return array( 'prev' => 77, 'next' => 99, 'position' => 2, 'total' => 5, 'label' => 'A path' ); }
foreach ( array( 'provenance-render', 'provenance-doi-line', 'reading-time', 'ml-paths-render' ) as $file ) {
	require_once SNT_PATH . "inc/$file.php";
}
