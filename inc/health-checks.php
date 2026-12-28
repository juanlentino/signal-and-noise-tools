<?php
/**
 * Signal & Noise Tools — Content Health checks.
 *
 * Detection-only scans. sn_health_run_scan() runs every check in one pass: once
 * a day (inc/health-scan-cron.php), from the "Run scan" button on the Health
 * admin tab, and from the run-health-scan ability. The tab shows the last scan,
 * which stays stored until the next one overwrites it.
 *
 * Findings are plain lists with deep links to the editor, and the owner fixes
 * them by hand. missing_alt, drift_time_phrases, unlinked_mentions and
 * link_opportunities also offer an AI Suggest+Apply; orphaned_media offers an AI
 * verdict and a delete.
 *
 * Some of the checks (sn_health_run_scan() holds the whole list):
 *
 *   1. missing_alt:          image attachments and inline <img> tags
 *                             without an alt attribute.
 *   2. orphaned_media:       image attachments (image MIME only) not used as a
 *                             featured image and not referenced in any post body.
 *   3. broken_links:         internal links in post_content that 404 or
 *                             return network errors (cached HEAD requests).
 *   4. stale_posts:          published posts whose last substantive change is
 *                             more than 12 months old. Read-only.
 *      stale_posts_evergreen: the same, for posts flagged `_sn_evergreen`:
 *                             advisory, not counted.
 *   5. drift_time_phrases:   time-relative phrases (recently, last year,
 *                             as of YYYY) whose meaning decays. AI verdict.
 *   6. unlinked_mentions:    a note mentions another note's title without
 *                             linking it. Zero AI at scan time.
 * @package SignalNoiseTools
 * @since 3.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The last scan is a durable option (autoload=no), not a transient: with a
// persistent object cache, transients live in that cache and a cache flush
// would wipe the scan. It stays until the next run overwrites it.
define( 'SN_HEALTH_CACHE_KEY',     'sn_health_last_scan' );
// Not an expiry: the age at which the Dashboard attention strip calls the scan
// stale (inc/dash-attention.php).
define( 'SN_HEALTH_CACHE_TTL',     DAY_IN_SECONDS );
define( 'SN_HEALTH_STALE_MONTHS',  12 );
define( 'SN_HEALTH_LINK_CACHE_TTL', DAY_IN_SECONDS );
// The transient holds the array of MISSING header names; an empty array means
// the edge delivered all 5 delegated headers on the last probe.
define( 'SN_HEALTH_CF_HEADERS_TTL', 6 * HOUR_IN_SECONDS );
// Drift detection: candidates sent per post.
define( 'SN_HEALTH_DRIFT_MAX_CANDIDATES_PER_POST', 25 );
// The answer limit for one drift call. One verdict object with a one-sentence
// reason measures about 44 tokens compact, closer to 55 when the model pretty
// prints: 25 candidates x 60 = 1500. A lower limit cuts the JSON off and the post
// counts as failed. A cap is not spend: a short reply costs the same.
define( 'SN_HEALTH_DRIFT_MAX_TOKENS', 1500 );
// Drift detection stops after this many provider refusals in a row when no
// call of the scan has succeeded: the rest would be refused too.
define( 'SN_HEALTH_DRIFT_BREAKER_AFTER', 2 );
define( 'SN_HEALTH_LINK_TIMEOUT',  5 );
// Pairs per source in the unlinked-mentions check, so one prolific source cannot
// flood the findings table. The rest surfaces on a later scan, once the first
// ones are fixed.
define( 'SN_HEALTH_MENTIONS_MAX_PER_SOURCE', 5 );

// Paired with SNT_AI_DRIFT_SUGGEST_SYSTEM in inc/ai-drift-phrase-suggest.php.
// Detection and suggestion are split on purpose: this prompt returns verdicts,
// the suggest prompt proposes replacement phrases.
const SNT_AI_DRIFT_SYSTEM = "You are an editor evaluating whether time-relative phrases in a post are still accurate given the post's last_modified date vs. 'now'.\n\n" .
	"For each candidate in the input JSON, return ONLY a JSON array of objects:\n" .
	"[{\"phrase\": \"<phrase>\", \"verdict\": \"stale\" | \"ok\" | \"unsure\", \"reason\": \"<one sentence>\"}]\n\n" .
	"Rules:\n" .
	"- Be conservative. Only return \"stale\" if the phrase is materially misleading given the date gap.\n" .
	"- \"as of YYYY\" is ok if YYYY >= last_modified year; stale if the gap > 1 year and the surrounding context implies current state.\n" .
	"- \"recently\" / \"just released\" are stale when last_modified is > 12 months ago.\n" .
	"- \"this year\" / \"this month\" are stale when last_modified year/month doesn't match now.\n" .
	"- \"the latest\" is unsure (cannot verify without external knowledge).\n" .
	"- Output JSON only. No markdown, no preamble.";

/**
 * Run every check, store the combined result and return it. For the stored
 * result without a new scan, use sn_health_last_scan().
 */
function sn_health_run_scan() {
	$started = microtime( true );

	// One stale-posts query feeds both tiers (fault and evergreen advisory), so
	// they cannot disagree about which posts are stale.
	$stale = sn_health_stale_posts_scan();

	$result = array(
		'scanned_at'   => time(),
		'elapsed_ms'   => 0,
		'site_url'     => home_url( '/' ),
		'checks'       => array(
			'missing_alt'         => sn_health_check_missing_alt(),
			'orphaned_media'      => sn_health_check_orphaned_media(),
			'broken_links'        => sn_health_check_broken_links(),
			'external_links'      => sn_health_check_external_links(),
			'stale_posts'         => sn_health_check_stale_posts( $stale ),
			// Advisory: declared-Evergreen posts that are stale by measurement.
			// Reported, never counted (sn_health_advisory_checks()).
			'stale_posts_evergreen' => sn_health_check_stale_posts_evergreen( $stale ),
			'drift_time_phrases'  => sn_health_check_drift_time_phrases(),
			'color_drift'         => sn_health_check_color_drift(),
			// The roadmap board has two writers, code and sn_apply. When both
			// land on the same (family, column) cell the override renders and
			// code's edit does not. That is deliberate, but a person has to
			// decide it, so it is surfaced here.
			'roadmap_drift'       => sn_health_check_roadmap_drift(),
			'unlinked_mentions'   => sn_health_check_unlinked_mentions(),
			'link_opportunities'  => sn_health_check_link_opportunities(),
			// Undescribed and zero-post tags. Advisory tier, worklist surface.
			'tag_hygiene'         => sn_health_check_tag_hygiene(),
			// The plugin registry vs active_plugins: a poisoned object cache makes
			// GET /wp/v2/plugins answer "no plugins installed" with a 200.
			'plugin_registry'     => sn_health_check_plugin_registry(),
			// WP-Cron spawned from page requests. Not a field on cron-health,
			// because that payload is a versioned remote-MCP twin and a new field
			// is a contract bump.
			'wp_cron_request_path' => sn_health_check_wp_cron_request_path(),
			// Breeze (or any advanced-cache.php page cache). Its pages carry no
			// Cache-Tag, so the edge's tag purges cannot clear them.
			'breeze_active'        => sn_health_check_breeze_active(),
			// The Spanish CV (/cv/) behind the English résumé.
			'resume_es_stale'      => sn_health_check_resume_es_stale(),
			// Notes whose title tag is the aphorism alone, with no query-shaped
			// subtitle.
			'search_titles'        => sn_health_check_search_titles(),
			// Confirmed documents without a production DOI.
			'zenodo_doi'           => sn_health_check_zenodo_doi(),
			'jev_notes'            => sn_health_check_jev_notes(),
			// Tags Jev reads as not fitting; tags are the one field a published note can still change.
			'jev_tags'             => sn_health_check_jev_tags(),
			// The machine-reader dataset went quiet. The worker's sensor readout
			// is isolate memory and reads null both for a fresh isolate and for a
			// sensor that never fires; the dataset can tell them apart.
			'machine_reader_liveness' => sn_health_check_machine_reader_liveness(),
			// theme.json declares a preset the site does not serve: core drops
			// colliding slugs silently (WP 6.6+).
			'theme_presets'       => sn_health_check_theme_presets(),
			'cf_security_headers' => sn_health_check_cf_security_headers(),
			// What the edge is SET TO (SSL mode, min TLS, Always Use HTTPS,
			// Development Mode, DNSSEC), which the headers probe cannot see.
			'cf_edge_posture'     => sn_health_check_cf_edge_posture(),
			'edge_workers'        => sn_health_check_edge_workers(),
			// Reads sn_analytics_integrity_alert, the never-invert guard's alarm.
			'analytics_integrity' => sn_health_check_analytics_integrity(),
			// A dead collector reads as a quiet day: flag 24 h without a human pageview.
			'analytics_ingest'    => sn_health_check_analytics_ingest(),
			// The server-side provenance integrity sweep: a bounded, rotating
			// triangle check (payload hash / live .json twin / public ledger + key
			// file) over the anchored Notes.
			'provenance_integrity' => sn_health_check_provenance_integrity(),
			// Verifies the rights surface live at the edge (tdmrep.json,
			// license.xml, the robots.txt Content-Signal + License lines, TDM
			// headers on HTML and /wp-json). Shown on Integrity › Trust checks.
			'rights_signals'       => snt_health_check_rights_signals(),
			// The public ledger's own CI (its daily verify). A workflow failure is
			// otherwise visible only on GitHub.
			'ledger_ci'            => snt_health_check_ledger_ci(),
			// The ML cousin scan rides the daily health cycle: the cached count
			// lets a surface show it without computing on a page load.
			'ml_cousins'           => sn_health_check_ml_cousins(),
			// Cadence deviations: the kernel's EWMA/z rhythm watch over publishing
			// and recorded cron hooks.
			'ml_cadence'           => sn_health_check_ml_cadence(),
			// The rights-signal ANCHORING gap. rights_signals asks whether the live
			// surface is correct and ledger_ci whether every anchored claim is
			// sound; both stay green when a worker silently stops re-anchoring.
			// This compares the bytes served right now with the newest ledger
			// record.
			'rights_anchored'      => snt_health_check_rights_anchored(),
			// Report only: the URLs to request in Search Console this week, the
			// ones stuck past 30 days, and what a new page should not lack (two
			// links from indexed pages, in the sitemap, self canonical). Listed
			// before the contrast and motion reports so it leads the Reports leaf
			// and the motion report closes it, beside the facts box.
			'indexing'             => sn_health_check_indexing(),
			// Report only: the paths visitors reached that are not a note or page,
			// named from the stored analytics and joined to the 404 log. Beside
			// indexing: both are lists the owner acts on.
			'unmatched_paths'      => sn_health_check_unmatched_paths(),
			// Token-level contrast, report only: zero findings by design. The
			// payload is the pair table plus a coverage sentence that says this is
			// the arithmetic tier, so a clean sweep is not read as a clean site.
			'contrast_tokens'      => sn_health_check_contrast_tokens(),
			// Report only: every declared animation/transition checked for a
			// reduced-motion counterpart (gated behind no-preference, or set to
			// none under reduce).
			'motion_scan'          => sn_health_check_motion_scan(),
			// The Search Console history STALLED: the sync still fires while the
			// snapshot series stops growing. cron_health covers "the hook stopped";
			// the append step returns silently on an empty window or empty pages,
			// and search_drift would then read as "still accumulating" forever.
			'gsc_history_stalled'  => snt_health_check_gsc_history(),
		),
	);
	$result['elapsed_ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );

	sn_health_store_scan( $result );
	return $result;
}

/**
 * Persist a scan result durably.
 *
 * An autoload=no option, so the scan survives an object-cache flush and stays out
 * of the per-request alloptions load.
 *
 * @param array $result The sn_health_run_scan() result.
 */
function sn_health_store_scan( $result ) {
	update_option( SN_HEALTH_CACHE_KEY, $result, false );
	/**
	 * Fires after a scan is persisted. The rolling history hangs off it
	 * (inc/health-scan-history.php), so this file owns one thing: the latest
	 * verdict.
	 *
	 * @param array $result The scan result just stored.
	 */
	do_action( 'sn_health_scan_stored', $result );
}

function sn_health_last_scan() {
	$stored = get_option( SN_HEALTH_CACHE_KEY );
	return is_array( $stored ) ? $stored : null;
}


// Per-check modules. The shared constants are above; the shared
// sn_health_pack_check() is below.
require_once __DIR__ . '/health-alt-quality.php';
require_once __DIR__ . '/health-check-missing-alt.php';
require_once __DIR__ . '/health-check-orphaned-media.php';
require_once __DIR__ . '/health-check-broken-links.php';
require_once __DIR__ . '/health-check-stale-posts.php';
require_once __DIR__ . '/health-check-drift-time-phrases.php';
require_once __DIR__ . '/health-check-color-drift.php';
require_once __DIR__ . '/health-check-unlinked-mentions.php';
require_once __DIR__ . '/health-check-cf-security-headers.php';
require_once __DIR__ . '/health-check-cf-edge-posture.php';
require_once __DIR__ . '/health-check-rights-signals.php';
// The public ledger CI status probe (GitHub runs API, no auth).
require_once __DIR__ . '/health-check-ledger-ci.php';
require_once __DIR__ . '/health-check-rights-anchored.php';
require_once __DIR__ . '/health-check-ml-cousins.php';
// Cadence deviations (publish and cron rhythms).
require_once __DIR__ . '/health-check-ml-cadence.php';
require_once __DIR__ . '/health-contrast-tokens.php';
// The usage tier that contrast_tokens' own coverage sentence asks for. Loaded
// after it: the check calls into this module, not the reverse.
require_once __DIR__ . '/health-contrast-usage.php';
// Motion that asks first (report only): rides the contrast-usage parser and
// sheet population. Loaded after it for the same reason as above.
require_once __DIR__ . '/health-motion-scan.php';
require_once __DIR__ . '/health-indexing.php';
require_once __DIR__ . '/health-unmatched-paths.php';
// The dataset that can tell a dead sensor from a quiet day, and the live half of
// the theme's declared-vs-served preset guard.
require_once __DIR__ . '/health-check-machine-reader-liveness.php';
require_once __DIR__ . '/health-check-theme-presets.php';
require_once __DIR__ . '/health-check-analytics-ingest.php';

/**
 * The common result envelope of one check.
 */
function sn_health_pack_check( $label, $findings, $fix_hint = '', $skipped = null ) {
	return array(
		'count'    => count( $findings ),
		'findings' => $findings,
		'label'    => $label,
		'fix_hint' => $fix_hint,
		// NULL means the check RAN. A non-empty string is the reason it did not
		// (no AI provider, no theme palette, no site host). A check that could
		// not run also has zero findings, so without this field the tally would
		// count it as a pass. The key is always present; an envelope without it
		// comes from an older cached scan and reads as "ran".
		'skipped'  => ( is_string( $skipped ) && '' !== $skipped ) ? $skipped : null,
	);
}
