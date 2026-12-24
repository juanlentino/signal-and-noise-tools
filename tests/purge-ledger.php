<?php
/**
 * Guard: the purge ledger and the rules that keep purges rare (20.7.0).
 *
 * A row per purge, capped; Breeze's own update purge is unhooked if Breeze
 * is ever active again; the rollover skips after an update purge.
 *
 * Run: php tests/purge-ledger.php
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['opt'] = array(); $GLOBALS['doing'] = array(); $GLOBALS['cron'] = false; $GLOBALS['sched'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function maybe_unserialize( $v ) { return $v; }
function wp_cache_get( $k, $group = '' ) { return false; }
function add_action() {}
function add_filter() {}
function doing_action( $h ) { return in_array( $h, $GLOBALS['doing'], true ); }
function wp_doing_cron() { return $GLOBALS['cron']; }
function current_action() { return end( $GLOBALS['doing'] ) ?: ''; }
function wp_next_scheduled( $h ) { return $GLOBALS['sched'][ $h ] ?? false; }
function remove_action( $hook, $fn, $prio ) {
	global $wp_filter;
	foreach ( $wp_filter[ $hook ]->callbacks[ $prio ] as $k => $cb ) {
		if ( $cb['function'] === $fn ) { unset( $wp_filter[ $hook ]->callbacks[ $prio ][ $k ] ); return true; }
	}
	return false;
}

define( 'DB_NAME', 'site' );
/** The database's named lock: '1' when it is given, '0' when another request kept it, null without an answer. */
class wpdb {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $last_result = array();
	public $answer = '1';
	public $reads  = true;
	public $asked  = array();
	public function prepare( $sql, ...$args ) { return $sql; }
	/** The stored ledger, or false when the database does not answer. */
	public function query( $sql ) {
		$this->last_result = isset( $GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ] ) ? array( (object) array( 'option_value' => $GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ] ) ) : array();
		return $this->reads ? count( $this->last_result ) : false;
	}
	public function get_var( $sql ) { $this->asked[] = strtok( $sql, '(' ); return str_contains( $sql, 'GET_LOCK' ) ? $this->answer : '1'; }
}
$GLOBALS['wpdb'] = new wpdb();
require __DIR__ . '/../inc/purge-ledger.php';

echo "A row per purge\n";
snt_purge_ledger_open( array( 'object_cache' => false, 'trigger' => 'update' ) );
$GLOBALS['snt_purge_cloudways'] = 'skipped: page-only purge'; // A stale global from the retired leg is ignored.
$GLOBALS['snt_purge_edge'] = true; // sn_cf_purge_everything() dispatched.
snt_purge_ledger_close();
$r = snt_purge_ledger_rows()[0];
ok( 'update' === $r['trigger'] && false === $r['redis'] && true === $r['pages'] && true === $r['edge'] && 'not run' === $r['cloudways'], 'an update row: no Redis flush, pages and edge cleared, and no Cloudways answer (the retired leg cannot write one)' );
ok( ! isset( $GLOBALS['snt_purge_current'] ), 'the open row is closed' );
snt_purge_ledger_open( array( 'trigger' => 'update' ) );
snt_purge_ledger_close();
ok( false === snt_purge_ledger_rows()[0]['edge'], 'a purge whose Cloudflare leg never dispatched records edge false (the arg only asked)' );
ok( 'db' === $r['transients'], 'without flush_group the row says the transients could only be cleared in the database' );
for ( $i = 0; $i < 60; $i++ ) { snt_purge_ledger_add( array( 'trigger' => 'manual', 'redis' => true ) ); }
ok( SNT_PURGE_LEDGER_CAP === count( snt_purge_ledger_rows() ), 'the ring is capped at ' . SNT_PURGE_LEDGER_CAP );

echo "\nWhat asked\n";
ok( 'update' === snt_purge_trigger( array( 'trigger' => 'update' ) ), 'the theme names it (14.10.0)' );
$GLOBALS['doing'] = array( 'upgrader_process_complete' );
ok( 'update' === snt_purge_trigger(), 'an older theme, inside an update: update' );
$GLOBALS['doing'] = array( 'wp_after_insert_post' );
ok( 'publish' === snt_purge_trigger(), 'a first publish or post save: publish, not manual' );
$GLOBALS['doing'] = array( 'snt_deploy_history_purge_rollover' ); $GLOBALS['cron'] = true;
ok( 'cron:snt_deploy_history_purge_rollover' === snt_purge_trigger(), 'a cron names its hook' );
$GLOBALS['doing'] = array(); $GLOBALS['cron'] = false;
ok( 'manual' === snt_purge_trigger(), 'otherwise manual' );

echo "\nBreeze's own update purge is unhooked (5a)\n";
class Breeze_Bulk_Update { function breeze_after_plugin_bulk_upgrade() {} }
class Other_Plugin { function on_update() {} }
$breeze = new Breeze_Bulk_Update(); $other = new Other_Plugin();
function get_template() { return $GLOBALS['tpl'][0]; }
function wp_get_theme() { return new class { function get( $k ) { return $GLOBALS['tpl'][1]; } }; }
$GLOBALS['tpl'] = array( 'signal-and-noise', '14.9.0' );
$GLOBALS['wp_filter'] = array( 'upgrader_process_complete' => (object) array( 'callbacks' => array( 10 => array(
	'a' => array( 'function' => array( $other, 'on_update' ) ),
	'b' => array( 'function' => array( $breeze, 'breeze_after_plugin_bulk_upgrade' ) ),
) ) ) );
ok( snt_purge_breeze_update_purge_hooked(), 'control: found while hooked' );
ok( ! snt_purge_remove_breeze_update_purge() && snt_purge_breeze_update_purge_hooked(), 'an older theme (no replacement purge) keeps Breeze\'s hook' );
ok( ! snt_purge_theme_replaces_breeze( 'twentytwentyfive', '9.0' ), 'another theme keeps it too' );
$GLOBALS['tpl'] = array( 'signal-and-noise', '15.0.1' );
ok( snt_purge_remove_breeze_update_purge(), 'removed' );
ok( ! snt_purge_breeze_update_purge_hooked() && 1 === count( $GLOBALS['wp_filter']['upgrader_process_complete']->callbacks[10] ), 'gone, and the other plugin\'s callback stays' );
ok( ! snt_purge_remove_breeze_update_purge(), 'nothing to remove says false, never a silent success' );

echo "\nBreeze's timed purge is switched off (20.7.1)\n";
class Breeze_PurgeCacheTime { function schedule_varnish() {} function schedule_events() {} function filter_cron_schedules( $s ) { return $s; } }
$timer = new Breeze_PurgeCacheTime();
$GLOBALS['wp_filter']['breeze_purge_cache'] = (object) array( 'callbacks' => array( 10 => array( 'x' => array( 'function' => array( $timer, 'schedule_varnish' ) ) ) ) );
$GLOBALS['wp_filter']['init'] = (object) array( 'callbacks' => array( 10 => array(
	'y' => array( 'function' => array( $timer, 'schedule_events' ) ),
	'z' => array( 'function' => array( $other, 'on_update' ) ),
) ) );
$GLOBALS['sched']['breeze_purge_cache'] = 86400;
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['sched'][ $h ] ); return 1; }
ok( 'scheduled' === snt_purge_ledger_summary()['breeze_nightly'], 'control: scheduled before' );
ok( snt_purge_disable_breeze_nightly(), 'switched off' );
ok( array() === $GLOBALS['wp_filter']['breeze_purge_cache']->callbacks[10] && 1 === count( $GLOBALS['wp_filter']['init']->callbacks[10] ), 'the purge and its rescheduler are unhooked; another plugin\'s init callback stays' );
ok( 'off' === snt_purge_ledger_summary()['breeze_nightly'], 'the event is cleared: the summary reads off' );
ok( ! snt_purge_disable_breeze_nightly(), 'nothing left to remove says false' );

echo "\nThe rollover skips after an update purge\n";
$GLOBALS['opt'] = array();
$now = 1800000000;
snt_purge_ledger_add( array( 'time' => $now - 120, 'trigger' => 'update' ) );
$GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ][0]['time'] = $now - 120;
ok( snt_purge_ran_recently( 'update', 900, $now ), 'an update purge 2 minutes ago counts' );
ok( ! snt_purge_ran_recently( 'update', 900, $now + 1000 ), 'not after 15 minutes' );
ok( ! snt_purge_ran_recently( 'manual', 900, $now ), 'another trigger does not count' );
$src = (string) file_get_contents( __DIR__ . '/../inc/deploy-history.php' );
ok( 2 === substr_count( $src, '&& snt_deploy_history_update_purged()' ) && false !== strpos( $src, "'object_cache' => false, 'trigger' => 'rollover'" ), 'the rollover checks it when queued AND when it runs (a delayed cron), and never flushes Redis' );

echo "\nTwo writers do not drop each other's row\n";
// tests/two-requests-one-list.php runs two at once.
$GLOBALS['opt'] = array();
$GLOBALS['wpdb']->asked = array();
snt_purge_ledger_add( array( 'trigger' => 'update' ) );
ok( 1 === count( snt_purge_ledger_rows() ) && array( 'SELECT GET_LOCK', 'SELECT RELEASE_LOCK' ) === $GLOBALS['wpdb']->asked, 'the row lands under the lock, and the lock is freed' );
foreach ( array( 'another request keeps the lock' => '0', 'the database does not answer' => null ) as $how => $answer ) {
	$GLOBALS['wpdb']->answer = $answer;
	snt_purge_ledger_add( array( 'trigger' => 'manual' ) );
	ok( array( 'update' ) === array_column( snt_purge_ledger_rows(), 'trigger' ), "$how: nothing is written" );
}
$GLOBALS['wpdb']->answer = '1';
$GLOBALS['wpdb']->reads  = false;
snt_purge_ledger_add( array( 'trigger' => 'manual' ) );
ok( array( 'update' ) === array_column( snt_purge_ledger_rows(), 'trigger' ), 'the ledger cannot be read under the lock: nothing is written' );
$GLOBALS['wpdb']->reads = true;

echo "\nThe refreshing window counts from an edge purge\n";
$GLOBALS['opt'] = array();
snt_purge_ledger_add( array( 'trigger' => 'update', 'edge' => true ) );
$GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ][0]['time'] = 1000;
snt_purge_ledger_add( array( 'trigger' => 'cron:x', 'edge' => false ) );
ok( 1000 === snt_purge_ledger_last_edge(), 'a newer purge that never reached the edge does not count' );
snt_purge_ledger_add( array( 'trigger' => 'save', 'scope' => 'note', 'edge' => true ) );
ok( 1000 === snt_purge_ledger_last_edge(), 'nor does a purge of one note\'s URLs: it refreshed that note, not the site (2026-10-13)' );
snt_purge_ledger_add( array( 'trigger' => 'save', 'scope' => 'tag', 'edge' => true ) );
$sum = snt_purge_ledger_summary( time() );
ok( array( 'save:note' => 1, 'save:tag' => 1 ) == $sum['by_scope'] && 2 === $sum['by_trigger']['save'], 'the week splits save purges by scope: tag (every tagged page) and note (one note\'s URLs)' );

echo "\nA full ring inside the week says its counts are a floor\n";
$GLOBALS['opt'] = array();
for ( $i = 0; $i < SNT_PURGE_LEDGER_CAP; $i++ ) { snt_purge_ledger_add( array( 'trigger' => 'manual' ) ); }
ok( true === snt_purge_ledger_summary()['last_7_days_is_floor'], '50 purges inside the week: at least 50' );
$GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ][ SNT_PURGE_LEDGER_CAP - 1 ]['time'] = time() - 8 * DAY_IN_SECONDS;
ok( false === snt_purge_ledger_summary()['last_7_days_is_floor'], 'control: the oldest row is older than the week, so the count is exact' );

echo "\nRows the retired Cloudways leg wrote still read (retired 2026-10-14)\n";
require __DIR__ . '/../inc/cloudways-purge.php';
$GLOBALS['opt'] = array();
unset( $GLOBALS['snt_purge_current'] );
snt_purge_ledger_add( array( 'trigger' => 'manual', 'redis' => 'unknown', 'pages' => true, 'edge' => false, 'cloudways' => 'inconclusive http 0' ) );
snt_purge_ledger_add( array( 'trigger' => 'manual', 'redis' => false, 'pages' => true, 'edge' => false, 'cloudways' => 'not configured' ) );
ok( 'not configured' === snt_purge_ledger_rows()[0]['cloudways'] && 'inconclusive http 0' === snt_purge_ledger_rows()[1]['cloudways'], 'an old row keeps the words it was written with' );
ok( 1 === snt_purge_ledger_summary()['redis_flushes_7d'], 'an old timeout (redis unknown) still counts as a possible Redis flush' );
ok( ! function_exists( 'snt_purge_wants_app_purge' ), 'the gate that told the Cloudways call when to stand down went with it' );

echo "\nA Cloudflare zone purge on its own (admin bar, first publish, a schedule) is a row\n";
function wp_remote_post( $url = '', $args = array() ) { $GLOBALS['cf_urls'][] = (string) $url; return array( 'response' => array( 'code' => $GLOBALS['cf_code'] ?? 200 ), 'body' => '{"success":true}' ); }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $t ) { return false; } }
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) { function wp_remote_retrieve_response_code( $r ) { return (int) ( $r['response']['code'] ?? 0 ); } }
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) { function wp_remote_retrieve_body( $r ) { return (string) ( $r['body'] ?? '' ); } }
function wp_json_encode( $v ) { return json_encode( $v ); }
require __DIR__ . '/../inc/cloudflare-purge.php';
$GLOBALS['opt'] = array( SN_CF_TOKEN_OPT => 't', SN_CF_ZONE_OPT => 'z' );
unset( $GLOBALS['snt_purge_current'] );
$cf_ok = false;
try { $cf_ok = sn_cf_purge_everything(); } catch ( \Throwable $e ) { echo "  (harness: " . $e->getMessage() . ")\n"; }
$row = snt_purge_ledger_rows()[0] ?? array();
ok( $cf_ok && true === ( $row['edge'] ?? null ) && false === ( $row['redis'] ?? null ), 'a direct zone purge writes its own row, edge true, no Redis' );
snt_purge_ledger_open( array( 'trigger' => 'update' ) );
$before = count( snt_purge_ledger_rows() );
sn_cf_purge_everything();
ok( $before === count( snt_purge_ledger_rows() ) && ! empty( $GLOBALS['snt_purge_edge'] ), 'inside the chain it marks that row instead of adding one' );
ok( 'purge_cache' === basename( $GLOBALS['cf_urls'][0] ) && 'invalidate_cache' === basename( (string) end( $GLOBALS['cf_urls'] ) ), 'a direct purge deletes; an update marks the zone stale (2026-10-13)' );
snt_purge_ledger_close();
$row = snt_purge_ledger_rows()[0] ?? array();
ok( 'update' === ( $row['trigger'] ?? '' ) && 'invalidate' === ( $row['scope'] ?? '' ) && true === ( $row['edge'] ?? null ), 'the update row says it marked the zone stale: scope invalidate (2026-10-13)' );
ok( 'retired: Varnish is off for this app' === ( $row['cloudways'] ?? '' ), 'and names the Cloudways leg in words, not a missing note: retired, Varnish is off' );
unset( $GLOBALS['snt_purge_current'], $GLOBALS['snt_purge_edge'] );
sn_cf_purge_everything( 'probe' );
$row = snt_purge_ledger_rows()[0] ?? array();
ok( 'probe' === ( $row['trigger'] ?? '' ) && 'zone' === ( $row['scope'] ?? '' ) && 'purge_cache' === basename( (string) end( $GLOBALS['cf_urls'] ) ), "a probe's zone fallback is a hard purge and its row says probe, zone" );

// The button's purge (sn_cf_purge_everything_verified()) runs inside the chain.
foreach ( array( 200 => true, 403 => false, 500 => false ) as $code => $edge ) {
	$GLOBALS['cf_code'] = $code;
	$before = count( snt_purge_ledger_rows() );
	snt_purge_ledger_open( array( 'trigger' => 'manual' ) );
	sn_cf_purge_everything_verified();
	snt_purge_ledger_close();
	$row = snt_purge_ledger_rows()[0];
	ok( $before + 1 === count( snt_purge_ledger_rows() ) && 'manual' === $row['trigger'] && $edge === $row['edge'], "the button's purge, answered $code, writes one row, edge " . ( $edge ? 'true' : 'false' ) );
}

echo "\nThe summary\n";
$GLOBALS['opt'] = array();
snt_purge_ledger_add( array( 'trigger' => 'update', 'redis' => false ) );
snt_purge_ledger_add( array( 'trigger' => 'manual', 'redis' => true ) );
$s = snt_purge_ledger_summary();
ok( 2 === $s['last_7_days'] && array( 'manual' => 1, 'update' => 1 ) === $s['by_trigger'] && 1 === $s['redis_flushes_7d'], 'counts by trigger and Redis flushes' );
ok( 'removed' === $s['breeze_update_purge'] && 'off' === $s['breeze_nightly'], 'the two settings that keep purges rare read removed and off' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
