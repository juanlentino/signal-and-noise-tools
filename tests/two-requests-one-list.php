<?php
/**
 * Tests: two requests that change one stored list at the same time.
 *
 * The purge ledger and the owner device lists are each stored whole. Two
 * requests run here in turns, and either may go next at each statement to the
 * database. Each has read the list before, and keeps what it read, as core
 * does for the length of a request. Both changes must be stored at the end,
 * also when they are the first two: core remembers an absent option as well.
 *
 * Run: php tests/two-requests-one-list.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DB_NAME', 'site' );
$pass = 0; $fail = 0; $out = '';
function ok( $c, $m ) { global $pass, $fail, $out; if ( $c ) { ++$pass; $out .= "PASS: $m\n"; } else { ++$fail; $out .= "FAIL: $m\n"; } }

$GLOBALS['table'] = array(); $GLOBALS['cache'] = array(); $GLOBALS['locks'] = array(); $GLOBALS['request'] = 0;
/** A statement to the database: the other request may run before it. */
function statement() { if ( Fiber::getCurrent() ) { Fiber::suspend(); } }
// The option functions as core has them, for an option that is not autoloaded (wp-includes/option.php).
function get_option( $k, $d = false ) {
	$c = &$GLOBALS['cache'];
	if ( isset( $c['notoptions'][ $k ] ) ) { return $d; }
	if ( ! isset( $c[ $k ] ) ) {
		statement();
		if ( ! isset( $GLOBALS['table'][ $k ] ) ) { $c['notoptions'][ $k ] = true; return $d; }
		$c[ $k ] = $GLOBALS['table'][ $k ];
	}
	return $c[ $k ];
}
/** The INSERT has ON DUPLICATE KEY UPDATE, so it also succeeds when another request has just stored the name. */
function add_option( $k, $v = '', $deprecated = '', $autoload = null ) {
	if ( ! isset( $GLOBALS['cache']['notoptions'][ $k ] ) && false !== get_option( $k ) ) { return false; }
	statement();
	$GLOBALS['table'][ $k ] = $GLOBALS['cache'][ $k ] = $v;
	unset( $GLOBALS['cache']['notoptions'][ $k ] );
	return true;
}
function update_option( $k, $v, $autoload = null ) {
	$old = get_option( $k );
	if ( $v === $old ) { return false; }
	if ( false === $old ) { return add_option( $k, $v ); }
	statement();
	$GLOBALS['table'][ $k ] = $GLOBALS['cache'][ $k ] = $v;
	return true;
}
function wp_cache_delete( $k, $group = '' ) { unset( $GLOBALS['cache'][ $k ] ); return true; }
function wp_cache_get( $k, $group = '' ) { return $GLOBALS['cache'][ $k ] ?? false; }
function maybe_unserialize( $v ) { return $v; }
/** The database's named lock: a second request waits until the first frees it. */
class wpdb {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $last_result = array();
	public function prepare( $sql, ...$args ) { return array( $sql, $args[0] ); }
	public function get_var( $query ) {
		list( $sql, $name ) = $query;
		do { statement(); } while ( $GLOBALS['request'] !== ( $GLOBALS['locks'][ $name ] ?? $GLOBALS['request'] ) );
		if ( str_contains( $sql, 'RELEASE_LOCK' ) ) { unset( $GLOBALS['locks'][ $name ] ); } else { $GLOBALS['locks'][ $name ] = $GLOBALS['request']; }
		return '1';
	}
	/** One stored option, asked past the cache. */
	public function query( $query ) {
		statement();
		$this->last_result = isset( $GLOBALS['table'][ $query[1] ] ) ? array( (object) array( 'option_value' => $GLOBALS['table'][ $query[1] ] ) ) : array();
		return count( $this->last_result );
	}
}
$GLOBALS['wpdb'] = new wpdb();
function add_action() {}
function apply_filters( $hook, $v ) { return 'sn_owner_headers_sent' === $hook ? false : $v; }
function is_admin() { return true; }
function sanitize_text_field( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function wp_create_nonce( $a ) { return md5( $a ); }
function wp_verify_nonce( $n, $a ) { return $n === md5( $a ) ? 1 : false; }
function sn_credential( $k ) { return 'owner_key' === $k ? str_repeat( 'ab', 32 ) : ''; }

require __DIR__ . '/../inc/purge-ledger.php';
require __DIR__ . '/../inc/owner-identity-sign.php';
require __DIR__ . '/../inc/owner-devices.php';

/** Run two requests to their end. Bit n of $order says which one goes at turn n, over and over. */
function together( array $table, array $cookie, int $order, callable ...$acts ) {
	$GLOBALS['table'] = $table;
	$fibers = array_map( static fn( $act ) => new Fiber( $act ), $acts );
	$caches = array( array(), array() );
	for ( $turn = 0; $going = array_filter( $fibers, static fn( $f ) => ! $f->isTerminated() ); $turn = ( $turn + 1 ) % 8 ) {
		$me = $order >> $turn & 1;
		$me = isset( $going[ $me ] ) ? $me : 1 - $me;
		$GLOBALS['request'] = $me; $GLOBALS['cache'] = $caches[ $me ]; $_COOKIE = $cookie;
		$fibers[ $me ]->isStarted() ? $fibers[ $me ]->resume() : $fibers[ $me ]->start();
		$caches[ $me ] = $GLOBALS['cache'];
	}
	return $GLOBALS['table'];
}
/** In how many of the orders the result is not the expected one, or a lock stays behind. */
function wrong( callable $run ) {
	$wrong = 0;
	for ( $order = 0; $order < 256; $order++ ) { $wrong += $run( $order ) && array() === $GLOBALS['locks'] ? 0 : 1; }
	return $wrong;
}

$now = time();
$add = static fn( $who ) => static function () use ( $who ) { snt_purge_ledger_rows(); snt_purge_ledger_add( array( 'trigger' => $who ) ); };
foreach ( array( 'a stored ledger' => array( 'before' ), 'no ledger yet' => array() ) as $start => $had ) {
	$table = $had ? array( SNT_PURGE_LEDGER_OPTION => array( array( 'trigger' => 'before' ) ) ) : array();
	$n     = wrong( static function ( $order ) use ( $add, $table, $had ) {
		$rows = array_column( together( $table, array(), $order, $add( 'one' ), $add( 'two' ) )[ SNT_PURGE_LEDGER_OPTION ], 'trigger' );
		sort( $rows );
		return array_merge( $had, array( 'one', 'two' ) ) === $rows;
	} );
	ok( 0 === $n, "two purges, $start: the ledger holds both rows, whichever request goes first (not in $n of 256 orders)" );
}

$ids    = array( str_repeat( 'a', 16 ), str_repeat( 'b', 16 ), str_repeat( 'c', 16 ) );
$list   = array(
	SN_OWNER_DEVICES_OPT => array_map( static fn( $id ) => array( 'id' => $id, 'label' => $id[0], 'enrolled' => $now, 'last_seen' => $now ), $ids ),
	SN_OWNER_REVOKED_OPT => array( 'ids' => array( 'earlier' ), 'at' => 1 ),
);
$mine   = array( SN_OWNER_DEV_COOKIE => sn_owner_device_marker( sn_credential( 'owner_key' ), $ids[0], gmdate( 'Ymd', $now ) ) );
$enroll = static fn( $label ) => static function () use ( $label, $now ) { sn_owner_devices(); sn_owner_device_enroll( $label, $now ); };
foreach ( array( 'a stored list' => array( 'a', 'b', 'c' ), 'no list yet' => array() ) as $start => $had ) {
	$table = $had ? $list : array();
	$n     = wrong( static function ( $order ) use ( $table, $enroll, $had ) {
		$labels = array_column( together( $table, array(), $order, $enroll( 'one' ), $enroll( 'two' ) )[ SN_OWNER_DEVICES_OPT ], 'label' );
		sort( $labels );
		return array_merge( $had, array( 'one', 'two' ) ) === $labels;
	} );
	ok( 0 === $n, "two enrollments, $start: the list holds both devices (not in $n of 256 orders)" );
}

// The browser asking is device 0, so each request has read both lists before its turn.
$revoke = static fn( $i ) => static fn() => sn_owner_device_revoke( $i, wp_create_nonce( sn_owner_row_nonce_action( $i, $ids[ $i ] ) ), $now );
foreach ( array( 'a stored revoked list' => array( 'earlier' ), 'no revoked list yet' => array() ) as $start => $had ) {
	$table = $had ? $list : array( SN_OWNER_DEVICES_OPT => $list[ SN_OWNER_DEVICES_OPT ] );
	$n     = wrong( static function ( $order ) use ( $table, $mine, $ids, $revoke, $had ) {
		$t    = together( $table, $mine, $order, $revoke( 1 ), $revoke( 2 ) );
		$left = array_column( $t[ SN_OWNER_DEVICES_OPT ], 'id' );
		// A request that starts after the other has ended finds its row moved, and changes nothing.
		$all = array_merge( $left, $t[ SN_OWNER_REVOKED_OPT ]['ids'] );
		sort( $all );
		return count( $left ) < 3 && array_merge( $ids, $had ) === $all;
	} );
	ok( 0 === $n, "two revocations, $start: every id that left the list is on the revoked list (not in $n of 256 orders)" );
}

echo $out, "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
