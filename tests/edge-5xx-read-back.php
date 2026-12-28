<?php
/**
 * Tests: the stored 5xx rows are read back (issue #1002, 17.8.1).
 *
 * sn_edge_errors_dims() has written `err_path` (which URLs failed) and
 * `err_source` (who answered) into sn_edge_dims since 13.96.3, and nothing
 * read them: sn_edge_top_dim() was only ever asked for country, colo and
 * threat. So a steady ten 503s a day stayed unexplained while the datum that
 * names the responder sat unread in the table.
 *
 * Run: php tests/edge-5xx-read-back.php
 * @since 17.8.1
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$root = dirname( __DIR__ );
require_once __DIR__ . '/lib/inc-population.php'; // edge-rollup.php is read with its four parts files (split 2026-10-14).

// Stubs for what the extracted functions call.
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
function __( $s ) { return $s; }
$GLOBALS['e5r_calls'] = array();
function sn_edge_top_dim( $dim, $from, $to, $limit = 10 ) {
	$GLOBALS['e5r_calls'][] = array( $dim, $from, $to, $limit );
	$fx = array(
		'err_path'   => array( array( 'value' => '/wp-cron.php', 'requests' => 7, 'bytes' => 0 ), array( 'value' => '/feed/', 'requests' => 3, 'bytes' => 0 ) ),
		'err_source' => array( array( 'value' => 'edge=503 origin=503 cache=miss', 'requests' => 8, 'bytes' => 0 ), array( 'value' => 'edge=520 origin=- cache=miss', 'requests' => 2, 'bytes' => 0 ), array( 'value' => 'src=edgeWorkerFetch edge=503 origin=503 cache=miss', 'requests' => 5, 'bytes' => 0 ) ),
		'err_path_status' => array( array( 'value' => '520 dynamic /wp-json/wp/v2/posts', 'requests' => 5, 'bytes' => 0 ) ),
	);
	return $fx[ $dim ] ?? array();
}

/** Extract ONE function by balanced braces (needs no WordPress boot). */
function e5r_extract( $src, $name ) {
	$toks = token_get_all( $src );
	for ( $i = 0, $n = count( $toks ); $i < $n; $i++ ) {
		if ( ! is_array( $toks[ $i ] ) || T_FUNCTION !== $toks[ $i ][0] ) { continue; }
		$j = $i + 1;
		while ( $j < $n && is_array( $toks[ $j ] ) && T_WHITESPACE === $toks[ $j ][0] ) { $j++; }
		if ( ! is_array( $toks[ $j ] ) || $name !== $toks[ $j ][1] ) { continue; }
		$depth = 0; $started = false; $buf = '';
		for ( $k = $i; $k < $n; $k++ ) {
			$piece = is_array( $toks[ $k ] ) ? $toks[ $k ][1] : $toks[ $k ];
			$buf  .= $piece;
			if ( '{' === $piece ) { $depth++; $started = true; }
			elseif ( '}' === $piece ) { $depth--; if ( $started && 0 === $depth ) { break; } }
		}
		return $buf;
	}
	return '';
}

// 2026-10-12 re-measure: the two label functions live in inc/edge-error-labels.php.
// 2026-10-19: the probe split, self-contained, loaded whole.
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
require_once $root . '/inc/edge-error-probes.php';
// Its day reader asks the dims table; no probe rows here, so each day keeps its total.
if ( ! defined( 'SN_EDGE_DIMS_TABLE' ) ) { define( 'SN_EDGE_DIMS_TABLE', 'sn_edge_dims' ); }
if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
$GLOBALS['wpdb'] = new class() { public $prefix = 'wp_'; public function prepare( $q ) { return $q; } public function get_results( $q ) { return array(); } };
$roll = snt_test_edge_rollup_src() . (string) file_get_contents( $root . '/inc/edge-error-labels.php' );
foreach ( array( 'sn_edge_errors_dims', 'sn_edge_errors_reading', 'sn_edge_errors_range', 'sn_edge_error_source_label', 'sn_edge_error_asker_label', 'sn_edge_error_source_notes', 'sn_edge_error_asker', 'sn_edge_errors_days_shape', 'sn_edge_errors_asked_by_totals', 'sn_edge_errors_days_annotate', 'sn_edge_errors_paths_by_day_shape', 'sn_edge_errors_paths_by_day' ) as $name ) {
	$fn = e5r_extract( $roll, $name );
	ok( '' !== $fn, "$name() was extracted; if empty, every assertion below is vacuous" );
	eval( $fn ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only extraction.
}

echo "\nGroup 1: the responder, in words\n";
ok( '503 from the origin' === sn_edge_error_source_label( 'edge=503 origin=503 cache=miss' ), 'edge and origin agree: the origin failed' );
ok( false !== strpos( sn_edge_error_source_label( 'edge=520 origin=- cache=miss' ), 'Cloudflare itself' ), '`origin=-`: nothing upstream answered, Cloudflare did' );
ok( '502 at the edge, origin said 503' === sn_edge_error_source_label( 'edge=502 origin=503' ), 'a disagreement names both' );
ok( 'garbage' === sn_edge_error_source_label( 'garbage' ), 'an unrecognised value passes through rather than being guessed at' );

echo "\nGroup 2: the reading\n";
$GLOBALS['e5r_calls'] = array();
$r = sn_edge_errors_reading( 7, '2026-09-23' );
ok( '2026-09-17' === $r['from'] && '2026-09-23' === $r['to'], 'seven days ending today is 17..23 inclusive, not 16..23' );
ok( 10 === $r['total'], 'the total sums the responders (8 + 2)' );
ok( '/wp-cron.php' === $r['paths'][0]['value'] && 7 === $r['paths'][0]['requests'], 'paths come through with their counts' );
ok( '503 from the origin' === $r['sources'][0]['label'], 'each responder carries its plain-words label' );
$dims = array_column( $GLOBALS['e5r_calls'], 0 );
ok( in_array( 'err_path', $dims, true ) && in_array( 'err_source', $dims, true ), 'both stored dims are read, which is the whole fix' );
ok( '520 dynamic /wp-json/wp/v2/posts' === ( $r['paths_by_status'][0]['value'] ?? '' ) && in_array( 'err_path_status', $dims, true ), '#1006: the reading returns paths_by_status from its own dim' );
$r = sn_edge_errors_range( '2026-09-01', '2026-09-23' );
ok( '2026-09-01' === $r['from'], 'a panel can pass its own range straight through' );

echo "\nGroup 2b: which path got which status (#1006)\n";
$row  = function ( $path, $edge, $cache, $n = 3 ) { return array( 'count' => $n, 'dimensions' => array( 'clientRequestPath' => $path, 'edgeResponseStatus' => $edge, 'cacheStatus' => $cache ) ); };
$dims = sn_edge_errors_dims( array( $row( '/x', 520, 'dynamic' ), $row( '/x', 520, 'dynamic', 2 ), $row( '/x', 524, 'bypass' ) ) );
ok( 5 === ( $dims['err_path_status']['520 dynamic /x'] ?? null ), 'err_path_status is "<edge> <cache> <path>", summed like the other dims' );
ok( 3 === ( $dims['err_path_status']['524 bypass /x'] ?? null ), 'the same path under another status is its own row' );
$long = '/' . str_repeat( 'a', 300 );
$ps   = array_keys( sn_edge_errors_dims( array( $row( $long, 520, 'dynamic' ) ) )['err_path_status'] ?? array() )[0] ?? '';
ok( 160 === strlen( $ps ) && 0 === strpos( $ps, '520 dynamic /' ), 'an over-long path is cut at the column\'s 160 from the PATH end, the status prefix kept' );
ok( isset( $dims['err_path'] ) && isset( $dims['err_source'] ), 'the two existing dims are unchanged' );

echo "\nGroup 2c: per path, who asked and who answered (the break alert)\n";
$src  = function ( $path, $edge, $orig, $cache, $from, $n = 1 ) { return array( 'count' => $n, 'dimensions' => array( 'clientRequestPath' => $path, 'edgeResponseStatus' => $edge, 'originResponseStatus' => $orig, 'cacheStatus' => $cache, 'requestSource' => $from ) ); };
$pa   = sn_edge_errors_dims( array( $src( '/', 522, 0, 'dynamic', 'eyeball', 3 ), $src( '/', 503, 503, 'bypass', 'edgeWorkerFetch' ), $src( '/x', 503, 0, '', '' ), $src( '/x', 503, 0, '', 'something' ) ) )['err_path_asker'] ?? array();
ok( 3 === ( $pa['visitor 522 - dynamic /'] ?? null ) && 1 === ( $pa['worker 503 503 bypass /'] ?? null ), 'err_path_asker is "<asker> <edge> <origin> <cache> <path>": a visitor 522 the origin never answered, a Worker 503 the origin gave' );
ok( isset( $pa['unrecorded 503 - - /x'] ) && isset( $pa['other 503 - - /x'] ), 'no request source is unrecorded, any other source is other, an absent cache is "-"' );
$pl = array_keys( sn_edge_errors_dims( array( $src( $long, 522, 0, 'dynamic', 'eyeball' ) ) )['err_path_asker'] ?? array() )[0] ?? '';
ok( 160 === strlen( $pl ) && 0 === strpos( $pl, 'visitor 522 - dynamic /' ), 'an over-long path is cut at 160 from the PATH end, the prefix kept' );
$wide = sn_edge_errors_dims( array( $src( '/' . str_repeat( 'é', 300 ), 522, 0, 'dynamic', 'eyeball' ) ) );
ok( isset( $wide['err_path_status'][ '522 dynamic /' . str_repeat( 'é', 147 ) ], $wide['err_path_asker'][ 'visitor 522 - dynamic /' . str_repeat( 'é', 137 ) ] ), 'both values are cut at 160 characters, never inside one' );

echo "\nGroup 2d: each day's paths with who asked (local readers)\n";
$pbd = sn_edge_errors_paths_by_day_shape( array(
	'2026-10-08' => array(),
	'2026-10-09' => array( array( 'value' => 'visitor 522 - dynamic /', 'requests' => 3 ), array( 'value' => 'worker 503 503 bypass /notes/a b/', 'requests' => 1 ) ),
) );
ok( array( 'day' => '2026-10-08', 'stored' => false, 'paths' => null ) === $pbd[0], 'a day with no who-asked rows reads stored false and paths null, never an empty list that looks clean' );
ok( array( 'path' => '/', 'edge' => 522, 'origin' => '-', 'cache' => 'dynamic', 'asker' => 'visitor', 'requests' => 3 ) === $pbd[1]['paths'][0] && '/notes/a b/' === $pbd[1]['paths'][1]['path'], 'each path carries its status, who answered and who asked; a path with a space survives whole' );
$many = array(); foreach ( range( 1, 8 ) as $i ) { $many[] = array( 'value' => "visitor 503 - dynamic /p$i", 'requests' => 9 - $i ); }
ok( 5 === count( sn_edge_errors_paths_by_day_shape( array( '2026-10-09' => $many ) )[0]['paths'] ), 'five paths a day at most' );
$r = sn_edge_errors_range( '2026-10-08', '2026-10-09' );
ok( 2 === count( $r['paths_by_day'] ?? array() ) && in_array( 'err_path_asker', array_column( $GLOBALS['e5r_calls'], 0 ), true ), 'the range reading carries paths_by_day, one entry per day, from err_path_asker' );
$ee = (string) file_get_contents( $root . '/inc/abilities-edge-errors.php' );
ok( false === strpos( $ee, 'paths_by_day' ), 'the edge-errors ability (and so its remote twin) does not carry it: contract 14 unchanged' );

echo "\nGroup 3: every surface reads it\n";
$native  = (string) file_get_contents( $root . '/apps/sn-dashboard/parts/leaves/connections-cloudflare-errors.php' );
$monitor = (string) file_get_contents( $root . '/apps/sn-dashboard/parts/leaves/connections-cloudflare-monitor.php' );
$classic = (string) file_get_contents( $root . '/inc/edge-admin.php' );
$ability = (string) file_get_contents( $root . '/inc/abilities-cloudflare-status.php' );
ok( false !== strpos( $native, 'sn_edge_errors_reading(' ) && false !== strpos( $monitor, 'cloudflare_edge_errors_html( $code_list )' ), 'the native Edge section paints it, beside the status codes' );
ok( false !== strpos( $classic, 'sn_edge_errors_range( $from, $to )' ), 'the classic Edge panel paints it, over its own range' );
ok( false !== strpos( $ability, "'errors_5xx' => \$errors" ) && 2 === substr_count( $ability, "'errors_5xx' => \$errors" ), 'cloudflare-status carries it on BOTH returns, never_run included (the rollup does not depend on the monitor)' );
ok( false !== strpos( $ability, "'errors_5xx' => array( 'type'" ), 'and declares it in the output schema' );
ok( str_contains( $ability, 'blank when no such day is stored' ) && ! str_contains( $ability, 'one-shot' ), 'an empty honest_from is explained by what is stored' );

echo "\nGroup 4: Early Hints lookups are not errors (17.9.3)\n";
$ana_src = (string) file_get_contents( $root . '/inc/edge-analytics.php' );
$q_start = strpos( $ana_src, 'function sn_edge_errors_query' );
$q_body  = substr( $ana_src, $q_start, strpos( $ana_src, "\n}\n", $q_start ) - $q_start );
ok( false !== strpos( $q_body, 'requestSource_neq:"earlyHintsCache"' ), 'the 5xx query excludes Cloudflare\'s own Early Hints lookups (98% of stored 5xx on 2026-09-23)' );
ok( false !== strpos( $q_body, 'requestSource}' ), 'and asks for the request source, so what remains says who asked' );
ok( '520 from Cloudflare itself (the origin never answered), asked by a visitor' === sn_edge_error_source_label( 'src=eyeball edge=520 origin=- cache=none' ), 'a visitor\'s 5xx says so' );
ok( '503 from the origin, through a Worker (usually a visitor\'s request it forwarded)' === sn_edge_error_source_label( 'src=edgeWorkerFetch edge=503 origin=503' ), 'a Worker-forwarded 5xx names the path, not "a Worker" (rights-signals forwards every page, 18.7.0)' );
ok( false !== strpos( $q_body, 'requestSource_neq:"edgeWorkerCacheAPI"' ) && false !== strpos( $q_body, 'AND:[{requestSource_neq:"earlyHintsCache"},{requestSource_neq:"edgeWorkerCacheAPI"}]' ), 'the 5xx query also excludes a Worker\'s Cache API lookups (31 of 93 "worker" 5xx on 2026-09-23), with AND over the proven neq' );
ok( 1 === substr_count( $q_body, 'requestSource_neq:"earlyHintsCache"' ), 'the Early Hints exclusion appears once, inside the AND (a duplicate filter key would be a GraphQL refusal)' );
ok( '504 from Cloudflare itself (the origin never answered), a Worker\'s cache lookup, no request made' === sn_edge_error_source_label( 'src=edgeWorkerCacheAPI edge=504 origin=- cache=miss' ), 'a Cache API row stored before 18.7.0 says what it was' );
ok( 'asked by other' === sn_edge_error_asker_label( 'other' ), 'any other source is named as Cloudflare gave it' );
ok( '504 from Cloudflare itself (the origin never answered)' === sn_edge_error_source_label( 'edge=504 origin=- cache=miss' ), 'a row stored before 17.9.3 (no src) reads as it did' );
$roll_src = snt_test_edge_rollup_src();
ok( false !== strpos( $roll_src, 'update_option( SN_EDGE_ERRORS_QUERY_OPT' ) && false !== strpos( $roll_src, "'query'       => function_exists( 'get_option' ) ? get_option( SN_EDGE_ERRORS_QUERY_OPT" ), 'the query\'s outcome is kept and read back, so a refused query is "not read", never "no errors"' );

echo "\nGroup 5: one row per day, and who asked (18.2.0)\n";
ok( 'visitor' === sn_edge_error_asker( 'src=eyeball edge=520 origin=- cache=none' ), 'eyeball is a visitor' );
ok( 'worker' === sn_edge_error_asker( 'src=edgeWorkerFetch edge=503 origin=503' ), 'edgeWorker* is a Worker' );
ok( 'other' === sn_edge_error_asker( 'src=somethingNew edge=500 origin=500' ), 'any other source is other, never guessed into a bucket' );
ok( 'unrecorded' === sn_edge_error_asker( 'edge=504 origin=- cache=miss' ), 'no src (stored before 17.9.3) is unrecorded: the pre-filter leftover' );
$shape = sn_edge_errors_days_shape( array(
	array( 'day' => '2026-09-22', 'value' => 'edge=504 origin=- cache=miss', 'requests' => 5000 ),
	array( 'day' => '2026-09-24', 'value' => 'src=eyeball edge=520 origin=- cache=none', 'requests' => 3 ),
	array( 'day' => '2026-09-24', 'value' => 'src=edgeWorkerFetch edge=503 origin=503', 'requests' => 2 ),
	array( 'day' => '2026-09-24', 'value' => 'src=somethingNew edge=500 origin=500', 'requests' => 4 ),
	array( 'day' => '2026-09-30', 'value' => 'src=eyeball edge=500 origin=500', 'requests' => 99 ),
), '2026-09-22', '2026-09-24' );
ok( 3 === count( $shape ), 'every day in the range is present' );
ok( array( '2026-09-22', '2026-09-23', '2026-09-24' ) === array_column( $shape, 'day' ), 'oldest first' );
ok( 0 === $shape[1]['total'], 'a day with nothing stored reads 0 instead of vanishing' );
ok( 5000 === $shape[0]['unrecorded'] && 5000 === $shape[0]['total'], 'the pre-filter day is all unrecorded' );
ok( 3 === $shape[2]['visitor'] && 2 === $shape[2]['worker'] && 4 === $shape[2]['other'], 'the post-filter day splits by who asked' );
// 2026-11-09: a Worker's row is usually a visitor's failure seen again (its
// own request for it), so the total counts visitors; who asked keeps the rest.
ok( 3 === $shape[2]['total'], 'the total is what visitors asked for: the Worker and other rows are who asked only' );
ok( 5003 === array_sum( array_column( $shape, 'total' ) ), 'a row outside the range is dropped, not folded into an edge day' );
ok( array() === sn_edge_errors_days_shape( array(), '2026-09-24', '2026-09-22' ), 'an inverted range is empty, never a runaway loop' );
ok( array( 'visitor' => 3, 'worker' => 2, 'other' => 4, 'unrecorded' => 5000 ) === sn_edge_errors_asked_by_totals( $shape ), 'the window totals sum the days' );

$r = sn_edge_errors_range( '2026-09-17', '2026-09-23' );
ok( array() === $r['days'] && 10 === $r['total'], 'without the day reader, total falls back to the responders a visitor (or an unrecorded source) asked: the Worker\'s 5 are not counted' );
if ( ! function_exists( 'sn_edge_errors_days' ) ) { // Conditional, so it is NOT hoisted above Group 2's no-reader assertions.
	function sn_edge_errors_days( $from, $to ) {
		return sn_edge_errors_days_shape( array(
			array( 'day' => $from, 'value' => 'edge=504 origin=- cache=miss', 'requests' => 40 ),
			array( 'day' => $to, 'value' => 'src=eyeball edge=520 origin=- cache=none', 'requests' => 2 ),
		), $from, $to );
	}
}
$r = sn_edge_errors_range( '2026-09-17', '2026-09-23' );
ok( 7 === count( $r['days'] ), 'the reading carries one row per day of the window' );
ok( 42 === $r['total'], 'total is the full sum of the days, not the top ten responders\' share' );
ok( 2 === $r['asked_by']['visitor'] && 40 === $r['asked_by']['unrecorded'], 'and says who asked over the window' );

echo "\nGroup 6: every day says whether it was read (18.3.0)\n";
$days6 = sn_edge_errors_days_shape( array(), '2026-09-20', '2026-09-24' );
$ann   = sn_edge_errors_days_annotate( $days6, array( '2026-09-21' => '', '2026-09-22' => 'field refused' ), '2026-09-24' );
$by    = array_column( $ann, 'read', 'day' );
ok( 'untracked' === $by['2026-09-20'], 'a day older than the bookkeeping is untracked, not "clean"' );
ok( 'read' === $by['2026-09-21'], 'a day the query answered for is read' );
ok( 'failed' === $by['2026-09-22'], 'a refused day is failed: its 0 means NOT read' );
ok( 'pending' === $by['2026-09-23'], 'yesterday before the daily rollup is pending: its 0 means not yet' );
ok( 'pending' === $by['2026-09-24'], 'today is pending' );
ok( 'read' === sn_edge_errors_days_annotate( $days6, array( '2026-09-23' => '' ), '2026-09-24' )[3]['read'], 'once the rollup covers yesterday, it reads as read' );
ok( 0 === $ann[1]['total'] && 'read' === $ann[1]['read'], 'annotation never touches the counts' );
$r6 = sn_edge_errors_range( '2026-09-17', '2026-09-23' );
ok( isset( $r6['days'][0]['read'] ), 'the reading stamps every day row' );
$roll6 = snt_test_edge_rollup_src();
ok( 1 === substr_count( $roll6, 'sn_edge_errors_mark_read( $snap, (string) $err_q );' ), 'the rollup marks the day it read, on every run, success or refusal' );

// 2026-10-12 re-measure: the Measurement leaf reads SHORT labels (no
// parenthetical) and says the parentheticals once, as a legend; the full
// labels the abilities read are unchanged.
ok( '503 from Cloudflare itself' === sn_edge_error_source_label( 'edge=503 origin=- cache=miss', true ) && '503 from Cloudflare itself (the origin never answered)' === sn_edge_error_source_label( 'edge=503 origin=- cache=miss' ), 'short: "from Cloudflare itself" without its parenthetical; the full label keeps it' );
ok( '503 from the origin, through a Worker' === sn_edge_error_source_label( 'src=edgeWorkerFetch edge=503 origin=503 cache=miss', true ) && false !== strpos( sn_edge_error_source_label( 'src=edgeWorkerFetch edge=503 origin=503 cache=miss' ), '(usually a visitor\'s request it forwarded)' ), 'short: "through a Worker" without its parenthetical' );
ok( array( 'cf' => 'From Cloudflare itself: the origin never answered.', 'worker' => 'Through a Worker: usually a visitor’s request it forwarded.' ) === sn_edge_error_source_notes( 'src=edgeWorkerFetch edge=503 origin=- cache=miss' ) && array() === sn_edge_error_source_notes( 'src=edgeWorkerCacheAPI edge=503 origin=503 cache=hit' ) && array() === sn_edge_error_source_notes( 'src=eyeball edge=503 origin=503' ), 'the notes name only what a row leaves out: a Worker cache lookup and an origin answer need none' );
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
