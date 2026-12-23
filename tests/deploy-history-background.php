<?php
/**
 * Guard: an install is recorded as it happens, on the Updates screen and in
 * the background, and the next wp-admin visit then has nothing to record and
 * no purge to send (inc/deploy-history.php with inc/purge-ledger.php).
 *
 * Each case runs in its own process: the visit check runs once a request.
 *
 * Run: php tests/deploy-history-background.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

const PLUGIN_ID = 'signal-and-noise-tools/signal-and-noise-tools.php';
const THEME_ID  = 'signal-and-noise';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** The case in a child process: array( rows as "repo ref age", purges the visit queued, purges the queued run sent ). */
function run_case( $name ) { return json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $name ) ), true ); }

if ( empty( $argv[1] ) ) {
	echo "Group: an update in the background, and a wp-admin visit three hours later\n";
	ok( array( array( 'signal-and-noise-tools v2.0.0 3h' ), 0, 0 ) === run_case( 'plugin' ), 'the plugin: recorded when it was installed, and the visit records and purges nothing' );
	ok( array( array( 'signal-and-noise v3.0.0 3h' ), 0, 0 ) === run_case( 'theme' ), 'the theme: the version in the new files, not the one this request had read before' );
	ok( array( array( 'signal-and-noise-tools v2.0.0 0h', 'signal-and-noise v3.0.0 0h' ), 0, 0 ) === run_case( 'soon' ), 'both, and a visit right after' );

	echo "\nGroup: a purge that is still owed\n";
	ok( array( array( 'signal-and-noise v3.0.0 3h', 'signal-and-noise-tools v2.0.0 3h' ), 1, 1 ) === run_case( 'batch' ), 'the theme installed after the request\'s one purge: the visit queues a purge' );
	ok( array( array( 'signal-and-noise v3.0.0 0h', 'signal-and-noise-tools v2.0.0 0h' ), 1, 1 ) === run_case( 'batch soon' ), 'also when the visit comes minutes later' );
	ok( array( array( 'signal-and-noise-tools v2.0.0 0h', 'signal-and-noise-tools v1.0.0 3h' ), 1, 1 ) === run_case( 'by hand' ), 'files placed without WordPress: the visit records them and queues a purge' );
	ok( array( array( 'signal-and-noise-tools v2.0.0 0h', 'signal-and-noise-tools v2.1.0 3h', 'signal-and-noise-tools v2.0.0 5h' ), 1, 1 ) === run_case( 'back by hand' ), 'an older version put back by hand is an install of its own' );
	foreach ( array( 'plugin' => 'signal-and-noise-tools v2.0.0 0h', 'theme' => 'signal-and-noise v3.0.0 0h' ) as $which => $row ) {
		ok( array( array( $row ), 1, 1 ) === run_case( "$which only" ), "only the $which changed, its files placed without WordPress: the queued run purges, also when an update purge has run since the visit" );
	}
	ok( array( array( 'signal-and-noise-tools v2.0.0 0h' ), 1, 0 ) === run_case( 'during' ), 'a visit while the update\'s own purge still runs: by the time the queued run comes that purge is done, and it sends none' );

	echo "\nGroup: the other forms\n";
	ok( array( array( 'signal-and-noise-tools v2.0.0 3h' ), 0, 0 ) === run_case( 'screen' ), 'the Updates screen\'s list' );
	ok( array( array( 'signal-and-noise-tools v2.0.0 5h' ), 0, 0 ) === run_case( 'screen failed' ), 'a list whose update left the old version in place: no second row' );
	ok( array( array( 'signal-and-noise-tools v1.0.0 5h' ), 0, 0 ) === run_case( 'failed' ), 'an update that ended in an error: WordPress puts the old files back, no row' );
	ok( array( array( 'signal-and-noise-tools v1.0.0 0h', 'signal-and-noise-tools v2.0.0 0h' ), 0, 0 ) === run_case( 'undone' ), 'an update WordPress undoes after a fatal error: the version it put back is the newest row' );
	ok( array( array( 'signal-and-noise-tools v2.0.0 0h' ), 0, 0 ) === run_case( 'done' ), 'one it does not undo, beside another plugin\'s that it does: no other row' );
	ok( array( array(), 0, 0 ) === run_case( 'another' ), 'any other plugin or theme: no row' );

	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail > 0 ? 1 : 0 );
}

// --- One case, in its own process. --------------------------------------------
$GLOBALS['opt'] = array(); $GLOBALS['hooks'] = array(); $GLOBALS['queued'] = 0; $GLOBALS['sent'] = 0;
$dir = sys_get_temp_dir() . '/sn-deploy-history-' . getmypid();
define( 'ABSPATH', '/' ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'DAY_IN_SECONDS', 86400 );
define( 'WP_PLUGIN_DIR', "$dir/plugins" );
define( 'SNT_VERSION', in_array( $argv[1], array( 'failed', 'undone' ), true ) ? '1.0.0' : '2.0.0' ); // what runs at the visit.
class WP_Error { function __construct( public $code = '' ) {} function get_error_codes() { return array( $this->code ); } }
class Read_Theme { function get_stylesheet() { return THEME_ID; } function exists() { return true; } function get( $k ) { return $GLOBALS['theme_read'] ?? '2.9.0'; } } // 2.9.0: what the update request had read before it.
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = $c; }
function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = $c; }
function has_filter( $h ) { return 'sn_purge_all_caches_result' === $h; }
function apply_filters( $h, $v ) { $GLOBALS['sent'] += (int) ( 'sn_purge_all_caches_result' === $h ); return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $d = '', $a = null ) { return isset( $GLOBALS['opt'][ $k ] ) ? false : update_option( $k, $v ); }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
function current_user_can( $c ) { return true; }
function wp_rand( $a = 0, $b = 0 ) { return $a; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_single_event( $t, $h ) { $GLOBALS['queued']++; return true; }
function wp_get_theme( $s = '' ) { return new Read_Theme(); }
function get_theme_root( $s = '' ) { return $GLOBALS['dir'] . '/themes'; }
function get_file_data( $f, $headers ) { $src = (string) file_get_contents( $f ); return array_map( static fn( $n ) => preg_match( '/^[ \t\/*#@]*' . preg_quote( $n, '/' ) . ':(.*)$/mi', $src, $m ) ? trim( $m[1] ) : '', $headers ); }
function get_plugin_data( $f ) { return array( 'Version' => get_file_data( $f, array( 'v' => 'Version' ) )['v'] ); }
mkdir( "$dir/plugins/signal-and-noise-tools", 0700, true ); mkdir( "$dir/themes/" . THEME_ID, 0700, true );
file_put_contents( "$dir/plugins/" . PLUGIN_ID, "<?php\n/**\n * Version: " . SNT_VERSION . "\n */\n" );
file_put_contents( "$dir/themes/" . THEME_ID . '/style.css', "/*\nVersion: 3.0.0\n*/\n" );
require __DIR__ . '/../inc/purge-ledger.php';
require __DIR__ . '/../inc/deploy-history.php';

/** What WordPress fires when an update ends. The theme's purge follows in the same request, once. */
function installed( array $extra, $purge = true, $result = array() ) {
	$upgrader = (object) array( 'skin' => (object) array( 'result' => $result ) );
	foreach ( $GLOBALS['hooks']['upgrader_process_complete'] as $cb ) { $cb( $upgrader, $extra + array( 'action' => 'update' ) ); }
	if ( $purge ) { snt_purge_ledger_add( array( 'trigger' => 'update' ) ); }
}
/** What WordPress fires when a background run ends: core's shape, one entry for each update it tried. */
function run_ended( array $plugins ) {
	$results = array();
	foreach ( $plugins as $id => $result ) { $results[] = (object) array( 'item' => (object) array( 'plugin' => $id ), 'result' => $result ); }
	foreach ( $GLOBALS['hooks']['automatic_updates_complete'] ?? array() as $cb ) { $cb( array( 'plugin' => $results ) ); }
	foreach ( $GLOBALS['hooks']['automatic_updates_complete'] ?? array() as $cb ) { $cb( array( 'core' => array( (object) array( 'item' => (object) array(), 'result' => new WP_Error( 'x' ) ) ) ) ); }
}
/** Core's own shapes: one package in the background, a list on the Updates screen. */
function one( $type, $id ) { return array( $type => $id, 'type' => $type, 'temp_backup' => array( 'slug' => dirname( $id ), 'dir' => $type . 's' ) ); }
function lot( $type, $id ) { return array( $type . 's' => array( 'akismet/akismet.php', $id ), 'type' => $type, 'bulk' => true ); }
/** Everything stored so far happened this many seconds earlier. */
function later( $secs ) {
	foreach ( $GLOBALS['opt'][ SNT_DEPLOY_HISTORY_OPTION ] ?? array() as $i => $row ) { $GLOBALS['opt'][ SNT_DEPLOY_HISTORY_OPTION ][ $i ]['created_at'] = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $row['created_at'] ) - $secs ); }
	foreach ( $GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ] ?? array() as $i => $row ) { $GLOBALS['opt'][ SNT_PURGE_LEDGER_OPTION ][ $i ]['time'] -= $secs; }
}
/** A wp-admin page load. */
function visit( array $seen, $theme = '3.0.0' ) { $GLOBALS['opt'][ SNT_DEPLOY_HISTORY_SENTINEL_OPTION ] = $seen; $GLOBALS['theme_read'] = $theme; snt_deploy_history_version_check(); }

$was  = array( 'plugin' => '1.0.0', 'theme' => '3.0.0' );
$both = array( 'plugin' => '1.0.0', 'theme' => '2.9.0' );
$now  = array( 'plugin' => '2.0.0', 'theme' => '3.0.0' );
switch ( $argv[1] ) {
	case 'plugin': installed( one( 'plugin', PLUGIN_ID ) ); later( 10800 ); visit( $was ); break;
	case 'theme': installed( one( 'theme', THEME_ID ) ); later( 10800 ); visit( array( 'plugin' => '2.0.0', 'theme' => '2.9.0' ) ); break;
	case 'soon': installed( one( 'theme', THEME_ID ), false ); installed( one( 'plugin', PLUGIN_ID ) ); visit( $both ); break;
	case 'batch': installed( one( 'plugin', PLUGIN_ID ) ); later( 10 ); installed( one( 'theme', THEME_ID ), false ); later( 10800 ); visit( $both ); break;
	case 'batch soon': installed( one( 'plugin', PLUGIN_ID ) ); later( 10 ); installed( one( 'theme', THEME_ID ), false ); later( 300 ); visit( $both ); break;
	case 'by hand': snt_deploy_history_record( 'plugin', '1.0.0' ); snt_purge_ledger_add( array( 'trigger' => 'update' ) ); later( 10800 ); visit( $was ); break;
	case 'back by hand': snt_deploy_history_record( 'plugin', '2.0.0' ); later( 7200 ); snt_deploy_history_record( 'plugin', '2.1.0' ); snt_purge_ledger_add( array( 'trigger' => 'update' ) ); later( 10800 ); visit( array( 'plugin' => '2.1.0', 'theme' => '3.0.0' ) ); break;
	case 'plugin only': visit( $was ); snt_purge_ledger_add( array( 'trigger' => 'update' ) ); break;
	case 'theme only': visit( array( 'plugin' => '2.0.0', 'theme' => '2.9.0' ) ); snt_purge_ledger_add( array( 'trigger' => 'update' ) ); break;
	case 'screen': installed( lot( 'plugin', PLUGIN_ID ) ); later( 10800 ); visit( $was ); break;
	case 'screen failed': snt_deploy_history_record( 'plugin', '2.0.0' ); later( 18000 ); installed( lot( 'plugin', PLUGIN_ID ) ); visit( $now ); break;
	case 'failed': snt_deploy_history_record( 'plugin', '1.0.0' ); later( 18000 ); file_put_contents( "$dir/plugins/" . PLUGIN_ID, "<?php\n/**\n * Version: 2.0.0\n */\n" ); installed( one( 'plugin', PLUGIN_ID ), true, new WP_Error( 'copy_failed' ) ); run_ended( array( PLUGIN_ID => new WP_Error( 'copy_failed' ) ) ); visit( $was ); break;
	case 'during': installed( one( 'plugin', PLUGIN_ID ), false ); visit( $was ); snt_purge_ledger_add( array( 'trigger' => 'update' ) ); break;
	case 'undone': file_put_contents( "$dir/plugins/" . PLUGIN_ID, "<?php\n/**\n * Version: 2.0.0\n */\n" ); installed( one( 'plugin', PLUGIN_ID ) ); run_ended( array( PLUGIN_ID => new WP_Error( 'plugin_update_fatal_error_rollback_successful' ) ) ); visit( $was ); break;
	case 'done': installed( one( 'plugin', PLUGIN_ID ) ); run_ended( array( 'akismet/akismet.php' => new WP_Error( 'plugin_update_fatal_error_rollback_successful' ), PLUGIN_ID => true ) ); visit( $was ); break;
	case 'another': installed( one( 'plugin', 'akismet/akismet.php' ) ); installed( one( 'theme', 'twentytwentyfive' ) ); visit( $now ); break;
}
if ( $GLOBALS['queued'] ) { snt_deploy_history_purge_rollover_run(); } // cron, later.
array_map( 'unlink', array( "$dir/plugins/" . PLUGIN_ID, "$dir/themes/" . THEME_ID . '/style.css' ) );
array_map( 'rmdir', array( "$dir/plugins/signal-and-noise-tools", "$dir/plugins", "$dir/themes/" . THEME_ID, "$dir/themes", $dir ) );
echo json_encode( array( array_map( static fn( $r ) => basename( $r['repo'] ) . ' ' . $r['ref'] . ' ' . (int) round( ( time() - strtotime( $r['created_at'] ) ) / 3600 ) . 'h', snt_deploy_history_get() ), $GLOBALS['queued'], $GLOBALS['sent'] ) );
