<?php
/**
 * Signal & Noise Tools: admin-tab-dashboard.php, the tab renderer and the
 * attention cards.
 *
 * Split from inc/admin-tab-dashboard.php (house line cap, 2026-10-16); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The classic tab: the same data, painted as wp-admin markup.
 *
 * @return void
 */
function snt_dashboard_tab_render() {
	$data = snt_dashboard_tab_data();
	if ( null === $data ) {
		return;
	}
	// The Analytics app's 30d window: the site's days, which key the daily table.
	$series = array();
	if ( function_exists( 'sn_analytics_config' ) && sn_analytics_config() && function_exists( 'sn_analytics_daily_series' ) ) {
		list( $from, $to ) = snt_analytics_range_dates( 30 );
		$series            = sn_analytics_daily_series( $from, $to, 'human', 'day' );
	}
	// Label only (2026-11-17): days Analytics Engine sampled carry `estimated`; the trend says how many.
	$series = function_exists( 'sn_analytics_mark_estimated' ) ? sn_analytics_mark_estimated( (array) $series ) : $series;

	// ── THE SIGNALS ── every one carries a comparison. A bare number cannot be
	// judged (Few, context over isolation), and v11.29.x shipped four of five
	// with nothing to judge them against.
	$signals = sn_dash_signals_from_measurement( function_exists( 'snt_dashboard_measurement_data' ) ? snt_dashboard_measurement_data() : array() );

	sn_dash_render_screen(
		$data['checks'],
		$data['components'],
		$signals,
		array(
			'subline'           => $data['subline'],
			'series'            => is_array( $series ) ? $series : array(),
			'panels'            => $data['panels'],
			'check_updates_url' => $data['check_updates_url'],
		)
	);

	// ── 2. ATTENTION STRIP ── one warning row, only when something is off.
	snt_dashboard_render_attention_strip( $data['runs'], $data['override_count'] );

	// ── DIAGNOSTICS ── the database overrides, when any exist.
	snt_dashboard_render_diagnostics( $data['overrides'] );
}

/**
 * The attention cards, in reading order: Provenance, Health, Cron.
 *
 * Every card is sourced ONLY from data the plugin already computes, and every
 * accessor is function_exists / config guarded: when a source is genuinely
 * absent the card is OMITTED (never fabricated). The pill on each card reuses
 * the existing .sn-pill ok/warn/err vocabulary.
 *
 * @since 6.43.0
 * @return array<int,array<string,mixed>> Cards, as sn_admin_glance_grid() takes them.
 */
function snt_dashboard_glance_cards() {
	$cards = array();

	// ── Provenance: confirmed count + pending pill. Only when provenance is
	// active AND the Worker is configured — an unconfigured install dispatches
	// nothing, so a "0 confirmed / all anchored" card would imply integrity that
	// isn't there. Omit it instead (this file never fabricates a card).
	//
	// Counts come from snt_prov_anchor_overview() — each Note's LATEST anchor,
	// the SAME source the anchor-status ability serves — never a sum over
	// every historical commit (the old sn_prov_admin_system_status() path
	// counted all chain versions, so the card and the ability disagreed the
	// moment any note carried more than one version). A pending version >= 2
	// is an UPDATE of a published note re-anchoring, named as such on the
	// pill instead of blending into the new-note count. ──
	if ( function_exists( 'sn_prov_active' ) && sn_prov_active()
		&& function_exists( 'sn_prov_worker_url' ) && '' !== sn_prov_worker_url()
		&& function_exists( 'snt_prov_anchor_overview' ) ) {
		$ov        = snt_prov_anchor_overview();
		$confirmed = (int) ( $ov['confirmed'] ?? 0 );
		$rows      = isset( $ov['pending'] ) && is_array( $ov['pending'] ) ? $ov['pending'] : array();
		$updates   = 0;
		foreach ( $rows as $row ) {
			if ( (int) ( $row['version'] ?? 0 ) >= 2 ) {
				++$updates;
			}
		}
		$fresh = count( $rows ) - $updates;
		$parts = array();
		if ( $fresh > 0 ) {
			$parts[] = sprintf( '%s pending', number_format_i18n( $fresh ) );
		}
		if ( $updates > 0 ) {
			$parts[] = sprintf( ( 1 === $updates ? '%s update anchoring' : '%s updates anchoring' ), number_format_i18n( $updates ) );
		}
		$cards[] = array(
			'label' => 'Provenance',
			'href'      => admin_url( 'admin.php?page=sn-theme-options&tab=tools&sub=provenance' ),
			'value' => sprintf( '%s confirmed', number_format_i18n( $confirmed ) ),
			'pill'  => empty( $parts )
				? array( 'kind' => 'ok', 'text' => 'all anchored' )
				: array( 'kind' => 'warn', 'text' => implode( ' · ', $parts ) ),
		);
	}

	// ── Health: total findings + scan age. ──
	if ( function_exists( 'sn_health_last_scan' ) ) {
		$scan = sn_health_last_scan();
		if ( is_array( $scan ) ) {
			// Scoped inside sn_health_finding_total() since v11.16.1.
			$findings = sn_health_finding_total( $scan );
			$age  = ! empty( $scan['scanned_at'] ) ? human_time_diff( (int) $scan['scanned_at'], time() ) . ' ago' : 'age unknown';
			$cards[] = array(
				'label'     => 'Health',
			'href'      => admin_url( 'admin.php?page=sn-theme-options&tab=monitoring&sub=health' ),
				'value'     => sprintf( '%d finding%s', $findings, 1 === $findings ? '' : 's' ),
				'pill'      => array(
					'kind' => $findings > 0 ? 'warn' : 'ok',
					'text' => $findings > 0 ? 'issues found' : 'all clear',
				),
				'meta_html' => esc_html( 'scanned ' . $age ),
			);
		} else {
			$cards[] = array(
				'label'     => 'Health',
			'href'      => admin_url( 'admin.php?page=sn-theme-options&tab=monitoring&sub=health' ),
				'value'     => 'no scan',
				'pill'      => array( 'kind' => 'warn', 'text' => 'run a scan' ),
			);
		}
	}

	// ── Cron: scheduled event count + orphan flag. ──
	if ( function_exists( 'snt_cron_summary_for_localize' ) ) {
		$cron    = snt_cron_summary_for_localize();
		$total   = (int) ( $cron['total'] ?? 0 );
		$orphans = (int) ( $cron['orphans'] ?? 0 );
		$cards[] = array(
			'label'     => 'Cron',
			'href'      => admin_url( 'admin.php?page=sn-theme-options&tab=connections&sub=cron' ),
			'value'     => sprintf( '%d event%s', $total, 1 === $total ? '' : 's' ),
			'pill'      => $orphans > 0
				? array( 'kind' => 'warn', 'text' => sprintf( '%d orphan%s', $orphans, 1 === $orphans ? '' : 's' ) )
				: array( 'kind' => 'ok', 'text' => 'healthy' ),
		);
	}

	return $cards;
}
