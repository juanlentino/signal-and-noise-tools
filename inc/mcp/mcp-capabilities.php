<?php
/**
 * Signal & Noise: MCP server capabilities (the two door allowlists, door
 * identity, protocol version, server identity). Pure data; no side effects.
 * The two doors are routed in inc/mcp/mcp-endpoint.php.
 *
 * @package SignalNoiseTools
 * @since 9.22.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SN_MCP_PROTOCOL_VERSION' ) ) {
	// Fallback MCP protocol revision. The endpoint echoes the client's requested
	// version when we support it (sn_mcp_negotiate_version), so this is only used
	// when the client asks for something we don't recognize.
	define( 'SN_MCP_PROTOCOL_VERSION', '2025-06-18' );
}

// Door identifiers. The door is per-request CONTEXT: a parameter threaded
// through allowlist resolution, tool projection, and the call gate, never a
// mutable global. Every sn_mcp_* function that behaves differently per door
// takes $door as its last argument, defaulting to the read door.
if ( ! defined( 'SN_MCP_DOOR_READ' ) ) {
	define( 'SN_MCP_DOOR_READ', 'read' );
}
if ( ! defined( 'SN_MCP_DOOR_RW' ) ) {
	define( 'SN_MCP_DOOR_RW', 'rw' );
}

/**
 * The read-door allowlist: ability slugs exposed as read-only MCP tools. This
 * is a security gate: tools/list advertises exactly these and tools/call
 * rejects anything not here (per sn_mcp_is_allowed, for the read door).
 * Slugs resolve through the one global WP_Abilities_Registry.
 *
 * Read-only by curation: every slug here is PURE-READ or READ-REMOTE, never a
 * write/action/AI-billed ability (those live on the rw door only, see
 * sn_mcp_rw_allowlist). tests/mcp-capabilities.php pins the list.
 *
 * @return string[]
 */
function sn_mcp_allowlist() {
	$slugs = array(
		// Not on this door because a consolidated tool answers for them. This
		// list gates the MCP DOOR only: each ability stays registered, answers
		// wp_get_ability()->execute(), serves its internal callers and is
		// REST-reachable behind its own permission_callback. One line here
		// puts one back.
		//   get-latest-theme-tag      -> sn-site-facts{latest_theme_tag}
		//   list-block-patterns       -> sn-site-facts{block_patterns}
		//   get-seo-route-meta        -> sn-site-facts{seo_route_meta}
		//   get-design-system-summary -> sn-site-facts{design_tokens}
		//   link-candidates           -> sn-scan{link_candidates}
		//   pattern-adoption-scan     -> sn-scan{pattern_adoption}
		//   list-posts                -> sn-posts
		//   get-post-content          -> sn-posts (content is an opt-in field)
		//   ai-cache-probe-status     -> sn-status{ai_cache_probe}
		//   cadence-flags             -> sn-status{cadence}
		//   get-rss-stats             -> sn-metrics{rss_stats}
		//   get-analytics-events      -> sn-metrics{analytics_events}
		//   get-analytics-summary     -> sn-metrics{analytics_summary}
		// get-insights is on neither door and has no replacement.
		//
		// Seven singles that sn-status also answers stay here until agents stop
		// calling them: get-health-scan, uptime-status, get-deploy-status,
		// get-cron-history, list-cron-events, anchor-status and
		// provenance-integrity-status. Usage decides, not a date; the next read
		// is due 2027-01-26 (watch wave4_telemetry).
		//
		// Operational reads.
		'signal-noise/get-health-scan',
		'signal-noise/uptime-status',
		'signal-noise/get-deploy-status',
		'signal-noise/get-cron-history',
		'signal-noise/list-cron-events',
		// The IPv6 criterion gauge. The criterion is committed in advance so the
		// NUMBER triggers the call, so the number has to be queryable. LOCAL door
		// only: login-defense telemetry is not part of the analytics-only remote
		// slice.
		'signal-noise/login-defense-ipv6-criterion',
		// Operational status. Both readonly, both sub-second, and what they
		// return is status an agent should be able to see for itself.
		'signal-noise/anchor-status',
		'signal-noise/provenance-integrity-status',
		// The DOI ledger: readonly, sub-second, status an agent citing a note
		// should be able to see for itself.
		'signal-noise/zenodo-status',
		'signal-noise/bing-search-performance', // the Bing reading, same tier as search-performance
		'signal-noise/jev-notes', // the stored Jev pass
		'signal-noise/jev-lanes', // the stored lane map
		'signal-noise/jev-query-fit', // the stored fit pass
		'signal-noise/archive-status', // the Internet Archive push state
		'signal-noise/ai-models-status', // where the AI model lists and prices came from
		'signal-noise/analytics-dual-write', // the stored verdict on the second-generation analytics datasets, and the sampled days
		'signal-noise/jev-meter', // the Jev meter
		'signal-noise/jev-tells', // the stored anti-tell pass
		'signal-noise/jev-tags', // the stored tag-fit pass
		// The machine-readers ledger reads. PURE-READ: snt_mr_fetch() behind a
		// display transient, folded; no post bodies, no UA strings.
		'signal-noise/get-machine-readers-crosstab',
		'signal-noise/get-rights-reads',
		'signal-noise/rights-evidence', // the stored ledger of monthly records; the bytes stay home
		// A deterministic candidate generator: PURE-READ by construction
		// (inc/ml-candidates.php never writes: the kernel proposes, a person
		// decides). It spans non-public statuses so a post can be read before it
		// is published.
		'signal-noise/keyword-candidates',
		'signal-noise/topic-clusters', // the stored topic partition
		// One draft scored against the corpus. A SINGLE, and NOT an sn-scan type:
		// sn-scan takes a SCOPE and walks the corpus (near_duplicate already is
		// that walk), while this REQUIRES post_id and scores ONE draft against
		// everything else. A single-target query given a scope it cannot honor
		// would misreport what it does.
		'signal-noise/draft-echoes',
		// Consolidated tools, both PURE-READ by construction: sn-posts reuses
		// inc/corpus-inspect.php's own primitives; sn-site-facts only dispatches
		// to read abilities (the theme's and list-template-overrides), never
		// writes.
		'signal-noise/sn-posts',
		'signal-noise/sn-site-facts',
		// Consolidated, PURE-READ by construction: every adapter behind sn-scan
		// calls the same internal functions the scan abilities call (never
		// wp_get_ability()), and orphan_media wraps the pure-SQL
		// sn_health_check_orphaned_media(), never the AI-gated ai-orphan-suggest
		// path. Writes nothing, ever.
		'signal-noise/sn-scan',
		// Consolidated, PURE-READ by construction: every check in
		// inc/sn-validate-checks.php and inc/sn-validate-checks-media.php is a
		// read + compute, never a write, and never a model call (pinned by
		// tests/abilities-sn-validate.php acceptance test 6).
		'signal-noise/sn-validate',
		// The notes in Spanish: totals, queue, spend and each note; the sn-status `spanish_notes` source.
		'signal-noise/spanish-notes-status',
		// The Now, Uses and Workflow forms with their fingerprints; Workflow rows that stay off the page are counted, never given.
		'signal-noise/content-form-status',
		'signal-noise/purge-verification-log',
		'signal-noise/watches',
		'signal-noise/cache-freshness',
		// The Cloudflare monitor's stored record; the sn-status `cloudflare` source.
		'signal-noise/cloudflare-status',
		// The 5xx rollup on its own; the sn-status `edge_errors` source.
		'signal-noise/edge-errors-summary',
		'signal-noise/north-star',
		'signal-noise/forms-spam-scan',
		// Two LIVE GraphQL reads (sampling + requestSource) that settle what the
		// stored edge figures cannot. Read-only, on demand.
		'signal-noise/edge-sampling-probe',
		// The keyring's sources and verdicts; the sn-status `keyring` source.
		'signal-noise/keyring-status',
		// Read-only over the stored Search Console window; the sn-status sources
		// for search_*.
		'signal-noise/search-performance',
		'signal-noise/search-drift',
		'signal-noise/search-crossexam',
		// Read-only over the stored drift report.
		'signal-noise/family-drift',
		'signal-noise/reader-anomalies',
		// The site right now (the sn-status `live` source); reads the realtime cache only.
		'signal-noise/live-now',
		// Stored index coverage per post; never inspects on read.
		'signal-noise/search-coverage',
		// Queries with impressions and no clicks, arithmetic over the stored
		// query x page rows; never a model.
		'signal-noise/search-unanswered',
		// The indexing guard (request list, stuck flag, publish check) over
		// stored data; never inspects, never requests.
		'signal-noise/indexing-requests',
		// Stored inbound-pass report; never calls the model on read.
		'signal-noise/inbound-pass',
		// The Posts tab as data: per-note signals + the three flags, derived
		// once; never inspects, syncs or probes on read.
		'signal-noise/posts-signals',
		// Two SECTIONED-BATCH readouts on the sn-site-facts pattern: each answers
		// one coherent question, each section keeps its source's exact shape.
		// PURE-READ by construction: both only dispatch to registered read
		// abilities via snt_sn_site_facts_dispatch().
		'signal-noise/sn-status',
		'signal-noise/sn-metrics',
	);

	/**
	 * Filter the read-door MCP tool allowlist. Callbacks MUST return slugs of
	 * abilities that are safe to expose read-only over an admin-gated endpoint.
	 *
	 * @param string[] $slugs
	 */
	return (array) apply_filters( 'sn_mcp_allowlist', $slugs );
}

/**
 * The rw-door allowlist: the owner-approved safe set of write/action/AI-billed
 * abilities exposed over POST /mcp-rw. tests/mcp-capabilities.php pins the
 * list; the read door's tools are never duplicated in here, so a client
 * wanting reads uses the read door.
 *
 * Held OUT on purpose (present on neither door; verify with
 * sn_mcp_is_allowed before ever touching this list):
 *   - signal-noise/run-cron-event: unbounded do_action() dispatch.
 *     snt_cron_run_event_impl() refuses a hook with no `has_action()`
 *     registration, and the ability refuses every `sn_*` internal, but
 *     `has_action()` admits ANY registered action, not only a scheduled cron
 *     event. The hazard is dispatch of arbitrary registered hooks.
 *   - signal-noise/ai-orphan-apply: permanent delete, skips trash, no undo.
 *   - signal-noise/merge-tags: sitewide term reassign + delete.
 *   - signal-noise/clear-template-overrides: wipes Site Editor template rows.
 *   - signal-noise/run-health-scan: too slow to survive the wire. The MCP
 *     layer dispatches synchronously with no timeout and no execution budget;
 *     the scan takes roughly 35s and up to ~105s when something is actually
 *     down, and Cloudflare's ~100s edge cap sits in front of it. Doored, it
 *     would hand an agent a tool that hangs and then dies at the edge. The
 *     results stay reachable through the doored read ability get-health-scan,
 *     so an agent can read the verdict; it cannot cause one.
 *     The scan runs once a day on its own (inc/health-scan-cron.php), and from
 *     the "Run scan" button.
 *
 * @return string[]
 */
function sn_mcp_rw_allowlist() {
	$slugs = array(
		// Not on this door because a consolidated tool answers for them. As on
		// sn_mcp_allowlist(), this gates the MCP DOOR only; every ability stays
		// registered, callable and REST-reachable behind its own
		// permission_callback.
		//   ai-alt-apply             -> sn-apply{change.type:alt_text} (staged
		//                               alt-text rows are not applied by it: see
		//                               inc/sn-apply/restore-revision.php)
		//   ai-drift-apply           -> sn-apply{change.type:drift_replace}
		//   pattern-adoption-suggest -> sn-scan{pattern_adoption}
		//   pattern-adoption-apply   -> sn-apply{change.type:pattern_adoption}
		//   anchor-sweep             -> sn-apply{change.type:anchor_sweep}
		//   regenerate-og-card       -> sn-apply{change.type:og_card}
		//   block-migrations-suggest -> sn-scan{block_migrations} +
		//                               sn-apply{change.type:block_migration}
		//   update-post-surfaces     -> sn-apply{change.type:surfaces}
		//   dismiss-candidate        -> sn-apply{change.type:dismiss}
		//
		// Off this door with NO equivalent, by owner decision: the AI GENERATION
		// tools (alt/drift/orphan/link suggestions, excerpt, meta description,
		// og-card title, page-note summary, block-pattern suggestion + content,
		// brand-voice rewrite + validation), the audit-log trio and
		// run-insights-scan. A zero call count for them in the MCP telemetry is
		// NOT evidence they are unused: it counts MCP doors only, and they have
		// live callers elsewhere (inc/ai-excerpt.php,
		// inc/ai-drift-phrase-suggest.php, the wp-admin AI surfaces). Re-adding
		// one line here restores an MCP path.
		// get-audit-log and export-audit-log are read-only, but their login rows
		// can carry plaintext usernames, so they do not go on the read door either.
		//
		// KEPT ON PURPOSE: ai-pair-suggest + ai-link-apply. sn-scan emits
		// apply_hint:null for link_candidates because ai-link-apply validates a
		// positional fingerprint only the AI-mediated suggest can produce. No
		// sn-apply bridge exists, so taking the pair off would DELETE the AI link
		// flow over MCP, not consolidate it.
		'signal-noise/ai-link-apply',
		'signal-noise/ai-pair-suggest',
		'signal-noise/prune-unused-tags',
		// Marks only entries the rules flag at call time; Forms' Not spam undoes it.
		'signal-noise/forms-spam-apply',
		// The Spanish CV's text, stored, so a Spanish update is never a release; dry run by default, refuses a phone.
		'signal-noise/resume-es-apply',
		// The notes in Spanish: the admin's own buttons (start, stop, again, read, unread); dry run by default.
		'signal-noise/spanish-notes',
		// One of those forms, changed by its named parts and saved as the form saves; dry run by default, needs the form's fingerprint.
		'signal-noise/content-form-apply',
		// The tag-vocabulary pair beside prune-unused-tags: AI-billed returns-only
		// drafting + an only-if-empty write (never clobbers an owner edit; replays
		// answer skipped_nonempty).
		'signal-noise/describe-tags',
		'signal-noise/apply-tag-description',
		'signal-noise/unschedule-cron-event',
		'signal-noise/purge-all-caches',
		// The consolidated write tool. Four ability-level gates (fingerprint/
		// validation/capability/idempotency) on TOP of this door's kill switch,
		// app-password binding, rate limit and audit trail; see
		// inc/abilities-sn-apply.php.
		'signal-noise/sn-apply',
		// One bounded pass over the notes through TypeSafe, idempotent, a fifth of a cent; the rw envelope is the right one.
		'signal-noise/jev-pass-now',
		// The collision gate's two writes: one note now, or the whole map; bounded, idempotent, a cent at most.
		'signal-noise/jev-collision-check',
		'signal-noise/jev-lane-map',
		'signal-noise/jev-fit-now', // the fit pass now
		'signal-noise/archive-push-existing', // start or resume the Internet Archive run over older notes
		'signal-noise/jev-tells-check', // the anti-tell pass on one note
		'signal-noise/jev-tells-pass', // the anti-tell pass over the corpus
		'signal-noise/jev-tags-now', // the tag-fit pass now
		'signal-noise/rights-evidence-now', // compose and post the last month now (publishes to the ledger)
		'signal-noise/watch-finding-set', // an agent's finding on a ripe watch: text only, refused unless the watch is ripe at that key
		// No theme (signal-and-noise/) slug is on this door (tests/mcp-capabilities.php pins 0).
	);

	/**
	 * Filter the rw-door MCP tool allowlist. Callbacks MUST NOT add any of the
	 * slugs held out on purpose, listed on sn_mcp_rw_allowlist().
	 *
	 * @param string[] $slugs
	 */
	return (array) apply_filters( 'sn_mcp_rw_allowlist', $slugs );
}

/**
 * Resolve the allowlist for a door. The one place a door identifier turns
 * into a concrete slug list: every per-door consumer (tools/list, tools/call)
 * calls through here rather than branching on the door itself.
 *
 * @param string $door SN_MCP_DOOR_READ or SN_MCP_DOOR_RW.
 * @return string[]
 */
function sn_mcp_allowlist_for_door( $door ) {
	return SN_MCP_DOOR_RW === $door ? sn_mcp_rw_allowlist() : sn_mcp_allowlist();
}

/**
 * Resolve an ability by slug, asking the registry first.
 *
 * wp_get_ability() on an unregistered name emits an E_USER_NOTICE from the
 * registry, per request; with WP_DEBUG_DISPLAY that lands in the JSON body.
 * Every MCP lookup goes through here so an unknown name is a plain null.
 *
 * @param string $slug
 * @return object|null WP_Ability, or null when no such ability is registered.
 */
function sn_mcp_get_ability( $slug ) {
	$slug = (string) $slug;
	if ( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $slug ) ) {
		return null;
	}
	$ability = wp_get_ability( $slug );
	return $ability ? $ability : null;
}

/**
 * Is a slug exposed over MCP on the given door? Gates tools/call, not just
 * tools/list: a slug excluded from both allowlists is unknown regardless of
 * which door asks, and an rw-only slug is unknown on the read door even if
 * named directly.
 *
 * @param string $slug
 * @param string $door SN_MCP_DOOR_READ (default) or SN_MCP_DOOR_RW.
 * @return bool
 */
function sn_mcp_is_allowed( $slug, $door = SN_MCP_DOOR_READ ) {
	return in_array( (string) $slug, sn_mcp_allowlist_for_door( $door ), true );
}

/**
 * Server identity for the initialize response. Each door's name carries its
 * own label so a client juggling both connections can tell them apart in its
 * own UI.
 *
 * @param string $door SN_MCP_DOOR_READ (default) or SN_MCP_DOOR_RW.
 * @return array{name:string,version:string}
 */
function sn_mcp_server_info( $door = SN_MCP_DOOR_READ ) {
	// Branded base defaults to the site title, falling back to a fixed brand
	// when the title is blank; filterable via 'sn_mcp_server_label' so an owner
	// can rename BOTH doors at once without editing this file. Each door then
	// carries an explicit "(Read)" / "(Write)" label so a client that shows the
	// serverInfo name (rather than the connection's own key) distinguishes them.
	$site = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
	$base = '' !== $site ? $site : 'Signal & Noise';
	$base = (string) apply_filters( 'sn_mcp_server_label', $base, $door );
	$name = $base . ( SN_MCP_DOOR_RW === $door ? ' (Write)' : ' (Read)' );
	return array(
		'name'    => $name,
		'version' => defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '',
	);
}

/**
 * The capability map advertised at initialize AND published in the MCP Server
 * Card (/.well-known/mcp/server-card.json, inc/agent-discovery.php).
 *
 * ONE declaration, two readers. A server card that advertises a capability
 * the handshake does not return is worse than no card: a client provisions
 * against the card, connects, and finds the capability missing. Keeping the
 * map here prevents that drift, and tests/agent-discovery.php pins the two
 * against each other.
 *
 * `listChanged` is false throughout: neither door emits list-changed
 * notifications, so neither advertises them.
 *
 * @return array<string,array<string,bool>>
 */
function sn_mcp_capabilities_map() {
	return array(
		'tools'     => array( 'listChanged' => false ),
		'resources' => array( 'listChanged' => false ),
		'prompts'   => array( 'listChanged' => false ),
	);
}

/**
 * Negotiate the protocol version: echo the client's requested revision when we
 * recognize it, else our pinned default. Makes us robust to spec revisions
 * without a code change.
 *
 * @param string $requested
 * @return string
 */
function sn_mcp_negotiate_version( $requested ) {
	return in_array( (string) $requested, sn_mcp_legacy_protocol_versions(), true ) ? (string) $requested : SN_MCP_PROTOCOL_VERSION;
}

/**
 * Legacy (handshake-era) revisions this server answers for, newest first.
 * 2025-11-25 is the revision Claude's connector client opens with; nothing it
 * changed (tasks, URL elicitation, sampling) touches a tools/resources/prompts
 * server, so echoing it is honest.
 *
 * @return string[]
 */
function sn_mcp_legacy_protocol_versions() {
	return array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
}

/**
 * Every revision this server speaks, modern first, for discover results
 * and UnsupportedProtocolVersion bodies.
 *
 * @return string[]
 */
function sn_mcp_all_protocol_versions() {
	$modern = defined( 'SN_MCP_MODERN_VERSIONS' ) ? SN_MCP_MODERN_VERSIONS : array();
	return array_merge( $modern, sn_mcp_legacy_protocol_versions() );
}
