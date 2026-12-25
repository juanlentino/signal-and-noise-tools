<?php
/**
 * Tests: semantic embeddings (item 8, inc/ml-embeddings.php).
 *
 * Run: php tests/ml-embeddings.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function close_to( $a, $b, $e = 0.0001 ) { return abs( (float) $a - (float) $b ) < $e; }

function __( $s, $d = null ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function sn_setting( $p, $d = null ) { return $GLOBALS['__set'][ $p ] ?? $d; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function get_the_title( $p ) { return $GLOBALS['__posts'][ $p ]['title'] ?? ''; }
function get_post_field( $f, $p ) { return $GLOBALS['__posts'][ $p ][ 'post_password' === $f ? 'password' : 'content' ] ?? ''; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['__meta'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['__meta'][ $id ][ $k ] = $v; return true; }
class WP_Error {
	private $c; private $m;
	public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	public function get_error_code() { return $this->c; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
$GLOBALS['__http'] = null;
function wp_remote_post( $url, $args ) { $GLOBALS['__last_url'] = $url; $GLOBALS['__last_args'] = $args; return $GLOBALS['__http']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }

require __DIR__ . '/lib/wp-core-blocks.php'; // core's own WP_Block_Processor, for a Scheduled block.
function current_time( $type, $gmt = 0 ) { return strtotime( '2026-06-01 12:00:00 UTC' ); }
require __DIR__ . '/../inc/ml-embeddings.php';

echo "Group: cosine is real arithmetic, not an assumption about unit vectors\n";
ok( close_to( snt_ml_vec_cosine( array( 1, 0 ), array( 1, 0 ) ), 1.0 ), 'identical vectors -> 1' );
ok( close_to( snt_ml_vec_cosine( array( 1, 0 ), array( 0, 1 ) ), 0.0 ), 'orthogonal -> 0' );
ok( close_to( snt_ml_vec_cosine( array( 1, 0 ), array( -1, 0 ) ), -1.0 ), 'opposite -> -1' );
// A NON-unit pair: if the denominator were skipped (assuming normalised bge
// output), this would return 10, not 1 — silently inflating every score.
ok( close_to( snt_ml_vec_cosine( array( 3, 4 ), array( 6, 8 ) ), 1.0 ), 'parallel NON-unit vectors -> 1, so the magnitude denominator is really applied' );
ok( 0.0 === snt_ml_vec_cosine( array( 0, 0 ), array( 1, 1 ) ), 'zero magnitude -> 0, never a division by zero' );
ok( 0.0 === snt_ml_vec_cosine( array( 1, 2, 3 ), array( 1, 2 ) ), 'mismatched dimensions -> 0, never a partial compare' );
ok( 0.0 === snt_ml_vec_cosine( array(), array() ), 'empty -> 0' );

echo "\nGroup: the API client REFUSES rather than mispairs\n";
$GLOBALS['__set']['ml.embeddings_token'] = '';
ok( is_wp_error( snt_ml_embed( array( 'x' ) ) ), 'unconfigured -> WP_Error, never a silent empty result' );

$GLOBALS['__set']['ml.embeddings_token'] = 'tok';
define( 'SN_CF_ACCOUNT_ID', 'acct123' );

// THE ONE THAT MATTERS: a count mismatch would shift every vector onto the
// wrong note, and every downstream score would still look plausible.
$GLOBALS['__http'] = array( 'code' => 200, 'body' => json_encode( array( 'result' => array( 'data' => array( array( 0.1, 0.2 ) ) ) ) ) );
$r = snt_ml_embed( array( 'a', 'b' ) );
ok( is_wp_error( $r ) && 'snt_ml_embed_shape' === $r->get_error_code(), '1 vector for 2 texts -> refuses to pair them' );
ok( false !== strpos( $r->get_error_message(), 'refusing' ), 'and says so plainly' );

$GLOBALS['__http'] = array( 'code' => 200, 'body' => json_encode( array( 'result' => array( 'data' => array( array( 0.1, 0.2 ), array( 0.3, 0.4 ) ) ) ) ) );
$r = snt_ml_embed( array( 'a', 'b' ) );
ok( is_array( $r ) && 2 === count( $r ), 'matching counts -> vectors returned' );
ok( close_to( $r[1][0], 0.3 ), 'in INPUT ORDER — the pairing the API promises' );

$GLOBALS['__http'] = array( 'code' => 403, 'body' => json_encode( array( 'errors' => array( array( 'message' => 'no AI permission' ) ) ) ) );
$r = snt_ml_embed( array( 'a' ) );
ok( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'no AI permission' ), "an API error carries Cloudflare's own message" );

$GLOBALS['__http'] = array( 'code' => 200, 'body' => json_encode( array( 'result' => array( 'data' => array( array( 1, 0 ) ) ) ) ) );
ok( array() === snt_ml_embed( array( '', '   ' ) ), 'all-empty input -> empty result without calling out' );

echo "\nGroup: the cache keys on CONTENT and MODEL\n";
$GLOBALS['__posts'][7] = array( 'title' => 'T', 'content' => 'body text' );
$GLOBALS['__http'] = array( 'code' => 200, 'body' => json_encode( array( 'result' => array( 'data' => array( array( 0.5, 0.5 ) ) ) ) ) );
$v1 = snt_ml_embedding_for_post( 7, 'hash-a' );
ok( is_array( $v1 ), 'first call embeds' );
$GLOBALS['__http'] = array( 'code' => 500, 'body' => '' ); // any live call now fails
$v2 = snt_ml_embedding_for_post( 7, 'hash-a' );
ok( $v1 === $v2, 'same content hash -> served from cache (the 500 proves no call was made)' );
$v3 = snt_ml_embedding_for_post( 7, 'hash-b' );
ok( is_wp_error( $v3 ), 'a CHANGED content hash re-embeds — an edited note must not keep a stale vector' );

$later = '<!-- wp:signal-noise/scheduled {"from":"2099-01-01 00:00:00"} --><p>Not yet.</p><!-- /wp:signal-noise/scheduled -->';
$GLOBALS['__posts'] = array( 8 => array( 'title' => 'T', 'content' => '<p>On the page.</p>' . $later ) );
ok( "T\n\nOn the page." === snt_ml_embed_text_for_post( 8 ), 'a note is embedded from the text its page shows now' );
$GLOBALS['__http'] = array( 'code' => 200, 'body' => json_encode( array( 'result' => array( 'data' => array( array( 0.5, 0.5 ) ) ) ) ) );
snt_ml_embedding_for_post( 8, md5( '<p>On the page.</p>' ) );
ok( SNT_ML_EMBED_MODEL . ':' . md5( '<p>On the page.</p>' ) === get_post_meta( 8, SNT_ML_EMBED_STAMP_META, true ), 'and stamped with the hash it was made for, so another text makes the vector again' );

$GLOBALS['__posts'][9] = array( 'title' => 'T', 'content' => 'body text', 'password' => 'pw' );
$GLOBALS['__last_args'] = null;
ok( '' === snt_ml_embed_text_for_post( 9 ) && null === snt_ml_embedding_for_post( 9, 'hash-a' ) && null === $GLOBALS['__last_args'], 'a note with a password has no text to embed: nothing is sent' );
unset( $GLOBALS['__posts'][9] );

echo "\nGroup: SHADOW MODE IS OVER — these pins are inverted on purpose\n";
// Until v11.26.0 these asserted the opposite: that the artifact build called
// NEITHER embedding function, and that the page still claimed "No neural
// network". Both were true and both had to stop being true in the same
// release, because the page describes the method and the method changed.
$kernel = (string) file_get_contents( __DIR__ . '/../inc/ml-artifacts.php' );
ok( false !== strpos( $kernel, 'snt_ml_embedding_for_post' ), 'the artifact build now DOES embed' );
ok( false !== strpos( $kernel, 'snt_ml_vec_cosine' ), 'and ranks on embedding cosine' );
$page = (string) file_get_contents( __DIR__ . '/../inc/ml-maturity-page.php' );
ok( false === strpos( $page, 'No neural network' ), 'and the page no longer claims otherwise — the method and its description moved together' );
ok( false !== strpos( $page, 'hosted embedding model' ), 'it names the dependency instead' );

echo "\nGroup: centering removes the shared mass\n";
// A corpus that is one argument restated shares a large common component.
// Three vectors that all lean the same way plus one that does not:
$corpus = array( 1 => array( 1.0, 0.1 ), 2 => array( 1.0, 0.2 ), 3 => array( 1.0, -0.3 ) );
$c = snt_ml_vec_centroid( $corpus );
ok( close_to( $c[0], 1.0 ), 'centroid averages the shared direction' );
ok( close_to( $c[1], 0.0 ), 'and the differing one' );
$centred = snt_ml_vec_center_all( $corpus );
ok( close_to( $centred[1][0], 0.0 ), 'centering removes the shared component entirely' );
// THE POINT: before centering these three are near-identical (all dominated by
// the shared axis); after, only what distinguishes them remains.
$raw_sim = snt_ml_vec_cosine( $corpus[1], $corpus[3] );
$ctr_sim = snt_ml_vec_cosine( $centred[1], $centred[3] );
ok( $raw_sim > 0.9, 'raw cosine calls two notes on the same subject nearly identical (' . round( $raw_sim, 3 ) . ')' );
ok( $ctr_sim < $raw_sim, 'centred cosine separates them — the shared subject no longer dominates' );
ok( array() === snt_ml_vec_centroid( array() ), 'empty corpus -> empty centroid, never a divide by zero' );
$mixed = snt_ml_vec_center_all( array( 1 => array( 1, 2 ), 2 => array( 1, 2, 3 ) ) );
ok( array( 1, 2, 3 ) === $mixed[2], 'a foreign-dimension vector is left UNTOUCHED rather than corrupted' );

echo "\nGroup: the token has a CONTROL, not just a leaf\n";
// v11.22.0 shipped the setting with no way to set it — the v10.84.0 failure
// repeated. These assertions exist so it cannot ship that way again.
$form    = (string) file_get_contents( __DIR__ . '/../inc/admin-forms/ai-settings.php' );
// Reads the admin-post LAYER, not one file: the handlers live in
// inc/admin-post-actions/*.php behind a thin loader (v12.21.2), so scanning
// the loader alone would find nothing.
$handler = (string) implode( '', array_map( 'file_get_contents', array_merge(
	array( __DIR__ . '/../inc/admin-post-actions.php' ),
	glob( __DIR__ . '/../inc/admin-post-actions/*.php' ) ?: array()
) ) );
// 15.3.1: the token is a keyring row; the form reads it, the handler no longer writes it.
$keyring = (string) file_get_contents( __DIR__ . '/../inc/keyring.php' );
ok( false === strpos( $form, 'name="sn_ml_embeddings_token"' ) && false !== strpos( $form, 'Settings › Accounts and connections' ) && false !== strpos( $form, 'snt_ml_embed_token()' ), 'the AI settings form carries no token field: it reads the token and points to the keyring' );
ok( false === strpos( $handler, "sn_setting_update( 'ml.embeddings_token'" ), 'the save handler no longer writes the token' );
ok( false !== strpos( $keyring, "'setting' => 'ml.embeddings_token'" ) && false !== strpos( $keyring, "Workers AI › Read" ) && false !== strpos( $keyring, "'probe' => 'cloudflare_token'" ), 'the keyring row keeps the setting as its home, names the exact permission (Account › Workers AI › Read) and verifies with its own bytes' );

echo "\n$pass passed, $fail failed\n";
exit( $fail === 0 ? 0 : 1 );
