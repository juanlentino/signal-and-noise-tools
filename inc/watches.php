<?php
/**
 * Signal & Noise Tools — watches: the things that come due later.
 *
 * WHY THIS IS NOT A ROUTINE. Owner, 2026-09-04: *"Can we make the future dated
 * things durable like a routine or something?"* A routine fires on a clock
 * whether or not it has anything to say, and a daily message that usually says
 * "nothing yet" trains its reader to stop opening it. That is the same failure
 * as a diagnostic that moves when you press a button: the signal stops being
 * about the subject.
 *
 * So a watch is SILENT until it is ripe, and it ripens on a STATE wherever a
 * state exists — a date only where nothing can be measured. The difference
 * matters: "check the shape ledger on Sept 10" is a reminder someone has to
 * honour, while "the shape ledger reports settled" is a fact the site can
 * notice on its own. The same distinction replaced a scheduled reminder with
 * the shape ledger in the first place (v13.84.0), and replaced "check the drift
 * watch tomorrow" with a health check (v13.89.0).
 *
 * A DATE ALONE IS THE WEAK FORM, kept only where there is nothing to test: a
 * re-read of a number that will not announce itself. Those carry `date_only`
 * so a reader can see which kind it is looking at.
 *
 * @package SignalNoiseTools
 * @since   13.90.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 17.8.1: the adapter's first release as an installable plugin.
if ( ! defined( 'SNT_MCP_ADAPTER_MIN' ) ) {
	define( 'SNT_MCP_ADAPTER_MIN', '0.7.0' );
}

/**
 * Every registered watch.
 *
 * Each row: id, label, why (what acting on it means), read (where to look),
 * date_only (bool), due (Y-m-d or ''), and `ripe` — a callable ( $watch, $now )
 * returning array{ripe:bool,note:string}. A callable that cannot answer returns
 * ripe:false with a note saying so; an unreadable watch is never ripe, on the
 * same rule the rest of this codebase keeps — absence of evidence is not a
 * finding.
 *
 * @return array<int,array<string,mixed>>
 */
function snt_watches() {
	return array(
		array(
			'id'        => 'reader_anomalies_twin',
			'label'     => 'reader-anomalies remote twin',
			'why'       => 'A twin freezes its origin payload shape byte-identically; shipping one before the shape settles costs a contract bump plus a worker release to undo.',
			'read'      => 'sn-status{shape_stability}',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_shape_settled',
		),
		// notes_drift_reread retired 2026-10-11: search_drift measured /notes with no
		// drift a month past its re-read date. It was sample noise; that is the answer.
		array(
			'id'        => 'ipv6_build_ranges',
			'label'     => 'login-guard IPv6 ranges',
			'why'       => 'A pre-committed criterion decides this, not a judgement call: build the ranges only when the gauge says build_ranges. Acting earlier means writing ranges against a window that has not earned them.',
			'read'      => 'sn-status{ipv6_criterion}',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_ipv6_criterion',
		),
		// search_coverage_reread (due 2026-09-14) retired 2026-09-14: answered by
		// the second coverage reading (6 not indexed, all queued for a GSC
		// request) and carried daily by the Search Attention reader since 14.7.0.
		// 16.6.1 — two watches from the WordPress 7.2 roadmap read (2026-09-18).
		array(
			'id'        => 'connector_key_wipe_65551',
			'label'     => 'Core connector wipes a key it cannot validate (Trac #65551)',
			'why'       => 'Since 16.5.2 the TypeSafe key lives in Core\'s connector, and Core\'s settings save deletes a stored key whenever validation is not strictly true, INCLUDING null for "the provider did not answer". A Connectors-screen save during a TypeSafe blip erases the key with no notice. Still there in WordPress 7.2.0, the final release (2026-12-08: connectors.php line 743, `true !==` then update_option( $setting_name, \'\' )), so 7.2 does not fix it. Until it does: do not re-save Connectors while TypeSafe is down. Ripe when Core\'s settings save no longer has that line (read from Core\'s own code, not its version): then verify on the ticket and retire this.',
			'read'      => 'https://core.trac.wordpress.org/ticket/65551',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_65551',
		),
		array(
			'id'        => 'mcp_adapter_read_door',
			'label'     => 'retire the MCP read door into the core adapter',
			'why'       => 'The plugin hand-rolls its MCP transport (inc/mcp/). WordPress/mcp-adapter ships as an installable plugin from 0.7.0 (0.6.1 was a Composer library), and may later move into core. The abilities, the allowlists as policy, the rw audit and the telemetry are ours and stay; the JSON-RPC routing and version negotiation become duplicate. Ripe when the adapter is active on this site at 0.7.0 or later, read from McpAdapter::VERSION so a plugin, a bundle and core all count the same. Then: register the abilities with it, verify its door serves the same calls, retire /mcp (read) first, /mcp-rw only once its per-door hardening matches mcp-rw-guard. The watch firing is not the verification. As of 2026-12-16, against adapter 0.7.3: parity is tested in CI against the pinned adapter (tests/mcp-adapter-parity-on-adapter.php: the tool list, every schema and annotation, and a call\'s structured result are equal; tests/mcp-adapter-differences-on-adapter.php pins each difference). The live move waits, because the write door shares the transport and the adapter (a) flattens a WP_Error from the transport permission callback into a bare refusal, so a closed door no longer says why, (b) requires a session for every legacy call after initialize, and (c) cannot return an invalid-arguments protocol error (-32602) from a tool handler, so a refused input comes back as a failed run. A fourth was found the same day: a tool whose whole output is an empty object loses its structuredContent, on a custom tool and on an ability-backed one alike; and an ability-backed tool is renamed (signal-noise-x, not signal-noise__x). Worth revisiting when any of these changes upstream: the suite that pins it goes red.',
			'read'      => 'AI › MCP Clients (the Adapter card)',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_mcp_adapter',
		),
		// #1625: the keyring's storage half moves to Core's Secrets API when it exists.
		array(
			'id'        => 'secrets_api_keyring_storage',
			'label'     => 'keyring storage onto the Secrets API (#1625)',
			'why'       => 'Seventeen keyring rows are plain options and two live inside sn_settings. A Secrets API (wp_set_secret, encrypted at rest, hidden from options.php and /wp/v2/settings) was proposed for 7.2, pulled at RC1 (r65538) and is not in 7.2.0; it lives on as a feature plugin, which is where this site\'s wp_set_secret comes from (2026-12-08). So this waits for a later release. Ripe when wp_set_secret is defined in core\'s own wp-includes AND WordPress is a 7.2 release candidate or later; a plugin\'s copy never ripens it, whatever the version, and the note names the plugin directory it came from. Then: sn_keyring_stored() and sn_keyring_write() go through it behind function_exists, one upgrade import per option-backed row flagged for rotation; the registry, the probes, Verify all and the site-secret derivation stay ours. Issued rows do NOT become Core connectors (one paste surface).',
			'read'      => 'Settings › Accounts and connections; https://github.com/juanlentino/signal-and-noise-tools/issues/1625',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_secrets_api',
		),
		// Beacon bot signals: two weeks observe-only before any signal may subtract.
		array(
			'id'        => 'bot_signals_validation',
			'label'     => 'beacon bot signals: validate, then decide',
			'why'       => 'The five beacon signals are observe-only. The readout accumulates up to 90 days (owner, 2026-10-24: 14 days held 4 relay readers and 1 intent visitor). Ripe when 14 days carry signal rows and the relay readers (the known-human cohort) reach 20 visitor-days; intent visitors (about one a fortnight), stored bots, over-cap visitor-days and hosting suspects are reported at whatever count they reach. Then: drop any signal that fires on relay readers or intent visitors, or does not fire on the other three, and bring the survivors and a threshold to the owner before anything subtracts.',
			'read'      => 'sn-status{bot_signals}',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_bot_signals',
		),
		// 20.3.0: monthly rights evidence posts itself once its review window passes.
		array(
			'id'        => 'rights_evidence_review',
			'label'     => 'rights evidence: a month waits to post, or a rule held one',
			'why'       => 'A composed month posts on its own to the public, append-only ledger once its 72-hour review window passes, unless held: this is the time to View its payloads and Hold it, or Post now. A month a rule held (a compose or ledger-walk error, an aggregate read that does not cover the month, a worker refusal) does not post while it is held; the reason says which. A hold a compose fault placed is released by the pass that reads the month completely; a hold the owner placed, or a refusal, needs a Lift. A credited train count that moved more than 3x holds nothing: the record states it and posts on its window.',
			'read'      => 'Measurement › Machine Readers › Rights evidence; signal-noise/rights-evidence{in_review,hold_reasons}',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_rights_evidence',
		),
		// 20.6.0: the vendored Dompdf carries our Cpdf patch until upstream ships it.
		array(
			'id'        => 'dompdf_bump',
			'label'     => 'Dompdf release newer than the vendored one',
			'why'       => 'The PDF engine is vendored with a Cpdf patch (20.3.2) that upstream confirmed for 3.1.7 (dompdf/dompdf#3771). A newer release is the time to bump lib/pdf and drop the patch if the fix shipped; tests/resume-pdf.php pins the bytes either way.',
			'read'      => 'Content › Resume Page › Resume PDF (the engine line)',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_dompdf',
		),
		// 20.8.0: the agent-readable twin of the alert email.
		array(
			'id'        => 'alerts_fired',
			'label'     => 'an alert fired: a page spiked or broke',
			'why'       => 'The hourly alert run mails the owner once per alert per day when a path or the whole site passes its spike line, or a front-end page shows 3 or more stored 5xx in a day. Ripe for 24 hours after a mail, while an alert fired and its mail did not leave, or while a stored read failed and the run could not evaluate. The note names what fired and when the run last evaluated.',
			'read'      => 'S&N Analytics (the day\'s pages and sources); signal-noise/edge-errors-summary (5xx)',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_alerts',
		),
		// 20.8.0: a first publish is pushed to the Internet Archive.
		array(
			'id'        => 'archive_push_failed',
			'label'     => 'Internet Archive push failed',
			'why'       => 'A note\'s first publish asks Save Page Now for a capture, retried at 30 minutes and then once a day for six days unless the archive refused the keys (401, 403). A 200 is recorded as requested, not captured: the crawl runs later and is not polled. Ripe for a week after a push failed and was not since accepted for that same note, whatever was pushed afterwards: read the status and reason, check the two archive.org keys in wp-config, and save the page by hand at web.archive.org/save if the capture matters.',
			'read'      => 'post meta _sn_archive_push; option sn_archive_push_last',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_archive_push',
		),
		// 22.3.0: analytics 2.0 stops the legacy write; the verdict freezes.
		array(
			'id'        => 'analytics_v2_frozen_bad',
			'label'     => 'analytics 2.0: the legacy write stopped on a bad verdict',
			'why'       => 'Analytics worker 2.0.0 stops writing the legacy dataset and the daily comparison ends there: a good verdict freezes and reads stay on the second generation. If the verdict was NOT ok when the stop was seen, every read stays on the legacy dataset, which receives nothing new, so every live figure stalls. Ripe in that state; the fix is to restore the legacy write (roll the worker back) until seven green verdicts are in.',
			'read'      => 'signal-noise/analytics-dual-write (verdict); option sn_analytics_v2_verified',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_analytics_v2_freeze',
		),
		// 2026-10-18: three security watches; they observe; the login guard, Two Factor and Cloudflare enforce.
		array(
			'id'        => 'app_passwords',
			'label'     => 'an application password is new or stale',
			'why'       => 'Application passwords sign in to the REST API without the login address, Two Factor or a passkey. Ripe when one was created this week (was it you?) or has gone unused for 90 days (revoke it). The note names user and app, never the secret.',
			'read'      => 'your WordPress profile page, Application Passwords section',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_app_passwords',
		),
		array(
			'id'        => 'admin_2fa',
			'label'     => 'an administrator without a passkey or authenticator app',
			'why'       => 'Reads Two Factor, where the WebAuthn provider adds passkeys. Ripe when Two Factor is inactive or an administrator has nothing stronger than email or backup codes.',
			'read'      => 'your WordPress profile page, Two-Factor Options section',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_admin_2fa',
		),
		array(
			'id'        => 'guard_routes',
			'label'     => 'the login guard routes drifted',
			'why'       => 'Once a day the plugin reads the Cloudflare routes. Ripe when the routes for the login address no longer point at the guard, a route for a retired address is left over, Cloudflare cannot be read, or the check has not run for two days. Counts only, never patterns. Saving the Login URL again restores and prunes them.',
			'read'      => 'option sn_security_guard_routes_last; signal-noise/get-cron-history sn_security_guard_routes_check',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_guard_routes',
		),
		// 2026-10-18: the login address gets out only if the owner hands it out.
		array(
			'id'        => 'login_door_leak',
			'label'     => 'the login address is published somewhere',
			'why'       => 'Once a day the site reads what a stranger reads (home, the newest note, a 404, feeds, the REST index, sitemaps, robots.txt), bodies and headers, with no cookies. Ripe when any of them contains the login address (the note names where, never the address), or when the check has not run for two days. Fix what prints it, then change the Login URL: one save moves the guard too.',
			'read'      => 'option sn_login_door_leak_last; signal-noise/get-cron-history sn_login_door_leak_check',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_login_door_leak',
		),
		// 2026-10-18: the theme's strict script-src pins inline-script hashes; core updates change them.
		array(
			'id'        => 'csp_hashes',
			'label'     => 'the strict CSP lacks an inline script hash',
			'why'       => 'Once a day the site reads home, /notes/, the newest note, /provenance/, /index/, /resume/, /verify/ and /stats/ as a stranger (Sec-GPC: 1), hashes every executable inline script (theme-init, the import map, the emoji module) and reads the strict script-src (the one without unsafe-inline) from the CSP and Report-Only headers. Ripe when that policy is deployed and lacks a hash a page carries (the note names the page and the first 60 characters of the script, and gives the script-src line to paste into the Cloudflare Transform Rule), when most pages could not be read, when no CSP header arrived, when one of those pages answers the cookieless read with X-SN-CSP: lax (the marker that keeps a response on the loose policy, so the page would silently lose the strict one), or when the check has not run for two days. Not ripe while no strict policy is deployed.',
			'read'      => 'option sn_csp_hash_last; signal-noise/get-cron-history sn_csp_hash_check',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_csp_hashes',
		),
		// 2026-10-18: oEmbed publishes the author slug; core derives it from the login.
		array(
			'id'        => 'public_username',
			'label'     => 'an administrator\'s login username is public',
			'why'       => 'oEmbed publishes each author\'s slug (user_nicename) in its author link, and core derives that slug from the login username. Read live: ripe when any administrator\'s slug equals their login, ignoring case and core\'s slugging. The note names user IDs only, never either value. Core has no profile field for the slug; change it with wp user update.',
			'read'      => 'Site Health status, Signal & Noise public username check; wp user list --role=administrator',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_public_username',
		),
		// 2026-10-18: installed files against wordpress.org's checksums, read-only.
		array(
			'id'        => 'file_integrity',
			'label'     => 'a core or plugin file differs from wordpress.org',
			'why'       => 'Once a day the plugin compares core files with core\'s own checksums and wordpress.org plugins with the plugin checksums API; plugins not on wordpress.org count as not checkable. Ripe when a file is modified, an unexpected PHP file sits in wp-admin/ or wp-includes/, core checksums could not be fetched, the run ran out of budget inside core, or the check has not run for two days. Stores counts and relative paths, never contents.',
			'read'      => 'option sn_file_integrity_last; signal-noise/get-cron-history sn_file_integrity_check',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_file_integrity',
		),
		// 22.1.0: /stats reads machine figures from an hourly snapshot.
		array(
			'id'        => 'public_stats_machines',
			'label'     => '/stats machine figures not refreshing',
			'why'       => 'The public /stats page never calls the edge sensor; an hourly event stores the machine reads for the report window, and the Humans and machines section is left out while no snapshot of this window exists. Ripe while the last refresh stored nothing (the note says why) or none has run in three hours.',
			'read'      => 'option sn_public_stats_machines_last; signal-noise/get-cron-history sn_public_stats_machines_refresh',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_public_stats_machines',
		),
		// 2026-10-19: a published note or page Google has not indexed past 14 days.
		array(
			'id'        => 'index_gap',
			'label'     => 'a published note or page is not indexed after 14 days',
			'why'       => 'Read from the weekly URL Inspection map, never a live inspection. 14 days is one weekly run past the day-10 single inspection, so Google has had its own second look. The note lists each path with Google\'s state, the days since publish, whether Bing crawled it (Google-only gap or both engines) and a direct URL Inspection link: the API cannot request indexing, so open the link and click Request indexing. The morning brief shows the ranked indexing request list instead of the note, one line per page. Pages excluded by noindex and tag archives never count. A page the owner marked requested (Integrity › Reports › Indexing, 2026-10-31) with no crawl since waits quietly for 14 days and is counted, not listed; a crawl after the mark that still did not index lists it again. Clears when the weekly run or a Check now reads the page indexed.',
			'read'      => 'signal-noise/indexing-requests{request_list}',
			'date_only' => false,
			'due'       => '',
			'ripe'      => 'snt_watch_ripe_index_gap',
		),
		array(
			'id'        => 'wave4_telemetry',
			'label'     => 'wave-4 tool retirement read',
			'why'       => 'Retire the absorbed single-purpose tools only on a collapsed read — usage evidence, never a date. The date is only when the window is wide enough to look.',
			'read'      => 'sn-site-facts{tool_telemetry}',
			'date_only' => true,
			// 2026-09-27 read: four retired (19.3.0), eight still in use.
			// 2026-10-24 read: none collapsed, and sn-status lacked the
			// singles' inputs (force_refresh, detail, sn_only, limit, a
			// cron_scheduled hook), so callers fell back to them. Those
			// inputs ride sn-status now; re-read a month on.
			// 2026-11-25 read: none collapsed. The callers are agent sessions
			// (get-deploy-status 87, get-cron-history 24, list-cron-events 21,
			// get-analytics-summary 20, get-health-scan 16 in 30 days); the
			// dashboard widgets call the abilities directly and stay either way.
			'due'       => '2026-12-26',
			'ripe'      => '',
		),
	);
}

/**
 * Ripe when the stored bot-signals reading covers 14 days and the relay
 * cohort has SNT_BOT_SIGNAL_MIN_N visitor-days (2026-10-24: intent, about one
 * a fortnight, could not reach it inside Analytics Engine's ~90 days, so it is
 * reported, not gated). Reads the nightly record, never AE.
 *
 * @param array    $watch  The watch row.
 * @param int      $now    Unix time (unused).
 * @param array|null|false $stored Test seam; false reads the option.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_bot_signals( $watch, $now, $stored = false ) {
	unset( $watch, $now );
	$r = false === $stored ? ( function_exists( 'sn_bot_signals_stored' ) ? sn_bot_signals_stored() : null ) : $stored;
	if ( ! is_array( $r ) ) {
		return array( 'ripe' => false, 'note' => 'not measured yet' );
	}
	$min  = defined( 'SNT_BOT_SIGNAL_MIN_N' ) ? SNT_BOT_SIGNAL_MIN_N : 20;
	$days = (int) ( $r['days_present'] ?? 0 );
	// Only relay gates: over-cap ran 2 visitor-days in 92 and intent about one a
	// fortnight, so a floor on either would never ripen. The rest are reported.
	$c    = (array) ( $r['cohorts'] ?? array() );
	$thin = array();
	foreach ( array( 'relay' ) as $k ) {
		if ( (int) ( $c[ $k ]['n'] ?? 0 ) < $min ) {
			$thin[] = $k . ' ' . (int) ( $c[ $k ]['n'] ?? 0 );
		}
	}
	$rest = array();
	foreach ( array_diff( array_keys( $c ), array( 'relay' ) ) as $k ) {
		$rest[] = $k . ' ' . (int) ( $c[ $k ]['n'] ?? 0 );
	}
	$others = $rest ? '; others: ' . implode( ', ', $rest ) : '';
	if ( $days < 14 || array() !== $thin ) {
		return array( 'ripe' => false, 'note' => $days . ' of 14 days' . ( $thin ? '; under ' . $min . ': ' . implode( ', ', $thin ) : '' ) . $others );
	}
	return array( 'ripe' => true, 'note' => $days . ' days, relay at ' . $min . '+ visitor-days' . $others );
}

/**
 * Ripe when the shape ledger says the subject has settled.
 *
 * @param array $watch The watch row.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_shape_settled( $watch, $now ) {
	unset( $watch );
	if ( ! function_exists( 'sn_shape_stability' ) ) {
		return array( 'ripe' => false, 'note' => 'shape ledger unavailable' );
	}
	$v     = sn_shape_stability( 'reader-anomalies', (int) $now );
	$state = (string) ( $v['state'] ?? 'unknown' );
	if ( 'settled' !== $state ) {
		return array( 'ripe' => false, 'note' => (string) ( $v['reason'] ?? $state ) );
	}
	// The key is the decision: the reason is a sentence the ledger may reword.
	return array( 'ripe' => true, 'note' => (string) ( $v['reason'] ?? 'settled' ), 'key' => 'settled' );
}

/**
 * Ripe when the pre-committed IPv6 criterion says to build.
 *
 * The gauge already names its own decision, which is the whole reason this is a
 * state watch and not a date: `build_ranges` is the only value that means act.
 * Every `withhold_*` is a live, correct answer — an unfinished window is not a
 * failure and must never surface as one.
 *
 * @param array $watch The watch row.
 * @param int   $now   Unix time (unused; the gauge carries its own window).
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_ipv6_criterion( $watch, $now ) {
	unset( $watch, $now );
	// The STORED reading, never the live gauge: that one runs an uncached
	// analytics query, and a watch is read by the brief and by
	// sn-status{watches}, which must stay cheap. inc/ipv6-criterion-store.php.
	if ( ! function_exists( 'snt_ipv6_criterion_stored' ) ) {
		return array( 'ripe' => false, 'note' => 'IPv6 criterion store unavailable' );
	}
	$v = snt_ipv6_criterion_stored();
	if ( ! is_array( $v ) ) {
		// Nothing stored is NOT "the criterion says no" — it means nothing has
		// measured it yet, and this stays quiet rather than claiming either way.
		return array( 'ripe' => false, 'note' => 'not measured yet' );
	}
	$decision = (string) ( $v['decision'] ?? '' );
	if ( 'build_ranges' !== $decision ) {
		return array( 'ripe' => false, 'note' => (string) ( $v['reason'] ?? $decision ) );
	}
	// Carry the gauge's OWN reason, not a restatement: it names the share, the
	// window and the observations that crossed, which is what the build needs.
	// The key is the decision, so a share that moves by a point is the same state.
	return array( 'ripe' => true, 'note' => (string) ( $v['reason'] ?? 'criterion met' ), 'key' => 'build_ranges' );
}

/**
 * Midnight of a YYYY-MM-DD due date in the site's timezone, as a Unix time.
 * UTC where WordPress's timezone is not loaded (tests, early boot).
 *
 * @param string $due YYYY-MM-DD.
 * @return int
 */
function snt_watch_due_ts( $due ) {
	if ( function_exists( 'wp_timezone' ) ) {
		try {
			return ( new DateTimeImmutable( $due . ' 00:00:00', wp_timezone() ) )->getTimestamp();
		} catch ( Exception $e ) {
			return PHP_INT_MAX; // an unreadable date never ripens
		}
	}
	return (int) strtotime( $due . ' 00:00:00 UTC' );
}

/**
 * The watches that are ripe right now.
 *
 * @param int|null   $now  Unix time; null uses time(). Injectable for fixtures.
 * @param array|null $rows Watch rows; null uses snt_watches(). Injectable so the
 *                         malformed-row guards are reachable in a fixture.
 * @return array<int,array<string,mixed>> Ripe rows, each with its note.
 */
function snt_watches_ripe( $now = null, $rows = null ) {
	$now  = ( null === $now ) ? time() : (int) $now;
	$ripe = array();

	// $rows is injectable so the malformed-row guards below are REACHABLE in a
	// fixture. Against the real registry they are unreachable by construction —
	// every row is well-formed — which would leave them untested and free to
	// rot into passing everything.
	$rows = ( null === $rows ) ? snt_watches() : (array) $rows;

	foreach ( $rows as $watch ) {
		$due = (string) ( $watch['due'] ?? '' );

		// A date-only watch ripens on its date and stays ripe: there is nothing
		// to test, so nothing can un-ripen it. It leaves the list when someone
		// acts and removes the row.
		if ( ! empty( $watch['date_only'] ) ) {
			// The site's midnight, not UTC's: a UTC midnight is 7 or 8 PM the
			// evening before in New York (2026-10-25).
			if ( '' === $due || $now < snt_watch_due_ts( $due ) ) {
				continue;
			}
			$ripe[] = array_merge( $watch, array( 'note' => 'due ' . $due ) );
			continue;
		}

		$cb = (string) ( $watch['ripe'] ?? '' );
		if ( '' === $cb || ! function_exists( $cb ) ) {
			continue; // An untestable watch is never ripe, never a finding.
		}
		// $now is THREADED, never re-read from time() inside a callback: a
		// callback reaching for the clock ignores the injected value and the
		// fixture silently tests today instead of the date under test.
		$verdict = call_user_func( $cb, $watch, $now );
		if ( ! is_array( $verdict ) || empty( $verdict['ripe'] ) ) {
			continue;
		}
		// A callback may name its own state key (inc/watch-remedies.php), for a note whose figures move while the state does not.
		$key    = (string) ( $verdict['key'] ?? '' );
		$ripe[] = array_merge( $watch, array( 'note' => (string) ( $verdict['note'] ?? '' ) ), '' !== $key ? array( 'key' => $key ) : array() );
	}

	return $ripe;
}

/**
 * #1625: ripe once Core's Secrets API exists on this site AND WordPress is a
 * 7.2 release candidate or later (2026-10-25: build against the RC, not a
 * proposal). On 2026-10-31 wp_set_secret existed on a 7.1.4 site, from
 * something other than core, and the function alone read ripe. Takes every
 * answer as a parameter for tests; never reads the clock.
 *
 * 2026-12-08: the version was a proxy for "core's", and it ran out. The
 * Secrets API was pulled from 7.2 at RC1 (r65538) and 7.2.0 shipped without
 * it, but the feature plugin kept wp_set_secret defined, so the live 7.2.0
 * site read ripe. The watch now asks where the function is defined: only a
 * definition inside core's wp-includes counts.
 *
 * @param array       $watch   The watch row (unused).
 * @param int         $now     Unix time (unused: a state, not a date).
 * @param bool|null   $exists  Whether wp_set_secret exists; null reads the site.
 * @param string|null $version Injected for tests; null reads the global.
 * @param string|null $file    The file defining wp_set_secret; null reads it, '' when unreadable.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_secrets_api( $watch, $now, $exists = null, $version = null, $file = null ) {
	unset( $watch, $now );
	if ( null === $exists ) {
		$exists = function_exists( 'wp_set_secret' );
	}
	if ( null === $version ) {
		$version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
	}
	if ( ! $exists ) {
		return array( 'ripe' => false, 'note' => 'no Secrets API on this site yet' );
	}
	if ( '' === $version ) {
		return array( 'ripe' => false, 'note' => 'wp_set_secret exists, but the WordPress version is unreadable: wait for a 7.2 release candidate' );
	}
	if ( version_compare( $version, '7.2-RC1', '<' ) ) {
		return array( 'ripe' => false, 'note' => 'wp_set_secret exists, but on WordPress ' . $version . ', before a 7.2 release candidate: not core\'s yet, wait for the RC' );
	}
	if ( null === $file ) {
		$file = snt_watch_function_file( 'wp_set_secret' );
	}
	if ( '' === $file ) {
		return array( 'ripe' => false, 'note' => 'wp_set_secret exists on WordPress ' . $version . ', but where it is defined could not be read: check that it is core\'s before moving the keyring' );
	}
	$abspath = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
	$inc     = defined( 'WPINC' ) ? (string) WPINC : 'wp-includes';
	if ( ! snt_watch_is_core_file( $file, $abspath, $inc ) ) {
		return array( 'ripe' => false, 'note' => 'wp_set_secret exists on WordPress ' . $version . ', but from ' . snt_watch_file_label( $file, $abspath ) . ', not core: 7.2 shipped without the Secrets API (pulled at RC1, r65538), so the keyring stays where it is' );
	}
	return array( 'ripe' => true, 'note' => 'wp_set_secret exists on WordPress ' . $version . ': move keyring storage onto the Secrets API (#1625)' );
}

/**
 * #65551: ripe once Core's connectors settings save no longer blanks a key on
 * a validation answer that is not strictly true. Read from the source of
 * _wp_connectors_rest_settings_dispatch(), not the version: 7.2.0 (final) still has
 * the line (RC1 2026-11-17, final 2026-12-08). Ripe means that exact line is gone, not that the bug
 * is fixed: a reshaped wipe also ripens it, so the note says verify. PURE given the source.
 *
 * @param array       $watch  The watch row (unused).
 * @param int         $now    Unix time (unused: a state, not a date).
 * @param string|null $source The function's source; null reads it from Core; '' when it cannot be read.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_65551( $watch, $now, $source = null ) {
	unset( $watch, $now );
	if ( null === $source ) {
		$source = snt_watch_core_function_source( '_wp_connectors_rest_settings_dispatch' );
	}
	if ( '' === $source ) {
		return array( 'ripe' => false, 'note' => 'Core\'s connectors settings save could not be read: check Trac #65551 by hand' );
	}
	$wipes = 1 === preg_match( '/true\s*!==\s*_wp_connectors_is_ai_api_key_valid\b[^;]*\)\s*\)\s*\{\s*update_option\(\s*\$setting_name\s*,\s*\'\'\s*\)/', $source );
	return $wipes
		? array( 'ripe' => false, 'note' => 'Core still blanks a key it could not validate (Trac #65551): do not re-save Connectors while TypeSafe is down' )
		: array( 'ripe' => true, 'note' => 'Core\'s settings save no longer blanks an unvalidated key: verify Trac #65551 landed, then retire this watch' );
}

/**
 * The file that defines a function, or '' when it does not exist or cannot be read.
 *
 * @param string $fn Function name.
 * @return string
 */
function snt_watch_function_file( $fn ) {
	if ( ! function_exists( $fn ) ) {
		return '';
	}
	try {
		$r = new ReflectionFunction( $fn );
	} catch ( ReflectionException $e ) {
		return '';
	}
	return (string) $r->getFileName();
}

/**
 * Whether a file lives in core's wp-includes. PURE: ABSPATH and WPINC come in
 * as parameters; slashes are normalized so a Windows path compares the same.
 *
 * @param string $file    Absolute path of the file.
 * @param string $abspath The install root (ABSPATH); '' never matches.
 * @param string $inc     Core's includes directory name (WPINC).
 * @return bool
 */
function snt_watch_is_core_file( $file, $abspath, $inc = 'wp-includes' ) {
	$norm = static fn( $p ) => preg_replace( '#/+#', '/', str_replace( '\\', '/', (string) $p ) );
	if ( '' === (string) $abspath || '' === (string) $file ) {
		return false;
	}
	$root = rtrim( $norm( $abspath ), '/' ); // '' for an install at the filesystem root.
	return 0 === strpos( $norm( $file ), $root . '/' . trim( (string) $inc, '/' ) . '/' );
}

/**
 * A short label for where a file lives: its first three path segments below
 * the install root (wp-content/plugins/<slug>), enough to name the plugin
 * without spelling out the server's layout. PURE.
 *
 * @param string $file    Absolute path of the file.
 * @param string $abspath The install root (ABSPATH).
 * @return string
 */
function snt_watch_file_label( $file, $abspath ) {
	$norm = static fn( $p ) => preg_replace( '#/+#', '/', str_replace( '\\', '/', (string) $p ) );
	$root = rtrim( $norm( $abspath ), '/' ) . '/';
	$path = $norm( $file );
	if ( '' === (string) $abspath || 0 !== strpos( $path, $root ) ) {
		return 'outside the WordPress install';
	}
	$path = substr( $path, strlen( $root ) );
	return implode( '/', array_slice( explode( '/', $path ), 0, 3 ) );
}

/**
 * A Core function's source text, or '' when it does not exist or cannot be read.
 *
 * @param string $fn Function name.
 * @return string
 */
function snt_watch_core_function_source( $fn ) {
	if ( ! function_exists( $fn ) ) {
		return '';
	}
	try {
		$r    = new ReflectionFunction( $fn );
		$file = (string) $r->getFileName();
		$all  = '' !== $file && is_readable( $file ) ? file( $file ) : false;
	} catch ( ReflectionException $e ) {
		return '';
	}
	return is_array( $all ) ? implode( '', array_slice( $all, $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1 ) ) : '';
}

/**
 * Ripe once WordPress/mcp-adapter is active here at SNT_MCP_ADAPTER_MIN or later.
 *
 * 17.8.1: keyed on the version, not on the class alone. The 0.6.x library
 * could be bundled but was never the thing to port onto; 0.7.0 is the first
 * release as a plugin. A loaded 0.6.x says so in the note and stays quiet.
 *
 * @since 16.6.1
 * @param array       $watch   The watch row.
 * @param int         $now     Unix time (unused).
 * @param string|null $version Injected for tests; null reads McpAdapter::VERSION ('' when absent).
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_mcp_adapter( $watch, $now, $version = null ) {
	unset( $watch, $now );
	if ( null === $version ) {
		// The class constant, not the plugin header: it answers the same
		// whether the adapter came as a plugin, a Composer bundle, or core.
		$version = class_exists( 'WP\\MCP\\Core\\McpAdapter' ) && defined( 'WP\\MCP\\Core\\McpAdapter::VERSION' )
			? (string) constant( 'WP\\MCP\\Core\\McpAdapter::VERSION' )
			: '';
	}
	if ( '' === (string) $version ) {
		// Quiet on purpose: 0.7.1 has been on WordPress.org since October 2026, so
		// the port no longer waits on a release, only on the owner's call to turn
		// MCP Access on. A watch ripe on that would stay ripe until the call is made.
		return array( 'ripe' => false, 'note' => sprintf( 'no adapter on this site; %s and later are on WordPress.org, and the port waits on the owner turning MCP Access on', SNT_MCP_ADAPTER_MIN ) );
	}
	if ( version_compare( (string) $version, SNT_MCP_ADAPTER_MIN, '<' ) ) {
		return array( 'ripe' => false, 'note' => sprintf( 'adapter %s is loaded; the port waits on %s, the first plugin release', $version, SNT_MCP_ADAPTER_MIN ) );
	}
	return array( 'ripe' => true, 'note' => sprintf( 'adapter %s is active: register the abilities with it, verify its door, then retire the read door', $version ) );
}

/**
 * Ripe while a rights-evidence month is composed, unposted and not held (the
 * note carries what is left of its review window), or held by a rule (the
 * note carries the reason). An owner's own hold, with no reason, is quiet.
 *
 * @param array      $watch The watch row.
 * @param int        $now   Unix time.
 * @param array|null $state Injected for tests: {pending: month => review_until, reasons: month => string[], swings: months with a record that states a swing}; null reads the module.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_rights_evidence( $watch, $now, $state = null ) {
	unset( $watch );
	if ( null === $state ) {
		if ( ! function_exists( 'sn_rights_evidence_pending' ) ) {
			return array( 'ripe' => false, 'note' => 'rights evidence module not loaded' );
		}
		$state = array(
			'pending' => sn_rights_evidence_pending(),
			'swings'  => sn_rights_evidence_swing_months(),
			'reasons' => array_intersect_key( sn_rights_evidence_hold_reasons(), array_flip( sn_rights_evidence_held( false ) ) ),
		);
	}
	$parts = array();
	foreach ( (array) ( $state['pending'] ?? array() ) as $ym => $until ) {
		$left    = (int) $until - (int) $now;
		$parts[] = $ym . ( $left > 0 ? sprintf( ' posts in %d h unless held', (int) ceil( $left / 3600 ) ) : ' is past its window and posts at the next pass' )
			. ( in_array( $ym, (array) ( $state['swings'] ?? array() ), true ) ? ', stating a train swing' : '' );
	}
	foreach ( (array) ( $state['reasons'] ?? array() ) as $ym => $reasons ) {
		$parts[] = $ym . ' held: ' . implode( '; ', (array) $reasons );
	}
	return $parts
		? array( 'ripe' => true, 'note' => implode( ' | ', $parts ) )
		: array( 'ripe' => false, 'note' => 'no month waiting, none held by a rule' );
}

// 2026-10-10: the General-save guard and its watch are retired (WordPress/ai#1048
// fixed upstream); the watch's stored wp-admin reading goes with them. A missing
// non-autoloaded option is cached as missing, so this costs nothing once gone.
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', static function () {
		if ( false !== get_option( 'snt_watch_general_save_seen', false ) ) {
			delete_option( 'snt_watch_general_save_seen' );
		}
	} );
}
