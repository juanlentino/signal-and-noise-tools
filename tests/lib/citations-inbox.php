<?php
/**
 * The citation inbox as a real table, for the suites that run the verifier: the
 * store's own SQL runs on SQLite, and a write is refused as
 * wpdb::process_fields() refuses one: text that is not valid UTF-8, that is
 * longer than its column, or that its column cannot hold.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SN_CIT_TEST', true );
define( 'DAY_IN_SECONDS', 86400 );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function __( $t, $d = '' ) { return $t; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
$GLOBALS['hooks'] = array(); // hook => the function on it now.
function add_action( $hook, $call ) { $GLOBALS['hooks'][ $hook ] = $call; return true; }
function remove_action( $hook ) { unset( $GLOBALS['hooks'][ $hook ] ); return true; }
class No_Answer {}
function is_wp_error( $t ) { return $t instanceof No_Answer; }
$GLOBALS['guard'] = null; // a closure that answers for the guard: true refuses the host. Without one every host passes.
function sn_ssrf_host_blocked( $h ) { return $GLOBALS['guard'] ? ( $GLOBALS['guard'] )( $h ) : false; }
$GLOBALS['pin'] = true;
function sn_ssrf_pinning_available() { return $GLOBALS['pin']; }
$GLOBALS['cleaned'] = array(); // each call of core's cleanup of old transients: true asks it to run beside a persistent object cache too.
function delete_expired_transients( $force_db = false ) { $GLOBALS['cleaned'][] = $force_db; }

// The web: address => array( status, body, Location ), or a closure that is given the request's arguments and returns one. An address that is not here does not answer.
$GLOBALS['web']   = array();
$GLOBALS['asked'] = array();
$GLOBALS['limits'] = array(); // the seconds each request may take.
function wp_safe_remote_get( $url, $args = array() ) { $GLOBALS['asked'][] = $url; $GLOBALS['limits'][] = $args['timeout']; $page = $GLOBALS['web'][ $url ] ?? new No_Answer(); return $page instanceof Closure ? $page( $args ) : $page; }
function wp_remote_retrieve_response_code( $r ) { return $r[0] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r[1] ?? ''; }
function wp_remote_retrieve_header( $r, $h ) { return $r[2] ?? ''; }

define( 'DB_NAME', 'inbox' );
class wpdb {} // the store takes the database's named lock only from a wpdb.
class Inbox_WPDB extends wpdb {
	public $locks = array(); // the named locks that are taken.
	public $counted; // called once, right after the store has counted the inbox.
	public $silent = '//'; // a pattern: a value it matches gets no answer. '//' is none.
	public $prefix = 'wp_';
	public $db;
	public $refuse; // one more rule: given the data of an update, true refuses it.
	public function __construct() {
		$this->db = new PDO( 'sqlite::memory:' );
		$this->db->exec( "CREATE TABLE wp_sn_citations ( id INTEGER PRIMARY KEY, pair_hash TEXT UNIQUE, source_url TEXT DEFAULT '', target_url TEXT DEFAULT '', target_post_id INT DEFAULT 0, source_title TEXT DEFAULT '', tier TEXT DEFAULT 'unverified', first_seen_gmt TEXT, last_checked_gmt TEXT DEFAULT NULL, last_status INT DEFAULT 0, approved INT DEFAULT 0, approved_tier TEXT DEFAULT '', failed_checks INT DEFAULT NULL )" );
	}
	public function prepare( $sql, ...$args ) { return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$args ) { $v = array_shift( $args ); return '%d' === $m[0] ? (int) $v : $this->db->quote( (string) $v ); }, $sql ); }
	// Every write is timed by the database's clock: its cutoffs, as SQLite writes them. So is a DELETE of the first row in an order.
	private function run( $sql ) {
		$sql = preg_replace( '/\( UTC_TIMESTAMP\(\) - INTERVAL (\d+) (DAY|HOUR) \)/', "datetime( 'now', '-$1 $2' )", $sql );
		return $this->db->query( preg_replace( '/^DELETE FROM (\w+)\s+(WHERE .*ORDER BY .* LIMIT \d+)$/s', 'DELETE FROM $1 WHERE id IN ( SELECT id FROM $1 $2 )', $sql ) );
	}
	public function query( $sql ) { return $this->run( $sql )->rowCount(); }
	public function get_var( $sql ) {
		if ( '//' !== $this->silent && preg_match( $this->silent, $sql ) ) { return null; }
		if ( preg_match( "/(GET|RELEASE)_LOCK\( '(\w+)'/", $sql, $m ) ) {
			$taken = isset( $this->locks[ $m[2] ] );
			if ( 'GET' === $m[1] ) { $this->locks[ $m[2] ] = true; return $taken ? '0' : '1'; }
			unset( $this->locks[ $m[2] ] );
			return '1';
		}
		$v = $this->run( $sql )->fetchColumn();
		if ( $this->counted && false !== strpos( $sql, 'COUNT(*)' ) ) { $then = $this->counted; $this->counted = null; $then(); }
		return false === $v ? null : $v;
	}
	public function get_results( $sql ) { return $this->run( $sql )->fetchAll( PDO::FETCH_OBJ ); }
	public function insert( $table, $row ) {
		try {
			return $this->run( "INSERT INTO $table (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_map( fn( $v ) => $this->db->quote( (string) $v ), $row ) ) . ')' )->rowCount();
		} catch ( PDOException $e ) { return false; } // the pair is there already.
	}
	public function update( $table, $data, $where ) {
		$title = (string) ( $data['source_title'] ?? '' );
		if ( ! mb_check_encoding( $title, 'UTF-8' ) || mb_strlen( $title, 'UTF-8' ) > 255 || ( $this->refuse && ( $this->refuse )( $data ) ) ) { return false; }
		$set = array();
		foreach ( $data as $k => $v ) { $set[] = "$k = " . ( null === $v ? 'NULL' : $this->db->quote( (string) $v ) ); }
		return $this->run( "UPDATE $table SET " . implode( ', ', $set ) . ' WHERE id = ' . (int) $where['id'] )->rowCount();
	}
}

require_once __DIR__ . '/wp-html-api.php'; // core's real HTML API: titles and links are read through it.
require __DIR__ . '/../../inc/citations-core.php';
require __DIR__ . '/../../inc/citations-store.php';
$verify = __DIR__ . '/../../inc/citations-verify.php';
if ( ! isset( $GLOBALS['clock'] ) ) {
	require $verify;
} else { // a suite about time sets its own clock first: the same file, reading that one, so no test has to wait.
	eval( '?>' . str_replace( 'microtime( true )', "\$GLOBALS['clock']", (string) file_get_contents( $verify ), $clock_reads ) );
	ok( $clock_reads > 2, 'the check reads the time of this suite' );
}

const NOTE = 'https://site.example/notes/x';
const LINK = '<a href="https://site.example/notes/x/">cited</a><link rel="me" href="#">';
/** An empty inbox and an empty web. */
function fresh() { $GLOBALS['wpdb'] = new Inbox_WPDB(); $GLOBALS['web'] = array(); $GLOBALS['asked'] = array(); $GLOBALS['limits'] = array(); $GLOBALS['pin'] = true; $GLOBALS['guard'] = null; }
/** One stored claim. $days ago it came in; $checked days ago it was last read, null for never. */
function claim( $name, $days, $checked, $more = array() ) {
	$row = $more + array( 'pair_hash' => $name, 'source_url' => "https://$name.example/p", 'target_url' => NOTE, 'first_seen_gmt' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
	if ( null !== $checked ) { $row['last_checked_gmt'] = gmdate( 'Y-m-d H:i:s', time() - $checked * DAY_IN_SECONDS ); }
	$GLOBALS['wpdb']->insert( 'wp_sn_citations', $row );
}
function row( $name ) { return $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_sn_citations WHERE pair_hash = ' . $GLOBALS['wpdb']->db->quote( $name ) )[0] ?? null; }
function names() { return $GLOBALS['wpdb']->db->query( 'SELECT pair_hash FROM wp_sn_citations ORDER BY id' )->fetchAll( PDO::FETCH_COLUMN ); }
