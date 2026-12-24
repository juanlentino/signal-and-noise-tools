<?php
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! function_exists( '__' ) ) { function __( $t, $d = '' ) { return $t; } }
if ( ! function_exists( '_n' ) ) { function _n( $s, $p, $n, $d = '' ) { return 1 === (int) $n ? $s : $p; } }

require __DIR__ . '/../inc/dash-zone-fleet.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
echo "dashboard fleet cards\n\n";

$z = sn_dash_zone_fleet( array( 'theme' => '11.12.0', 'plugin' => '11.27.0' ) );
ok( array( 'theme' => '11.12.0', 'plugin' => '11.27.0' ) === array_column( $z, 'value', 'label' ), 'one card per component, in order, with its version' );
ok( array( true, true ) === array_column( $z, 'measured' ), 'a plain version string reads as measured' );

// A component that was never probed says so. It never passes for current.
$z = sn_dash_zone_fleet( array( 'theme' => '11.12.0', 'edge' => null ) );
ok( 'not read' === $z[1]['value'] && false === $z[1]['measured'], 'a never-probed component is UNMEASURED, and its card says so' );

// An empty-string version is not a version. A probe that returned '' measured
// nothing, and rendering it as current would claim knowledge we do not have.
$z = sn_dash_zone_fleet( array( 'theme' => '11.12.0', 'worker' => '' ) );
ok( 'not read' === $z[1]['value'] && false === $z[1]['measured'], 'an EMPTY-STRING version is unmeasured, not current' );

// ── warming is pending, not unknown (v11.29.0) ──────────────────────────────
// A cold worker is one this page load CHOSE not to probe (the probe budget).
// Reporting that as "never probed" states our own budget as a fact about the
// fleet. v11.16.0 settled this one layer down: cold is not broken.
$z = sn_dash_zone_fleet( array( 'Theme' => '11.12.0', 'Remote MCP' => array( 'version' => '', 'reason' => 'warming' ) ) );
ok( 'Array' !== $z[1]['value'], 'THE COMPONENT IS NOT RENDERED AS THE STRING "Array"' );
ok( false !== stripos( (string) $z[1]['value'], 'warming' ), 'a warming component says so in its own cell' );
ok( true === $z[1]['measured'], 'A WARMING WORKER IS NOT UNMEASURED: pending is not unknown' );

// A probe that actually FAILED is real missing evidence.
$z = sn_dash_zone_fleet( array( 'Theme' => '11.12.0', 'Edge' => array( 'version' => '', 'reason' => 'http_500' ) ) );
ok( 'not read' === $z[1]['value'] && false === $z[1]['measured'], 'a FAILED probe is genuinely unmeasured' );

// THE SEAM. Everything above hand-builds components. In production they come
// from snt_dashboard_fleet_components(), and if THAT drops the probe's reason
// the whole warming fix is inert while every assertion above still passes.
$components = snt_dashboard_fleet_components(
	array( 'current' => '11.12.0' ),
	array( 'current' => '11.28.0' ),
	array(
		array( 'label' => 'Analytics', 'live' => '1.20.0', 'reason' => '' ),
		array( 'label' => 'Remote MCP', 'live' => '', 'reason' => 'warming' ),
		array( 'label' => 'Edge', 'live' => '', 'reason' => 'http_500' ),
	)
);
ok( is_array( $components['Remote MCP'] ) && 'warming' === $components['Remote MCP']['reason'],
	'THE PRODUCER CARRIES THE PROBE REASON THROUGH — without it the fix is inert live' );
ok( is_array( $components['Edge'] ) && 'http_500' === $components['Edge']['reason'],
	'and a failure reason survives too, so it can still read unknown' );
ok( '1.20.0' === $components['Analytics'], 'a worker that answered is still a plain version string' );

// End to end through both functions.
$measured = array_column( sn_dash_zone_fleet( $components ), 'measured', 'label' );
ok( false === $measured['Edge'], 'a FAILED probe is unmeasured, end to end from the producer' );
ok( true === $measured['Remote MCP'], 'AND A WARMING ONE IS NOT, end to end from the producer' );

// ── v13.26.0: the contract comparison finally renders (fleet cards) ────────
// A SKEW earns the card attention and an explanatory value; a MATCH is the
// quiet normal (no marker); a worker with no contract keys at all is quiet
// too — absence is not a match, and neither may raise the alarm.
$z = sn_dash_zone_fleet( array(
	'Remote MCP' => array(
		'version'           => '1.1.0',
		'reason'            => '',
		'contract_skew'     => true,
		'contract_live'     => '2',
		'contract_expected' => '1',
	),
) );
ok( true === $z[0]['attention'], 'contract skew flips the card to attention' );
ok( false !== strpos( $z[0]['value'], 'contract skew' ), 'skewed value names the condition' );
// 2026.10.4 audit (batch 4): no em dash and no symbol in the painted value.
ok( false === strpos( $z[0]['value'], "\u{2014}" ) && false === strpos( $z[0]['value'], "\u{2260}" ) && 1 === preg_match( '/; contract skew: live \S+, expected \S+$/', $z[0]['value'] ), 'the skew reads in words: "; contract skew: live X, expected Y"' );
ok( false !== strpos( $z[0]['value'], '2' ) && false !== strpos( $z[0]['value'], '1' ), 'both live and expected versions render' );
ok( true === $z[0]['measured'], 'a skewed worker is still MEASURED (the version answered)' );

$z = sn_dash_zone_fleet( array( 'Remote MCP' => '1.1.0' ) );
ok( false === $z[0]['attention'] && '1.1.0' === $z[0]['value'], 'a plain version card stays quiet (no contract keys is not a skew)' );

// The SEAM, same discipline as the warming fix above: production components
// come from snt_dashboard_fleet_components(), and if THAT drops the probe's
// contract fields the render assertions above pass while the feature is inert.
$components = snt_dashboard_fleet_components(
	array( 'current' => '11.12.0' ),
	array( 'current' => '11.28.0' ),
	array(
		array(
			'label'             => 'Remote MCP',
			'live'              => '1.1.0',
			'reason'            => '',
			'contract_match'    => false,
			'contract_live'     => '2',
			'contract_expected' => '1',
		),
		array(
			'label'          => 'Analytics',
			'live'           => '1.21.0',
			'reason'         => '',
			// No contract keys at all — the four workers without contract_path.
		),
		array(
			'label'             => 'Rights',
			'live'              => '1.21.0',
			'reason'            => '',
			'contract_match'    => true,
			'contract_live'     => '1',
			'contract_expected' => '1',
		),
	)
);
ok( is_array( $components['Remote MCP'] ) && ! empty( $components['Remote MCP']['contract_skew'] ), 'components: mismatch survives the seam as contract_skew' );
ok( '1.1.0' === ( $components['Remote MCP']['version'] ?? '' ), 'components: the skewed worker keeps its version' );
ok( '1.21.0' === $components['Analytics'], 'components: no contract keys → plain version string, quiet' );
ok( '1.21.0' === $components['Rights'], 'components: a MATCHING contract is also the quiet plain form' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
