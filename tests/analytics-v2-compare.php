<?php
/**
 * Standalone test: signal-noise/analytics-dual-write (inc/analytics-v2-compare.php)
 * answers from stored records and makes no live read.
 *
 * Run: php tests/analytics-v2-compare.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
const SN_ANALYTICS_DATASET = 'sn_pageviews';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
$GLOBALS['init'] = array(); $GLOBALS['ability'] = array(); $GLOBALS['live'] = 0;
function add_action( $hook, $cb ) { if ( 'wp_abilities_api_init' === $hook ) { $GLOBALS['init'][] = $cb; } }
function wp_register_ability( $slug, $args ) { $GLOBALS['ability'][ $slug ] = $args; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function sn_analytics_query( $sql ) { $GLOBALS['live']++; return array(); }
require __DIR__ . '/../inc/analytics-generation.php';
require __DIR__ . '/../inc/analytics-sampled-days.php';
require __DIR__ . '/../inc/analytics-v2-compare.php';
array_map( static fn( $cb ) => $cb(), $GLOBALS['init'] );
$a = $GLOBALS['ability']['signal-noise/analytics-dual-write'];

$verdict = array( 'ok' => true, 'day' => '2026-11-09', 'clean_from' => '2026-10-17', 'events_ok' => true, 'at' => 1, 'why' => 'x', 'frozen' => 1 );
$run     = array( 'at' => 5, 'outcome' => 'wrote' );
$GLOBALS['opt'] = array( SN_ANALYTICS_V2_VERIFIED_OPT => $verdict, SN_ANALYTICS_SAMPLED_RUN_OPT => $run );
$o = call_user_func( $a['execute_callback'], array() );
ok( array( 'verdict' => $verdict, 'sampled_days' => array( 'onset' => null, 'days' => array(), 'last_run' => $run ) ) === $o, 'the stored verdict and the stored sampled days, nothing else' );
ok( 0 === $GLOBALS['live'], 'no live read' );
ok( array_keys( $o ) === array_keys( $a['output_schema']['properties'] ), 'the output schema names exactly those two' );
ok( array() === $a['input_schema']['properties'] && false === $a['input_schema']['additionalProperties'], 'it takes no input' );
ok( false !== strpos( $a['description'], 'sn-metrics{analytics_summary}' ) && false === strpos( $a['description'], 'get-analytics-summary' ), 'the description sends an agent to the section the read door has, not to the retired tool' );
$GLOBALS['opt'] = array();
$o = call_user_func( $a['execute_callback'], array() );
ok( '{}' === json_encode( $o['verdict'] ) && 'never_ran' === $o['sampled_days']['last_run']['outcome'], 'nothing stored: an empty verdict object, and a run that never ran' );
ok( false !== strpos( $a['description'], 'ok with clean_from ' . SN_ANALYTICS_V2_FINAL['clean_from'] . ' and events_ok' ), 'and the description says what the reads follow then' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
