<?php
/**
 * Signal & Noise Tools — Content-Health scan summary accessors.
 *
 * Pure, side-effect-free projections over a cached sn_health_last_scan() array,
 * shared by every surface that summarizes the scan so they can never disagree on
 * "what is off":
 *   - the Dashboard tab first-glance Health card + attention strip
 *     (inc/admin-tab-dashboard.php),
 *   - the "Signal & Noise" home dashboard widget (inc/dash-widget.php),
 *   - the Health-tab hero (inc/health-checks-admin.php),
 *   - the get-health-scan ability (inc/abilities-health.php).
 *
 * TIERS. Most checks are FAULT checks: a check's `count` is a count of this
 * site's problems, and it feeds the finding/flagged alarm calculus. The ADVISORY
 * tier (sn_health_advisory_checks) is for counts that are real and actionable
 * but not this site's defect: external link rot is third-party weather (a remote
 * 500 clears itself when the host recovers), so it must not flip the site off
 * "all clear". Advisory checks are EXCLUDED from finding_total/flagged_checks
 * and counted separately in advisory_total. They render on the worklist surface,
 * not on the Health tab.
 *
 * @package SignalNoiseTools
 * @since 7.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Advisory-tier check keys: surfaced, never alarming.
 *
 * @return string[]
 * @since 8.0.4
 */
function sn_health_advisory_checks() {
	// A defect must be able to REACH ZERO and stay there. These cannot: the
	// external web rots outside our control, and time, new notes and new tags
	// keep re-opening the rest.
	return array( 'external_links', 'link_opportunities', 'stale_posts_evergreen', 'tag_hygiene', 'jev_tags' );
}

/**
 * Total findings across every NON-advisory check in a scan.
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return int Sum of every fault-tier check's count (0 when there is no scan).
 */
function sn_health_finding_total( $scan ) {
	$scan  = sn_health_scan_for_surface( $scan );
	$total = 0;
	if ( ! is_array( $scan ) ) {
		return $total;
	}
	$advisory = sn_health_advisory_checks();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( in_array( (string) $key, $advisory, true ) ) {
			continue;
		}
		$total += (int) ( $check['count'] ?? 0 );
	}
	return $total;
}

/**
 * Total findings across advisory-tier checks only (the "N advisories" figure).
 *
 * ADVISORY IS A TIER, NOT A SURFACE. The tier is enumerated by key
 * (sn_health_advisory_checks()); the surface is where a check RENDERS. The
 * advisory-tier keys render on the `worklist` surface, so this counts the tier
 * wherever it lives and never narrows to one surface.
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return int
 * @since 8.0.4
 */
function sn_health_advisory_total( $scan ) {
	$total = 0;
	if ( ! is_array( $scan ) ) {
		return $total;
	}
	$advisory = sn_health_advisory_checks();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( in_array( (string) $key, $advisory, true ) ) {
			$total += (int) ( $check['count'] ?? 0 );
		}
	}
	return $total;
}

/**
 * True when a check carries a REPORT payload: the report-only tier.
 *
 * A report-only check raises zero findings BY DESIGN and its whole output is
 * the `report` array (contrast_tokens: an arithmetic pair table plus the
 * coverage sentence that says which tier it measured). The test is STRUCTURAL,
 * not a key allowlist, so a new report-only check is recognized the moment it
 * packs a report.
 *
 * @param mixed $check One check envelope from a scan.
 * @return bool
 * @since 10.83.0
 */
function sn_health_check_has_report( $check ) {
	return is_array( $check ) && ! empty( $check['report'] ) && is_array( $check['report'] );
}

/**
 * The report-only checks in a scan, scan order preserved.
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return array<string,array> key => check envelope.
 * @since 10.83.0
 */
function sn_health_report_checks( $scan ) {
	if ( ! is_array( $scan ) ) {
		return array();
	}
	$reports = array();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( sn_health_check_has_report( $check ) ) {
			$reports[ $key ] = $check;
		}
	}
	return $reports;
}

/**
 * The checks that genuinely PASSED: zero findings and no report payload.
 *
 * A report-only check also has zero findings, but it is a reading, not a pass
 * ("a clean sweep here is not a clean site", inc/health-contrast-tokens.php).
 * Callers pair this with sn_health_report_checks() and name the gap instead of
 * shrinking the denominator: sn_health_check_total() counts every check on the
 * health surface.
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return array<string,array> key => check envelope.
 * @since 10.83.0
 */
function sn_health_passing_checks( $scan ) {
	$scan = sn_health_scan_for_surface( $scan );
	if ( ! is_array( $scan ) ) {
		return array();
	}
	$passing = array();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( sn_health_check_has_report( $check ) ) {
			continue;
		}
		// A check that could not run is not a passing check. This accessor feeds
		// the "Checks passed N / M" card, the WP dashboard widget's numerator and
		// the rendered list of passing checks.
		if ( sn_health_check_is_skipped( $check ) ) {
			continue;
		}
		if ( 0 === (int) ( $check['count'] ?? 0 ) ) {
			$passing[ $key ] = $check;
		}
	}
	return $passing;
}

/**
 * Is this check reporting that it could not run?
 *
 * One predicate, so the ordering rule (a skip only counts as a skip when the
 * check produced no findings: evidence outranks absence) lives in exactly one
 * place.
 *
 * @since 11.33.0
 * @param array $check Packed check.
 * @return bool
 */
function sn_health_check_is_skipped( $check ) {
	if ( ! is_array( $check ) ) {
		return false;
	}
	// array_key_exists, not isset: `skipped => null` is the producer SAYING the
	// check ran, a MISSING key is an older cached scan. Both mean "ran", for
	// different reasons.
	$reason = array_key_exists( 'skipped', $check ) ? $check['skipped'] : null;
	return is_string( $reason ) && '' !== $reason && 0 === (int) ( $check['count'] ?? 0 );
}

/**
 * Why part of a check that DID produce findings was not judged, or ''.
 *
 * The other half of sn_health_check_is_skipped(): a check with findings and a
 * `skipped` reason ran partially (drift: some AI calls failed). The finding
 * cards on both Health twins and the MCP `flagged` rows read it from here.
 *
 * @param array $check Packed check.
 * @return string
 */
function sn_health_check_partial_reason( $check ) {
	if ( ! is_array( $check ) || 0 === (int) ( $check['count'] ?? 0 ) ) {
		return '';
	}
	$reason = $check['skipped'] ?? null;
	return is_string( $reason ) ? trim( $reason ) : '';
}

/**
 * The checks that could not run this scan, keyed as they are in the scan.
 *
 * A count alone tells a reader that something is missing without telling them
 * what to do about it, so each entry keeps its `skipped` reason.
 *
 * @since 11.33.0
 * @param array|null $scan A sn_health_last_scan() array.
 * @return array<string,array>
 */
function sn_health_skipped_checks( $scan ) {
	$scan = sn_health_scan_for_surface( $scan );
	if ( ! is_array( $scan ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( sn_health_check_is_skipped( $check ) ) {
			$out[ $key ] = $check;
		}
	}
	return $out;
}

/**
 * The checks other screens show that could not run, or covered a part, in this
 * scan: each with its label and its reason, in the scan's order.
 *
 * @param array|null $scan A sn_health_last_scan() array, not narrowed.
 * @return array<int,array{check:string,label:string,reason:string}>
 */
function sn_health_skipped_elsewhere( $scan ) {
	$all  = (array) ( is_array( $scan ) ? ( $scan['checks'] ?? array() ) : array() );
	$here = (array) ( sn_health_scan_for_surface( $scan )['checks'] ?? array() );
	$out  = array();
	foreach ( array_diff_key( $all, $here ) as $key => $check ) {
		$why = is_string( $check['skipped'] ?? null ) ? trim( $check['skipped'] ) : '';
		if ( '' !== $why ) {
			$out[] = array( 'check' => (string) $key, 'label' => (string) ( $check['label'] ?? $key ), 'reason' => $why );
		}
	}
	return $out;
}

/**
 * A scan narrowed to one surface, for any readout that speaks about "health".
 *
 * Every surface that says "health" narrows the same way, through here, so the
 * Health tab, the Dashboard card, the widgets and the MCP ability count the same
 * checks.
 *
 * The scan itself is never mutated: callers get a copy, and the full envelope
 * stays available for anything that genuinely wants every check.
 *
 * @param array|null $scan
 * @param string     $surface
 * @return array|null
 */
function sn_health_scan_for_surface( $scan, $surface = 'health' ) {
	if ( ! is_array( $scan ) || ! function_exists( 'sn_health_checks_for_surface' ) ) {
		return $scan;
	}
	$scan['checks'] = sn_health_checks_for_surface( $scan, $surface );
	return $scan;
}

/**
 * THE COUNTING ACCESSORS NARROW THEMSELVES. "How many findings" means "health
 * findings" wherever it is asked, so a new consumer is correct without scoping
 * the scan first. The two exceptions count wherever a check renders:
 * sn_health_advisory_total() and sn_health_report_checks(). Anything that wants
 * the whole envelope reads $scan['checks'] directly.
 *
 * Narrowing is idempotent, so a caller that already scoped (the Health tab)
 * loses nothing by passing a scoped scan in.
 */

/**
 * The COMPLETE partition of the health surface's checks, in one place.
 *
 * "17 / 21 passed" invites the reader to take the difference for failures, so
 * every check outside the numerator is named by its tier. The buckets are
 * mutually exclusive and MUST sum to the total, so a new tier has to be counted
 * here. tests/health-skipped-checks.php asserts the sum.
 *
 * Precedence matches sn_health_passing_checks(): a report is a report first.
 *
 * @param array|null $scan
 * @return array{passed:int,findings:int,advisories:int,reports:int,skipped:int,total:int}
 */
function sn_health_check_partition( $scan ) {
	$out = array( 'passed' => 0, 'findings' => 0, 'advisories' => 0, 'reports' => 0, 'skipped' => 0, 'total' => 0 );
	if ( ! is_array( $scan ) ) {
		return $out;
	}
	// Scoped like the total it explains: sn_health_passed_meta() promises that
	// `passed + (what it names) === total`. A check that renders on another
	// surface is named by the tab's "Also scanned, shown elsewhere" block.
	$scan          = sn_health_scan_for_surface( $scan );
	$advisory_keys = sn_health_advisory_checks();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		++$out['total'];
		if ( sn_health_check_has_report( $check ) ) {
			++$out['reports'];
			continue;
		}
		// Tested BEFORE the zero-count branch below: a skipped check also has
		// zero findings, and after that branch it would count as passed.
		//
		// EVIDENCE OUTRANKS ABSENCE: a check that bailed out but had already
		// found something is filed under its findings. Reporting a live defect as
		// "skipped" would discard it.
		if ( sn_health_check_is_skipped( $check ) ) {
			++$out['skipped'];
			continue;
		}
		if ( 0 === (int) ( $check['count'] ?? 0 ) ) {
			// An advisory check with nothing to say has genuinely passed.
			++$out['passed'];
			continue;
		}
		if ( in_array( (string) $key, $advisory_keys, true ) ) {
			++$out['advisories'];
			continue;
		}
		++$out['findings'];
	}
	return $out;
}

/**
 * The one-line accounting for everything that is NOT in the passed numerator.
 *
 * Returns '' when every check passed. Otherwise it names each bucket, so
 * `passed + (what this line lists) === total` always closes on screen. Counts
 * CHECKS, never items: a check with 18 findings is one check with findings.
 *
 * @param array|null $scan
 * @return string
 */
function sn_health_passed_meta( $scan ) {
	$p     = sn_health_check_partition( $scan );
	$parts = array();
	if ( $p['findings'] > 0 ) {
		$parts[] = sprintf( '%d with findings', $p['findings'] );
	}
	if ( $p['advisories'] > 0 ) {
		$parts[] = sprintf( '%d advisory-only', $p['advisories'] );
	}
	if ( $p['reports'] > 0 ) {
		$parts[] = sprintf( '%d report-only', $p['reports'] );
	}
	// Named, never silently dropped from the numerator. The reader has to be
	// able to reconcile the line: passed + everything named here === total.
	if ( $p['skipped'] > 0 ) {
		$parts[] = sprintf( '%d skipped', $p['skipped'] );
	}
	if ( ! $parts ) {
		return '';
	}
	return implode( ' · ', $parts ) . ': not counted as passed';
}

/**
 * The pill beside the finding count, for the Dashboard's Health card and the
 * Health tab's hero: findings first, then the checks that could not run, and
 * "all clear" only when every check ran.
 *
 * @param array|null $scan A sn_health_last_scan() array.
 * @return array{kind:string,text:string}
 */
function sn_health_findings_pill( $scan ) {
	if ( sn_health_finding_total( $scan ) > 0 ) {
		return array( 'kind' => 'warn', 'text' => 'issues found' );
	}
	if ( 0 === sn_health_check_total( $scan ) ) {
		return array( 'kind' => 'warn', 'text' => 'no checks ran' );
	}
	$skipped = count( sn_health_skipped_checks( $scan ) );
	return $skipped > 0
		? array( 'kind' => 'warn', 'text' => sprintf( '%d could not run', $skipped ) )
		: array( 'kind' => 'ok', 'text' => 'all clear' );
}

/**
 * Total number of checks on the health surface (regardless of findings): the
 * denominator for "M checks passed" (all clear) and "F of M checks flagged".
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return int Count of every health-surface check the scan ran (0 when there is no scan).
 * @since 7.1.0
 */
function sn_health_check_total( $scan ) {
	$scan = sn_health_scan_for_surface( $scan );
	if ( ! is_array( $scan ) ) {
		return 0;
	}
	return count( (array) ( $scan['checks'] ?? array() ) );
}

/**
 * The NON-advisory checks that have findings, ranked by count (descending).
 *
 * Equal counts keep their scan (definition) order — PHP 8's sort is stable.
 * Advisory-tier checks never appear here (they must not drive attention
 * strips / review pills); their counts live in sn_health_advisory_total().
 *
 * @param array|null $scan A sn_health_last_scan() array (or null / non-array).
 * @return array<string,array> key => check envelope, count>0 only, count-desc.
 */
function sn_health_flagged_checks( $scan ) {
	$scan = sn_health_scan_for_surface( $scan );
	if ( ! is_array( $scan ) ) {
		return array();
	}
	$advisory = sn_health_advisory_checks();
	$flagged  = array();
	foreach ( (array) ( $scan['checks'] ?? array() ) as $key => $check ) {
		if ( in_array( (string) $key, $advisory, true ) ) {
			continue;
		}
		if ( (int) ( $check['count'] ?? 0 ) > 0 ) {
			$flagged[ $key ] = $check;
		}
	}
	uasort( $flagged, static function ( $a, $b ) {
		return (int) ( $b['count'] ?? 0 ) <=> (int) ( $a['count'] ?? 0 );
	} );
	return $flagged;
}

/**
 * Humanize a scan-elapsed value: sub-second stays milliseconds ("412ms"),
 * one second and up reads as seconds with one decimal ("22.2s"). Shared by
 * the Health hero and the Insights rail status box.
 *
 * @param int $ms Elapsed milliseconds.
 * @return string
 * @since 8.0.1
 */
function snt_health_format_elapsed( $ms ) {
	$ms = (int) $ms;
	if ( $ms >= 1000 ) {
		return sprintf( '%.1fs', $ms / 1000 );
	}
	return $ms . 'ms';
}
