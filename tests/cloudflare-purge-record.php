<?php
/**
 * A public record that changed after the save (a signature, a Bitcoin
 * confirmation, a DOI) refreshes the one page that shows it: its
 * Last-Modified moves, and its copies at the edge are purged. A note goes by
 * its own cache tag, a signed page by address. No save happened, so no
 * post-save probe is booked and the ledger names the record.
 *
 * Run: php tests/cloudflare-purge-record.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SN_EDGE_CACHE_TAG', 'sn-render' ); define( 'SN_EDGE_CACHE_LIST_TAG', 'sn-lists' );
function sn_edge_cache_note_tag( $id ) { return 'sn-note-' . (int) $id; }
function add_action() { return true; } function add_filter() { return true; } function apply_filters( $t, $v ) { return $v; }
class WP_Error {} class WP_Post {}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_json_encode( $d ) { return json_encode( $d ); } function wp_slash( $v ) { return $v; }
function get_permalink( $p ) { return 'https://example.test/' . $p->post_name . '/'; } function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function sn_note_es_for( $id ) { return 0; } function sn_note_es_original( $id ) { return 0; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_modified_time( $f, $gmt, $p ) { return 1000; }
function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; $GLOBALS['order'][] = 'stamp'; return true; }
function snt_purge_ledger_add( array $row ) { $GLOBALS['ledger'][] = $row; }
function wp_next_scheduled() { return false; } function wp_schedule_single_event( $at, $hook ) { $GLOBALS['sched'][] = $hook; return true; }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['order'][] = 'purge'; $GLOBALS['http'][] = json_decode( (string) $args['body'], true ); return array( 'code' => $GLOBALS['code'], 'body' => json_encode( array( 'success' => 200 === $GLOBALS['code'] ) ) ); }
function wp_remote_retrieve_body( $r ) { return $r['body']; } function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; } function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; } function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
require_once __DIR__ . '/../inc/cloudflare-purge-verify.php';
require_once __DIR__ . '/../inc/cloudflare-purge.php';
require_once __DIR__ . '/../inc/seo-delivery-parts.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? ++$pass : ++$fail; echo ( $c ? 'PASS' : 'FAIL' ) . ": $m\n"; }
if ( ! function_exists( 'sn_cf_refresh_record' ) ) { function sn_cf_refresh_record() {} } // the red run prints FAIL lines.
$go = static function ( $id, $trigger, $purge = true, $code = 200, $configured = true ) {
	$GLOBALS['posts'] = array( 7 => (object) array( 'ID' => 7, 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'a-note' ), 11 => (object) array( 'ID' => 11, 'post_type' => 'sn_note_es', 'post_status' => 'publish', 'post_name' => 'una-nota' ), 8 => (object) array( 'ID' => 8, 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'about' ), 9 => (object) array( 'ID' => 9, 'post_type' => 'post', 'post_status' => 'draft', 'post_name' => 'draft' ) );
	$GLOBALS['meta']  = array(); $GLOBALS['ledger'] = array(); $GLOBALS['http'] = array(); $GLOBALS['sched'] = array(); $GLOBALS['order'] = array(); $GLOBALS['code'] = $code;
	$GLOBALS['opts']  = $configured ? array( SN_CF_TOKEN_OPT => 'T', SN_CF_ZONE_OPT => 'Z' ) : array();
	sn_cf_refresh_record( $id, $trigger, $purge );
};

$go( 7, 'provenance' );
ok( sn_seo_singular_last_modified_gmt( get_post( 7 ) ) >= time() - 2, 'the date the page sends as Last-Modified moves, so a stored copy is fetched again and not renewed' );
ok( 'stamp' === ( $GLOBALS['order'][0] ?? '' ) && 'purge' === ( $GLOBALS['order'][1] ?? '' ), 'the date moves before the purge: a page stored in between carries it' );
ok( array( 'tags' => array( 'sn-note-7' ) ) === ( $GLOBALS['http'][0] ?? null ), "a note purges its own tag, not the lists' and not the whole site's" );
ok( array( 'files' => array( 'https://example.test/a-note/?output_format=markdown' ) ) === ( $GLOBALS['http'][1] ?? null ), 'and its Markdown copy' );
$row = $GLOBALS['ledger'][0] ?? array();
ok( 1 === count( $GLOBALS['ledger'] ) && 'provenance' === $row['trigger'] && 'note' === $row['scope'] && true === $row['edge'], 'one ledger row names what asked' );
ok( array() === $GLOBALS['sched'], 'no post-save probe: nothing was saved' );
$go( 11, 'surfaces' );
ok( array( array( 'tags' => array( 'sn-note-11' ) ), array( 'files' => array( 'https://example.test/una-nota/?output_format=markdown' ) ) ) === $GLOBALS['http'], 'a Spanish note goes by its own tag too, which reaches every address it is stored at' );
$go( 8, 'zenodo' );
ok( array( array( 'files' => array( 'https://example.test/about/' ) ), array( 'files' => array( 'https://example.test/about/?output_format=markdown' ) ) ) === $GLOBALS['http'], 'a signed page has no tag of its own: it goes by address' );
ok( 'zenodo' === ( $GLOBALS['ledger'][0]['trigger'] ?? '' ) && 'note' === $GLOBALS['ledger'][0]['scope'], 'with its own row, one page only' );
$go( 7, 'provenance', false );
ok( isset( $GLOBALS['meta'][7]['_sn_head_touched'] ) && array() === $GLOBALS['http'] && array() === $GLOBALS['ledger'], 'a step in the count moves the date only' );
$go( 7, 'provenance', true, 503 );
ok( false === ( $GLOBALS['ledger'][0]['edge'] ?? null ) && array() !== $GLOBALS['sched'], 'Cloudflare did not answer: a retry waits, and the row does not say cleared' );
$go( 7, 'provenance', true, 400 );
ok( array() === $GLOBALS['ledger'] && is_array( sn_cf_purge_failure() ), 'Cloudflare refused: no row, the failure is recorded' );
$go( 9, 'provenance' );
ok( array() === $GLOBALS['http'], 'a draft was never at the edge' );
$go( 7, 'provenance', true, 200, false );
ok( isset( $GLOBALS['meta'][7]['_sn_head_touched'] ) && array() === $GLOBALS['ledger'], 'without Cloudflare set up only the date moves' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
