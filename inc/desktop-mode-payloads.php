<?php
/**
 * Signal & Noise Tools: the data layer behind the widgets.
 *
 * The health summary that rides the localize, the 14-day view series and the
 * machine-readers summary behind their own REST routes, and the living-tree
 * traffic filter.
 *
 * THE SPLIT RULE: cheap + durable → localize; anything costing real queries →
 * REST, fetched on render. The block comment below states why.
 *
 * null IS NOT 0 throughout. A source that has never been measured returns
 * null so the widget can render an honest empty state instead of a fabricated
 * zero or a fake pass.
 *
 * @package SignalNoiseTools
 * @since 9.52.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ─────────────────────────────────────────────────────────────────────
 * What rides the page load, and what waits for a widget:
 *
 *   - CHEAP + DURABLE (the health scan) → localized into window.snDesktopData.
 *     It is one non-autoloaded option read, and the payload rides a <script>
 *     tag we already emit.
 *   - The 14-DAY VIEW SERIES → REST, fetched on render. It reads the durable
 *     wp_sn_analytics_daily rollup table via $wpdb (inc/analytics-read.php), a
 *     long series plus three window totals. Localizing would spend those queries
 *     on EVERY wp-admin page load, for a widget the user may not have enabled.
 *   - The MACHINE READERS → REST, for the same reason: they come from the edge
 *     sensor.
 * ───────────────────────────────────────────────────────────────────── */

/**
 * Percentage change between two windows.
 *
 * Returns null rather than INF/NAN when the prior window is zero: there is
 * no meaningful "percent up from nothing", and a JSON-encoded INF is not
 * valid JSON. The widget renders a bare total when delta_pct is null.
 *
 * @param int|float $current Current-window total.
 * @param int|float $prior   Prior-window total.
 * @return float|null Signed percentage, or null when incomputable.
 */
function snt_desktop_delta_pct( $current, $prior ) {
	if ( ! is_numeric( $current ) || ! is_numeric( $prior ) || (float) $prior === 0.0 ) {
		return null;
	}
	return round( ( ( (float) $current - (float) $prior ) / (float) $prior ) * 100, 1 );
}

/**
 * Content-health summary for the localize payload.
 *
 * DERIVES pass/fail through the existing single-source-of-truth helpers in
 * inc/health-summary.php rather than re-deriving it here. A scan's `checks`
 * is a MAP of key => { count, findings, label, fix_hint, skipped }: there is no
 * "passed" flag in the model. "Passed" means a check that ran with zero findings
 * and carries no report, and advisory-tier checks (sn_health_advisory_checks())
 * carry findings by nature and must never read as failures.
 *
 * NULL when no scan has ever run, not a synthetic "0/0 passed", which would
 * render as a green all-clear.
 *
 * @return array{passed:int,report_only:int,total:int,all_passed:bool,scanned_at:int,skipped:array,flagged:array,flagged_more:int,findings_total:int}|null
 */
function snt_health_summary_for_localize() {
	$scan = sn_health_last_scan();
	if ( ! is_array( $scan ) || empty( $scan['checks'] ) || ! is_array( $scan['checks'] ) ) {
		return null;
	}

	// The HEALTH surface only, the same checks the Health tab counts, so the
	// widget never disagrees with the tab it links to.
	$scan['checks'] = sn_health_checks_for_surface( $scan, 'health' );
	if ( ! $scan['checks'] ) {
		return null;
	}

	$flagged_map = sn_health_flagged_checks( $scan );
	$flagged_n   = count( $flagged_map );

	// Report-only checks raise zero findings BY DESIGN, so `total - flagged` would
	// count them as passes. This widget drops them from the DENOMINATOR as well as
	// the numerator, unlike the Health tab, and `report_only` lets the card name
	// the gap. It reads 0 while every report-only check renders on Integrity; the
	// rule stays for a report-only check on the health surface.
	$report_n = count( (array) sn_health_report_checks( $scan ) );
	$total    = max( 0, sn_health_check_total( $scan ) - $report_n );
	$passed   = count( (array) sn_health_passing_checks( $scan ) );

	// WHICH checks failed, not just how many, in sn_health_flagged_checks()'s own
	// order (count-desc, no advisory tier). Capped at 4: the card is a glance, and
	// "+N more" is honest about the tail.
	$flagged = array();
	foreach ( $flagged_map as $key => $check ) {
		$flagged[] = array(
			'key'   => (string) $key,
			'label' => (string) ( $check['label'] ?? $key ),
			'count' => (int) ( $check['count'] ?? 0 ),
		);
	}
	$shown = array_slice( $flagged, 0, 4 );

	// A check that could not run is neither a pass nor a finding, so the card
	// names it.
	$skipped = array();
	foreach ( sn_health_skipped_checks( $scan ) as $key => $check ) {
		$skipped[] = array(
			'label'  => (string) ( $check['label'] ?? $key ),
			'reason' => (string) ( is_string( $check['skipped'] ?? null ) ? $check['skipped'] : '' ),
		);
	}

	return array(
		'passed'         => $passed,
		// Report-only checks, excluded from BOTH passed and total above.
		'report_only'    => $report_n,
		'total'          => $total,
		'all_passed'     => 0 === $flagged_n,
		// sn_health_run_scan() stores scanned_at as time() — an INT timestamp.
		'scanned_at'     => (int) ( $scan['scanned_at'] ?? 0 ),
		'skipped'        => $skipped,
		'flagged'        => $shown,
		'flagged_more'   => max( 0, count( $flagged ) - count( $shown ) ),
		// Never counts an advisory check: those carry findings by nature
		// (sn_health_advisory_checks()).
		'findings_total' => (int) sn_health_finding_total( $scan ),
	);
}

/**
 * The 14-day view series behind SN Traffic (the sn-site-views widget), with
 * the who-and-from-where groups it paints under the sparkline.
 *
 * Transient-cached for 15 minutes: SN Traffic polls every five, and the rollup
 * only changes when its cron runs.
 *
 * Fail-soft shape: an empty rollup (fresh install, or simply no traffic in
 * the window) returns days:[] / total:0 / delta_pct:null, an honest empty
 * state. A read that FAILED (a missing table included) is a 500, never an
 * empty window, and is not cached.
 *
 * @return WP_REST_Response|WP_Error A failed analytics read is an error, never an empty window.
 */
function snt_desktop_site_views_payload() {
	$today = substr( (string) current_time( 'mysql' ), 0, 10 );
	$from  = gmdate( 'Y-m-d', strtotime( $today . ' -13 days' ) );

	// The key carries the local day, because a flat key cached at 23:58 would keep
	// serving the previous day's window after midnight, and the plugin version, so
	// a release that reshapes the payload is read at once.
	$cache_key = 'sn_desktop_site_views_' . $today . '_' . SNT_VERSION;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return new WP_REST_Response( $cached, 200 );
	}

	// THE FIT WINDOW. The forecast engine suppresses below
	// SN_ANALYTICS_FORECAST_MIN_POINTS (21), so the 14-day DISPLAY window alone
	// would never give a forecast. Fetch ONE longer series and slice it: the last
	// 14 days draw the sparkline, the whole history feeds the fit. The history is
	// the engine's own (90 days), so the card and Insights forecast the same
	// series the same way.
	$fit_days = defined( 'SN_ANALYTICS_FORECAST_HISTORY_DAYS' ) ? (int) SN_ANALYTICS_FORECAST_HISTORY_DAYS : 90;
	$fit_from = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $fit_days - 1 ) . ' days' ) );

	// The shared readers answer a FAILED query with [] or zeros (their contract),
	// so each read is followed by a look at the database's own error. Without it a
	// failure would paint as "No views" and be cached.
	$db_failed  = static fn() => function_exists( 'snt_desktop_db_failed' ) && snt_desktop_db_failed();
	// A totals read says it failed in its own answer: the honest fields read
	// null, and unique_visitor_days is an integer (0 included) on every read
	// that answered. last_error alone can miss it: the reader looks up an
	// option after its query, and on a cold cache that lookup clears it.
	$totals_failed = static fn( $t ) => ! is_array( $t ) || null === ( $t['unique_visitor_days'] ?? null );
	$failed     = false;
	$fit_series = array();
	$raw    = sn_analytics_daily_series( $fit_from, $today, 'human', 'day' );
	$failed = $db_failed();
	if ( is_array( $raw ) ) {
		$fit_series = $raw;
	}

	// The sparkline shows only the display window.
	$days = array();
	foreach ( $fit_series as $row ) {
		$day = (string) ( $row['day'] ?? '' );
		if ( '' !== $day && $day >= $from ) {
			$days[] = array(
				'date'  => $day,
				'views' => (int) ( $row['views'] ?? 0 ),
			);
		}
	}

	$total      = 0;
	$delta_pct  = null;
	$delta_base = null;
	$this_window = sn_analytics_range_totals( $from, $today, 'human' );
	$failed      = $failed || $db_failed() || $totals_failed( $this_window );
	$total       = (int) ( $this_window['views'] ?? 0 );

	// The delta compares FULL days: the 14 days through yesterday against the 14
	// before. The headline window ends with today, still filling in; set against
	// 14 full days it reads 4 to 7 percent low on flat traffic.
	$full_to    = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
	$full_from  = gmdate( 'Y-m-d', strtotime( $today . ' -14 days' ) );
	$prior_to   = gmdate( 'Y-m-d', strtotime( $today . ' -15 days' ) );
	$prior_from = gmdate( 'Y-m-d', strtotime( $today . ' -28 days' ) );
	$full       = sn_analytics_range_totals( $full_from, $full_to, 'human' );
	$failed     = $failed || $db_failed() || $totals_failed( $full );
	$prior      = sn_analytics_range_totals( $prior_from, $prior_to, 'human' );
	$failed     = $failed || $db_failed() || $totals_failed( $prior );
	$delta_pct  = snt_desktop_delta_pct( (int) ( $full['views'] ?? 0 ), (int) ( $prior['views'] ?? 0 ) );
	// The two counts the delta compares, so the card's "meaningful change"
	// floor reads them rather than back-solving from the headline total.
	$delta_base = array( 'current' => (int) ( $full['views'] ?? 0 ), 'prior' => (int) ( $prior['views'] ?? 0 ) );
	if ( $failed ) {
		// 500, never 503: Cloudflare replaces an origin 503 page. The card keeps
		// its last reading and says so; nothing is cached.
		return new WP_Error( 'snt_views_read_failed', __( 'The analytics read failed.', 'signal-and-noise-tools' ), array( 'status' => 500 ) );
	}

	// The forecast, or nothing. sn_analytics_forecast_of() encodes the honesty
	// gates: under 21 points → null, zero median level → null, and `confidence` is
	// the backtest's MEASURED interval coverage. Its verdict passes through
	// UNCHANGED, with no fallback.
	$forecast = null;
	if ( function_exists( 'sn_analytics_forecast_of' ) && $fit_series ) {
		$signal = sn_analytics_forecast_of( 'site_views', 'Site views', $fit_series, $fit_from, $today );
		if ( is_array( $signal ) && isset( $signal['value'], $signal['interval']['low'], $signal['interval']['high'] ) ) {
			$forecast = array(
				'value'      => $signal['value'],
				'interval'   => array(
					'low'  => $signal['interval']['low'],
					'high' => $signal['interval']['high'],
				),
				'confidence' => (string) ( $signal['confidence'] ?? 'low' ),
				// Mirrors the engine's SN_ANALYTICS_FORECAST_HORIZON default, which
				// is what forecast_of() used above (we pass no $opts override).
				'horizon'    => 7,
			);
		}
	}

	$payload = array(
		'days'        => $days,
		// The window the days fall in: the card places each day at its date, so a
		// day with no row reads as a gap, not as squeezed-out time.
		'window'      => array( 'from' => $from, 'to' => $today ),
		'total'       => $total,
		'delta_pct'    => $delta_pct,
		'delta_base'   => $delta_base,
		'forecast'     => $forecast,
		// When these figures were read; the card's "Read at" foot. Inside the
		// 15-minute cache on purpose: it is the time of the reading, not of the request.
		'generated_at' => time(),
	);

	// The keys below are ADDITIVE and OPTIONAL: a producer that is null or absent
	// omits its key; a measured 0 is an answer and stays.

	// Today's views from the fit series fetched above, so no second query. The
	// payload is cached 15 minutes, so this number lags up to that long.
	foreach ( $fit_series as $row ) {
		if ( ! is_array( $row ) || (string) ( $row['day'] ?? '' ) !== $today ) {
			continue;
		}
		if ( array_key_exists( 'views', $row ) && null !== $row['views'] ) {
			$payload['today'] = (int) $row['views'];
			// An exact, fresh count replaces the weighted estimate.
			$exact = function_exists( 'sn_analytics_exact_today' ) ? sn_analytics_exact_today() : null;
			if ( null !== $exact ) {
				$payload['today']       = $exact['views'];
				$payload['today_exact'] = true;
				// Sessions lists only the rows Analytics Engine kept; when that is
				// fewer, say how many it lists (the rest were sampled away). Only from
				// stored rows read with the exact count: an older same-day last-good is
				// fewer because the day went on, not from sampling.
				$kept = sn_analytics_today_stored_beside( $exact['read_at'] );
				if ( null !== $kept && $kept < $exact['views'] ) {
					$payload['today_listed'] = $kept;
				}
			} elseif ( function_exists( 'sn_analytics_today_is_estimate' ) && sn_analytics_today_is_estimate() ) {
				// Additive: present only when today is known to be a sampled estimate.
				$payload['today_estimate'] = true;
			}
		}
		break;
	}

	// Feed opens under Today so far (feed readers never click through).
	if ( function_exists( 'snt_feed_opens_live' ) ) {
		$payload['feed_line'] = snt_feed_opens_line( snt_feed_opens_live( (array) get_option( SNT_FEED_OPENS_OPT, array() ), time() ) );
	}

	// Presumed-human visitor-days likely automated over the same window, beside the
	// views (never subtracted; null when none measured).
	if ( function_exists( 'sn_analytics_likely_automated' ) ) {
		$payload['likely_automated'] = sn_analytics_likely_automated( $from, $today, 'human' );
	}
	// The strict human figure under the headline: the same views less strict rule
	// v2's two removals, from the nightly store (no AE read).
	if ( function_exists( 'sn_analytics_strict_human' ) && is_array( $this_window ) ) {
		$payload['strict'] = sn_analytics_strict_human( $from, $today, $this_window );
	}

	// Reads (proven reading) lead the card; views and strictly human views are the
	// lines under it. From the nightly store, no AE read.
	if ( function_exists( 'sn_analytics_reads_figure' ) ) {
		$payload['reads'] = sn_analytics_reads_figure( $from, $today, 'human' );
	}

	// The audience and feed-subscriber rows, on the same 15-minute cache.
	if ( function_exists( 'snt_desktop_traffic_groups' ) ) {
		$payload['groups'] = snt_desktop_traffic_groups( array( 'from' => $from, 'to' => $today, 'days' => 14 ) );
	}
	// The reach row at the top of the audience part; omitted when it cannot be read.
	$reach = function_exists( 'snt_desktop_traffic_reach' ) ? snt_desktop_traffic_reach( array( 'from' => $from, 'to' => $today, 'days' => 14 ) ) : null;
	if ( null !== $reach ) {
		$payload['reach'] = $reach;
	}

	set_transient( $cache_key, $payload, 15 * MINUTE_IN_SECONDS );
	return new WP_REST_Response( $payload, 200 );
}

add_action( 'rest_api_init', function() {
	register_rest_route( 'signal-noise/v1', '/desktop/site-views', array(
		'methods'             => 'GET',
		'callback'            => 'snt_desktop_site_views_payload',
		'permission_callback' => function() {
			return current_user_can( 'manage_options' );
		},
	) );

	register_rest_route( 'signal-noise/v1', '/desktop/machine-readers', array(
		'methods'             => 'GET',
		'callback'            => 'snt_desktop_machine_readers_payload',
		'permission_callback' => function() {
			return current_user_can( 'manage_options' );
		},
	) );
} );

/**
 * Living-tree traffic.
 *
 * The shell's wallpaper renders a tree whose wind responds to site traffic, and
 * its docs invite analytics plugins to supply the real number via this filter.
 * Feed it our 14-day first-party human view total.
 *
 * Cast to int: the shell types the filtered value as int.
 */
add_filter( 'openstation_living_tree_traffic', function( $views ) {
	$today  = substr( (string) current_time( 'mysql' ), 0, 10 );
	$from   = gmdate( 'Y-m-d', strtotime( $today . ' -13 days' ) );
	$totals = sn_analytics_range_totals( $from, $today, 'human' );
	return (int) ( $totals['views'] ?? $views );
} );

/**
 * Payload for SN Provenance's machine-readers rows.
 *
 * The small set a glance needs: totals, top families, declared AI-training reads
 * (and how many of those touched the rights files), plus the sensor's version
 * and crawler-list verdict so the reader knows whether to trust the numbers. A
 * failed or unconfigured read returns ok:false with the reason, never a zero:
 * "no data" is not "no crawlers".
 *
 * @return array
 */
function snt_desktop_machine_readers_payload() {
	// The ONE builder every machine-readers summary uses, so the card and the
	// ability cannot drift.
	$payload = snt_mr_summary_payload( 30 );
	if ( ! empty( $payload['ok'] ) ) {
		$read = snt_mr_fetch( 30 ); // the same read the summary made; memoized.
		// Not when the read hit the edge's row cap: the split would be of the
		// newest rows only and would read as the whole.
		if ( ! empty( $read['ok'] ) && empty( $read['truncated'] ) ) {
			$payload['edge_verified'] = snt_desktop_machine_readers_identity( (array) ( $read['rows'] ?? array() ) );
		}
		// The card's words (labels, reason rows, the AI-training description), from
		// the one vocabulary. Desktop only: the summary ability, and so the remote
		// contract, does not carry them.
		if ( function_exists( 'snt_mr_reader_words' ) ) {
			$payload += snt_mr_reader_words( $payload, null !== ( $payload['edge_verified']['vendor_verified'] ?? null ) );
		}
		// The prior 30 days, for the top family's share change: one sensor read
		// of 60 days (cached per window length, as the Machine Readers leaf's
		// delta cards read it), split locally. A capped or failed read gives no
		// prior, so no change is shown rather than one built on half a window.
		$prior = null;
		$wide = snt_mr_fetch( 60 );
		if ( ! empty( $wide['ok'] ) && empty( $wide['truncated'] ) ) {
			$prior = snt_mr_split_windows( (array) ( $wide['rows'] ?? array() ), 30, gmdate( 'Y-m-d' ) )['prior'];
		}
		// Not on a capped current read either: its family hits are the newest
		// rows only, while the total is exact, so the share would be understated.
		$top = ! empty( $read['ok'] ) && empty( $read['truncated'] ) ? snt_desktop_machine_readers_top_family( $payload, $prior ) : null;
		if ( null !== $top ) {
			$payload['top_family'] = $top;
		}
	}
	return $payload;
}

/**
 * Who the readers are, as far as the edge measured it. PURE. A user agent is
 * a claim; `verified` is Cloudflare vouching for the client, or a read from
 * inside the vendor's published IP ranges; `not_measured` is a read from before
 * the edge recorded the network; the rest named themselves and were not vouched
 * for.
 *
 * Measured is decided by the row's DAY, the way the rights evidence decides it
 * (sn_rights_evidence_identity_class()): verification began on a known date,
 * one worker version before the network was recorded, so an empty network is
 * not "not measured".
 *
 * `first_party` is this site's own tools (the sensor's first_party
 * flag), a part of its own whatever Cloudflare says of them: they are not
 * readers, so they sit in none of the other three.
 *
 * Two parts inside the four, for the rows nested under them:
 * `vendor_verified` is the part of `verified` that rests on the vendor's
 * published IP ranges (null when no row carried the field: not measured,
 * never 0), and `control_token` the part of `unverified` that presented a
 * robots.txt control token.
 *
 * @param array $rows Sensor rows { day, hits, verified_bot, vendor_verified, network, first_party, agent }.
 * @return array{verified:int,unverified:int,not_measured:int,first_party:int,vendor_verified:int|null,control_token:int}
 */
function snt_desktop_machine_readers_identity( array $rows ) {
	$out = array( 'verified' => 0, 'unverified' => 0, 'not_measured' => 0, 'first_party' => 0, 'vendor_verified' => null, 'control_token' => 0 );
	foreach ( $rows as $row ) {
		$hits = is_array( $row ) ? max( 0, (int) ( $row['hits'] ?? 0 ) ) : 0;
		if ( is_array( $row ) && '' !== (string) ( $row['vendor_verified'] ?? '' ) ) {
			$out['vendor_verified'] = (int) $out['vendor_verified']; // measured: from here on a count.
		}
		if ( is_array( $row ) && ! empty( $row['first_party'] ) ) {
			$out['first_party'] += $hits;
			continue;
		}
		$bot = is_array( $row ) ? (string) ( $row['verified_bot'] ?? '' ) : '';
		$day = is_array( $row ) ? (string) ( $row['day'] ?? '' ) : '';
		if ( function_exists( 'sn_rights_evidence_identity_class' ) && '' !== $day ) {
			$class = sn_rights_evidence_identity_class( $day, $bot );
			// Taxonomy 1.6.0: a read inside the vendor's published IP ranges is verified too.
			$vendor = 'unverified' === $class && '1' === (string) ( $row['vendor_verified'] ?? '' );
			$class  = $vendor ? 'verified' : $class;
			$out[ 'unverifiable' === $class ? 'not_measured' : $class ] += $hits;
			if ( $vendor ) {
				$out['vendor_verified'] += $hits; // measured above: the row carried '1'.
			}
			$out['control_token']   += 'unverified' === $class && function_exists( 'snt_mr_is_impersonation' ) && snt_mr_is_impersonation( $row ) ? $hits : 0;
		} elseif ( '' !== $bot ) {
			$out['verified'] += $hits;
		} elseif ( '' === (string) ( $row['network'] ?? '' ) ) {
			$out['not_measured'] += $hits; // no day to class by: the older rule.
		} else {
			$out['unverified'] += $hits;
		}
	}
	return $out;
}

/**
 * The top crawler family and its share of the window's machine reads, with the
 * share over the prior window when its rows were read. PURE. Null when there
 * are no families or no reads: the row is left out, never painted as 0%.
 *
 * The prior share is set only when the prior rows cover every day of the
 * prior window (one row per UTC day at least): a 60-day read can hold only a
 * few prior days (a young sensor, a retention edge), and a share over those
 * would pass a partial window off as the whole. Coverage that cannot be
 * established gives no prior share, never an approximation.
 *
 * @param array      $payload    The machine-readers summary (families, total).
 * @param array|null $prior_rows Sensor rows of the prior window; null when not read.
 * @param int        $days       The prior window's length in days.
 * @return array{family:string,share:int,prior_share:int|null}|null
 */
function snt_desktop_machine_readers_top_family( array $payload, $prior_rows, $days = 30 ) {
	// The top family among READERS (reader_families: this site's own tools,
	// control tokens and impostors left out), as a share of reader reads. A
	// payload without the field falls back to families over the total.
	$readers = isset( $payload['reader_families'] ) && is_array( $payload['reader_families'] );
	// other-bot and unclassified-machine are the buckets for bots the taxonomy
	// cannot name, not families; the row names the top identified reader, or is
	// left out when only buckets read. reader_families is the top
	// SN_MR_TOP_FAMILIES (3) before this filter, so with two buckets skipped one
	// named family survives whenever three or more read; a third bucket here, or
	// a smaller slice, would break that.
	$named   = $readers ? array_values( array_filter( $payload['reader_families'], static fn( $f ) => is_array( $f ) && ! in_array( (string) ( $f['family'] ?? '' ), array( 'other-bot', 'unclassified-machine' ), true ) ) ) : array();
	$top     = $readers ? ( $named[0] ?? null ) : ( $payload['families'][0] ?? null );
	$tokens  = $readers ? array_sum( array_map( static fn( $i ) => (int) ( $i['hits'] ?? 0 ), array_merge( (array) ( $payload['impersonations'] ?? array() ), (array) ( $payload['impostors'] ?? array() ) ) ) ) : 0;
	$total   = (int) ( $payload['total'] ?? 0 ) - ( $readers ? (int) ( $payload['first_party'] ?? 0 ) : 0 ) - $tokens;
	if ( ! is_array( $top ) || '' === (string) ( $top['family'] ?? '' ) || $total < 1 ) {
		return null;
	}
	$family = (string) $top['family'];
	$prior  = null;
	$covered = array();
	foreach ( (array) $prior_rows as $r ) {
		if ( is_array( $r ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $r['day'] ?? '' ) ) ) {
			$covered[ (string) $r['day'] ] = true;
		}
	}
	if ( is_array( $prior_rows ) && count( $covered ) >= max( 1, (int) $days ) ) {
		$hits = array();
		$ctx  = function_exists( 'snt_mr_credit_context' ) ? snt_mr_credit_context( $prior_rows ) : null;
		foreach ( $prior_rows as $r ) {
			$own = $readers && ( ! empty( $r['first_party'] ) || ( null !== $ctx && ! snt_mr_is_credited( $r, $ctx ) ) );
			if ( is_array( $r ) && '' !== (string) ( $r['family'] ?? '' ) && ! $own ) {
				$hits[ (string) $r['family'] ] = (int) ( $hits[ (string) $r['family'] ] ?? 0 ) + max( 0, (int) ( $r['hits'] ?? 0 ) );
			}
		}
		$all   = array_sum( $hits );
		$prior = $all > 0 ? (int) round( 100 * (int) ( $hits[ $family ] ?? 0 ) / $all ) : null;
	}
	return array(
		'family'      => $family,
		'share'       => (int) round( 100 * (int) ( $top['hits'] ?? 0 ) / max( 1, $total ) ),
		'prior_share' => $prior,
	);
}
