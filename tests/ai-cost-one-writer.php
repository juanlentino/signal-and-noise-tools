<?php
/**
 * Each figure an AI call adds to (the month's total, the total by feature, the
 * figures beside the budget, the call log and the Jev meter) is read, changed
 * and stored under the database's named lock, so calls that end together are
 * added one after another. The cost is added without the lock too.
 *
 * Run: php tests/ai-cost-one-writer.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'DB_NAME', 'site' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** The options table and its locks. $meanwhile: the option another call stores, and its value, while this one waits for that option's lock. $answers false: a read gets no answer. */
class wpdb {
	public $prefix = 'wp_', $options = 'wp_options', $last_error = '', $last_result = array();
	public $rows = array(), $log = array(), $given = '1', $meanwhile = null, $answers = true;
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function query( $q ) {
		$this->log[]       = 'read:' . $q[1][0];
		if ( ! $this->answers ) { $this->last_result = array(); return false; }
		$this->last_result = isset( $this->rows[ $q[1][0] ] ) ? array( (object) array( 'option_value' => $this->rows[ $q[1][0] ] ) ) : array();
		return count( $this->last_result );
	}
	public function get_var( $q = null ) {
		if ( null === $q ) { return $this->last_result[0]->option_value ?? null; }
		$get         = str_contains( $q[0], 'GET_LOCK' );
		$is          = static fn( $opt ) => 'snt_' . md5( "site|wp_|options|$opt" ) === $q[1][0];
		$opt         = $is( $this->meanwhile[0] ) ? $this->meanwhile[0] : 'other';
		$this->log[] = ( $get ? 'lock:' : 'unlock:' ) . $opt;
		if ( $get && 'other' !== $opt ) { $this->rows[ $opt ] = $this->meanwhile[1]; }
		return $get ? $this->given : '1';
	}
}
$wpdb = new wpdb();
$copy = array(); // What this request has read.
function maybe_unserialize( $v ) { return $v; }
function wp_cache_get() { return false; }
function wp_cache_delete( $k, $g = '' ) { unset( $GLOBALS['copy'][ $k ] ); return true; }
function get_option( $k, $d = false ) {
	global $wpdb, $copy;
	if ( ! isset( $copy[ $k ] ) && $wpdb->query( $wpdb->prepare( '', $k ) ) ) { $copy[ $k ] = $wpdb->get_var(); }
	return $copy[ $k ] ?? $d;
}
function update_option( $k, $v ) { global $wpdb, $copy; $wpdb->log[] = "write:$k"; $wpdb->rows[ $k ] = $copy[ $k ] = $v; return true; }
function sn_setting( $k, $d = null ) { return $d; }
function apply_filters( $h, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function __( $s ) { return $s; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }

require __DIR__ . '/../inc/ai-bootstrap.php';
require __DIR__ . '/../inc/ai-copilot-spend.php';
require __DIR__ . '/../inc/jev-meter.php';

$result = new class() { // A finished call: 1000 tokens in, 500 out.
	public function getTokenUsage() { return $this; }
	public function getPromptTokens() { return 1000; }
	public function getCompletionTokens() { return 500; }
};
$own   = static fn() => snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', $result );
$month = snt_ai_spend_month_key();
$cycle = sn_jev_cycle()['key'];
$row   = static fn( $n ) => array( 'requests' => $n, 'cached' => $n, 'failed' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cost' => 0.0 );
$sum   = static fn( $list ) => round( array_sum( (array) $list ), 6 );
// Each: its option, what is stored before, what the other call leaves, the call, how the figure reads, the figure with both.
$cases = array(
	'the month\'s total'       => array( SN_AI_SPEND_ROLLUP_OPT, array( $month => 1.0 ), array( $month => 1.5 ), $own, static fn( $v ) => $v[ $month ], 1.5035 ),
	'the total by feature'     => array( SN_AI_SPEND_FEATURE_OPT, array( $month => array( 'excerpt' => 1.0 ) ), array( $month => array( 'excerpt' => 1.0, 'insights' => 0.5 ) ), $own, static fn( $v ) => $sum( $v[ $month ] ), 1.5035 ),
	'a figure beside the budget' => array( SN_AI_OTHER_SPEND_OPT, array( $month => 1.0 ), array( $month => 1.5 ), static fn() => snt_ai_copilot_bump_month( SN_AI_OTHER_SPEND_OPT, 0.25 ), static fn( $v ) => $v[ $month ], 1.75 ),
	'the call log'             => array( SN_AI_USAGE_LOG_OPT, array( array( 'feature' => 'a' ) ), array( array( 'feature' => 'a' ), array( 'feature' => 'b' ) ), $own, static fn( $v ) => implode( ',', array_column( $v, 'feature' ) ), 'a,b,excerpt' ),
	'the Jev meter'            => array( SN_JEV_METER_OPTION, array( $cycle => array( 'notes' => $row( 1 ) ) ), array( $cycle => array( 'notes' => $row( 2 ) ) ), static fn() => sn_jev_meter_record( 'notes', 0, 0, true ), static fn( $v ) => $v[ $cycle ]['notes']['requests'], 3 ),
);
foreach ( $cases as $what => list( $opt, $before, $other, $call, $figure, $both ) ) {
	foreach ( array( '1' => 'the lock is given', '0' => 'the lock stays taken' ) as $given => $when ) {
		$copy        = array();
		$wpdb->rows  = array( $opt => $before );
		$wpdb->given = (string) $given;
		get_option( $opt ); // This request reads it before its call.
		$wpdb->log       = array();
		$wpdb->meanwhile = array( $opt, $other );
		$call();
		ok( $both === $figure( $wpdb->rows[ $opt ] ), "$what, $when after a wait: the call that ended meanwhile and this one are both in it" );
		$steps = (string) strstr( implode( ' ', $wpdb->log ), "lock:$opt" );
		$steps = implode( ' ', array_filter( explode( ' ', $steps ), static fn( $step ) => str_ends_with( $step, ":$opt" ) ) );
		ok( "lock:$opt read:$opt write:$opt" . ( '1' === (string) $given ? " unlock:$opt" : '' ) === $steps, "$what, $when: it is read and stored after the wait" . ( '1' === (string) $given ? ', then the lock is released' : '' ) );
	}
}

// Without an answer from the database, what is stored stays.
foreach ( array( 'the call log', 'the Jev meter' ) as $what ) {
	list( $opt, $before, , $call ) = $cases[ $what ];
	$copy            = array();
	$wpdb->rows      = array( $opt => $before );
	$wpdb->given     = '1';
	$wpdb->meanwhile = array( $opt, $before ); // No other call changes it.
	$wpdb->log       = array();
	$wpdb->answers   = false;
	$call();
	$wpdb->answers = true;
	ok( in_array( "read:$opt", $wpdb->log, true ) && ! in_array( "write:$opt", $wpdb->log, true ) && $before === $wpdb->rows[ $opt ], "$what, when the database does not answer: it is asked for, nothing is written and it stays as stored" );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
