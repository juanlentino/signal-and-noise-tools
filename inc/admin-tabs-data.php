<?php
/**
 * Signal & Noise: admin tab data.
 *
 * The single source of truth for the 9 top-level admin tabs and their
 * sub-tabs / in-page sub-sections. Pure data (no side effects, no output) so
 * registration, routing, rendering, and the legacy-redirect layer all read
 * from one place.
 *
 * Also holds sn_admin_suggest_js_leaves() at the foot of the file: a second
 * registry-adjacent list that must agree with this one, kept here so the two
 * cannot drift apart unnoticed.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The 9 top-level tabs of the SN admin UI.
 *
 * Each entry has a `sub_tabs` array (empty for the Dashboard landing page).
 * Sub-tab ordering = display order in both the in-page sub-tab nav and the
 * WP sidebar submenu. Slugs are stable URL fragments; relocated/renamed
 * surfaces keep working through inc/admin-legacy-redirect.php.
 *
 * DASHBOARD STAYS THE FIRST ROW. Its slug is the parent menu's, and when the
 * first submenu registered has another slug WordPress adds a row for the parent
 * above it.
 *
 * LEAVES ARE SORTED BY INTENT:
 *   - Site: how the site itself behaves, as opposed to what is published on it.
 *   - Content: the page editors and the scanners that read what is published.
 *   - Connections: everything that talks to a third party.
 *   - Measurement: what the site records about itself, feed requests included.
 *   - AI: spend, the MCP doors, the tools an agent can call.
 *   - Integrity: provenance and the trust checks.
 *   - Settings: the plugin's own preferences, one pane per subject.
 *
 * LABELS MAY CHANGE, KEYS DO NOT. The Measurement tab keeps the key
 * 'monitoring' and Integrity keeps 'tools': `tab=monitoring&sub=health` is
 * hardcoded across inc/ and apps/ (inc/admin-tab-dashboard-cards-parts.php,
 * inc/analytics-recommendations.php, inc/dash-attention.php, the dashboard and
 * tools-trust leaves), and keeping the key keeps every one valid.
 *
 * A leaf that changes parent tab needs a line in sn_admin_subtab_moves()
 * (inc/admin-legacy-redirect.php), which feeds BOTH the GET 301 and the POST
 * PRG, so bookmarks and in-flight saves land identically.
 *
 * @since 3.8.0
 * @return array<int,array<string,mixed>>
 */
function sn_admin_top_tabs() {
	// Measurement sub-tabs, built first so the Machine Readers leaf can splice in
	// through the pure registry callback in inc/machine-readers-admin.php, which
	// places it right after RSS (or returns this map unchanged when the
	// sn_machine_readers_preview_enabled filter hides it). function_exists-
	// guarded for the isolated harnesses that load this data file alone.
	$monitoring_sub_tabs = array(
		// Analytics sub-tab: settings (Test connection + Worker setup); it also
		// carries the compact Edge, 7 days report (S&N Analytics' Traffic & edge
		// view has no 5xx breakdown). The full read-only dashboard is S&N
		// Analytics. Its forms post on the page=sn-theme-options route
		// (sn_admin_render_sub_tabs hardcodes that slug) so
		// sn_handle_admin_post() accepts analytics_save/_test.
		// 'wide': lays out as an open-and-wide .sn-2up two-column grid (active
		// settings | edge-worker reference); each column owns its own
		// .sn-fieldset, so it opts out of the wrapper's default capped card.
		'analytics' => array( 'label' => 'Analytics', 'render' => 'snt_analytics_render_settings_section', 'wide' => true ),
		// 'wide': Insights uses the full-width two-column sn_admin_shell;
		// Health uses a full-width glance hero + findings cards. Both opt out of
		// the wrapper's default capped card.
		// Order: the RECORDING surfaces first (Analytics, Search Console, RSS,
		// Machine Readers), then the two that INTERPRET them.
		'rss'       => array( 'label' => 'RSS', 'render' => 'sn_admin_render_rss_section', 'wide' => true ),
		'insights'  => array( 'label' => 'Insights', 'render' => 'sn_admin_render_insights_section', 'wide' => true ),
		'health'    => array( 'label' => 'Health', 'render' => 'sn_admin_render_health_section', 'wide' => true ),
	);
	if ( function_exists( 'snt_mr_admin_register' ) ) {
		$monitoring_sub_tabs = snt_mr_admin_register( $monitoring_sub_tabs );
	}
	// Search Console splices in after Analytics: it records what Google saw, so
	// it sits with the recording surfaces. Registered through a function for the
	// same reason Machine Readers is: the leaf's render lives in its own file.
	if ( function_exists( 'snt_gsc_admin_register' ) ) {
		$monitoring_sub_tabs = snt_gsc_admin_register( $monitoring_sub_tabs );
	}

	return array(
		array(
			'slug'     => 'sn-theme-options',
			'tab'      => 'dashboard',
			'label'    => 'Dashboard',
			'title'    => 'Signal & Noise. Dashboard',
			// EMPTY, deliberately. The Dashboard screen opens with a verdict line
			// ("Everything is holding.") and a generic subtitle directly above it
			// says the same thing worse, while spending the scale contrast the
			// verdict depends on. The key stays (the registry contract requires
			// it); inc/admin-page.php prints no subtitle when it is empty, so
			// nothing renders.
			'subtitle' => '',
			// The landing tab has no sub_tabs; the dispatcher calls this
			// tab-level render directly (inc/admin-render-sections.php).
			'render'   => 'sn_admin_render_dashboard',
			'sub_tabs' => array(),  // landing page, no sub-tabs
		),
		array(
			'slug'     => 'sn-site',
			'tab'      => 'site',
			'label'    => 'Site',
			'title'    => 'Signal & Noise — Site',
			'subtitle' => 'How the site itself behaves: performance readings, redirects, and broken links. Its name, social profiles, Open Graph card and SEO copy are in Settings › General.',
			'sub_tabs' => array(
				// Performance is the first leaf, so a bare tab=site opens on it.
				// 'wide': without it the two-column shell is capped at 820px. Its
				// switch lives in Settings > Front end; this leaf holds the readings.
				'performance'      => array( 'label' => 'Performance', 'render' => 'sn_admin_render_performance_section', 'wide' => true ),
				// A redirect map is site routing, not an outbound integration.
				'redirects'        => array( 'label' => 'Redirects', 'render' => 'sn_admin_render_redirects_section', 'wide' => true ),
				// The 404 log is its own leaf because a rail beside the redirect map
				// cannot hold a long table. 'wide' is required: without it the
				// two-column shell is capped at 820px and the table is cramped.
				'broken-links'     => array( 'label' => 'Broken links', 'render' => 'sn_admin_render_broken_links_section', 'wide' => true ),
			),
		),
		array(
			'slug'     => 'sn-content',
			'tab'      => 'content',
			'label'    => 'Content',
			'title'    => 'Signal & Noise — Content',
			'subtitle' => 'The page editors, and the three scanners that read what is already published.',
			// Order: WRITE surfaces first (the page editors), then READ surfaces
			// (the scanners).
			//
			// 'wide' rule: a leaf earns the full content width only with real
			// two-column or wide-table content, never by bare-stretching a lone
			// form. Here:
			//   resume            → sectioned form whose small-row lists become a
			//                       responsive two-column grid at full width;
			//   tags              → glance hero over full-width postbox cards/tables;
			//   pattern-adoption  → a 3-column candidate review table;
			//   block-migrations  → the same 3-column review table;
			//   vocabulary        → a four-column movement grid per year pair.
			// now / uses / workflow stay capped cards: a lone form earns nothing.
			//
			// The scanners' render fns each emit their OWN .sn-fieldset, so a capped
			// leaf would draw a second card around the first. 'wide' avoids that.
			'sub_tabs' => array(
				// The theme's /now + /uses page content editors: content lives in the
				// plugin, not in hardcoded theme files.
				'now'              => array( 'label' => 'Now Page', 'render' => 'sn_admin_render_now_section' ),
				'uses'             => array( 'label' => 'Uses Page', 'render' => 'sn_admin_render_uses_section' ),
				// The /resume STRUCTURED editor (repeatable rows, not a plain-text
				// box), with the same regenerate-on-save architecture as Now/Uses.
				'resume'           => array( 'label' => 'Resume Page', 'render' => 'sn_admin_render_resume_section', 'wide' => true ),
				// /workflow, same regenerate-on-save architecture.
				'workflow'         => array( 'label' => 'Workflow', 'render' => 'sn_admin_render_workflow_section' ),
				// The queue that takes the notes to Spanish: figures, start and stop.
				'spanish'          => array( 'label' => 'Notes in Spanish', 'render' => 'sn_admin_render_note_es_section', 'wide' => true ),
				// ── The content scanners. ──
				'tags'             => array( 'label' => 'Tags', 'render' => 'sn_admin_render_tag_cleanup_section', 'wide' => true ),
				'pattern-adoption' => array( 'label' => 'Pattern Adoption', 'render' => 'sn_admin_render_pattern_adoption_section', 'wide' => true ),
				'block-migrations' => array( 'label' => 'Block Migrations', 'render' => 'sn_admin_render_block_migrations_section', 'wide' => true ),
				// Vocabulary drift reads what is already published and writes nothing,
				// like its siblings, but proposes nothing either: no queue, no buttons,
				// the mirror recomputes on render.
				'vocabulary'       => array( 'label' => 'Vocabulary', 'render' => 'sn_admin_render_drift_section', 'wide' => true ),
			),
		),
		array(
			'slug'     => 'sn-connections',
			'tab'      => 'connections',
			'label'    => 'Connections',
			'title'    => 'Signal & Noise. Connections',
			'subtitle' => 'Everything that talks to a third party: Cloudflare, webhooks, IndexNow, Zenodo, the Spotify discography, and scheduled jobs. Their credentials and settings are in Settings.',
			'sub_tabs' => array(
				// 'wide': all Connections leaves use the full-width layout.
				// Cloudflare/Webhooks lay out work + status/reference in the two-column
				// sn_admin_shell; Cron and Scheduled lead with a glance hero over a
				// full-width data table. The settings of IndexNow, Zenodo and
				// Discography are in Settings > Accounts and connections; these leaves
				// hold their readings and actions.
				'cloudflare'        => array( 'label' => 'Cloudflare', 'render' => 'sn_admin_render_cloudflare_section', 'wide' => true ),
				'webhooks'          => array( 'label' => 'Webhooks', 'render' => 'sn_admin_render_webhooks_section', 'wide' => true ),
				'indexnow'          => array( 'label' => 'IndexNow', 'render' => 'sn_admin_render_indexnow_section', 'wide' => true ),
				'zenodo'            => array( 'label' => 'Zenodo', 'render' => 'sn_admin_render_zenodo_section', 'wide' => true ), // DOIs for the signed documents
				// Discography is an external-API connection (Spotify) that happens to be
				// about records. An in-page sub-tab with no sidebar entry, so the
				// desktop-mode submenu-count == top-tab-count invariant holds.
				'music'             => array( 'label' => 'Discography', 'render' => 'sn_admin_render_music_section', 'wide' => true ),
				'cron'              => array( 'label' => 'Cron', 'render' => 'sn_admin_render_cron_section', 'wide' => true ),
				// Scheduled-content status list: the read-mostly union of
				// signal-noise/scheduled fragment rows + native future posts. A sub-tab
				// only (no sidebar submenu), for the same invariant. Render fn is
				// defined in inc/schedule-admin.php.
				'scheduled-content' => array( 'label' => 'Scheduled', 'render' => 'sn_admin_render_scheduled_content_section', 'wide' => true ),
			),
		),
		array(
			'slug'     => 'sn-monitoring',
			'tab'      => 'monitoring',
			// Named for what it measures; its leaves carry writes, so it is not a
			// read-only tab. KEY STAYS 'monitoring' (see the docblock above).
			'label'    => 'Measurement',
			'title'    => 'Signal & Noise. Measurement',
			'subtitle' => 'What the site records about itself: analytics, AI insights, content health, and feed requests. Their settings (the collector, exclusion, tuning, funnels, publish windows, north star, feed tracking, sensor URL and weekly scan) are in Settings › Analytics; the Search Console credential is in Settings › Accounts and connections.',
			// Built above so Machine Readers and Search Console can splice in.
			'sub_tabs' => $monitoring_sub_tabs,
		),
		array(
			// The slug allow-lists itself: sn_admin_post_allowed_pages() derives from
			// this registry (inc/admin-post-handler.php), so no edit is needed there.
			// A new top tab is safe: the desktop-mode invariant forbids sidebar
			// entries WITHOUT a top tab, not new tabs.
			'slug'     => 'sn-ai',
			'tab'      => 'ai',
			'label'    => 'AI',
			'title'    => 'Signal & Noise — AI',
			'subtitle' => 'What the AI features spent this month, the MCP doors and how to connect a client, and every tool an agent can call.',
			'sub_tabs' => array(
				// What the AI features spent against the cap, what the platforms
				// billed, the Jev meter. Its settings (the two models, the budget,
				// the Jev credit) are in Settings > AI.
				'models-budget' => array( 'label' => 'Models & Budget', 'render' => 'sn_admin_render_ai_settings_form', 'wide' => true ),
				// Read-only "how to connect an external MCP client" doc leaf. No form,
				// no side effects: pure reference, like Links. The remote door's switch
				// and the two door credentials are in Settings > AI.
				'mcp-connect'   => array( 'label' => 'MCP Clients', 'wide_card' => true, // The door inventories are wide lists; the leaf's own renderers emit no card chrome, so it takes the .sn-fieldset--wide uncap rather than 'wide' (which would strip the card entirely).
					'render' => 'sn_admin_render_mcp_connect_section' ),
				// Agent tools: every tool an agent can call on this site by door (the
				// WebMCP bridge on the page, the MCP doors, Copilot) and whether it
				// does, with the call log. 'wide' => true so the wrapper emits a bare
				// .sn-section: the renderers own their cards, and a capped
				// .sn-fieldset here would nest a card in a card.
				'agent-tools'   => array( 'label' => 'Agent tools', 'render' => 'sn_admin_render_agent_tools_section', 'wide' => true ),
			),
		),
		array(
			'slug'     => 'sn-security',
			'tab'      => 'security',
			'label'    => 'Security',
			'title'    => 'Signal & Noise. Security',
			'subtitle' => 'Login defense, the edge firewall and the admin audit log.',
			'sub_tabs' => array(
				'login-defense' => array( 'label' => 'Login defense', 'render' => 'sn_login_defense_render' ),
				// The edge's own log: what Cloudflare stopped before WordPress ran,
				// read daily with the monitor. 'wide': tables.
				'firewall'      => array( 'label' => 'Firewall', 'render' => 'sn_admin_render_firewall_section', 'wide' => true ),
				// 'wide': the audit log leads with a 4-card glance hero over a 7-column
				// counter-timeline table, so it earns full width via the wide table
				// (like Cron/Scheduled/Tags). It self-chromes (.postbox panels + glance
				// grid), so it opts out of the wrapper's default capped card. Login
				// defense (a status box) stays capped. sn_admin_render_sub_tabs() hides
				// the sub-tab nav row at count<2.
				'audit-log' => array( 'label' => 'Audit log', 'render' => 'snt_audit_log_render_tab', 'wide' => true ),
			),
		),
		array(
			'slug'     => 'sn-tools',
			'tab'      => 'tools',
			// Named for the concept its leaves share: the provenance console, the
			// trust checks, the reports. KEY stays 'tools'.
			'label'    => 'Integrity',
			'title'    => 'Signal & Noise. Integrity',
			'subtitle' => 'Proof that what is published is what was published, and that machines are told the terms.',
			'sub_tabs' => array(
				// Notes provenance: live anchor-status stepper + public key. Its writes
				// go to admin-post.php, not the dispatcher.
				'provenance' => array( 'label' => 'Provenance', 'render' => 'sn_admin_render_provenance_section', 'wide' => true ),
				// The four trust checks, read out of the cached health scan. Second in
				// order deliberately: Provenance opens with its own glance hero, and
				// two heroes stacked would read as one repeated.
				'trust'      => array( 'label' => 'Trust checks', 'render' => 'sn_admin_render_trust_section', 'wide' => true ),
				// The two report-only checks. They measure and publish rather than flag
				// (their own copy says "a red row here is a 'would fail', not a live
				// defect"), so they do not belong on a page whose headline is a defect
				// count.
				'reports'    => array( 'label' => 'Reports', 'render' => 'sn_admin_render_health_reports_section', 'wide' => true ),
				// SN Traffic Lanes: every page view and machine read in one lane per
				// day, read from its own table. A report, not a check.
				'lanes'      => array( 'label' => 'Lanes', 'render' => 'sn_admin_render_lanes_section', 'wide' => true ),
				// The INBOUND half of the provenance story. Provenance proves what left
				// this site; citations adjudicate who says they took it. The renderer
				// brings its OWN .sn-card, so it takes plain 'wide', which strips the
				// wrapper. 'wide_card' here would nest a card in a card.
				'citations'  => array( 'label' => 'Citations', 'render' => 'sn_admin_render_citations_section', 'wide' => true ),
				// Links last: reference shortcuts (GitHub, release pages, Cloudflare, Cloudways).
				'links'      => array( 'label' => 'Links', 'render' => 'sn_admin_render_links_section' ),
			),
		),
		array(
			// Settings is the last tab, where a preferences area sits by convention
			// (System Settings on macOS, Settings on Windows: one pane per subject).
			//
			// A leaf that moved here WHOLE has a line in sn_admin_subtab_moves():
			// Security > Login URL, Site > Front-End, Connections > Credentials and
			// Site > Identity & SEO. A leaf that gave up only its fields and kept its
			// readings (Cron, Login defense, Audit log, Models & Budget, MCP Clients,
			// Performance, IndexNow, Zenodo, Discography, the Measurement leaves) has
			// none: an entry there would redirect the leaf itself.
			'slug'     => 'sn-settings',
			'tab'      => 'settings',
			'label'    => 'Settings',
			'title'    => 'Signal & Noise. Settings',
			'subtitle' => 'The plugin\'s own preferences, by pane. General: the site name and description overrides, the author, the locale, social profiles, the Open Graph card and the title and description of Home, /notes and /provenance. Notifications and reports: which emails it sends to the admin address. Security: the login address and how long the audit log is kept. AI: the models, the monthly budget, the MCP doors and the daily read-only run. Front end: how notes are listed and read, the command palette, where a note reply goes and prerendering. Accounts and connections: every credential with its state, the Zenodo environment and downloads line, the IndexNow switch, the Muso.AI profile and the Search Console credential and property. Analytics: the collector endpoint, the roles kept out of the counts, engine tuning, session funnels, publish windows, the north star, feed tracking, the machine-readers Worker URL and the weekly insights scan.',
			'sub_tabs' => array(
				// General is FIRST: a General pane opens a preferences window
				// (System Settings on macOS, Settings on Windows), so a bare
				// tab=settings lands on it. One composite leaf: 4 tightly-coupled
				// form sections under one save button (save_identity writes every
				// field on every save), navigated by the internal TOC. No 'wide':
				// the dispatcher paints a composite leaf bare, with no wrapper.
				'general'       => array(
					'label'        => 'General',
					'render'       => 'sn_admin_render_identity_and_seo_form',
					'sub_sections' => array(
						'identity'   => array( 'label' => 'Identity' ),
						'social'     => array( 'label' => 'Social' ),
						'open-graph' => array( 'label' => 'Open Graph' ),
						'seo-copy'   => array( 'label' => 'SEO Copy' ),
					),
				),
				// 'wide': the render fn paints two cards of its own side by side
				// (.sn-2up); capped, the wrapper would nest them in a third.
				'notifications' => array( 'label' => 'Notifications and reports', 'render' => 'sn_admin_render_notifications_section', 'wide' => true ),
				// 'wide' for the same reason: two cards of its own, the login
				// address and audit log retention.
				'security'      => array( 'label' => 'Security', 'render' => 'sn_admin_render_security_settings_section', 'wide' => true ),
				// 'wide' again: three boxes of its own (models and budget, the MCP
				// doors, scheduled reads). The sub slug repeats the AI tab's slug;
				// every lookup is by tab first, so the two never meet.
				'ai'            => array( 'label' => 'AI', 'render' => 'sn_admin_render_settings_ai_section', 'wide' => true ),
				// 'wide' again: three boxes in one form (reading, the command
				// palette, replies) and a fourth with its own (performance).
				'front-end'     => array( 'label' => 'Front end', 'render' => 'sn_admin_render_settings_front_end_section', 'wide' => true ),
				// 'wide' again: the keyring's own two-column shell, then a row of
				// boxes, one per account (Zenodo, IndexNow, Muso.AI).
				'accounts'      => array( 'label' => 'Accounts and connections', 'render' => 'sn_admin_render_settings_accounts_section', 'wide' => true ),
				// 'wide' again: boxes of its own (the collector, who is counted,
				// engine tuning, session funnels, publish windows, feed tracking,
				// the machine-readers Worker and the weekly insights scan). The sub slug repeats Measurement's
				// first leaf; every lookup is by tab first, so the two never meet.
				'analytics'     => array( 'label' => 'Analytics', 'render' => 'sn_admin_render_settings_analytics_section', 'wide' => true ),
			),
		),
	);
}

/**
 * The leaves that render `data-snt-suggest` / `data-snt-dismiss` buttons, as
 * '<tab>/<sub>' pairs. Consumed by the assets/health-suggest-actions.js enqueue
 * guard in inc/admin-menu.php.
 *
 * WHY THIS IS DATA AND NOT AN `if`. A hardcoded tab/sub comparison goes stale
 * when a leaf moves: the script is then never enqueued and every Suggest button
 * is dead, with no console error. Keeping the list here, beside the registry it
 * has to agree with, lets tests/admin-menu.php assert that every entry still
 * resolves to a real leaf AND still enqueues at that address.
 *
 * @since 10.46.0
 * @return string[]
 */
function sn_admin_suggest_js_leaves() {
	return array(
		'monitoring/health',           // AI alt/drift/orphan column (self-gates on AI at render time)
		'content/pattern-adoption',
		'content/block-migrations',
	);
}
