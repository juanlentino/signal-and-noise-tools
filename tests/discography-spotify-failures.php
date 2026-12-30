<?php
/**
 * The daily discography sync when Spotify does not answer for some releases
 * (inc/discography-sync.php with the real inc/spotify-api.php and store).
 *
 * Only the HTTP functions and the Muso reader are stubbed. Each release has its
 * own track id, and the stub answers by that id.
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}
define( 'ABSPATH', '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'SN_DISCOGRAPHY_SYNC_TEST', true );

class WP_Error {
	public function __construct( private $code = '', private $message = '' ) {}
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function get_option( $n, $d = false ) { return $GLOBALS['options'][ $n ] ?? $d; }
function update_option( $n, $v, $a = null ) { $GLOBALS['options'][ $n ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_url_raw( $u ) { return trim( (string) $u ); }
function sanitize_title( $s ) { return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function answer( $code, $body ) { return array( 'response' => array( 'code' => $code ), 'body' => $body ); }
function wp_remote_post( $url, $args = array() ) { return $GLOBALS['token']; }
function wp_remote_get( $url, $args = array() ) {
	$id = basename( $url );
	return $GLOBALS['spotify'][ $id ] ?? answer( 200, json_encode( array( 'id' => $id, 'album' => array( 'id' => "album-$id", 'album_type' => 'single', 'release_date' => '2020-02-02', 'images' => array( array( 'url' => "https://img.example/$id" ) ) ) ) ) );
}
function snt_cron_report_failure( $reason ) { $GLOBALS['__reported'][] = (string) $reason; } // inc/cron-report-failure.php, pinned in tests/cron-history.php.
function sn_muso_fetch_credits() { return $GLOBALS['muso']; }
function sn_muso_albums_from_credits( $items ) { return $items; }

require __DIR__ . '/../inc/spotify-api.php';
require __DIR__ . '/../inc/discography-store.php';
require __DIR__ . '/../inc/discography-sync.php';

$pass = 0;
$fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	$c ? $pass++ : $fail++;
	echo ( $c ? 'PASS' : 'FAIL' ) . ": $m\n";
}
/** One release as Muso gives it: no artwork, type, year or date of its own. */
function release( $id, $over = array() ) {
	return $over + array( 'id' => $id, 'title' => "Title $id", 'artist' => 'A', 'roles' => array( 'Producer' ), 'spotify_track_id' => $id );
}
/** Run one sync and return the stored entries by id. */
function sync() {
	$GLOBALS['result'] = sn_discography_run_sync();
	return array_column( sn_discography_get()['entries'], null, 'id' );
}
/** Start over with one good sync behind us. */
function good_day() {
	$GLOBALS['options']    = array( SN_SPOTIFY_ID_OPT => 'id', SN_SPOTIFY_SECRET_OPT => 'secret' );
	$GLOBALS['transients'] = array();
	$GLOBALS['spotify']    = array();
	$GLOBALS['token']      = answer( 200, '{"access_token":"t","expires_in":3600}' );
	$GLOBALS['muso']       = array_map( 'release', array( 'r1', 'r2', 'r3' ) );
	return sync();
}

$before = good_day();
ok( 'album-r1' === $before['r1']['spotify_id'] && '' === sn_discography_get()['last_error'], 'a good day stores the Spotify album and no error' );
ok( empty( $GLOBALS['__reported'] ), 'and its job reports no failure' );

$failures = array(
	'401'                 => answer( 401, '{"error":{"status":401}}' ),
	'403'                 => answer( 403, '' ),
	'429'                 => answer( 429, 'Too many requests' ),
	'500'                 => answer( 500, '<html>' ),
	'a time-out'          => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
	'200 with no body'    => answer( 200, '' ),
	'200, not a track'    => answer( 200, '{"error":{"status":503}}' ),
);
foreach ( $failures as $name => $failure ) {
	good_day();
	$GLOBALS['spotify'] = array( 'r1' => $failure, 'r3' => answer( 404, '{"error":{"status":404}}' ) );
	$GLOBALS['__reported'] = array();
	$GLOBALS['muso'][0] = release( 'r1', array( 'title' => 'New title' ) );
	$after              = sync();
	$error              = sn_discography_get()['last_error'];
	ok( array( 'title' => 'New title' ) + $before['r1'] == $after['r1'], "$name: the release keeps its Spotify link, artwork, type, year and date, and takes the new Muso title" );
	ok( $before['r2'] === $after['r2'], "$name: a release Spotify did answer for is unchanged" );
	ok( '' === $after['r3']['spotify_id'] && '' === $after['r3']['image'], "$name: a release Spotify says it does not have is cleared" );
	ok( str_contains( $error, 'Spotify failed for 1 of 3 releases' ) && str_contains( $error, is_wp_error( $failure ) ? 'timed out' : 'HTTP ' . $failure['response']['code'] ), "$name: the stored error names Spotify, the count and the answer ($error)" );
	ok( true === $GLOBALS['result'], "$name: the sync itself counts as done, the Muso credits are new" );
	ok( array( 'the discography sync: ' . $error ) === $GLOBALS['__reported'], "$name: the job is stored as failed, with the reason" );
}

good_day();
$GLOBALS['spotify'] = array( 'r2' => answer( 404, '' ) );
ok( '' === sync()['r2']['spotify_id'] && '' === sn_discography_get()['last_error'], 'a 404 alone is an answer, not an error' );
$GLOBALS['spotify'] = array( 'r2' => answer( 200, '{"id":"r2","album":{"id":null}}' ) );
ok( '' === sync()['r2']['spotify_id'] && '' === sn_discography_get()['last_error'], 'a track without an album is an answer too' );

foreach ( array( '400' => answer( 400, '{"error":"invalid_client"}' ), '200' => answer( 200, '{}' ) ) as $code => $reply ) {
	good_day();
	delete_transient( SN_SPOTIFY_TOKEN_KEY );
	$GLOBALS['token'] = $reply;
	$after            = sync();
	ok( array_column( $before, 'spotify_id' ) === array_column( $after, 'spotify_id' ), "no token (HTTP $code): every release keeps its Spotify link" );
	ok( str_contains( sn_discography_get()['last_error'], 'Spotify failed for 3 of 3 releases' ) && str_contains( sn_discography_get()['last_error'], "HTTP $code" ), "no token (HTTP $code): the stored error says so" );
}

good_day();
$GLOBALS['spotify'] = array( 'r4' => answer( 429, '' ), 'r2' => answer( 404, '' ) );
$GLOBALS['muso'][]  = release( 'r4' );
sync();
$GLOBALS['spotify']['r2'] = answer( 429, '' );
$GLOBALS['muso'][1]       = release( 'r2', array( 'year' => 0, 'image' => '' ) );
$after                    = sync();
ok( '' === $after['r4']['spotify_id'] && '' === $after['r2']['spotify_id'], 'a release with no earlier Spotify data gets none from a failure' );

foreach ( array(
	'the Web API shape'   => array( '{"error":{"status":403,"message":"Reason <b>one</b>."}}', 'returned HTTP 403: Reason one.' ),
	'a plain sentence'    => array( 'Reason two.', 'returned HTTP 403: Reason two.' ),
	'a web page'          => array( '<html><title>No</title></html>', 'returned HTTP 403' ),
	'JSON with no reason' => array( '{"error":{"status":403}}', 'returned HTTP 403' ),
	'a long answer'       => array( str_repeat( 'é', 500 ), 'returned HTTP 403: ' . str_repeat( 'é', SN_SPOTIFY_REASON_MAX ) ),
) as $name => list( $body, $end ) ) {
	good_day();
	$GLOBALS['spotify'] = array( 'r1' => answer( 403, $body ) );
	sync();
	ok( str_ends_with( sn_discography_get()['last_error'], $end ), "Spotify's own reason, $name" );
}
good_day();
delete_transient( SN_SPOTIFY_TOKEN_KEY );
$GLOBALS['token'] = answer( 400, '{"error":"invalid_client","error_description":"Invalid client"}' );
sync();
ok( str_ends_with( sn_discography_get()['last_error'], 'Spotify sign-in returned HTTP 400: Invalid client' ), "Spotify's own reason, the sign-in shape" );

good_day();
$GLOBALS['spotify'] = array( 'r1' => answer( 429, '' ) );
sync();
$GLOBALS['spotify'] = array();
sync();
ok( '' === sn_discography_get()['last_error'], 'the error goes away with the next good sync' );

good_day();
unset( $GLOBALS['options'][ SN_SPOTIFY_ID_OPT ] );
ok( '' === sync()['r1']['spotify_id'] && '' === sn_discography_get()['last_error'], 'Spotify not set up: Muso data only, and no error' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
