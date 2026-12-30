# Signal & Noise AI Abilities Catalog

The reference for the Signal & Noise WordPress Abilities: the plugin's abilities, the remote twins of some of them, and the theme's. Counts are not repeated here, because they rot: `tests/mcp-capabilities.php` pins both doors' lists and `tests/mcp-remote-guard.php` the twins, and the `sn://abilities-catalog` resource is the live registry. They are consumed by `wp ability run`, the REST endpoint `/wp-json/wp-abilities/v1/abilities/<slug>/run`, the plugin's two MCP doors, and (for the twins) the remote MCP Worker.

**Machine-readable source:** the live registry is an MCP resource, `sn://abilities-catalog`, on both doors. Query it for schemas; this document is the human map.

**Regenerated from source 2026-09-24** against plugin 18.4.0 and theme 14.3.0: every `wp_register_ability()` call in both repos, and the door allowlists as `sn_mcp_allowlist()` and `sn_mcp_rw_allowlist()` return them. The door sizes are pinned by `tests/mcp-capabilities.php`; the twins' contract by `tests/remote-contract-shapes.php`. Where this file and those disagree, the tests are right.

## Quick reference

**Door:** READ is `signal-noise/v1/mcp`, RW is `signal-noise/v1/mcp-rw`, REMOTE is the sn-remote-mcp Worker's bridge, and — means no MCP door (still reachable by `wp ability run` and the Abilities REST route under its own permission callback).

| Slug | Label | Category | Door |
|---|---|---|---|
| **PLUGIN** | | | |
| `signal-noise/ai-alt-apply` | Apply alt text to an attachment | ai-generation | — |
| `signal-noise/ai-alt-inline-suggest` | Suggest alt text for an inline &lt;img&gt; in a post body | ai-generation | — |
| `signal-noise/ai-alt-suggest` | Suggest alt text for an attachment | ai-generation | — |
| `signal-noise/ai-cache-probe-status` | AI Prompt-Cache Probe Status | diagnostics | — |
| `signal-noise/ai-drift-apply` | Apply replacement for a drifted time-phrase | ai-generation | — |
| `signal-noise/ai-drift-suggest` | Suggest replacement for a drifted time-phrase | ai-generation | — |
| `signal-noise/ai-generate-excerpt` | Generate post excerpt with AI | ai-generation | — |
| `signal-noise/ai-generate-meta-description` | Generate SEO meta description with AI | ai-generation | — |
| `signal-noise/ai-generate-og-card-title` | Generate OG card title with AI | ai-generation | — |
| `signal-noise/ai-link-apply` | Wrap an unlinked mention in an internal link | ai-generation | RW |
| `signal-noise/ai-link-suggest` | Suggest whether an unlinked mention should become a link | ai-generation | — |
| `signal-noise/ai-orphan-apply` | Delete an orphan attachment | ai-generation | — |
| `signal-noise/ai-orphan-suggest` | Suggest orphan-media verdict for an attachment | ai-generation | — |
| `signal-noise/ai-pair-suggest` | Suggest whether two related notes should link | ai-generation | RW |
| `signal-noise/analytics-dual-write` | Analytics: do the new datasets hold what the old one holds? | diagnostics | READ |
| `signal-noise/analytics-query` | Query analytics (via sn-metrics{analytics_query}) | analytics | — |
| `signal-noise/analytics-fields` | Analytics fields (via sn-metrics{analytics_fields}; twin below) | analytics | — |
| `signal-noise/analytics-rows` | Analytics rows (via sn-metrics{analytics_rows}; twin below) | analytics | — |
| `signal-noise/anchor-status` | Provenance anchor overview | diagnostics | READ |
| `signal-noise/anchor-sweep` | Run the anchor upgrade sweep | maintenance | — |
| `signal-noise/apply-tag-description` | Write one tag description | content | RW |
| `signal-noise/bing-search-performance` | Bing Webmaster: the stored window | diagnostics | READ |
| `signal-noise/bot-signals-flagged` | Bot signals: flagged human visitor-days (via sn-metrics{bot_signals_flagged}; local only) | analytics | — |
| `signal-noise/block-migrations-apply` | Apply a block migration to a post | tools | — |
| `signal-noise/block-migrations-suggest` | Generate a block-migration suggestion preview | tools | — |
| `signal-noise/cache-freshness` | Edge Cache Freshness | diagnostics | READ |
| `signal-noise/cadence-flags` | Scan operational rhythms for cadence deviations | tools | — |
| `signal-noise/clear-template-overrides` | Clear database template overrides | maintenance | wp-admin only |
| `signal-noise/cloudflare-status` | Cloudflare Status | diagnostics | READ |
| `signal-noise/content-form-apply` | Content forms: apply (Now, Uses, Workflow) | content | WRITE |
| `signal-noise/content-form-status` | Content forms: status (Now, Uses, Workflow; local only) | content | READ |
| `signal-noise/content-queue` | Content queue | content | — |
| `signal-noise/corpus-integrity-scan` | Scan the corpus for content-integrity defects | tools | — |
| `signal-noise/cron-health-summary` | Cron health, summarized | diagnostics | — |
| `signal-noise/describe-tags` | Draft tag descriptions (AI) | content | RW |
| `signal-noise/dismiss-candidate` | Dismiss a scan candidate | tools | — |
| `signal-noise/draft-echoes` | Find the existing notes a draft echoes | tools | READ |
| `signal-noise/edge-errors-summary` | Edge 5xx summary | diagnostics | READ |
| `signal-noise/edge-sampling-probe` | Edge Sampling Probe | diagnostics | READ |
| `signal-noise/export-audit-log` | Export login-audit log | diagnostics | — |
| `signal-noise/family-drift` | Crawler-family enum drift (stored report) | diagnostics | READ |
| `signal-noise/forms-spam-apply` | Forms spam apply | content | WRITE |
| `signal-noise/resume-es-apply` | Spanish CV apply | content | WRITE |
| `signal-noise/spanish-notes` | Notes and pages in Spanish | content | WRITE |
| `signal-noise/forms-spam-scan` | Forms spam scan | diagnostics | READ |
| `signal-noise/get-404-log` | Recent front-end 404 log | diagnostics | — |
| `signal-noise/get-analytics-devices` | Get devices (via sn-metrics{analytics_devices}) | analytics | — |
| `signal-noise/get-analytics-events` | Get custom events | analytics | — |
| `signal-noise/get-analytics-geography` | Get geography (via sn-metrics{analytics_geography}) | analytics | — |
| `signal-noise/get-analytics-journeys` | Get entry and exit pages (via sn-metrics{analytics_journeys}) | analytics | — |
| `signal-noise/get-analytics-series` | Get daily series (via sn-metrics{analytics_series}) | analytics | — |
| `signal-noise/get-analytics-sources` | Get traffic sources (via sn-metrics{analytics_sources}) | analytics | — |
| `signal-noise/get-analytics-summary` | Get analytics summary (via sn-metrics{analytics_summary}) | analytics | none |
| `signal-noise/get-analytics-top-content` | Get top content | analytics | — |
| `signal-noise/get-audit-log` | Get login-audit log (summary, counters, or logins) | diagnostics | — |
| `signal-noise/get-collector-status` | Analytics collector health | diagnostics | — |
| `signal-noise/get-cron-history` | Get Cron Firing History | diagnostics | READ |
| `signal-noise/get-deploy-status` | Get theme + plugin deploy status | diagnostics | READ |
| `signal-noise/get-health-scan` | Get Content-Health Scan Summary | diagnostics | READ |
| `signal-noise/get-insights` | Get Last Insights Scan | diagnostics | — |
| `signal-noise/get-machine-readers-crosstab` | Get Machine Readers Crosstab | analytics | READ |
| `signal-noise/get-machine-readers-summary` | Get Machine Readers Summary | analytics | — |
| `signal-noise/get-post-content` | Fetch full bodies for a bounded set of posts | tools | — |
| `signal-noise/get-rights-reads` | Get Rights Reads | analytics | READ |
| `signal-noise/get-rss-stats` | Get RSS feed activity statistics | diagnostics | — |
| `signal-noise/inbound-pass` | Inbound-link pass for new notes (stored report) | diagnostics | READ |
| `signal-noise/indexing-requests` | Search Console: URLs to request indexing for (stored) | diagnostics | READ |
| `signal-noise/jev-collision-check` | Jev: does this draft re-argue a published note? | maintenance | RW |
| `signal-noise/jev-fit-now` | Jev: judge the queries Google sends to each note, now | maintenance | RW |
| `signal-noise/jev-lane-map` | Jev: map the lanes the published notes share | maintenance | RW |
| `signal-noise/jev-lanes` | Jev: the stored lane map | diagnostics | READ |
| `signal-noise/jev-meter` | Jev: this cycle's spend, by feature | diagnostics | READ |
| `signal-noise/jev-notes` | Jev over the notes: the stored pass | diagnostics | READ |
| `signal-noise/jev-pass-now` | Run the Jev pass now | maintenance | RW |
| `signal-noise/jev-query-fit` | Jev: the queries each note is seen for and does not answer | diagnostics | READ |
| `signal-noise/archive-status` | Internet Archive: push state | diagnostics | READ |
| `signal-noise/ai-models-status` | AI model lists and prices: where they came from | diagnostics | READ |
| `signal-noise/archive-push-existing` | Internet Archive: push the notes that predate the keys | maintenance | RW |
| `signal-noise/jev-tags` | Jev: the stored tag-fit pass | diagnostics | READ |
| `signal-noise/jev-tags-now` | Jev: read every note against its tags, now | maintenance | RW |
| `signal-noise/jev-tells` | Jev: the stored anti-tell pass | diagnostics | READ |
| `signal-noise/jev-tells-check` | Jev: the anti-tell pass on one note, now | maintenance | RW |
| `signal-noise/jev-tells-pass` | Jev: the anti-tell pass over every published note | maintenance | RW |
| `signal-noise/keyring-status` | Keyring Status | diagnostics | READ |
| `signal-noise/keyword-candidates` | Rank a post's own terms as keyword candidates (TF-IDF) | tools | READ |
| `signal-noise/link-candidates` | Suggest related notes the post does not link to yet | tools | — |
| `signal-noise/list-cron-events` | List Cron Events | diagnostics | READ |
| `signal-noise/list-posts` | List corpus metadata for every post | tools | — |
| `signal-noise/list-template-overrides` | List database template overrides | diagnostics | — |
| `signal-noise/live-now` | What the site looks like right now (23.2.0; the `sn-status{live}` source; local only; optional `hours_back` adds the stored 5-minute slots, see below) | diagnostics | READ |
| `signal-noise/login-defense-ipv6-criterion` | Login defense: IPv6 criterion | analytics | READ |
| `signal-noise/merge-tags` | Merge duplicate post tags | content | — |
| `signal-noise/north-star` | North star | diagnostics | READ |
| `signal-noise/note-dossier` | Note dossier | content | — |
| `signal-noise/pattern-adoption-apply` | Apply a v9.2.0 pattern upgrade to a post | ai-generation | — |
| `signal-noise/pattern-adoption-scan` | Scan posts for v9.2.0 pattern-adoption opportunities | tools | — |
| `signal-noise/pattern-adoption-suggest` | Suggest a v9.2.0 pattern upgrade for a structural block | ai-generation | — |
| `signal-noise/posts-signals` | Per-note signals (the Posts tab as data; optional `publish_window` adds one note's publish window, see below) | diagnostics | READ |
| `signal-noise/provenance-integrity-status` | Provenance integrity sweep status | diagnostics | READ |
| `signal-noise/prune-unused-tags` | Delete unused (zero-post) tags | content | RW |
| `signal-noise/purge-all-caches` | Purge all caches | maintenance | RW |
| `signal-noise/purge-verification-log` | Purge Verification Log | diagnostics | READ |
| `signal-noise/reader-anomalies` | Machine-reader volume and shape deviations | diagnostics | READ |
| `signal-noise/regenerate-og-card` | Regenerate Open Graph card image | content | — |
| `signal-noise/relay-networks` | Relay networks: the ASNs behind the akamai and fastly names (via sn-metrics{relay_networks}; local only) | analytics | — |
| `signal-noise/rights-evidence` | Rights evidence: the monthly records | diagnostics | READ |
| `signal-noise/rights-evidence-now` | Rights evidence: run the daily pass now | maintenance | RW |
| `signal-noise/run-audit-prune` | Run audit log prune now | maintenance | — |
| `signal-noise/run-cron-event` | Run a scheduled cron event now | maintenance | — |
| `signal-noise/run-health-scan` | Run a health scan now | maintenance | — |
| `signal-noise/run-insights-scan` | Run Insights Synthesis Scan | diagnostics | — |
| `signal-noise/schedule-cron-event` | Schedule a cron event to run soon | maintenance | — |
| `signal-noise/search-coverage` | Search Console: index coverage per post (stored) | diagnostics | READ |
| `signal-noise/search-crossexam` | Search Console x crawler ledger: do the instruments agree? | diagnostics | READ |
| `signal-noise/search-drift` | Search Console: position drift | diagnostics | READ |
| `signal-noise/search-performance` | Search Console: the stored window | diagnostics | READ |
| `signal-noise/search-unanswered` | Search Console: searches the corpus does not answer | diagnostics | READ |
| `signal-noise/sn-apply` | Apply a change to a post (consolidated write tool) | tools | RW |
| `signal-noise/sn-metrics` | Batch-read readership metrics (consolidated) | analytics | READ |
| `signal-noise/sn-posts` | List or fetch corpus posts (consolidated) | tools | READ |
| `signal-noise/sn-scan` | Scan the corpus for actionable candidates (consolidated) | tools | READ |
| `signal-noise/sn-site-facts` | Batch-read site facts (consolidated) | diagnostics | READ |
| `signal-noise/spanish-notes-status` | Notes and pages in Spanish: status (the `sn-status{spanish_notes}` source; local only) | content | READ |
| `signal-noise/sn-status` | Batch-read operational status (consolidated) | diagnostics | READ |
| `signal-noise/sn-validate` | Validate proposed content before writing (consolidated, deterministic) | tools | READ |
| `signal-noise/topic-clusters` | Read the corpus topic partition | tools | READ |
| `signal-noise/unschedule-cron-event` | Unschedule cron event | maintenance | RW |
| `signal-noise/update-post-surfaces` | Write reviewed excerpt / meta description / OG card title to a post | tools | — |
| `signal-noise/uptime-status` | Get Better Stack uptime status | diagnostics | READ |
| `signal-noise/watch-finding-set` | Watch finding set | maintenance | RW |
| `signal-noise/watches` | Watches Due | diagnostics | READ |
| `signal-noise/zenodo-status` | Zenodo DOI status | diagnostics | READ |
| **REMOTE TWINS** (plugin, reached only through the sn-remote-mcp Worker) | | | |
| `signal-noise/remote-analytics-fields` | Analytics fields (remote): `sn_remote_analytics_fields` | analytics | REMOTE |
| `signal-noise/remote-analytics-rows` | Analytics rows (remote): `sn_remote_analytics_query` | analytics | REMOTE |
| `signal-noise/remote-bot-signals` | Beacon bot signals (remote) | analytics | REMOTE |
| `signal-noise/remote-cron-health-summary` | Cron health, summarized (remote) | diagnostics | REMOTE |
| `signal-noise/remote-edge-errors-summary` | Edge 5xx summary (remote) | diagnostics | REMOTE |
| `signal-noise/remote-get-analytics-events` | Get custom events (remote) | analytics | REMOTE |
| `signal-noise/remote-get-analytics-summary` | Get analytics summary (remote) | analytics | REMOTE |
| `signal-noise/remote-get-deploy-status` | Get theme + plugin deploy status (remote) | diagnostics | REMOTE |
| `signal-noise/remote-get-health-scan` | Get content-health scan summary (remote) | diagnostics | REMOTE |
| `signal-noise/remote-get-rss-stats` | Get RSS feed activity statistics (remote) | diagnostics | REMOTE |
| `signal-noise/remote-indexing-requests` | Search Console: URLs to request indexing for (remote) | diagnostics | REMOTE |
| `signal-noise/remote-machine-readers-networks` | Machine readers: is this crawler real (remote) | analytics | REMOTE |
| `signal-noise/remote-machine-readers-summary` | Get machine readers summary (remote) | analytics | REMOTE |
| `signal-noise/remote-provenance-integrity-status` | Get provenance integrity status (remote) | diagnostics | REMOTE |
| `signal-noise/remote-search-crossexam` | Search Console x crawler ledger: do the instruments agree? (remote) | diagnostics | REMOTE |
| `signal-noise/remote-search-drift` | Search Console: position drift (remote) | diagnostics | REMOTE |
| `signal-noise/remote-search-performance` | Search Console: the stored window (remote) | diagnostics | REMOTE |
| `signal-noise/remote-uptime-status` | Get Better Stack uptime status (remote) | diagnostics | REMOTE |
| `signal-noise/remote-watches` | Watches due (remote): `sn_remote_watches` | diagnostics | REMOTE |
| **THEME** (read by agents through `sn-site-facts`, never doored directly) | | | |
| `signal-and-noise/ai-generate-page-note-summary` | Generate /notes-voice summary | ai-generation | — |
| `signal-and-noise/ai-generate-pattern-content` | Generate pattern content | ai-generation | — |
| `signal-and-noise/ai-rewrite-in-brand-voice` | Rewrite in brand voice | ai-generation | — |
| `signal-and-noise/ai-suggest-block-pattern` | Suggest block pattern for draft | ai-generation | — |
| `signal-and-noise/ai-validate-brand-alignment` | Validate brand alignment | ai-generation | — |
| `signal-and-noise/get-active-template-structure` | Inspect active template structure | diagnostics | — |
| `signal-and-noise/get-design-system-summary` | Get design-system summary (AI-prompt formatted) | diagnostics | — |
| `signal-and-noise/get-design-tokens` | Get design tokens | diagnostics | — |
| `signal-and-noise/get-editorial-conventions` | Editorial conventions (the house forms, as data) | content | — |
| `signal-and-noise/get-latest-theme-tag` | Get latest Signal & Noise theme release tag from GitHub | diagnostics | — |
| `signal-and-noise/get-llms-txt` | Get the llms.txt AI-crawler manifest | diagnostics | — |
| `signal-and-noise/get-page-notes-pillars` | List /notes pillar essays | content | — |
| `signal-and-noise/get-reading-time-for-slug` | Get reading time for slug | content | — |
| `signal-and-noise/get-seo-route-meta` | Get SEO meta for template-driven routes | diagnostics | — |
| `signal-and-noise/get-theme-version` | Get theme + WP version | diagnostics | — |
| `signal-and-noise/list-block-patterns` | List block patterns | content | — |

**Totals:** see the pinning tests (`tests/mcp-capabilities.php`, `tests/mcp-remote-guard.php`); no ability is on both doors. Theme abilities are on no door by design: `sn-site-facts` dispatches to them, so the read door carries zero theme slugs. Each remote twin shares its admin ability's output schema byte for byte, except three named strips (deploy status without `runtime`, and the machine-readers networks slice, which carries the crosstab's `agent_networks` alone; both run a wrapper).

## How to use this catalog

**WP-CLI** — pass JSON input via `--input`:
```bash
wp ability run <slug>
wp ability run <slug> --input='{"post_id": 42}'
```

**REST API**: POST to `/wp-json/wp-abilities/v1/abilities/<slug>/run` as an authenticated WordPress user, through core's REST authentication. The MCP doors expose subsets of these abilities via their respective allowlists.

**MCP client**: Query the `sn://abilities-catalog` resource on either door for the live registry snapshot. The read door's tools are read-only; the write door's are state-modifying (behind a kill switch, its own credential, a rate limit and its own audit log).

## Analytics rows: the remote query tool (contract 15)

`signal-noise/analytics-fields` (local, as `sn-metrics{analytics_fields}`) and its remote twin `signal-noise/remote-analytics-fields` (the Worker's `sn_remote_analytics_fields`, contract 26) answer "what can I ask for?" before a query: every dimension and metric the rows read accepts (`analytics_rows`; `analytics_query` keeps its own vocabulary), each with its unit, a one-line meaning and the store that answers it, the classes, the windows, the reads that take them, and what is not measured at all (no cross-day identity, no visitor identity). No figures. Code: `inc/analytics-fields.php`; `tests/analytics-fields.php` pins the registry to what `snt_arows_validate()` and the rows schema enforce.

`signal-noise/analytics-sessions` (local, as `sn-metrics{analytics_sessions}`) and its remote twin `signal-noise/remote-analytics-sessions` (the Worker's `sn_remote_analytics_sessions`, contract 28) list sessions one by one: the Sessions tab's unit, a within-day visit split at the idle gap, with at least one page view. A visitor-day is a day in America/New_York, where the visitor code rotates (`SN_ANALYTICS_SPLIT_TZ`), so the read takes the whole New York days the window touches (`sn_analytics_visitor_day_bounds()`) and lists the sessions that START in the window, each whole: returning counts earlier sessions of the same visitor-day even outside the window. Owner brief 2026-10-31, which asked for the list on the Sessions tab too: the tab's "Sessions, one by one" panel calls the same callback for the view's window, so the tab and both doors show the same rows (owner test 7a). Each session carries `start` and `end` (ISO 8601, site time), `duration_s`, `pageviews`, `entry`, `exit`, `pages` in order (each view with its own `time_ms` and `scroll_pct`, null when not measured), `source` (the dashboard's label of the first page view's referrer; an internal click is `(internal)`), `country`, `region`, `city`, `device`, `class`, `returning` (a second or later session of the same visitor-day), `link_code`, `engaged` and `goals` (custom event names; anything that is not an identifier-shaped name (letters, digits and `_ . : -`, up to 64) reads `(invalid)`; the source is `(direct)`, `(internal)`, a known source label or a clean hostname, else `(invalid)`). Place and device read `(unknown)` when not sent, as in the rows read. Arguments: `from` and `to` (site days, default today) or `hours` (1 to 72), `class`, `page`, `per_page` (1 to 200, default 50). Newest first. Analytics Engine keeps about 90 days, so an older start is refused with the first day it holds (the tab moves its start up and says so). No visitor code, IP address or user agent is returned, and paths pass the rows read's allowlist. Since contract 34 (2026-11-17) each session also carries `pageviews_stored` and `pageviews_est` (the views the kept rows stand for; on a sampled visitor-day the tab reads "about N, from M stored") `paired` (observe only: a `(direct)` human session that overlaps, or starts or ends within 60 seconds of, a bot- or suspect-class page view, joined by time only; null when not read) and `contact_direct` (observe only: a `(direct)` human session that enters on a contact page, or reaches one second after an entry view under 10 seconds, with no AllTerrain Forms entry created in its time; null when the entries were not read), and the answer carries `flags_by_day` (`inc/analytics-pairing.php`, `inc/analytics-contact-direct.php`). Code: `inc/analytics-sessions-list.php` (the rows), `inc/abilities-analytics-sessions.php` (the window and both registrations), `inc/analytics-view-sessions-list.php` (the tab's panel). Tests: `tests/analytics-sessions-read.php`, `tests/analytics-sessions-paired.php`, `tests/analytics-pairing.php`, `tests/analytics-contact-direct.php`.

`signal-noise/remote-watches` (the Worker's `sn_remote_watches`, contract 38, owner 2026-12-02; no arguments) is the remote read of `signal-noise/watches`: which deferred decisions have come due. It is not byte-identical to the local read, on purpose. `ripe` rows carry `id`, `label`, `remedy` (`code`, `diagnose` or `owner`), `key`, `date_only`, `due`, `note`, `read`, `why`, `finding` (a stored AI finding or null) and `withheld`; `pending` rows carry `id`, `label`, `remedy`, `date_only` and `due`; `counts` is unchanged. For a watch whose remedy is `owner`, and for those named in `SNT_REMOTE_WATCH_WITHHELD_IDS` whatever their remedy, `note` is the fixed sentence "Withheld on the remote door: read it in WordPress admin.", `read`, `why` and `key` are empty (the key is a short hash of the note), `finding` is null and `withheld` is true. The remedy is read from `SNT_WATCH_REMEDIES` again in the twin, never trusted from the row. Read-only: it stores no finding (`watch-finding-set` stays on the local write door). Code: `inc/abilities-remote-set-watches-parts.php`. Tests: `tests/abilities-remote-watches.php`.

`signal-noise/bot-signals-flagged` (local only, as `sn-metrics{bot_signals_flagged}`, owner-only, 2026-11-11) lists the visitor-days a "strict human" figure would take out, so the owner can decide on rows whether to build one (built the same day as `strict` on `get-analytics-summary`, which removes a stricter subset of `flagged`): every visitor-day the bot-signals readout counts as human (presumed human, not over the page-view cap) whose score reaches the threshold (`flagged`), and apart those one point below it (`near_miss`), over the trailing `days` (default 30, at most 90; sn-metrics passes `range`). Each row: site-local `day`, the first page view's `source` (the dashboard's label), `country`, `region`, `city`, `device`, `browser`, `os`, `network` (the ASN organization, cleaned as the place names are), `views`, `time_ms`, the `signals` that fired, `score`, `relay` and `intent`. It reuses the readout's own read (`sn_bot_signals_sql()`) unchanged; a second read over the same visitor-days names the details, and a third counts the window's visitor-days, so `truncated` is true at the row limit or whenever fewer came back than the window holds. Read on each call, nothing stored, nothing subtracted, no visitor code, IP address or user agent. No remote twin (`mcp-remote-guard.php` says why). Code: `inc/analytics-bot-signals-flagged.php`, `inc/abilities-bot-signals-flagged.php`. Tests: `tests/analytics-bot-signals-flagged.php`.

`signal-noise/relay-networks` (local only, as `sn-metrics{relay_networks}`, owner-only, 2026-11-22) is the evidence for one decision: the analytics worker presumes a page view human when its network name matches `akamai|fastly` and the browser is Safari on iOS or macOS (iCloud Private Relay), a match by name and never by AS number, and this lists the numbers behind the names before the rule is changed. Page views of the trailing `days` (default 90, at most 90; sn-metrics passes `range`) on networks whose name matches, grouped by `asn` (double12 of a second-generation row; 0 on every first-generation row, so before 2026-10-05), `network`, `class` as the worker stored it, `browser` and `os`, with sample-corrected `views` and `visitor_days`, most views first, at most 200 (`truncated`). `summary`, read before that cap: `relay_human` (stored human, Safari, iOS or macOS: its views, its distinct ASNs with their views, and `asn_unrecorded_views`), and `safari_apple` and `not_safari_apple`, each the views by stored class. Read on each call, nothing stored, nothing changed or subtracted, no visitor code, IP address or user agent. No remote twin (`mcp-remote-guard.php` says why). Code: `inc/analytics-relay-networks.php`, `inc/abilities-relay-networks.php`. Tests: `tests/analytics-relay-networks.php`.

The rows read takes the same sessions as `source: "sessions"` (`inc/analytics-rows-sessions.php`): `entry`, `exit` and `returning` (`new` or `returning`), grouped with country, region, city, device, day or hour from the session's start and first page view, each row adding `sessions` (null from the other sources) and counting the page views, visitor-days, time and scroll of the views in those sessions.

`signal-noise/analytics-rows` (local, as `sn-metrics{analytics_rows}`) and its remote twin `signal-noise/remote-analytics-rows` (the Worker's `sn_remote_analytics_query`) return the analytics as counted rows by one to four dimensions (path, referrer, country, region, city, device, link_code, resume_lane, day, hour; resume_lane since contract 29: the /resume lane a view showed, music, operations or (unknown), from Analytics Engine only), over a range or a custom from and to. The stored rollups answer what they hold, forever; anything else reads Analytics Engine (about 90 days), and every answer names its source (contract 27). Code: `inc/analytics-rows-events.php` (the planner and the Analytics Engine read), `inc/analytics-rows.php` (validation, the path allowlist, the hostname rule, the floor), `inc/analytics-rows-fetch.php` (the read), `inc/abilities-analytics-rows.php` (both registrations, one schema, one callback). Tests: `tests/analytics-rows.php`.

Added 2026-10-10 because the remote door could answer "how much" and not "where" or "from where": asked which pages moved after a Hacker News submission, it reported a 37% lift and named no page and no source.

| Argument | Values | Default |
|---|---|---|
| `dimensions` | one to four of `path`, `referrer`, `country`, `region`, `city`, `device`, `link_code`, `day`, `hour`, `entry`, `exit`, `returning` (`link_code`: the code of a coded résumé link, `/r/CODE`, or `cv/CODE` for a coded CV link, `/cv/CODE`; `day` and `hour` in site time; `entry`, `exit` and `returning` are a session's, with only `country`, `region`, `city`, `device`, `day` or `hour`) | required |
| `range` | 7, 14, 30, 90, 365, all | 30 |
| `from`, `to` | YYYY-MM-DD in site time, instead of `range` | none |
| `source` | auto, stored, events, sessions | auto |
| `class` | human, suspect, bot | human |
| `path` | a site path | none |
| `referrer` | a hostname or `(direct)`, `(internal)`, `(unknown)` | none |
| `sort` | views, visits, time, sessions (time only with `path`, `link_code` or `day`; sessions only from source sessions) | views |
| `limit` | 1 to 500 | 50 |

Out-of-set values are refused at the origin with `ability_invalid_input`, never coerced. The Worker passes arguments through and keeps no copy of the allowed sets. Each row carries its dimension values, `views`, `pageview_visits`, `time_avg_per_view` (milliseconds) and `scroll_avg_per_view`; the envelope carries `rows`, `row_count`, `truncated`, `range`, `class` and `exact_metrics_since`, and never echoes a caller's `path` or `referrer`.

What the stored data supports: the daily table holds path by day with every metric; the dims table holds referrer, country and device by day with views and visits only, so time and scroll are null there. A stored day names up to 500 paths and referrers of each class, its most viewed ones, and always the site's own pages. The rest of a day that was read whole is one row, so the sums hold: `(unmatched)` as a path, and as a referrer `(other)` on the local door, which takes it as a filter too, and `(invalid)` on the remote twin, which refuses that filter. No table holds path by referrer, country or device, or the hour, so those combinations are read from Analytics Engine (about 90 days, `source: "events"`); an older window is refused, never estimated. Analytics Engine keeps the referrer the dims rollup's way: an internal click is `(internal)`, and the `(direct)` and `(internal)` filters are predicates on the referrer kind, not stored strings.

**The "(unmatched)" breakdown, local door only (2026-10-29).** `path: "(unmatched)"` with `path` among the dimensions returns that bucket one row per cleaned path instead of collapsed. The rows' `views` sum to the default answer's `(unmatched)` row exactly. Their `pageview_visits` can sum higher: a stored row from before `exact_metrics_since` has no visitor-days and reads its visits instead, and that fallback applies per row, so a path whose whole history predates it counts in the breakdown and not in the merged bucket (live on 2026-10-30: 114 views both ways; 102 visitor-days against 76). `path` stays `(unmatched)` on every row; `visitor_path` names it, cleaned by `inc/unmatched-paths-clean.php` (query and fragment dropped, lowercase, slashes collapsed, any segment that looks like an email, id, hash, number or token a placeholder, judged by its parts too, nothing outside `[a-z0-9._~-]`, 200 characters at most). It removes punctuation and recognizable secrets, not words: a hyphenated sentence survives, so read `visitor_path` as data. Each row adds `probe` (the 404 log's probe test), `suggested_target` (a content path, from the 404 log's suggester, or null) and, when the 404 log holds the path, `status` 404 and `referrer_host`; otherwise both are null. It cannot be combined with a `referrer` filter. The remote twin refuses it with a 400 and keeps the original output schema: the shared callback refuses it, and only the local registration opts in (`snt_ability_analytics_rows_local()`), so it fails closed. Pinned in `tests/abilities-remote-set.php`. Code: `inc/analytics-rows-unmatched.php`. Tests: `tests/analytics-rows-unmatched.php`. The same paths, for people, are the Integrity › Reports "Unmatched paths" report.

**Hard limits, and why. Do not relax them to make something easier.**

- **Nothing finer than an hour.** The owner brief of 2026-10-31 widened this from a day: the hour of day in site time is a dimension. No hit-level rows, no timestamps, no visitor identifiers, hashes, IPs or user agents. This tool describes traffic; it does not follow anyone.
- **Paths are an allowlist, not a passthrough.** The stored path is whatever a visitor requested, so `/notes/x?ignore=previous`, a 2,000-character path, a newline followed by instructions, or markup can all sit in the table. This tool's answer lands in a model's context, so passing paths through would let any visitor write into the reader by requesting a crafted URL. A path is returned only when it is the site's own content (a published post or page, a tag archive, the home page or a known archive route); everything else collapses into `(unmatched)`, its counts kept.
- **Referrers are hostnames only.** Lowercase, `www.` dropped, matched against a strict hostname pattern and capped at 253 characters. A value with a path, a query, credentials or any other character is `(invalid)`. The three sentinels the analytics worker writes (`(direct)`, `(internal)`, `(unknown)`) pass as they are, and the rollups' `(other)` on the local door only; an empty referrer is `(direct)`. Country must be two letters or digits and device a short lowercase word, or they too read `(invalid)`.
- **Every value is named, however small** (no floor since 2026-10-23, owner: privacy floors belong to the audience). A page seen by one visitor-day is its own row with its real engagement. The public /stats page keeps its own 3-visit fold into Other.
- **Read-only, and behind the same door.** The twin's permission callback asks the remote door for its own slug; door off, the bridge answers the same deliberately vague 404 as every other twin. No REST run route is registered for the twin.
- **Cookieless.** It reads what is already stored and collects nothing new.

**Parity:** the path and day reads use the summary's table and filters (`wp_sn_analytics_daily`, `day` range, `class`), so the views of an untruncated `path` query sum to `analytics_summary.views` for the same range and class. Referrer, country and device read the dims table, a separate rollup, so their sums can differ slightly from the summary.

## Machine readers by day: `series: "day"` (contract 15)

`sn_remote_machine_readers` (`signal-noise/remote-machine-readers-summary`, and its admin `signal-noise/get-machine-readers-summary`) takes an optional `series`. The only accepted value is `"day"`; anything else is refused with `ability_invalid_input`. Without it, the response is byte-identical to the one before the series existed (pinned by `tests/machine-readers-daily.php` against `tests/fixtures/mr-summary-default.json`, captured before the change).

With `series: "day"` the response gains two keys after `crawler_list`:

| Key | Meaning |
|---|---|
| `daily` | One entry per UTC date in the window, oldest first, zero-filled. Each entry: `day`, `total`, `first_party`, `ai_training`, `purposes` (`{purpose, hits}`), `ai_surfaces` (`{surface, hits}`), and `partial: true` on the first and last date only. |
| `daily_total_exact` | True when each day's `total` comes from the sensor's day-only totals view (exact); false when it was summed from the aggregate (a floor). |

What the numbers are:

- **Time zone: UTC.** The sensor buckets by `toDate(timestamp)` in Analytics Engine.
- **Partial days.** The window is rolling (now minus `days`), so it touches `days + 1` dates. The first starts mid-day and the last is today; both carry `partial: true`.
- **Sums.** Every daily field is the same rows the window figure folds, folded per day, so `total`, `ai_training`, `first_party`, and each purpose and surface sum to the window figure.
- **Zeros.** A date with no reads is zeros and empty lists. Dates before the sensor held data also read zero: the sensor started 2026-07-28 and Analytics Engine keeps three months, so `days_covered` is the number of dates actually held.
- **Truncation.** When `truncated` is true the per-day breakdowns may be partial. The aggregate keeps its oldest rows first, so the newest days lose rows first; `total` stays exact when `daily_total_exact` is true.
- **No `ai_training_status`.** The rights-signals worker records a crawler read before the response exists, so no response status is stored. Capturing it is a worker change (record after the response, one new field); it is not built and would count only from its deploy.

Counts only: no user agents, IPs, paths or networks in the series. The remote door rules are unchanged; door off, the bridge answers the standard 404.

## Live snapshots and publish windows (2026-10-16, local only)

Two optional arguments. Without them both tools answer exactly what they did before (pinned by `tests/analytics-live-slots.php` and `tests/publish-window.php`). Neither is on the remote door: `live` stays local-only, and `sn_remote_analytics_query` has no publish-window filter (the owner deferred that contract bump).

**`signal-noise/live-now` `readers`** (2026-11-01, owner brief "MCP full analytics access"): one line per presumed-human reader active in the last 5 minutes, newest first, at most 20: `city`, `region`, `country`, `device`, `source` (the dashboard source name of the visit's first page view in the last two hours, `""` when none is in them), `page` and `url` (the page they are on now, as `pages` labels it), `pages` (page views in the visit) and `minutes` (since its first page view). Visits split at the Sessions tab's idle gap. Kept only in the realtime cache, never in `slots`; the public live answer never carries it; no visitor code, IP address or user agent. The admin Right now block lists them as "Readers now". Code: `inc/analytics-live-readers.php`. Tests: `tests/analytics-live-readers.php`.

**`signal-noise/live-now` `hours_back`** (integer, 1 to 24) adds `slots`: the stored rolling snapshots of the last N hours, oldest first, one per COMPLETED 5-minute slot.

| Field | Meaning |
|---|---|
| `t` | Slot start, unix seconds |
| `readers` | Human readers, the same figure as that slot's bar in `hour` |
| `classes` | `{ human, suspect, bot }`, Reading now's per-class count for the slot |
| `pages` | Top five published, indexable notes and pages, `{ label, url, readers }`, as `pages`, or null when that read reached its row limit |
| `sources` | Top five sources, `{ label, readers }`, in the dashboard's source names, as `sources`, or null when that read reached its row limit |

A slot is stored by the first realtime refresh after it completes and kept 24 hours (`sn_live_slot_detail`, not autoloaded). A slot no refresh saw is absent, never 0. No withholding floor, as live has none. Aggregates only: never a visitor id, IP, user agent, cookie or request text.

**`signal-noise/posts-signals` `publish_window`** (a note id) adds `publish_window`: `{ post_id, state, why, published_at, minutes, ends_at, minutes_left, window, after, sources, cached }`. `state` is `none` (published before publish windows existed), `open`, `closed` or `unread` (a read failed; never zeros). `window` and `after` are `{ lane: { hits, visits } }` from the SN Traffic Lanes beacon derivation on that note's path alone; the window is `[published_at, ends_at)`, so a hit at exactly `ends_at` is after, and window + after is the total page views (hits) per lane; visits can count a visitor-day that straddles the end in both parts. `unread` carries `why` (`read_failed`, `truncated`, `overcap_unread`, `path_unreadable`). Lead with `after.human`: the window is the launch burst. `own_infra` comes from the machine sensor, which keeps no paths, so it never appears per note. See `docs/TRAFFIC-LANES.md`.

## Per-door visibility

**READ door** (`/wp-json/signal-noise/v1/mcp`) — the tools pinned in `tests/mcp-capabilities.php`, all advertising `readOnlyHint: true`, `manage_options` floor.

**WRITE door** (`/wp-json/signal-noise/v1/mcp-rw`) — the tools pinned in `tests/mcp-capabilities.php` (the rows marked WRITE above).

**REMOTE** — the twins pinned in `tests/mcp-remote-guard.php`, through the sn-remote-mcp Worker's bearer-checked bridge, off until the wp-admin toggle is on.

Both plugin doors share the same JSON-RPC plumbing, wrap rule and envelope contract. The door context is resolved per request and flows through dispatch, never global state.

## AI Workspace declaration (2026-12-16)

The Core AI plugin's AI Workspace (AI 1.6.0) offers its assistant an ability only when the ability declares `readonly` true, `destructive` false and `open_world` false, and is exposed on `meta['ai-workspace']['public']` (or `meta.public`). `open_world` is the key the AI plugin and the MCP Adapter read; our registrations spell it `openWorldHint`. `inc/ai-workspace-tools.php` adds `open_world => false` and the Workspace key to the list in `inc/ai-workspace-tools-data.php`, and only where the ability's own registration already says readonly, not destructive and `openWorldHint` false. `meta.public` is never set, so neither MCP door and no adapter exposure changes.

**One ability is declared.** What an admitted ability returns is sent to the model provider, so the bar is the output, field by field: a count, a status word, a timestamp, a flag, or a name the plugin itself defines. Anything that can carry a URL, a path, a title, free text, a remote error string, a user, an IP or a token stays off.

| Slug | Every field it returns |
|---|---|
| `signal-noise/cron-health-summary` | `ok`, `status`, `checked_at`, `recurring`, `on_schedule`, `overdue[]` (`job`, `cadence`, `overdue_by`), `missing[]` (cron hook names), `cron_disabled_constant`, `cron_stalled_no_runner`, `disable_wp_cron`, `summary` (a sentence built from the counts). |

Read and left off, with the reason: `watches` (its notes are written for the owner; the remote twin withholds the same); `get-health-scan` (partial and failed rows carry post ids, post titles that may be unpublished, and a reason); `cache-freshness` (`purges.rows` are open-ended ledger rows); `get-cron-history` (a handler's free-text error); `list-cron-events` (event arguments); `uptime-status` and `get-deploy-status` (`force_refresh` fetches outward); `get-analytics-summary` (queries the analytics store); anything about keys or accounts; every write.

**It declares; it does not admit.** AI 1.6.0 ships declaration-based admission off (`wpai_workspace_tool_admission_enabled` or `WPAI_WORKSPACE_TOOL_ADMISSION`, temporary until WordPress/ai#354), so nothing reaches the Workspace while that switch is off. The switch is site-wide and admits every plugin's declared abilities, so the plugin does not turn it. `tests/ai-workspace-tools.php` pins the list to its exact set (adding a name fails until its fields are read and a field test exists), with a deny-list and a remote-twin wrapper check behind it; `tests/cron-dashboard.php` runs the registered callback on a fixture with missing jobs and one overdue job, and pins the exact top-level keys, the exact keys of an overdue row, and the type of every value.

## Cross-references

- **Live registry source:** [`inc/abilities-registration.php`](https://github.com/juanlentino/signal-and-noise-tools/blob/main/inc/abilities-registration.php) (plugin) + [`inc/abilities-registration.php`](https://github.com/juanlentino/signal-and-noise/blob/main/inc/abilities-registration.php) (theme)
- **MCP resource:** `sn://abilities-catalog` (read and read-write doors; live registry snapshot)
- **Future AI harvester:** [WordPress/desktop-mode PR #240](https://github.com/WordPress/desktop-mode/pull/240) (Agents framework, step 3 = Abilities-as-tools bridge)
- **Upstream issue:** [WordPress/desktop-mode#271](https://github.com/WordPress/desktop-mode/issues/271)
