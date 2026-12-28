<?php
/**
 * What counts toward the month's AI budget.
 *
 *   - A call of a model with no known price counts at the highest rate in the
 *     price table; the usage summary still counts it as unpriced.
 *   - A dated model id without a price of its own has the price of the same id
 *     without the date.
 *   - The month's total is added to as it is stored at that moment. When the
 *     database does not answer, the copy in hand is added to; without a copy
 *     nothing is written.
 *   - The Copilot, Agents and Other figures beside the budget are added to as
 *     they are stored too, and no stored month of theirs gets smaller.
 *
 * Run: php tests/ai-month-budget.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function near( $a, $b ) { return abs( (float) $a - (float) $b ) < 1e-9; }

function add_action() {}
function add_filter() {}
function apply_filters( $h, $v ) { return $v; }
function wp_date( $f ) { return gmdate( $f ); }
function __( $s, $d = null ) { return $s; }
// The option store as core has it: the table, the copy this request holds, and
// the names core takes for absent, among them one whose read did not answer.
$GLOBALS['__db'] = $GLOBALS['__copy'] = $GLOBALS['__absent'] = array();
$GLOBALS['wpdb'] = new class() {
	public $options = 'wp_options', $last_error = '', $reads = 0, $missed = 0, $silent = array(), $says = 'no answer', $gives = false;
	private $value;
	public function prepare( $sql, $name ) { return str_replace( '%s', "'$name'", $sql ); }
	/** The reads at the positions in $silent get no answer. */
	public function query( $sql ) {
		$this->last_error = '';
		$this->value      = null;
		if ( in_array( ++$this->reads, $this->silent, true ) ) { ++$this->missed; $this->last_error = $this->says; return $this->gives; }
		preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '(\\w+)' LIMIT 1$/", $sql, $m );
		if ( ! array_key_exists( $m[1], $GLOBALS['__db'] ) ) { return 0; }
		$v           = $GLOBALS['__db'][ $m[1] ];
		$this->value = is_array( $v ) ? serialize( $v ) : $v;
		return 1;
	}
	public function get_var() { return $this->value; } // Without a query: from the last result.
};
function maybe_unserialize( $v ) { return is_string( $v ) && 0 === strpos( $v, 'a:' ) ? unserialize( $v ) : $v; }
function get_option( $k, $d = false ) {
	global $wpdb;
	if ( isset( $GLOBALS['__absent'][ $k ] ) ) { return $d; }
	if ( ! array_key_exists( $k, $GLOBALS['__copy'] ) ) {
		if ( ! $wpdb->query( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", $k ) ) ) { $GLOBALS['__absent'][ $k ] = true; return $d; }
		$GLOBALS['__copy'][ $k ] = maybe_unserialize( $wpdb->get_var() );
	}
	return $GLOBALS['__copy'][ $k ];
}
function update_option( $k, $v, $a = null ) {
	if ( $v === get_option( $k ) ) { return false; }
	$GLOBALS['__db'][ $k ] = $GLOBALS['__copy'][ $k ] = $v;
	unset( $GLOBALS['__absent'][ $k ] );
	return true;
}
function wp_cache_delete( $k, $g = '' ) { if ( 'options' === $g ) { unset( $GLOBALS['__copy'][ $k ] ); } return true; }

require_once __DIR__ . '/../inc/ai-model-prices.php';
require_once __DIR__ . '/../inc/ai-bootstrap.php';

/** A finished call: tokens in, tokens out, the model that served it. */
function call( $in, $out, $served ) {
	return new class( $in, $out, $served ) {
		private $n;
		public function __construct( ...$n ) { $this->n = $n; }
		public function getTokenUsage() { return $this; }
		public function getModelMetadata() { return $this; }
		public function getPromptTokens() { return $this->n[0]; }
		public function getCompletionTokens() { return $this->n[1]; }
		public function getTotalTokens() { return $this->n[0] + $this->n[1]; }
		public function getId() { return $this->n[2]; }
	};
}
$reset = static function () { $GLOBALS['__db'] = $GLOBALS['__copy'] = $GLOBALS['__absent'] = $GLOBALS['wpdb']->silent = array(); };
$store = static function ( $k, $v ) { $GLOBALS['__db'][ $k ] = $v; unset( $GLOBALS['__copy'][ $k ], $GLOBALS['__absent'][ $k ] ); }; // In the table, not read yet.

// ── A model with no known price ──
$pricing = snt_ai_model_pricing();
$top_in  = max( array_column( $pricing, 'in' ) );
$top_out = max( array_column( $pricing, 'out' ) );
$at_top  = ( 1000 * $top_in + 500 * $top_out ) / 1e6;
ok( ! isset( $pricing['gemini-2.5-pro'] ) && $at_top > 0, 'the fixture: a built-in model with no single price' );

$label = 'Calls of a model with no known price count toward the monthly budget at the highest price in the built-in table.';
snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', call( 0, 0, 'claude-haiku-4-5' ) );
ok( false === strpos( sn_ai_prices_status_line(), $label ), 'the budget screens say nothing about unknown prices while every call has one' );
$reset();
snt_ai_record_usage( 'alt_text', 'gemini-2.5-pro', call( 1000, 500, 'gemini-2.5-pro' ) );
ok( near( snt_ai_spend_this_month(), $at_top ), sprintf( 'its call counts toward the month at the highest rate in the table: $%s', $at_top ) );
ok( near( array_sum( snt_ai_spend_this_month_by_feature() ), snt_ai_spend_this_month() ) && isset( snt_ai_spend_this_month_by_feature()['alt_text'] ), 'under its feature too, so the features add up to the total' );
$s = snt_ai_usage_summary( 30 );
ok( 1 === $s['cost_unpriced_calls'] && 0.0 === $s['cost'] && 1500 === $s['total'], 'the usage summary says its price is unknown: one unpriced call, its tokens, no dollars' );
ok( false !== strpos( sn_ai_prices_status_line(), $label ), 'the budget screens say how such a call is counted' );
$store( SN_AI_PRICES_OPT, array( 'fetched' => time(), 'prices' => array() ) );
ok( false !== strpos( sn_ai_prices_status_line(), $label ), 'also while the public list is read' );
ok( 0.0 === snt_ai_estimate_cost( 'gemini-2.5-pro', 1000, 500 ), 'and an estimate for it alone is still none' );

snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', call( 1000, 500, 'claude-haiku-4-5' ) );
ok( near( snt_ai_spend_this_month(), $at_top + 0.0035 ), 'a model with a price counts at its own' );
snt_ai_record_usage( 'excerpt', '', call( 1000, 500, '' ) );
ok( near( snt_ai_spend_this_month(), 2 * $at_top + 0.0035 ), 'a call that names no model counts like one without a price' );
snt_ai_record_usage( 'excerpt', 'gemini-2.5-pro', call( 0, 0, 'gemini-2.5-pro' ) );
ok( near( snt_ai_spend_this_month(), 2 * $at_top + 0.0035 ), 'a call that reports no tokens adds nothing' );

$reset();
$GLOBALS['__db'][ SN_AI_PRICES_OPT ] = array( 'fetched' => time(), 'prices' => array( 'claude-new' => array( 'in' => 499.0, 'out' => 499.0 ) ) );
snt_ai_record_usage( 'alt_text', 'gemini-2.5-pro', call( 1000, 500, 'gemini-2.5-pro' ) );
ok( near( snt_ai_spend_this_month(), $at_top ), 'the highest rate is the table\'s: a price read from the public list does not set it' );

$reset();
$GLOBALS['__db'][ SN_AI_SPEND_ROLLUP_OPT ] = array( snt_ai_spend_month_key() => 1.25 );
snt_ai_usage_summary( 30 );
ok( 1.25 === snt_ai_spend_this_month(), 'a total stored earlier in the month stays what it is until the next call' );

// ── A dated model id ──
$dated = 'claude-haiku-4-5-20251001';
$reset();
snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', call( 3000, 500, $dated ) );
ok( ! isset( $pricing[ $dated ] ) && near( snt_ai_spend_this_month(), 0.0055 ), 'a dated id without a price of its own counts at the price of the same id without the date' );
$s = snt_ai_usage_summary( 30 );
ok( near( $s['cost'], 0.0055 ) && near( $s['by_feature']['excerpt']['cost'], 0.0055 ) && 0 === $s['cost_unpriced_calls'], 'and the usage summary has the same dollars for it' );
$store( SN_AI_PRICES_OPT, array( 'fetched' => time(), 'prices' => array( $dated => array( 'in' => 2.0, 'out' => 8.0 ) ) ) );
ok( near( snt_ai_estimate_cost( $dated, 3000, 500 ), 0.01 ) && near( snt_ai_usage_summary( 30 )['cost'], 0.01 ), 'a dated id with a price of its own counts at that price' );
ok( 0.0 === snt_ai_estimate_cost( 'gemini-2.5-pro-20270101', 3000, 500 ), 'a dated id has no price when the id without the date has none' );
ok( 0.0 === snt_ai_estimate_cost( 'claude-haiku-4-5-2025', 3000, 500 ) && 0.0 === snt_ai_estimate_cost( 'claude-20251001-haiku-4-5', 3000, 500 ), 'the date is eight digits at the end of the id' );

// ── Two requests at once ──
$other = static function ( $opt, $value ) { $GLOBALS['__db'][ $opt ] = $value; }; // Another request stores; this one keeps its copy.
$month = snt_ai_spend_month_key();
$reset();
$GLOBALS['__db'][ SN_AI_SPEND_ROLLUP_OPT ]  = array( $month => 1.0 );
$GLOBALS['__db'][ SN_AI_SPEND_FEATURE_OPT ] = array( $month => array( 'excerpt' => 1.0 ) );
snt_ai_spend_this_month();            // The budget check before the call.
snt_ai_spend_this_month_by_feature();
$other( SN_AI_SPEND_ROLLUP_OPT, array( $month => 1.5 ) );
$other( SN_AI_SPEND_FEATURE_OPT, array( $month => array( 'excerpt' => 1.0, 'insights' => 0.5 ) ) );
snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', call( 1000, 500, 'claude-haiku-4-5' ) );
ok( near( $GLOBALS['__db'][ SN_AI_SPEND_ROLLUP_OPT ][ $month ], 1.5035 ), 'a call that ended meanwhile stays in the total' );
$by = $GLOBALS['__db'][ SN_AI_SPEND_FEATURE_OPT ][ $month ];
ok( near( $by['insights'] ?? 0, 0.5 ) && near( $by['excerpt'], 1.0035 ), 'and in the total by feature' );
$GLOBALS['__db'][ SN_AI_SPEND_ROLLUP_OPT ] = 'damaged';
snt_ai_record_usage( 'excerpt', 'claude-haiku-4-5', call( 1000, 500, 'claude-haiku-4-5' ) );
ok( near( snt_ai_spend_this_month(), 0.0035 ), 'a value that is not a list starts a new one' );

// ── A database that does not answer ──
$stored = array(
	array( '2026-01' => 11.5, '2026-02' => 12.25, $month => 18.4 ),
	array( '2026-01' => array( 'insights' => 11.5 ), '2026-02' => array( 'insights' => 4.25, 'alt_text' => 8.0 ), $month => array( 'insights' => 10.0, 'alt_text' => 8.4 ) ),
);
// Three months are stored, in the total and by feature. A warm cache has read them, a cold one has not.
$from = static function ( $cache ) use ( $reset, $stored ) {
	$reset();
	$GLOBALS['__db'] = array( SN_AI_SPEND_ROLLUP_OPT => $stored[0], SN_AI_SPEND_FEATURE_OPT => $stored[1] );
	if ( 'warm' === $cache ) { snt_ai_spend_this_month(); snt_ai_spend_this_month_by_feature(); }
};
// The budget check and one call of $0.0035; the reads at these positions get no answer. Returns both lists as stored then.
$call = static function ( array $silent = array(), $says = 'no answer' ) use ( $wpdb ) {
	$wpdb->reads = $wpdb->missed = 0; $wpdb->silent = $silent; $wpdb->says = $says;
	snt_ai_spend_this_month();
	snt_ai_record_usage( 'insights', 'claude-haiku-4-5', call( 1000, 500, 'claude-haiku-4-5' ) );
	$wpdb->silent = array();
	return array( $GLOBALS['__db'][ SN_AI_SPEND_ROLLUP_OPT ], $GLOBALS['__db'][ SN_AI_SPEND_FEATURE_OPT ] );
};
$less  = static function ( $is, $was ) use ( &$less ) { // Whether a month or a feature is missing or smaller.
	foreach ( $was as $k => $v ) {
		if ( ! isset( $is[ $k ] ) || ( is_array( $v ) ? $less( $is[ $k ], $v ) : $is[ $k ] < $v ) ) { return true; }
	}
	return false;
};
$added = static function ( $is, $was ) use ( $less, $month ) { // One call more in both lists, and nothing smaller.
	return ! $less( $is, $was ) && near( $is[0][ $month ], $was[0][ $month ] + 0.0035 ) && near( $is[1][ $month ]['insights'], $was[1][ $month ]['insights'] + 0.0035 );
};
foreach ( array( 'warm', 'cold' ) as $cache ) {
	$from( $cache );
	ok( $added( $call(), $stored ), "$cache cache: a call adds its cost to the stored months" );
	$reads = $wpdb->reads;
	foreach ( array( 1 => 'one read', 2 => 'two reads in a row' ) as $width => $what ) {
		$bad = array();
		for ( $i = 1; $i <= $reads; $i++ ) {
			$from( $cache );
			$is = $call( range( $i, $i + $width - 1 ) );
			if ( ! $wpdb->missed || $less( $is, $stored ) || ! $added( $call(), $is ) ) { $bad[] = $i; }
		}
		ok( array() === $bad, "$cache cache, $what of a call without an answer: no month and no feature gets smaller, and the next call adds to them" . ( $bad ? '. Not so from read ' . implode( ', ', $bad ) : '' ) );
	}
}
$from( 'warm' );
ok( $added( $call( range( 1, 99 ) ), $stored ), 'no read has an answer: the cost is added to the copy in hand' );
$from( 'cold' );
ok( $stored === $call( range( 1, 99 ) ), 'no read has an answer and there is no copy: nothing is written' );
$from( 'cold' );
ok( $stored === $call( range( 1, 99 ), '' ), 'a connection that is gone names no error: nothing is written then either' );
$wpdb->gives = 0; // No rows, and an error beside them.
$from( 'cold' );
ok( $stored === $call( range( 1, 99 ) ), 'an answer of no rows that comes with an error is no answer: nothing is written' );
$from( 'warm' );
ok( $added( $call( range( 1, 99 ) ), $stored ), 'and with a copy in hand the cost is added to the copy' );
$wpdb->gives = false;
$bad = array();
foreach ( range( 1, 4 ) as $i ) {
	$from( 'warm' );
	$other( SN_AI_SPEND_ROLLUP_OPT, array( $month => 19.0 ) + $stored[0] );
	if ( ! near( $call( array( $i ) )[0][ $month ], 19.0035 ) || ! $wpdb->missed ) { $bad[] = $i; }
}
ok( array() === $bad, 'a call that ended meanwhile stays in the total when one read has no answer' );
$from( 'warm' );
$GLOBALS['__db'] = array();
ok( array( array( $month => 0.0035 ), array( $month => array( 'insights' => 0.0035 ) ) ) === $call(), 'lists that are no longer stored start anew' );

// ── The Copilot, Agents and Other figures beside the budget ──
require_once __DIR__ . '/../inc/ai-copilot-spend.php';
// This request holds a copy from before another one stored more; the reads at these positions get no answer. Returns the list as stored then.
$bucket = static function ( $delta, array $silent = array() ) use ( $reset, $store, $other, $wpdb, $month ) {
	$reset();
	$store( SN_AI_OTHER_SPEND_OPT, array( $month => 1 ) );
	get_option( SN_AI_OTHER_SPEND_OPT );
	$other( SN_AI_OTHER_SPEND_OPT, array( '2020-01' => 2, $month => 6 ) );
	$wpdb->reads  = 0;
	$wpdb->silent = $silent;
	snt_ai_copilot_bump_month( SN_AI_OTHER_SPEND_OPT, $delta );
	return $GLOBALS['__db'][ SN_AI_OTHER_SPEND_OPT ];
};
ok( array( '2020-01' => 2, $month => 6.5 ) === $bucket( 0.5 ), 'a call beside the budget adds its cost to the months as they are stored' );
ok( array( '2020-01' => 2, $month => 7 ) === $bucket( 1 ), 'and one without a price adds one to the count, still an int' );
$bad = array();
foreach ( range( 1, 4 ) as $i ) {
	foreach ( range( 1, 4 ) as $width ) {
		$is = $bucket( 0.5, range( $i, $i + $width - 1 ) );
		if ( 2 !== ( $is['2020-01'] ?? null ) || $is[ $month ] < 6 ) { $bad[] = "$i to " . ( $i + $width - 1 ); }
	}
}
ok( array() === $bad, 'whichever of its reads get no answer, no stored month gets smaller' . ( $bad ? '. Not so without reads ' . implode( ', ', $bad ) : '' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
