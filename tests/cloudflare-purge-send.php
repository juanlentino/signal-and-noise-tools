<?php
/**
 * Standalone test: Cloudflare cache calls read the answer (20.9.0).
 * Run: php tests/cloudflare-purge-send.php
 *
 * @package SignalNoiseTools
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

function add_action( $h, $c = null, $p = 10, $a = 1 ) { $GLOBALS['__actions'][] = array( $h, $c, $a ); }
function add_filter( $h, $c = null, $p = 10, $a = 1 ) {}
function is_wp_error( $t ) { return false; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_remote_retrieve_body( $r ) { return (string) ( $r['body'] ?? '' ); }
function wp_remote_retrieve_response_code( $r ) { return (int) ( $r['response']['code'] ?? 0 ); }
function update_option( $k, $v, $a = null ) { $GLOBALS['__opts'][ $k ] = $v; return true; }
function get_option( $k, $d = false ) { return $GLOBALS['__opts'][ $k ] ?? $d; }
function delete_option( $k ) { unset( $GLOBALS['__opts'][ $k ] ); return true; }
$GLOBALS['__sched_ok'] = true; $GLOBALS['__pending'] = false;
function snt_purge_ledger_add( array $row ) { $GLOBALS['__ledger'][] = $row; }
function snt_purge_trigger() { return 'manual'; }
function wp_unschedule_hook( $hook ) { $GLOBALS['__unsched'][] = $hook; return 1; }
// Cron finds an event by its hook and its exact args, and so do these two.
function wp_next_scheduled( $hook, $args = array() ) {
	foreach ( $GLOBALS['__sched'] as $e ) { if ( array( $hook, $args ) === array( $e[1], $e[2] ) ) { return time() + $e[0]; } }
	return $GLOBALS['__pending'] ? time() + 30 : false;
}
function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$was = count( $GLOBALS['__sched'] );
	$GLOBALS['__sched'] = array_values( array_filter( $GLOBALS['__sched'], static fn( $e ) => array( $hook, $args ) !== array( $e[1], $e[2] ) ) );
	return $was - count( $GLOBALS['__sched'] );
}
function wp_schedule_single_event( $at, $hook, $args = array() ) { if ( ! $GLOBALS['__sched_ok'] ) { return false; } $GLOBALS['__sched'][] = array( $at - time(), $hook, $args ); return true; }
// Replies are consumed in order; the last one repeats.
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['__http'][] = array( basename( $url ), $args );
	$r = count( $GLOBALS['__replies'] ) > 1 ? array_shift( $GLOBALS['__replies'] ) : $GLOBALS['__replies'][0];
	return array( 'response' => array( 'code' => $r[0] ), 'body' => json_encode( array( 'success' => $r[1] ) ) );
}
function reset_all( array $replies ) {
	$GLOBALS['__http'] = array(); $GLOBALS['__sched'] = array(); $GLOBALS['__replies'] = $replies;
	$GLOBALS['__opts'] = array( 'sn_cf_api_token' => 'T', 'sn_cf_zone_id' => 'Z' ) + array_intersect_key( $GLOBALS['__opts'] ?? array(), array( 'sn_cf_purge_failure' => 1 ) );
}
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

require_once __DIR__ . '/../inc/cloudflare-purge.php';

echo "Group: pure rules\n";
ok( sn_cf_retryable( 0 ) && sn_cf_retryable( 429 ) && sn_cf_retryable( 502 ) && ! sn_cf_retryable( 401 ) && ! sn_cf_retryable( 400 ) && ! sn_cf_retryable( 200 ), 'a transport error, a throttle and a 5xx are retried; a 4xx and an unconfirmed 200 are not' );
ok( 'invalidate_cache' === sn_cf_edge_endpoint( 'update' ) && 'invalidate_cache' === sn_cf_edge_endpoint( 'rollover' ), 'a code update (update, rollover) marks the zone stale: invalidate, not delete (2026-10-13)' );
ok( 'purge_cache' === sn_cf_edge_endpoint( 'publish' ) && 'purge_cache' === sn_cf_edge_endpoint( 'manual' ) && 'purge_cache' === sn_cf_edge_endpoint( 'styles' ) && 'purge_cache' === sn_cf_edge_endpoint( 'probe' ) && 'purge_cache' === sn_cf_edge_endpoint( '' ), 'every content change and the probe still delete' );

echo "\nGroup: the answer is read\n";
reset_all( array( array( 200, true ) ) );
ok( true === sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/' ) ) ) && 1 === count( $GLOBALS['__http'] ) && true === $GLOBALS['__http'][0][1]['blocking'], 'a confirmed call is one blocking request' );
ok( array() === $GLOBALS['__sched'] && null === sn_cf_purge_failure(), 'and leaves nothing scheduled, nothing recorded' );
ok( true === sn_cf_purge_urls( array( 'https://x/' ) ) && true === $GLOBALS['__http'][1][1]['blocking'], 'the post-save URL purge goes through it: blocking, no fire-and-forget left' );
require_once __DIR__ . '/lib/inc-population.php';
$purge_src = snt_test_cloudflare_purge_src(); // the module and its parts files (split 2026-10-15)
ok( '' !== $purge_src && false === strpos( $purge_src, "'blocking' => false" ), 'no non-blocking Cloudflare call remains in the purge module' );

echo "\nGroup: a transient failure retries, then is recorded\n";
reset_all( array( array( 429, false ) ) );
ok( false === sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ) ) && array( array( 60, 'sn_cf_purge_retry', array( 'purge_cache', array( 'purge_everything' => true ), 1 ) ) ) === $GLOBALS['__sched'], 'a throttle queues try 2 a minute out, carrying the same call' );
ok( null === sn_cf_purge_failure(), 'a queued retry is not a failure yet' );
sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ), 1 );
sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ), 2 );
ok( array( 60, 300, 900 ) === array_column( $GLOBALS['__sched'], 0 ), 'tries 3 and 4 wait five and fifteen minutes' );
sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ), 3 );
$f = sn_cf_purge_failure();
ok( 3 === count( $GLOBALS['__sched'] ) && is_array( $f ) && 429 === $f['http'] && 4 === $f['attempts'] && 'everything' === $f['what'], 'the fourth failure schedules nothing more and records what failed' );
ok( in_array( array( 'sn_cf_purge_retry', 'sn_cf_api_send', 3 ), $GLOBALS['__actions'], true ), 'the retry hook runs the same sender with its three arguments' );

echo "\nGroup: a failure time cannot fix is recorded at once\n";
reset_all( array( array( 401, false ) ) );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'a', 'b' ) ) );
$f = sn_cf_purge_failure();
ok( array() === $GLOBALS['__sched'] && 401 === $f['http'] && 1 === $f['attempts'] && '2 urls' === $f['what'], 'a rejected token is not retried: one try, recorded' );
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ) );
ok( null === sn_cf_purge_failure(), 'the next confirmed call clears the record' );

echo "\nGroup: invalidate falls back to the purge it replaced\n";
reset_all( array( array( 400, false ), array( 200, true ) ) );
ok( true === sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) ) && array( 'invalidate_cache', 'purge_cache' ) === array_column( $GLOBALS['__http'], 0 ) && null === sn_cf_purge_failure(), 'an invalidate Cloudflare refuses becomes a purge in the same request' );
reset_all( array( array( 503, false ) ) );
sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) );
ok( array( 'invalidate_cache' ) === array_column( $GLOBALS['__http'], 0 ) && 'invalidate_cache' === $GLOBALS['__sched'][0][2][0], 'a Cloudflare 5xx on invalidate retries the invalidate, it does not purge' );

echo "\nGroup: what a caller is told, and what clears a failure (Codex on #1846)\n";
reset_all( array( array( 401, false ) ) );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'], $GLOBALS['__opts']['sn_cf_last_purge'] );
ok( false === sn_cf_purge_everything() && ! isset( $GLOBALS['__opts']['sn_cf_last_purge'] ), 'a refused zone refresh returns false and stamps no purge' );
ok( false === sn_cf_purge_urls( array( 'https://x/a' ) ), 'a refused URL purge returns false too' );
reset_all( array( array( 503, false ) ) );
ok( true === sn_cf_purge_everything() && 'queued' === sn_cf_send_last(), 'a queued retry still counts as handled' );
$GLOBALS['__sched_ok'] = false;
reset_all( array( array( 503, false ) ) );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/a' ) ) );
ok( 'failed' === sn_cf_send_last() && 503 === sn_cf_purge_failure()['http'], 'a retry WordPress could not store is recorded as a failure, not lost' );
$GLOBALS['__pending'] = true;
reset_all( array( array( 503, false ) ) );
$was = sn_cf_purge_failure();
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/b' ) ) );
ok( 'queued' === sn_cf_send_last() && array() === $GLOBALS['__sched'] && $was === sn_cf_purge_failure(), 'the same retry already waiting (WordPress refuses the duplicate) is queued, not a new failure' );
$GLOBALS['__pending'] = false;
$GLOBALS['__sched_ok'] = true;
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/other' ) ) );
ok( null !== sn_cf_purge_failure(), 'a confirmed purge of some other URL list leaves the record: that content is still stale' );
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/a' ) ) );
ok( null === sn_cf_purge_failure(), 'the same call confirmed clears it' );
$GLOBALS['__opts']['sn_cf_purge_failure'] = array( 'time' => 1, 'http' => 401, 'scope' => 'x', 'what' => '2 urls', 'attempts' => 1, 'endpoint' => 'purge_cache' );
sn_cf_purge_everything_verified();
ok( null === sn_cf_purge_failure(), 'a confirmed manual zone purge clears it: the whole zone supersedes any failure' );

$GLOBALS['__unsched'] = array();
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'purge_cache', array( 'files' => array( 'https://x/z' ) ) );
ok( array() === $GLOBALS['__unsched'], 'a narrow success leaves other waiting retries alone' );
unset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] );
sn_cf_api_send( 'purge_cache', array( 'tags' => array( 'sn-render' ) ) );
ok( array() === $GLOBALS['__unsched'] && ! isset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] ), 'a confirmed purge by tag leaves the retries of other calls alone: a tag does not cover a directly purged file or an asset' );
$GLOBALS['__opts']['sn_cf_purge_failure'] = array( 'time' => 1, 'http' => 401, 'scope' => 'pdf', 'what' => '2 urls', 'attempts' => 1, 'endpoint' => 'purge_cache' );
sn_cf_api_send( 'purge_cache', array( 'tags' => array( 'sn-render' ) ) );
ok( null !== sn_cf_purge_failure(), 'and leaves the record of a failed URL purge standing' );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
reset_all( array( array( 503, false ) ) );
sn_cf_purge_everything();
unset( $GLOBALS['__opts']['sn_cf_last_purge'] );
sn_cf_purge_everything();
ok( 'queued' === sn_cf_send_last() && ! isset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] ) && ! isset( $GLOBALS['__opts']['sn_cf_last_purge'] ), 'a queued zone refresh stamps neither last-purge time' );
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ), 1 );
ok( isset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] ) && 'all' === $GLOBALS['__opts']['sn_cf_last_purge']['kind'] && array( 'sn_cf_purge_retry' ) === $GLOBALS['__unsched'] && 'cron:sn_cf_purge_retry' === ( end( $GLOBALS['__ledger'] )['trigger'] ?? '' ) && true === end( $GLOBALS['__ledger'] )['edge'], 'the retry Cloudflare confirms stamps both, cancels narrower retries and writes its own ledger row, edge true' );
$GLOBALS['__opts']['sn_cf_purge_failure'] = array( 'time' => 1, 'http' => 401, 'scope' => 'gone', 'what' => '3 urls', 'attempts' => 1, 'endpoint' => 'purge_cache' );
$GLOBALS['__unsched'] = array();
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) );
ok( null !== sn_cf_purge_failure() && array() === $GLOBALS['__unsched'], 'a confirmed zone INVALIDATE supersedes nothing: the old copy stays at the edge, so a failed purge of removed content still stands' );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
$zone = array( 'purge_everything' => true );
unset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] );
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'invalidate_cache', $zone );
ok( ! isset( $GLOBALS['__opts']['sn_cf_last_zone_purge'] ), 'a confirmed invalidate does not stamp the zone-purge time the attention list reads as proof of a refresh' );
$GLOBALS['__opts']['sn_cf_purge_failure'] = array( 'time' => 1, 'http' => 401, 'scope' => md5( json_encode( $zone ) ), 'what' => 'everything', 'attempts' => 1, 'endpoint' => 'purge_cache' );
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'invalidate_cache', $zone );
ok( null !== sn_cf_purge_failure(), 'a failed zone PURGE is not cleared by a zone invalidate with the same body' );
sn_cf_api_send( 'purge_cache', $zone );
ok( null === sn_cf_purge_failure(), 'the purge itself clears it' );
unset( $GLOBALS['__opts']['sn_cf_last_purge'] );
reset_all( array( array( 503, false ) ) );
ok( true === sn_cf_purge_urls( array( 'https://x/q' ) ) && ! isset( $GLOBALS['__opts']['sn_cf_last_purge'] ), 'a URL purge waiting on a retry is handled but stamps no last purge' );
$GLOBALS['__opts']['sn_cf_purge_failure'] = null;
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
reset_all( array( array( 200, true ) ) );
$hundred = array();
for ( $i = 0; $i < 230; $i++ ) { $hundred[] = 'https://x/p' . $i; }
sn_cf_purge_urls( $hundred );
ok( 3 === count( $GLOBALS['__http'] ) && 100 === count( json_decode( $GLOBALS['__http'][0][1]['body'], true )['files'] ), 'URL purges go 100 to a call, the limit on every plan (was 30): 230 URLs are 3 calls' );
reset_all( array( array( 200, true ) ) );
sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) );
ok( 'invalidate_cache' === sn_cf_send_endpoint() && 'invalidate' === ( $GLOBALS['__opts']['sn_cf_last_purge']['mode'] ?? '' ), 'a confirmed invalidate says so: the endpoint it ended on, and the last purge reads mode invalidate' );
reset_all( array( array( 400, false ), array( 200, true ) ) );
sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) );
ok( 'purge_cache' === sn_cf_send_endpoint() && 'purge' === ( $GLOBALS['__opts']['sn_cf_last_purge']['mode'] ?? '' ), 'a refused invalidate that fell back to a purge says purge' );
ok( false !== strpos( (string) file_get_contents( __DIR__ . '/../inc/mcp/mcp-rw-audit.php' ), "'flush_object_cache'," ), 'the write audit keeps flush_object_cache, so a Redis flush does not read like the page-only default' );

echo "\nGroup: one address with every query string\n";
reset_all( array( array( 200, true ) ) );
ok( true === sn_cf_purge_prefix( 'https://x/uploads/a/b.png' ) && 'purge_cache' === $GLOBALS['__http'][0][0] && '{"prefixes":["x\/uploads\/a\/b.png"]}' === $GLOBALS['__http'][0][1]['body'], 'one purge_cache call carrying host and path, without the scheme' );
$sent = static fn() => array_map( static fn( $c ) => array_keys( json_decode( $c[1]['body'], true ) )[0], $GLOBALS['__http'] );
reset_all( array( array( 400, false ), array( 200, true ) ) );
ok( true === sn_cf_purge_prefix( 'https://x/uploads/a' ) && array( 'prefixes', 'purge_everything' ) === $sent() && null === sn_cf_purge_failure(), 'refused: a purge of the zone does the work, and no failure stays on record' );
reset_all( array( array( 503, false ) ) );
ok( false === sn_cf_purge_prefix( 'https://x/uploads/a' ) && array( 'prefixes' ) === $sent() && 1 === count( $GLOBALS['__sched'] ), 'a transient failure waits for its retry: the zone is left alone' );
$GLOBALS['__replies'] = array( array( 403, false ), array( 200, true ) );
sn_cf_api_send( ...$GLOBALS['__sched'][0][2] );
ok( array( 'prefixes', 'prefixes', 'purge_everything' ) === $sent() && null === sn_cf_purge_failure(), 'the retry is refused: the zone is purged then' );
reset_all( array( array( 503, false ) ) );
sn_cf_api_send( 'purge_cache', array( 'prefixes' => array( 'x/uploads/a' ) ), 3 );
ok( array() === $GLOBALS['__sched'] && '1 urls' === sn_cf_purge_failure()['what'], 'the last try fails too: the record counts the address' );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
reset_all( array( array( 400, false ), array( 503, false ) ) );
ok( false === sn_cf_purge_prefix( 'https://x/uploads/a' ) && array( 'prefixes', 'purge_everything' ) === $sent() && 1 === count( $GLOBALS['__sched'] ), 'refused, and the purge of the zone waits for its retry: not confirmed yet' );
reset_all( array( array( 401, false ) ) );
ok( false === sn_cf_purge_prefix( 'https://x/uploads/a' ) && 'everything' === sn_cf_purge_failure()['what'], 'both refused: the failure is recorded' );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );

echo "\nGroup: the theme's cache tag\n";
reset_all( array( array( 200, true ) ) );
ok( false === sn_cf_purge_tag() && array() === $GLOBALS['__http'], 'a theme that does not tag yet: no call' );
reset_all( array( array( 429, false ) ) );
$note = static fn( $id ) => array( 'tags' => array( 'sn-note-' . $id, 'sn-lists' ) );
sn_cf_api_send( 'purge_cache', $note( 5 ) );
ok( array( array( 60, 'sn_cf_purge_retry', array( 'purge_cache', $note( 5 ), 1 ) ) ) === $GLOBALS['__sched'], 'and a call by tag is tried again as it was sent' );
reset_all( array( array( 200, true ) ) );
define( 'SN_EDGE_CACHE_TAG', 'sn-render' );
$GLOBALS['__ledger'] = array();
ok( true === sn_cf_purge_tag() && 'purge_cache' === $GLOBALS['__http'][0][0] && '{"tags":["sn-render"]}' === $GLOBALS['__http'][0][1]['body'], 'one purge_cache call carrying the one tag' );
ok( 1 === count( $GLOBALS['__ledger'] ) && 'save' === $GLOBALS['__ledger'][0]['trigger'] && 'tag' === $GLOBALS['__ledger'][0]['scope'] && true === $GLOBALS['__ledger'][0]['edge'], 'a confirmed tag purge is a ledger row: it empties every tagged page (2026-10-05)' );
reset_all( array( array( 400, false ) ) );
$GLOBALS['__ledger'] = array();
ok( false === sn_cf_purge_tag() && array() === $GLOBALS['__ledger'], 'a refused tag purge records nothing: nothing was emptied' );
reset_all( array( array( 200, true ) ) );
$GLOBALS['__ledger'] = array();
sn_cf_purge_tag( 'probe' );
ok( 'probe' === ( $GLOBALS['__ledger'][0]['trigger'] ?? '' ) && 'tag' === $GLOBALS['__ledger'][0]['scope'], 'a tag purge names who asked: a probe escalation is trigger probe, scope tag' );

echo "\nGroup: the whole-HTML refresh time Attention reads (2026-10-13)\n";
reset_all( array( array( 200, true ) ) );
unset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] );
sn_cf_api_send( 'purge_cache', array( 'tags' => array( 'sn-note-5', 'sn-lists' ) ) );
ok( ! isset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] ), "a note's own tags do not stamp it: they refresh one note" );
sn_cf_purge_tag( 'probe' );
ok( isset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] ) && abs( time() - $GLOBALS['__opts']['sn_cf_last_html_refresh'] ) < 5, "a probe's confirmed sn-render tag purge stamps it" );
unset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] );
sn_cf_api_send( 'invalidate_cache', array( 'purge_everything' => true ) );
ok( isset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] ), "an update's confirmed zone invalidate stamps it" );
unset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] );
reset_all( array( array( 503, false ) ) );
sn_cf_purge_tag( 'probe' );
ok( ! isset( $GLOBALS['__opts']['sn_cf_last_html_refresh'] ), 'a tag purge still waiting on a retry does not: nothing was refreshed yet' );

echo "\nGroup: calls by tag that wait share one retry, of the whole-site tag\n";
$site  = array( 'tags' => array( 'sn-render' ) );
$retry = static fn( $body, $try, $wait ) => array( $wait, 'sn_cf_purge_retry', array( 'purge_cache', $body, $try ) );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
reset_all( array( array( 429, false ) ) );
sn_cf_api_send( 'purge_cache', $note( 1 ) );
ok( 'queued' === sn_cf_send_last() && array( $retry( $site, 1, 60 ) ) === $GLOBALS['__sched'], "a throttled purge of one note's tags is tried again as a purge of the whole-site tag" );
$ends = array();
for ( $i = 2; $i < 12; $i++ ) { sn_cf_api_send( 'purge_cache', $note( $i ) ); $ends[] = sn_cf_send_last(); }
sn_cf_purge_tag();
ok( array( 'queued' ) === array_unique( $ends ) && 'queued' === sn_cf_send_last() && 12 === count( $GLOBALS['__http'] ) && array( $retry( $site, 1, 60 ) ) === $GLOBALS['__sched'] && null === sn_cf_purge_failure(), 'eleven more in the same minutes wait for that one retry, and none is a failure' );
$GLOBALS['__sched'] = array(); // cron takes an event off before it runs it.
sn_cf_api_send( 'purge_cache', $site, 1 );
sn_cf_api_send( 'purge_cache', $note( 12 ), 1 );
ok( array( $retry( $site, 2, 300 ) ) === $GLOBALS['__sched'], 'a second refusal books the next try once, also for a retry that still carries its own tags' );
reset_all( array( array( 429, false ) ) );
$own = array( array( 'files' => array( 'https://x/a' ) ), array( 'prefixes' => array( 'x/uploads/a' ) ), array( 'purge_everything' => true ) );
foreach ( $own as $body ) { sn_cf_api_send( 'purge_cache', $body ); }
ok( array_map( static fn( $body ) => $retry( $body, 1, 60 ), $own ) === $GLOBALS['__sched'], 'a call by URL, by prefix and for the whole zone each keep a retry of their own' );
$GLOBALS['__sched_ok'] = false;
reset_all( array( array( 429, false ) ) );
sn_cf_api_send( 'purge_cache', $note( 1 ) );
$GLOBALS['__sched_ok'] = true;
ok( 'tags' === ( sn_cf_purge_failure()['what'] ?? '' ) && md5( json_encode( $note( 1 ) ) ) === sn_cf_purge_failure()['scope'], 'a retry that could not be stored: the record is of the call that was sent' );

echo "\nGroup: a confirmed purge of the whole-site tag covers every other call by tag\n";
$record = static function ( $what ) { $GLOBALS['__opts']['sn_cf_purge_failure'] = array( 'time' => 1, 'http' => 429, 'scope' => 'x', 'what' => $what, 'attempts' => 4, 'endpoint' => 'purge_cache' ); };
$others = array( $retry( $own[0], 1, 60 ), $retry( $own[1], 2, 300 ), $retry( $own[2], 3, 900 ) );
$waits  = array_merge( array( $retry( $site, 1, 60 ), $retry( $site, 2, 300 ), $retry( $site, 3, 900 ) ), $others );
$after  = static function ( $what, $endpoint, $body ) use ( $record, $waits ) {
	reset_all( array( array( 200, true ) ) );
	$GLOBALS['__unsched'] = array();
	$GLOBALS['__sched']   = $waits;
	$record( $what );
	sn_cf_api_send( $endpoint, $body );
	return array( sn_cf_purge_failure()['what'] ?? '', $GLOBALS['__sched'] );
};
ok( array( '', $others ) === $after( 'tags', 'purge_cache', $site ) && array() === $GLOBALS['__unsched'], 'it clears the record of a failed call by tag and takes away the retries of the tag, all three tries; the other retries stay' );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );
$GLOBALS['__sched'] = $waits;
sn_cf_purge_tag();
ok( $others === $GLOBALS['__sched'], 'the retries go with no failure on record too' );
foreach ( array( '2 urls', '1 urls', 'everything' ) as $what ) {
	ok( array( $what, $others ) === $after( $what, 'purge_cache', $site ), "a failure on record for $what stays, and so do the other retries: the tag does not cover a file or an asset" );
}
ok( array( 'tags', $waits ) === $after( 'tags', 'invalidate_cache', $site ), 'an invalidate of the tag clears nothing and takes nothing away' );
ok( array( 'tags', $waits ) === $after( 'tags', 'purge_cache', $note( 3 ) ), "nor does a confirmed purge of one note's tags" );
unset( $GLOBALS['__opts']['sn_cf_purge_failure'] );

echo "\nGroup: a Site Editor save purges the whole-site tag (2026-10-13)\n";
reset_all( array( array( 200, true ) ) );
$GLOBALS['__ledger'] = array();
$nav = (object) array( 'post_type' => 'wp_navigation', 'post_status' => 'publish' );
ok( in_array( array( 'save_post_wp_navigation', 'sn_cf_purge_on_site_editor_save', 2 ), $GLOBALS['__actions'], true ) && in_array( array( 'save_post_wp_template', 'sn_cf_purge_on_site_editor_save', 2 ), $GLOBALS['__actions'], true ) && in_array( array( 'save_post_wp_template_part', 'sn_cf_purge_on_site_editor_save', 2 ), $GLOBALS['__actions'], true ), 'menus, templates and template parts are hooked' );
ok( true === sn_cf_purge_on_site_editor_save( 5, $nav ) && '{"tags":["sn-render"]}' === $GLOBALS['__http'][0][1]['body'] && 'site-editor' === $GLOBALS['__ledger'][0]['trigger'], 'a published menu save purges the sn-render tag, ledger trigger site-editor' );
ok( false === sn_cf_purge_on_site_editor_save( 6, (object) array( 'post_type' => 'wp_template', 'post_status' => 'publish' ) ) && 1 === count( $GLOBALS['__http'] ), 'once per request: a second entity changed in the same request sends no second purge (each Site Editor save is its own REST request, so each of those purges)' );
unset( $GLOBALS['sn_cf_site_editor_purged'] );
ok( false === sn_cf_purge_on_site_editor_save( 7, (object) array( 'post_type' => 'wp_template_part', 'post_status' => 'auto-draft' ) ) && false === sn_cf_purge_on_site_editor_save( 8, (object) array( 'post_type' => 'post', 'post_status' => 'publish' ) ) && 1 === count( $GLOBALS['__http'] ), 'an unpublished part or another post type purges nothing here' );
unset( $GLOBALS['sn_cf_site_editor_purged'] );
$tp = (object) array( 'ID' => 9, 'post_type' => 'wp_template_part', 'post_status' => 'trash' );
ok( true === sn_cf_purge_on_site_editor_unpublish( 'trash', 'publish', $tp ) && 2 === count( $GLOBALS['__http'] ) && 'site-editor' === end( $GLOBALS['__ledger'] )['trigger'], 'trashing a published template part purges the tag' );
unset( $GLOBALS['sn_cf_site_editor_purged'] );
ok( false === sn_cf_purge_on_site_editor_unpublish( 'trash', 'draft', $tp ) && false === sn_cf_purge_on_site_editor_unpublish( 'publish', 'publish', (object) array( 'ID' => 9, 'post_type' => 'wp_template_part', 'post_status' => 'publish' ) ) && 2 === count( $GLOBALS['__http'] ), 'a draft trashed, or a publish-to-publish transition (the save hook has it), purges nothing here' );
ok( true === sn_cf_purge_on_site_editor_delete( 10, (object) array( 'ID' => 10, 'post_type' => 'wp_template', 'post_status' => 'publish' ) ) && 3 === count( $GLOBALS['__http'] ), 'deleting a published template ("Clear customizations") purges the tag' );
unset( $GLOBALS['sn_cf_site_editor_purged'] );
ok( in_array( array( 'save_post_wp_block', 'sn_cf_purge_on_site_editor_save', 2 ), $GLOBALS['__actions'], true ) && true === sn_cf_purge_on_site_editor_save( 11, (object) array( 'post_type' => 'wp_block', 'post_status' => 'publish' ) ) && 4 === count( $GLOBALS['__http'] ), 'a synced pattern save purges the tag: its text is in every page that uses it' );
unset( $GLOBALS['sn_cf_site_editor_purged'] );
echo "\nGroup: a call that covers every page moves the date pages send, first\n";
if ( true ) { // declared here, not hoisted: the cases above run without it.
	function sn_seo_record_render_change() { $GLOBALS['__moved'][] = count( $GLOBALS['__http'] ); }
}
$moved = static function ( $answers, $send ) { reset_all( $answers ); $GLOBALS['__moved'] = array(); $send(); return $GLOBALS['__moved']; };
ok( array( 0 ) === $moved( array( array( 200, true ) ), static fn() => sn_cf_purge_tag( 'schedule' ) ), 'the site tag: once, before the call is sent' );
ok( array( 0 ) === $moved( array( array( 503, false ) ), static fn() => sn_cf_purge_tag() ), 'and when Cloudflare cannot take the call yet' );
ok( array( 0 ) === $moved( array( array( 200, true ) ), static fn() => sn_cf_purge_everything() ), 'the whole zone: the same' );
ok( array() === $moved( array( array( 200, true ) ), static fn() => sn_cf_api_send( 'purge_cache', array( 'tags' => array( 'sn-render' ) ), 1 ) ), 'a retry of that call: not again' );
$GLOBALS['sn_cf_send_keeps_date'] = true;
ok( array() === $moved( array( array( 403, false ) ), static fn() => sn_cf_purge_tag( 'schedule' ) ) && 1 === count( $GLOBALS['__http'] ), 'a boundary tried again: the call is sent, the date stays' );
unset( $GLOBALS['sn_cf_send_keeps_date'] );
ok( array() === $moved( array( array( 200, true ), array( 200, true ) ), static function () { sn_cf_purge_urls( array( 'https://x.test/a/' ) ); sn_cf_api_send( 'purge_cache', array( 'tags' => array( 'sn-note-7', 'sn-lists' ) ) ); } ), 'a URL list, or one note\'s tags: no other page changed, so no date moves' );
ok( in_array( array( 'transition_post_status', 'sn_cf_purge_on_site_editor_unpublish', 3 ), $GLOBALS['__actions'], true ) && in_array( array( 'before_delete_post', 'sn_cf_purge_on_site_editor_delete', 2 ), $GLOBALS['__actions'], true ), 'the unpublish and delete hooks are registered' );
ok( 2 === substr_count( $purge_src, "sn_cf_purge_tag();" ) && 1 === substr_count( $purge_src, "\t\tsn_cf_purge_tag();\n\t\tsn_cf_purge_urls( \$urls );\n\t\treturn;" ) && false !== strpos( $purge_src, 'if ( sn_cf_tagged() ) {' ), 'the save handler purges the tag in one place, ahead of the older-theme path' );

echo "\nGroup: a code update deletes the edge-cached feeds (2026-10-17)\n";
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://example.com' . $p; } }
if ( ! function_exists( 'sn_edge_cache_feed_paths' ) ) { function sn_edge_cache_feed_paths() { return array( '/feed/', '/notes/feed/' ); } }
reset_all( array( array( 200, true ) ) );
$GLOBALS['snt_purge_current'] = array( 'trigger' => 'update' );
sn_cf_purge_everything();
$calls = $GLOBALS['__http'];
$files = json_decode( $calls[1][1]['body'] ?? '{}', true )['files'] ?? array();
ok( array( 'invalidate_cache', 'purge_cache' ) === array_column( $calls, 0 ) && in_array( 'https://example.com/feed/', $files, true ) && in_array( 'https://example.com/notes/feed/', $files, true ), 'an update invalidates the zone, then deletes the edge-cached feeds' );
ok( 'invalidate_cache' === ( $GLOBALS['snt_purge_edge_call'] ?? '' ) && 'invalidate_cache' === sn_cf_send_endpoint(), 'the ledger still reads the update as a mark-stale, not a delete' );
reset_all( array( array( 503, false ), array( 200, true ) ) );
$GLOBALS['snt_purge_current'] = array( 'trigger' => 'update' );
ok( true === sn_cf_purge_everything() && 'queued' === sn_cf_send_last(), 'a queued zone call stays queued (handled), whatever the feed call answered' );
reset_all( array( array( 200, true ) ) );
$GLOBALS['snt_purge_current'] = array( 'trigger' => 'manual' );
sn_cf_purge_everything();
ok( array( 'purge_cache' ) === array_column( $GLOBALS['__http'], 0 ), 'a manual purge already deletes everything: one call, no extra feed purge' );
unset( $GLOBALS['snt_purge_current'] );

echo "\nGroup: not configured\n";
$GLOBALS['__opts'] = array(); $GLOBALS['__http'] = array();
ok( false === sn_cf_api_send( 'purge_cache', array( 'purge_everything' => true ) ) && array() === $GLOBALS['__http'], 'no token, no call, no record' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
