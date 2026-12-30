<?php
/**
 * Standalone test: the audit log's rows have an option of their own.
 *
 * Successful sign-ins and changes live in `sn_audit_events_v1`, which is not
 * loaded with every request; the counts of earlier versions stay in `sn_audit_log_v1`. The
 * first write after an update moves the rows an earlier version stored beside
 * the counters, and every reader shows each of them once, before and after.
 *
 * The options below follow core where it matters here: a read that fails looks
 * like a missing option and is remembered as missing, a write to an option
 * remembered as missing replaces the stored row, and a query that fails returns
 * false, with an error text or, when the connection is gone, without one. The
 * counters are among the options core holds from the start of a request.
 *
 * Run: php tests/audit-log-events.php
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
date_default_timezone_set( 'UTC' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

const COUNTERS = 'sn_audit_log_v1';
const EVENTS   = 'sn_audit_events_v1';

function fresh( array $stored = array() ) {
	$GLOBALS['db']          = array_map( 'serialize', $stored ); // what the table holds
	$GLOBALS['counts']      = array(); // the day counts, a row each
	$GLOBALS['none']        = array(); // core's notoptions
	$GLOBALS['autoload']    = array();
	$GLOBALS['writes']      = array();
	$GLOBALS['fail_read']   = '';
	$GLOBALS['fail_write']  = '';
	$GLOBALS['fail_direct'] = false;
	$GLOBALS['selects']     = 0;
	$GLOBALS['failing']     = array(); // the numbers of the SELECTs that fail
	$GLOBALS['error_text']  = 'no answer';
}
function delete_option( $k ) { unset( $GLOBALS['counts'][ $k ] ); return true; }
function select_fails() { return in_array( ++$GLOBALS['selects'], $GLOBALS['failing'], true ); }
function get_option( $k, $d = false ) {
	if ( isset( $GLOBALS['none'][ $k ] ) ) { return $d; }
	$fails = $k === $GLOBALS['fail_read'] || ( COUNTERS !== $k && select_fails() );
	if ( $fails || ! isset( $GLOBALS['db'][ $k ] ) ) { $GLOBALS['none'][ $k ] = true; return $d; }
	return unserialize( $GLOBALS['db'][ $k ] );
}
function update_option( $k, $v, $autoload = null ) {
	if ( get_option( $k, null ) === $v || $k === $GLOBALS['fail_write'] ) { return false; }
	if ( serialize( $v ) === ( $GLOBALS['db'][ $k ] ?? null ) ) { return false; } // an insert that changes no row
	unset( $GLOBALS['none'][ $k ] );
	$GLOBALS['db'][ $k ]       = serialize( $v );
	$GLOBALS['autoload'][ $k ] = $autoload;
	$GLOBALS['writes'][]       = $k;
	return true;
}
function wp_cache_delete( $key, $group = '' ) { if ( 'notoptions' === $key ) { $GLOBALS['none'] = array(); } return true; }
function maybe_unserialize( $v ) { return is_string( $v ) ? unserialize( $v ) : $v; }
require __DIR__ . '/lib/audit-counts-db.php';
$GLOBALS['wpdb'] = new class() {
	use Audit_Counts_Table;
	private $value     = null;
	public function query( $sql ) {
		$counted = $this->count_query( $sql );
		if ( null !== $counted ) { return $counted; }
		$fails            = $GLOBALS['fail_direct'] || select_fails();
		$this->last_error = $fails ? $GLOBALS['error_text'] : '';
		preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']+)'$/", $sql, $m );
		$this->value = $fails ? null : ( $GLOBALS['db'][ $m[1] ?? '' ] ?? null );
		return $fails ? false : (int) isset( $this->value );
	}
	public function get_var( $sql = null ) {
		if ( null !== $sql ) { $this->query( $sql ); }
		return $this->value;
	}
};
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t = 0 ) { return true; }
function wp_date( $f, $ts = null ) { return gmdate( $f, null === $ts ? time() : (int) $ts ); }
function sn_setting( $k, $d = null ) { return $d; }
function add_action() {}
function add_filter() {}
function wp_next_scheduled() { return true; }
$GLOBALS['wpdb']->store = 'counts';
function __( $s, $d = null ) { return $s; }
function get_user_by( $field, $value ) { return (object) array( 'user_login' => 'two' ); }

require dirname( __DIR__ ) . '/inc/audit-log.php';
require dirname( __DIR__ ) . '/inc/privacy-exporters.php';

function stored( $name, $key ) { return isset( $GLOBALS['db'][ $name ] ) ? ( unserialize( $GLOBALS['db'][ $name ] )[ $key ] ?? null ) : null; }
/** The names a reader shows, in the order they were made; a row shown twice shows in the count. */
function shown( array $rows, $key ) {
	$seen  = array_column( $rows, $key );
	$names = array_values( array_intersect( array( 'ana', 'bob', 'one', 'two', 'three', 'four', 'five', 'six', 'first', 'second', 'third' ), $seen ) );
	return implode( ',', $names ) . ( count( $names ) === count( $seen ) ? '' : ' in ' . count( $seen ) . ' rows' );
}
function users() { return shown( snt_audit_get_login_successes_impl( 90 ), 'user' ); }
function subjects() { return shown( snt_audit_get_changes_impl( 90 ), 'subject' ); }
function change( $ago, $subject ) { return array( 'ts' => time() - $ago, 'kind' => 'role_set', 'actor' => 'ana', 'subject' => $subject, 'detail' => '', 'high' => false ); }
/** The option an earlier version stored: counters and rows together. */
function together() {
	return array(
		'schema_version' => 1,
		'created_at'     => 1000,
		'counters'       => array( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) => array( 'login_failed' => 7 ) ),
		'login_success'  => array( array( 'ts' => time() - 300, 'user' => 'one' ), array( 'ts' => time() - 200, 'user' => 'two' ), array( 'ts' => time() - 100, 'user' => 'three' ) ),
		'changes'        => array( change( 90, 'first' ), change( 80, 'second' ) ),
	);
}
function lists_empty() { return array() === stored( COUNTERS, 'login_success' ) && array() === stored( COUNTERS, 'changes' ); }

echo "\nGroup: rows and counters are two options\n";
fresh();
snt_audit_record_login_success_impl( 1, 'ana' );
snt_audit_record_change_impl( 'role_set', 'bob', '', false, 'ana' );
$GLOBALS['writes'] = array();
for ( $i = 0; $i < 5; $i++ ) { snt_audit_increment_counter_impl( 'login_failed' ); }
ok( 'ana' === ( stored( EVENTS, 'login_success' )[0]['user'] ?? '' ) && 'bob' === ( stored( EVENTS, 'changes' )[0]['subject'] ?? '' ), 'the sign-in and the change are rows in the events option' );
ok( false === ( $GLOBALS['autoload'][ EVENTS ] ?? null ), 'the events option is not loaded with every request' );
ok( array() === $GLOBALS['writes'] && 5 === snt_audit_get_counters_impl( 1 )[0]['login_failed'], 'five counted requests are five, and write neither option' );
ok( empty( stored( COUNTERS, 'login_success' ) ) && empty( stored( COUNTERS, 'changes' ) ), 'the counters option holds no row' );
ok( 'ana' === users() && 'bob' === subjects(), 'both readers show them' );
fresh();
snt_audit_increment_counter_impl( 'login_failed' );
ok( ! isset( $GLOBALS['db'][ EVENTS ] ) && '' === users() && '' === subjects(), 'with no row yet, a count makes no events option and the readers are empty' );

echo "\nGroup: the first write after an update moves every row, once\n";
foreach ( array(
	'a count'    => array( static function () { snt_audit_increment_counter_impl( 'wp_login_404' ); }, 'one,two,three', 'first,second' ),
	'a sign-in'  => array( static function () { snt_audit_record_login_success_impl( 1, 'four' ); }, 'one,two,three,four', 'first,second' ),
	'a change'   => array( static function () { snt_audit_record_change_impl( 'role_set', 'third', '', false, 'ana' ); }, 'one,two,three', 'first,second,third' ),
	'the prune'  => array( 'snt_audit_prune_impl', 'one,two,three', 'first,second' ),
) as $what => $case ) {
	fresh( array( COUNTERS => together() ) );
	ok( 'one,two,three' === users() && 'first,second' === subjects(), "$what: before it, the readers show the rows where they are" );
	$case[0]();
	ok( $case[1] === implode( ',', array_column( (array) stored( EVENTS, 'login_success' ), 'user' ) ) && $case[2] === implode( ',', array_column( (array) stored( EVENTS, 'changes' ), 'subject' ) ), "$what: every row is in the events option, in order" );
	ok( lists_empty(), "$what: the counters option keeps the two lists, empty" );
	ok( true === ( $GLOBALS['autoload'][ COUNTERS ] ?? null ) && false === ( $GLOBALS['autoload'][ EVENTS ] ?? null ), "$what: the counters are loaded with every request, and the rows are not" );
	ok( 7 === ( stored( COUNTERS, 'counters' )[ gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ]['login_failed'] ?? 0 ) && 1000 === stored( COUNTERS, 'created_at' ), "$what: the counters and their start date are as they were" );
	snt_audit_increment_counter_impl( 'wp_login_404' );
	snt_audit_prune_impl();
	ok( $case[1] === users() && $case[2] === subjects(), "$what: a second and third run add and drop nothing" );
}
$old = together();
unset( $old['changes'] );
fresh( array( COUNTERS => $old ) );
snt_audit_increment_counter_impl( 'login_failed' );
ok( 'one,two,three' === users() && '' === subjects() && array() === stored( COUNTERS, 'login_success' ), 'an option from before changes were recorded moves its sign-ins' );

echo "\nGroup: a stored value that is no list\n";
$odd = array( 'login_success' => 'text', 'changes' => together()['changes'] );
ok( array( 'login_success' => array(), 'changes' => $odd['changes'] ) === snt_audit_event_lists( $odd ), 'it reads as an empty list, and the list beside it as it is' );
fresh( array( EVENTS => $odd, COUNTERS => array( 'login_success' => 'text', 'changes' => null ) + together() ) );
ok( '' === users() && 'first,second' === subjects(), 'the readers show the rows there are' );
snt_audit_record_login_success_impl( 1, 'four' );
ok( 'four' === users() && 'first,second' === subjects(), 'and the next sign-in is the first row of the list' );

echo "\nGroup: a move that is cut short\n";
fresh( array( COUNTERS => together() ) );
$GLOBALS['fail_write'] = EVENTS;
snt_audit_increment_counter_impl( 'login_failed' );
snt_audit_record_login_success_impl( 1, 'four' );
ok( 3 === count( (array) stored( COUNTERS, 'login_success' ) ) && 'one,two,three' === users() && 'first,second' === subjects(), 'when the events option cannot be written, the rows stay where they are and are shown' );
ok( 1 === snt_audit_get_counters_impl( 1 )[0]['login_failed'], 'and the count is still made' );
$GLOBALS['fail_write'] = COUNTERS;
snt_audit_record_login_success_impl( 1, 'four' );
ok( 3 === count( (array) stored( COUNTERS, 'login_success' ) ) && 'one,two,three,four' === users(), 'stopped after the events option is stored: each row is shown once' );
$GLOBALS['fail_write'] = '';
snt_audit_increment_counter_impl( 'login_failed' );
ok( lists_empty() && 'one,two,three,four' === users() && 'first,second' === subjects(), 'the next count finishes it' );
update_option( COUNTERS, together(), true );
ok( 'one,two,three,four' === users() && 'first,second' === subjects(), 'an older copy of the counters option written back later changes nothing a reader shows' );
snt_audit_increment_counter_impl( 'login_failed' );
ok( lists_empty() && 'one,two,three,four' === users(), 'and the next count empties its lists again' );

echo "\nGroup: an earlier version runs again after the move\n";
fresh( array( COUNTERS => together() ) );
snt_audit_increment_counter_impl( 'login_failed' );
$back                    = together(); // the lists it wrote back, and what it recorded since
$back['login_success'][] = array( 'ts' => time() - 5, 'user' => 'four' );
$back['changes'][]       = change( 5, 'third' );
update_option( COUNTERS, $back, true );
ok( 'one,two,three,four' === users() && 'first,second,third' === subjects(), 'the readers show its new rows, and the moved ones once' );
snt_audit_increment_counter_impl( 'login_failed' );
ok( lists_empty() && 4 === count( stored( EVENTS, 'login_success' ) ) && 3 === count( stored( EVENTS, 'changes' ) ) && 'one,two,three,four' === users(), 'the next count moves only those' );
fresh( array( EVENTS => array( 'login_success' => array(), 'changes' => array() ), COUNTERS => together() ) );
ok( 'one,two,three' === users() && 'first,second' === subjects(), 'an events option with no row yet hides none of them' );

echo "\nGroup: a read that fails never starts the rows again\n";
fresh( array( EVENTS => array( 'login_success' => array_merge( together()['login_success'], array( array( 'ts' => time() - 5, 'user' => 'four' ) ) ), 'changes' => together()['changes'] ) ) );
$GLOBALS['none']      = array();
$GLOBALS['fail_read'] = EVENTS;
ok( 'one,two,three,four' === users(), 'a reader asks the row itself before it calls the option missing' );
$GLOBALS['none'] = array();
snt_audit_record_login_success_impl( 1, 'five' );
$GLOBALS['fail_read'] = '';
$GLOBALS['none']      = array();
ok( 'one,two,three,four,five' === users() && 'first,second' === subjects(), 'a sign-in is added to the stored rows' );
$GLOBALS['none'][ EVENTS ] = true;
ok( snt_audit_update_events() && ! isset( $GLOBALS['none'][ EVENTS ] ), 'rows that stay as they are count as stored, and core finds the option again' );
$GLOBALS['fail_read']   = EVENTS;
$GLOBALS['fail_direct'] = true;
snt_audit_record_login_success_impl( 1, 'six' );
snt_audit_prune_impl();
ok( array( 'login_success' => array(), 'changes' => array() ) === snt_audit_get_events(), 'a reader then gets the two lists, empty' );
$GLOBALS['fail_read']   = '';
$GLOBALS['fail_direct'] = false;
$GLOBALS['none']        = array();
ok( 'one,two,three,four,five' === users() && 'first,second' === subjects(), 'when the database does not answer, nothing is written over them' );

echo "\nGroup: every SELECT failing in turn, one at a time and two in a row\n";
/** The names of the rows stored in either option. */
function everywhere() {
	$names = array();
	foreach ( array( EVENTS, COUNTERS ) as $option ) { $names = array_merge( $names, array_column( (array) stored( $option, 'login_success' ), 'user' ), array_column( (array) stored( $option, 'changes' ), 'subject' ) ); }
	return array_unique( $names );
}
$lists  = array_intersect_key( together(), array( 'login_success' => 1, 'changes' => 1 ) );
$states = array(
	array( COUNTERS => together() ), // before the move
	array( EVENTS => $lists, COUNTERS => array( 'login_success' => array(), 'changes' => array() ) + together() ), // after it
	array( EVENTS => $lists, COUNTERS => array( 'login_success' => array( array( 'ts' => time() - 5, 'user' => 'six' ) ), 'changes' => array( change( 5, 'third' ) ) ) + together() ), // after an earlier version ran again
);
foreach ( array(
	'a count'    => static function () { snt_audit_increment_counter_impl( 'wp_login_404' ); },
	'a sign-in'  => static function () { snt_audit_record_login_success_impl( 1, 'four' ); },
	'a change'   => static function () { snt_audit_record_change_impl( 'role_set', 'bob', '', false, 'ana' ); },
	'the prune'  => 'snt_audit_prune_impl',
	'an erasure' => static function () { sn_privacy_erase_login_audit( 'two@example.com' ); },
) as $what => $write ) {
	foreach ( array( 'with an error text' => 'no answer', 'without one' => '' ) as $how => $text ) {
		$gone   = array();
		$failed = 0;
		foreach ( $states as $state ) { foreach ( array( false, true ) as $remembered ) { foreach ( array( 1, 2 ) as $in_a_row ) {
			$first = 0;
			do {
				fresh( $state );
				if ( $remembered ) { $GLOBALS['none'][ EVENTS ] = true; }
				$before                = everywhere();
				$GLOBALS['error_text'] = $text;
				$GLOBALS['failing']    = range( ++$first, $first + $in_a_row - 1 );
				$write();
				$more               = $GLOBALS['selects'] >= $first;
				$failed            += (int) $more;
				$GLOBALS['failing'] = array();
				snt_audit_increment_counter_impl( 'login_failed' ); // Two writes that work, on what that one left.
				snt_audit_prune_impl();
				$gone = array_merge( $gone, array_diff( $before, everywhere(), 'an erasure' === $what ? array( 'two' ) : array() ) );
			} while ( $more );
		} } }
		ok( $failed > 0 && array() === $gone, "$what, $how: every stored row is still there" . ( $gone ? ': ' . count( $gone ) . ' gone' : '' ) );
	}
}

echo "\nGroup: retention and the two caps\n";
$aged                    = together();
$aged['login_success'][] = array( 'ts' => time() - 91 * DAY_IN_SECONDS, 'user' => 'old' );
$aged['changes'][]       = change( 91 * DAY_IN_SECONDS, 'old' );
$aged['counters']['2000-01-01'] = array( 'login_failed' => 1 );
fresh( array( COUNTERS => $aged ) );
ok( array( 'counter_buckets_dropped' => 1, 'login_rows_dropped' => 1, 'change_rows_dropped' => 1 ) === snt_audit_prune_impl(), 'the prune reports one day, one sign-in and one change dropped' );
ok( 3 === count( (array) stored( EVENTS, 'login_success' ) ) && 2 === count( (array) stored( EVENTS, 'changes' ) ) && ! isset( stored( COUNTERS, 'counters' )['2000-01-01'] ), 'what is inside the window stays' );
fresh( array( EVENTS => array( 'login_success' => $aged['login_success'], 'changes' => $aged['changes'] ) ) );
$GLOBALS['fail_write'] = EVENTS;
$dropped               = snt_audit_prune_impl();
ok( 0 === $dropped['login_rows_dropped'] && 0 === $dropped['change_rows_dropped'] && 4 === count( stored( EVENTS, 'login_success' ) ), 'a prune that could not be stored reports nothing dropped' );
fresh();
for ( $i = 0; $i <= SN_AUDIT_LOGIN_SUCCESS_CAP; $i++ ) { snt_audit_record_login_success_impl( 1, "u$i" ); }
for ( $i = 0; $i <= SN_AUDIT_CHANGES_CAP; $i++ ) { snt_audit_record_change_impl( 'role_set', "s$i", '', false, 'ana' ); }
ok( SN_AUDIT_LOGIN_SUCCESS_CAP === count( (array) stored( EVENTS, 'login_success' ) ) && 'u1' === ( stored( EVENTS, 'login_success' )[0]['user'] ?? '' ), 'one sign-in past the cap drops the oldest' );
ok( SN_AUDIT_CHANGES_CAP === count( (array) stored( EVENTS, 'changes' ) ) && 's1' === ( stored( EVENTS, 'changes' )[0]['subject'] ?? '' ), 'one change past the cap drops the oldest' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
