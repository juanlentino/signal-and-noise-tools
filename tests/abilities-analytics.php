<?php
/**
 * Tests for inc/abilities-analytics.php — read-only analytics Abilities.
 * Self-contained: stubs the Abilities API seam, fires the captured
 * wp_abilities_api_init closure.
 *
 * @package SignalNoiseTools
 * @since   6.1.0
 */
define( 'ABSPATH', '/' );
$GLOBALS['__ab'] = array();
function wp_register_ability( $id, $args ) { $GLOBALS['__ab'][ $id ] = $args; }
$GLOBALS['__ab_cb'] = null;
function add_action( $h, $c = null, $p = 10, $a = 1 ) { if ( 'wp_abilities_api_init' === $h ) { $GLOBALS['__ab_cb'] = $c; } }
$pass = 0; $fail = 0;
function ok( $cond, $msg ) { global $pass, $fail; if ( $cond ) { $pass++; echo "  ok: $msg\n"; } else { $fail++; echo "  FAIL: $msg\n"; } }
require __DIR__ . '/../inc/abilities-analytics.php';
call_user_func( $GLOBALS['__ab_cb'] );
echo "\nGroup: abilities\n";
ok( isset( $GLOBALS['__ab']['signal-noise/get-analytics-summary'] ), 'summary ability registered' );
$a = $GLOBALS['__ab']['signal-noise/get-analytics-summary'];
ok( ! empty( $a['meta']['show_in_rest'] ), 'exposed in REST' );
ok( empty( $a['meta']['annotations']['destructive'] ), 'read-only: not destructive' );
ok( ! empty( $a['meta']['annotations']['idempotent'] ), 'marked idempotent' );
ok( is_string( $a['permission_callback'] ) && $a['permission_callback'] !== '', 'has a permission callback' );
ok( $a['permission_callback'] === 'snt_ability_perm_manage_options', 'permission_callback is the shared manage_options guard' );
ok( isset( $a['execute_callback'] ), 'has an execute callback' );

echo "\nGroup: get-analytics-events ability\n";
ok( isset( $GLOBALS['__ab']['signal-noise/get-analytics-events'] ), 'events ability registered' );
$ae = $GLOBALS['__ab']['signal-noise/get-analytics-events'];
ok( ! empty( $ae['meta']['show_in_rest'] ), 'events ability exposed in REST' );
ok( empty( $ae['meta']['annotations']['destructive'] ), 'events ability: read-only (not destructive)' );
ok( ! empty( $ae['meta']['annotations']['idempotent'] ), 'events ability: marked idempotent' );
ok( isset( $ae['permission_callback'] ) && $ae['permission_callback'] === 'snt_ability_perm_manage_options', 'events ability permission_callback is snt_ability_perm_manage_options' );

// ─── Phase A (spec §4): output-schema contract for get-analytics-summary ─────
// The FULL field set, pinned in response order (array_merge($legacy, $derived,
// exact_metrics_since) inside sn_analytics_range_totals()). ADDITIVE ONLY:
// the legacy quartet keeps its exact names + never-null types — this plugin
// normalizes these schemas at openstation_ai_tools, so a rename/removal is a
// breaking change there. Nullable unions mirror where the derive layer can
// return null ("never measured" — never a fabricated 0).

$expected_types = array(
	'views'                     => 'integer',
	'unique_visitor_days'       => array( 'integer', 'null' ),
	'pageview_visits'           => array( 'integer', 'null' ),
	'viewless_visits'           => array( 'integer', 'null' ),
	'view_visit_ratio'          => array( 'number', 'null' ),
	'pageviews_per_visitor_day' => array( 'number', 'null' ),
	'scroll_avg_per_view'       => array( 'number', 'null' ),
	'time_avg_per_view'         => array( 'number', 'null' ),
	'scroll_avg_per_visit'      => array( 'number', 'null' ),
	'time_avg_per_visit'        => array( 'number', 'null' ),
	'integrity_violation'       => 'boolean',
	'exact_metrics_since'       => array( 'string', 'null' ),
	// Unreleased: beside the totals, never subtracted from them.
	'likely_automated'          => array( 'object', 'null' ),
	'basis'                     => 'string',
	// 2026-11-14: reads, proven reading (both doors).
	'reads'                     => 'object',
	// 2026-11-17: whether any human row was sampled since the per-kind index fix (both doors).
	'sampling_since_fix'        => array( 'object', 'null' ),
	// 2026-11-11: this site's own tools, beside the classes (local door only).
	'first_party'               => array( 'object', 'null' ),
	// 2026-11-11: the strict human figure beside human (local door only).
	'strict'                    => array( 'object', 'null' ),
	'days_not_read'             => 'array', // 2026-12-29: local door only.
);
// The shared reader (the remote twin's) carries every field but the local ones.
$shared_types = array_diff_key( $expected_types, array( 'first_party' => 1, 'strict' => 1, 'days_not_read' => 1 ) );

echo "\nGroup: summary output schema (Phase A spec-§4 contract)\n";
$schema = isset( $a['output_schema'] ) && is_array( $a['output_schema'] ) ? $a['output_schema'] : array();
ok( ( $schema['type'] ?? null ) === 'object', 'output schema type is object' );
$props = ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) ? $schema['properties'] : array();
ok( array_keys( $props ) === array_keys( $expected_types ), 'schema property keys pin the FULL spec-§4 field list, in response order (v10.0.0: the deprecated quartet is gone)' );
foreach ( $expected_types as $field => $type ) {
	$label = is_array( $type ) ? implode( '|', $type ) : $type;
	ok( array_key_exists( $field, $props ) && ( $props[ $field ]['type'] ?? null ) === $type, "schema declares $field as $label" );
}

echo "\nGroup: summary description (every denominator documented)\n";
$desc = (string) ( $a['description'] ?? '' );
foreach ( array(
	'unique_visitor_days',
	'pageview_visits',
	'viewless_visits',
	'scroll_avg_per_view',
	'time_avg_per_view',
	'scroll_avg_per_visit',
	'time_avg_per_visit',
	'exact_metrics_since',
) as $needle ) {
	ok( false !== strpos( $desc, $needle ), "description names $needle" );
}
foreach ( array(
	'visitor-days'             => 'the visitor-day unit is stated',
	'headline'                 => 'pageview_visits is called the headline metric',
	'cannot invert'            => 'the never-invert property is stated',
	// v9.64.0 scroll-unit redefinition: the depth identity must be documented
	// so an AI caller can never re-derive the shipped-113% scroll_sum unit.
	'25 * scroll_events'       => 'the depth identity (25 * scroll_events / denominator) is stated',
	'max scroll depth'         => 'the unit is named a true mean max scroll depth',
	'milestone'                => 'the cumulative-milestone beacon mechanics are stated',
	// v9.65.0 (Part 3): the wp-admin Sessions tab counts within-day sessions —
	// a THIRD unit an AI caller could confuse with either visits field. Stated
	// additively (no schema field renamed).
	'within-day sessions'      => 'the Sessions tab\'s distinct unit is stated',
) as $needle => $label ) {
	ok( false !== strpos( $desc, $needle ), "description: $label ('$needle')" );
}

// ─── Full-response contract: the REAL ability callback through the REAL read
// layer (inc/analytics-read.php + inc/analytics-derive.php required, never
// stubbed). The wpdb stub models the TRANSPORT exactly like the known-good
// sibling tests/analytics-read.php: every value comes back a STRING, SQL NULL
// as PHP null, SUM() skips NULLs and is NULL over zero non-null inputs,
// COUNT(col) counts non-null only, COUNT(*) counts rows. ─────────────────────

if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
define( 'SN_ANALYTICS_CLASSES', array( 'human', 'suspect', 'bot' ) );
define( 'SN_ANALYTICS_DAILY_TABLE', 'sn_analytics_daily' );

$GLOBALS['__opts'] = array( 'sn_analytics_exact_metrics_since' => '2026-04-19' );
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__opts'] ) ? $GLOBALS['__opts'][ $k ] : $d; }
function get_transient( $k ) { return false; } // sampling_since_fix: nothing cached, analytics unconfigured, so it reads null.
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__opts'][ $k ] = $v; return true; }

// Input plumbing (inc/analytics-admin.php) — faithful return SHAPES (whitelisted
// int range, whitelisted class string, [from,to] Y-m-d pair) on a fixed clock.
function snt_analytics_resolve_range( $raw ) { return in_array( (int) $raw, array( 7, 14, 30, 90, 365 ), true ) ? (int) $raw : 7; }
function snt_analytics_resolve_class( $raw ) { return in_array( (string) $raw, SN_ANALYTICS_CLASSES, true ) ? (string) $raw : 'human'; }
function snt_analytics_range_dates( $range, $now = null ) {
	$anchor = gmmktime( 12, 0, 0, 7, 18, 2026 ); // fixed 2026-07-18 12:00 UTC
	return array( gmdate( 'Y-m-d', $anchor - ( ( (int) $range - 1 ) * 86400 ) ), gmdate( 'Y-m-d', $anchor ) );
}

class AB_Stub_wpdb {
	public $prefix = 'wp_';
	public $rows = array();
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%[sdf]/', function ( $m ) use ( &$i, $args ) {
			$a = $args[ $i ] ?? ''; ++$i;
			switch ( $m[0] ) { case '%d': return (string) (int) $a; case '%f': return (string) (float) $a; default: return "'" . addslashes( (string) $a ) . "'"; }
		}, $query );
	}
	public function get_results( $sql, $output = ARRAY_A ) {
		if ( false === stripos( $sql, 'row_count' ) ) { return array(); }
		$rows = $this->rows;
		if ( preg_match( "/class = '([^']*)'/", $sql, $cm ) ) {
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $cm ) { return (string) ( $r['class'] ?? 'human' ) === $cm[1]; } ) );
		}
		$sum = function ( $key ) use ( $rows ) {
			$acc = null;
			foreach ( $rows as $r ) {
				$v = array_key_exists( $key, $r ) ? $r[ $key ] : null;
				if ( null !== $v ) { $acc = ( null === $acc ? 0 : $acc ) + (float) $v; }
			}
			return $acc;
		};
		$cnt = function ( $key ) use ( $rows ) {
			$c = 0;
			foreach ( $rows as $r ) { if ( null !== ( array_key_exists( $key, $r ) ? $r[ $key ] : null ) ) { ++$c; } }
			return $c;
		};
		$str = function ( $v ) { return null === $v ? null : (string) $v; };
		$v   = $sum( 'views' );
		$sw  = 0.0; $tw = 0.0;
		foreach ( $rows as $r ) { $sw += (float) ( $r['scroll_avg'] ?? 0 ) * (int) ( $r['views'] ?? 0 ); $tw += (float) ( $r['time_avg'] ?? 0 ) * (int) ( $r['views'] ?? 0 ); }
		return array( array(
			'views'           => $str( $v ),
			'visits'          => $str( $sum( 'visits' ) ),
			'scroll_avg'      => ( null !== $v && $v > 0 ) ? (string) ( $sw / $v ) : null,
			'time_avg'        => ( null !== $v && $v > 0 ) ? (string) ( $tw / $v ) : null,
			'scroll_sum'      => $str( $sum( 'scroll_sum' ) ),
			'scroll_events'   => $str( $sum( 'scroll_events' ) ),
			'time_sum'        => $str( $sum( 'time_sum' ) ),
			'time_events'     => $str( $sum( 'time_events' ) ),
			'pageview_visits' => $str( $sum( 'pageview_visits' ) ),
			'row_count'       => (string) count( $rows ),
			'exact_rows'      => (string) $cnt( 'scroll_sum' ),
			'gated_rows'      => (string) $cnt( 'pageview_visits' ),
		) );
	}
}
$GLOBALS['wpdb'] = new AB_Stub_wpdb();
require __DIR__ . '/../inc/analytics-read.php';
require_once __DIR__ . '/../inc/analytics-likely-automated.php'; // Unreleased: likely_automated per UTC day (abilities-analytics.php loads it too).

/** True iff $value conforms to a declared JSON-Schema type (string or union). */
function ab_type_ok( $value, $type ) {
	foreach ( (array) $type as $t ) {
		if ( ( 'null' === $t && null === $value )
			|| ( 'integer' === $t && is_int( $value ) )
			|| ( 'number' === $t && ( is_int( $value ) || is_float( $value ) ) )
			|| ( 'boolean' === $t && is_bool( $value ) )
			|| ( 'string' === $t && is_string( $value ) )
			|| ( 'object' === $t && is_array( $value ) ) ) {
			return true;
		}
	}
	return false;
}

echo "\nGroup: summary full response — modern v5 range (every value pinned)\n";
$GLOBALS['wpdb']->rows = array(
	array( 'class' => 'human', 'views' => 50, 'visits' => 20, 'scroll_avg' => 30.0, 'time_avg' => 4000.0, 'scroll_sum' => 1500.0, 'scroll_events' => 40, 'time_sum' => 160000.0, 'time_events' => 40, 'pageview_visits' => 15 ),
	array( 'class' => 'human', 'views' => 30, 'visits' => 12, 'scroll_avg' => 20.0, 'time_avg' => 3000.0, 'scroll_sum' => 600.0,  'scroll_events' => 25, 'time_sum' => 90000.0,  'time_events' => 25, 'pageview_visits' => 10 ),
	array( 'class' => 'human', 'views' => 20, 'visits' => 8,  'scroll_avg' => 20.0, 'time_avg' => 2500.0, 'scroll_sum' => 400.0,  'scroll_events' => 15, 'time_sum' => 50000.0,  'time_events' => 15, 'pageview_visits' => 5 ),
);
$out = sn_ability_get_analytics_summary( array( 'range' => 30, 'class' => 'human' ) );
ok( is_array( $out ), 'callback returns an array' );
ok( array_keys( $out ) === array_keys( $shared_types ), 'ACTUAL response keys === DECLARED schema keys minus the local first_party (no contract drift)' );
ok( 100 === ( $out['views'] ?? null ), 'views === 100 (int, legacy untouched)' );
ok( 40 === ( $out['unique_visitor_days'] ?? null ), 'unique_visitor_days === 40 (honest alias of visits)' );
ok( 30 === ( $out['pageview_visits'] ?? null ), 'pageview_visits === 30 (headline, gated)' );
ok( 10 === ( $out['viewless_visits'] ?? null ), 'viewless_visits === 10 (40 − 30)' );
ok( is_float( $out['view_visit_ratio'] ?? null ) && abs( $out['view_visit_ratio'] - 100 / 30 ) < 1e-12, 'view_visit_ratio === 100/30' );
ok( 2.5 === ( $out['pageviews_per_visitor_day'] ?? null ), 'pageviews_per_visitor_day === 2.5 (100/40)' );
ok( 20.0 === ( $out['scroll_avg_per_view'] ?? null ), 'scroll_avg_per_view === 20.0 (25×80 events/100 views — v9.64.0 depth unit)' );
ok( 3000.0 === ( $out['time_avg_per_view'] ?? null ), 'time_avg_per_view === 3000.0 (300000/100 exact)' );
ok( 50.0 === ( $out['scroll_avg_per_visit'] ?? null ), 'scroll_avg_per_visit === 50.0 (25×80/40, diluted denominator)' );
ok( 7500.0 === ( $out['time_avg_per_visit'] ?? null ), 'time_avg_per_visit === 7500.0 (300000/40)' );
ok( false === ( $out['integrity_violation'] ?? null ), 'integrity_violation === false (strict bool, valid data)' );
ok( '2026-04-19' === ( $out['exact_metrics_since'] ?? null ), 'exact_metrics_since passes the option through' );
foreach ( $shared_types as $field => $type ) {
	ok( array_key_exists( $field, $out ) && ab_type_ok( $out[ $field ], $type ), "modern: $field present + conforms to declared type" );
}

echo "\nGroup: summary full response — legacy pre-backfill range (nullables are honest)\n";
$GLOBALS['wpdb']->rows = array(
	array( 'class' => 'human', 'views' => 10, 'visits' => 15, 'scroll_avg' => 20.0, 'time_avg' => 2000.0, 'scroll_sum' => null, 'scroll_events' => null, 'time_sum' => null, 'time_events' => null, 'pageview_visits' => null ),
	array( 'class' => 'human', 'views' => 8,  'visits' => 10, 'scroll_avg' => 15.0, 'time_avg' => 2500.0, 'scroll_sum' => null, 'scroll_events' => null, 'time_sum' => null, 'time_events' => null, 'pageview_visits' => null ),
);
$out = sn_ability_get_analytics_summary( array( 'range' => 7, 'class' => 'human' ) ); // range 7 → fresh memo key
ok( 25 === ( $out['unique_visitor_days'] ?? null ), 'unique_visitor_days === 25 (from NOT NULL visits — known even pre-backfill)' );
ok( array_key_exists( 'pageview_visits', $out ) && null === $out['pageview_visits'], 'pageview_visits null (never measured, not 0)' );
ok( array_key_exists( 'viewless_visits', $out ) && null === $out['viewless_visits'], 'viewless_visits null' );
ok( array_key_exists( 'view_visit_ratio', $out ) && null === $out['view_visit_ratio'], 'view_visit_ratio null' );
ok( 0.72 === ( $out['pageviews_per_visitor_day'] ?? null ), 'pageviews_per_visitor_day === 0.72 (18/25 — stays exact: both denominators legacy NOT NULL)' );
ok( array_key_exists( 'scroll_avg_per_view', $out ) && null === $out['scroll_avg_per_view'], 'scroll_avg_per_view null' );
ok( array_key_exists( 'time_avg_per_view', $out ) && null === $out['time_avg_per_view'], 'time_avg_per_view null' );
ok( array_key_exists( 'scroll_avg_per_visit', $out ) && null === $out['scroll_avg_per_visit'], 'scroll_avg_per_visit null' );
ok( array_key_exists( 'time_avg_per_visit', $out ) && null === $out['time_avg_per_visit'], 'time_avg_per_visit null' );
ok( false === ( $out['integrity_violation'] ?? null ), 'integrity_violation false (unknown gated side is NOT a violation)' );
ok( '2026-04-19' === ( $out['exact_metrics_since'] ?? null ), 'exact_metrics_since says WHY the exact fields are null' );
foreach ( $shared_types as $field => $type ) {
	ok( array_key_exists( $field, $out ) && ab_type_ok( $out[ $field ], $type ), "legacy: $field present + conforms to declared type" );
	if ( null === $out[ $field ] ) {
		ok( is_array( $type ) && in_array( 'null', $type, true ), "legacy: $field is null AND its schema union allows null" );
	}
}

echo "\nGroup: likely automated beside the presumed-human totals (inferred, nothing subtracted)\n";
// The fixed clock puts range 7 at 2026-07-12..2026-07-18; two of its days carry signals.
$GLOBALS['__opts'][ SNT_BOT_SIGNAL_BY_DAY_OPTION ] = array(
	'2026-07-10' => array( 'visitor_days' => 50, 'likely_automated' => 50 ), // outside the range
	'2026-07-17' => array( 'visitor_days' => 12, 'likely_automated' => 2 ),
	'2026-07-18' => array( 'visitor_days' => 8, 'likely_automated' => 1 ),
);
$out = sn_ability_get_analytics_summary( array( 'range' => 7, 'class' => 'human' ) );
ok( array( 'visitor_days' => 3, 'scored_visitor_days' => 20, 'measured_days' => 2, 'unmeasured_days' => 5, 'basis' => 'inferred', 'subtracted' => false ) === ( $out['likely_automated'] ?? null ), 'human: 3 of 20 scored visitor-days likely automated, 2 days measured, 5 unmeasured' );
ok( 25 === $out['unique_visitor_days'], 'and nothing is subtracted from the presumed-human totals' );
ok( 'inferred' === ( $out['basis'] ?? null ), 'the class itself is inferred: decided by a rule at read time' );
$out = sn_ability_get_analytics_summary( array( 'range' => 7, 'class' => 'bot' ) );
ok( array_key_exists( 'likely_automated', $out ) && null === $out['likely_automated'], 'suspect and bot carry likely_automated null: the score is a question about presumed humans' );
ok( false !== strpos( $desc, 'presumed human (not flagged)' ) && false !== strpos( $desc, '`likely_automated`' ) && false !== strpos( $desc, 'unmeasured_days' ), 'the description says presumed human and documents likely_automated' );
ok( 1 === preg_match( '/7\|14\|30\|90\|365\|all/', $desc ) && 1 === preg_match( '/human\|suspect\|bot/', $desc ), 'the range and class tokens the remote worker\'s tests read are still there' );

echo "\nGroup: this site's own tools, beside the classes (the local door only)\n";
// The lanes table's beacon rows for the fixed clock's range 7 (2026-07-12..18).
function sn_lanes_read_rows( $from, $to ) { return $GLOBALS['__lane_rows']; }
$GLOBALS['__lane_rows'] = array(
	array( 'day' => '2026-07-17', 'sensor' => 'beacon', 'lane' => 'own_infra', 'reason' => 'first_party', 'hits' => '7', 'visitor_days' => '1' ),
	array( 'day' => '2026-07-17', 'sensor' => 'beacon', 'lane' => 'own_infra', 'reason' => 'first_party_claimed', 'hits' => '3', 'visitor_days' => '2' ),
	array( 'day' => '2026-07-17', 'sensor' => 'machine', 'lane' => 'own_infra', 'reason' => 'first_party', 'hits' => '900', 'visitor_days' => null ),
);
ok( 'sn_ability_get_analytics_summary_local' === $a['execute_callback'], 'the local registration runs the local reader (the remote twin keeps the shared one)' );
$shared = sn_ability_get_analytics_summary( array( 'range' => 7, 'class' => 'human' ) );
$local  = sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'human' ) );
ok( array_keys( $local ) === array_keys( $props ), 'the local response keys === the declared admin schema keys' );
ok( ! array_key_exists( 'first_party', $shared ), 'the shared reader (the remote twin) carries no first_party: its pinned contract does not move' );
ok( array_diff_key( $local, array( 'first_party' => 1, 'strict' => 1, 'days_not_read' => 1 ) ) === $shared, 'every class figure is byte-identical with and without it: first-party is added to no class' );
ok( 10 === ( $local['first_party']['views'] ?? null ) && array( 'views' => 7, 'visitor_days' => 1 ) === $local['first_party']['proven'] && array( 'views' => 3, 'visitor_days' => 2 ) === $local['first_party']['claimed'], 'first_party: 10 page views, proven 7 and claimed 3 apart; the machine sensor\'s reads are not page views' );
ok( true === $local['first_party']['partial'] && '2026-07-17' === $local['first_party']['through'], 'it covers the complete days stored, and says it is partial' );
$bot_local = sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'bot' ) );
ok( $local['first_party'] === $bot_local['first_party'], 'first-party is no class: the same figure beside every class' );
$GLOBALS['__lane_rows'] = array();
ok( null === sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'human' ) )['first_party'], 'no stored lane day in the range: first_party is null, not 0' );
ok( false !== strpos( $desc, 'in none of the three classes' ) && false !== strpos( $desc, 'x-sn-first-party' ) && false !== strpos( $desc, 'SignalNoise-' ) && false !== strpos( $desc, '`first_party`' ), 'the description says own tools are in no class, proof against claim, and names first_party' );

echo "\nGroup: the days of the range that were not read (the local door only)\n";
function sn_analytics_days_not_read( $from, $to ) { return array_values( array_filter( $GLOBALS['__not_read'] ?? array(), static fn( $d ) => $d >= $from && $d <= $to ) ); }
$GLOBALS['__not_read'] = array( '2026-07-01', '2026-07-14', '2026-07-15' );
$local = sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'human' ) );
ok( array( '2026-07-14', '2026-07-15' ) === ( $local['days_not_read'] ?? null ), 'days_not_read names the days of this range the source did not answer for, and no other' );
ok( ! array_key_exists( 'days_not_read', sn_ability_get_analytics_summary( array( 'range' => 7 ) ) ), 'the shared reader (the remote twin) does not carry it' );
$GLOBALS['__not_read'] = array();
ok( array() === sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'bot' ) )['days_not_read'], 'every day read: an empty list, for every class' );
ok( false !== strpos( $desc, '`days_not_read`' ), 'the description says what it means for the totals' );

echo "\nGroup: strictly human beside presumed human (the local door only)\n";
// Range 7 is 2026-07-12..18. One stored day predates the rule (no strict keys):
// it is unmeasured, never 0 removed.
$GLOBALS['__opts'][ SNT_BOT_SIGNAL_BY_DAY_OPTION ] = array(
	'2026-07-10' => array( 'visitor_days' => 50, 'likely_automated' => 50, 'strict_removed' => 40, 'strict_removed_views' => 90 ), // outside the range
	'2026-07-16' => array( 'visitor_days' => 9, 'likely_automated' => 4 ), // stored before strict rule v1
	'2026-07-17' => array( 'visitor_days' => 12, 'likely_automated' => 2, 'strict_removed' => 2, 'strict_removed_views' => 3 ),
	'2026-07-18' => array( 'visitor_days' => 8, 'likely_automated' => 1, 'strict_removed' => 1, 'strict_removed_views' => 1 ),
);
$shared = sn_ability_get_analytics_summary( array( 'range' => 7, 'class' => 'human' ) );
$local  = sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'human' ) );
$st     = $local['strict'] ?? null;
ok( ! array_key_exists( 'strict', $shared ), 'the shared reader (the remote twin) carries no strict: its pinned contract does not move' );
ok( is_array( $st ) && 22 === $st['visitor_days'] && 14 === $st['views'], 'strict = human less removed: 25 - 3 visitor-days, 18 - 4 views' );
ok( is_array( $st ) && array( 'visitor_days' => 3, 'views' => 4 ) === $st['removed'], 'removed sums only the range\'s days that carry the strict reading' );
ok( is_array( $st ) && 'strict_v2' === $st['rule'] && 'inferred' === $st['basis'] && false !== strpos( $st['reason'], 'webdriver' ), 'the rule, its reason and the basis travel with the figure' );
ok( is_array( $st ) && array( 'from' => '2026-07-17', 'through' => '2026-07-18', 'partial' => true ) === $st['window'], 'the window is the UTC days with the strict reading (07-16 predates the rule), partial' );
ok( 25 === $local['unique_visitor_days'] && 18 === $local['views'], 'human itself is unchanged' );
ok( null === sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'bot' ) )['strict'], 'suspect and bot carry strict null' );
$GLOBALS['__opts'][ SNT_BOT_SIGNAL_BY_DAY_OPTION ] = array( '2026-07-17' => array( 'visitor_days' => 12, 'likely_automated' => 2 ) );
ok( array_key_exists( 'strict', $l2 = sn_ability_get_analytics_summary_local( array( 'range' => 7, 'class' => 'human' ) ) ) && null === $l2['strict'], 'no day of the range has the strict reading: strict is null, never 0' );
ok( false !== strpos( $desc, '`strict`' ) && false !== strpos( $desc, 'strict_v2' ) && false !== strpos( $desc, 'removed_no_engagement' ) && false !== strpos( $desc, 'UTC days' ) && false !== strpos( $desc, 'nothing is subtracted from it' ), 'the description names strict, its rule, the UTC days, and that human is unchanged' );

echo "\nGroup: v10.0.0 — the deprecated quartet leaves the PUBLIC surface\n";
foreach ( array( 'visits', 'scroll_avg', 'time_avg' ) as $gone ) {
	ok( ! isset( $props[ $gone ] ), "removed from the ability schema: $gone" );
	ok( false === strpos( $desc, '`' . $gone . '`' ), "the description no longer documents: $gone" );
}
ok( isset( $props['views'] ), 'views STAYS — it was never deprecated, only clarified' );
// The removal is at the ABILITY boundary only: sn_analytics_range_totals()
// still returns the quartet, because internal consumers read it and
// annotations gate on visits. Pinned so a
// future cleanup does not "finish the job" and break the owner's dashboard.
$sn_impl = (string) file_get_contents( __DIR__ . '/../inc/analytics-read.php' );
ok( false !== strpos( $sn_impl, "'visits'     => (int) ( \$r['visits'] ?? 0 )," ), 'sn_analytics_range_totals() still returns visits for internal consumers' );
$sn_ab = (string) file_get_contents( __DIR__ . '/../inc/abilities-analytics.php' );
ok( false !== strpos( $sn_ab, "unset( \$totals['visits'], \$totals['scroll_avg'], \$totals['time_avg'] );" ), 'the strip happens at the ability boundary' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
