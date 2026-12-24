<?php
/**
 * Tests: the write door's two logs when calls arrive together, and how much
 * the replay log holds.
 *
 * Options stand in two layers here: the database, and this request's cache.
 * Another request writes to the database only, as it does on a site. Each log
 * is read from the database, changed and stored in one turn: a request waits up
 * to five seconds for the log's lock, then goes on. A read the database does not
 * answer is asked again, and a log that stays unread is left as it is stored.
 * The replay log keeps its newest rows, up to a number of rows and a number of
 * bytes.
 *
 * Run: php tests/mcp-rw-lock.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'DAY_IN_SECONDS', 86400 );
define( 'DB_NAME', 'site' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

$GLOBALS['__db'] = array(); $GLOBALS['__cache'] = array(); $GLOBALS['__did'] = array();
/** As core: an option without a row is remembered as not stored, and so is one whose row did not come. */
function get_option( $k, $d = false ) {
	$cache = &$GLOBALS['__cache'];
	if ( isset( $cache['notoptions'][ $k ] ) ) { return $d; }
	if ( ! array_key_exists( $k, $cache ) ) {
		$row = $GLOBALS['wpdb']->get_row( "SELECT option_value FROM wp_options WHERE option_name = '$k' LIMIT 1" );
		if ( null === $row ) { $cache['notoptions'][ $k ] = true; return $d; }
		$cache[ $k ] = unserialize( $row->option_value ?? 'N;' );
	}
	return $cache[ $k ];
}
/** As core: it reads the option once more (not listed in __did), then stores the value whole. */
function update_option( $k, $v, $autoload = null ) {
	$did = $GLOBALS['__did'];
	get_option( $k );
	$GLOBALS['__did'] = array_merge( $did, array( "write $k" ) );
	$GLOBALS['__db'][ $k ] = $GLOBALS['__cache'][ $k ] = $v;
	unset( $GLOBALS['__cache']['notoptions'][ $k ] );
	return true;
}
function wp_cache_get( $k, $group = '' ) { return 'options' === $group ? ( $GLOBALS['__cache'][ $k ] ?? false ) : false; }
function wp_cache_delete( $k, $group = '' ) { if ( 'options' === $group ) { unset( $GLOBALS['__cache'][ $k ] ); } return true; }
function maybe_unserialize( $v ) { return unserialize( $v ); }
function wp_unslash( $v ) { return $v; }
function wp_salt( $s = '' ) { return 'salt'; }
function wp_json_encode( $v, $f = 0, $d = 512 ) { return json_encode( $v, $f, $d ); }
function apply_filters( $t, $v ) { return $v; }
function add_filter() { return true; }
function add_action() { return true; }

/** The database: its named lock ('1' when it is free, '0' after the wait, null without an answer), and the options table. */
class wpdb {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $last_result = array();
	public $answer = '1';
	public $asked = 0;
	public $silent = array(); // The queries that get no answer, by their number.
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), $args ); }
	/** As core: false without an answer, and then last_result still holds the rows of the query before. */
	public function query( $sql ) {
		if ( in_array( ++$this->asked, $this->silent, true ) ) { return false; }
		$name = preg_match( "/option_name = '([^']+)'/", $sql, $m ) ? $m[1] : null;
		$GLOBALS['__did'][] = null === $name ? $sql : "read $name";
		if ( null === $name ) {
			$this->last_result = array( (object) array( 'said' => str_contains( $sql, 'GET_LOCK' ) ? $this->answer : '1' ) );
		} else {
			$this->last_result = array_key_exists( $name, $GLOBALS['__db'] ) ? array( (object) array( 'option_value' => serialize( $GLOBALS['__db'][ $name ] ) ) ) : array();
		}
		return count( $this->last_result );
	}
	public function get_row( $sql ) { $this->query( $sql ); return $this->last_result[0] ?? null; }
	public function get_var( $sql ) { return array_values( (array) $this->get_row( $sql ) )[0] ?? null; }
}
$GLOBALS['wpdb'] = new wpdb();

require __DIR__ . '/../inc/mcp/mcp-rw-audit.php';
require __DIR__ . '/../inc/sn-apply/gates.php';

$audit  = SN_MCP_RW_AUDIT_OPTION;
$replay = SN_APPLY_IDEMPOTENCY_OPTION;
$record = static fn( $key, $text ) => snt_sn_apply_idempotency_record( $key, 'post:1', array( 'applied' => true, 'text' => $text ) );
$has    = static fn( $key ) => ( snt_sn_apply_gate_idempotency( $key, 'post:1' )['replay']['applied'] ?? false );
/** The statements and option calls of one act, in order. */
$did    = static function ( callable $act ) { $GLOBALS['__did'] = array(); $act(); return $GLOBALS['__did']; };

echo "Group: calls that arrive together\n";
sn_mcp_rw_audit_record( 'signal-noise/first', array(), 'ok' );
$GLOBALS['__db'][ $audit ]['rows'][] = array( 'slug' => 'signal-noise/other-request' ) + $GLOBALS['__db'][ $audit ]['rows'][0];
sn_mcp_rw_audit_record( 'signal-noise/second', array(), 'ok' );
ok( array( 'signal-noise/first', 'signal-noise/other-request', 'signal-noise/second' ) === array_column( $GLOBALS['__db'][ $audit ]['rows'], 'slug' ), 'the call log keeps the row another request stored between two of ours' );

$record( 'a', 'one' );
$GLOBALS['__db'][ $replay ]['rows']['other'] = array( 'ts' => time(), 'target' => 'post:2', 'result' => array( 'applied' => true ) );
$record( 'b', 'two' );
ok( array( 'post:1', 'post:2', 'post:1' ) === array_column( $GLOBALS['__db'][ $replay ]['rows'], 'target' ), 'the replay log keeps the row another request stored between two of ours' );
ok( $has( 'a' ) && $has( 'b' ), '...and both of ours replay' );

$GLOBALS['__db'][ $replay ]['rows'][ snt_sn_apply_idempotency_store_key( 'c', 'post:1' ) ] = array( 'ts' => time(), 'target' => 'post:1', 'result' => array( 'text' => 'first' ) );
$record( 'c', 'second' );
ok( 'first' === snt_sn_apply_gate_idempotency( 'c', 'post:1' )['replay']['text'], 'two calls with one key: the answer stored first is the one replayed' );

echo "\nGroup: a read the database does not answer\n";
$full = array(
	$audit  => array( 'schema_version' => 1, 'created_at' => 1, 'rows' => array_fill( 0, 5, array( 'slug' => 'signal-noise/earlier', 'ts' => time() ) ) ),
	$replay => array( 'rows' => array_fill_keys( range( 1, 5 ), array( 'ts' => time(), 'target' => 'post:9', 'result' => array( 'applied' => true ) ) ) ),
);
/** Store both logs, let the named queries get no answer, do one act. Returns how many queries it asked. */
$silent = static function ( array $which, $warm, callable $act ) use ( $full ) {
	$GLOBALS['__db']    = $full;
	$GLOBALS['__cache'] = $warm ? $full : array();
	$GLOBALS['wpdb']->asked  = 0;
	$GLOBALS['wpdb']->silent = $which;
	$act();
	$GLOBALS['wpdb']->silent = array();
	return $GLOBALS['wpdb']->asked;
};
foreach ( array(
	$audit  => static fn() => sn_mcp_rw_audit_record( 'signal-noise/late', array(), 'ok' ),
	$replay => static function () use ( $record ) { snt_sn_apply_gate_idempotency( 'late', 'post:1' ); $record( 'late', 'l' ); },
) as $option => $act ) {
	$kept = array(); $tried = 0;
	foreach ( array( false, true ) as $warm ) {
		foreach ( array( 1, 2 ) as $row ) {
			for ( $n = 1; $n <= $silent( range( $n, $n + $row - 1 ), $warm, $act ); ++$n ) {
				++$tried;
				$rows   = $GLOBALS['__db'][ $option ]['rows'];
				$kept[] = 6 === count( $rows ) && array_slice( $rows, 0, 5, true ) === $full[ $option ]['rows'];
			}
		}
	}
	ok( $tried > 8 && array() === array_keys( $kept, false, true ), "$option: any one query without an answer, or any two in a row, and the log has its earlier rows and the new one" );
	$silent( range( 1, 99 ), false, $act );
	ok( $full[ $option ] === $GLOBALS['__db'][ $option ], "$option: a log that cannot be read stays as it is stored" );
}
$silent( array(), false, static function () use ( $audit, $replay, $record ) {
	$GLOBALS['__cache'] = array( 'notoptions' => array( $audit => true, $replay => true ) );
	sn_mcp_rw_audit_record( 'signal-noise/late', array(), 'ok' );
	$record( 'late', 'l' );
} );
ok( 6 === count( $GLOBALS['__db'][ $audit ]['rows'] ) && 6 === count( $GLOBALS['__db'][ $replay ]['rows'] ), 'two first calls that arrive together: a log this request remembers as not stored keeps the row the other call stored' );
$silent( array(), false, static function () use ( $replay ) {
	$GLOBALS['__cache'] = array( 'notoptions' => array( $replay => true ) );
	snt_sn_apply_gate_idempotency( 'late', 'post:1' );
} );
ok( $full[ $replay ] === get_option( $replay ), '...and it is taken off the list of what is not stored' );
$GLOBALS['__db'] = $GLOBALS['__cache'] = array();
$record( 'first', 'f' );
sn_mcp_rw_audit_record( 'signal-noise/first', array(), 'ok' );
ok( $has( 'first' ) && 1 === count( $GLOBALS['__db'][ $audit ]['rows'] ), 'a log without a row starts with the first one' );

echo "\nGroup: how much the replay log holds\n";
$text = str_repeat( 'x', 300000 );
$GLOBALS['__db'] = $GLOBALS['__cache'] = array();
foreach ( range( 1, 6 ) as $i ) { $record( "big-$i", $text ); }
$rows = $GLOBALS['__db'][ $replay ]['rows'];
ok( 3 === count( $rows ) && strlen( serialize( $rows ) ) <= 1048576, 'six answers of 300 KB: the log holds the three that fit in one megabyte' );
ok( ! $has( 'big-1' ) && ! $has( 'big-3' ) && $has( 'big-4' ) && $has( 'big-6' ), 'the oldest go first' );
ok( array( 'applied' => true, 'text' => $text ) === snt_sn_apply_gate_idempotency( 'big-5', 'post:1' )['replay'], 'an answer still in the log is replayed whole' );
$record( 'huge', str_repeat( $text, 5 ) );
ok( 1 === count( $GLOBALS['__db'][ $replay ]['rows'] ) && $has( 'huge' ), 'the newest answer always stays, whatever its size' );

$old = array();
foreach ( range( 1, 400 ) as $i ) { $old[ "k$i" ] = array( 'ts' => time() - 400 + $i, 'target' => "post:$i", 'result' => array( 'text' => str_repeat( 'x', 20000 ) ) ); }
$GLOBALS['__db'][ $replay ] = array( 'rows' => $old ); $GLOBALS['__cache'] = array();
$record( 'new', 'n' );
$rows = $GLOBALS['__db'][ $replay ]['rows'];
ok( strlen( serialize( $rows ) ) <= 1048576 && isset( $rows['k400'] ) && ! isset( $rows['k1'] ) && $has( 'new' ), 'a stored log past the limit comes under it with the next call' );

$GLOBALS['__db'] = $GLOBALS['__cache'] = array();
foreach ( range( 1, SN_APPLY_IDEMPOTENCY_CAP + 2 ) as $i ) { $record( "small-$i", 's' ); }
ok( SN_APPLY_IDEMPOTENCY_CAP === count( $GLOBALS['__db'][ $replay ]['rows'] ) && ! $has( 'small-2' ) && $has( 'small-3' ), 'small answers: the number of rows is the limit' );

$rows = array();
foreach ( range( 1, SN_APPLY_IDEMPOTENCY_CAP ) as $i ) { $rows[ "k$i" ] = array( 'ts' => time() - $i, 'target' => 'post:1', 'result' => array( 'applied' => true ) ); }
$GLOBALS['__db'] = array( $replay => array( 'rows' => $rows ) ); $GLOBALS['__cache'] = array();
$record( 'new', 'n' );
$rows = $GLOBALS['__db'][ $replay ]['rows'];
ok( SN_APPLY_IDEMPOTENCY_CAP === count( $rows ) && $has( 'new' ) && isset( $rows['k1'] ) && ! isset( $rows[ 'k' . SN_APPLY_IDEMPOTENCY_CAP ] ), 'rows stored with the newest first: the oldest by its time is the one that goes' );

echo "\nGroup: the lock\n";
$locks = array();
foreach ( array(
	$audit  => static fn() => sn_mcp_rw_audit_record( 'signal-noise/x', array(), 'ok' ),
	$replay => static fn() => $record( 'x', 'x' ),
) as $option => $act ) {
	$steps = array_values( array_filter( $did( $act ), static fn( $s ) => str_contains( $s, 'LOCK' ) || str_ends_with( $s, $option ) ) );
	$lock  = preg_match( "/^SELECT GET_LOCK\( '(snt_[0-9a-f]{32})', 5 \)$/", $steps[0] ?? '', $m ) ? $m[1] : 'none';
	ok( array( $steps[0], "read $option", "write $option", "SELECT RELEASE_LOCK( '$lock' )" ) === $steps, "$option: the lock is taken, the stored log is read, then written, then the lock is freed" );
	$locks[] = $lock;
}
ok( $locks[0] !== $locks[1], 'each log has a lock of its own, so one never waits for the other' );
$GLOBALS['wpdb']->prefix = 'other_';
$steps = $did( static fn() => sn_mcp_rw_audit_record( 'signal-noise/x', array(), 'ok' ) );
ok( str_contains( implode( "\n", $steps ), 'GET_LOCK' ) && ! str_contains( implode( "\n", $steps ), $locks[0] ), 'another site in the same database has a lock of its own' );
$GLOBALS['wpdb']->prefix = 'wp_';
/** The lock of value 7, asked in a process of its own: a database's name is fixed for a whole process. */
$named = static function ( $database, $group ) {
	$code = "define( 'ABSPATH', '/' ); define( 'DB_NAME', '$database' );
		class wpdb { public \$prefix = 'wp_'; function prepare( \$sql, \$name ) { return \$name; } function get_var( \$name ) { echo \$name, ' '; } }
		\$wpdb = new wpdb();
		require '" . dirname( __DIR__ ) . "/inc/mcp/mcp-rw-lock.php';
		sn_mcp_rw_alone( 7, '$group', static fn() => null );";
	return strtok( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) ), ' ' );
};
$names = array( $named( 'site', 'posts' ), $named( 'site', 'posts' ), $named( 'other', 'posts' ), $named( 'site', 'options' ) );
ok( str_starts_with( (string) $names[0], 'snt_' ) && $names[0] === $names[1], 'one value has one lock, whichever request asks' );
ok( $names[0] !== $names[2], 'the same value in another database has a lock of its own' );
ok( $names[0] !== $names[3], 'the same key in another group has a lock of its own' );

foreach ( array( 'held by another call past the wait' => '0', 'without an answer' => null ) as $how => $answer ) {
	$GLOBALS['wpdb']->answer = $answer;
	$steps = $did( static function () use ( $how, $record ) { sn_mcp_rw_audit_record( "signal-noise/$how", array(), 'ok' ); $record( $how, 'z' ); } );
	ok( "signal-noise/$how" === end( $GLOBALS['__db'][ $audit ]['rows'] )['slug'] && $has( $how ), "a lock $how: both rows are stored all the same" );
	ok( ( null === $answer ? 2 : 0 ) === count( array_filter( $steps, static fn( $s ) => str_contains( $s, 'RELEASE_LOCK' ) ) ), '...and only a lock this call may hold is freed' );
}
foreach ( array( array( '1', array( true, true ) ), array( '0', array( false, false ) ), array( null, array( true, false ) ) ) as list( $answer, $told ) ) {
	$GLOBALS['wpdb']->answer = $answer;
	ok( $told === sn_mcp_rw_alone( 'x', 'options', static fn( ...$told ) => $told ), 'the step is told that ' . array( '1' => 'the lock is held, by the database', '0' => 'another call kept it', '' => 'it may go on, and that the database did not answer' )[ (string) $answer ] );
}
$GLOBALS['wpdb']->answer = '1';
$steps = array();
try { $did( static function () { sn_mcp_rw_alone( 'x', 'options', static function () { throw new RuntimeException( 'stopped' ); } ); } ); } catch ( RuntimeException $e ) { $steps = $GLOBALS['__did']; }
ok( str_contains( (string) end( $steps ), 'RELEASE_LOCK' ), 'a step that throws frees its lock' );
$GLOBALS['wpdb'] = null;
ok( array( true, true ) === sn_mcp_rw_alone( 'x', 'options', static fn( ...$told ) => $told ), 'without a database there is nothing to wait for' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
