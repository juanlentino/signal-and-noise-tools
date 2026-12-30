<?php
/**
 * Which post meta a REST answer carries in which context, on core's REAL
 * register_meta(), WP_REST_Post_Meta_Fields and
 * rest_filter_response_by_context(), never a stub.
 *
 * Core answers a plain read in the `view` context. The `edit` context is for a
 * user who can edit the post: the block editor asks for it, and core prepares
 * the answer to a save in it. A key registered with 'show_in_rest' => true is
 * in both. A key whose show_in_rest schema says 'context' => array( 'edit' )
 * is in `edit` only.
 *
 * Pinned here: the whole list of keys in the `view` answer, so a new key is
 * placed in one context or the other on purpose; and that the editor's keys
 * are in the `edit` answer with their stored values.
 *
 * The registrations are the plugin's own, run through core's hook API. The
 * stored rows come from the wp_cache_get() stand-in, which is where core's
 * get_metadata() looks first.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/rest-meta-contexts-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$GLOBALS['__wrong'] = array();
$GLOBALS['__saved'] = array();
$GLOBALS['__rows']  = array();
$GLOBALS['wpdb']    = (object) array( 'postmeta' => 'postmeta' ); // a table name is all core reads before the update_post_metadata filter below answers.
function _doing_it_wrong( $fn, $msg, $ver ) { $GLOBALS['__wrong'][] = "$fn: $msg"; }
function __( $s, $d = null ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function absint( $n ) { return abs( (int) $n ); }
function maybe_unserialize( $v ) { return $v; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function wp_is_numeric_array( $d ) { return is_array( $d ) && 0 === count( array_filter( array_keys( $d ), 'is_string' ) ); }
function wp_slash( $v ) { return is_string( $v ) ? addslashes( $v ) : $v; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_url_raw( $u ) { return (string) $u; }
function sanitize_key( $k ) { return strtolower( (string) $k ); }
function __return_false() { return false; }
function current_user_can( $cap, ...$args ) { return true; }
function get_post_type( $id ) { return array( 7 => 'post', 9 => 'sn_note_es' )[ (int) $id ] ?? 'page'; }
function register_post_type( $type, $args ) { return $args; }
function wp_cache_get( $id, $group = '' ) { return 'post_meta' === $group ? ( $GLOBALS['__rows'][ $id ] ?? false ) : false; }

require __DIR__ . '/lib/wp-html-api.php';
$core = dirname( snt_test_html_api_dir() );
define( 'ABSPATH', dirname( $core ) . '/' );
define( 'WPINC', basename( $core ) );
snt_test_require_core( $core, array( 'class-wp-error.php', 'plugin.php', 'rest-api.php', 'meta.php', 'rest-api/fields/class-wp-rest-meta-fields.php', 'rest-api/fields/class-wp-rest-post-meta-fields.php' ) );
function register_post_meta( $type, $key, array $args ) { return register_meta( 'post', $key, array( 'object_subtype' => $type ) + $args ); } // core's own body, wp-includes/post.php

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

$inc   = dirname( __DIR__ ) . '/inc/';
$files = array( 'bilingual.php', 'jev-collision.php', 'jev-tells.php', 'note-es.php', 'post-settings.php' );
foreach ( $files as $f ) { require_once $inc . $f; }
do_action( 'init' );

/** The `meta` a REST answer carries for one post in one context, as WP_REST_Posts_Controller builds it. */
function answer( $id, $context ) {
	$fields = new WP_REST_Post_Meta_Fields( get_post_type( $id ) );
	$data   = array( 'meta' => $fields->get_value( $id, null ) );
	$schema = array( 'type' => 'object', 'properties' => array( 'meta' => $fields->get_field_schema() ) );
	return rest_filter_response_by_context( $data, $schema, $context )['meta'] ?? null;
}
function sorted_keys( $a ) { $k = array_keys( (array) $a ); sort( $k ); return $k; }

// Every registered key has a stored row, so a key missing from an answer was left out and not merely empty.
$stored = static function ( $type ) {
	$rows = array();
	foreach ( get_registered_meta_keys( 'post', $type ) as $key => $args ) {
		$rows[ $key ] = array( 'string' === $args['type'] ? "stored $key" : '1' );
	}
	return $rows;
};
$GLOBALS['__rows'] = array( 7 => $stored( 'post' ), 8 => $stored( 'page' ), 9 => $stored( 'sn_note_es' ) );

$public = array( '_sn_canonical_url', '_sn_evergreen', '_sn_noarchive', '_sn_nofollow', '_sn_noimageindex', '_sn_noindex', '_sn_og_image_url' );
$pages  = array_merge( $public, array( '_sn_en_counterpart', '_sn_pillar', '_sn_pillar_designation', '_sn_prov_sign' ) );
sort( $pages );

echo "Group: the registrations\n";
$found = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $inc, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( 'php' === $f->getExtension() && preg_match( '/^\s*register_(post_)?meta\(/m', (string) file_get_contents( $f->getPathname() ) ) ) { $found[] = substr( $f->getPathname(), strlen( $inc ) ); }
}
sort( $found );
ok( $files === $found, 'every file that registers post meta is loaded here: ' . implode( ', ', $found ) );
ok( array() === $GLOBALS['__wrong'], 'core accepts every registration' . ( $GLOBALS['__wrong'] ? ': ' . implode( '; ', $GLOBALS['__wrong'] ) : '' ) );

echo "\nGroup: the view context\n";
ok( $public === sorted_keys( answer( 7, 'view' ) ), 'a note answers the seven keys listed here and no other: ' . implode( ', ', array_diff( sorted_keys( answer( 7, 'view' ) ), $public ) ) );
ok( $pages === sorted_keys( answer( 8, 'view' ) ), 'a page answers those seven, its pillar pair, signing and pairing keys, and no other: ' . implode( ', ', array_diff( sorted_keys( answer( 8, 'view' ) ), $pages ) ) );
$spanish = array_merge( $public, array( '_sn_en_counterpart' ) );
sort( $spanish );
ok( $spanish === sorted_keys( answer( 9, 'view' ) ) && array_key_exists( '_sn_es_read', answer( 9, 'edit' ) ), 'a note in Spanish answers the seven and its pairing key; the read mark is in the edit answer only' );
ok( 'stored _sn_canonical_url' === ( answer( 7, 'view' )['_sn_canonical_url'] ?? null ), 'and their stored values' );
ok( null === answer( 7, 'embed' ), 'the embed context carries no meta' );

echo "\nGroup: the edit context, which the editor asks for and core answers a save in\n";
foreach ( array( '_sn_focus_keyword', '_sn_jev_collision', '_sn_jev_tells', '_sn_meta_description', '_sn_og_card_title', '_sn_seo_title' ) as $key ) {
	ok( "stored $key" === ( answer( 7, 'edit' )[ $key ] ?? null ), "$key is in the edit answer of a note, with its stored value" );
}
ok( 'stored _sn_focus_keyword' === ( answer( 8, 'edit' )['_sn_focus_keyword'] ?? null ), '_sn_focus_keyword is in the edit answer of a page, with its stored value' );
ok( sorted_keys( get_registered_meta_keys( 'post', 'post' ) ) === sorted_keys( answer( 7, 'edit' ) ) && sorted_keys( get_registered_meta_keys( 'post', 'page' ) ) === sorted_keys( answer( 8, 'edit' ) ), 'the edit answer carries every registered key, for a note and for a page' );

echo "\nGroup: a save\n";
add_filter( 'update_post_metadata', static function ( $check, $id, $key, $value ) { $GLOBALS['__saved'][ $key ] = $value; return true; }, 10, 4 );
$r = ( new WP_REST_Post_Meta_Fields( 'post' ) )->update_value( array( '_sn_focus_keyword' => str_repeat( 'k', 200 ) ), 7 );
ok( null === $r && array( '_sn_focus_keyword' => str_repeat( 'k', 80 ) ) === $GLOBALS['__saved'], 'the panel saves the keyword through the registered sanitizer, cut at 80 characters' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
