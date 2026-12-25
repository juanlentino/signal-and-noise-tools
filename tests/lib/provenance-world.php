<?php
/**
 * A small WordPress for the provenance suites that follow a post through its
 * life: posts, post meta (core's slash contract), single events, a clock, and a
 * Worker that keeps one immutable record per number, as the real one does.
 *
 * `posts` and `meta` are the database. `seen` is what this request has read of
 * them, core's object cache: elsewhere() runs another request, whose writes
 * this one does not see until it asks the database again. `mute` counts the
 * next questions of a kind (posts, post_meta, terms, add) the database leaves open.
 */
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__, 2 ) . '/' ); }
require __DIR__ . '/wp-core-blocks.php'; // core's own WP_Block_Processor.

$GLOBALS['wpdb'] = (object) array( 'last_error' => '' );
$GLOBALS['w'] = array( 'mute' => array(), 'now' => 1800000000, 'notes' => true, 'posts' => array(), 'meta' => array(), 'seen' => array(), 'during' => null, 'ots' => 'confirmed', 'cron' => array(), 'hooks' => array(), 'sent' => array(), 'ledger' => array(), 'code' => 202 );
function add_action( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['w']['hooks'][ $t ][ $p ][] = array( $cb, $n ); return true; }
function add_filter( $t, $cb, $p = 10, $n = 1 ) { return add_action( $t, $cb, $p, $n ); }
function do_action( $t, ...$a ) { $h = $GLOBALS['w']['hooks'][ $t ] ?? array(); ksort( $h ); foreach ( $h as $cbs ) { foreach ( $cbs as $c ) { call_user_func_array( $c[0], array_slice( $a, 0, $c[1] ) ); } } }
function apply_filters( $t, $v ) { return $v; }
function get_option( $k, $d = false ) { return array( 'sn_prov_worker_url' => 'https://worker.example/', 'sn_prov_hmac_secret' => 'shh' )[ $k ] ?? $d; }
function current_time( $type, $gmt = 0 ) { return $GLOBALS['w']['now'] + ( $gmt ? 0 : 7200 ); } // the site is two hours ahead of UTC.
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
/** One question to the database: is it answered? As core does, an open one gives an empty result that is kept, and last_error names it until the next question. */
function asks( $of ) { $open = ( $GLOBALS['w']['mute'][ $of ] ?? 0 ) > 0; if ( $open ) { --$GLOBALS['w']['mute'][ $of ]; } $GLOBALS['wpdb']->last_error = $open ? 'the query was interrupted' : ''; return ! $open; }
function wp_cache_delete( $id, $group ) { unset( $GLOBALS['w']['seen'][ $group ][ $id ] ); return true; }
function clean_object_term_cache( $id, $type ) { wp_cache_delete( $id, 'terms' ); }
function get_post_meta( $id, $k, $single = false ) {
	$GLOBALS['w']['seen']['post_meta'][ $id ] ??= asks( 'post_meta' ) ? $GLOBALS['w']['meta'][ $id ] ?? array() : array();
	$v = $GLOBALS['w']['seen']['post_meta'][ $id ][ $k ] ?? null;
	if ( null === $v && SN_PROV_SIGN_META === $k ) { get_post( $id ); } // the one key here that is registered with a default: core asks for the post's type to find it.
	return $v ?? '';
}
function update_post_meta( $id, $k, $v ) { $GLOBALS['w']['meta'][ $id ][ $k ] = wp_unslash( $v ); return wp_cache_delete( $id, 'post_meta' ); }
function add_post_meta( $id, $k, $v, $unique = false ) { return ! asks( 'add' ) || $unique && asks( 'post_meta' ) && isset( $GLOBALS['w']['meta'][ $id ][ $k ] ) ? false : update_post_meta( $id, $k, $v ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['w']['meta'][ $id ][ $k ] ); return wp_cache_delete( $id, 'post_meta' ); }
function get_post( $id = 0 ) { // null too when the database does not answer.
	if ( ! isset( $GLOBALS['w']['seen']['posts'][ $id ] ) && asks( 'posts' ) && isset( $GLOBALS['w']['posts'][ $id ] ) ) { $GLOBALS['w']['seen']['posts'][ $id ] = clone $GLOBALS['w']['posts'][ $id ]; }
	return isset( $GLOBALS['w']['seen']['posts'][ $id ] ) ? clone $GLOBALS['w']['seen']['posts'][ $id ] : null;
}
function get_posts( $a ) { // the public ones, as many as asked; `s` as core matches it, whole, in the columns named.
	$GLOBALS['w']['asked'] = $a;
	$in  = fn( $p ) => array_filter( $a['search_columns'] ?? array( 'post_title', 'post_excerpt', 'post_content' ), fn( $c ) => str_contains( (string) ( $p->$c ?? '' ), $a['s'] ) );
	$hit = array_filter( $GLOBALS['w']['posts'], fn( $p ) => 'publish' === $p->post_status && in_array( $p->post_type, (array) ( $a['post_type'] ?? 'post' ), true ) && ( ! array_key_exists( 'has_password', $a ) || '' === $p->post_password ) && ( ! isset( $a['s'] ) || $in( $p ) ) && ( ! isset( $a['meta_value'] ) || $a['meta_value'] === ( $GLOBALS['w']['meta'][ $p->ID ][ $a['meta_key'] ] ?? null ) ) );
	$max = (int) ( $a['numberposts'] ?? $a['posts_per_page'] ?? 5 );
	return array_slice( 'ids' === ( $a['fields'] ?? '' ) ? array_keys( $hit ) : array_values( $hit ), 0, $max < 0 ? null : $max );
}
function has_term( $t, $tax, $id ) { return $GLOBALS['w']['seen']['terms'][ $id ] ??= asks( 'terms' ) && $GLOBALS['w']['notes']; }
function get_the_title( $p ) { return ( is_object( $p ) ? $p : get_post( $p ) )->post_title; }
function get_the_author_meta( $f, $id ) { return 'Author'; }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d, $f = 0, $depth = 512 ) { return json_encode( $d, $f, $depth ); } }
function wp_generate_uuid4() { $f = $GLOBALS['w']['making'] ?? null; $GLOBALS['w']['making'] = null; $f && $f(); return sprintf( '%08d-0000-4000-8000-000000000000', count( $GLOBALS['w']['meta'] ) + 1 ); } // `making`: another request, just before this one adds its uid.
function wp_strip_all_tags( $s ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $s ) ) ); }
function wp_is_post_autosave( $id ) { return false; }
function wp_is_post_revision( $id ) { return false; }
function wp_next_scheduled( $h, $a = array() ) { return $GLOBALS['w']['cron'][ $h . serialize( $a ) ] ?? false; }
function wp_schedule_single_event( $t, $h, $a = array() ) { $GLOBALS['w']['cron'][ $h . serialize( $a ) ] = $t; return true; }
function wp_schedule_event( $t, $r, $h, $a = array() ) { return true; }
function wp_unschedule_event( $t, $h, $a = array() ) { unset( $GLOBALS['w']['cron'][ $h . serialize( $a ) ] ); return true; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_http_validate_url( $u ) { return $u; }
function is_wp_error( $t ) { return false; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
/** What another request does while this one waits for the network, once. */
function during() { $f = $GLOBALS['w']['during']; $GLOBALS['w']['during'] = null; if ( $f ) { elsewhere( $f ); } }
function wp_remote_post( $url, $args ) {
	during();
	$m = json_decode( $args['body'], true );
	$k = $m['note_uid'] . '/v' . $m['version'];
	$GLOBALS['w']['sent'][] = 'v' . $m['version'] . ':' . preg_replace( '/\s+/', ' ', json_decode( $m['canonical'], true )['content'] );
	if ( 202 !== $GLOBALS['w']['code'] ) { return array( 'code' => $GLOBALS['w']['code'], 'body' => '{}' ); }
	if ( ( $GLOBALS['w']['ledger'][ $k ] ?? $m['canonical'] ) !== $m['canonical'] ) { return array( 'code' => 409, 'body' => '{}' ); }
	$GLOBALS['w']['ledger'][ $k ] = $m['canonical'];
	return array( 'code' => 202, 'body' => '{"ots_status":"' . $GLOBALS['w']['ots'] . '","signature":"sig","pubkey_id":"k","ledger_path":"p"}' );
}
/** The public ledger: each record it holds is confirmed; `ots_more` is what else its proof says. */
function sn_prov_integrity_ledger_base() { return 'https://ledger.example/'; }
function sn_prov_integrity_fetch_json( $url, $how ) {
	during();
	$c = $GLOBALS['w']['ledger'][ preg_replace( '#^.*/([^/]+/v\d+)\.json$#', '$1', $url ) ] ?? null;
	return array( 'json' => null === $c ? null : array( 'content_hash' => 'sha256:' . hash( 'sha256', $c ), 'ots' => array( 'status' => 'confirmed' ) + ( $GLOBALS['w']['ots_more'] ?? array() ) ) );
}
foreach ( array( 'provenance-settle', 'provenance-core', 'provenance-webhook' ) as $part ) { require_once SNT_PATH . "inc/$part.php"; }

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "  PASS: $m\n"; } else { ++$fail; echo "  FAIL: $m" . ( '' === $got ? '' : ' (got: ' . $got . ')' ) . "\n"; } }
/** Save a post as core does: the row first, then wp_after_insert_post with the row as it was. */
function save( $id, array $f ) {
	wp_cache_delete( $id, 'posts' ); // the request that saves starts by reading the post.
	$before = get_post( $id );
	$GLOBALS['w']['posts'][ $id ] = (object) ( $f + (array) ( $before ?? array( 'ID' => $id, 'post_type' => 'post', 'post_title' => 'T', 'post_content' => '', 'post_status' => 'publish', 'post_password' => '', 'post_author' => 1, 'post_date' => '2026-01-01 00:00:00', 'post_date_gmt' => '2026-01-01 00:00:00' ) ) );
	wp_cache_delete( $id, 'posts' ); clean_object_term_cache( $id, 'post' );
	do_action( 'wp_after_insert_post', $id, get_post( $id ), null !== $before, $before );
	return $id;
}
/** Another request: it starts with nothing read, and this one keeps what it had. */
function elsewhere( callable $f ) { $mine = $GLOBALS['w']['seen']; $GLOBALS['w']['seen'] = array(); $f(); $GLOBALS['w']['seen'] = $mine; }
/** Make the post's newest version older, by the time it was recorded. */
function age( $id, $seconds ) { $c = sn_prov_get_chain( $id ); $n = count( $c ) - 1; $c[ $n ]['committed_at'] = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $c[ $n ]['committed_at'] ) - $seconds ); sn_prov_put_chain( $id, $c ); }
/** Run the post's waiting dispatch, taken off the list first, as WP-Cron does. */
function event( $id ) { if ( wp_next_scheduled( 'sn_prov_dispatch_async', array( $id ) ) ) { wp_unschedule_event( 0, 'sn_prov_dispatch_async', array( $id ) ); do_action( 'sn_prov_dispatch_async', $id ); } }
/** What went to the Worker since the last call. */
function sent() { $s = implode( ' ', $GLOBALS['w']['sent'] ); $GLOBALS['w']['sent'] = array(); return $s; }
function versions( $id ) { return implode( ' ', array_map( fn( $c ) => 'v' . $c['version'] . ':' . $c['status'], sn_prov_get_chain( $id ) ) ); }
