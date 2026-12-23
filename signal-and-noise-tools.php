<?php
/**
 * Plugin Name: Signal & Noise Tools
 * Plugin URI:  https://github.com/juanlentino/signal-and-noise-tools
 * Description: Companion plugin for the Signal & Noise theme. The site's operational layer: first-party edge analytics with insights and narration, content health scans, SEO + OG cards, Note provenance and anchoring, AI editor assists exposed as WP Abilities (no bespoke REST routes), cron/uptime monitoring, and GitHub-driven self-updates. Security headers are delegated to the Cloudflare edge (drift-probed here).
 * Version:     2026.12.17
 * Front-End Change: yes
 * Front-End Baseline: 2026.12.17
 * Requires at least: 7.2
 * Tested up to: 7.2
 * Requires PHP: 8.3
 * Author:      Juan Lentino
 * Author URI:  https://juanlentino.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: signal-and-noise-tools
 * Update URI:  https://github.com/juanlentino/signal-and-noise-tools
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pre-flight: a WordPress older than the header's `Requires at least` loads
 * nothing. The header alone does not keep this code off an old core: the
 * self-updater's offer carries the INSTALLED copy's `requires`, and core's
 * single-plugin update does not check the package's header (only install and
 * bulk update do), so a release that raises the floor can land on a core
 * below it and stay active. The modules call core functions with no
 * fallback, so the choice is this notice or a fatal. The floor is read from
 * the header, the one place it is declared. Nothing else loads, the updater
 * included, which is why the notice says to update WordPress first.
 *
 * @since Unreleased
 */
$snt_requires_wp = function_exists( 'get_file_data' )
	? (string) get_file_data( __FILE__, array( 'RequiresWP' => 'Requires at least' ), 'plugin' )['RequiresWP']
	: '';
if ( '' !== $snt_requires_wp && function_exists( 'is_wp_version_compatible' ) && ! is_wp_version_compatible( $snt_requires_wp ) ) {
	add_action(
		'admin_notices',
		static function () use ( $snt_requires_wp ) {
			if ( ! current_user_can( 'update_core' ) ) {
				return;
			}
			$snt_floor_text = sprintf(
				'Signal & Noise Tools is not running. It requires WordPress %1$s or later and this site runs WordPress %2$s. Update WordPress first: the plugin starts again by itself once WordPress is %1$s or later. Until then none of its features run and it cannot check for its own updates.',
				$snt_requires_wp,
				get_bloginfo( 'version' )
			);
			wp_admin_notice(
				esc_html( $snt_floor_text ),
				array(
					'type'       => 'error',
					'attributes' => array( 'role' => 'alert' ),
				)
			);
		}
	);
	return; // Skip everything below: no constant, no module, no other hook.
}
unset( $snt_requires_wp );

// v3.8.2: derive SNT_VERSION from the docblock Version header above so future
// version bumps need only edit the docblock (single source of truth). Previously
// hardcoded as a literal string, which drifted: bumping the docblock to 3.8.0 then
// 3.8.1 left this constant at '3.7.6', causing (1) wrong version on the dashboard
// widget that reads SNT_VERSION directly, and (2) stale `?ver=…` cache-buster on
// admin.css so browsers served the OLD admin.css that lacked `.sn-sub-tabs` rules
// (file on disk was updated but URL cache key didn't change → browser served cached
// content). Reading from the docblock at load eliminates the two-sources-of-truth bug.
$snt_plugin_data = function_exists( 'get_file_data' )
	? get_file_data( __FILE__, array( 'Version' => 'Version' ), 'plugin' )
	: array( 'Version' => '0.0.0' );
define( 'SNT_VERSION', $snt_plugin_data['Version'] ?: '0.0.0' );
unset( $snt_plugin_data );
define( 'SNT_PATH', plugin_dir_path( __FILE__ ) );
define( 'SNT_URL', plugin_dir_url( __FILE__ ) );

/**
 * Pre-flight: detect a legacy-theme conflict before loading any modules.
 *
 * Phase 1 of the theme/plugin split shipped as a coordinated release —
 * plugin v1.0.0 first, then theme v8.2.0. Activating the plugin while
 * the theme is still at v8.1.x leaves the 9 legacy module files on disk
 * inside the theme. PHP would then fatal with "Cannot redeclare function
 * sn_*" at theme-load time, the moment both packages try to declare the
 * same function names on the same request.
 *
 * The fix: if any of the legacy theme files is still present, skip the
 * entire require_once chain below and surface an admin notice asking the
 * maintainer to update the theme first. Detection runs against one
 * canonical file (inc/admin-page.php) — the theme either has all 9 of
 * the legacy modules or none of them; checking one is sufficient.
 *
 * @since 1.0.1
 */
$snt_stylesheet = get_option( 'stylesheet', '' );
if ( 'signal-and-noise' === $snt_stylesheet
	&& file_exists( WP_CONTENT_DIR . '/themes/' . $snt_stylesheet . '/inc/admin-page.php' ) ) {
	add_action( 'admin_notices', function() {
		wp_admin_notice( '<strong>Signal &amp; Noise Tools:</strong> The Signal &amp; Noise theme is still at v8.1.x (the legacy <code>inc/</code> modules that were supposed to migrate to this plugin are still on disk inside the theme). <strong>Please update the theme to v8.2.0+ before this plugin can load</strong>; otherwise PHP would fatal on duplicate function declarations.', array( 'type' => 'error' ) );
	} );
	return; // Skip the entire require chain; the theme owns the modules right now.
}

// Module includes.
require_once SNT_PATH . 'inc/word-count.php'; // v10.24.0: pure Unicode word counter (reading time, schema wordCount, AI gates)
// v10.43.0: WordPress/openstation rename compat (PR #475, not yet in any
// release). Zero deps of its own; every desktop-mode-* / mcp-telemetry-agents
// consumer below calls into it, so it loads FIRST among them.
require_once SNT_PATH . 'inc/openstation-compat.php';
require_once SNT_PATH . 'inc/openstation-login-redirect.php';
require_once SNT_PATH . 'inc/openstation-station-home-card.php';
require_once SNT_PATH . 'inc/openstation-preferences.php';
require_once SNT_PATH . 'inc/openstation-mio.php';          // 14.8.0: MIO in this plugin's windows -- callouts, help, read tools, the brand look (prefs in the line above).
require_once SNT_PATH . 'inc/openstation-pwa-icons.php';  // v13.96.4 (#1017): the Site-Icon-derived manifest declared 192x192 on a 300x300 RGBA file; iOS composited the alpha to black behind dark ink
require_once SNT_PATH . 'inc/openstation-desktop-theme.php'; // 2026.10.5: the "Signal through noise" desktop theme (charcoal for the purple constants, two wallpaper picks, Bebas titles); activated per browser in OS Settings.
require_once SNT_PATH . 'inc/openstation-app.php';       // v13.98.0: the Signal & Noise window on the App Framework (apps/signal-noise), successor to the WP Explorer folder that 1.1.6 retired.
require_once SNT_PATH . 'inc/openstation-host.php';      // #1074: the HOST seams -- capture, rewrite, replay, assets -- that let the classic admin page paint inside a window unchanged (apps/sn-dashboard).
require_once SNT_PATH . 'inc/openstation-agent-output-budget.php'; // #1613: adaptive thinking + effort (Claude 5) and ceiling headroom on agent-run generations, on openstation_ai_model_config; inert while the agents feature is off
require_once SNT_PATH . 'inc/openstation-pulse.php';        // OpenStation 1.1.14 Pulse Monitor: S&N's routes, bot verdict, uptime and two beats on the Experimental feed; inert without it.
require_once SNT_PATH . 'inc/settings.php';
require_once SNT_PATH . 'inc/config-drift.php'; // R6a: durable effective-settings baseline + unexplained-drift diff
require_once SNT_PATH . 'inc/beacon-owner-exclusion.php'; // v6.23.0: the excluded-role list and the legacy sn_owner=1 device cookie (beacon suppression removed for SN Traffic Lanes)
require_once SNT_PATH . 'inc/seo.php';
require_once SNT_PATH . 'inc/bilingual.php'; // English/Spanish storefront pairs: _sn_en_counterpart, hreflang, lang, toggle data, English fallback (docs/BILINGUAL.md)
require_once SNT_PATH . 'inc/security-headers.php';
require_once SNT_PATH . 'inc/core-fingerprint.php';   // CVE-2026-87902 follow-up: no core version in ver, no admin emoji, no generator.
require_once SNT_PATH . 'inc/deploy-core-status.php'; // core + runtime rows for get-deploy-status.
require_once SNT_PATH . 'inc/rest-hardening.php'; // v9.83.0: anonymous REST surface — route removal (users/comments/batch), rendered-field stripping on posts/pages, TDM headers on every dispatch
// v11.10.0: purge VERIFICATION must load before cloudflare-purge.php, which
// reads SN_CF_PROBE_HOOK/SN_CF_PROBE_DELAY when scheduling its probe.
require_once SNT_PATH . 'inc/cloudflare-purge-verify.php'; // pure: render normalization + staleness decision
require_once SNT_PATH . 'inc/cloudflare-purge-probe.php';  // scheduled probe + bounded zone-purge escalation
require_once SNT_PATH . 'inc/cloudflare-purge.php';
require_once SNT_PATH . 'inc/cloudflare-monitor.php';    // 14.9.0: token verify, zone analytics, firewall events -- what the CF API will tell us (the rate monitor could never fill its row: CF sends no x-ratelimit headers).
require_once SNT_PATH . 'inc/cloudflare-credentials.php'; // 14.10.0: ONE Cloudflare credential set; the analytics token is an override, migrated once.
require_once SNT_PATH . 'inc/cloudflare-firewall-events.php'; // 15.1.0: the raw firewall event log (open to every plan), read daily: the WAF witness from Cloudflare's side; top blocked paths and countries.
require_once SNT_PATH . 'inc/cloudflare-posture.php';         // 15.4.0: zone settings, DNSSEC and the custom WAF rules, read daily: what the edge is SET TO, which a headers probe cannot see.
require_once SNT_PATH . 'inc/keyring.php';        // 15.2.0: every credential in one registry; the site secret the handshakes derive from.
require_once SNT_PATH . 'inc/keyring-changes.php'; // 19.6.2: every keyring option write logged (row, verb, a keyed fingerprint, source); never a value nor any part of one.
require_once SNT_PATH . 'inc/keyring-verify.php'; // 15.2.0: one probe per credential, verdicts stored; "Verify all".
require_once SNT_PATH . 'inc/keyring-admin.php';  // 15.2.0: the row model both twins paint; the classic Credentials box of Settings › Accounts and connections.
require_once SNT_PATH . 'inc/owner-identity-sign.php'; // Unreleased (SN Traffic Lanes): the device marker and agent token signer, pinned to the Workers' vectors.
require_once SNT_PATH . 'inc/owner-devices.php';       // Unreleased: owner device enrollment, renewal on admin_init, revoke.
require_once SNT_PATH . 'inc/rest-no-route.php'; // 2026-10-16 audit: core's rest_no_route 404, byte for byte, for token-gated machine routes.
require_once SNT_PATH . 'inc/owner-revoked-route.php'; // Unreleased: GET signal-noise/v1/owner/revoked for the analytics Worker.
require_once SNT_PATH . 'inc/cloudflare-readings-admin.php'; // 15.3.0: Edge (Measurement › Analytics) and Firewall (Security › Firewall), classic; the readings where their questions are asked.
require_once SNT_PATH . 'inc/purge-ledger.php';      // 20.7.0: the purge ledger; keeps purges rare (Breeze update and nightly purges unhooked if Breeze returns)
require_once SNT_PATH . 'inc/purge-verify-heal.php'; // A purge whose deferred verify was lost gets a new one, hourly.
require_once SNT_PATH . 'inc/cloudways-purge.php';    // v8.6.0: Cloudways app purge, retired 2026-10-14 (Varnish is off); keeps the credential readers and the last record
require_once SNT_PATH . 'inc/admin-forms/cloudways.php'; // v12.17.0: Connections → Cloudways status glance (display-only; reads SNT_CW_LAST_PURGE_OPT written by the purge above)
require_once SNT_PATH . 'inc/provenance-settle.php'; // v11.10.0: settle window — one editing pass, one signed version (pure; loaded before core, which calls its predicate)
require_once SNT_PATH . 'inc/provenance-core.php'; // Notes provenance: commit-chain core (Plan 1)
require_once SNT_PATH . 'inc/provenance-webhook.php'; // Notes provenance: Worker glue (Plan 4)
require_once SNT_PATH . 'inc/provenance-orphan-dispatch.php'; // re-enqueue a commit whose dispatch event the cron option lost (2430 v2, 2026-10-16)
require_once SNT_PATH . 'inc/provenance-genesis.php'; // Notes provenance: genesis snapshot (Plan 5)
require_once SNT_PATH . 'inc/provenance-render.php'; // Notes provenance: public surfaces (Plan 6)
require_once SNT_PATH . 'inc/provenance-admin.php'; // Notes provenance: admin surface (Plan 6)
require_once SNT_PATH . 'inc/provenance-chain-backfill.php'; // v10.3.0: one-shot WP chain import for ledger-backfilled Notes
require_once SNT_PATH . 'inc/provenance-freshness-backfill.php'; // v11.11.8: one-shot stamp of _sn_prov_last_commit_gmt onto existing chains (Check 4's clock)
require_once SNT_PATH . 'inc/tag-descriptions-seed.php'; // v13.23.0 one-shot: the 23 owner-approved tag descriptions (own flag + hook — the registry's master sentinel would skip it; see the file header).
require_once SNT_PATH . 'inc/provenance-did.php';        // v9.23.0: did:web DID document (verifiable provenance D1)
require_once SNT_PATH . 'inc/provenance-author-key.php'; // the author's countersigning key, pinned beside the publisher's
require_once SNT_PATH . 'inc/provenance-rotation.php';   // v13.39.0: the key-rotation PRODUCER (needs provenance-did.php above)
require_once SNT_PATH . 'inc/provenance-webfinger.php'; // v11.27.0: WebFinger (RFC 7033) resolving to the SAME did:web identity — coherence, not federation (needs provenance-did.php above)
require_once SNT_PATH . 'inc/provenance-credential.php'; // v9.23.0: per-Note Verifiable Credential + REST route (D1)
require_once SNT_PATH . 'inc/provenance-verify.php';     // v9.73.0: human-facing /verify client-side verifier
require_once SNT_PATH . 'inc/tools-sw-tombstone.php';    // v13.96.2 (#1002): serves /tools/sw.js so the removed PWA's orphaned service worker unregisters itself
require_once SNT_PATH . 'inc/provenance-machine-pointers.php'; // v11.7.0: R5 — the in-page verification manifest + schema identifier (needs provenance-verify's endpoint producer above)
// Scheduled-content subsystem (v6.40.0, Phase 1): hand-authored fragments and
// pages flipped on/off on a date, with a surgical Cloudflare purge at each
// window edge. Loaded right after cloudflare-purge.php so the purge-by-URL fn
// (sn_cf_purge_urls) the cache seam wraps already exists. Order is
// dependency-sensible: the engine defines the row accessors, UTC gate, fire +
// reconcile handlers, cron registration, and the fire/reconcile hook constants
// first; the cache seam, block, save_post sync, page adapter, and admin surface
// follow. (Cross-calls all happen at runtime inside hooks, so exact order is
// not load-critical, only sensible.)
require_once SNT_PATH . 'inc/schedule-engine.php';
require_once SNT_PATH . 'inc/schedule-cache.php';
require_once SNT_PATH . 'inc/schedule-swap.php';    // v8.0.0: version-swap pairing + atomic run
require_once SNT_PATH . 'inc/schedule-block.php';
require_once SNT_PATH . 'inc/schedule-sync.php';
require_once SNT_PATH . 'inc/schedule-pages.php';
require_once SNT_PATH . 'inc/schedule-admin.php';
require_once SNT_PATH . 'inc/analytics-panels.php'; // v8.5.0: the ONE panel-chrome primitive for the Analytics page
require_once SNT_PATH . 'inc/analytics-annotations.php'; // v9.4.0: rules-only panel-annotation resolvers
// First-party edge analytics (P2 data layer). analytics-api.php is the AE SQL
// read-client; analytics-rollup.php (its first consumer) must load after it.
require_once SNT_PATH . 'inc/analytics-vid.php'; // SN_AE_VID: the visitor-day hash every AE read uses (first 16 characters of index1).
require_once SNT_PATH . 'inc/analytics-api.php';
require_once SNT_PATH . 'inc/analytics-human-rule.php'; // the ONE counted-human rule (network class + page-view cap per visitor-day)
require_once SNT_PATH . 'inc/analytics-rollup.php';
require_once SNT_PATH . 'inc/public-stats.php'; // v10.65.0: [sn_public_stats] — the public stats page, rollups read-only (roadmap Analytics planned row)
require_once SNT_PATH . 'inc/analytics-derive.php'; // Phase A pure derive layer (spec §4) — zero WP calls; consumed by the read layer
require_once SNT_PATH . 'inc/analytics-realtime.php';
require_once SNT_PATH . 'inc/analytics-exact.php'; // worker 2.2.0: exact page-view counts pushed with the refresh poke
require_once SNT_PATH . 'inc/analytics-live-pages.php'; // being read now: readers per public page, top five
require_once SNT_PATH . 'inc/analytics-live-scroll.php'; // admin only: how far each of those pages' readers have scrolled
require_once SNT_PATH . 'inc/analytics-live-hour.php'; // the last hour behind Reading now, twelve 5-minute slots
require_once SNT_PATH . 'inc/analytics-live-sources.php'; // admin only: where current readers arrived from
require_once SNT_PATH . 'inc/analytics-pairing.php'; // 2026-11-17: observe only, a (direct) session near an automated hit (sessions and live readers)
require_once SNT_PATH . 'inc/analytics-contact-direct.php'; // 2026-11-17: observe only, a (direct) session straight to contact with nothing sent
require_once SNT_PATH . 'inc/analytics-live-open-tab.php'; // admin only, 2026-11-17: returning to an open tab, counted apart from Reading now
require_once SNT_PATH . 'inc/analytics-live-readers.php'; // admin only, 2026-11-01: each current reader's place, device and entry source
require_once SNT_PATH . 'inc/analytics-live-slots.php'; // rolling live snapshots: each completed 5-minute slot, kept 24 hours
require_once SNT_PATH . 'inc/analytics-live-slots-admin.php'; // the past-slot picker under the admin Right now block
require_once SNT_PATH . 'inc/analytics-live-heat.php'; // its heat cells, color steps and legend
require_once SNT_PATH . 'inc/analytics-live-admin.php'; // the admin Right now block (classic and native)
require_once SNT_PATH . 'inc/analytics-live.php'; // the live pair: public /live (human) and gated /live/admin
require_once SNT_PATH . 'inc/analytics-read.php';   // path read accessors (dashboard + widgets)
require_once SNT_PATH . 'inc/analytics-topics.php'; // v10.21.0: topic-level aggregation (ML partition × path rollups)
require_once SNT_PATH . 'inc/analytics-sessions.php';       // within-day session engine (pure)
require_once SNT_PATH . 'inc/analytics-view-sessions.php';  // Visits view
require_once SNT_PATH . 'inc/analytics-session-rollup.php'; // durable session-quality rollup + cron
require_once SNT_PATH . 'inc/analytics-recompute.php'; // owner-run 90-day history recompute under the current human rule
require_once SNT_PATH . 'inc/analytics-recompute-status.php'; // its status line, buttons, and the sn-status{recompute} source
require_once SNT_PATH . 'inc/analytics-movers.php'; // v8.5.0: landing "Movers" tile (views delta vs prior window)
require_once SNT_PATH . 'inc/analytics-header-region.php'; // v8.5.0: the shared header frame (Overview + rail + uptime detail)
require_once SNT_PATH . 'inc/analytics-view-content.php';  // v8.5.0: the regrouped Content view (default landing)
require_once SNT_PATH . 'inc/analytics-view-campaigns.php'; // v9.29.0: the dedicated UTM Campaigns view
require_once SNT_PATH . 'inc/link-codes-read.php';         // 2026-10-31: the Links view's reads (durable per code, 90 days per visitor-day)
require_once SNT_PATH . 'inc/analytics-view-links.php';     // 2026-10-31: the Links view (which coded résumé link was opened)
require_once SNT_PATH . 'inc/analytics-resume-lanes.php';  // 2026-11-02: the owner-only résumé lanes panel inside the Links view
require_once SNT_PATH . 'inc/analytics-recommendations.php'; // v9.6.0: deep-linked action cards rendered atop the Content view (annotations R3b)
require_once SNT_PATH . 'inc/analytics-view-technology.php'; // v8.5.0 extraction
require_once SNT_PATH . 'inc/analytics-view-geography.php';  // v8.5.0 extraction
require_once SNT_PATH . 'inc/analytics-view-engagement.php'; // v8.5.0 extraction
require_once SNT_PATH . 'inc/analytics-view-quality.php';    // v8.5.0 extraction
require_once SNT_PATH . 'inc/analytics-bot-signals.php';    // beacon bot signals, observe-only: nightly reading per cohort (never subtracts)
require_once SNT_PATH . 'inc/analytics-lanes.php';          // SN Traffic Lanes: the lanes table, its nightly rollup and report reads
require_once SNT_PATH . 'inc/analytics-lanes-render.php';   // SN Traffic Lanes: the classic Integrity › Lanes leaf
require_once SNT_PATH . 'inc/publish-window.php';           // publish windows: _sn_published_at and the first-hour split by lane, read on demand
require_once SNT_PATH . 'inc/publish-window-settings.php';  // its one setting, the window length: handler, classic form, native Setup fold
require_once SNT_PATH . 'inc/analytics-render-signals.php'; // its Quality-tab panel
require_once SNT_PATH . 'inc/abilities-bot-signals.php';    // its reader, sn-status{bot_signals}; local only
require_once SNT_PATH . 'inc/analytics-reads.php';          // 2026-11-14: reads (proven reading), the nightly store and its readers
require_once SNT_PATH . 'inc/share-echoes.php';           // 2026-11-14: share echoes, link-preview fetches joined to the visits after them
require_once SNT_PATH . 'inc/abilities-bot-signals-flagged.php'; // its flagged human visitor-days, sn-metrics{bot_signals_flagged}; local only
require_once SNT_PATH . 'inc/abilities-relay-networks.php'; // the ASNs behind the relay rule's network names, sn-metrics{relay_networks}; local only
require_once SNT_PATH . 'inc/analytics-view-events.php';     // v8.5.0 extraction
require_once SNT_PATH . 'inc/analytics-view-overview.php';   // v9.68.0: the wired Overview landing (default tab — the v9.67.0 mock, graduated)
require_once SNT_PATH . 'inc/analytics-sources.php'; // v6.25.0: referrer host → canonical source fold (brand grouping + self-referral/www)
require_once SNT_PATH . 'inc/analytics-dims.php';   // referrer/country/device + edge dimension breakdowns
require_once SNT_PATH . 'inc/analytics-utm.php';    // v9.28.0: UTM campaign attribution (packed blob20 → Source/Medium + Campaign)
require_once SNT_PATH . 'inc/analytics-generation.php'; // which Analytics Engine dataset a read uses.
require_once SNT_PATH . 'inc/analytics-v2-figures.php'; // what the v2 check accepts when exact equality is unreachable (owner rule 2026-10-07).
require_once SNT_PATH . 'inc/analytics-v2-compare.php'; // the dual-write check for the second-generation datasets (worker 1.24.0).
require_once SNT_PATH . 'inc/analytics-sampled-days.php'; // the sampled-day record: which site days Analytics Engine sampled (label only, never a rewrite).
require_once SNT_PATH . 'inc/analytics-events.php'; // v6.2.0: custom-events table install + read accessors
require_once SNT_PATH . 'inc/analytics-events-rollup.php'; // v6.10.0: live ce/cp rollups feeding the events tables
require_once SNT_PATH . 'inc/analytics-buckets.php'; // derived: hour-of-day heatmap + scroll/time distributions
require_once SNT_PATH . 'inc/analytics-percentiles.php'; // on-demand scroll/time percentiles (p50/p75/p90)
require_once SNT_PATH . 'inc/analytics-vitals.php'; // field Core Web Vitals at p75 by device and top path
require_once SNT_PATH . 'inc/analytics-drilldown.php'; // on-demand cross-tab dimension drill-down
require_once SNT_PATH . 'inc/analytics-pageroles.php'; // v6.10.0: durable entry/exit page-roles table + entry rollup
require_once SNT_PATH . 'inc/analytics-derived.php'; // PHP-only derived: referrer categories, deltas, bot breakdown
require_once SNT_PATH . 'inc/analytics-admin-render.php'; // page partials (loaded before the orchestrator)
require_once SNT_PATH . 'inc/analytics-posts.php';       // v6.39.0: post-lifecycle data layer (durable per-path rollup)
require_once SNT_PATH . 'inc/analytics-posts-lifecycle.php';       // v8.11.0 (A4): decay census, floored at v14.6.0; feeds signals + recommendations only
require_once SNT_PATH . 'inc/analytics-posts-signals.php';         // v14.6.0: the Posts tab's per-note signal rows + the three flags
require_once SNT_PATH . 'inc/analytics-posts-signals-admin.php';   // v14.6.0: the Posts tab render
require_once SNT_PATH . 'inc/analytics-admin.php';  // dashboard renderer + Monitoring → Analytics settings
require_once SNT_PATH . 'inc/owner-devices-render.php'; // Unreleased: the Owner devices card (Measurement › Analytics).
require_once SNT_PATH . 'inc/analytics-signals.php';   // v9.30.0: predictive signal engine
require_once SNT_PATH . 'inc/ai-markdown-strip.php';   // v9.64.2: shared markdown stripper for AI prose (narrator + narration)
require_once SNT_PATH . 'inc/analytics-narrator.php';  // v9.30.0: diagnostic/prescriptive narrator
require_once SNT_PATH . 'inc/analytics-insights.php';  // v9.30.0: the Insights band
require_once SNT_PATH . 'inc/analytics-maturity-page.php'; // v9.35.0: [sn_analytics_maturity] public explainer (I6)
require_once SNT_PATH . 'inc/provenance-maturity-page.php'; // v10.5.0: [sn_provenance_maturity] public explainer (analytics-maturity sibling)
require_once SNT_PATH . 'inc/edge-analytics.php';  // v6.26.0: Cloudflare GraphQL zone-analytics client (edge traffic)
require_once SNT_PATH . 'inc/edge-rollup.php';     // v6.26.0: edge daily/dims tables + daily GraphQL rollup cron
require_once SNT_PATH . 'inc/edge-admin.php';      // v6.26.0: "Traffic & edge" Analytics view (presenter)
require_once SNT_PATH . 'inc/analytics-dashboard-page.php'; // WP Dashboard → Analytics read-only page
require_once SNT_PATH . 'inc/admin-bar.php';
require_once SNT_PATH . 'inc/admin-page.php';
// Admin UI — split out of the former 1,468-line inc/admin-page.php in v4.5.4.
// Order is irrelevant: every cross-call between these modules happens at
// runtime (inside admin_init / admin_menu / render hooks), never at load.
require_once SNT_PATH . 'inc/admin-tabs-data.php';
require_once SNT_PATH . 'inc/admin-tabs.php';
require_once SNT_PATH . 'inc/admin-render-sections.php'; // admin refactor Phase 1: named leaf render wrappers
require_once SNT_PATH . 'inc/admin-dispatch.php';        // admin refactor Phase 1: registry-driven render dispatcher
require_once SNT_PATH . 'inc/admin-shell.php';           // v6.42.0: two-column main+rail layout primitive
require_once SNT_PATH . 'inc/admin-glance.php';          // Phase 1 redesign: reusable first-glance stat-card grid
require_once SNT_PATH . 'inc/dash-zones.php';            // v11.28.0: zone contract, state, renderer
require_once SNT_PATH . 'inc/dash-zone-fleet.php';       // v11.28.0: did it ship?
require_once SNT_PATH . 'inc/dash-zone-measurement.php'; // v11.28.0: how is the site doing?
require_once SNT_PATH . 'inc/dash-trend.php';            // v11.30.0: the 30-day chart
require_once SNT_PATH . 'inc/dash-ops-render.php';       // v11.30.0: the detail columns
require_once SNT_PATH . 'inc/dash-console.php';          // v11.29.1: direction B — band + systems rail + stage
require_once SNT_PATH . 'inc/dash-signals.php';          // v11.30.0: the five signals, each with a comparison
require_once SNT_PATH . 'inc/dash-systems.php';          // v11.30.0: the systems grid (monochrome when healthy)
require_once SNT_PATH . 'inc/dash-freshness.php';        // v11.32.0: how old is the screen — the oldest reading behind the verdict
require_once SNT_PATH . 'inc/dash-verdict.php';          // v11.30.0: one verdict, shared by the widget and the screen
require_once SNT_PATH . 'inc/dash-widget.php';           // v11.30.0: the consolidated index.php widget (folds four boxes)
require_once SNT_PATH . 'inc/dash-widgets.php';          // v13.30.0: four subject boxes beside it, the Classic Admin fallback while OpenStation is severed
require_once SNT_PATH . 'inc/dash-ops-panels.php';       // v11.29.2: the ops wall's panels — a projection of existing accessors
require_once SNT_PATH . 'inc/dash-deploy-rows.php';      // v11.28.1: one deploy run's glyph, repo, duration, relative time
require_once SNT_PATH . 'inc/script-package-origin.php'; // v12.24.0: names the plugin SERVING core's wp-* JS handles (the Gutenberg-override class of breakage)
require_once SNT_PATH . 'inc/dash-debug-info.php';       // v11.28.1: the Site Health > Info panel (not a Dashboard surface)
require_once SNT_PATH . 'inc/admin-legacy-redirect.php';
require_once SNT_PATH . 'inc/admin-menu.php';
require_once SNT_PATH . 'inc/admin-flash-messages.php';
require_once SNT_PATH . 'inc/admin-post-handler.php';
require_once SNT_PATH . 'inc/admin-post-actions.php';
require_once SNT_PATH . 'inc/admin-forms/identity-and-seo.php';
require_once SNT_PATH . 'inc/admin-forms/login.php';
require_once SNT_PATH . 'inc/admin-forms/notifications.php'; // Settings > Notifications and reports: the three email switches, one pane
require_once SNT_PATH . 'inc/admin-forms/security-settings.php'; // Settings > Security: the login address (from Security > Login URL, whole) and audit log retention
require_once SNT_PATH . 'inc/admin-forms/settings-ai.php'; // Settings > AI: the models and budget, the MCP doors' controls and the daily read-only run switch
require_once SNT_PATH . 'inc/admin-forms/mcp-door-switches.php'; // Settings > AI and Notifications: the door switches, the related-notes ranking, the write-door email
require_once SNT_PATH . 'inc/admin-forms/links.php';
require_once SNT_PATH . 'inc/admin-forms/performance.php'; // v4.10.0: Site > Performance (which speculative loading profile is in effect)
require_once SNT_PATH . 'inc/admin-forms/front-end.php';     // v4.12.0: the eight front-end settings, painted on Settings > Front end
require_once SNT_PATH . 'inc/admin-forms/settings-front-end.php'; // Settings > Front end: that form and the speculative loading switch
require_once SNT_PATH . 'inc/admin-forms/ai-settings.php';   // v10.46.0: AI → Models & Budget (extracted out of front-end.php)
require_once SNT_PATH . 'inc/admin-forms/music.php';         // v4.13.0: Connections → Discography (the sync, the featured release, Sync now)
require_once SNT_PATH . 'inc/admin-forms/indexnow.php';     // v5.1.0: Connections → IndexNow (status + key URL + backfill)
require_once SNT_PATH . 'inc/admin-forms/zenodo.php';       // 15.11.0: Connections → Zenodo (status, ledger, deposit)
require_once SNT_PATH . 'inc/admin-forms/settings-accounts.php'; // Settings > Accounts and connections: the keyring (from Connections > Credentials, whole) and the Zenodo, IndexNow and Muso.AI settings
require_once SNT_PATH . 'inc/admin-forms/settings-analytics.php'; // Settings > Analytics: the collector, exclusion, tuning, funnels and publish window (from Measurement > Analytics), feed tracking (from RSS), the machine-readers Worker URL and the weekly insights scan
require_once SNT_PATH . 'inc/theme-filters.php';             // v4.12.0: supply configured theme.* values to theme/plugin filters (front-end)
require_once SNT_PATH . 'inc/reading-settings-screen.php';  // Settings > Reading: Notes per page and JSON feed items, below core's two
require_once SNT_PATH . 'inc/now-page.php';                  // v7.5.0: /now content editor data layer + sn_now_sections/sn_now_updated feed
require_once SNT_PATH . 'inc/uses-page.php';                 // v7.6.0: /uses content editor data layer + sn_uses_groups feed (shares the /now section grammar)
require_once SNT_PATH . 'inc/admin-forms/now-page.php';      // v7.5.0: Content → Now Page editor form
require_once SNT_PATH . 'inc/admin-forms/uses-page.php';     // v7.6.0: Content → Uses Page editor form (prefills from the theme's live list)
require_once SNT_PATH . 'inc/resume-page.php';               // v10.33.0: /resume structured editor data layer (document option + normalize/refuse)
require_once SNT_PATH . 'inc/resume-operations-setup.php';   // Unreleased: the operations résumé's starting content, written into the draft
require_once SNT_PATH . 'inc/resume-draft.php';              // Unreleased: /resume drafts (save never goes live; publish, revert)
require_once SNT_PATH . 'inc/resume-pdf/template.php';       // Resume PDF (docs/RESUME-PDF.md): the ONE template the generator renders
require_once SNT_PATH . 'inc/resume-pdf/engine-status.php';  // 20.6.0: Dompdf installed/patched/latest, and the bump watch
require_once SNT_PATH . 'inc/resume-pdf/generate.php';       // Resume PDF: Dompdf (lib/pdf) -> uploads/resume, hash option, Download link
require_once SNT_PATH . 'inc/resume-pdf/text-check.php';     // Unreleased: what a generated PDF says (control characters, ligatures, phone, pages)
require_once SNT_PATH . 'inc/resume-pdf/operations.php';     // Unreleased: the operations résumé PDF, built by the same Generate press, never linked
require_once SNT_PATH . 'inc/resume-es.php';                 // The Spanish résumé: /cv/ and JuanLentino_CV.pdf from the stored sn_resume_doc_es (the bundled JSON only seeds)
require_once SNT_PATH . 'inc/resume-jsonresume-route.php';  // The résumé as JSON Resume v1.0.0: /resume/json-resume.json and /cv/json-resume.json
require_once SNT_PATH . 'inc/resume-formats-route.php';     // The résumé as Markdown (/resume.md, ?output_format=markdown), vCard (/resume/contact.vcf), hasCredential schema, agents manifest entry
require_once SNT_PATH . 'inc/link-codes.php';              // 2026-10-31: coded résumé links, /r/CODE serves the résumé page (noindex); the code is read back out of the stored path
require_once SNT_PATH . 'inc/resume-es-stale.php';           // The stale-CV alert: English lines changed since /cv/ was translated (Résumé screen + Health)
require_once SNT_PATH . 'inc/abilities-resume-es.php';       // signal-noise/resume-es-apply: the Spanish CV written without a release (owner, 2026-11-12)
require_once SNT_PATH . 'inc/admin-forms/resume-page.php';   // v10.33.0: Content → Resume Page structured editor form (repeatable rows, not a text box)
require_once SNT_PATH . 'inc/admin-forms/resume-variants.php'; // Unreleased: the editor's variant controls (On /resume, What I've Built, Résumé settings)
require_once SNT_PATH . 'inc/admin-forms/resume-receipts.php'; // Unreleased: receipt URL + type on entries and bullets (brief #2)
require_once SNT_PATH . 'inc/admin-forms/rights-evidence.php'; // Unreleased: rights evidence on Machine Readers (view payloads, lift hold)
require_once SNT_PATH . 'inc/admin-forms/resume-draft.php';  // Unreleased: the draft controls (previews, publish, discard, revert)
require_once SNT_PATH . 'inc/workflow-page.php';             // Unreleased: /workflow data layer; sn_workflow_public_data() is the hidden-row wall
require_once SNT_PATH . 'inc/workflow-page-render.php';      // Unreleased: /workflow generator + top-level Page upsert (reads only the public data)
require_once SNT_PATH . 'inc/admin-forms/workflow-page.php'; // Unreleased: Content > Workflow classic form (after resume-page.php: uses its sn_rsm_* helpers)
require_once SNT_PATH . 'inc/rest-api.php';
require_once SNT_PATH . 'inc/analytics-rest.php'; // v6.1.0: read-only /analytics REST routes
require_once SNT_PATH . 'inc/analytics-refresh-rest.php'; // v9.27.0: token-gated rollup-refresh trigger (CF Cron worker → reliable freshness)

// v9.22.0: native MCP server — POST /wp-json/signal-noise/v1/mcp exposes a
// read-only allowlist of Abilities as MCP tools (machine-readability program,
// sub-project B). Required AFTER rest-api.php so SN_REST_NAMESPACE is defined.
// Load order = capabilities → tools → resources → prompts → server → endpoint
// (dependency order — mcp-server.php's router calls into all four).
require_once SNT_PATH . 'inc/mcp/mcp-capabilities.php';
require_once SNT_PATH . 'inc/mcp/mcp-telemetry.php'; // v10.25.0: MCP Layer B telemetry — sn_mcp_call_tool()'s every return point calls into this, both doors. Loaded before mcp-tools.php so the function_exists guards there resolve true.
require_once SNT_PATH . 'inc/mcp/mcp-tools.php';
require_once SNT_PATH . 'inc/mcp/mcp-telemetry-agents.php'; // v10.31.0: bridges Desktop Mode's per-tool agent filter into the same sn_tool_call table, door='agent'. Loaded after mcp-tools.php (reuses its slug→tool_name projection) and after mcp-telemetry.php (reuses its row builder/insert/classifier). Desktop Mode absent = the filter it hooks never fires.
require_once SNT_PATH . 'inc/mcp/mcp-telemetry-read.php'; // the SELECT side of sn_tool_call, which had none until now — install/insert/prune and no reader, so the retirement gate ("nothing retires until usage justifies it") was unmeetable. Loaded after mcp-capabilities.php (allowlists) and mcp-tools.php (slug→tool_name projection + sn_mcp_project_tool for the reachability split); deliberately NOT an ability — a tool that reads the call log writes to the call log.
require_once SNT_PATH . 'inc/mcp/mcp-door-refusals.php'; // the refusals, counted: the write door's own checks and the lifecycle guard's denials, which happen before the call log; plus the read that merges them with the log's refusals.
require_once SNT_PATH . 'inc/mcp/mcp-rw-audit.php'; // v9.51.0: rw-door audit log + owner notification (lane SEC-B) — sn_mcp_call_tool()'s tail calls into this.
require_once SNT_PATH . 'inc/mcp/mcp-resources.php'; // v9.50.0: resources/list + resources/read (lane PROTO)
require_once SNT_PATH . 'inc/mcp/mcp-prompts.php';   // v9.50.0: prompts/list + prompts/get (lane PROTO)
require_once SNT_PATH . 'inc/mcp/mcp-server.php';
require_once SNT_PATH . 'inc/mcp/mcp-protocol-seen.php'; // which protocol version each door's clients announce: evidence before a generation is dropped.
require_once SNT_PATH . 'inc/mcp/mcp-modern.php'; // v14.2.0: the 2026-07-28 revision, dual-era; after mcp-server.php because it reuses its envelope helpers and the same tool/resource/prompt handlers.
require_once SNT_PATH . 'inc/mcp/mcp-rw-guard.php'; // v9.51.0: rw-door credential split + kill switch (lane SEC-A) — before mcp-endpoint.php, which calls it.
require_once SNT_PATH . 'inc/mcp/mcp-read-binding.php'; // 2026-10-26 audit N0, read half: the read door's optional bound credential.
require_once SNT_PATH . 'inc/mcp/mcp-run-route-name.php'; // a run request names one ability, the one in its path: before the scope and the door guards read it.
require_once SNT_PATH . 'inc/mcp/mcp-rw-credential-scope.php'; // 2026-10-26 audit N5/N0: the write door's bound credential reaches /mcp-rw and its tools' run routes only.
require_once SNT_PATH . 'inc/mcp/mcp-read-guard.php'; // v10.9.0: read-door kill switch (isolated from the rw guard by design) — before mcp-endpoint.php, which calls it.
require_once SNT_PATH . 'inc/mcp/mcp-remote-guard.php'; // R3 §3D Increment 1: remote analytics kill switch (fail-CLOSED on absence) — isolated from the read/rw guards by design.
require_once SNT_PATH . 'inc/mcp/mcp-bridge-route.php'; // R3 §3D Increment 1 bridge half: Worker→origin channel, registered only when the switch is on AND SN_BRIDGE_TOKEN is defined.
require_once SNT_PATH . 'inc/mcp/mcp-remote-contract.php'; // versioned-contract phase 2: the payload-shape contract mirror (version constant + hash pin; worker holds phase 1).
require_once SNT_PATH . 'inc/mcp/mcp-remote-observability.php'; // R3 §3D Increment 4: remote-door observability — the bridge feeds this behind function_exists(), so the door works byte-identically without it.
require_once SNT_PATH . 'inc/mcp/mcp-endpoint.php';
require_once SNT_PATH . 'inc/agent-discovery.php'; // v12.14.0: MCP Server Card (SEP-1649) + RFC 9727 API catalog at their STANDARD .well-known paths. Needs sn_mcp_namespace()/sn_mcp_server_info()/sn_mcp_capabilities_map() from the MCP block above. Restates what agents.json already says, at addresses the ecosystem reads; adds no capability and no door.
require_once SNT_PATH . 'inc/agent-ard.php'; // v12.15.0: ARD capability manifest (/.well-known/ai-catalog.json). Loads AFTER agent-discovery.php — reuses its sn_agent_normalize_path()/sn_agent_send_document() and its SN_AGENT_CARD_PATH/SN_AGENT_CATALOG_PATH constants.
require_once SNT_PATH . 'inc/agent-a2a.php'; // v12.20.0: A2A Agent Card (/.well-known/agent-card.json). Loads AFTER agent-discovery.php — reuses its sn_agent_normalize_path()/sn_agent_send_document()/sn_agent_mcp_endpoint_url(). Declares an MCP transport, NOT an A2A JSON-RPC binding: the site does not speak A2A, and a conformant-looking card over an endpoint that rejects message/send is a trap, not discovery.
require_once SNT_PATH . 'inc/agent-skills.php'; // v12.20.0: Agent Skills Discovery RFC v0.2.0 index (/.well-known/agent-skills/index.json) + its SKILL.md artifacts. Loads AFTER agent-discovery.php — reuses sn_agent_normalize_path()/sn_agent_send_document(). Digests are computed from the SAME file bytes served, at request time, so an edited skill cannot ship a stale digest.
require_once SNT_PATH . 'inc/agent-auth-md.php'; // v12.21.0: /auth.md — how an agent obtains a credential for the MCP read door. Loads AFTER agent-discovery.php (reuses sn_agent_normalize_path()/sn_agent_mcp_endpoint_url()/SN_AGENT_CARD_PATH). Deliberately does NOT satisfy the authMd readiness check: that also wants oauth-authorization-server metadata with a register_uri, and this site is not an OAuth AS and operates no registration endpoint.
require_once SNT_PATH . 'inc/admin-forms/mcp-connect-status.php'; // IA M3: the status glance (pure cards + live gatherer)
require_once SNT_PATH . 'inc/admin-forms/mcp-connect.php'; // v9.47.0: Tools → Connect an MCP client (read-only doc leaf; needs sn_mcp_allowlist() + sn_mcp_namespace() above)
require_once SNT_PATH . 'inc/admin-forms/mcp-usage-block.php'; // the READOUT half of mcp-telemetry-read.php, folded into the MCP Clients tab. Shipping the accessor without a surface would have reproduced the very defect it fixes — a measurement that exists and a readout that does not.
require_once SNT_PATH . 'inc/admin-forms/door-refusals-block.php'; // the refusals, counted: the words both Agent tools twins paint.

// Shared outbound SSRF host-guard (resolve-then-range-check; blocks encoded-IP
// metadata bypasses). Pure functions, no hooks — load it BEFORE every consumer:
// rss-feed-tracker (just below), webhooks, uptime-heartbeat, and
// health-external-links all call sn_ssrf_host_blocked(). (v6.13.2: moved up from
// the webhooks group so the earliest consumer, rss-feed-tracker, is covered.)
// v13.55.0 — Phase 0 of the measurement weave: ONE join key for cross-instrument
// joins (AE paths <-> GSC pages <-> permalinks). It does not replace the four
// local path normalizers, whose jobs differ; it exists so a join across them
// stops dropping rows silently.
require_once SNT_PATH . 'inc/path-join-key.php';
// v13.56.0 — batch reschedule, a wp-admin bulk action (surface decision D2).
// Deliberately NOT an sn-apply change type: that would weaken the flat
// "post_date never moves" invariant protecting MCP writes.
require_once SNT_PATH . 'inc/batch-schedule.php';
require_once SNT_PATH . 'inc/batch-schedule-rest.php';
require_once SNT_PATH . 'inc/abilities-search-console.php';
require_once SNT_PATH . 'inc/abilities-search-unanswered.php'; // signal-noise/search-unanswered: the read door for the unanswered-searches list (local only).
require_once SNT_PATH . 'inc/abilities-family-drift.php'; // v13.62.0: the family_drift sn-status source (stored report only). // v13.57.0: measurement weave Phase 1 — Search Console on the read door (sn-status sections).
require_once SNT_PATH . 'inc/abilities-inbound-pass.php'; // v13.68.0: the inbound_pass sn-status source (stored report only).
require_once SNT_PATH . 'inc/abilities-posts-signals.php'; // v14.6.1: the posts_signals sn-status source (the Posts tab as data).
require_once SNT_PATH . 'inc/ssrf-guard.php';
// v13.54.0 — Phase 0 of the breached-credential arc: the HIBP k-anonymity
// client only. It registers NO hooks and cannot reject or warn about anything;
// Mode A (set-time, fail-closed) and Mode B (login-time, advisory) are later
// phases, and a test asserts this file stays hookless until then.
require_once SNT_PATH . 'inc/breached-credentials.php';
require_once SNT_PATH . 'inc/breached-credentials-set.php'; // v13.58.0: Mode A — set-time, blocking, FAIL-CLOSED (user_profile_update_errors + validate_password_reset; 17.2.2: + rest_dispatch_request on the users controller, the native profile window's path).
require_once SNT_PATH . 'inc/breached-credentials-login.php'; // v13.59.0: Mode B — login-time, advisory, fail-OPEN, memoized against the stored hash (authenticate @30).
require_once SNT_PATH . 'inc/breached-credentials-surface.php'; // v13.60.0: Phase 3 — Site Health row + security-digest section over Mode A's counts and Mode B's memos.
// v11.27.0: the verified citation graph. Loads AFTER ssrf-guard — the verifier
// re-validates every redirect hop through it: the guard checks every A record,
// where core's wp_http_validate_url() checks one (see inc/citations-verify.php).
require_once SNT_PATH . 'inc/citations-core.php';     // pure: URL normalising, link + identity detection, the tier ladder
require_once SNT_PATH . 'inc/citations-store.php';    // the table; last_checked_gmt is NULLable on purpose (never-measured is its own answer)
require_once SNT_PATH . 'inc/citations-verify.php';   // the adjudicator + hourly cron
require_once SNT_PATH . 'inc/citations-endpoint.php'; // the public inbox AND its discovery advertisement
require_once SNT_PATH . 'inc/citations-admin.php';    // Integrity -> Citations leaf: a three-way readout, never a fraction
require_once SNT_PATH . 'inc/citations-render.php';   // v11.28.0: the public "Cited by" aside — publishable tiers only, silent when empty

// Machine Readers surface (v9.85.0, Session 3): the rights-signals sensor read
// (Bearer-token worker fetch + enum-allowlist normalization), the pure table
// renderers, and the Monitoring sub-tab registration + settings sub-form. The
// tab is preview-flagged (sn_machine_readers_preview, the v9.67.0 Overview
// pattern); the v10.0.0 GA flip makes it default. Loads AFTER ssrf-guard so
// the function_exists-guarded sn_ssrf_host_blocked() call in the fetch path is
// enforcing, never skipped. The companion drift probe
// (inc/health-check-rights-signals.php) rides the inc/health-checks.php
// orchestrator like every other health check.
require_once SNT_PATH . 'inc/machine-readers-taxonomy.php'; // v10.79.0: vendor/purpose enums + normalizers (api.php uses them).
require_once SNT_PATH . 'inc/machine-readers-api.php';
require_once SNT_PATH . 'inc/shape-ledger.php';       // v13.84.0: generic payload-structure ledger (no WP calls beyond options).
require_once SNT_PATH . 'inc/mr-series.php';           // v13.76.0: pure daily-series reshape over the sensor's day grain (no WP calls).
require_once SNT_PATH . 'inc/family-drift.php'; // v13.62.0: weave Phase 5 — weekly enum-drift check (plugin enum vs deployed worker vs two pinned corpora), fail-closed.
require_once SNT_PATH . 'inc/inbound-pass.php'; // v13.68.0: daily inbound-link pass — judges older→new pairs for notes born with zero inbound links; fail-closed on an unavailable provider.
// R3 gate 3A: the durable crawler snapshot. Loads right after the fetch layer it
// wraps, because it is the ONLY caller allowed to fetch on a schedule — every
// reader-facing count is meant to come from its option, so a render never waits
// on the sensor. Owns one hourly cron event; no output sinks.
require_once SNT_PATH . 'inc/machine-readers-snapshot.php';
// R3 gate 3B: the rights-read count as a public claim. Pure reader of the
// snapshot above — hand it a record, get a sentence. No sensor call on this
// path by construction, which is what lets it render on a front-end page.
require_once SNT_PATH . 'inc/machine-readers-rights-reads.php';
// The operator map: the one place that says which crawler families and which
// referrer hosts are the same company. Pure data + lookups, no hooks, no output.
// It is the NAMED GATE on the give-back ratio — the crawler taxonomy and the
// AI-referrer list are different vocabularies and must never be joined by name.
require_once SNT_PATH . 'inc/machine-readers-operators.php';
// The give-back ratio: readers returned per crawl, per operator. Pure — handed a
// snapshot and a referral map, fetches nothing, so it is safe on a render path.
// Loads after the map it divides across.
require_once SNT_PATH . 'inc/machine-readers-giveback.php';
require_once SNT_PATH . 'inc/machine-readers-summary.php'; // v10.2.0: the one summary builder (tile route + ability).
require_once SNT_PATH . 'inc/machine-readers-daily.php'; // the daily series (series: "day") on the same summary.
require_once SNT_PATH . 'inc/machine-readers-ledger.php'; // 17.0.0: the crosstab and rights-cadence folds.
require_once SNT_PATH . 'inc/abilities-machine-readers-ledger.php'; // 17.0.0: get-machine-readers-crosstab + get-rights-reads.
require_once SNT_PATH . 'inc/rights-evidence-compose.php'; // 17.0.0: one record per crawler family per month, the pure half.
require_once SNT_PATH . 'inc/machine-readers-basis.php'; // the evidence basis of each attributed count (signed, verified, claimed, inferred, unmeasured).
require_once SNT_PATH . 'inc/machine-readers-basis-fold.php'; // the evidence fields over a window, for the summary and both leaves.
require_once SNT_PATH . 'inc/machine-readers-readers-model.php'; // who reads, and for what: the Machine readers view's readings.
require_once SNT_PATH . 'inc/machine-readers-evidence-model.php'; // how each count is known: the Reader evidence view's readings.
require_once SNT_PATH . 'inc/evidence-kit.php'; // the evidence strip, its legend, the basis chips.
require_once SNT_PATH . 'inc/evidence-paint-surface.php'; // the section painters' kit and classic surfaces.
require_once SNT_PATH . 'inc/evidence-paint-readers.php';
require_once SNT_PATH . 'inc/evidence-paint-actors.php';
require_once SNT_PATH . 'inc/evidence-paint-anomalies.php';
require_once SNT_PATH . 'inc/evidence-paint-reference.php';
require_once SNT_PATH . 'inc/evidence-paint-rights.php';
require_once SNT_PATH . 'inc/evidence-paint-charts.php'; // reads per day, verified-share bars (2026-10-11).
require_once SNT_PATH . 'inc/evidence-paint-tiles.php'; // Reader evidence tiles, movers, control tokens.
require_once SNT_PATH . 'inc/machine-readers-resume.php'; // The Résumé panel on Machine readers: reads per format (the sensor's resume surface), beside people who downloaded the PDF.
require_once SNT_PATH . 'inc/analytics-machine-views.php'; // S&N Analytics: Machine readers and Reader evidence, composed for both surfaces.
require_once SNT_PATH . 'inc/analytics-view-machine-readers.php';
require_once SNT_PATH . 'inc/analytics-view-reader-evidence.php';
require_once SNT_PATH . 'inc/rights-evidence-ledger.php';  // Unreleased: rights-signal history and record refresh, read-only.
require_once SNT_PATH . 'inc/rights-evidence-dry-run.php'; // Unreleased: compose from live reads, post nothing (shared with the pass).
require_once SNT_PATH . 'inc/rights-evidence-review.php';  // Unreleased: the review window and the holds (no fetch, no post).
require_once SNT_PATH . 'inc/rights-evidence-credited.php'; // Unreleased: credited train reads, the swing a record states, the read fault that holds.
require_once SNT_PATH . 'inc/rights-evidence-hold-by.php'; // Unreleased: who placed a hold (rule, worker, owner); only a rule's clears itself.
require_once SNT_PATH . 'inc/rights-evidence.php';         // 17.0.0: the daily pass that composes and posts it.
require_once SNT_PATH . 'inc/rights-evidence-post-now.php'; // Unreleased: send stored bytes (the pass and Post now); a 422 holds.
require_once SNT_PATH . 'inc/rights-evidence-retractions.php'; // Unreleased: the approved retraction text (pure data).
require_once SNT_PATH . 'inc/rights-evidence-retract.php';   // Unreleased: one signed retraction per click, POST /retract.
require_once SNT_PATH . 'inc/owner-token-cli.php';         // Unreleased: wp sn owner-token (WP-CLI only).
require_once SNT_PATH . 'inc/rights-evidence-cli.php';     // Unreleased: wp sn rights-evidence dry-run (WP-CLI only).
require_once SNT_PATH . 'inc/abilities-rights-evidence.php'; // 17.0.0: rights-evidence (read) + rights-evidence-now (rw).
require_once SNT_PATH . 'inc/machine-readers-render.php';
require_once SNT_PATH . 'inc/machine-readers-compose.php'; // v12.22.0: the leaf's arrangement, pure
// Crawler-family volume deltas as insight cards (R3). Loads AFTER the render
// module too: it reuses that lane's one "reads per family" aggregator. Pure
// detector plus one guarded fetch wrapper, no hooks, no side effects.
require_once SNT_PATH . 'inc/machine-readers-insights.php';
require_once SNT_PATH . 'inc/machine-readers-admin.php';
require_once SNT_PATH . 'inc/search-console-credential.php'; // R6b: the GSC service-account credential (storage + validation).
require_once SNT_PATH . 'inc/search-console-client.php';     // R6b: JWT grant + Search Console API reads.
require_once SNT_PATH . 'inc/search-console-store.php';
require_once SNT_PATH . 'inc/search-console-unanswered.php'; // Queries with impressions and no clicks: arithmetic over the synced query x page rows.
require_once SNT_PATH . 'inc/search-console-sync.php';      // R6b close: the scheduled daily sync (one producer with the button).
require_once SNT_PATH . 'inc/search-console-derive.php';    // Items 2+3: position drift + search interest by topic (derived, read-only).
require_once SNT_PATH . 'inc/search-console-crossexam.php';
require_once SNT_PATH . 'inc/search-console-coverage-history.php'; // one summary reading per weekly coverage run, capped at two years.
require_once SNT_PATH . 'inc/search-console-sitemaps.php'; // the sitemaps report, read at the end of the weekly coverage run.
require_once SNT_PATH . 'inc/search-console-index-watch.php'; // index_gap: a published note or page not indexed after 14 days.
require_once SNT_PATH . 'inc/search-console-requested.php'; // 2026-10-31: the owner's "requested" marks and the Check now live inspection.
require_once SNT_PATH . 'inc/search-console-indexing-live.php'; // 2026-10-22: the indexing guard (request list, stuck flag, publish check); stored reads only.
require_once SNT_PATH . 'inc/search-console-coverage.php';  // v13.63.0: weekly URL Inspection per post — the indexed-vs-unseen discriminator; stored, never live.  // R6b: GSC x crawler-ledger agreement check.
require_once SNT_PATH . 'inc/analytics-view-search.php';     // R6b: the Search analytics view (its own tab).      // R6b: the path-keyed rolling window the analytics views join against.
require_once SNT_PATH . 'inc/search-console-admin.php';      // R6b: Measurement -> Search Console leaf.

// RSS feed-request tracker. (v1.1.0–v6.20.0 this was inc/rss-plausible-tracker.php,
// migrated from a theme MU-plugin of the same name; the v1.1.0 MU-twin redeclare
// guard was removed in v6.20.1 — the migration completed at theme v8.2.1 and the
// plugin's own copy is demonstrably the live one.)
require_once SNT_PATH . 'inc/rss-feed-tracker.php';

// Analytics edge-Worker version readout (Monitoring → Analytics). Derives the
// Worker's /_sn/version URL from the collector base above (rss-feed-tracker's
// collector_url) and routes the probe through the shared SSRF guard, so it
// must load AFTER both — and before the Phase-3 guard, since its render
// consumer (inc/analytics-admin-render.php) is in this always-loaded prefix.
require_once SNT_PATH . 'inc/worker-version.php';

// Identity-salt window readout (v9.71.0): a passive date-window row in the
// analytics settings reference column, read from the SAME /_sn/version
// endpoint (worker v1.14.0+ adds the public "salt" object — dates + expiry
// times only, never salt values). Depends on worker-version's endpoint
// derivation + the shared SSRF guard, so it loads right after both.
require_once SNT_PATH . 'inc/analytics-salt-window.php';

// get-collector-status ability (v9.81.0): named invariants over the same
// /_sn/version payload (config bindings, salt window, version, cron freshness).
require_once SNT_PATH . 'inc/abilities-collector-status.php';
require_once SNT_PATH . 'inc/abilities-content-queue.php'; // 15.8.0: the content_queue read behind the SN Queue widget.
require_once SNT_PATH . 'inc/zenodo-client.php';   // 15.11.0: the Zenodo deposit API (bearer, two environments).
require_once SNT_PATH . 'inc/bing-webmaster.php';  // 16.2.0: Bing Webmaster Tools (the key, the daily sync, the stored reading).
require_once SNT_PATH . 'inc/bing-url-info.php';   // Bing's GetUrlInfo for the URLs Google has not indexed, weekly.
require_once SNT_PATH . 'inc/abilities-bing.php';  // 16.2.0: bing-search-performance.
require_once SNT_PATH . 'inc/analytics-view-search-bing.php'; // 16.2.0: the Bing panel of S&N Analytics › Search.
require_once SNT_PATH . 'inc/analytics-view-search-fit.php';  // 16.5.0: the query-fit band of S&N Analytics › Search.
require_once SNT_PATH . 'inc/typesafe-client.php';  // 16.3.0: TypeSafe Jev, one request, pure parser.
require_once SNT_PATH . 'inc/jev-notes.php';        // 16.3.0: the daily Jev pass over the notes.
require_once SNT_PATH . 'inc/jev-collision.php';    // 16.4.0: the collision gate and the lane map.
require_once SNT_PATH . 'inc/jev-query-fit.php';    // 16.5.0: query-to-page fit, weekly.
require_once SNT_PATH . 'inc/jev-meter.php';        // 16.6.0: the Jev meter, per feature per credit cycle.
require_once SNT_PATH . 'inc/jev-tells.php';        // 16.7.0: the anti-tell pass on drafts, and over the corpus on demand.
require_once SNT_PATH . 'inc/jev-tags.php';         // 16.8.0: tag fit, weekly.
require_once SNT_PATH . 'inc/abilities-jev.php';    // 16.3.0: jev-notes.
require_once SNT_PATH . 'inc/abilities-archive.php'; // 21.1.0: the Internet Archive run and state, the AI model-list state.
require_once SNT_PATH . 'inc/zenodo-records.php';  // 15.11.0: what a document's record is, the bundle, the deposit flow, the triggers.
require_once SNT_PATH . 'inc/abilities-zenodo.php'; // 15.11.0: zenodo-status on the read door.
require_once SNT_PATH . 'inc/cite-this.php';       // Cite this note: the APA and BibTeX the theme's cite line prints, and the Scholar head meta.

// Login defense panel: reads the sn_login_guard AE dataset + probes the
// sn-login-guard Worker status. Loads after analytics-api + ssrf-guard +
// worker-version (all its dependencies).
require_once SNT_PATH . 'inc/login-defense.php';
require_once SNT_PATH . 'inc/login-defense-gauges.php';
// Login defense analytics: the Analytics-dashboard Login defense view + renderers
// (reads the same query builders).
require_once SNT_PATH . 'inc/login-defense-analytics.php';

// ── Guard #3 (v1.3.0): function-redeclare defense ──────────────────
//
// Phase 3 moved og-image.php, reading-time.php, and notes-and-provenance.php
// from theme to plugin. If the theme still ships those files (i.e. user
// installed plugin v1.3.0 before theme v8.4.0), our require_once chain
// would PHP-fatal at parse time with "Cannot redeclare function." Bail
// with a clear admin notice instead of a white-screen-of-death.
$sn_phase3_theme_dir = get_template_directory();
$sn_phase3_retired   = array(
	$sn_phase3_theme_dir . '/inc/og-image.php',
	$sn_phase3_theme_dir . '/inc/reading-time.php',
	$sn_phase3_theme_dir . '/inc/notes-and-provenance.php',
);
foreach ( $sn_phase3_retired as $sn_phase3_legacy_file ) {
	if ( file_exists( $sn_phase3_legacy_file ) ) {
		add_action( 'admin_notices', function() use ( $sn_phase3_legacy_file ) {
			$rel = str_replace( ABSPATH, '', $sn_phase3_legacy_file );
			wp_admin_notice( '<strong>Signal &amp; Noise Tools v1.3.0:</strong> theme still ships <code>' . esc_html( $rel ) . '</code>. Update theme to v8.4.0+ first to avoid function-redeclare fatals. Plugin require chain skipped.', array( 'type' => 'error' ) );
		} );
		return; // Skip the require_once chain entirely.
	}
}
unset( $sn_phase3_theme_dir, $sn_phase3_retired, $sn_phase3_legacy_file );

require_once __DIR__ . '/inc/content-rendering-helpers.php';
require_once __DIR__ . '/inc/content-surfaces.php';
require_once __DIR__ . '/inc/generated-page-contract.php';  // v10.44.0: structural contract for engine-built page bodies, enforced at the write boundary
require_once __DIR__ . '/inc/page-sync-engine.php';   // v9.81.0: LIVE Now/Uses per-save dossier sync engine (split out of content-migrations)
require_once __DIR__ . '/inc/resume-sync-engine.php'; // v10.33.0: LIVE /resume per-save sync engine (structured doc → wp:html body, drift-proof)
require_once __DIR__ . '/inc/resume-page-description.php'; // /resume's description is the one résumé's first summary sentence (2026-11-12)
require_once __DIR__ . '/inc/content-migrations.php'; // spent one-shot seeds behind the master sentinel (sn_run_content_migrations)
require_once __DIR__ . '/inc/home-page-seed.php'; // seeds the front-page Page once (theme 14.3 renders its content)
require_once __DIR__ . '/inc/split-hero-migration.php'; // v10.36.0: split-hero one-shot (own hook — master sentinel is spent on live)
require_once __DIR__ . '/inc/services-hub-migration.php'; // the /services split, one time: four child pages, two hubs, the consulting topic
require_once __DIR__ . '/inc/mail-topic-senders.php'; // the contact form's topic addresses, mapped onto FluentSMTP's Google connection
require_once __DIR__ . '/inc/tag-consolidation.php';
require_once __DIR__ . '/inc/tag-consolidation-redirects.php'; // front end too (301 handler)
require_once __DIR__ . '/inc/tag-consolidation-admin.php';
// v8.10.0 Redirects arc (B1 + B2): general owner-authored redirect map + front-end
// 404 capture log. Load order is dependency-sensible — the store owns the shared
// path normalizer the 404 log reuses; the handler wires both onto template_redirect
// (front end too); the admin file renders the CRUD + 404 list.
require_once __DIR__ . '/inc/redirects-store.php';
require_once __DIR__ . '/inc/redirects-404-log.php';
require_once __DIR__ . '/inc/redirects-handler.php';
require_once __DIR__ . '/inc/redirects-admin.php';
require_once __DIR__ . '/inc/page-rename-redirects.php'; // 2026-10-24: a renamed or re-parented page records its old paths in the store (core skips hierarchical types)
require_once __DIR__ . '/inc/og-card-generator.php';
require_once __DIR__ . '/inc/og-card-provenance.php'; // v9.25.0: embed provenance in OG cards (machine-readability D2)
require_once __DIR__ . '/inc/reading-time.php';
// v13.97.2 (#1032): DISABLE_WP_CRON, so a visitor's pageview stops paying for
// cron. Required EARLY - `spawn_cron()` reads the constant during `init`, so
// anything later than plugin load is too late to matter. Safe only because
// Cloudways' Cron Optimizer already runs wp-cron.php every 5 minutes; see the
// file's docblock for the safety net if that ever goes away.
require_once __DIR__ . '/inc/wp-cron-offload.php';
require_once __DIR__ . '/inc/wp-update-integration.php';
require_once __DIR__ . '/inc/github-actions-api.php';
require_once __DIR__ . '/inc/deploy-history.php';
require_once __DIR__ . '/inc/deploy-workers.php'; // Deploy Status: five Cloudflare workers beside theme/plugin
require_once __DIR__ . '/inc/deploy-workers-seen.php'; // when the version probe first saw each worker's new version (its deploy time)
require_once __DIR__ . '/inc/api-rate-monitor.php';
require_once __DIR__ . '/inc/admin-tab-dashboard.php';
require_once __DIR__ . '/inc/desktop-mode-integration.php';
require_once __DIR__ . '/inc/desktop-mode-attention.php';
require_once __DIR__ . '/inc/desktop-mode-dropzone.php';
require_once __DIR__ . '/inc/ai-bootstrap.php';
require_once __DIR__ . '/inc/object-cache-groups.php'; // 2026-10-17: wp_ai_client is non-prefetchable under Object Cache Pro (its notice filled the error log).
require_once __DIR__ . '/inc/ai-cache-probe.php'; // v10.50.0: read-only http_response probe — the cache-token split the AI Client's TokenUsage DTO flattens away
require_once __DIR__ . '/inc/ai-tool-invocation-log.php';
require_once SNT_PATH . 'inc/ai-workspace-tools.php'; // A short list of read-only abilities declares itself to the Core AI plugin's AI Workspace (open_world false + meta['ai-workspace']). Declares only: admission is the AI plugin's switch.
require_once SNT_PATH . 'inc/ai-stats-provider.php'; // Search Console queries as a stats provider for the Core AI plugin's Content Gap Suggestions (wpai_stats_providers), after its own Jetpack provider.
require_once __DIR__ . '/inc/ai-copilot-spend.php'; // #1597, item 16: Copilot, agent and other AI calls priced from core's wp_ai_client_after_generate_result, buckets beside the cap
require_once __DIR__ . '/inc/ai-alt-text-suggest.php';   // primary: owns the shared SNT_AI_ALT_BASE_RULES — must load first
require_once __DIR__ . '/inc/ai-alt-inline-suggest.php'; // sibling: composes its prompt from that base
require_once __DIR__ . '/inc/emdash-scan.php'; // v10.50.0: prose-vs-structural em-dash classifier; feeds sn-scan 'emdash' + sn-apply 'emdash_replace'.
require_once __DIR__ . '/inc/ai-drift-phrase-suggest.php';
require_once __DIR__ . '/inc/ai-link-suggest.php'; // v7.4.0: unlinked-mention Suggest+Apply (mirrors drift machinery)
require_once __DIR__ . '/inc/ai-pair-suggest.php'; // v8.1.0: semantic-pair Suggest (link_opportunities; Apply rides ai-link-apply)
require_once __DIR__ . '/inc/ai-orphan-suggest.php';
require_once __DIR__ . '/inc/ai-excerpt.php';
require_once __DIR__ . '/inc/ai-tag-describe.php'; // v13.25.0: draft the one-sentence tag description in the house voice (few-shot from the v13.23.0 seed map); apply is separate + never clobbers
require_once __DIR__ . '/inc/ai-meta-description.php';
require_once __DIR__ . '/inc/ai-og-card-title.php';
require_once __DIR__ . '/inc/ai-ai-dedupe.php';
require_once __DIR__ . '/inc/ai-tts-outside-signed-region.php'; // 2026-12-16: the AI plugin's Text to Speech player is placed before the post-content element, outside the signed region
require_once __DIR__ . '/inc/ai-official-generators.php'; // excerpt and meta description: the official generators, S&N's voice and storage attached
require_once __DIR__ . '/inc/ai-official-complement.php'; // the official AI plugin, trimmed where a surface skips review or doubles a link
require_once __DIR__ . '/inc/block-fingerprint-engine.php'; // v7.7.1: shared fingerprint locate/replace/sanitize/apply engine behind both surfaces below.
require_once __DIR__ . '/inc/pattern-adoption-detect.php';
require_once __DIR__ . '/inc/pattern-adoption-suggest.php';
require_once __DIR__ . '/inc/pattern-adoption-apply.php';
require_once __DIR__ . '/inc/pattern-adoption-admin.php';
require_once __DIR__ . '/inc/integrity-trust-admin.php';   // v10.47.0: Integrity → Trust checks
require_once __DIR__ . '/inc/block-migrations-detect.php';
require_once __DIR__ . '/inc/block-migrations-suggest.php';
require_once __DIR__ . '/inc/block-migrations-apply.php';
require_once __DIR__ . '/inc/block-migrations-admin.php';
require_once __DIR__ . '/inc/abilities-block-migrations.php';
require_once __DIR__ . '/inc/corpus-integrity-scan.php';       // v11.4.0: three deterministic content-integrity checks (duplication / splice artifacts / date coherence) born from the 2026-08-14 hand audit.
require_once __DIR__ . '/inc/settle-cron-cleanup.php';  // v13.87.2: clears the retired snt_cf_settle_manual_purge events left by v13.87.1, which would otherwise surface as orphaned cron.
require_once __DIR__ . '/inc/ipv6-criterion-store.php';  // v13.91.0: the criterion stored daily, so the watch reading it costs an option read rather than an uncached analytics query.
require_once __DIR__ . '/inc/watches.php';  // v13.90.0: the things that come due later. Silent until ripe; state-tested where a state exists, dated only where nothing can be measured.
require_once __DIR__ . '/inc/health-check-gsc-history.php';  // v13.89.0: the GSC sync firing while its history stops growing — the half cron_health cannot see.
require_once __DIR__ . '/inc/abilities-cache-freshness.php';  // v13.92.0: the cache verdict finally has a machine reader — six releases were verified by asking a human to read a widget.
require_once __DIR__ . '/inc/abilities-edge-errors.php'; // 18.0.0: the 5xx rollup on its own, so a phone can read it without the perimeter.
require_once __DIR__ . '/inc/abilities-cloudflare-status.php'; // 14.9.0: the Cloudflare monitor on the read door (token, zone, firewall).
require_once __DIR__ . '/inc/abilities-edge-sampling-probe.php'; // 17.9.2: live sampling + requestSource probe for #1002.
require_once __DIR__ . '/inc/abilities-keyring-status.php';    // 15.2.0: every credential's source and verdict on the read door; never a value.
require_once __DIR__ . '/inc/watch-remedies.php';  // who acts on a ripe watch, its state key, and the finding an agent stored for it.
require_once __DIR__ . '/inc/abilities-watch-finding.php';  // signal-noise/watch-finding-set: the one write an agent has on a watch (text only).
require_once __DIR__ . '/inc/abilities-watches.php';  // v13.90.0: the watch registry's agent reader — the brief mails it to a human, this answers "what is outstanding?".
require_once __DIR__ . '/inc/abilities-shape-stability.php';  // v13.88.0: the shape ledger's FIRST reader. It had a writer since v13.85.0 and sn_shape_stability() was called only from tests.
require_once __DIR__ . '/inc/abilities-purge-verification-log.php';  // v13.86.0: the purge-verification trail IN ROWS. The log had two render surfaces and no agent reader, so "the stale count is climbing — what do those probes share?" needed a screenshot and a guess.
require_once __DIR__ . '/inc/abilities-corpus-integrity.php';  // v11.4.0: the readonly corpus-integrity-scan ability over the module above.
require_once __DIR__ . '/inc/corpus-inspect.php';      // v10.6.0: read-only corpus inspection impls (duplicate scan, listing, bounded content fetch)
require_once __DIR__ . '/inc/abilities-corpus.php';    // v10.6.0: 3 abilities (duplicate-body-scan, list-posts, get-post-content) — sn read door only
require_once __DIR__ . '/inc/abilities-sn-posts.php';      // v10.26.0: MCP consolidation — sn_posts, absorbs list-posts + get-post-content (both stay live)
require_once __DIR__ . '/inc/abilities-sn-site-facts.php'; // v10.26.0: MCP consolidation — sn_site_facts, absorbs 10 of 11 site-facts reads (get-design-system-summary retired, not absorbed)
require_once __DIR__ . '/inc/abilities-sn-status.php';  // v13.1.0: read-door coherence — sectioned batch over the ten narrow status reads (new-alongside-old; needs sn-site-facts' dispatcher above)
require_once __DIR__ . '/inc/forms-spam.php'; // content spam rules on AllTerrain Forms' verdict filter, plus the sweep abilities
require_once __DIR__ . '/inc/forms-blocked-tally.php'; // the contact form's blocked attempts, counted per guard per day (Integrity › Reports)
require_once __DIR__ . '/inc/feed-utm.php'; // RSS/Atom item links carry utm_source=rss so feed click-throughs show as visits
require_once __DIR__ . '/inc/feed-subscribers.php'; // feed reach: subscriber counts aggregators report in their fetcher UA, a ceiling
require_once __DIR__ . '/inc/feed-opens.php'; // feed reach: a no-cookie 1x1 in each notes feed item counts opens in a feed reader, a floor
require_once __DIR__ . '/inc/feed-full-text.php'; // the notes feed carries the full note in content:encoded, made safe for readers
require_once __DIR__ . '/inc/north-star.php'; // the north star: weekly engaged readers + its supporting metrics, one read ability
require_once __DIR__ . '/inc/provenance-doi-line.php'; // 2026-10-21: the DOI downloads line on /provenance, from the north star's Zenodo snapshots
require_once __DIR__ . '/inc/abilities-sn-metrics.php'; // v13.1.0: read-door coherence — sectioned batch over the three readership reads (same pattern, same dispatcher)
require_once __DIR__ . '/inc/sn-scan-adapters.php';    // v10.29.0: MCP consolidation session 4 — six per-scan_type adapters behind sn_scan (needs corpus-inspect.php, ml-cousins.php, ml-candidates.php, health-checks.php — all required below; constants/functions resolve at call time, not require time)
require_once __DIR__ . '/inc/sn-scan-anchor-violations.php'; // v10.58.0: scan_type "anchor_violations" — two binary link rules (anchor==sentence, link-in-heading); detector + adapter, own file per the emdash-scanner precedent
require_once __DIR__ . '/inc/editorial-conventions-detect.php'; // v14.7.0: house-convention drift detector, shared by sn-validate (body) and sn-scan (editorial_conventions); reads the THEME's registry
require_once __DIR__ . '/inc/sn-scan-editorial-conventions.php'; // v14.7.0: scan_type "editorial_conventions" — own file per the two above
require_once __DIR__ . '/inc/sn-scan-search-disagreement.php'; // v13.57.0: scan_type "search_disagreement" — TF-IDF <-> Search Console (weave Phase 3), own file per the anchor-violations precedent
require_once __DIR__ . '/inc/sn-scan-detectors.php';  // v13.6.0: sn_scan detector registry — names the rules behind each scan_type so an empty candidates[] is readable (pattern_adoption's zero means the corpus has no quote/list blocks, not that nothing is registered)
require_once __DIR__ . '/inc/sn-scan-telemetry.php'; // v10.60.0: per-scan_type run telemetry — metrics builder (pure) + sn_scan_completed listener + sn_scan_run table; the ability itself stays zero-writes (observer split)
require_once __DIR__ . '/inc/abilities-sn-scan.php';   // v10.29.0: MCP consolidation session 4 — sn_scan, absorbs block-migrations-scan + pattern-adoption-scan + duplicate-body-scan + near-duplicate-scan + link-candidates, plus new orphan_media
require_once __DIR__ . '/inc/abilities-update-post-surfaces.php'; // v10.7.0: reviewed-text write for excerpt/meta-desc/OG title — rw door
require_once __DIR__ . '/inc/ml-kernel.php';           // v10.15.0: pure ML primitives (tokenizer, tf-idf, cosine, bm25, graph signals) — zero WP calls
require_once __DIR__ . '/inc/ml-pipelines.php';        // v10.15.0: filterable slug=>callable pipeline registry + dispatcher over the kernel
require_once __DIR__ . '/inc/ml-artifacts.php';        // v10.15.0: corpus build (per-post related meta + cron/publish triggers) + the contract reader (needs corpus-inspect.php above)
require_once __DIR__ . '/inc/ml-related-purge.php';    // 2026-10-13: after a related rebuild, purge the notes whose "More on this" changed
// 15.5.0 (WebMCP bridge v2, arc one): after the artifacts, whose hooks and reader they use.
require_once __DIR__ . '/inc/ml-related-manifest.php';
require_once __DIR__ . '/inc/site-map-json.php';
require_once __DIR__ . '/inc/agent-tools.php';         // 15.6.0: every tool an agent can call, by door; the bridge's half of the model.
require_once __DIR__ . '/inc/agent-tools-admin.php';   // 15.6.0: AI › Agent tools, classic.
require_once __DIR__ . '/inc/public-text-core.php'; // core's search and Footnotes block read what a post's page holds now
require_once __DIR__ . '/inc/notes-search-ranking.php'; // v14.0.0: notes search ranked by the kernel (reads the search index ml-artifacts writes; shapes the theme's /notes/?s= query via posts_clauses; snippet via sn_notes_search_snippet)
require_once __DIR__ . '/inc/note-dossier.php';            // v13.100.0: the note dossier vocabulary + composer (needs nothing at load)
require_once __DIR__ . '/inc/note-dossier-trust.php';      // trust: ledger record, signer, citations, the re-check (readers guarded)
require_once __DIR__ . '/inc/note-dossier-numbers.php';    // numbers: analytics window, Search Console, machine reads
require_once __DIR__ . '/inc/note-dossier-publish-window.php'; // numbers: the publish window ("First hour"), read on open
require_once __DIR__ . '/inc/note-dossier-state.php';      // state: edge verdict, coverage, sitemap, schedule
require_once __DIR__ . '/inc/note-dossier-editorial.php';  // editorial: tags, reading time, words, excerpt, related
require_once __DIR__ . '/inc/ml-related-render.php';   // v10.15.0: reader-facing "Related notes" aside (the_content @20, zero JS, render-time stylesheet)
require_once __DIR__ . '/inc/ml-embeddings.php';        // item 8 slice 1: SHADOW semantic vectors — nothing the site serves changes
require_once __DIR__ . '/inc/ml-embeddings-compare.php'; // item 8 slice 1: the TF-IDF vs embeddings instrument (measure before adopting)
require_once __DIR__ . '/inc/ml-cousins.php';          // v10.16.0: near-duplicate cousin pairs (kernel cosine over the corpus walk, needs ml-pipelines + corpus-inspect above) — ML pipeline #2
require_once __DIR__ . '/inc/ml-draft-echoes.php';     // v10.77.0: draft-time echoes — one draft vs the corpus, editor-side read only (needs ml-cousins above for the shared threshold bounds)
require_once __DIR__ . '/inc/ml-link-isolation.php';   // v10.83.0: link isolation — published notes nothing links to (corpus link graph; needs corpus-inspect above) — ML pipeline #8
require_once __DIR__ . '/inc/ml-drift.php';            // v11.2.0: corpus drift — per-term vocabulary movement across years (needs ml-kernel + corpus-inspect above) — ML pipeline #9, writer-facing only
require_once __DIR__ . '/inc/ml-drift-admin.php';      // v11.2.0: the Vocabulary leaf (Content tab) — the drift mirror's ONLY surface
require_once __DIR__ . '/inc/abilities-reader-anomalies.php'; // v13.76.0: read-door ability for the pipeline below.
require_once __DIR__ . '/inc/ml-reader-anomalies.php';
require_once __DIR__ . '/inc/ml-reader-anomalies-split.php'; // the verified/unverified series and the co-movement rule.
require_once __DIR__ . '/inc/analytics-live-surge.php';
require_once __DIR__ . '/inc/abilities-live-now.php'; // 23.2.0: the read-door ability over the live answer // 23.2.0: is right now unusual? the live slot log and its robust z
require_once __DIR__ . '/inc/ml-reader-anomalies-health.php'; // v13.76.0: its Site Health surface. // v13.76.0: reader anomalies — machine-reader volume/shape deviations through the analytics signal engine — ML pipeline #11
require_once __DIR__ . '/inc/ml-paths.php';            // v11.3.0: reading paths — the chain one post sits on (reads ml-artifacts' additive path field) — ML pipeline #10
require_once __DIR__ . '/inc/ml-paths-render.php';     // v11.3.0: [sn_reading_path] — plugin owns the renderer, the THEME places it (single.html)
require_once __DIR__ . '/inc/ml-candidates.php';       // v10.17.0: keyword + link candidate generators (needs ml-pipelines, ml-artifacts + corpus-inspect above) — ML pipeline #3
require_once __DIR__ . '/inc/ai-maturity-page.php'; // v10.10.0: [sn_ai_maturity] public explainer (third maturity sibling; leak-proof by test contract)
require_once __DIR__ . '/inc/maturity-roadmap-merge.php'; // roadmap board: the three-way merge that lets code and MCP edits both land
require_once __DIR__ . '/inc/maturity-roadmap-shortcode.php'; // [sn_maturity_roadmap]: the HUB-WIDE roadmap (done/planned/considering across every maturity family), same static-data + filter-seam + leak-proof pattern, own front stylesheet
require_once __DIR__ . '/inc/machine-maturity-page.php'; // v10.11.0: [sn_machine_maturity] — how machines read the site
require_once __DIR__ . '/inc/ops-maturity-page.php';     // v10.11.0: [sn_ops_maturity] — how the site runs itself
require_once __DIR__ . '/inc/a11y-maturity-page.php';    // v10.11.0: [sn_a11y_maturity] — the /accessibility/ claims in the family skeleton
require_once __DIR__ . '/inc/maturity-index-page.php';   // v10.11.0: [sn_maturity_index] — the family hub for /maturity/
require_once __DIR__ . '/inc/maturity-layout.php';         // 2026-10-06: the maturity pages on the page track, spec-sheet bands
require_once __DIR__ . '/inc/legacy-page-redirects.php'; // v10.12.0: the one 404-only 301 map of old page paths (the maturity family's, then 2026-10 Search Console paths)
require_once __DIR__ . '/inc/ml-maturity-page.php';       // v10.18.0: [sn_ml_maturity] — the ML-kernel explainer (three never badges; leak-proof by test contract)
require_once __DIR__ . '/inc/ml-candidates-ui.php';       // v10.19.0: editor buttons for keyword/link candidates (pure kernel — no AI gate; posts only)
require_once __DIR__ . '/inc/ml-cadence.php';             // v10.22.0: cadence flags (publish + cron rhythm deviations — ML pipeline #5)
require_once __DIR__ . '/inc/colophon-page.php';             // v10.13.0: [sn_colophon] — the colophon moves from theme template to CMS (theme stays frozen)
require_once __DIR__ . '/inc/colophon-front.php';            // 2026-10-06: the colophon's stylesheet and its one real record
require_once __DIR__ . '/inc/abilities-provenance.php'; // v9.78.0: anchor-status + anchor-sweep
require_once __DIR__ . '/inc/login-hide.php';
require_once __DIR__ . '/inc/login-guard-routes.php'; // 2026-10-18: saving the Login URL moves the sn-login-guard routes; a save the guard cannot confirm is refused.
require_once __DIR__ . '/inc/login-door-leak-check.php'; // 2026-10-18: daily check that no public page publishes the login address.
require_once __DIR__ . '/inc/csp-hash-parts.php'; // 2026-10-18: hashing, extraction and header parsing for the strict-CSP check.
require_once __DIR__ . '/inc/csp-hash-check.php'; // 2026-10-18: daily check that the strict script-src pins every inline script's hash.
require_once __DIR__ . '/inc/analytics-ingest-canary.php'; // 2026-11-21: hourly own-tool pageview so the ingest check tells a quiet day from a dead collector.
require_once __DIR__ . '/inc/csp-hash-health.php'; // 2026-10-18: the csp_hashes watch and its Site Health test.
require_once __DIR__ . '/inc/csp-lax-marker.php'; // 2026-10-20: X-SN-CSP: lax on responses the strict CSP must leave loose.
require_once __DIR__ . '/inc/security-watches.php'; // 2026-10-18: app passwords, admin 2FA coverage, guard route drift (observe, never enforce).
require_once __DIR__ . '/inc/security-public-username.php'; // 2026-10-18: watch + Site Health test: is an administrator's login username published as their author slug?
require_once __DIR__ . '/inc/file-integrity.php'; // 2026-10-18: daily read-only compare of core and wordpress.org plugins with their checksums.
require_once __DIR__ . '/inc/file-integrity-plugins.php';
require_once __DIR__ . '/inc/file-integrity-watch.php';
require_once __DIR__ . '/inc/seo-schema.php';
require_once __DIR__ . '/inc/discography-store.php';   // v4.13.0: Music Identity — normalized release store (cron is sole writer)
require_once __DIR__ . '/inc/muso-api.php';            // v4.13.0: Music Identity — Muso public credits client + album grouper
require_once __DIR__ . '/inc/spotify-api.php';         // v4.13.0: Music Identity — Spotify album resolver (track id → album)
require_once __DIR__ . '/inc/discography-sync.php';    // v4.13.0: Music Identity — cron sync orchestrator + sn_discography_entries filter
require_once __DIR__ . '/inc/discography-notes.php';   // Owner notes on releases (EN/ES), e.g. the Richter stage-manager line; merged at sn_discography_entries
require_once __DIR__ . '/inc/seo-schema-music.php';    // v4.13.0: Music Identity — MusicAlbum/MusicRecording JSON-LD on /music
require_once __DIR__ . '/inc/music-featured.php';      // v4.14.0: settings-driven featured release (sn_music_featured filter)
require_once __DIR__ . '/inc/post-settings.php';
require_once SNT_PATH . 'inc/entity-fields.php'; // The post-settings and Spanish pair meta as read-only fields in core 7.2's Entity Fields API (wp_entity_fields_api_init).
require_once __DIR__ . '/inc/pillar-meta-seed.php'; // v9.79.1: one-time flag+designation seed for the three known essays
require_once __DIR__ . '/inc/post-evergreen.php'; // v8.11.0 (B5): evergreen flag accessor + Posts list column
require_once __DIR__ . '/inc/sitemap.php';
require_once __DIR__ . '/inc/sitemap-redirect.php';
require_once __DIR__ . '/inc/indexnow.php';
require_once __DIR__ . '/inc/websub.php';            // v6.17.0 (D4): WebSub publisher ping (feed-reader push; counterpart to IndexNow)
require_once __DIR__ . '/inc/archive-push-status.php'; // 20.8.0: the unresolved archive failures and the watch that reads them
require_once __DIR__ . '/inc/archive-push.php';      // 20.8.0: a note's first publish is pushed to the Internet Archive (Save Page Now)
require_once __DIR__ . '/inc/archive-push-existing.php'; // 21.1.0: the owner-started run over notes that predate the keys.
require_once __DIR__ . '/inc/archive-push-confirm.php'; // hourly: the Archive's own outcome for each request (captured, failed).
require_once __DIR__ . '/inc/archive-push-admin.php'; // 21.1.0: its fieldset on the classic Tools > Provenance page.
require_once __DIR__ . '/inc/ability-run-client.php';   // v7.7.2: annotation-derived verb map + shared run-path JS client.
require_once __DIR__ . '/inc/abilities-rate-gate.php';  // v10.34.0: per-user courtesy throttle for expensive abilities (native run-route has no rate limit of its own).
require_once __DIR__ . '/inc/abilities-lifecycle-guard.php'; // v10.38.0: WP 7.1 forward-compat — rw kill switch + telemetry/audit on core's ability lifecycle hooks (inert pre-7.1).
require_once __DIR__ . '/inc/abilities-registration.php';
require_once SNT_PATH . 'inc/abilities-analytics.php';  // v6.1.0: read-only analytics Abilities
require_once SNT_PATH . 'inc/abilities-analytics-sections.php'; // sn-metrics' analytics sections and analytics_query (hidden abilities)
require_once SNT_PATH . 'inc/abilities-login-defense.php';  // v12.11.0: read-only IPv6-criterion gauge (wp-admin only until now)
require_once SNT_PATH . 'inc/analytics-rows.php';           // analytics rows, the pure half: validation, the path allowlist, the hostname rule.
require_once SNT_PATH . 'inc/analytics-rows-fetch.php';     // analytics rows, the read half: the stored daily and dims tables.
require_once SNT_PATH . 'inc/analytics-rows-events.php';    // 2026-11-01: the rows read beyond the rollups: Analytics Engine, about 90 days.
require_once SNT_PATH . 'inc/analytics-rows-unmatched.php';  // 2026-10-29: the local "(unmatched)" breakdown, by cleaned path.
require_once SNT_PATH . 'inc/abilities-analytics-rows.php'; // signal-noise/analytics-rows and its remote twin (contract 15).
require_once SNT_PATH . 'inc/analytics-fields.php';         // 2026-11-01: the analytics fields read and its remote twin (contract 26).
require_once SNT_PATH . 'inc/analytics-sessions-list.php';  // 2026-11-01: sessions one by one, the Sessions tab's unit (the tab's list and both doors).
require_once SNT_PATH . 'inc/analytics-rows-sessions.php';  // 2026-11-01: entry, exit and returning in the rows read, from those sessions.
require_once SNT_PATH . 'inc/abilities-analytics-sessions.php'; // 2026-11-01: the sessions read and its remote twin (contract 28).
require_once SNT_PATH . 'inc/abilities-remote-analytics.php'; // R3 §3D Increment 1: remote-scoped analytics ability, off the MCP allowlists by design.
require_once SNT_PATH . 'inc/abilities-remote-set.php'; // R3 §3D Increment 2: the remote set widens 1 -> 8, same isolation pattern applied to seven more twins.
require_once __DIR__ . '/inc/migrate-orphan-options.php';  // v5.0.0: one-time orphan-option cleanup
require_once __DIR__ . '/inc/command-palette.php';
require_once __DIR__ . '/inc/pre-publish-gate.php';      // v4.11.0: editor pre-publish advisory gate (client-side, no AI)
require_once __DIR__ . '/inc/editor-change-label.php';   // 2026-12-17: an editor save that changes published signed text is held for a change label
require_once __DIR__ . '/inc/editor-change-label-style.php'; // 2026-12-17: style marks (em dashes, tells, banned phrases, British spellings) for the lines a held save adds
require_once __DIR__ . '/inc/editor-change-label-excerpt.php'; // 2026-12-17: the dialog shows the part of a long line around the change
require_once SNT_PATH . 'inc/cron-dashboard.php';
require_once SNT_PATH . 'inc/cron-history.php';
require_once SNT_PATH . 'inc/cron-dashboard-admin.php';
require_once SNT_PATH . 'inc/webhooks.php';
require_once SNT_PATH . 'inc/webhooks-admin.php';
require_once SNT_PATH . 'inc/uptime-heartbeat-removal.php'; // v12.19.0: one-shot janitor for the REMOVED push heartbeat — unschedules the live sn_uptime_kuma_heartbeat event and drops its two settings keys. Delete once every install has upgraded past 12.19.0.
require_once SNT_PATH . 'inc/uptime-status.php';
require_once SNT_PATH . 'inc/spend-watch.php'; // v10.75.0: Actions minutes + AI spend as owner-only health signals (never estimated)        // v8.2.0: Better Stack status data layer + ability + field/mount helpers (v8.3.0: + 30d availability)
require_once SNT_PATH . 'inc/uptime-status-widget.php'; // v8.3.0: Uptime section of the home widget (S&N Health then, the Signal & Noise box in inc/dash-widget.php since 11.30.0) + panel assets
require_once SNT_PATH . 'inc/admin-heartbeat.php';
require_once SNT_PATH . 'inc/insights-generation-budget.php'; // v13.20.6: gives the Insights generation adaptive thinking + an effort level (Claude 5) so thinking is DEMAND-bounded, plus ceiling + timeout headroom; passed through the AI Client as options of the one call in snt_insights_call_ai()
require_once SNT_PATH . 'inc/insights.php';
require_once SNT_PATH . 'inc/insights-narration.php';
require_once SNT_PATH . 'inc/narration-cron-cleanup.php'; // v9.5.0: one-time clear of the weekly-digest cron orphaned when R2 retired the scheduler
require_once SNT_PATH . 'inc/insights-admin.php';
require_once SNT_PATH . 'inc/health-probe-classify.php'; // shared bot-challenge classifier (used by both health probes below)
require_once SNT_PATH . 'inc/health-check-surfaces.php'; // v11.13.0: which surface owns each check — Health is defects only
require_once SNT_PATH . 'inc/health-checks.php';
require_once SNT_PATH . 'inc/health-drift-verdict-cache.php'; // v12.23.1: drift verdicts survive the plugin-update cache flush that was re-paying them.
require_once SNT_PATH . 'inc/health-scan-cron.php'; // v12.23.0: the scan finally has a schedule — daily 08:00 UTC, derived in that file's docblock.
require_once SNT_PATH . 'inc/health-scan-history.php'; // v12.23.0: a daily verdict with no memory cannot say whether it is getting better.
require_once SNT_PATH . 'inc/sn-validate-checks.php';       // v10.30.0: MCP consolidation session 5 — sn_validate deterministic checks, part 1 (excerpt/meta_description/og_card_title/note_summary/tags); needs SNT_SURFACES_FIELD_CAPS + SNT_AI_*_SYSTEM constants + word-count.php, all loaded above — functions resolve at call time, not require time
require_once SNT_PATH . 'inc/sn-validate-checks-media.php'; // v10.30.0: MCP consolidation session 5 — sn_validate deterministic checks, part 2 (alt_text/links/body/brand_voice); needs health-checks.php's sn_health_drift_time_patterns() + sn_health_contains_note_link(), both loaded above
require_once SNT_PATH . 'inc/abilities-sn-validate.php';    // v10.30.0: MCP consolidation session 5 — signal-noise/sn-validate, the consolidated read-door validation tool
require_once SNT_PATH . 'inc/abilities-sn-apply.php';    // signal-noise/sn-apply, the consolidated write tool. This is now the LOADER for the whole family: it requires inc/sn-apply/*.php in the order the bootstrap used to, so the 13 sibling require_once lines that stood here are gone. The public path is unchanged.
require_once SNT_PATH . 'inc/health-summary.php'; // v7.0.0: shared scan-summary accessors (finding total + ranked flagged checks): glance card, attention strip, Signal & Noise home widget
require_once SNT_PATH . 'inc/health-external-links.php'; // D1 (v6.13.0): 7th check — external link-rot (off-host cited sources)
require_once SNT_PATH . 'inc/health-link-opportunities.php'; // v8.1.0: advisory check — semantic pairs that should link (C2 approach C)
require_once SNT_PATH . 'inc/health-edge-workers.php'; // 8th check (v6.49.0): owned-Worker reachability + login-guard denylist freshness
require_once SNT_PATH . 'inc/health-analytics-integrity.php'; // 12th check (v9.65.0): reader of the never-invert sn_analytics_integrity_alert (Phase A P0.4 closed for real)
require_once SNT_PATH . 'inc/health-check-roadmap-drift.php'; // 21st check (v12.6.0): roadmap board merge conflicts between code and sn_apply's override
require_once SNT_PATH . 'inc/health-check-tag-hygiene.php'; // 22nd check (v13.24.0): tag hygiene — undescribed + zero-post tags (advisory, worklist)
require_once SNT_PATH . 'inc/provenance-integrity.php'; // 13th check (v9.80.0): server-side provenance integrity sweep (triangle self-check over the anchored-Note fleet) + readonly status ability
// v10.83.0: the Health tab's IA split into three render modules — family
// grouping data, the collapsed passing disclosure, and report-only payloads
// (contrast_tokens' pair table, previously invisible in admin). Required
// BEFORE the tab that calls them.
require_once SNT_PATH . 'inc/plugin-registry-probe.php'; // v13.96.6 (#1026): records an empty /wp/v2/plugins served with a 200 - the poisoning is transient and a scheduled check alone would miss it
require_once SNT_PATH . 'inc/health-check-wp-cron-request-path.php'; // 24th check (v13.97.4): cron still spawned in-request - invisible in cron_disabled_constant, which is a problem flag rather than the constant's value
require_once SNT_PATH . 'inc/health-check-breeze-active.php'; // 2026-10-14: a second page cache (Breeze) in front of the origin; the Cloudflare edge is the only one
require_once SNT_PATH . 'inc/health-check-search-titles.php'; // 28th check (15.9.0): notes whose title tag is the aphorism alone; the Search Console pressure test's gap, kept from reopening.
require_once SNT_PATH . 'inc/health-check-jev-notes.php'; // 30th check (16.3.0): notes Jev would not search for.
require_once SNT_PATH . 'inc/health-check-jev-tags.php';  // 31st check (16.8.0): tags Jev reads as not fitting.
require_once SNT_PATH . 'inc/health-check-zenodo-doi.php'; // 29th check (15.11.0): confirmed documents without a production DOI.
require_once SNT_PATH . 'inc/health-check-plugin-registry.php'; // 23rd check (v13.96.6): active_plugins vs get_plugins() - a stale object cache reports "no plugins installed" with a 200
require_once SNT_PATH . 'inc/health-check-families.php';
require_once SNT_PATH . 'inc/health-render-findings.php';
require_once SNT_PATH . 'inc/health-render-passing.php';
require_once SNT_PATH . 'inc/health-render-contrast.php';
require_once SNT_PATH . 'inc/health-render-motion.php';
require_once SNT_PATH . 'inc/health-render-reports.php';
require_once SNT_PATH . 'inc/health-checks-admin.php';
require_once SNT_PATH . 'inc/plugin-footprint.php'; // plugin-directory footprint diagnostic (Site Health) + the one-time legacy-deploy-file janitor (admin_init, once per SNT_VERSION)
require_once SNT_PATH . 'inc/http-diagnostics.php'; // admin-request HTTP-call diagnosis (Site Health) — names the outbound wp_remote_* calls behind slow wp-admin page loads
require_once SNT_PATH . 'inc/scheduled-actions-health.php'; // Action Scheduler backlog diagnostic (Site Health) — observes the third-party queue table whose dispatch-gate COUNT taxes every page load
require_once SNT_PATH . 'inc/audit-log.php';
require_once SNT_PATH . 'inc/login-auth-outcomes.php';
require_once SNT_PATH . 'inc/audit-log-admin.php';
require_once SNT_PATH . 'inc/audit-log-export.php';  // v4.10.0: CSV/JSON export (download + ability impl)
require_once SNT_PATH . 'inc/security-digest.php';   // v7.2.0: weekly security-digest email (LLAR A2) — deterministic, opt-in default OFF
require_once SNT_PATH . 'inc/morning-brief.php';     // R6a: daily Operations brief over health, cron, uptime, deploys + drift
require_once SNT_PATH . 'inc/alerts.php';            // Unreleased: what counts as a spike or a break, and the email (pure)
require_once SNT_PATH . 'inc/alerts-automated.php';  // Unreleased: how much of a spiking path the beacon score marks likely automated (inferred, never subtracted)
require_once SNT_PATH . 'inc/alerts-cron.php';       // Unreleased: the hourly evaluation over stored rows; mails once per alert per day
require_once SNT_PATH . 'inc/alerts-watch.php';      // Unreleased: the alerts_fired watch, the agent-readable twin of the email
require_once SNT_PATH . 'inc/alerts-notice.php';     // Unreleased: the alert headline for the app (wp.os.notify), and its REST read
require_once SNT_PATH . 'inc/hn-mentions.php';       // Unreleased: Hacker News stories for this site, read hourly inside the alert run
require_once SNT_PATH . 'inc/scheduled-reads.php';   // R6a: daily read-door-only ability runs with a capped outcome history
require_once SNT_PATH . 'inc/privacy-exporters.php'; // v4.10.0: GDPR exporter/eraser + suggested privacy policy text
require_once SNT_PATH . 'inc/speculation-rules.php'; // v4.10.0: Speculation Rules tuning (prerender/moderate, or core's own default)

// Settings migration: seed legacy values once per environment.
// register_activation_hook fires only on WP-upgrader-driven activations;
// the admin_init handler covers SSH-based git-checkout deploys.
register_activation_hook( __FILE__, 'sn_settings_seed_legacy_values' );
// 15.3.4: the plugin's cron events leave with the plugin (Plugin Handbook, Cron).
require_once SNT_PATH . 'inc/cron-lifecycle.php';
register_deactivation_hook( __FILE__, 'sn_cron_deactivate' );
add_action( 'admin_init', 'sn_settings_lazy_migration_check' );
