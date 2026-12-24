<?php
/**
 * Signal & Noise Tools -- Health tab: report-only check payloads.
 *
 * The gap this closes: contrast_tokens (v10.82.0) ships a full pair table and
 * a coverage sentence, raises zero findings by design, and therefore appeared
 * on the Health tab as a single green chip in the passing strip. Its entire
 * output was invisible in admin -- readable only through the ability layer.
 * Report-only checks now have a section of their own, between the findings
 * (which demand action) and the passing disclosure (which asks for nothing).
 *
 * DISPATCH IS A REGISTRY, NOT A CHAIN OF ifs. A report with no bespoke
 * renderer still renders: the fallback prints its coverage sentence and says
 * plainly that the detail is unrendered. A future report-only check is
 * therefore visible the day it ships, degraded but never absent -- which is
 * the failure mode being fixed here, so it must not be reintroduced one tier
 * down.
 *
 * INLINE STYLE, DELIBERATE AND BOUNDED: the colour swatches carry
 * `style="background-color:#rrggbb"` because the value IS the data -- a
 * palette hex cannot live in a stylesheet without the stylesheet knowing the
 * site's palette. Every hex is re-validated against /^#[0-9a-f]{6}$/ at the
 * render site before it reaches the attribute. All LAYOUT stays in
 * assets/admin.css, per the house rule.
 *
 * @package SignalNoiseTools
 * @since 10.83.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// IA increment H2: the contrast renderer (swatch, verdict pill, threshold
// format, report + usage + conditional) moved to its own module so the motion
// renderer does not push this file past the house line cap. Required from
// here — not only from the plugin loader — so every existing load site of
// this file (tests included) keeps getting the whole renderer set.
require_once __DIR__ . '/health-report-coverage.php';
require_once __DIR__ . '/health-render-contrast.php';
require_once __DIR__ . '/health-contrast-rendered.php';
require_once __DIR__ . '/health-render-motion.php';
require_once __DIR__ . '/health-render-indexing.php'; // 2026-10-22: the indexing guard's report.
require_once __DIR__ . '/health-render-unmatched.php'; // 2026-10-29: the unmatched-paths report.

/**
 * check key => renderer callable, taking ( array $report, array $check ).
 * Filterable so a module can own its own report without editing this file.
 *
 * @return array<string,callable>
 * @since 10.83.0
 */
function sn_health_report_renderers() {
	$renderers = array(
		'contrast_tokens' => 'sn_health_render_contrast_report',
		// IA H3: the motion report's first detail view. The degrading fallback
		// below stays for any OTHER unknown report — that path is the contract.
		'motion_scan'     => 'sn_health_render_motion_report',
		// 2026-10-22: the indexing guard (request list, stuck flag, publish check).
		'indexing'        => 'sn_health_render_indexing_report',
		// 2026-10-29: the paths visitors reached that are not a note or page.
		'unmatched_paths' => 'sn_health_render_unmatched_report',
	);
	if ( function_exists( 'apply_filters' ) ) {
		$renderers = (array) apply_filters( 'sn_health_report_renderers', $renderers );
	}
	return $renderers;
}

/**
 * Render the Reports section: one card per report-only check.
 *
 * @param array<string,array> $reports key => check envelope (sn_health_report_checks()).
 * @since 10.83.0
 */
function sn_health_render_reports_section( $reports ) {
	$reports = (array) $reports;
	if ( empty( $reports ) ) {
		return;
	}

	echo '<h2 class="sn-section-h">Reports</h2>';
	echo '<p class="sn-health-reports__intro">' . esc_html__( 'Checks that measure and publish rather than flag. Nothing here is a defect list: read the coverage line before reading the numbers.', 'signal-and-noise-tools' ) . '</p>';
	echo '<div class="sn-health-reports">';

	$renderers = sn_health_report_renderers();
	foreach ( $reports as $key => $check ) {
		$report = isset( $check['report'] ) && is_array( $check['report'] ) ? $check['report'] : array();

		echo '<div class="sn-fieldset">';
		echo '<h2 class="sn-fieldset-h sn-fieldset-h--row">';
		echo esc_html( (string) ( $check['label'] ?? $key ) );
		// Base .sn-pill is the NEUTRAL gray chip — the correct semantic here.
		// A report is neither ok nor warn; colouring it green would restate the
		// exact overclaim this section exists to refuse.
		echo '<span class="sn-pill">report</span>';
		echo '</h2>';

		// Looked up by key at paint time, never the copy the scan froze.
		$coverage = sn_health_report_coverage( (string) $key, $report );
		if ( '' !== $coverage ) {
			echo '<p class="sn-health-report__coverage"><strong>What this covers:</strong> ' . esc_html( $coverage ) . '</p>';
		}

		if ( isset( $renderers[ $key ] ) && is_callable( $renderers[ $key ] ) ) {
			call_user_func( $renderers[ $key ], $report, $check );
		} else {
			echo '<p class="sn-field-helper">' . esc_html__( 'This report has no detail view yet; its payload is available through the health-scan ability.', 'signal-and-noise-tools' ) . '</p>';
		}

		echo '</div>'; // .sn-fieldset
	}

	echo '</div>'; // .sn-health-reports
}
