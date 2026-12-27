<?php
/**
 * Signal & Noise — admin form-submission dispatcher.
 *
 * Every SN admin write posts to admin-post.php and lands on its own hook,
 * `admin_post_sn_<action>`, one per entry of sn_admin_post_handlers(). The
 * hook runs check_admin_referer( 'sn_<action>' ) (a nonce minted for one
 * form authorises that form and no other, #1614), the capability check and
 * the page allowlist, dispatches to sn_handle_<action>() in
 * inc/admin-post-actions/, then redirects (Post/Redirect/Get) to the
 * canonical top-tab + sub-tab + anchor carrying the resulting ?sn_flash=…
 * code. Extracted from inc/admin-page.php in v4.5.4; ported from a single
 * admin_init dispatcher behind one shared nonce in 17.6.0.
 *
 * Save status survives the redirect via ?sn_flash, which sn_theme_options_page()
 * resolves to an admin notice through inc/admin-flash-messages.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action → handler-callback map. Single source of truth for which form actions
 * the dispatcher accepts; each callback lives in inc/admin-post-actions/ and
 * returns a ?sn_flash=… code.
 *
 * @return array<string,string>
 */
function sn_admin_post_handlers() {
	return array(
		'clear_overrides'            => 'sn_handle_clear_overrides',
		'full_reset'                 => 'sn_handle_full_reset',
		'save_identity'              => 'sn_handle_save_identity',
		'save_login'                 => 'sn_handle_save_login',
		'cf_monitor_refresh'         => 'sn_handle_cf_monitor_refresh', // 14.9.0
		// 15.2.0: cf_save, analytics_save, analytics_use_central_token and
		// monitoring_save left the map with their forms; the keyring's two
		// actions replace all four. Their handlers stay, deprecated, one release.
		'keyring_save'               => 'sn_handle_keyring_save',   // 15.2.0
		'keyring_verify'             => 'sn_handle_keyring_verify', // 15.2.0
		'keyring_generate'           => 'sn_handle_keyring_generate', // 2026.10.18: the owner identity keys (SN Traffic Lanes)
		'health_scan'                => 'sn_handle_health_scan',
		'gsc_mark_requested'         => 'sn_handle_gsc_mark_requested', // 2026-10-31
		'gsc_check_now'              => 'sn_handle_gsc_check_now',      // 2026-10-31
		'remote_toggle'              => 'sn_handle_remote_toggle',
		'webhook_add'                => 'sn_handle_webhook_add',
		'webhook_update'             => 'sn_handle_webhook_update',
		'webhook_delete'             => 'sn_handle_webhook_delete',
			// v8.10.0 Redirects arc (handler bodies in inc/redirects-admin.php).
			'redirect_add'               => 'sn_handle_redirect_add',
			'redirect_update'            => 'sn_handle_redirect_update',
			'redirect_delete'            => 'sn_handle_redirect_delete',
			'redirect_404_delete'        => 'sn_handle_redirect_404_delete',
			'redirect_404_clear'         => 'sn_handle_redirect_404_clear',
			'redirect_404_clear_probes'  => 'sn_handle_redirect_404_clear_probes',  // v10.47.0: dismiss scanner noise, keep real broken links
		'insights_run'               => 'sn_handle_insights_run',
		'insights_dismiss'           => 'sn_handle_insights_dismiss',
		'insights_snooze'            => 'sn_handle_insights_snooze',
		'insights_mark_done'         => 'sn_handle_insights_mark_done',
		'save_insights_settings'     => 'sn_handle_save_insights_settings',
		'audit_save_retention'       => 'sn_handle_audit_save_retention',
		'security_digest_save'       => 'sn_handle_security_digest_save',
		'morning_brief_save'         => 'sn_handle_morning_brief_save',
		'scheduled_reads_save'       => 'sn_handle_scheduled_reads_save',
		'now_save'                   => 'sn_handle_now_save',
		'uses_save'                  => 'sn_handle_uses_save',
		'workflow_save'              => 'sn_handle_workflow_save', // 21.7.0: Content > Workflow (/workflow)
		'resume_pdf_generate'        => 'sn_handle_resume_pdf_generate',
		// 19.9.0: /resume drafts. Save never goes live; these do.
		'resume_draft_save'          => 'sn_handle_resume_draft_save',
		'resume_preview_page'        => 'sn_handle_resume_preview_page',
		'resume_preview_pdf'         => 'sn_handle_resume_preview_pdf',
		'resume_publish'             => 'sn_handle_resume_publish',
		'resume_discard'             => 'sn_handle_resume_discard',
		'resume_revert'              => 'sn_handle_resume_revert',
		'pattern_adoption_scan'      => 'sn_handle_pattern_adoption_scan',
		'block_migrations_scan'      => 'sn_handle_block_migrations_scan',
		'perf_save'                  => 'sn_handle_perf_save',
		'save_theme'                 => 'sn_handle_save_theme',
		'mcp_doors_save'             => 'sn_handle_mcp_doors_save',      // Settings > AI: one door's switch, in that door's box
		'mcp_rw_notify_save'         => 'sn_handle_mcp_rw_notify_save',  // Settings > Notifications and reports: the write-door email
		'reading_save'               => 'sn_handle_reading_save', // Notes per page and JSON feed items (the native twin of Settings > Reading)
		'ai_settings_save'           => 'sn_handle_ai_settings_save',
		'analytics_collector_save'   => 'sn_handle_analytics_collector_save', // v10.46.0: collector endpoint moved off Content → RSS
		'music_save'                 => 'sn_handle_music_save',
		'music_sync'                 => 'sn_handle_music_sync',
		'tag_merge'                  => 'sn_handle_tag_merge',
		'tag_fit_run'                => 'sn_handle_tag_fit_run',   // 16.9.0: Jev reads every note against its tags
		'tag_fit_apply'              => 'sn_handle_tag_fit_apply', // 16.9.0: apply the checked rows (allow-listed by the stored pass)
		'tag_group_apply'            => 'sn_handle_tag_group_apply', // 17.2.0: file tags under /notes/tags' headings (theme term meta)
		'tag_prune_unused'           => 'sn_handle_tag_prune_unused',
		'indexnow_save'              => 'sn_handle_indexnow_save',
		'indexnow_regenerate'        => 'sn_handle_indexnow_regenerate',
		'indexnow_ping_now'          => 'sn_handle_indexnow_ping_now',
		// 15.11.0: Zenodo DOIs.
		'zenodo_env_save'            => 'sn_handle_zenodo_env_save',
		'zenodo_doi_line_save'       => 'sn_handle_zenodo_doi_line_save', // 2026-10-21: the DOI downloads line on /provenance
		'zenodo_deposit_batch'       => 'sn_handle_zenodo_deposit_batch',
		'zenodo_deposit_one'         => 'sn_handle_zenodo_deposit_one',
		'analytics_exclude_save'     => 'sn_handle_analytics_exclude_save',
		'owner_device_enroll'        => 'sn_handle_owner_device_enroll',     // 2026.10.18 (SN Traffic Lanes): the signed owner marker
		'owner_device_revoke'        => 'sn_handle_owner_device_revoke',
		'owner_device_revoke_all'    => 'sn_handle_owner_device_revoke_all',
		'analytics_owner_device'     => 'sn_handle_analytics_owner_device', // 2026-10-12: S&N Home's "Exclude this device" (the classic page keeps its link)
		'analytics_test'             => 'sn_handle_analytics_test',
		'analytics_recompute'        => 'sn_handle_analytics_recompute', // re-roll 90 days under the current human rule
		'analytics_tuning_save'      => 'sn_handle_analytics_tuning_save',
		'analytics_publish_window_save' => 'sn_handle_analytics_publish_window_save', // 2026-10-16: the publish window's length (inc/publish-window-settings.php)
		'north_star_save'            => 'sn_handle_north_star_save',
		'analytics_funnels_save'     => 'sn_handle_analytics_funnels_save',
		'analytics_export'           => 'sn_handle_analytics_export',
		// Scheduled-content ops (Task 8). Handler bodies live in
		// inc/schedule-admin.php to keep the subsystem cohesive.
		'schedule_run_now'           => 'sn_handle_schedule_run_now',
		'schedule_repurge'           => 'sn_handle_schedule_repurge',
		'schedule_swap_run_now'      => 'sn_handle_schedule_swap_run_now',
		'queue_weekday_save'         => 'sn_handle_queue_weekday_save', // 2026-11-09: SN Queue weekday rules (inc/abilities-content-queue-weekdays-admin.php)
		// R9 (v9.51.0, lane SEC-C): MCP write-door credential binding
		// (handler body in inc/admin-post-actions/mcp.php).
		'bind_mcp_rw_credential'     => 'sn_handle_bind_mcp_rw_credential',
		// 2026-10-26 audit N0: the read door's optional credential binding.
		'bind_mcp_read_credential'   => 'sn_handle_bind_mcp_read_credential',
		// v9.85.0 (Session 3): Machine Readers sensor settings (the worker URL
		// under the machine_readers subtree).
		'machine_readers_save'       => 'sn_handle_machine_readers_save',
		'gsc_credential_save'        => 'sn_handle_gsc_credential_save',
		'gsc_test'                   => 'sn_handle_gsc_test',
		'gsc_property_save'          => 'sn_handle_gsc_property_save',
		'gsc_sync'                   => 'sn_handle_gsc_sync',
		// 20.0.0: rights evidence, Monitoring > Machine Readers (inc/admin-post-actions/rights-evidence.php).
		'rights_evidence_view'       => 'sn_handle_rights_evidence_view', // GET door: a held month's dry run as JSON
		'rights_evidence_lift'       => 'sn_handle_rights_evidence_lift', // one month off the hold; never runs the pass
		'rights_evidence_retract'    => 'sn_handle_rights_evidence_retract', // one signed retraction per click (inc/admin-post-actions/rights-evidence-retract.php)
		'rights_evidence_hold'       => 'sn_handle_rights_evidence_hold', // a composed month in its review window onto the hold; never runs the pass
		'archive_push_existing'      => 'sn_handle_archive_push_existing', // 21.1.0: start or resume the Internet Archive run over older notes (inc/admin-post-actions/archive-push-existing.php)
		'citation_forget'            => 'sn_handle_citation_forget', // Integrity > Citations: remove one claim shown to nobody (inc/admin-post-actions/citations.php)
		'citation_approval'          => 'sn_handle_citation_approval', // Integrity > Citations: show one citation on its note, or hide it (same file)
		'rights_evidence_post_now'   => 'sn_handle_rights_evidence_post_now', // the owner's bypass of the review window (inc/admin-post-actions/rights-evidence-post-now.php)
	);
}

foreach ( array_keys( sn_admin_post_handlers() ) as $sn_admin_post_action ) {
	add_action(
		'admin_post_sn_' . $sn_admin_post_action,
		static function () use ( $sn_admin_post_action ) {
			sn_handle_admin_post( $sn_admin_post_action );
		}
	);
}
unset( $sn_admin_post_action );

/**
 * Where an SN admin form posts: admin-post.php carrying the page, tab and sub
 * the form was painted on, so the PRG redirect lands where the classic page
 * did. With $action, the URL also carries that action's nonce (wp_nonce_url),
 * which is how a form with several submit buttons gives each button its own
 * nonce through formaction= (see sn_admin_post_button()).
 *
 * @param string $action Optional handler action (a key of sn_admin_post_handlers()).
 * @return string
 */
function sn_admin_post_url( $action = '' ) {
	$args = array();
	foreach ( array( 'page', 'tab', 'sub' ) as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read to rebuild the page's own query on the form's action URL; nothing is written.
		if ( isset( $_GET[ $key ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same read.
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	$url = add_query_arg( $args, admin_url( 'admin-post.php' ) );
	return '' === (string) $action ? $url : wp_nonce_url( $url, 'sn_' . $action );
}

/**
 * The attributes of a submit button that names its own action inside a form
 * shared with other buttons: name/value for the hook, formaction= for the
 * nonce minted for THAT action. Returned escaped, ready to print.
 *
 * @param string $action Handler action (a key of sn_admin_post_handlers()).
 * @return string
 */
function sn_admin_post_button( $action ) {
	return ' name="action" value="sn_' . esc_attr( $action ) . '" formaction="' . esc_url( sn_admin_post_url( $action ) ) . '"';
}

/**
 * Pages on which an SN admin POST is accepted: the canonical + legacy slugs
 * (sn_admin_pages) UNION the current registry top-tab slugs (sn_admin_top_tabs),
 * so a tab added in a later phase is allowed automatically — no second list to
 * forget (the v3.0.2 / slug-allowlist trap). admin refactor Phase 1.
 *
 * @return string[]
 */
function sn_admin_post_allowed_pages() {
	$legacy   = function_exists( 'sn_admin_pages' ) ? array_column( sn_admin_pages(), 'slug' ) : array();
	$registry = function_exists( 'sn_admin_top_tabs' ) ? array_column( sn_admin_top_tabs(), 'slug' ) : array();
	// v9.2.0: sn-analytics is a menu of its own (inc/analytics-dashboard-page.php),
	// not an SN top-tab, so it is in neither source list — but it carries POST forms
	// (the analytics CSV export). Its redirect goes back to index.php (below).
	$dashboard = array( 'sn-analytics' );
	return array_values( array_unique( array_merge( $legacy, $registry, $dashboard ) ) );
}

/**
 * Redirect URL for a POST that arrived on sn-analytics. It names the older
 * index.php address, which snt_analytics_redirect_legacy_url() sends on to the
 * page's own menu. Returns null for the normal
 * admin.php pages so the caller falls through to the standard top-tab/sub
 * redirect. Pure (no header/exit) so it is unit-testable.
 *
 * @param string $current_page The ?page slug the POST arrived on.
 * @param string $flash        The flash code the handler produced.
 * @return string|null
 */
function sn_admin_post_dashboard_redirect_url( $current_page, $flash ) {
	if ( 'sn-analytics' !== $current_page ) {
		return null;
	}
	return add_query_arg(
		array(
			'page'     => 'sn-analytics',
			'sn_view'  => 'overview', // the default landing tab (v9.68.0; 'content' before).
			'sn_flash' => $flash,
		),
		admin_url( 'index.php' )
	);
}

/**
 * The admin_post_sn_<action> hook body: nonce, capability, page allowlist,
 * handler, redirect.
 *
 * @param string $action A key of sn_admin_post_handlers().
 * @return void
 */
function sn_handle_admin_post( $action ) {
	$action = (string) $action;
	check_admin_referer( 'sn_' . $action );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'signal-and-noise-tools' ), 403 );
	}

	// Only process for our admin pages: the redirect below lands on this slug.
	$current_page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
	if ( ! in_array( $current_page, sn_admin_post_allowed_pages(), true ) ) {
		wp_die( esc_html__( 'This form did not name a Signal & Noise page.', 'signal-and-noise-tools' ), 400 );
	}

	$handlers = sn_admin_post_handlers();
	if ( ! isset( $handlers[ $action ] ) ) {
		return;
	}
	// Handlers receive the RAW $_POST and unslash per-field exactly as their
	// original arms did (see inc/admin-post-actions.php docblock).
	//
	// nosemgrep: php.lang.security.injection.tainted-callable.tainted-callable -- $action is the hook's own suffix, selected from the fixed sn_admin_post_handlers() registry at registration; the callable is never attacker-supplied, and the nonce and capability were enforced above.
	$flash = (string) call_user_func( $handlers[ $action ], $_POST );

	// v9.2.0: Dashboard-submenu pages (sn-analytics) redirect back to index.php
	// with the view preserved — the admin.php + top-tab scheme below does not
	// apply to them (the page is registered under index.php, not admin.php).
	$dashboard_url = sn_admin_post_dashboard_redirect_url( $current_page, $flash );
	if ( null !== $dashboard_url ) {
		wp_safe_redirect( $dashboard_url );
		exit;
	}

	$redirect_args = array(
		'page'     => $current_page,
		'sn_flash' => $flash,
	);

	// v3.8.0+: redirect to canonical top-tab + anchor (instead of legacy tab
	// slug). v3.8.1+: also preserves &sub= so flash notices land on the right
	// sub-tab. The legacy tab slug from the form POST is mapped via
	// sn_admin_legacy_redirect_map().
	$anchor = '';
	if ( isset( $_REQUEST['tab'] ) ) {
		$requested_tab = sanitize_text_field( wp_unslash( $_REQUEST['tab'] ) );
		$requested_sub = isset( $_REQUEST['sub'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['sub'] ) ) : '';

		// v6.18.0: GET 301 + POST PRG share one resolver. A moved leaf (or legacy
		// slug) is rewritten to its canonical home; a current top tab passes through
		// with its sub preserved; an unknown tab falls back to dashboard.
		$target               = sn_admin_post_redirect_target( $requested_tab, $requested_sub );
		$redirect_args['tab'] = $target['tab'];
		if ( ! empty( $target['sub'] ) ) {
			$redirect_args['sub'] = $target['sub'];
		}
		if ( ! empty( $target['anchor'] ) ) {
			$anchor = '#sn-sec-' . rawurlencode( $target['anchor'] );
		}
	}

	// The section the form had open (assets/admin.js), for the page to open again.
	$section = isset( $_POST['sn_section'] ) ? sanitize_key( wp_unslash( $_POST['sn_section'] ) ) : '';
	if ( '' !== $section ) {
		$redirect_args['sn_section'] = $section;
	}

	// wp_sanitize_redirect() keeps '#', so the fragment survives (WP 7.1
	// pluggable.php). 302 (transient post-save redirect), not 301.
	wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) . $anchor );
	exit;
}
