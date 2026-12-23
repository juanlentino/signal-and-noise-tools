<?php
/**
 * Signal & Noise Tools — Audit Log admin sub-tab renderer.
 *
 * Renders the Security → Audit log sub-tab. Layout matches the Dashboard
 * tab pattern (4-card hero grid + tables below).
 *
 * Wired by the tab registry, not a hand-written dispatch arm: the 'audit-log'
 * leaf in inc/admin-tabs-data.php names 'snt_audit_log_render_tab' as its
 * `render` callback and inc/admin-dispatch.php calls it. (The if/elseif arm
 * quoted here previously was replaced by the registry in v6.17.x.)
 *
 * @package SignalNoiseTools
 * @since 3.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AL1 display cap for the recent-logins log. A PRESENTATION ceiling only,
 * deliberately distinct from SN_AUDIT_LOGIN_SUCCESS_CAP (500), which bounds
 * what the store RETAINS and is still named under the table. The list is
 * sorted newest-first, so this cap truncates the OLD end and the remainder
 * line says so.
 */
if ( ! defined( 'SN_AUDIT_LOGIN_DISPLAY_MAX' ) ) {
	define( 'SN_AUDIT_LOGIN_DISPLAY_MAX', 50 );
}

require_once __DIR__ . '/audit-log-admin-logins.php'; // the open logins log and its finding (2026-10-11)
require_once __DIR__ . '/audit-log-admin-parts.php'; // the words both twins print (2026-10-12)
require_once __DIR__ . '/audit-log-admin-changes.php'; // account and site changes (2026-10-18)

/**
 * Main render entrypoint for the Audit log sub-tab.
 */
function snt_audit_log_render_tab() {
	// Handle "Prune now" POST first so the redirect happens before output.
	if ( isset( $_POST['sn_action'] ) && 'audit_prune_now' === $_POST['sn_action'] ) {
		check_admin_referer( 'sn_audit_prune_now' );
		if ( current_user_can( 'manage_options' ) ) {
			$stats = snt_audit_prune_impl();
			wp_admin_notice(
				'<strong>' . esc_html__( 'Prune complete.', 'signal-and-noise-tools' ) . '</strong> ' . esc_html( snt_audit_prune_notice_text( $stats ) ),
				array( 'type' => 'success', 'dismissible' => true )
			);
		}
	}

	$summary  = snt_audit_get_summary_impl();
	$counters = snt_audit_get_counters_impl( 30 );
	$logins   = snt_audit_get_login_successes_impl( 30 );

	// v7.1.0: two-column sn_admin_shell, matching the other leaves (Insights /
	// Health). Wide data (glance hero + the 7-column counter timeline + the
	// logins table) belongs in the MAIN column; the passive readouts and the
	// actions (guard lockouts, maintenance + export) sit in the narrower RAIL.
	// The retention form left for Settings > Security in 2026-11; the
	// Maintenance card says so in one line.
	// Contract: no early return between shell_open() and shell_close().
	sn_admin_shell_open();

	// ── MAIN: intro + at-a-glance + the wide data tables ──
	$retention_intro = (int) sn_setting( 'audit.retention_days', 90 );
	echo '<p class="sn-prose">' . esc_html( snt_audit_log_intro_text( $retention_intro ) ) . '</p>';
	snt_audit_log_render_hero( $summary );
	snt_audit_log_render_counter_table( $counters );
	snt_audit_log_render_logins_table( $logins );
	snt_audit_log_render_changes_table( function_exists( 'snt_audit_get_changes_impl' ) ? snt_audit_get_changes_impl( 30 ) : array() );

	// ── RAIL: passive readouts + config ──
	sn_admin_shell_rail( 'Lockouts and maintenance' );
	snt_audit_log_render_guard_card( $summary['guard'] ?? array() );
	snt_audit_log_render_prune_form();

	sn_admin_shell_close();
}

/**
 * Build the 4 first-glance hero cards for sn_admin_glance_grid(). Pure — takes
 * the summary, returns the card array. Mirrors snt_cron_glance_cards(). Rising
 * 7-day attack volume reads as 'warn' (bad), falling/steady as 'ok'.
 *
 * @param array $summary snt_audit_get_summary_impl() result.
 * @return array<int,array<string,mixed>>
 */
function snt_audit_log_glance_cards( $summary ) {
	$pct   = (int) $summary['last_7d_vs_prior']['pct_delta'];
	$cur   = (int) $summary['last_7d_vs_prior']['current'];
	$prior = (int) $summary['last_7d_vs_prior']['prior'];
	$guard = (array) ( $summary['guard'] ?? array() );
	$locks = (int) ( $guard['locked_out'] ?? 0 );
	$ok    = 'ok' === ( $guard['state'] ?? '' );

	if ( 0 === $prior && $cur > 0 ) {
		$trend_pill = array( 'kind' => 'warn', 'text' => 'new' );
	} elseif ( $pct > 0 ) {
		$trend_pill = array( 'kind' => 'warn', 'text' => 'rising' );
	} elseif ( $pct < 0 ) {
		$trend_pill = array( 'kind' => 'ok', 'text' => 'easing' );
	} else {
		$trend_pill = array( 'kind' => 'ok', 'text' => 'steady' );
	}

	return array(
		array(
			// #1225: this is a since-site-midnight count, not a rolling 24h
			// window — "today" says what it actually measures.
			'label'     => 'Today',
			'value'     => number_format_i18n( (int) $summary['last_24h']['all_total'] ),
			'meta_html' => esc_html( (int) $summary['last_24h']['failed_total'] . ' failed · ' . (int) $summary['last_24h']['recon_total'] . ' recon' ),
		),
		array(
			// 2026-10-12 audit: growth from zero read "+100%", a percentage of nothing.
			'label'     => 'Last 7 days',
			'value'     => 0 === $prior && $cur > 0 ? 'new' : ( $pct > 0 ? '+' : '' ) . $pct . '%',
			'meta_html' => esc_html( $cur . ' vs ' . $prior . ' the 7 days before' ),
			'pill'      => $trend_pill,
		),
		array(
			'label'     => 'Unique IPs (today)',
			'value'     => number_format_i18n( (int) $summary['unique_attackers_24h'] ) . ( empty( $summary['unique_ips_floor'] ) ? '' : '+' ),
			'meta_html' => 'hashed, not stored',
		),
		array(
			// 2026-10-18: the login guard's own lockouts; a failed read has no pill.
			'label'     => 'Lockouts (7 days)',
			'value'     => snt_audit_log_guard_value( $guard, 'locked_out' ),
			'meta_html' => $ok
				? esc_html( snt_audit_log_guard_value( $guard, 'throttled' ) . ' throttled · ' . snt_audit_log_guard_value( $guard, 'account_throttled' ) . ' account throttled' )
				: 'from the login guard',
			'pill'      => $ok ? ( $locks > 0 ? array( 'kind' => 'warn', 'text' => 'locked' ) : array( 'kind' => 'ok', 'text' => 'clear' ) ) : null,
		),
	);
}

/**
 * Render the 4-card first-glance hero via the shared token-driven glance grid
 * (v6.47.0 — converged off the bespoke .sn-audit-card vocabulary onto
 * sn_admin_glance_grid, matching Dashboard / Cron / Health / Tags).
 */
function snt_audit_log_render_hero( $summary ) {
	if ( ! function_exists( 'sn_admin_glance_grid' ) ) {
		return;
	}
	echo '<section aria-label="Audit log at a glance">';
	sn_admin_glance_grid( snt_audit_log_glance_cards( $summary ) );
	echo '</section>';
}

/**
 * Render the day-bucketed counter timeline table.
 */
function snt_audit_log_render_counter_table( $counters ) {
	// v8.0.2: system card + wide modifier (the 7-column timeline earned the
	// leaf's 'wide' flag). The old analytics-dashboard postbox mirror (D8) was a
	// cross-surface reference; in-page consistency wins. The .snt-scroll-table
	// wrapper stays nested so the 30-row timeline keeps its sticky-header scroll.
	echo '<div class="sn-fieldset sn-fieldset--wide"><h2 class="sn-fieldset-h">Counter timeline (last 30 days)</h2>';
	echo '<p class="sn-field-helper">MFA details are included in Failed, not additional events. Older failures are unclassified; a rejected factor does not by itself prove an attack.</p>';
	echo '<div class="snt-scroll-table">';
	echo '<table class="widefat sn-audit-timeline">';
	echo '<thead><tr>';
	echo '<th scope="col">Date</th>';
	echo '<th scope="col">Failed</th>';
	echo '<th scope="col">MFA: rejected / limited / other</th>';
	echo '<th scope="col">Login 404</th>';
	echo '<th scope="col">Admin 404</th>';
	echo '<th scope="col">Pwd reset</th>';
	echo '<th scope="col">Unique IPs</th>';
	echo '</tr></thead>';
	echo '<tbody>';
	foreach ( $counters as $row ) {
		$row_total = (int) $row['login_failed'] + (int) $row['wp_login_404'] + (int) $row['wp_admin_unauth_404'] + (int) $row['password_reset'];
		$row_class = $row_total > 0 ? '' : ' sn-audit-row-empty';
		echo '<tr class="' . esc_attr( trim( $row_class ) ) . '">';
		echo '<td>' . esc_html( $row['date'] ) . '</td>';
		echo '<td>' . (int) $row['login_failed'] . '</td>';
		echo '<td>' . (int) ( $row['mfa_failed'] ?? 0 ) . ' / ' . (int) ( $row['mfa_throttled'] ?? 0 ) . ' / ' . (int) ( $row['mfa_other'] ?? 0 ) . '</td>';
		echo '<td>' . (int) $row['wp_login_404'] . '</td>';
		echo '<td>' . (int) $row['wp_admin_unauth_404'] . '</td>';
		echo '<td>' . (int) $row['password_reset'] . '</td>';
		echo '<td>' . (int) $row['unique_ips_count'] . ( empty( $row['unique_ips_floor'] ) ? '' : '+' ) . '</td>';
		echo '</tr>';
	}
	echo '</tbody>';
	echo '</table>';
	echo '</div>';   // .snt-scroll-table
	echo '</div>';   // .sn-fieldset
}

/**
 * Render the small lockouts card: the login guard's last 7 days, with a link
 * to Security › Login defense.
 *
 * @param array $guard snt_audit_guard_lockouts().
 */
function snt_audit_log_render_guard_card( $guard ) {
	echo '<div class="sn-callout">';
	echo '<p class="sn-callout-h">' . esc_html__( 'Login lockouts (login guard)', 'signal-and-noise-tools' ) . '</p>';
	foreach ( snt_audit_log_guard_rows( $guard ) as $row ) {
		echo '<p>' . esc_html( $row['label'] ) . ': <strong>' . esc_html( $row['value'] ) . '</strong>.</p>';
	}
	echo '<p><a href="' . esc_url( snt_audit_log_login_defense_url() ) . '" class="button button-secondary">' . esc_html__( 'Open Login defense', 'signal-and-noise-tools' ) . ' →</a></p>';
	echo '</div>';
}

/**
 * Render the "Prune now" form.
 */
function snt_audit_log_render_prune_form() {
	// v6.47.0: own a .sn-fieldset card so the block doesn't float bare now the
	// leaf is 'wide' (bare .sn-section).
	echo '<div class="sn-fieldset">';
	echo '<h2 class="sn-fieldset-h">Maintenance</h2>';
	echo '<form method="post">';
	wp_nonce_field( 'sn_audit_prune_now' );
	echo '<input type="hidden" name="sn_action" value="audit_prune_now">';
	$retention_days = (int) sn_setting( 'audit.retention_days', 90 );
	echo '<p class="sn-prose">' . esc_html( snt_audit_prune_lead_text( $retention_days ) ) . '</p>';
	echo '<p><button type="submit" class="button" data-snt-confirm="' . esc_attr( snt_audit_prune_confirm_text( $retention_days ) ) . '" data-snt-confirm-danger="1">Prune now</button></p>';
	echo '</form>';
	// The window the prune reads is set on Settings > Security since 2026-11.
	if ( function_exists( 'snt_security_settings_moved_line' ) ) {
		snt_security_settings_moved_line();
	}

	// v4.10.0: download the audit log (counters + login successes) as CSV/JSON.
	// Nonce-protected admin-post.php GET links — NOT a form POST, so they never
	// clobber the PRG save handler. The payload includes plaintext usernames.
	$export_json_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=sn_audit_export&format=json' ),
		'sn_audit_export',
		'sn_audit_export_nonce'
	);
	$export_csv_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=sn_audit_export&format=csv' ),
		'sn_audit_export',
		'sn_audit_export_nonce'
	);
	echo '<p class="sn-prose">Download the audit log (per-day counters, successful-login rows and account and site changes over the retention window). The export contains plaintext usernames.</p>';
	echo '<p>';
	echo '<a class="button" href="' . esc_url( $export_json_url ) . '">Export JSON</a> ';
	echo '<a class="button" href="' . esc_url( $export_csv_url ) . '">Export CSV</a>';
	echo '</p>';
	echo '</div>'; // .sn-fieldset
}

/**
 * Render the retention-days form. Painted on Settings > Security since
 * 2026-11 (inc/admin-forms/security-settings.php); it sat in the Audit log
 * tab's rail until then, which is why the card names the log now. Mirrors the
 * RSS tracker retention pattern (`sn_rss_tracker_render_settings_form()`).
 *
 * @since 4.2.0
 */
function snt_audit_log_render_retention_form() {
	$retention = (int) sn_setting( 'audit.retention_days', 90 );

	echo '<form method="post" action="' . esc_url( sn_admin_post_url() ) . '" class="sn-fieldset">';
	wp_nonce_field( 'sn_audit_save_retention' );
	echo '<input type="hidden" name="action" value="sn_audit_save_retention">';
	echo '<h2 class="sn-fieldset-h">Audit log retention</h2>';
	echo '<label class="sn-field-label" for="sn_audit_retention">Retention (days)</label>';
	echo '<input type="number" id="sn_audit_retention" name="audit_retention_days" class="small-text" min="7" max="365" value="' . esc_attr( (string) $retention ) . '">';
	echo '<p class="sn-field-helper">' . esc_html__( 'How long to keep the daily counts, the successful-login records and the change records, 7 to 365 days. A daily cleanup deletes anything older.', 'signal-and-noise-tools' ) . '</p>';
	echo '<div class="sn-fieldset-actions"><button type="submit" class="button button-primary">Save retention</button></div>';
	echo '</form>';
}

/**
 * Enqueue audit-log.css on any SN admin page.
 *
 * v4.5.2: previously guarded on 'toplevel_page_sn-theme-options' + a tab/sub
 * query refinement. That missed the 'Security' submenu deep-link
 * (?page=sn-security), whose hook_suffix is 'signal-noise_page_sn-security'
 * and which carries no tab/sub args — so the audit hero grid rendered UNSTYLED
 * when reached via the sidebar. Mirror the canonical guard used by
 * cron-dashboard-admin.php (D-11): load on any registered SN page. The
 * stylesheet is tiny and scoped to .sn-audit-* selectors, so loading it on
 * sibling SN tabs is harmless.
 */
/**
 * Register the audit-log stylesheet, once. Shared by the classic page and the
 * S&N Dashboard host window (inc/openstation-host.php).
 *
 * @return void
 */
function snt_audit_log_register_style() {
	if ( wp_style_is( 'snt-audit-log', 'registered' ) ) {
		return;
	}
	wp_register_style(
		'snt-audit-log',
		plugins_url( 'assets/audit-log.css', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		SNT_VERSION
	);
}

add_action( 'admin_enqueue_scripts', function( $hook_suffix ) {
	if ( ! function_exists( 'sn_admin_page_hooks' ) || ! in_array( $hook_suffix, sn_admin_page_hooks(), true ) ) {
		return;
	}
	snt_audit_log_register_style();
	wp_enqueue_style( 'snt-audit-log' );
} );
