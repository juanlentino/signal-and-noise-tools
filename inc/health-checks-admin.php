<?php
/**
 * Signal & Noise Tools — Health Checks admin tab.
 *
 * Render-only. The `sn_health_scan` action posts through admin-post.php with its
 * own nonce (sn_health_scan) and is handled in
 * inc/admin-post-actions/health-insights.php. Uses the .sn-fieldset / .sn-field
 * design system.
 *
 * @package SignalNoiseTools
 * @since 3.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hard cap on how many AI calls one "Suggest all" click may fire. A section can
 * list dozens of findings, and each one is an AI call (cost and provider rate
 * pressure). The button label shows min(count, this) and the JS honors the same
 * ceiling.
 */
if ( ! defined( 'SNT_AI_SUGGEST_ALL_MAX' ) ) {
	define( 'SNT_AI_SUGGEST_ALL_MAX', 50 );
}

/**
 * Build the "Suggest all N" batch button markup, with N clamped to the cost
 * cap so the label never promises more AI calls than the JS will fire. The
 * cap is also emitted as a data attribute the JS reads to bound the batch.
 *
 * @param int $count Number of findings in the section.
 * @return string Button HTML.
 *
 * @since 6.39.2
 */
function snt_health_suggest_all_button_html( $count ) {
	$shown = min( (int) $count, SNT_AI_SUGGEST_ALL_MAX );
	return '<button type="button" class="button button-small sn-ml-auto" data-snt-suggest-all="1" data-snt-suggest-all-max="' . esc_attr( SNT_AI_SUGGEST_ALL_MAX ) . '">'
		/* translators: %d is the number of items to suggest */
		. esc_html( sprintf( __( 'Suggest all %d', 'signal-and-noise-tools' ), $shown ) )
		. '</button>';
}

/**
 * The check keys with a Suggest path. One list, read by the classic tab and
 * by the kit leaf (apps/sn-dashboard/parts/leaves/monitoring-health-parts.php).
 *
 * @return string[]
 */
function sn_health_suggest_supported_checks() {
	return array( 'missing_alt', 'drift_time_phrases', 'orphaned_media', 'unlinked_mentions', 'link_opportunities' );
}

add_action( 'sn_admin_health_tab', 'sn_health_render_admin_tab' );

/**
 * Build the first-glance hero cards for the Health tab, sourced ONLY from the
 * cached scan. Three cards when a scan exists (total findings, checks-passed
 * ratio, last-scan age) and a single "no scan" card otherwise.
 *
 * @param array|null $scan sn_health_last_scan() result.
 * @return array<int,array<string,mixed>> Cards for sn_admin_glance_grid().
 *
 * @since 6.44.0
 */
function snt_health_glance_cards( $scan ) {
	if ( ! is_array( $scan ) ) {
		return array(
			array(
				'label' => 'Health',
				'value' => 'no scan',
				'pill'  => array( 'kind' => 'warn', 'text' => 'run a scan' ),
			),
		);
	}

	// The scoping accessor, not a hand count, so the denominator is on the same
	// surface as the numerator whatever scan the caller hands in.
	$check_count = sn_health_check_total( $scan );
	// Shared accessors (inc/health-summary.php) so this hero, the Dashboard-tab
	// glance card + attention strip, and the Signal & Noise home widget never disagree.
	$total = sn_health_finding_total( $scan );
	// The passed RATIO comes from sn_health_passing_checks(), so it agrees with
	// the passing strip and the findings section below. The PILL keys off real
	// findings only: advisories alone must not demand review.
	//
	// Report-only checks leave the NUMERATOR but not the DENOMINATOR: they raise
	// zero findings by design, which is not a verdict. The meta line names the
	// difference so 17/19 is never read as two failures.
	$passed_raw   = count( sn_health_passing_checks( $scan ) );
	$report_count = count( sn_health_report_checks( $scan ) );
	$needs_review = count( sn_health_flagged_checks( $scan ) ) > 0;
	$age          = ! empty( $scan['scanned_at'] ) ? human_time_diff( (int) $scan['scanned_at'], time() ) . ' ago' : 'age unknown';

	$findings_meta = sprintf( 'across %d check%s', $check_count, 1 === $check_count ? '' : 's' );

	// Names EVERY bucket that is not in the numerator, so the arithmetic closes:
	// passed + what this names === total.
	$passed_meta = sn_health_passed_meta( $scan );

	return array(
		array(
			'label'     => 'Findings',
			'value'     => sprintf( '%d finding%s', $total, 1 === $total ? '' : 's' ),
			'pill'      => sn_health_findings_pill( $scan ),
			'meta_html' => esc_html( $findings_meta ),
		),
		array(
			'label'     => 'Checks passed',
			'value'     => sprintf( '%d / %d', $passed_raw, $check_count ),
			'pill'      => array(
				'kind' => $needs_review ? 'warn' : 'ok',
				'text' => $needs_review ? 'review' : 'clean',
			),
			'meta_html' => '' !== $passed_meta ? esc_html( $passed_meta ) : '',
		),
		array(
			'label'     => 'Last scan',
			'value'     => $age,
			'meta_html' => esc_html( 'ran in ' . snt_health_format_elapsed( $scan['elapsed_ms'] ?? 0 ) ),
		),
	);
}

function sn_health_render_admin_tab() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$ai_available             = snt_ai_is_available();
	$suggest_supported_checks = sn_health_suggest_supported_checks();

	$last_scan = sn_health_last_scan();

	// ── HEALTH IS DEFECTS ONLY. ──
	//
	// The scan runs every check and its envelope holds them all; this tab renders
	// one surface of it. inc/health-check-surfaces.php says which surface owns
	// each check.
	$health_scan = is_array( $last_scan ) ? $last_scan : null;
	if ( is_array( $health_scan ) ) {
		$health_scan['checks'] = sn_health_checks_for_surface( $last_scan, 'health' );
	}

	// ── First-glance hero: findings, checks passed, scan age. Full width. ──
	echo '<section aria-label="Health at a glance">';
	sn_admin_glance_grid( snt_health_glance_cards( $health_scan ) );
	echo '</section>';

	// ── Run scan. A lone card keeps its own capped .sn-fieldset width: an auto-fit
	// grid with one child would stretch it edge to edge. ──
	echo '<form method="post" action="' . esc_url( sn_admin_post_url() ) . '">';
	wp_nonce_field( 'sn_health_scan' );
	echo '<div class="sn-fieldset">';
	echo '<h2 class="sn-fieldset-h">Run scan</h2>';
	echo '<p class="sn-fieldset-intro">Sweeps posts, media, and links for content issues; AI-assisted fixes appear inline when a provider is configured. Results persist until the next scan.</p>';
	echo '<div class="sn-fieldset-actions">';
	echo '<button type="submit" name="action" value="sn_health_scan" class="button button-primary">' . esc_html( $last_scan ? 'Re-run scan' : 'Run scan' ) . '</button>';
	echo '</div>';
	echo '</div>'; // .sn-fieldset
	echo '</form>';

	if ( ! $last_scan ) {
		// The hero already shows the "no scan" card — nothing more to render.
		return;
	}

	// ── Split checks THREE ways. ──
	//
	//   findings  — count > 0. Demand action, so they come first and stay open.
	//   reports   — carry a `report` payload. Measure and publish; they cannot
	//               fail, so they are neither a finding nor a pass.
	//   passing   — zero findings, no report. Ask nothing; collapsed.
	//
	// The report test is STRUCTURAL (sn_health_check_has_report), never a key
	// list. `reports` is empty here today, because every report-only check renders
	// on Integrity; the split stays so a report-only DEFECT would have a home.
	$with_findings = array();
	$reports       = sn_health_report_checks( $health_scan );
	$passing       = sn_health_passing_checks( $health_scan );
	foreach ( $health_scan['checks'] as $key => $check ) {
		// Excluded EXPLICITLY: zero findings on a report check is a convention of
		// the producers, not something sn_health_pack_check() enforces. A report
		// with count > 0 would otherwise render in Findings AND Reports.
		if ( sn_health_check_has_report( $check ) ) {
			continue;
		}
		if ( (int) ( $check['count'] ?? 0 ) > 0 ) {
			$with_findings[ $key ] = $check;
		}
	}

	// ── Findings, grouped by family (inc/health-render-findings.php). ──
	sn_health_render_findings_section( $with_findings, $ai_available, $suggest_supported_checks );

	// ── Reports: between the findings that demand action and the passing
	// disclosure that asks nothing. ──
	sn_health_render_reports_section( $reports );

	// ── Passing checks: ONE collapsed disclosure. The summary line carries the
	// whole message a healthy site needs; the names are one click away, grouped by
	// family. ──
	sn_health_render_passing_section( $passing, sn_health_check_total( $health_scan ), count( $reports ) );
	// Directly after passing: both say what the scan concluded about the checks
	// that are not flagged.
	sn_health_render_skipped_section( sn_health_skipped_checks( $health_scan ) );

	// ── Where the rest is. Every check the scan runs is named with the screen that
	// shows it, so none disappears silently. ──
	sn_health_render_elsewhere_section( $last_scan );
} // end function sn_health_render_admin_tab

/**
 * A short, quiet index of the checks that run but render elsewhere.
 *
 * Not a table, but the counts DO show: a bare name would hide a declared-Evergreen
 * post that is stale by measurement. A worklist count is not a defect count, and
 * the page says which is which.
 *
 * @param array|null $scan
 * @return void Echoes.
 */
function sn_health_render_elsewhere_section( $scan ) {
	$rows = array();
	foreach ( sn_health_elsewhere_index( $scan ) as $g ) {
		$links = array();
		foreach ( $g['links'] as $l ) {
			$links[] = '<a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['label'] ) . '</a>';
		}
		$rows[] = '<li><strong>' . esc_html( $g['title'] ) . '</strong>: ' . esc_html( $g['why'] ) . '. ' . esc_html( implode( ', ', $g['labels'] ) ) . '. ' . implode( ' · ', $links ) . '</li>';
	}
	if ( ! $rows ) {
		return;
	}
	echo '<div class="sn-fieldset">';
	echo '<h2 class="sn-fieldset-h">' . esc_html__( 'Also scanned, shown elsewhere', 'signal-and-noise-tools' ) . '</h2>';
	echo '<p class="sn-fieldset-intro">' . esc_html( sn_health_elsewhere_intro() ) . '</p>';
	echo '<ul class="sn-health-elsewhere">' . implode( '', $rows ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each row assembled from esc_html()/esc_url() above.
	echo '</div>';
}

/**
 * The index's one sentence, the same on both surfaces.
 *
 * @return string
 */
function sn_health_elsewhere_intro() {
	return __( 'These still run on every scan. They are not defects, so they do not belong to a number that should read zero, but nothing here is hidden.', 'signal-and-noise-tools' );
}

/**
 * The checks that run but render on another screen, grouped by that screen,
 * with the screens to open. Shared by both surfaces; a link is `tab`/`sub` for
 * S&N Home and a URL for the classic page.
 *
 * @param array|null $scan The last health scan.
 * @return array<int,array{title:string,why:string,labels:string[],links:array<int,array{label:string,tab:string,sub:string,url:string}>}>
 */
function sn_health_elsewhere_index( $scan ) {
	$classic = static fn( $tab, $sub ) => function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=sn-theme-options&tab=' . $tab . ( '' !== $sub ? '&sub=' . $sub : '' ) ) : '';
	$groups  = array(
		'integrity' => array( __( 'Integrity › Trust checks and Reports', 'signal-and-noise-tools' ), __( 'proof and measurement: they publish rather than flag', 'signal-and-noise-tools' ), array( array( 'label' => __( 'Open Integrity › Reports', 'signal-and-noise-tools' ), 'tab' => 'tools', 'sub' => 'reports', 'url' => $classic( 'tools', 'reports' ) ) ) ),
		'deploy'    => array( __( 'Dashboard › Systems', 'signal-and-noise-tools' ), __( "facts about a repo or worker, not this site's content", 'signal-and-noise-tools' ), array( array( 'label' => __( 'Open the Dashboard', 'signal-and-noise-tools' ), 'tab' => 'dashboard', 'sub' => '', 'url' => $classic( 'dashboard', '' ) ) ) ),
		'worklist'  => array(
			__( 'Work queues', 'signal-and-noise-tools' ),
			__( 'opportunities that never resolve and never block: a queue, not a fault. Tag hygiene and tag fit are on Content › Tags; the link and content queues are S&N Analytics recommendations', 'signal-and-noise-tools' ),
			array(
				array( 'label' => __( 'Open Content › Tags', 'signal-and-noise-tools' ), 'tab' => 'content', 'sub' => 'tags', 'url' => $classic( 'content', 'tags' ) ),
				array( 'label' => __( 'Open S&N Analytics', 'signal-and-noise-tools' ), 'tab' => '', 'sub' => '', 'url' => function_exists( 'snt_analytics_page_url' ) ? snt_analytics_page_url() : '' ),
			),
		),
	);
	$out = array();
	foreach ( $groups as $surface => $meta ) {
		$checks = sn_health_checks_for_surface( $scan, $surface );
		if ( ! $checks ) {
			continue;
		}
		$labels = array();
		foreach ( $checks as $key => $check ) {
			$n        = (int) ( $check['count'] ?? 0 );
			$label    = (string) ( $check['label'] ?? $key );
			// What the check could not cover, or why it could not run: this list is all this screen says about it.
			$why      = is_string( $check['skipped'] ?? null ) ? trim( $check['skipped'] ) : '';
			$said     = array_filter( array( $n > 0 ? number_format_i18n( $n ) : '', $why ), 'strlen' );
			$labels[] = $said ? sprintf( '%s (%s)', $label, implode( '; ', $said ) ) : $label;
		}
		sort( $labels );
		$out[] = array( 'title' => $meta[0], 'why' => $meta[1], 'labels' => $labels, 'links' => array_values( array_filter( $meta[2], static fn( $l ) => '' !== $l['tab'] || '' !== $l['url'] ) ) );
	}
	return $out;
}

/**
 * Render the AI-fix table cell content for a finding.
 *
 * Returns a Suggest button (with data-attributes that the shared JS module
 * assets/health-suggest-actions.js consumes) for every supported check key.
 *
 * Supported check keys (sn_health_suggest_supported_checks()):
 *   - missing_alt:              attachment-alt Suggest+Apply
 *   - missing_alt (inline_img): inline-<img> Suggest+Copy, apply:null
 *   - drift_time_phrases:       time-phrase Suggest+Apply
 *   - orphaned_media:           orphan-verdict Suggest+Apply, modal-confirmed
 *   - unlinked_mentions:        link Suggest+Apply for one (source, target) pair
 *   - link_opportunities:       the same, for a semantic pair
 *
 * @param string $check_key The Health check key.
 * @param array  $finding   One finding row from the scan result.
 * @return string HTML for the cell content (escaped via esc_attr) — may be empty.
 *
 * @since 4.0.0
 */
function sn_health_render_suggest_cell( $check_key, $finding ) {
	$attrs = sn_health_suggest_cell_attrs( $check_key, $finding );
	if ( ! $attrs ) {
		return '';
	}
	$attrs = array( 'type' => 'button', 'class' => 'button button-small' ) + $attrs;

	$html = '<button';
	foreach ( $attrs as $k => $v ) {
		$html .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
	}
	$html .= '>' . esc_html__( 'Suggest', 'signal-and-noise-tools' ) . '</button>';

	return $html;
}

/**
 * The data-* contract a Suggest button carries for one finding, starting with
 * `data-snt-suggest`. Empty when the subject type has no suggest path. The
 * classic cell and the kit row both paint from this one builder.
 *
 * @param string $check_key The Health check key.
 * @param array  $finding   One finding row from the scan result.
 * @return array<string,string|int>
 */
function sn_health_suggest_cell_attrs( $check_key, $finding ) {
	// Inline images use a distinct check key so the JS dispatch table routes them
	// to signal-noise/ai-alt-inline-suggest with apply: null.
	$attrs = array( 'data-snt-suggest' => '1' );

	if ( 'missing_alt' === $check_key ) {
		// Route by exact subject type: subject_id is an attachment id only for
		// `attachment`, and the vision-based alt suggester must never get a POST
		// id. No button for the types that have no AI suggest path:
		//   - inline_svg: the fix is markup (<title>/aria-label), not a caption
		//     derived from pixels, and there is no attachment to look at.
		//   - *_alt_quality: alt already exists; replacing it is a human
		//     rewrite through the staged-revision path.
		$subject = isset( $finding['subject_type'] ) ? (string) $finding['subject_type'] : '';
		if ( 'inline_img' === $subject ) {
			$attrs['data-check']     = 'missing_alt_inline';
			$attrs['data-post-id']   = (int) ( $finding['subject_id'] ?? 0 );
			$attrs['data-image-src'] = (string) ( $finding['subject_url'] ?? '' );
		} elseif ( 'attachment' === $subject ) {
			// Attachment case — subject_id IS the attachment ID.
			$attrs['data-check']         = 'missing_alt';
			$attrs['data-attachment-id'] = (int) ( $finding['subject_id'] ?? 0 );
		} else {
			return array();
		}
	} elseif ( 'drift_time_phrases' === $check_key ) {
		$attrs['data-check']    = $check_key;
		$attrs['data-post-id']  = (int) ( $finding['subject_id'] ?? 0 );
		$attrs['data-phrase']   = isset( $finding['phrase'] ) ? (string) $finding['phrase'] : '';
		$attrs['data-position'] = (int) ( $finding['position'] ?? 0 );
		$attrs['data-context']  = isset( $finding['context_snippet'] ) ? (string) $finding['context_snippet'] : '';
	} elseif ( 'orphaned_media' === $check_key ) {
		$attrs['data-check']         = 'orphaned_media';
		$attrs['data-attachment-id'] = (int) ( $finding['subject_id'] ?? 0 );
	} elseif ( 'unlinked_mentions' === $check_key || 'link_opportunities' === $check_key ) {
		// One button per (source, target) pair. Suggest re-derives everything
		// server-side from the two ids: no scan payload rides the button, so a
		// stale finding degrades to a clean 409.
		$attrs['data-check']     = $check_key;
		$attrs['data-post-id']   = (int) ( $finding['subject_id'] ?? 0 );
		$attrs['data-target-id'] = (int) ( $finding['target_id'] ?? 0 );
	}

	return $attrs;
}
