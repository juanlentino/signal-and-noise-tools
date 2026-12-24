<?php
/**
 * Tests for snt_analytics_render_bot_trend() in inc/analytics-admin-render.php.
 * Run: php tests/analytics-bottrend-render.php
 * @since plugin v6.1.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );

function esc_html( $s ) { return $s; }
function esc_attr( $s ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function esc_attr__( $s, $d = '' ) { return $s; }
function __( $s, $d = '' ) { return $s; }
function number_format_i18n( $n ) { return (string) (int) $n; }

require_once __DIR__ . '/../inc/analytics-panels.php'; // v8.5.0: renderers emit chrome via the panel primitive
require __DIR__ . '/../inc/analytics-admin-render.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "\nGroup: bot_trend render: smooth SVG chart (red, peak-labelled)\n";

$rows = array(
	array( 'day' => '2026-06-10', 'bot_pct' => 10, 'total' => 50 ),
	array( 'day' => '2026-06-11', 'bot_pct' => 30, 'total' => 80 ),
);
ob_start(); snt_analytics_render_bot_trend( $rows ); $h = ob_get_clean();
ok( strpos( $h, 'Bot share over time' ) !== false, 'heading present' );
ok( strpos( $h, 'sn-an-bot-trend' ) !== false, 'wrapper class present' );
ok( strpos( $h, '<svg' ) !== false && strpos( $h, '<path' ) !== false, 'smooth SVG path (not bars)' );
ok( strpos( $h, 'class="bar"' ) === false, 'old chunky bars gone' );
ok( strpos( $h, '#d63638' ) !== false, 'red accent (matches the bot quality-bar segment)' );
ok( strpos( $h, 'peak 30% bot' ) !== false, 'peak labelled with the absolute max bot %' );
ok( preg_match( '/d="M [\d.]+,[\d.]+ C /', $h ) === 1, 'smooth bézier line (scaled to peak)' );
// D5 §3: routes through the shared trend-SVG primitive (inc/analytics-panels.php)
// with id_suffix 'Bot' — proves the primitive is doing the drawing AND guards the
// anti-collision fix (the Overview header trend's 'snSparkFill' co-renders on this
// same Quality-tab page; a bare/default id here would silently steal that gradient).
ok( strpos( $h, 'id="snSparkFillBot"' ) !== false && strpos( $h, 'url(#snSparkFillBot)' ) !== false, 'trend: routes through the shared primitive with a de-collided gradient id' );
ok( strpos( $h, 'snBotTrendFill' ) === false, 'trend: the old standalone gradient id is gone' );

unset( $GLOBALS['sn_an_empty_panels'] );
ob_start(); snt_analytics_render_bot_trend( array() ); $e = ob_get_clean();
ok( '' === $e, 'empty input → panel folds instead of rendering inline (D4 §4)' );
$noted = (array) ( $GLOBALS['sn_an_empty_panels'] ?? array() );
ok( 1 === count( $noted ) && 'Bot share over time' === $noted[0]['title'] && false !== stripos( $noted[0]['why'], 'No traffic recorded' ), 'empty state copy carried as the fold why' );

// A single day of data must still draw a visible (flat) line, not an invisible bare moveto.
ob_start(); snt_analytics_render_bot_trend( array( array( 'day' => '2026-06-11', 'bot_pct' => 12, 'total' => 40 ) ) ); $h1 = ob_get_clean();
ok( strpos( $h1, ' C ' ) !== false, 'single day → visible flat line' );
ok( strpos( $h1, 'peak 12% bot' ) !== false, 'single day → peak labelled (i18n-wrapped)' );

echo "\nGroup: v9.68.1: bot breakdown: a NULL networks list (failed dims read) says so, never a quiet omission\n";
$bb_fail = array(
	'totals'           => array( 'human' => 100, 'suspect' => 10, 'bot' => 30, 'total' => 140 ),
	'top_bot_networks' => null, // sn_analytics_bot_breakdown carries the accessor's failed-read verdict through
);
ob_start(); snt_analytics_render_bot_breakdown( $bb_fail ); $hbf = ob_get_clean();
ok( strpos( $hbf, 'Traffic quality' ) !== false, 'breakdown: the class totals (their own table) still render' );
ok( strpos( $hbf, 'could not be read (read failure: not an empty window).' ) !== false,
	'breakdown: the failed networks read renders the shared read-failure line' );
ok( strpos( $hbf, 'Top bot networks' ) === false, 'breakdown: no half-table drawn from a failed read' );
$bb_empty = array(
	'totals'           => array( 'human' => 100, 'suspect' => 10, 'bot' => 30, 'total' => 140 ),
	'top_bot_networks' => array(),
);
ob_start(); snt_analytics_render_bot_breakdown( $bb_empty ); $hbe = ob_get_clean();
ok( strpos( $hbe, 'could not be read' ) === false, 'breakdown: an EMPTY networks list stays a quiet omission (the pre-existing honest shape)' );

echo "\nGroup: this site's own tools, beside the classes and in none of them\n";
require_once __DIR__ . '/../inc/analytics-lanes-first-party.php';
$fp     = array( 'views' => 12, 'proven' => array( 'views' => 9, 'visitor_days' => 1 ), 'claimed' => array( 'views' => 3, 'visitor_days' => 2 ), 'from' => '2026-11-01', 'through' => '2026-11-10', 'days' => 10, 'partial' => true );
$bb_fp  = $bb_empty + array( 'first_party' => $fp );
ob_start(); snt_analytics_render_bot_breakdown( $bb_fp ); $hfp = ob_get_clean();
ok( false !== strpos( $hfp, sn_lanes_first_party_line( $fp ) ), 'breakdown: the own-tools line is painted, the shared words' );
ok( false !== strpos( $hfp, 'Presumed human 100' ) && false !== strpos( $hfp, 'Suspect 10' ) && false !== strpos( $hfp, 'Bot 30' ), 'breakdown: the three class figures are unchanged' );
ok( 3 === preg_match_all( '/class="sn-an-q sn-an-q--/', $hfp ) && strpos( $hfp, 'Presumed human' ) < strpos( $hfp, 'own tools' ), 'breakdown: three bar segments, the classes only; the own tools follow the legend and get no segment' );
ob_start(); snt_analytics_render_bot_breakdown( $bb_empty + array( 'first_party' => null ) ); $hnull = ob_get_clean();
ok( false !== strpos( $hnull, 'not measured in this range' ), 'breakdown: a null figure says not measured, never a 0' );
ok( false === strpos( $hbe, 'own tools' ), 'breakdown: a caller without the key paints no line' );

echo "\nGroup: strictly human beside presumed human (2026-11-11)\n";
require_once __DIR__ . '/../inc/analytics-strict-human.php';
$st = array( 'visitor_days' => 96, 'views' => 383, 'removed' => array( 'visitor_days' => 4, 'views' => 17 ), 'removed_no_engagement' => array( 'visitor_days' => 2, 'views' => 2 ), 'rule' => 'strict_v2', 'reason' => 'r', 'basis' => 'inferred', 'window' => array( 'from' => '2026-11-01', 'through' => '2026-11-10', 'partial' => false ) );
ob_start(); snt_analytics_render_bot_breakdown( $bb_fp + array( 'strict' => $st ) ); $hst = ob_get_clean();
ok( false !== strpos( $hst, 'Strictly human: 96 visitor-days (4 removed: automation signals; 2 removed: no engagement recorded).' ), 'breakdown: the strict line is painted under the legend' );
ok( false !== strpos( $hst, 'Presumed human 100' ) && strpos( $hst, 'Presumed human 100' ) < strpos( $hst, 'Strictly human' ), 'breakdown: both numbers, the presumed-human one unchanged and first' );
ok( strpos( $hst, 'own tools' ) < strpos( $hst, 'Strictly human' ), 'breakdown: beside the first-party sentence' );
ob_start(); snt_analytics_render_bot_breakdown( $bb_empty + array( 'strict' => null ) ); $hsn = ob_get_clean();
ok( false !== strpos( $hsn, 'Strictly human: not measured' ), 'breakdown: a null strict figure says not measured, never 0' );
ok( false === strpos( $hfp, 'Strictly human' ), 'breakdown: a caller without the key paints no strict line' );

ob_start(); snt_analytics_render_bot_breakdown( array( 'top_bot_networks' => array( array( 'name' => 'Amazon.com, Inc.', 'value' => 'Amazon.com, Inc.', 'network' => 'Amazon.com, Inc.', 'views' => 22 ) ) ) + $bb_empty ); $hnet = ob_get_clean();
ok( false !== strpos( $hnet, 'Top bot networks' ) && false !== strpos( $hnet, 'Amazon.com, Inc.' ) && false !== strpos( $hnet, '22' ), 'breakdown: the top bot networks are painted with their views' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
