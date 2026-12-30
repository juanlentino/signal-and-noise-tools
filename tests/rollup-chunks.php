<?php
/**
 * The statements the eight rollup writers send, and what a failed one leaves.
 *
 * The writers run for real over a $wpdb that records what it is sent, and the
 * expected statements are written out. Rows without doubles go out as they came;
 * in seven of the writers, rows the table reads as one key go out as one row with
 * their sum, in each statement that has a place for one of them. WordPress's own
 * remove_accents() folds, on a site whose language is German.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/rollup-chunks.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'DAY_IN_SECONDS', 86400 );

$formatting = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) ) . '/formatting.php';
if ( ! is_file( $formatting ) ) {
	echo "FAIL: core's formatting.php is not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n";
	echo "Result: 0 passed, 1 failed.\n";
	exit( 1 );
}
require $formatting;
function wp_is_valid_utf8( $s ) { return mb_check_encoding( $s, 'UTF-8' ); }
function get_locale() { return 'de_DE'; }
function add_action() {}
function get_option( $k, $d = false ) { return $d; }
function update_option() { return true; }

$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_'; public $last_error = ''; public $sent = array(); public $fail = 0; // $fail: the place of the statement that fails.
	public function prepare( $q, $a ) { return vsprintf( str_replace( '%s', "'%s'", $q ), $a ); }
	public function query( $q ) { $this->sent[] = $q; $bad = count( $this->sent ) === $this->fail; $this->last_error = $bad ? 'Lost connection' : ''; return $bad ? false : 1; }
};
foreach ( array( 'analytics-rollup', 'analytics-dims', 'analytics-pageroles', 'analytics-events', 'analytics-utm', 'analytics-buckets', 'edge-rollup' ) as $f ) {
	require_once dirname( __DIR__ ) . "/inc/$f.php";
}

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m" . ( '' === $got ? '' : "\n  got: $got" ) . "\n"; } }
/** What a writer sends for these rows. */
function sent( $writer, array $rows ) { $GLOBALS['wpdb']->sent = array(); $writer( $rows ); return $GLOBALS['wpdb']->sent; }

// Each writer's statement around its rows.
$around = array(
	'sn_analytics_rollup_upsert'      => array( 'INSERT INTO wp_sn_analytics_daily (day, path, class, views, visits, scroll_avg, time_avg, scroll_sum, scroll_events, time_sum, time_events, pageview_visits) VALUES ', ' ON DUPLICATE KEY UPDATE views=VALUES(views), visits=VALUES(visits), scroll_avg=VALUES(scroll_avg), time_avg=VALUES(time_avg), scroll_sum=VALUES(scroll_sum), scroll_events=VALUES(scroll_events), time_sum=VALUES(time_sum), time_events=VALUES(time_events), pageview_visits=VALUES(pageview_visits)' ),
	'sn_analytics_dims_upsert'        => array( 'INSERT INTO wp_sn_analytics_dims (day, dim, value, class, views, visits) VALUES ', ' ON DUPLICATE KEY UPDATE views=VALUES(views), visits=VALUES(visits)' ),
	'sn_analytics_pageroles_upsert'   => array( 'INSERT INTO wp_sn_analytics_page_roles (day, role, path, views, visits) VALUES ', ' ON DUPLICATE KEY UPDATE views=VALUES(views), visits=VALUES(visits)' ),
	'sn_analytics_events_upsert'      => array( 'INSERT INTO wp_sn_analytics_events (day, name, visitors, events) VALUES ', ' ON DUPLICATE KEY UPDATE visitors=VALUES(visitors), events=VALUES(events)' ),
	'sn_analytics_event_props_upsert' => array( 'INSERT INTO wp_sn_analytics_event_props (day, property, value, visitors, events) VALUES ', ' ON DUPLICATE KEY UPDATE visitors=VALUES(visitors), events=VALUES(events)' ),
	'sn_analytics_utm_upsert'         => array( 'INSERT INTO wp_sn_analytics_utm (day, source, medium, campaign, class, views, visits, sig) VALUES ', ' ON DUPLICATE KEY UPDATE views=VALUES(views), visits=VALUES(visits)' ),
	'sn_analytics_buckets_upsert'     => array( 'INSERT INTO wp_sn_analytics_buckets (day, metric, bucket, class, views) VALUES ', ' ON DUPLICATE KEY UPDATE views=VALUES(views)' ),
	'sn_edge_dims_upsert'             => array( 'INSERT INTO wp_sn_edge_dims (day, dim, value, requests, bytes) VALUES ', ' ON DUPLICATE KEY UPDATE requests=VALUES(requests), bytes=VALUES(bytes)' ),
);
$check = static function ( $writer, array $rows, array $tuples, $what ) use ( $around ) {
	$sent = sent( $writer, $rows );
	ok( array( $around[ $writer ][0] . implode( ', ', $tuples ) . $around[ $writer ][1] ) === $sent, "$writer: $what", implode( "\n       ", $sent ) );
};

$d    = '2026-12-01';
$eve  = array( 'day' => '2026-11-30' ); // $eve + a row: the same row on another day.
$pv   = static fn( $path, $views, $visits, array $more = array(), $class = 'human' ) => array( 'day' => '2026-12-01', 'path' => $path, 'class' => $class, 'views' => $views, 'visits' => $visits ) + $more;
$read = static fn( $scroll_sum, $scroll_events, $time_sum, $time_events, $pageview_visits ) => compact( 'scroll_sum', 'scroll_events', 'time_sum', 'time_events', 'pageview_visits' );
$dim  = static fn( $dim, $value, $views, $visits, $class = 'human' ) => compact( 'dim', 'value', 'views', 'visits', 'class' ) + array( 'day' => '2026-12-01' );
$role = static fn( $role, $path, $views, $visits ) => compact( 'role', 'path', 'views', 'visits' ) + array( 'day' => '2026-12-01' );
$ev   = static fn( $name, $visitors, $events ) => compact( 'name', 'visitors', 'events' ) + array( 'day' => '2026-12-01' );
$prop = static fn( $property, $value, $visitors, $events ) => compact( 'property', 'value', 'visitors', 'events' ) + array( 'day' => '2026-12-01' );
$utm  = static fn( array $packed, $views, $visits ) => array( 'day' => '2026-12-01', 'packed' => implode( "\x1f", $packed ), 'class' => 'human', 'views' => $views, 'visits' => $visits );
$bk   = static fn( $metric, $bucket, $views, $class = 'human' ) => compact( 'metric', 'bucket', 'views', 'class' ) + array( 'day' => '2026-12-01' );
$edge = static fn( $dim, $value, $requests, $bytes ) => compact( 'dim', 'value', 'requests', 'bytes' ) + array( 'day' => '2026-12-01' );

echo "Group: rows without doubles go out as they came\n";
// Every writer gets, for each column of its key, a row that differs from another one in that column only.
$check( 'sn_analytics_rollup_upsert',
	array( $pv( '/about/', '42', 30, $read( 250, 10, 12345.5, 4, 28 ) ), $pv( '/about/', 7, 7, array( 'scroll_avg' => 40, 'time_avg' => 5000 ), 'bot' ), $eve + $pv( '/about/', 9, 8, $read( 0, 0, 0, 0, 0 ) ), $pv( '/Notes/Á', 5, 5, $read( 0, 0, 0, 0, 5 ) ) ),
	array( "('$d', '/about/', 'human', 42, 30, '25.00', '3086.38', '250.0000', 10, '12345.5000', 4, 28)", "('$d', '/about/', 'bot', 7, 7, '40.00', '5000.00', NULL, NULL, NULL, NULL, NULL)", "('2026-11-30', '/about/', 'human', 9, 8, '0.00', '0.00', '0.0000', 0, '0.0000', 0, 0)", "('$d', '/Notes/Á', 'human', 5, 5, '0.00', '0.00', '0.0000', 0, '0.0000', 0, 5)" ),
	'another class or day is another row' );
$check( 'sn_analytics_dims_upsert',
	array( $dim( 'referrer', '', '312', '98' ), $dim( 'city', 'São Paulo', 6, 2 ), $dim( 'region', 'São Paulo', 7, 3 ), $dim( 'city', 'São Paulo', 1, 1, 'bot' ), $eve + $dim( 'city', 'São Paulo', 2, 2 ) ),
	array( "('$d', 'referrer', '(direct)', 'human', 312, 98)", "('$d', 'city', 'São Paulo', 'human', 6, 2)", "('$d', 'region', 'São Paulo', 'human', 7, 3)", "('$d', 'city', 'São Paulo', 'bot', 1, 1)", "('2026-11-30', 'city', 'São Paulo', 'human', 2, 2)" ),
	'another dimension, class or day is another row' );
$check( 'sn_analytics_pageroles_upsert',
	array( $role( 'entry', '/resume/', 5, 4 ), $role( 'exit', '/resume/', 3, 3 ), $role( 'entry', '/cv/', 2, 2 ), $eve + $role( 'entry', '/resume/', 1, 1 ) ),
	array( "('$d', 'entry', '/resume/', 5, 4)", "('$d', 'exit', '/resume/', 3, 3)", "('$d', 'entry', '/cv/', 2, 2)", "('2026-11-30', 'entry', '/resume/', 1, 1)" ),
	'another role, path or day is another row' );
$check( 'sn_analytics_events_upsert',
	array( $ev( 'CV download', 2, 3 ), $ev( 'share', 1, 1 ), $eve + $ev( 'share', 4, 4 ) ),
	array( "('$d', 'CV download', 2, 3)", "('$d', 'share', 1, 1)", "('2026-11-30', 'share', 4, 4)" ),
	'another name or day is another row' );
$check( 'sn_analytics_event_props_upsert',
	array( $prop( 'a|b', 'c', 1, 1 ), $prop( 'a', 'b|c', 2, 2 ), $prop( 'a', 'c', 3, 3 ), $eve + $prop( 'a', 'c', 4, 4 ) ),
	array( "('$d', 'a|b', 'c', 1, 1)", "('$d', 'a', 'b|c', 2, 2)", "('$d', 'a', 'c', 3, 3)", "('2026-11-30', 'a', 'c', 4, 4)" ),
	'another property, value or day is another row' );
$check( 'sn_analytics_utm_upsert',
	array( $utm( array( 'newsletter', 'email', 'launch' ), 4, 3 ), $utm( array( 'Newsletter', 'email', 'launch' ), 2, 2 ) ),
	array( "('$d', 'newsletter', 'email', 'launch', 'human', 4, 3, '" . sha1( "$d|newsletter|email|launch|human" ) . "')", "('$d', 'Newsletter', 'email', 'launch', 'human', 2, 2, '" . sha1( "$d|Newsletter|email|launch|human" ) . "')" ),
	'the key is the signature of the exact text' );
$check( 'sn_analytics_buckets_upsert',
	array( $bk( 'scroll', 'b0', 4.6 ), $bk( 'time', 'b0', '3' ), $bk( 'scroll', 'b1', 2 ), $bk( 'scroll', 'b0', 1, 'bot' ), $eve + $bk( 'scroll', 'b0', 7 ), $bk( 'scroll', 'b0', 9 ) ),
	array( "('$d', 'scroll', 'b0', 'human', 5)", "('$d', 'time', 'b0', 'human', 3)", "('$d', 'scroll', 'b1', 'human', 2)", "('$d', 'scroll', 'b0', 'bot', 1)", "('2026-11-30', 'scroll', 'b0', 'human', 7)", "('$d', 'scroll', 'b0', 'human', 9)" ),
	'another metric, bucket, class or day is another row, and a key given twice goes out twice: the table keeps the last one' );
$check( 'sn_edge_dims_upsert',
	array( $edge( 'country', 'US', 600, 3000000 ), $edge( 'err_path', '/A.js', 2, 0 ), $edge( 'atk_path', '/a.js', -1, 0 ), $edge( 'country', 'AR', 5, 1 ), $eve + $edge( 'country', 'US', 7, 9 ) ),
	array( "('$d', 'country', 'US', 600, 3000000)", "('$d', 'err_path', '/A.js', 2, 0)", "('$d', 'atk_path', '/a.js', 0, 0)", "('$d', 'country', 'AR', 5, 1)", "('2026-11-30', 'country', 'US', 7, 9)" ),
	'another dimension, value or day is another row' );

echo "\nGroup: rows that are one key to the table go out as one row\n";
$check( 'sn_analytics_rollup_upsert',
	array(
		$pv( '/About/', 1, 1, $read( 250, 10, 1000, 1, 1 ) ), $pv( '/notes/a', 5, 5, $read( 0, 0, 0, 0, 5 ) ), $pv( '/about/', 3, 2, $read( 750, 10, 6000, 2, 2 ) ), $pv( '/about/ ', 4, 4, $read( 0, 0, 0, 0, 4 ) ),
		$pv( '/Old/', 2, 1, array( 'scroll_avg' => 10, 'time_avg' => 100 ) ), $pv( '/old/', 2, 1, array( 'scroll_avg' => 20, 'time_avg' => 300 ) ),
		$pv( '/part/', 1, 1, $read( 25, 1, 9, 1, 1 ) ), $pv( '/PART/', 1, 1, array( 'scroll_avg' => 25, 'time_avg' => 9 ) ), $pv( '/Part/', 1, 1, $read( 25, 1, 9, 1, 1 ) ),
		$pv( '/quiet/', 0, 1, array( 'scroll_avg' => 10, 'time_avg' => 1 ) ), $pv( '/Quiet/', 0, 1, array( 'scroll_avg' => 20, 'time_avg' => 2 ) ),
	),
	array( "('$d', '/about/', 'human', 8, 7, '31.25', '1250.00', '500.0000', 20, '7000.0000', 3, 7)", "('$d', '/notes/a', 'human', 5, 5, '0.00', '0.00', '0.0000', 0, '0.0000', 0, 5)", "('$d', '/old/', 'human', 4, 2, '15.00', '200.00', NULL, NULL, NULL, NULL, NULL)", "('$d', '/part/', 'human', 3, 3, '25.00', '9.00', NULL, NULL, NULL, NULL, NULL)", "('$d', '/quiet/', 'human', 0, 2, '10.00', '1.00', NULL, NULL, NULL, NULL, NULL)" ),
	'counts add, averages weigh by views, never measured stays NULL, and the lower-case ASCII path names the row in the first one\'s place' );
$check( 'sn_analytics_dims_upsert',
	array( $dim( 'city', 'São Paulo', 3, 2 ), $dim( 'city', 'Zurich', 1, 1 ), $dim( 'city', 'Sao Paulo', 2, 1 ), $dim( 'city', 'Zürich', 2, 2 ), $dim( 'city', function_exists( 'normalizer_normalize' ) ? "SA\u{303}O PAULO" : 'SÃO PAULO', 1, 1 ), $dim( 'referrer', '', 4, 4 ), $dim( 'referrer', '(direct)', 1, 1 ) ),
	array( "('$d', 'city', 'São Paulo', 'human', 6, 4)", "('$d', 'city', 'Zurich', 'human', 3, 3)", "('$d', 'referrer', '(direct)', 'human', 5, 5)" ),
	'accents and letter case, in any site language, under the first text' );
$check( 'sn_analytics_dims_upsert',
	array( $dim( 'city', 'Großräschen', 40, 30 ), $dim( 'city', 'Großraschen', 2, 1 ), $dim( 'city', 'Grosraschen', 1, 1 ) ),
	array( "('$d', 'city', 'Großräschen', 'human', 42, 31)", "('$d', 'city', 'Grosraschen', 'human', 1, 1)" ),
	'the letters around a letter that stays as it is' );
$check( 'sn_analytics_pageroles_upsert',
	array( $role( 'entry', '/Résumé/', 1, 1 ), $role( 'entry', '/resume/', 5, 4 ), $role( 'entry', '/RESUME/', 2, 2 ) ),
	array( "('$d', 'entry', '/resume/', 8, 7)" ),
	'the lower-case ASCII path names the row' );
$check( 'sn_analytics_events_upsert',
	array( $ev( 'CV download', 2, 3 ), $ev( 'cv download', 1, 4 ) ),
	array( "('$d', 'CV download', 3, 7)" ),
	'under the first name' );
$check( 'sn_analytics_event_props_upsert',
	array( $prop( 'Plan', 'Basic', 2, 3 ), $prop( 'plan', 'basic', 1, 1 ), $prop( 'plan', 'pro', 1, 1 ) ),
	array( "('$d', 'Plan', 'Basic', 3, 4)", "('$d', 'plan', 'pro', 1, 1)" ),
	'property and value both fold' );
$check( 'sn_analytics_utm_upsert',
	array( $utm( array( 'newsletter', 'email', 'launch', '', 'top' ), 4, 3 ), $utm( array( 'newsletter', 'email', 'launch', '', 'footer' ), 2, 2 ) ),
	array( "('$d', 'newsletter', 'email', 'launch', 'human', 6, 5, '" . sha1( "$d|newsletter|email|launch|human" ) . "')" ),
	'two links of one campaign add up' );
$check( 'sn_edge_dims_upsert',
	array( $edge( 'atk_path', '/xmlrpc.php ', '5', '10' ), $edge( 'atk_path', '/XMLRPC.php', 3, 1 ), $edge( 'atk_path', str_repeat( 'a', 160 ) . 'b', 1, 0 ), $edge( 'atk_path', str_repeat( 'a', 160 ) . 'c', 2, 0 ) ),
	array( "('$d', 'atk_path', '/xmlrpc.php ', 8, 11)", "('$d', 'atk_path', '" . str_repeat( 'a', 160 ) . "', 3, 0)" ),
	'trailing spaces and values that are the same once cut' );

echo "\nGroup: \"(other)\" is kept for the rest of a day\n";
$check( 'sn_analytics_dims_upsert',
	array( $dim( 'referrer', 'a.example', 3, 2 ), $dim( 'referrer', '(other)', 1, 1 ), $dim( 'referrer', '(Óther)', 1, 1 ), $dim( 'referrer', "(oth\u{200B}er)", 1, 1 ), $dim( 'referrer', 'other', 2, 2 ) ),
	array( "('$d', 'referrer', 'a.example', 'human', 3, 2)", "('$d', 'referrer', '(invalid)', 'human', 3, 3)", "('$d', 'referrer', 'other', 'human', 2, 2)" ),
	'a value sent as "(other)", with an accent or a zero-width space too, is stored as "(invalid)"' );
$check( 'sn_analytics_utm_upsert',
	array( $utm( array( '(other)', '(other)', '(other)' ), 1, 1 ), $utm( array( '(other)', 'email', 'launch' ), 2, 2 ) ),
	array( "('$d', '(invalid)', '(invalid)', '(invalid)', 'human', 1, 1, '" . sha1( "$d|(invalid)|(invalid)|(invalid)|human" ) . "')", "('$d', '(other)', 'email', 'launch', 'human', 2, 2, '" . sha1( "$d|(other)|email|launch|human" ) . "')" ),
	'a campaign is, when its three names say so, and it is signed under the names it is stored with' );

echo "\nGroup: what the table keeps apart stays apart\n";
$added = array_filter( mb_str_split( '£€ßÞþıĸŉŊŋŦŧƏǝɑ' ), static fn( $c ) => 2 !== substr_count( implode( sent( 'sn_analytics_dims_upsert', array( $dim( 'city', "x$c", 1, 1 ), $dim( 'city', 'x' . remove_accents( $c ), 1, 1 ) ) ) ), "'2026-12-01'" ) );
ok( array() === $added, 'a letter or sign of its own is not the text remove_accents() writes for it', implode( ' ', $added ) );
ok( 2 === count( sn_rollup_chunks( array( array( 'value' => "x\xFF", 'n' => 1 ), array( 'value' => "y\xFF", 'n' => 1 ) ), array( 'value' ) )[0] ), 'two texts that are not valid UTF-8 stay two' );

echo "\nGroup: statements of 100 places\n";
$many  = array_map( static fn( $i ) => $ev( "n$i", 1, 1 ), range( 1, 101 ) );
$names = static fn( array $rows ) => array_map( static fn( $sql ) => preg_match_all( "/'$d', '(\w+)', (\d+)/", $sql, $m ) ? array_combine( $m[1], $m[2] ) : array(), sent( 'sn_analytics_events_upsert', $rows ) );
$sent  = $names( array_merge( $many, array( $ev( 'N1', 1, 1 ) ) ) );
ok( array( 100, 2 ) === array_map( 'count', $sent ) && array( '2', '2' ) === array_column( $sent, 'n1' ), 'a key with a row in two statements has its sum and its first name in both' );
$sent = $names( array_merge( array( $ev( 'N1', 1, 1 ) ), $many ) );
ok( array( 99, 2 ) === array_map( 'count', $sent ) && isset( $sent[1]['n100'], $sent[1]['n101'] ), 'every other row stays in the statement its place puts it in' );

echo "\nGroup: a statement that fails\n";
$log = (string) tempnam( sys_get_temp_dir(), 'sn-rollup-log' );
$was = ini_set( 'error_log', $log );
$run = static function ( $writer, array $rows, $fail ) use ( $log ) {
	$GLOBALS['wpdb']->fail = $fail;
	sn_analytics_rollup_chunk_failed( false );
	file_put_contents( $log, '' );
	$GLOBALS['wpdb']->sent = array();
	return array( $writer( $rows ), count( $GLOBALS['wpdb']->sent ), sn_analytics_rollup_chunk_failed(), substr_count( (string) file_get_contents( $log ), 'a 100-row chunk failed: Lost connection' ) );
};
$list = static fn( callable $row ) => array_map( $row, range( 1, 250 ) );
foreach ( array(
	'sn_analytics_dims_upsert'      => $list( static fn( $i ) => $dim( 'city', "c$i", 1, 1 ) ),
	'sn_analytics_pageroles_upsert' => $list( static fn( $i ) => $role( 'exit', "/p$i/", 1, 1 ) ),
	'sn_analytics_buckets_upsert'   => $list( static fn( $i ) => $bk( 'hour', "h$i", 1 ) ),
	'sn_edge_dims_upsert'           => $list( static fn( $i ) => $edge( 'country', "c$i", 1, 1 ) ),
) as $writer => $rows ) {
	$got = array( $run( $writer, $rows, 0 ), $run( $writer, $rows, 2 ) );
	ok( array( array( 250, 3, false, 0 ), array( 150, 3, true, 1 ) ) === $got, "$writer: 250 rows are stored; when the second of three statements fails, the third is still sent, 150 rows count, and the failure is marked and logged", json_encode( $got ) );
}
$GLOBALS['wpdb']->fail = 0;
ini_set( 'error_log', (string) $was );
unlink( $log );
ok( 2 === sn_analytics_pageroles_upsert( array( $role( 'exit', '/a/', 1, 1 ), $role( 'exit', '/A/', 1, 1 ) ) ) && 1 === sn_analytics_dims_upsert( array( $dim( 'city', 'a', 1, 1 ), $dim( 'city', 'A', 1, 1 ) ) ), 'two rows of one key count as the two that were given for the page roles, as the one that was stored for the others' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
