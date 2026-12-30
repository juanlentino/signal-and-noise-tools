<?php
/**
 * Behavioral tests for the signal-noise/get-health-scan ability (plugin v7.0.0).
 *
 * Read-only agent exposure of the cached Content-Health scan, projected through
 * the shared summary accessors (inc/health-summary.php, loaded FOR REAL) so it
 * matches the Signal & Noise home widget + the Health tab exactly. Asserts registration
 * shape + the summary projection (finding_total, ranked flagged checks,
 * passed/total tally, null when no scan). Never triggers a scan.
 *
 * @since plugin v7.0.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error { public $code; public $message; public $data;
		public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
		public function get_error_code() { return $this->code; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }

$GLOBALS['__acts'] = array();
if ( ! function_exists( 'add_action' ) ) { function add_action( $t, $cb, $p = 10, $a = 1 ) { $GLOBALS['__acts'][ $t ][] = $cb; return true; } }
$GLOBALS['__ab'] = array();
if ( ! function_exists( 'wp_register_ability' ) ) { function wp_register_ability( $slug, $args ) { $GLOBALS['__ab'][ $slug ] = $args; return true; } }

// Data boundary: the cached scan. The summary accessors are loaded FOR REAL.
$GLOBALS['__scan'] = null;
function sn_health_last_scan() { return is_array( $GLOBALS['__scan'] ) ? $GLOBALS['__scan'] : null; }

require __DIR__ . '/../inc/health-summary.php'; // real sn_health_finding_total + sn_health_flagged_checks
// v11.16.2: the REAL surface map. Without it sn_health_scan_for_surface() hits
// its function_exists guard and hands back an UNSCOPED scan, so every assertion
// here about a scoped total was vacuous — which is why this suite stayed green
// through the v11.16.1 regression it was best placed to catch.
require __DIR__ . '/../inc/health-check-surfaces.php';
require __DIR__ . '/../inc/abilities-health.php';
foreach ( $GLOBALS['__acts']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
// Hand-built, like mk_check above, because this suite stubs sn_health_last_scan()
// and so cannot load inc/health-checks.php without a redeclare fatal. The
// ENVELOPE SHAPE is pinned against the real sn_health_pack_check() in
// tests/health-skipped-checks.php, which drives the producer directly; this
// suite is about the ABILITY'S ARITHMETIC over that shape.
function mk_skipped( $label, $reason ) { return array( 'count' => 0, 'findings' => array(), 'label' => $label, 'fix_hint' => '', 'skipped' => $reason ); }
function mk_check( $count, $label ) { return array( 'count' => $count, 'findings' => array(), 'label' => $label, 'fix_hint' => 'fix ' . $label ); }

echo "get-health-scan ability — v7.0.0\n";

// ── registration ──
$reg = $GLOBALS['__ab']['signal-noise/get-health-scan'] ?? null;
ok( is_array( $reg ), 'get-health-scan registered' );
ok( 'snt_ability_get_health_scan_local' === ( $reg['execute_callback'] ?? '' ), 'execute_callback wired: the local wrapper over the shared summary' );
ok( 'snt_ability_perm_manage_options' === ( $reg['permission_callback'] ?? '' ), 'gated on manage_options' );
ok( true === ( $reg['meta']['annotations']['readonly'] ?? null ) && true === ( $reg['meta']['annotations']['idempotent'] ?? null ), 'readonly + idempotent' );

// ── no scan → null ──
$GLOBALS['__scan'] = null;
ok( null === snt_ability_get_health_scan( null ), 'returns null when no scan cached' );

// ── scan with findings → correct summary ──
$GLOBALS['__scan'] = array(
	'scanned_at' => 1700,
	'elapsed_ms' => 42,
	'checks'     => array(
		'missing_alt'    => mk_check( 3, 'Missing alt text' ),
		'broken_links'   => mk_check( 7, 'Broken internal links' ),
		'external_links' => mk_check( 2, 'External link rot' ),
		'stale_posts'    => mk_check( 0, 'Stale posts' ),
	),
);
$s = snt_ability_get_health_scan( null );
ok( is_array( $s ), 'returns a summary object for a cached scan' );
// v8.0.4 owner re-tier: external rot is an ADVISORY — excluded from
// finding_total/flagged, surfaced additively as advisory_total.
ok( 10 === $s['finding_total'], 'finding_total sums non-advisory checks (3+7=10; external rot re-tiered)' );
// v11.16.2 pinned this at 0 and flagged it as an owner call: all three advisory
// keys live on `worklist`, so a health-scoped total was structurally always 0
// while the schema pointed callers here for advisory counts.
// v11.17.0 TOOK that call — advisory is a TIER, not a surface, so the ability
// now counts it wherever it renders. The rendering surfaces are unchanged.
ok( 2 === $s['advisory_total'], 'advisory_total carries the external-rot count from the worklist surface' );
ok( isset( $reg['output_schema']['properties']['advisory_total'] ), 'output schema declares advisory_total' );
// v11.16.2: 3, not 4 — external_links is counted by the worklist, not here.
// The INVARIANT is the load-bearing half: both sides must describe one population.
ok( 3 === $s['checks_total'] && $s['checks_total'] === $s['checks_passed'] + count( $s['flagged'] ), 'checks_total = flagged + passed (3 = 2 + 1) on the health surface' );
ok( 1 === $s['checks_passed'], 'one passing check on this surface (stale_posts); external_links passes on the worklist, not here' );
ok( 2 === count( $s['flagged'] ), 'two flagged checks (advisory tier excluded)' );
ok( 'broken_links' === $s['flagged'][0]['check'] && 7 === $s['flagged'][0]['count'], 'flagged ranked by count desc (broken_links=7 first)' );
ok( 'Broken internal links' === $s['flagged'][0]['label'] && 'fix Broken internal links' === $s['flagged'][0]['fix_hint'], 'flagged carries label + fix_hint' );
ok( 1700 === $s['scanned_at'] && 42 === $s['elapsed_ms'], 'metadata passed through' );
ok( array() === ( $s['skipped'] ?? null ), 'a scan with nothing skipped reports skipped: [] (measured, none), never a missing key' );
ok( '' === $s['flagged'][0]['partial'] && array() === $s['flagged'][0]['failed'], 'a fully judged flagged check reads partial "" and failed []' );

// ── a partial failure WITH findings: the reason reaches the payload (was dropped) ──
$sn_drift = mk_check( 2, 'Time-relative drift' );
$sn_drift['skipped'] = '1 of 3 AI calls failed; those posts were not judged this scan: "Post 9" (the answer was cut off at the answer limit).';
$sn_drift['failed']  = array( array( 'post_id' => 9, 'title' => 'Post 9', 'reason' => 'the answer was cut off at the answer limit' ) );
$GLOBALS['__scan'] = array( 'scanned_at' => 1700, 'elapsed_ms' => 42, 'checks' => array( 'drift_time_phrases' => $sn_drift ) );
$s = snt_ability_get_health_scan( null );
ok( 1 === count( $s['flagged'] ) && false !== strpos( $s['flagged'][0]['partial'], '"Post 9" (the answer was cut off' ), 'flagged carries the partial sentence naming the post' );
ok( 9 === $s['flagged'][0]['failed'][0]['post_id'] && array() === $s['skipped'], 'and the structured failed row; it is still flagged, not skipped' );
ok( isset( $reg['output_schema']['properties']['flagged']['items']['properties']['partial'], $reg['output_schema']['properties']['flagged']['items']['properties']['failed'] ), 'output schema declares partial and failed' );

// ── v11.16.2 regression: the parity bug the fixture above cannot catch ──────
// Every check above is a `health`-surface check, so a scoped numerator and a
// RAW denominator agree by luck. The shipped defect needed an OFF-surface check
// carrying a real finding: v11.16.1 scoped the accessors, `checks_total` stayed
// a hand count of $scan['checks'], and get-health-scan reported "21 of 21 checks
// passed" live while ledger_ci genuinely had a finding — a success-only readout.
$GLOBALS['__scan'] = array(
	'scanned_at' => 1700,
	'elapsed_ms' => 42,
	'checks'     => array(
		'missing_alt' => mk_check( 3, 'Missing alt text' ),   // health, flagged
		'stale_posts' => mk_check( 0, 'Stale posts' ),        // health, passing
		'ledger_ci'   => mk_check( 5, 'Ledger CI' ),          // INTEGRITY surface, flagged there
	),
);
$o = snt_ability_get_health_scan( null );
ok( 2 === $o['checks_total'], 'checks_total narrows to the health surface — ledger_ci is counted by Integrity, not here' );
ok( 1 === $o['checks_passed'], 'checks_passed stays the honest one (stale_posts)' );
ok( 1 === count( $o['flagged'] ) && 'missing_alt' === $o['flagged'][0]['check'], 'flagged lists only on-surface checks' );
ok( $o['checks_total'] === $o['checks_passed'] + count( $o['flagged'] ), 'the invariant that broke: passed + flagged === total, on ONE population' );
ok( ! ( 0 === $o['finding_total'] && $o['checks_total'] === $o['checks_passed'] ), 'never an all-clear built from a scoped numerator over a raw denominator' );

// ── v11.17.0: advisory_total counts the TIER, not the health surface ────────
// The bug this pins: all three advisory-tier keys render on the `worklist`
// surface since v11.13.0, so a total scoped to `health` returned a structural
// 0 — while the schema's own finding_total description pointed callers HERE for
// advisory counts. Zero read as "measured, none found" when the truth was "not
// measured on this surface".
$GLOBALS['__scan'] = array(
	'scanned_at' => 1700,
	'elapsed_ms' => 42,
	'checks'     => array(
		'missing_alt'    => mk_check( 3, 'Missing alt text' ),   // health, fault
		'external_links' => mk_check( 2, 'External link rot' ),  // WORKLIST, advisory
	),
);
$a = snt_ability_get_health_scan( null );
ok( 2 === $a['advisory_total'], 'advisory_total sees the tier on the worklist surface (2), not a structural 0' );
ok( 3 === $a['finding_total'], 'finding_total still counts fault-tier on the health surface only' );
ok( 1 === $a['checks_total'], 'checks_total still narrows to health — the two fields answer different questions' );
// The stored scan history records the same number the ability answers.
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
require_once __DIR__ . '/../inc/health-scan-history.php';
ok( 2 === sn_health_history_row( $GLOBALS['__scan'] )['advisories'], 'a history row stores the real count of advisories (2)' );

// ── never triggers a scan (sn_health_run_scan is not even defined here) ──
ok( ! function_exists( 'sn_health_run_scan' ), 'ability path never referenced sn_health_run_scan (read-only)' );


// ── v11.33.0: A SKIPPED CHECK MUST NOT BE REPORTED AS PASSED ──────────────
// `checks_passed` was a HAND COUNT — count(checks) - count(flagged) — which is
// the fourth site of the class v11.16.2 fixed in three others. A skipped check
// is not flagged, so the ability would have reported it as passing while the
// Health tab reported it as skipped: two numbers about one scan that disagree,
// which is the exact failure that arc existed to end.
$GLOBALS['__scan'] = array(
	'scanned_at' => 1700,
	'elapsed_ms' => 42,
	'checks'     => array(
		'missing_alt'  => mk_check( 0, 'Missing alt' ),                             // ran, clean
		'broken_links' => mk_check( 2, 'Broken links' ),                            // ran, flagged
		'color_drift'  => mk_skipped( 'Color drift', 'theme palette unavailable' ), // did NOT run
	),
);
$sk = snt_ability_get_health_scan( null );
ok( 3 === $sk['checks_total'], 'the denominator still counts every health-surface check' );
ok( 1 === $sk['checks_passed'], 'A SKIPPED CHECK IS NOT PASSED — only missing_alt actually passed' );
ok( 1 === $sk['checks_skipped'], 'and the ability reports the skipped count as its own field' );
ok( 1 === count( $sk['flagged'] ), 'the real finding is unaffected' );
ok(
	$sk['checks_passed'] + $sk['checks_skipped'] + count( $sk['flagged'] ) === $sk['checks_total'],
	'PASSED + SKIPPED + FLAGGED === TOTAL — the envelope arithmetic closes for a consumer'
);
ok( isset( $reg['output_schema']['properties']['checks_skipped'] ), 'checks_skipped is declared in the ability schema, not smuggled in' );

// ── 18.4.0: THE COUNT CARRIES ITS NAMES ────────────────────────────────
// checks_skipped said "1" and nothing else, so a remote caller had to read the
// plugin source to learn WHICH check did not run and WHY. The Health tab has
// always shown both; the ability now carries the same list, from the same
// accessor, so the two readouts cannot name different checks.
ok( is_array( $sk['skipped'] ?? null ) && count( $sk['skipped'] ) === $sk['checks_skipped'], 'count( skipped ) === checks_skipped: every skipped check is named' );
ok( 'color_drift' === ( $sk['skipped'][0]['check'] ?? '' ), 'the skipped entry names the check key' );
ok( 'Color drift' === ( $sk['skipped'][0]['label'] ?? '' ), 'and its label' );
ok( 'theme palette unavailable' === ( $sk['skipped'][0]['reason'] ?? '' ), 'and the reason it could not run, verbatim from the producer' );
ok( array_keys( sn_health_skipped_checks( $GLOBALS['__scan'] ) ) === array_column( $sk['skipped'], 'check' ), 'the SAME accessor the Health tab renders from, so the two lists agree' );
ok( isset( $reg['output_schema']['properties']['skipped'] ), 'skipped is declared in the ability schema' );


// ── THE PAYLOAD IS VALIDATED AGAINST ITS OWN DECLARATION ───────────────
// Every assertion above checks that a KEY IS DECLARED in output_schema. None
// checked that what the callback RETURNS satisfies it — and the WordPress
// Abilities API validates execute results against that schema, so a mismatch
// fails on contact with a real WordPress while every test here stays green.
//
// This is not hypothetical. The sibling theme repo shipped exactly this on
// 2026-08-20: get-design-tokens reshaped `colors` from a flat slug=>hex map to
// a nested struct without updating a declaration that said every property of
// `colors` is a STRING. The ability died live; 2,349 assertions passed, because
// they all called the execute callback DIRECTLY, bypassing registration and
// therefore bypassing the schema. tests/abilities-health.php has the same shape.
function sn_t_validate( $value, $schema, $path = '' ) {
	$errors = array();
	$types  = isset( $schema['type'] ) ? (array) $schema['type'] : array();

	if ( $types ) {
		$actual = null === $value ? 'null'
			: ( is_int( $value ) ? 'integer'
			: ( is_float( $value ) ? 'number'
			: ( is_bool( $value ) ? 'boolean'
			: ( is_string( $value ) ? 'string'
			: ( array_is_list( (array) $value ) && is_array( $value ) ? 'array' : 'object' ) ) ) ) );
		$okish = in_array( $actual, $types, true )
			|| ( 'integer' === $actual && in_array( 'number', $types, true ) )
			|| ( 'array' === $actual && in_array( 'object', $types, true ) && array() === $value );
		if ( ! $okish ) {
			$errors[] = trim( $path, '.' ) . ': expected ' . implode( '|', $types ) . ', got ' . $actual;
		}
	}
	if ( isset( $schema['properties'] ) && is_array( $value ) ) {
		foreach ( $schema['properties'] as $key => $sub ) {
			if ( array_key_exists( $key, $value ) ) {
				$errors = array_merge( $errors, sn_t_validate( $value[ $key ], $sub, $path . '.' . $key ) );
			}
		}
	}
	if ( isset( $schema['items'] ) && is_array( $value ) ) {
		foreach ( $value as $i => $item ) {
			$errors = array_merge( $errors, sn_t_validate( $item, $schema['items'], $path . "[$i]" ) );
		}
	}
	return $errors;
}

$GLOBALS['__scan'] = array(
	'scanned_at' => 1700, 'elapsed_ms' => 42,
	'checks' => array(
		'missing_alt'  => mk_check( 2, 'Missing alt' ),
		'broken_links' => mk_check( 0, 'Broken links' ),
		'color_drift'  => mk_skipped( 'Color drift', 'theme palette unavailable' ),
	),
);
$live_payload = snt_ability_get_health_scan( null );
$schema_errs  = sn_t_validate( $live_payload, $reg['output_schema'] );
ok( array() === $schema_errs, 'THE REAL PAYLOAD SATISFIES ITS OWN output_schema' . ( $schema_errs ? ' -- ' . implode( '; ', $schema_errs ) : '' ) );

// NEGATIVE CONTROL: the validator must be able to FAIL. Without this the
// assertion above passes for a validator that returns array() unconditionally,
// which is the vacuous-guard trap this repo keeps hitting.
$broken = $reg['output_schema'];
$broken['properties']['checks_skipped'] = array( 'type' => 'string' );
ok( array() !== sn_t_validate( $live_payload, $broken ), 'NEGATIVE CONTROL: a declaration that contradicts the payload is DETECTED (checks_skipped as string)' );
ok( 1 === count( $live_payload['skipped'] ), 'the validated payload actually CARRIES a skipped entry, so the schema check above covers its items' );
$broken = $reg['output_schema'];
$broken['properties']['skipped']['items']['properties']['reason'] = array( 'type' => 'integer' );
ok( array() !== sn_t_validate( $live_payload, $broken ), 'NEGATIVE CONTROL: a skipped item declared with the wrong type is DETECTED' );

// 2026-10-29: a report-only check's rows stay off both doors. The unmatched-paths
// report holds visitor paths for the owner's screen; this ability (and its remote
// twin, which shares the callback) names the check and never carries its report.
$GLOBALS['__scan'] = array( 'scanned_at' => 1700, 'elapsed_ms' => 1, 'checks' => array( 'unmatched_paths' => array( 'count' => 0, 'findings' => array(), 'label' => 'Unmatched paths', 'fix_hint' => 'Report only', 'report' => array( 'people' => array( array( 'path' => '/old/{email}/x', 'visitor_path' => '/old/{email}/x' ) ), 'people_total' => 1 ) ) ) );
$sn_um = json_encode( snt_ability_get_health_scan( null ) );
ok( false === strpos( $sn_um, '"report"' ) && false === strpos( $sn_um, 'people' ) && false === strpos( $sn_um, '/old/' ), 'a report-only check reaches the health scan without its report: no rows, no paths' );

// ── the checks other screens show: what they could not cover is on the local door too ──
$sn_part = array( 'count' => 2, 'findings' => array(), 'label' => 'External link rot', 'fix_hint' => '', 'skipped' => '25 of 40 links not reached in this scan' );
$GLOBALS['__scan'] = array( 'scanned_at' => 1700, 'elapsed_ms' => 42, 'checks' => array(
	'missing_alt'    => mk_skipped( 'Missing alt text', 'post query failed' ),
	'external_links' => $sn_part,
	'orphaned_media' => mk_skipped( 'Orphaned media', 'post query failed' ),
	'tag_hygiene'    => mk_check( 4, 'Tag hygiene' ),
) );
$s = snt_ability_get_health_scan_local( null );
ok( array(
	array( 'check' => 'external_links', 'label' => 'External link rot', 'reason' => '25 of 40 links not reached in this scan' ),
	array( 'check' => 'orphaned_media', 'label' => 'Orphaned media', 'reason' => 'post query failed' ),
) === $s['skipped_elsewhere'], 'skipped_elsewhere names a check that could not run and one that covered a part, each with its reason' );
ok( array( 'missing_alt' ) === array_column( $s['skipped'], 'check' ) && 1 === $s['checks_skipped'], '   ...and the health tally keeps its own' );
ok( ! array_key_exists( 'skipped_elsewhere', snt_ability_get_health_scan( null ) ), '   ...the shared summary, which the remote twin runs, does not carry it' );
$GLOBALS['__scan'] = array( 'scanned_at' => 1700, 'checks' => array( 'tag_hygiene' => mk_check( 0, 'Tag hygiene' ) ) );
ok( array() === snt_ability_get_health_scan_local( null )['skipped_elsewhere'], 'every check ran: an empty list' );
$GLOBALS['__scan'] = null;
ok( null === snt_ability_get_health_scan_local( null ), 'no scan yet stays null' );

echo "\n$pass passed, $fail failed\n";
exit( $fail === 0 ? 0 : 1 );
