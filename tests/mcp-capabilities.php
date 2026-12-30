<?php
/**
 * Standalone tests for the MCP capabilities module (allowlist SoT, protocol
 * negotiation, server info). Sub-project B of the machine-readability program.
 *
 * @since plugin v9.22.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_MCP_TEST', true );
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', '9.22.0' ); }
if ( ! function_exists( 'get_bloginfo' ) ) { function get_bloginfo( $k = '' ) { return 'name' === $k ? 'Signal & Noise' : ''; } }
// Registry-aware apply_filters stub: with no filter registered it returns $v
// unchanged (identical to the old pass-through, so every existing filter-less
// assertion is unaffected); add_test_filter() lets the serverInfo-label test
// exercise the real override path. Extra args (e.g. the $door passed alongside
// the base) are ignored by the stub, matching WP's tolerant calling convention.
$GLOBALS['__filters'] = array();
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $h, $v ) {
		foreach ( $GLOBALS['__filters'][ $h ] ?? array() as $cb ) { $v = $cb( $v ); }
		return $v;
	}
}
function add_test_filter( $h, $cb ) { $GLOBALS['__filters'][ $h ][] = $cb; }
function clear_test_filters() { $GLOBALS['__filters'] = array(); }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "MCP capabilities — plugin v9.22.0\n\n";

$list = sn_mcp_allowlist();
ok( is_array( $list ) && count( $list ) === 53, 'read-door allowlist has exactly 53 slugs (-> 53: content-form-status 2026-12-30; -> 52: spanish-notes-status 2026-12-29; -> 51: get-analytics-summary retired 2026-12-26; - shape-stability; + indexing-requests; + search-unanswered; + live-now 23.2.0; + analytics-dual-write; 21.1.0 ADDED archive-status and ai-models-status; 19.3.0 wave 4 RETIRED four absorbed singles; forms-spam-scan ADDED, the entries the content rules would mark; north-star ADDED, the weekly engaged readers and their supporting metrics; 18.0.0 ADDED edge-errors-summary, the 5xx rollup on its own; 17.9.2 ADDED edge-sampling-probe, two live GraphQL reads that settle what the stored edge figures cannot (#1002); 17.0.0 ADDED get-machine-readers-crosstab + get-rights-reads, the ledger reads, and rights-evidence, the stored monthly records; 16.8.0 ADDED jev-tags; 16.7.0 ADDED jev-tells; 16.6.0 ADDED jev-meter; 16.5.0 ADDED jev-query-fit; 16.4.0 ADDED jev-lanes; 16.3.0 ADDED jev-notes, the stored Jev pass; 16.2.0 ADDED bing-search-performance, the Bing twin; 15.11.0 ADDED zenodo-status, the DOI ledger; 15.2.0 ADDED keyring-status, sources and verdicts, never a value; v14.9.0 ADDED cloudflare-status, the monitor: token, zone, firewall; v14.6.1 ADDED posts-signals, the Posts tab as data so the three flags are read, not re-derived; v13.92.0 ADDED cache-freshness, the verdict six releases were verified by asking a human to read a widget; v13.90.0 ADDED watches, the agent reader beside the morning brief; v13.88.0 ADDED shape-stability, the first reader the shape ledger has had; v13.86.0 ADDED purge-verification-log, the rows behind the five aggregate numbers both cache widgets render; v13.76.0 ADDED reader-anomalies, the first ML consumer in the machine-reader subsystem; v13.68.0 ADDED inbound-pass; v13.63.0 ADDED search-coverage; v13.62.0 ADDED family-drift; v13.57.0 ADDED search-performance/search-drift/search-crossexam, the weave Phase 1 sources; v13.45.0 ADDED draft-echoes, a single with no consolidated home and no prior verdict; v13.1.0 ADDED sn-status + sn-metrics, the sectioned-batch coherence readouts, new-alongside-old; v13.0.0 wave 2 retired 5: pattern-adoption-scan to sn-scan, list-posts + get-post-content to sn-posts, and the get-insights/get-narration pair; v12.11.0 had ADDED login-defense-ipv6-criterion; wave 1 (v12.0.0) retired 15)' );
ok( in_array( 'signal-noise/sn-validate', $list, true ), 'v10.30.0: sn-validate is allowlisted on the read door' );
ok( ! in_array( 'signal-noise/ai-cache-probe-status', $list, true ), '19.3.0 wave 4 retired it (was v10.69.0: ai-cache-probe-status is allowlisted on the read door — registering the ability alone would leave it invisible to MCP' );
ok( in_array( 'signal-noise/topic-clusters', $list, true ), 'v10.21.0: topic-clusters is allowlisted on the read door' );
// v13.45.0. draft-echoes had NO recorded verdict anywhere — not retired, not
// absorbed, never accounted for. It joins the door as a SINGLE, beside its two
// read_corpus siblings above.
//
// AND NOT AS AN sn-scan TYPE, which is where the plan first put it. sn-scan
// takes a SCOPE and walks the corpus; draft-echoes REQUIRES post_id and scores
// ONE draft against everything else — its own description calls it "the same
// kernel as sn-scan's near_duplicate, asked from the other direction: one document
// against many, rather than all pairs". near_duplicate already IS the
// corpus-walk direction. Forcing a single-target query into a scope-based tool
// would misreport what it does and give it a scope it cannot honour.
ok( in_array( 'signal-noise/draft-echoes', $list, true ), 'v13.45.0: draft-echoes is allowlisted on the read door' );
ok( ! in_array( 'signal-noise/cadence-flags', $list, true ), '19.3.0 wave 4: cadence-flags retired from the read door, sn-status{cadence} serves it' );
ok( in_array( 'signal-noise/sn-posts', $list, true ), 'v10.26.0: sn-posts is allowlisted on the read door' );
ok( in_array( 'signal-noise/sn-site-facts', $list, true ), 'v10.26.0: sn-site-facts is allowlisted on the read door' );
ok( in_array( 'signal-noise/sn-status', $list, true ) && in_array( 'signal-noise/sn-metrics', $list, true ), 'v13.1.0: the two sectioned-batch coherence readouts are doored' );
// v13.1.0 — NEW ALONGSIDE OLD holds for the coherence pair: every absorbed
// single stays doored until a telemetry window justifies wave 4 (the exact
// contract waves 1-2 ran under before their retirements).
foreach ( array( 'uptime-status', 'get-deploy-status', 'get-health-scan', 'anchor-status', 'provenance-integrity-status', 'login-defense-ipv6-criterion', 'list-cron-events', 'get-cron-history' ) as $single ) {
	ok( in_array( "signal-noise/$single", $list, true ), "v13.1.0 new-alongside-old: $single stays doored" );
}
// v10.26.0 pinned "NEW ALONGSIDE OLD — list-posts and get-post-content stay
// allowlisted". That invariant was correct while sn-posts was unproven; wave 2
// replaces it with the retirement contract at the bottom of this file (absent
// from BOTH doors AND the absorber present).
ok( ! in_array( 'signal-noise/list-posts', $list, true ) && ! in_array( 'signal-noise/get-post-content', $list, true ), 'v13.0.0 wave 2: list-posts and get-post-content are RETIRED from the read door — sn-posts absorbs both (content is an opt-in field)' );
ok( in_array( 'signal-noise/sn-scan', $list, true ), 'v10.29.0: sn-scan is allowlisted on the read door' );
ok( in_array( 'signal-noise/get-health-scan', $list, true ), 'plugin read is allowlisted' );
// v11.34.0 — THE DOORS NO LONGER SPAN THE THEME NAMESPACE. Every
// signal-and-noise/* slug was either absorbed by sn-site-facts (the ten facts)
// or retired in tier C (the five theme AI tools). The theme's DATA is still
// reachable — sn-site-facts dispatches to those abilities via
// wp_get_ability()->execute(), which this list does not gate — but no theme
// slug is directly callable as an MCP tool any more. Pinned as a deliberate
// property so it cannot happen again by accident.
ok( array() === array_filter( $list, static fn( $s ) => str_starts_with( $s, 'signal-and-noise/' ) ), 'v11.34.0: NO theme slug is on the read door — every one is absorbed or retired' );
ok( in_array( 'signal-noise/sn-site-facts', $list, true ), 'and the tool that absorbed them IS doored — the theme facts stay reachable through it' );
ok( ! in_array( 'signal-noise/purge-all-caches', $list, true ), 'a write ability is NOT allowlisted on the read door' );
// v9.50.0: get-llms-txt is RE-ADDED to the read door by D1 (it was previously
// cut as redundant). This intentionally reverses the old v9.22.0 assertion.
ok( ! in_array( 'signal-and-noise/get-llms-txt', $list, true ), 'v11.34.0: get-llms-txt is RETIRED from the read door — sn-site-facts{llms_txt} serves it (its 18 agent-door calls are not gated by this list)' );

// --- D1: the surviving D1 read-door slug (pattern-adoption-scan moved to the
// wave-2 retirement contract below in v13.0.0 — sn-scan{pattern_adoption}) ---
$new_read_slugs = array(); // get-analytics-events: retired in 19.3.0 wave 4 (sn-metrics{analytics_events}).
foreach ( $new_read_slugs as $slug ) {
	ok( in_array( $slug, $list, true ), "D1 new read-door slug present: $slug" );
}

// --- v9.82.0: the two operational-status reads doored this release ---
$v9820_read_slugs = array(
	'signal-noise/anchor-status',
	'signal-noise/provenance-integrity-status',
	'signal-noise/zenodo-status', // 15.11.0: the DOI ledger, same tier
	'signal-noise/bing-search-performance', // 16.2.0: the Bing reading, same tier
	'signal-noise/jev-notes', // 16.3.0: the stored Jev pass, same tier
	'signal-noise/jev-lanes', // 16.4.0: the stored lane map
	'signal-noise/jev-query-fit', // 16.5.0: the stored fit pass
	'signal-noise/archive-status', // 21.1.0
	'signal-noise/ai-models-status', // 21.1.0
	'signal-noise/analytics-dual-write',
	'signal-noise/jev-meter', // 16.6.0: the Jev meter
	'signal-noise/jev-tells', // 16.7.0: the stored anti-tell pass
	'signal-noise/jev-tags', // 16.8.0: the stored tag-fit pass
	'signal-noise/get-machine-readers-crosstab', // 17.0.0: family x purpose x agent
	'signal-noise/get-rights-reads', // 17.0.0: the rights stream, folded
	'signal-noise/rights-evidence', // 17.0.0: the stored ledger of monthly records
);
foreach ( $v9820_read_slugs as $slug ) {
	ok( in_array( $slug, $list, true ), "v9.82.0 new read-door slug present: $slug" );
	ok( sn_mcp_is_allowed( $slug, SN_MCP_DOOR_READ ) === true, "v9.82.0 read-door slug passes the call gate: $slug" );
}

// --- v10.16.0 (2026-07-30): the near-duplicate cousin scan doors read-only ---

// --- v10.17.0 (2026-07-30): the two candidate generators door read-only ---
foreach ( array( 'signal-noise/keyword-candidates' ) as $slug ) {
	ok( in_array( $slug, $list, true ), "v10.17.0 read-door slug present: $slug" );
	ok( sn_mcp_is_allowed( $slug, SN_MCP_DOOR_READ ) === true, "v10.17.0 read-door slug passes the call gate: $slug" );
}

// The read door splits 15 plugin + 10 theme. Pinning the split (not just the
// total) means a slug added to the wrong namespace block can't hide inside a
// still-correct count.
$read_plugin = array_filter( $list, function ( $s ) { return strpos( $s, 'signal-noise/' ) === 0; } );
$read_theme  = array_filter( $list, function ( $s ) { return strpos( $s, 'signal-and-noise/' ) === 0; } );
ok( count( $read_plugin ) === 53, 'read door carries exactly 53 plugin slugs (-> 53: content-form-status 2026-12-30; -> 52: spanish-notes-status 2026-12-29; -> 51: get-analytics-summary retired 2026-12-26; -> 52: shape-stability retired; -> 53: indexing-requests; -> 52: search-unanswered; -> 51 in 23.2.0: live-now; -> 50: analytics-dual-write; -> 49 in 21.1.0: archive-status + ai-models-status; -> 47 in 19.3.0: wave 4 retired four; -> 51: forms-spam-scan; -> 50: north-star; -> 49 in 18.0.0: edge-errors-summary; -> 48 in 17.9.2: edge-sampling-probe; -> 47 in 17.0.0: get-machine-readers-crosstab + get-rights-reads + rights-evidence; -> 44 in 16.8.0: jev-tags; -> 43 in 16.7.0: jev-tells; -> 42 in 16.6.0: jev-meter; -> 41 in 16.5.0: jev-query-fit; -> 40 in 16.4.0: jev-lanes; -> 39 in 16.3.0: jev-notes; -> 38 in 16.2.0: bing-search-performance; -> 37 in 15.11.0: zenodo-status; -> 36 in 15.2.0: keyring-status; -> 35 in v14.9.0: cloudflare-status; -> 34 in v14.6.1: posts-signals; -> 33 in v13.92.0: cache-freshness; -> 32 in v13.90.0: watches; -> 31 in v13.88.0: shape-stability; -> 30 in v13.86.0: purge-verification-log; -> 29 in v13.76.0: reader-anomalies; -> 28 in v13.68.0: inbound-pass; -> 27 in v13.63.0: search-coverage; -> 26 in v13.62.0: family-drift; -> 25 in v13.57.0: three search-console reads added; -> 22 in v13.45.0: draft-echoes added; -> 21 in v13.1.0: sn-status + sn-metrics added; -> 19 in v13.0.0 wave 2; -> 24 in v12.11.0; 23 in v11.34.0; was 28 before wave 1, plugin-namespace)' );
ok( count( $read_theme ) === 0, 'read door carries ZERO theme slugs (v11.34.0 — sn-site-facts DISPATCHES to them and is itself a plugin-namespace slug)' );
ok( count( array_unique( $list ) ) === count( $list ), 'read allowlist has no duplicate slugs' );

ok( sn_mcp_is_allowed( 'signal-noise/get-health-scan' ) === true, 'is_allowed true for an allowlisted slug' );
ok( sn_mcp_is_allowed( 'signal-noise/run-narration' ) === false, 'is_allowed false for a non-allowlisted slug' );

$info = sn_mcp_server_info();
ok( ( $info['name'] ?? '' ) === 'Signal & Noise (Read)', 'read-door server_info name = branded base + door label' );
ok( ( $info['version'] ?? '' ) === '9.22.0', 'server_info carries SNT_VERSION' );

ok( sn_mcp_negotiate_version( '2025-06-18' ) === '2025-06-18', 'negotiate echoes a supported client version' );
ok( sn_mcp_negotiate_version( '1999-01-01' ) === SN_MCP_PROTOCOL_VERSION, 'negotiate falls back to our default for an unknown version' );

// ============================================================
// v9.50.0 — the rw door (POST /mcp-rw)
// ============================================================
echo "\nMCP rw-door allowlist (v9.50.0)\n\n";

$rw = sn_mcp_rw_allowlist();
ok( is_array( $rw ) && count( $rw ) === 22, 'rw allowlist is exactly 22 slugs (content-form-apply 2026-12-30, the Now, Uses and Workflow forms; spanish-notes 2026-12-29, the notes in Spanish; watch-finding-set 2026-12-02, an agent\'s finding on a ripe watch; resume-es-apply 2026-11-12; 21.1.0 + archive-push-existing, the owner-started Internet Archive run; forms-spam-apply, marks only what the rules flag; 17.0.0 + rights-evidence-now, compose and post the month; 16.8.0 + jev-tags-now; 16.7.0 + jev-tells-check + jev-tells-pass; 16.5.0 + jev-fit-now; 16.4.0 + jev-collision-check + jev-lane-map; 16.3.3 + jev-pass-now, the on-demand Jev pass; v13.25.0 WIDENED by 2, owner-directed: the tag-vocabulary pair describe-tags + apply-tag-description beside prune-unused-tags; v13.0.0 wave 2 had retired 4, wave 1 (v12.0.0) 26)' );

// --- exact membership: the 8 plugin slugs, pinned individually ---
// v13.0.0: down to sn-apply, the deliberately-kept AI link pair (see the KEPT
// pin below), and the three no-absorber operations tools.
// v13.25.0: + the tag-vocabulary pair (AI-billed returns-only drafting, and
// an only-if-empty write that never clobbers an owner edit).
$rw_plugin = array(
	'signal-noise/sn-apply',
	'signal-noise/purge-all-caches',
	'signal-noise/prune-unused-tags',
	'signal-noise/forms-spam-apply',
	'signal-noise/resume-es-apply', // 2026-11-12: the Spanish CV without a release
	'signal-noise/spanish-notes', // 2026-12-29: the queue of the notes in Spanish and the read mark
	'signal-noise/content-form-apply', // 2026-12-30: the Now, Uses and Workflow forms, as their own save
	'signal-noise/unschedule-cron-event',
	'signal-noise/ai-link-apply',
	'signal-noise/ai-pair-suggest',
	'signal-noise/describe-tags',
	'signal-noise/apply-tag-description',
	'signal-noise/jev-pass-now',
	'signal-noise/jev-collision-check',
	'signal-noise/jev-lane-map',
	'signal-noise/jev-fit-now',
	'signal-noise/archive-push-existing', // 21.1.0
	'signal-noise/jev-tells-check',
	'signal-noise/jev-tells-pass',
	'signal-noise/jev-tags-now',
	'signal-noise/rights-evidence-now', // 17.0.0
	'signal-noise/watch-finding-set', // 2026-12-02: text only, against a ripe watch's current key
);
ok( count( $rw_plugin ) === 22, 'sanity: the pinned plugin rw list itself is 22 (content-form-apply; spanish-notes; watch-finding-set; resume-es-apply; 21.1.0 + archive-push-existing; forms-spam-apply; 17.0.0 was 16)' );
foreach ( $rw_plugin as $slug ) {
	ok( in_array( $slug, $rw, true ), "rw-door plugin slug present: $slug" );
}
ok( array() === array_filter( $rw, static fn( $s ) => str_starts_with( $s, 'signal-and-noise/' ) ), 'v11.34.0: NO theme slug is on the rw door either — the five theme AI tools retired with tier C' );
ok( count( $rw_plugin ) === count( $rw ), 'the pinned list IS the whole door — nothing doored that this suite does not name' );

ok( count( array_unique( $rw ) ) === count( $rw ), 'rw allowlist has no duplicate slugs' );
ok( count( array_intersect( $rw, sn_mcp_allowlist() ) ) === 0, 'rw allowlist never duplicates a read-door slug' );

// --- explicit ABSENCE of the excluded slugs, from the rw door ---
$excluded = array(
	'signal-noise/run-cron-event',
	'signal-noise/ai-orphan-apply',
	'signal-noise/merge-tags',
	'signal-noise/clear-template-overrides',
	'signal-noise/run-health-scan',     // too slow for the wire, see below; it runs daily and from the "Run scan" button.
	'signal-noise/schedule-cron-event', // `wp ability run` and the Abilities REST route only.
);
foreach ( $excluded as $slug ) {
	ok( ! in_array( $slug, $rw, true ), "excluded slug absent from rw door: $slug" );
	ok( ! in_array( $slug, sn_mcp_allowlist(), true ), "excluded slug absent from read door too: $slug" );
}

// --- v9.82.0: run-health-scan stays off BOTH doors, on purpose ---
// The MCP layer dispatches synchronously with no timeout or execution budget;
// the scan is ~35s today and up to ~105s during an outage, behind Cloudflare's
// ~100s edge cap. Pinned here so the exclusion is a decision, not an oversight
// — if someone doors it, this suite goes red and they have to read the WHY
// comment on sn_mcp_rw_allowlist() before overriding it.
ok( ! in_array( 'signal-noise/run-health-scan', $rw, true ), 'run-health-scan absent from the rw door (sync dispatch vs the ~100s edge cap)' );
ok( ! in_array( 'signal-noise/run-health-scan', sn_mcp_allowlist(), true ), 'run-health-scan absent from the read door too (it is not a read)' );
ok( sn_mcp_is_allowed( 'signal-noise/run-health-scan', SN_MCP_DOOR_READ ) === false, 'run-health-scan rejected by the read-door call gate' );
ok( sn_mcp_is_allowed( 'signal-noise/run-health-scan', SN_MCP_DOOR_RW ) === false, 'run-health-scan rejected by the rw-door call gate' );
// Its results stay reachable: the doored read ability serves the cached scan.
ok( in_array( 'signal-noise/get-health-scan', sn_mcp_allowlist(), true ), 'get-health-scan IS doored — run-health-scan results stay agent-reachable without the long call' );

// anchor-sweep was the one non-readonly slug doored in v9.82.0. v11.34.0
// retired it — sn-apply{change.type:anchor_sweep} performs the same sweep, and
// it had zero MCP calls in the 30-day window.
ok( sn_mcp_is_allowed( 'signal-noise/anchor-sweep', SN_MCP_DOOR_RW ) === false, 'v11.34.0: anchor-sweep is RETIRED from the rw door — sn-apply{anchor_sweep} absorbs it' );
ok( sn_mcp_is_allowed( 'signal-noise/anchor-sweep', SN_MCP_DOOR_READ ) === false, 'anchor-sweep is NOT allowed on the read door (it acts, it does not read)' );

// --- sn_mcp_allowlist_for_door: the one door -> allowlist resolver ---
ok( sn_mcp_allowlist_for_door( SN_MCP_DOOR_READ ) === sn_mcp_allowlist(), 'allowlist_for_door(read) resolves to the read allowlist' );
ok( sn_mcp_allowlist_for_door( SN_MCP_DOOR_RW ) === sn_mcp_rw_allowlist(), 'allowlist_for_door(rw) resolves to the rw allowlist' );
ok( sn_mcp_allowlist_for_door( 'read' ) === sn_mcp_allowlist(), 'allowlist_for_door accepts the plain "read" string' );

// --- sn_mcp_is_allowed is per-door: the CALL gate, not just the list ---
// The per-door gate, exercised on a slug that is STILL rw-only (ai-alt-suggest
// retired in v11.34.0; the property is about the DOOR, not that tool).
ok( sn_mcp_is_allowed( 'signal-noise/sn-apply' ) === false, 'an rw-only slug is NOT allowed on the read door (default)' );
ok( sn_mcp_is_allowed( 'signal-noise/sn-apply', SN_MCP_DOOR_READ ) === false, 'an rw-only slug is NOT allowed on the read door (explicit)' );
ok( sn_mcp_is_allowed( 'signal-noise/sn-apply', SN_MCP_DOOR_RW ) === true, 'an rw-only slug IS allowed on the rw door' );
ok( sn_mcp_is_allowed( 'signal-noise/get-health-scan', SN_MCP_DOOR_RW ) === false, 'a read-only slug is NOT allowed on the rw door (no duplication)' );
foreach ( $excluded as $slug ) {
	ok( sn_mcp_is_allowed( $slug, SN_MCP_DOOR_READ ) === false, "excluded slug rejected on read door: $slug" );
	ok( sn_mcp_is_allowed( $slug, SN_MCP_DOOR_RW ) === false, "excluded slug rejected on rw door: $slug" );
}

// --- serverInfo distinguishes the rw door ---
$read_info = sn_mcp_server_info( SN_MCP_DOOR_READ );
$rw_info   = sn_mcp_server_info( SN_MCP_DOOR_RW );
ok( $read_info['name'] === 'Signal & Noise (Read)', 'read-door server_info name = base + (Read)' );
ok( $rw_info['name'] === 'Signal & Noise (Write)', 'rw-door server_info name = base + (Write)' );
ok( $rw_info['name'] !== $read_info['name'], 'rw-door server_info name differs from the read door' );
ok( strpos( $rw_info['name'], 'Signal & Noise' ) === 0, 'rw-door server_info name still carries the branded base' );
// The branded base is filterable so an owner can rename both doors at once.
add_test_filter( 'sn_mcp_server_label', function () { return 'Juanlentino'; } );
ok( sn_mcp_server_info( SN_MCP_DOOR_READ )['name'] === 'Juanlentino (Read)', 'sn_mcp_server_label filter renames the base on both doors' );
clear_test_filters();
ok( $rw_info['version'] === $read_info['version'], 'both doors report the same plugin version' );

ok( ! in_array( 'signal-noise/draft-release-notes', sn_mcp_rw_allowlist(), true ), 'v10.0.0: draft-release-notes is off the rw door (ability retired)' );

echo "Group: the remote analytics slugs never join the laptop door's lists\n";
// Pinned HERE, in the allowlist's own suite, and not only in the remote suite:
// whoever widens sn_mcp_allowlist() next will be running this file.
// No filter is registered at this point, so the apply_filters stub is an
// identity pass-through and these two assertions pin the STATIC list only —
// they are not coverage of the sn_mcp_allowlist filter path.
require_once __DIR__ . '/../inc/mcp/mcp-remote-guard.php';
foreach ( sn_mcp_remote_slugs() as $remote_slug ) {
	ok( ! in_array( $remote_slug, sn_mcp_allowlist(), true ), "$remote_slug is absent from the READ allowlist" );
	ok( ! in_array( $remote_slug, sn_mcp_rw_allowlist(), true ), "$remote_slug is absent from the WRITE allowlist" );
}

// ── v11.34.0 — THE RETIREMENT CONTRACT ────────────────────────────────────
// The old invariant ("new alongside old — nothing retires until usage data
// justifies it") is spent: the data arrived. What replaces it is stronger than
// a count, because a count cannot stop a slug drifting back in.
//
// For every retired slug: it is absent from BOTH doors, AND the consolidated
// tool that absorbed it is present. The second half is the one that matters —
// retiring an absorbed tool while its absorber is also gone would delete the
// capability outright, which is the failure this pin exists to make impossible.
echo "\nv11.34.0 retirement contract\n\n";
$retired_to_absorber = array(
	'signal-and-noise/get-theme-version'             => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-latest-theme-tag'          => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-design-tokens'             => 'signal-noise/sn-site-facts',
	'signal-and-noise/list-block-patterns'           => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-active-template-structure' => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-llms-txt'                  => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-seo-route-meta'            => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-page-notes-pillars'        => 'signal-noise/sn-site-facts',
	'signal-and-noise/get-reading-time-for-slug'     => 'signal-noise/sn-site-facts',
	'signal-noise/list-template-overrides'           => 'signal-noise/sn-site-facts',
	'signal-noise/link-candidates'                   => 'signal-noise/sn-scan',
	'signal-noise/duplicate-body-scan'               => 'signal-noise/sn-scan',
	'signal-noise/near-duplicate-scan'               => 'signal-noise/sn-scan',
	'signal-noise/block-migrations-scan'             => 'signal-noise/sn-scan',
	'signal-noise/pattern-adoption-suggest'          => 'signal-noise/sn-scan',
	'signal-noise/pattern-adoption-apply'            => 'signal-noise/sn-apply',
	'signal-noise/block-migrations-apply'            => 'signal-noise/sn-apply',
	'signal-noise/anchor-sweep'                      => 'signal-noise/sn-apply',
	'signal-noise/regenerate-og-card'                => 'signal-noise/sn-apply',
	'signal-noise/ai-alt-apply'                      => 'signal-noise/sn-apply',
	'signal-noise/ai-drift-apply'                    => 'signal-noise/sn-apply',
	// ── v13.0.0: wave 2 ──
	'signal-noise/pattern-adoption-scan'             => 'signal-noise/sn-scan',
	'signal-noise/list-posts'                        => 'signal-noise/sn-posts',
	'signal-noise/get-post-content'                  => 'signal-noise/sn-posts',
	'signal-noise/block-migrations-suggest'          => 'signal-noise/sn-scan',
	'signal-noise/update-post-surfaces'              => 'signal-noise/sn-apply',
	// ── 19.3.0 — wave 4, first four (telemetry read 2026-09-27: 0-2 read-door calls each) ──
	'signal-noise/ai-cache-probe-status'             => 'signal-noise/sn-status',
	'signal-noise/cadence-flags'                     => 'signal-noise/sn-status',
	'signal-noise/get-rss-stats'                     => 'signal-noise/sn-metrics',
	'signal-noise/get-analytics-events'              => 'signal-noise/sn-metrics',
	// Wave 4, the fifth (telemetry read 2026-12-26: 2 read-door calls in 30 days).
	'signal-noise/get-analytics-summary'             => 'signal-noise/sn-metrics',
);
$all_doors = array_merge( sn_mcp_allowlist(), sn_mcp_rw_allowlist() );
foreach ( $retired_to_absorber as $retired => $absorber ) {
	ok( ! in_array( $retired, $all_doors, true ), "retired from BOTH doors: $retired" );
	ok( in_array( $absorber, $all_doors, true ), "  ...and its absorber $absorber is still doored" );
}

// Tier C had NO absorber. Retiring these was an owner decision taken with the
// consequence stated: they lose their MCP path and gain no equivalent. They
// stay registered, internally callable and REST-reachable — this list is the
// MCP door only. Pinned so the absence is a decision on the record.
$retired_without_absorber = array(
	'signal-noise/ai-alt-suggest', 'signal-noise/ai-alt-inline-suggest',
	'signal-noise/ai-drift-suggest', 'signal-noise/ai-orphan-suggest',
	'signal-noise/ai-link-suggest', 'signal-noise/ai-generate-excerpt',
	'signal-noise/ai-generate-meta-description', 'signal-noise/ai-generate-og-card-title',
	'signal-noise/suggest-tags', 'signal-noise/run-audit-prune',
	'signal-noise/get-audit-log', 'signal-noise/export-audit-log',
	'signal-noise/dismiss-candidate',
	'signal-noise/prepop-dismiss', // since deleted with the auto-generated notice (2026-10-05); kept as the record of the door decision.
	'signal-and-noise/ai-generate-page-note-summary', 'signal-and-noise/ai-suggest-block-pattern',
	'signal-and-noise/ai-validate-brand-alignment', 'signal-and-noise/ai-generate-pattern-content',
	'signal-and-noise/ai-rewrite-in-brand-voice',
);
foreach ( $retired_without_absorber as $slug ) {
	ok( ! in_array( $slug, $all_doors, true ), "tier C, no absorber, retired by decision: $slug" );
}
ok( 19 === count( $retired_without_absorber ), 'tier C is NINETEEN tools — if this number grows, someone retired capability without saying so' );

// ── v13.0.0 — wave 2: the insights/narration quartet, retired outright ─────
// Spec'd "retired, not absorbed" since day one. The weekly-report prompt was
// rewritten in the same release; the prompt-text pins live in
// tests/mcp-prompts.php (that harness loads the prompts module, this one
// deliberately does not).
$wave2_retired_outright = array(
	'signal-noise/get-insights', 'signal-noise/get-narration',
	'signal-noise/run-insights-scan', 'signal-noise/run-narration',
);
foreach ( $wave2_retired_outright as $slug ) {
	ok( ! in_array( $slug, $all_doors, true ), "v13.0.0 wave 2, retired outright: $slug" );
}

/* ══ 2026-09-09 — THE VERDICT IS TOTAL ════════════════════════════════════
 * Every list above records a DECISION about some ability. Nothing, until now,
 * asserted that those decisions COVER the abilities that exist. So an ability
 * with no verdict looked exactly like one decided against — and the difference
 * matters: on 2026-09-09 a session read get-insights' absence from the read
 * door as accidental drift and re-added it. It was a wave-2 retirement, spec'd
 * "retired, not absorbed" since day one. The pin above caught it, but only
 * after the change was written, because nothing said where to look.
 * Older precedent, same shape: v13.45.0 doored draft-echoes on finding it "had
 * NO recorded verdict anywhere — not retired, not absorbed, never accounted
 * for."
 *
 * THE STANDING RULE (owner, 2026-09-09): an ability that earns a door does not
 * become an isolated tool — it becomes part of a big one, the way
 * anchor_sweep is a change type of sn-apply rather than its own slug.
 *
 * The population is DERIVED from source, so a NEW ability is unclassified the
 * moment it registers and this suite names it. Theme abilities are out of scope
 * (separate repo, not checked out in this lane); they are covered by the
 * blanket assertions above — no signal-and-noise/* slug on either door.
 * ════════════════════════════════════════════════════════════════════════ */
$verdict_population = array();
$verdict_iter = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/inc', FilesystemIterator::SKIP_DOTS ) );
foreach ( $verdict_iter as $verdict_file ) {
	if ( ! $verdict_file->isFile() || 'php' !== strtolower( $verdict_file->getExtension() ) ) { continue; }
	$verdict_src = (string) file_get_contents( $verdict_file->getPathname() );
	// BOTH quote styles. WPCS prefers single quotes, but a guard that depends on a
	// style rule is a guard with a hole: a double-quoted registration would be
	// invisible to it and read as "no such ability" rather than "unclassified".
	// Found by a control that happened to plant a double-quoted probe.
	if ( preg_match_all( '/wp_register_ability\s*\(\s*[\'"](signal-noise\/[a-z0-9-]+)[\'"]/', $verdict_src, $vm ) ) {
		foreach ( $vm[1] as $vs ) { $verdict_population[ $vs ] = true; }
	}
	// Loop-registered tables put the slug in an ARRAY KEY, not a call argument.
	if ( preg_match( '/wp_register_ability\s*\(\s*\$/', $verdict_src )
		&& preg_match_all( '/[\'"](signal-noise\/[a-z0-9-]+)[\'"]\s*=>\s*array\(/', $verdict_src, $vk ) ) {
		foreach ( $vk[1] as $vs ) { $verdict_population[ $vs ] = true; }
	}
}
ok( count( $verdict_population ) >= 90, 'verdict scan resolved the ability population from source (' . count( $verdict_population ) . ' found, floor 90) — a scan resolving nothing would report total coverage over an empty set' );

// Remote twins carry their own slug on the REMOTE door, which is not $all_doors.
$verdict_remote_door = array_values( array_filter( array_keys( $verdict_population ),
	static fn( $s ) => str_starts_with( $s, 'signal-noise/remote-' ) ) );

// Reachable through a BIG tool rather than a slug of their own. This is the rule,
// not an exception: capability belongs in a consolidated tool.
$verdict_absorbed_by_section = array(
	'signal-noise/corpus-integrity-scan'       => 'sn-status{corpus_integrity}',
	'signal-noise/cron-health-summary'         => 'sn-status{cron_health}',
	'signal-noise/get-collector-status'        => 'sn-status{collector}',
	'signal-noise/analytics-recompute-status'  => 'sn-status{recompute}', // 19.4.3
	'signal-noise/bot-signals'                 => 'sn-status{bot_signals}',
	'signal-noise/mail-status'                 => 'sn-status{mail}', // 2026-12-29
	// 15.8.0: the SN Queue widget's read. An agent gets the same rows from
	// sn-posts (status future/publish with post_date); the widget's labels
	// are a painting concern, not a capability.
	'signal-noise/content-queue'               => 'sn-posts',
	'signal-noise/get-404-log'                 => 'sn-metrics{404_log}',
	'signal-noise/get-analytics-top-content'   => 'sn-metrics{analytics_top_content}',
	'signal-noise/get-analytics-sources'       => 'sn-metrics{analytics_sources}',
	'signal-noise/get-analytics-series'        => 'sn-metrics{analytics_series}',
	'signal-noise/get-analytics-geography'     => 'sn-metrics{analytics_geography}',
	'signal-noise/get-analytics-devices'       => 'sn-metrics{analytics_devices}',
	'signal-noise/get-analytics-journeys'      => 'sn-metrics{analytics_journeys}',
	'signal-noise/analytics-query'             => 'sn-metrics{analytics_query}',
	'signal-noise/analytics-rows'              => 'sn-metrics{analytics_rows}',
	'signal-noise/get-analytics-vitals'        => 'sn-metrics{analytics_vitals}',
	'signal-noise/analytics-fields'            => 'sn-metrics{analytics_fields}',
	'signal-noise/analytics-sessions'          => 'sn-metrics{analytics_sessions}',
	'signal-noise/bot-signals-flagged'         => 'sn-metrics{bot_signals_flagged}', // 2026-11-11: owner-only, local door only
	'signal-noise/relay-networks'              => 'sn-metrics{relay_networks}', // 2026-11-22: owner-only, local door only
	'signal-noise/get-machine-readers-summary' => 'sn-metrics{machine_readers}',
	// v13.108.0 — BUILT. Was absorption-planned below; sn-posts now carries it as
	// include_dossier:true, bounded to scope.kind "post_ids" and capped at 5.
	'signal-noise/note-dossier'                => 'sn-posts{include_dossier}',
);

// DECIDED, NOT YET BUILT. Empty as of v13.108.0: note-dossier's absorber was
// built in the same release the verdict was recorded, so the row moved up into
// the absorbed set rather than lingering. The list stays — it is the honest home
// for a decision whose absorber does not exist yet, and pretending an absorber
// carries something it does not is how a claim outruns the code.
$verdict_absorption_planned = array();

$verdict_covered = array_merge(
	sn_mcp_allowlist(), sn_mcp_rw_allowlist(), $verdict_remote_door,
	array_keys( $verdict_absorbed_by_section ), array_keys( $verdict_absorption_planned ),
	array_keys( $retired_to_absorber ), $retired_without_absorber,
	$wave2_retired_outright, $excluded
);
$verdict_unclassified = array_values( array_diff( array_keys( $verdict_population ), $verdict_covered ) );
sort( $verdict_unclassified );
ok( array() === $verdict_unclassified, 'EVERY registered plugin ability carries a door verdict — doored, absorbed, retired, excluded, or absorption-planned' . ( $verdict_unclassified ? ' — NO VERDICT RECORDED: ' . implode( ', ', $verdict_unclassified ) . ' (decide it and add it to a list above; do not delete this assertion)' : '' ) );
ok( 0 === count( $verdict_absorption_planned ), 'NO ability is decided-but-unbuilt — note-dossier\'s absorber (sn-posts{include_dossier}) was built in v13.108.0. A row here falls by BUILDING the absorber, never by deleting it' );


// ── v13.0.0 — THE KEPT PAIR, pinned as a pair ──────────────────────────────
// The spec's mapping calls ai-pair-suggest and ai-link-apply absorbed; the
// shipped code disproves it — sn-scan deliberately emits apply_hint:null for
// link_candidates because ai-link-apply validates a positional fingerprint
// only the AI-mediated suggest can produce. No sn-apply bridge exists.
// Retiring either half alone would strand the other; retiring both would
// DELETE the AI link flow over MCP. Whoever builds the fingerprint bridge
// gets to retire them — until then this pin holds the pair on the door.
ok( in_array( 'signal-noise/ai-pair-suggest', $all_doors, true ) && in_array( 'signal-noise/ai-link-apply', $all_doors, true ), 'v13.0.0: the AI link pair stays doored TOGETHER — no sn-apply bridge exists for its fingerprint contract' );

/* ════════════════════════════════════════════════════════════════════════
 * READ DOOR = READONLY ANNOTATION (enforcement audit 2026-09-11, Phase 3).
 *
 * The permission policy says the readonly annotation "is a
 * CLAIM; the execute callback is the evidence", and nothing checked the
 * claim against the doors. Two consumers now key on it: the MCP tool
 * projection (readOnlyHint) and the rw run-route guard
 * (sn_mcp_rw_guard_run_route steps aside for readonly => true). A write
 * ability registered with readonly => true walks past that guard; a read
 * ability without it gets the door's credential check on the run route.
 *
 * Derived from source, same walk as the verdict scan above. Loop-registered
 * tables (one wp_register_ability( $slug ...) call fed by an array) share
 * the single annotation that follows the call.
 * ════════════════════════════════════════════════════════════════════════ */
$ro_map  = array(); // slug => bool (true = readonly annotation is literally true)
$ro_iter = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/inc', FilesystemIterator::SKIP_DOTS ) );
foreach ( $ro_iter as $ro_file ) {
	if ( ! $ro_file->isFile() || 'php' !== strtolower( $ro_file->getExtension() ) ) { continue; }
	$ro_src = (string) file_get_contents( $ro_file->getPathname() );
	// Literal registrations: the chunk from one call to the next carries its annotation.
	$ro_chunks = preg_split( '/(?=wp_register_ability\s*\()/', $ro_src );
	foreach ( $ro_chunks as $chunk ) {
		if ( ! preg_match( '/^wp_register_ability\s*\(\s*[\'"](signal-noise\/[a-z0-9-]+)[\'"]/', $chunk, $cm ) ) { continue; }
		$ro_map[ $cm[1] ] = (bool) preg_match( '/[\'"]readonly[\'"]\s*=>\s*true/', $chunk );
	}
	// Loop registrations: every array-key slug in the file takes the annotation after the call.
	if ( preg_match( '/wp_register_ability\s*\(\s*\$.*?[\'"]readonly[\'"]\s*=>\s*(true|false)/s', $ro_src, $lm )
		&& preg_match_all( '/[\'"](signal-noise\/[a-z0-9-]+)[\'"]\s*=>\s*array\(/', $ro_src, $lk ) ) {
		foreach ( $lk[1] as $ls ) { if ( ! array_key_exists( $ls, $ro_map ) ) { $ro_map[ $ls ] = 'true' === $lm[1]; } }
	}
}
ok( count( $ro_map ) >= 90, 'readonly scan resolved the ability population from source (' . count( $ro_map ) . ' found, floor 90)' );

$ro_missing = array_values( array_filter( sn_mcp_allowlist(), static fn( $s ) => empty( $ro_map[ $s ] ) ) );
ok( array() === $ro_missing, 'every READ-door slug is registered with readonly => true' . ( $ro_missing ? ' — NOT: ' . implode( ',', $ro_missing ) : '' ) );
// An rw slug MAY be readonly => true when the "write" is a billed AI call and
// the ability returns only — the annotation stays honest and the door stays
// on the spend. Named, not inferred: a new one has to be argued onto this list.
// The run-route guard keys on rw-allowlist membership BEFORE the annotation
// (sn_mcp_rw_guard_run_route_applies), so these do not walk past it.
$rw_readonly_billed = array( 'signal-noise/describe-tags' );
$ro_leaked = array_values( array_filter( sn_mcp_rw_allowlist(), static fn( $s ) => ! empty( $ro_map[ $s ] ) && ! in_array( $s, $rw_readonly_billed, true ) ) );
ok( array() === $ro_leaked, 'no RW-door slug is readonly => true except the named AI-billed returns-only ones' . ( $ro_leaked ? ' — LEAKED: ' . implode( ',', $ro_leaked ) : '' ) );
foreach ( $rw_readonly_billed as $s ) { ok( ! empty( $ro_map[ $s ] ), "named exception $s really is readonly => true (else the exception is stale)" ); }
$ro_unseen = array_values( array_filter( array_merge( sn_mcp_allowlist(), sn_mcp_rw_allowlist() ), static fn( $s ) => ! array_key_exists( $s, $ro_map ) ) );
ok( array() === $ro_unseen, 'every doored slug was found by the scan (an unseen slug would pass the rw pin vacuously)' . ( $ro_unseen ? ' — UNSEEN: ' . implode( ',', $ro_unseen ) : '' ) );
// Negative control: the scan can tell true from false.
ok( isset( $ro_map['signal-noise/sn-apply'] ) && false === $ro_map['signal-noise/sn-apply'] && isset( $ro_map['signal-noise/sn-posts'] ) && true === $ro_map['signal-noise/sn-posts'], 'control: sn-apply reads false and sn-posts reads true' );

echo "\n-- sn_mcp_get_ability: a lookup asks the registry before fetching (#1214) --\n";
// wp_get_ability() on an unregistered name emits an E_USER_NOTICE from the
// registry; with WP_DEBUG_DISPLAY that lands in the JSON body. Every MCP
// lookup goes through this helper, which asks wp_has_ability() first.
$GLOBALS['__registry'] = array( 'signal-noise/sn-status' => (object) array( 'name' => 'signal-noise/sn-status' ) );
$GLOBALS['__fetched']  = array();
function wp_has_ability( $n ) { return isset( $GLOBALS['__registry'][ $n ] ); }
function wp_get_ability( $n ) { $GLOBALS['__fetched'][] = $n; return $GLOBALS['__registry'][ $n ] ?? null; }
ok( $GLOBALS['__registry']['signal-noise/sn-status'] === sn_mcp_get_ability( 'signal-noise/sn-status' ), 'a registered slug resolves to its ability' );
ok( null === sn_mcp_get_ability( 'signal-noise/does-not-exist' ), 'an unregistered slug resolves to null' );
ok( array( 'signal-noise/sn-status' ) === $GLOBALS['__fetched'], 'and wp_get_ability() was never called for the unregistered slug' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
