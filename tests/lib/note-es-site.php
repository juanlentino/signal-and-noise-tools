<?php
/**
 * A small site for the suites of the notes in Spanish (tests/note-es*.php):
 * posts in $GLOBALS['site'], hooks that run, and the few core functions the
 * modules ask. Not a suite.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}
function done() {
	global $pass, $fail;
	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail ? 1 : 0 );
}

class WP_Post { // phpcs:ignore
	public $ID, $post_type, $post_status, $post_name, $post_title, $post_password = '', $post_content = '', $post_excerpt = '', $post_parent = 0, $post_author = 1;
	public function __construct( $f ) { foreach ( $f as $k => $v ) { $this->$k = $v; } }
}
class WP_Term { public $slug = '', $name = ''; } // phpcs:ignore

$GLOBALS['site'] = array(); $GLOBALS['post_rows'] = array(); $GLOBALS['q'] = 0; $GLOBALS['is404'] = false;
$GLOBALS['changed'] = 1; $GLOBALS['queries'] = 0; $GLOBALS['hooks'] = array(); $GLOBALS['options'] = array( 'page_on_front' => 1 );

/** Put a post on the site; the caches of core see a change. */
function put( $id, $type, $status, $name, $meta = array(), $more = array() ) {
	$GLOBALS['site'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => $type, 'post_status' => $status, 'post_name' => $name, 'post_title' => ucfirst( $name ) ) + $more );
	$GLOBALS['post_rows'][ $id ]    = $meta;
	$GLOBALS['changed']++;
	return $GLOBALS['site'][ $id ];
}
function meta( $id, $key, $value ) { $GLOBALS['post_rows'][ $id ][ $key ] = $value; $GLOBALS['changed']++; }

function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][ $p ][] = array( $c, $a ); return true; }
function add_action( $h, $c, $p = 10, $a = 1 ) { return add_filter( $h, $c, $p, $a ); }
function apply_filters( $h, $v, ...$more ) {
	$at = $GLOBALS['hooks'][ $h ] ?? array();
	ksort( $at );
	foreach ( $at as $list ) { foreach ( $list as [ $c, $n ] ) { $v = $c( ...array_slice( array( $v, ...$more ), 0, $n ) ); } }
	return $v;
}
function do_action( $h, ...$args ) {
	$at = $GLOBALS['hooks'][ $h ] ?? array();
	ksort( $at );
	foreach ( $at as $list ) { foreach ( $list as [ $c, $n ] ) { $c( ...array_slice( $args, 0, $n ) ); } }
}

function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['site'][ (int) ( $id ?? $GLOBALS['q'] ) ] ?? null ); }
function get_post_type( $id = null ) { return get_post( $id )->post_type ?? false; }
function get_post_status( $id = null ) { return get_post( $id )->post_status ?? false; }
function get_post_field( $f, $id ) { return get_post( $id )->$f ?? ''; }
function get_the_title( $p ) { return get_post( $p )->post_title ?? ''; }
function get_post_meta( $id, $k = '', $s = false ) { return $GLOBALS['post_rows'][ (int) $id ][ $k ] ?? ''; }
function update_postmeta_cache( $ids ) {}
function wp_cache_get_last_changed( $g ) { return (string) $GLOBALS['changed']; }
function get_posts( $a ) {
	$GLOBALS['queries']++;
	$out = array();
	foreach ( $GLOBALS['site'] as $id => $p ) {
		if ( ! in_array( $p->post_type, (array) ( $a['post_type'] ?? 'post' ), true ) || ! in_array( $p->post_status, (array) ( $a['post_status'] ?? 'publish' ), true ) ) { continue; }
		$row = isset( $a['meta_key'] ) ? (string) get_post_meta( $id, $a['meta_key'] ) : '';
		if ( isset( $a['meta_key'] ) && ( isset( $a['meta_value'] ) ? $row !== (string) $a['meta_value'] : '' === $row ) ) { continue; }
		if ( isset( $a['has_password'] ) && $a['has_password'] !== ( '' !== $p->post_password ) ) { continue; }
		$out[] = 'ids' === ( $a['fields'] ?? '' ) ? $id : $p;
	}
	return 'DESC' === ( $a['order'] ?? 'DESC' ) ? array_reverse( $out ) : $out;
}
function get_page_by_path( $path, $o = OBJECT, $type = 'page' ) {
	foreach ( $GLOBALS['site'] as $p ) { if ( in_array( $p->post_type, (array) $type, true ) && $p->post_name === $path ) { return $p; } }
	return null;
}
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function get_permalink( $p = null ) {
	$p    = get_post( $p );
	$base = array( 'post' => '/notes/', 'sn_note_es' => '/notas/' )[ $p->post_type ] ?? '/';
	return 'publish' === $p->post_status ? home_url( $base . $p->post_name . '/' ) : home_url( '/?p=' . $p->ID );
}
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function get_queried_object_id() { return (int) $GLOBALS['q']; }
function get_queried_object() { return $GLOBALS['tag'] ?? get_post( $GLOBALS['q'] ); }
function get_the_ID() { return (int) $GLOBALS['q']; }
function is_404() { return $GLOBALS['is404']; }
function is_singular( $t = '' ) { $type = get_post_type( $GLOBALS['q'] ); return ! $GLOBALS['is404'] && ! is_home() && $type && ( ! $t || in_array( $type, (array) $t, true ) ); }
function is_page( $s = '' ) { return is_singular( 'page' ) && ( '' === $s || get_queried_object()->post_name === $s ); }
function is_front_page() { return 1 === (int) $GLOBALS['q']; }
function is_home() { return ! $GLOBALS['is404'] && ! empty( $GLOBALS['posts_page'] ) && $GLOBALS['posts_page'] === (int) $GLOBALS['q']; } // The page of the posts, when a suite names one.
function is_tag() { return isset( $GLOBALS['tag'] ); } // A suite puts the viewed tag here.

function __( $s, $d = null ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_strip_all_tags( $s, $b = false ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function sanitize_title( $s ) { return strtolower( (string) $s ); }
function current_user_can( ...$a ) { return $GLOBALS['can'] ?? true; }
function current_theme_supports( $f ) { return in_array( $f, $GLOBALS['supports'] ?? array(), true ); }
function register_post_meta( $type, $key, $args ) { $GLOBALS['registered_meta'][ $type ][ $key ] = $args; }
function register_post_type( $type, $args ) { $GLOBALS['registered_type'][ $type ] = $args; }
function flush_rewrite_rules( $hard = true ) { $GLOBALS['flushed'][] = $hard; }
if ( ! function_exists( 'sn_setting' ) ) { function sn_setting( $k, $d = '' ) { return $d; } }

/** Two notes with Spanish versions (one with a row of the old read mark, one without), one with a draft, one with none; and the pages. */
function note_es_site() {
	put( 1, 'page', 'publish', 'home' );
	put( 2, 'page', 'publish', 'inicio', array( '_sn_en_counterpart' => 1 ) );
	put( 3, 'page', 'publish', 'notes' );
	put( 4, 'page', 'publish', 'notas', array( '_sn_en_counterpart' => 3 ) );
	put( 10, 'post', 'publish', 'read-one' );
	put( 11, 'post', 'publish', 'unread-one' );
	put( 12, 'post', 'publish', 'draft-one' );
	put( 13, 'post', 'publish', 'english-only' );
	put( 20, 'sn_note_es', 'publish', 'leida', array( '_sn_en_counterpart' => 10, '_sn_es_read' => '1' ) );
	put( 21, 'sn_note_es', 'publish', 'sin-leer', array( '_sn_en_counterpart' => 11 ) );
	put( 22, 'sn_note_es', 'draft', 'borrador', array( '_sn_en_counterpart' => 12 ) );
}
