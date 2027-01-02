# Signal & Noise Tools

The plugin that runs [juanlentino.com](https://juanlentino.com), one person's WordPress site, built in the open. It isn't a product and isn't on WordPress.org; the code is public so the approach can be read and borrowed. The look lives in the companion [Signal & Noise theme](https://github.com/juanlentino/signal-and-noise); this plugin owns everything the site does.

Three things make it unusual:

- **Agents work on the site under rules.** An MCP server lets an AI assistant read the site's state and propose edits. A routine agent's edit is staged as a WordPress revision and goes live only after automated checks and the owner's approval.
- **Every note is signed.** Each published or edited note is Ed25519-signed and anchored to Bitcoin, so a reader can [verify it](https://juanlentino.com/verify/) without trusting the site.
- **Nothing is rented.** Analytics are first-party and cookieless, collected at the edge on Cloudflare. Security hardening, SEO and the admin itself live here, and the admin runs as a desktop inside [OpenStation](https://github.com/WordPress/openstation).

![The site's admin as an OpenStation desktop: cards for the publishing calendar, provenance, systems, reading, traffic, post stats and deploy status](docs/screenshot-desktop.jpg)

The rest of this file is the detail: [how it builds on core](#built-on-core), [what it does](#what-it-does), then [in depth](#in-depth). What every model does here, and what agents read, is in [AI.md](AI.md).

## Built on core

The plugin requires WordPress 7.2 and is written to add to what core and the [WordPress AI plugin](https://github.com/WordPress/ai) already do. Each line names the file to open.

**Uses from core**

- **Abilities API.** Every tool the MCP doors serve is a registered ability. Guards sit on core's own lifecycle filters, `wp_pre_execute_ability`, `wp_ability_permission_result` and `wp_ability_execute_result`: [`inc/abilities-lifecycle-guard.php`](inc/abilities-lifecycle-guard.php).
- **AI client.** All text generation goes through `wp_ai_client_prompt()`: [`inc/ai-bootstrap/generate.php`](inc/ai-bootstrap/generate.php). Spend is metered on the client's generate actions: [`inc/ai-copilot-spend.php`](inc/ai-copilot-spend.php).
- **Entity Fields API (7.2).** The per-post settings and the Spanish pair are declared once, read-only, and added to core's own fields: [`inc/entity-fields.php`](inc/entity-fields.php).
- **MCP Adapter.** The plugin applies its own permission floor through the adapter's own filters: [`inc/mcp/mcp-endpoint.php`](inc/mcp/mcp-endpoint.php). CI runs the read door against the adapter and compares the two: [`tests/mcp-adapter-parity-on-adapter.php`](tests/mcp-adapter-parity-on-adapter.php).

**Hands to the AI plugin**

- **Search Console as a stats provider** for Content Gap Suggestions, added after the plugin's own Jetpack provider: [`inc/ai-stats-provider.php`](inc/ai-stats-provider.php).
- **MCP tool calls in AI Request Logs** through `log_ai_request()`: [`inc/mcp/mcp-telemetry-ai-log.php`](inc/mcp/mcp-telemetry-ai-log.php).
- **Read-only abilities in AI Workspace.** One filter translates what a short list of abilities already declares into the keys the Workspace reads: [`inc/ai-workspace-tools.php`](inc/ai-workspace-tools.php).
- **House voice in the official generators** (excerpt and meta description) through `wpai_system_instruction`: [`inc/ai-official-generators.php`](inc/ai-official-generators.php).
- **Markdown.** The résumé's sections go to the AI plugin's Markdown output through `wpai_markdown_singular_sections`: [`inc/resume-formats-route.php`](inc/resume-formats-route.php).

**Leaves the AI plugin's experiments to the AI plugin.** Each experiment follows its own setting there. A label step sits in front of the block editor's save: when a save from the block editor changes the words or the title of a published, signed note, the server refuses it until the change is classed ([`inc/editor-change-label.php`](inc/editor-change-label.php)).

The same account, with the site's own pages on what each system does and proves, is at [juanlentino.com/built-on-core](https://juanlentino.com/built-on-core/).

## What it does

- **SEO** — meta, canonicals, OG cards, sitemaps + IndexNow, a redirect manager with a 404 log
- **Security** — WordPress hardening, login protection, a health check that watches the site's security headers
- **Analytics** — first-party, cookieless, edge-collected; SQL rollups, a dashboard, AI narration
- **Content health** — a 34-check scan of the site (alt text, broken links, drift, edge headers and more), run from Measurement → Health or by an agent
- **Provenance** — every Note Ed25519-signed and Bitcoin-anchored; readers verify without trusting the site
- **Citation graph**: a Webmention receiver that treats every claim as unverified until cron checks it, and lists a citation under a note after the owner approves it, asking again when its tier changes
- **Edge cache** — one tagged Cloudflare purge on save, confirmed and retried; no routine purge button
- **Music / discography** — a daily Muso.AI + Spotify sync the theme's `/music` page reads
- **Admin UI** — nine tabs, the analytics dashboard, command palette, cron, audit log, deploy/health
- **OpenStation** — the admin as a desktop: three app windows, six cards, and commands in the palette
- **AI, models and Jev** — three kinds of model, one job each: a text model suggests, an embedding model relates, and Jev (the site's editorial judge, a model that scores notes against the house rules) judges; nothing a model says is written to a note without a human's click
- **Agent surface** — more than a hundred abilities (WordPress's named, permission-checked actions); an MCP server with a read-only endpoint, a separate write endpoint (every write gated and a dry run by default; `tests/mcp-capabilities.php` pins both doors' tool lists), and a remote endpoint for an assistant on a phone; the site as something agents read, with the rights terms they read it under
- **Public pages**: the `[sn_colophon]` page and the Maturity hub with its system pages, painted as spec sheets
- **Self-updater**: updates arrive through WordPress's own Updates screen

Each of these is expanded under [In depth](#in-depth).

## In depth

### SEO

meta descriptions, canonical handling, Open Graph cards, sitemaps + IndexNow, a redirect manager with a 404 capture log, and cache excludes (replaces a third-party SEO plugin)

### Security

WordPress hardening (Permissions-Policy, REST user-enumeration lock, XML-RPC off), login protection with a read-only login-defense panel, and a health check that watches the site's security headers (CSP, HSTS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`) for drift

### Analytics

first-party, cookieless edge analytics: a Cloudflare Worker collects pageviews into Cloudflare Analytics Engine, server-side SQL rollups aggregate them into durable tables, and a server-rendered dashboard plus two home-dashboard widgets read them, with AI insights and narration derived from the same rollups (the third-party Plausible dependency this replaced is fully retired; only a few labels, such as the Insights description, still name it)

**Live** (23.x): what is happening right now, from the same cookieless data; publicly never per person. A realtime refresh (at most every 30 s, and only while someone is watching) reads human readers in the last 5 minutes, views since midnight in the site's time, the last hour in 5-minute slots, the pages being read, and where readers arrived from, into one cache (`inc/analytics-realtime.php`, `inc/analytics-live-*.php`). **/stats** opens with a Live strip: Reading now with the last hour as bars, Views today, and Being read now, which lists only published, unprotected, indexable notes and pages. The admin **Right now** panel (classic and native) adds Arrived from and **Readers now** (since 2026-11-01: one line per current reader, place, device, entry source and the page they are on; no visitor code, kept only in the realtime cache), both never public, and a **live-surge** signal: the last completed slot against the same time of day on at least four earlier days, by median and MAD, said in words and raised as a neutral Attention row when it is a surge (`inc/analytics-live-surge.php`). The surge is an analytics signal, deliberately not an ML pipeline, because the ML family keeps reader data out.

On the OpenStation desktop the analytics widgets are a pair: **Traffic** (views over 14 days with the trend, then countries, devices, sources, Hacker News, search, feed subscribers and top pages) and **Reading** (scroll depth, time per view, visits, custom events, Core Web Vitals). Traffic also carries a live Reading now line, the last hour as bars and the page most read right now.

**Alerts** say only what changed: a traffic spike on a note or the site, a real page answering server errors to visitors, a purge that never landed, and a new Hacker News story linking to the site or one reaching the front page (`inc/hn-mentions.php`, the public Algolia and Firebase APIs, no key). They arrive by email and as an in-app notification in the OpenStation shell; there is no push service.

The **Posts** view is not built on pageviews. One row per published note over the dense signals the site already syncs: Search Console impressions, clicks and position (the sync's own window, labelled once), URL Inspection coverage with the coverage state verbatim, the last crawl marked when it predates the last edit, inbound internal links from the live link graph, the anchored provenance version and block, the ML kernel's related-note count, and lifetime views as a raw number with no verdict attached. Three flags, each a true binary derived in one place: **Not indexed**, **Stale crawl**, **Orphaned**. The queue lists only flagged notes, most urgent first, with the fix each flag implies; the full table sits behind a toggle and sorts on every column. A missing signal renders as its reason (not shown, not inspected, never crawled, unsigned), never as a zero. Machine reads appear once, site-wide, because the crawler sensor keeps no document paths. The sustained / cooling / spike shape survives only where it feeds the insights forecast, and only above a floor of 15 lifetime views. **Stale crawl** compares the crawl to the last *body* change (the newest signed commit; `post_modified` only for unsigned posts), so a tag edit or a bulk save is not a reason to ask Google back. The same rows ride the read door as `signal-noise/posts-signals` and the `posts_signals` section of `sn-status`, so an agent reads the three flags rather than re-deriving them.

The queue closes the loop. A tenth Attention reader, **Search**, reads the same rows and emits a row when a flag has stood past a horizon: a note *Discovered, not indexed* after seven days, *Crawled, not indexed* on sight (a verdict, not a wait), a *stale crawl* fourteen days after the body change. Each row's door is Search Console's URL Inspection page for that exact URL, because Google exposes no API to request indexing; the row states, the door points, you press, and Acknowledge holds until the state moves. New notes get two single inspections of their own, at day 3 and day 10 after publish, written into the same coverage map the weekly run writes, so "Discovered" surfaces in days rather than at the next Monday.

### Content health

a 34-check scan (among them: missing alt text, orphaned media, broken internal + rotted external links, stale posts, time-phrase and color drift, unlinked mentions, link opportunities, edge security-header drift, edge-Worker reachability, analytics integrity, the provenance integrity sweep, the rights-signals drift probe, the public ledger's own CI, ML cousins, publishing cadence, the rights-signal anchoring gap, search titles, Zenodo DOIs, Jev's reading of every note's search title and description, and Jev's reading of every note against its tags), run from Measurement → Health or the `run-health-scan` ability (`inc/health-check-*.php`, 28 modules; a check is only live once it carries all four of its registrations). The contrast report leads with what the live pages show: `inc/health-contrast-rendered.php` reads the theme's latest `contrast.yml` run from the public GitHub API (cached six hours) and says ok, the failure count linked to the run, or unknown, never a pass it cannot read. The placement-dependent pairings and token-pair counts below it are possibilities, not failures

### Provenance

cryptographic provenance for Notes: every publish/edit is Ed25519-signed, content-hashed, and Bitcoin-anchored via OpenTimestamps, then mirrored to a public [git ledger](https://github.com/juanlentino/signal-and-noise-provenance). Readers get a byline verification chip + expandable record panel (with clickable Bitcoin-block links) and can independently verify any Note on the public `/verify` page — including a word-level diff between any two signed versions — no trust in the site required. Backed by a dedicated `sn-provenance` Cloudflare Worker; the plugin owns the canonical form, chain, and admin panel. Separately, a note's first publish asks the Internet Archive (Save Page Now) for a capture, so a dated outside copy exists from day one; notes that predate the keys are pushed by a one-time, owner-started run on Integrity › Provenance, one every five minutes (`archive-push-existing`, read back with `archive-status`). An hourly pass asks the Archive for each request's outcome and records captured, failed or unconfirmed on the note. The author also holds a key of their own and countersigns ledger records with it in batches, so a compromised site cannot forge the author's attestation: its public half is published (22.5.0) in `/.well-known/provenance-keys.json` with `role: "author"` and in `did.json` as a verification method that never signs a note, and the ledger accepts it only while this entry and the `_provenance-author` DNS record match its key history. The Archive credentials are held outside the repository.

### Citation graph

a W3C Webmention receiver at `signal-noise/v1/webmention`, advertised both ways the spec allows (a `<link rel="webmention">` and a `Link:` header on every publicly viewable singular page). A webmention is treated as an **unverified claim**, never a fact: the public endpoint can only ever create an `unverified` row, and adjudication happens later on cron, which re-fetches each claim and sorts it by what can actually be checked. Claims whose link has gone, or that could not be reached, are shown to nobody. A claim that came in more than 30 days ago, was neither verified nor unattributed in three checks or more, and was not read at the last one is removed by the same cron job; its source can send it again. A claim that was verified or unattributed once is not removed, and neither is one stored before the version that added this rule. A citation appears under its note after the owner approves it on Integrity › Citations ("Show on the note"), and "Hide from the note" takes it off again. The approval is for the tier the citation has at that moment: when a later check moves it to another tier, it waits for the owner again; the page states how many are waiting. The receiver is rate limited per sender (an IPv4 address or an IPv6 /64 network) and, for each sender, per source host, and while its inbox is full a new claim takes the place of the one checked longest ago whose page could not be read or, when there is none, of the one that has waited longest for its first check. A claim keeps its place for the hour after it came in or was checked. When none can leave, the new claim is refused.

### Edge cache

One Cloudflare credential set, held outside the repository, serves every Cloudflare call the plugin makes (`inc/cloudflare-credentials.php`): the purge, the monitor, the Analytics Engine reads and the Edge view. Saving a note sends one purge by cache tag (every page, feed, file and REST answer that WordPress builds carries the tag `sn-render`) plus the core sitemap URLs; every purge call waits for Cloudflare's answer, retries at 1, 5 and 15 minutes, and a purge that never lands is held as a failure that raises a cache alert. An update purges once. There is no cache status readout and no routine purge button: `purge-all-caches` stays as the emergency ability, page caches only unless asked for more. Beside it, a daily Cloudflare monitor (`inc/cloudflare-monitor.php`, Connections › Cloudflare › Monitor, `sn-status{cloudflare}`): the API token's status and expiry, the zone's last seven days (requests, cached share, bytes, threats, 4xx/5xx) and the firewall's last 24 hours (events by action, top rules). A reading the token cannot make is named as missing and is never counted as zero. It exists because Cloudflare publishes no rate-limit headers, so the API-limits row could never fill; that row now reads the monitor.

### Music / discography

a daily sync mirrors Muso.AI verified producer credits + Spotify album media into a cached store, exposed to the theme's `/music` page (role-filtered discography grid + featured player) via filters

### Admin UI

a tabbed admin with an analytics dashboard, command palette, cron dashboard, audit log, and deploy/health views (native wp-admin styling)

### OpenStation

The plugin is a first-class citizen of the [WordPress/openstation](https://github.com/WordPress/openstation) shell.

Three native App Framework windows:

| Window | What it paints | How |
| --- | --- | --- |
| **S&N Dashboard** (`apps/sn-dashboard`) | the classic admin page, all ~40 leaves | a *faithful* port: the same render callables paint the same HTML, every form saves through the same handler table — a host layer of four seams (capture, rewrite, assets, four write pipelines) |
| **S&N Analytics** (`apps/sn-analytics`) | 13 report views — overview, visits, content, posts, engagement, campaigns, search, geography, technology, events, quality, edge, login defense | server views on the shell's `<os-*>` kit |
| **Signal & Noise** (`apps/signal-noise`) | Notes, Pages, Discography, Citations, Schedules, Attention | native-only client view |

A per-user preference picks native or classic-iframe windows for the two that have a classic twin. It lives as a **Signal & Noise** tab in OpenStation Preferences — registered server-side with `openstation_register_settings_tab()` and painted client-side through `wp.os.registerSettingsTab()` — and the two classic admin URLs are remapped to their native windows with `registerNativeUrlRemap()`, so a deep link into the old screen opens the new one when the preference says so.

MIO, the shell's companion (OpenStation ≥ 1.1.9), inside the three windows. Three per-user switches on the same Signal & Noise tab: **tips**, plain-text callouts that say which state an item is in (an integrity verdict names the sweep it came from; a date-only watch says a clock rang and nothing was measured; an empty Commits table points at Trust checks), never a model call; **help**, five Markdown documents (`apps/signal-noise/help/`) and two read-only tools (`list_items`, `read_item`) registered for Ask MIO, which stays behind the shell's AI switch and connector gate, so the plugin makes no call of its own; **look**, the site's palette on the mascot through `openstation_mio_config`, opt-in, the user's own saved look still winning. No write-effect tool exists: every write here is a button.

Columns in the shell's own native Posts window (OpenStation ≥ 1.1.8, `openstation.postsWindow.columns`, `assets/os-posts.js`): **Provenance**, each Note's anchor-status badge, from the `sn_provenance` REST field, and **Evergreen**, from `meta._sn_evergreen`. Both ride the list request the window already makes, with no extra request per row. An unsigned Note paints no Provenance: absence is a gap, never a pass. (The Edge column and its `sn_edge` field were removed on 2026-10-06: no per-post probe has run since #1850.) The first Signal & Noise views to move onto the shell's surface instead of ours.

An **Attention** pill in the same window's toolbar (`openstation.postsWindow.toolbarTrailing`): "Attention · N", where N is what the app *last* composed — the pill reads the app's 60-second cache through `GET /openstation/attention` and never runs the ten readers itself; with no cache it paints without a number. A click opens the Signal & Noise app on its Attention section (`wp.os.openWindow` with a `section` param, honoured by the app's `mount`/`reopen`). The section stays ours; the pill only points at it.

An Attention row can be **solved where it is**: an edge row offers **Purge edge**, an anchors row **Retry anchor** — the note dossier's own dispatches, with the post's type resolved from the section that lists it, never from the client — and every row offers **Acknowledge**, which hides it at its current stamp and brings it back the moment the fact moves (a new probe, sweep or commit is a new stamp), so an acknowledgement can never bury a recurring fault. The pill counts what is left.

Around the windows: 6 desktop widgets (traffic, reading, queue, systems, deploy status, provenance; twelve folded to six in 2026-10) · 21 `SN:` commands in the ⌘K palette · a dock entry with an update-count badge and two desktop icons · an attention badge carrying the plugin's real queues · an S&N Analytics card on Station Home (structured data, no plugin markup) · drop-to-draft on the shell's OS-file-drop pipeline · a repaired PWA manifest icon set · fixes to the shell's own Plugins window · a nav-id migration so dock placement survived the move from menus to apps.

The AI Copilot gets its tool schemas repaired at the boundary, an opt-in list of the seven plugin abilities it may call (the rest stay on MCP, REST and agents), a system-prompt appendix teaching it the analytics vocabulary, and generation-budget shaping for ceiling-bounded reasoning (upstream #517).

Every seam is pinned against a named upstream tag by `tests/openstation-compat.php`; `docs/openstation-compat.md` is the audit trail.

What the integration hit on its way in went upstream, as
[merged pull requests](https://github.com/WordPress/openstation/pulls?q=is%3Apr+author%3Ajuanlentino+is%3Amerged)
and the [issues](https://github.com/WordPress/openstation/issues?q=is%3Aissue+author%3Ajuanlentino)
that preceded them. None was sought out: every one is a seam this plugin
crossed first, reported so the next integration doesn't have to.

### AI, models and Jev

Three kinds of model run in the ecosystem, and each has exactly one job: a text model (Claude, through WordPress's AI Client) suggests, an embedding model (Workers AI) relates, and Jev (TypeSafe's System One, through [Tribar Connector for TypeSafe Jev](https://github.com/juanlentino/tribar-connector-for-typesafe-jev)) judges. A human clicks before anything a model said reaches a published note in English, and the site is itself a thing models read, under stated rights terms. The whole map, with every reading, its rubric, its cost and where it is pinned, is [AI.md](AI.md). The Anthropic and Google model pickers fill themselves: a daily job asks each connected provider what it serves, and prices are refreshed from a public price list, with a guard that holds an implausible change. The default model is pinned in code and never advances by itself; `ai-models-status` says what was last read.

### Agent surface

More than a hundred plugin-registered Abilities, plus their remote twins (alongside the theme's; tabled in [docs/ai-abilities-catalog.md](docs/ai-abilities-catalog.md), and live as the `sn://abilities-catalog` resource, which is where the count is true) reachable via `wp ability run` and the Abilities REST route, plus a native MCP server with separate read and write endpoints, each authenticated, rate limited and logged. The write endpoint is deliberately small, and its content edits go through one gated tool that is a dry run by default. **Both door sizes are pinned by `tests/mcp-capabilities.php`** — that suite, not this paragraph, is where the number is true.

Both doors speak the current and the earlier MCP revisions (`inc/mcp/mcp-modern.php`, `inc/mcp/mcp-server.php`; `tests/mcp-modern.php`).

**The remote door** is a third, separate surface: a read-only endpoint for an assistant on a phone, served by a Worker and off until the wp-admin toggle is on. It serves only the `signal-noise/remote-*` twins (`inc/abilities-remote-*.php`; `tests/mcp-remote-guard.php` pins the list), and its payload contract is versioned and pinned in `tests/remote-contract-shapes.php`.

**Before composing block markup, read `sn-site-facts{editorial_conventions}`.** It returns the theme's convention registry: every house form (patterns, block styles, className conventions on core blocks, dynamic blocks, markup idioms) with an exemplar to paste, when to use it, placement, whether its text is anchor-reachable, and whether the corpus has ever chosen it. Hand-rolled markup that ignores a convention is still valid markup and passes every other gate, which is how a correction notice once shipped as a plain `<em>` paragraph; `sn-validate`'s `editorial_convention` check now warns (never blocks) on markup that matches a convention's shape but not its form, naming the id, and `sn-scan{editorial_conventions}` finds the same drift across the corpus with `block_path` and, for a pure class fix, an `sn-apply block_replace` hint whose dry run reads `ledger_impact: coalesces`. The theme owns the data; without it the check says so and the scan refuses, neither reports a clean corpus.

### Public surface

The plugin's REST population and its public routes are pinned by `tests/rest-routes.php`; a new public route has to be argued onto that list.

### Public pages

The `[sn_colophon]` page and the Maturity hub plus its seven system pages render as spec sheets: one band per group, the heading on the left and the items two across, stacking at 900px. Each takes the 1320px page track. The sheets load in the head only on pages that carry their shortcodes (`inc/colophon-front.php`, `inc/maturity-layout.php`), with a render-time fallback for a shortcode the head check could not see. Links in the colophon's inverted band are underlined at rest. The theme's live contrast check (`contrast.yml`) measures every page in its sample, these included, against AA.

### Self-updater

Updates arrive through WordPress's own Updates screen (`inc/wp-update-integration.php`)

### Cross-package contracts

The plugin coordinates with the theme through WordPress hooks rather than shared code:

| Hook | Direction | Purpose |
| --- | --- | --- |
| `sn_purge_all_caches_result` | Plugin → Theme | Trigger the theme's cache purge, return a count |
| `sn_clear_template_overrides_result` | Plugin → Theme | Clear the theme's template overrides, return a count |
| `sn_gh_latest_theme_tag_result` / `sn_gh_latest_theme_tag_error_result` | Plugin → Theme | Read the theme's latest GitHub tag (and why a lookup failed) for the update panel |
| `sn_discography_entries` | Plugin → Theme | Supply the synced Muso.AI + Spotify discography; theme renders the `[sn_discography]` grid |
| `sn_music_featured` | Plugin → Theme | Supply the featured Spotify embed config for the `/music` hero (`[sn_music_featured]`) |
| `sn_websub_hub` | Plugin ↔ Theme | Shared hub value — the theme advertises it in feeds, the plugin pings it on publish |
| `identity.availability` (setting) | Plugin → Theme | Availability string the theme surfaces via `[sn_availability]` on `/contact` + `/services` |
| `identity.availability_es` (setting) | Plugin → Theme | The same line in Spanish, shown on `/contacto` |
| `sn_prov_render_chip` / `sn_prov_render_panel` | Plugin → Theme | The plugin renders the byline chip and the record panel; the theme places them in the byline and closing parts (`[sn_prov_chip]`, `[sn_prov_panel]`). `sn_note_provenance` is the plugin-side view-model filter behind both |

## Requirements

- WordPress 7.2+ (the plugin header's `Requires at least`; the abilities declare `required_capabilities` and the MCP doors call `WP_Ability::prepare_input()`, both new in 7.2), tested up to 7.2 (the plugin header's `Tested up to`) · PHP 8.3+ (the plugin header's `Requires PHP`; CI pins 8.3)
- The **Signal & Noise** theme at v8.4.0+ (an older theme declares functions that this plugin declares too, and PHP stops)

## Install

Distributed through this repository. Install and update through **wp-admin → Dashboard → Updates → Update plugin** (`inc/wp-update-integration.php`).

## License

[GPL-2.0-or-later](LICENSE).

---

## Release log

[CHANGELOG.md](CHANGELOG.md) carries `## [Unreleased]` and the current release
only; everything older is in [docs/changelog/](docs/changelog/). A pull request
does not bump `Version` and does not tag — it closes an issue and adds a bullet
under Unreleased. Cutting a release is a separate, deliberate act:
`tools/cut-release.sh release "headline"` (add `--dry-run` to see what it
would touch). Numbers are by date, `YYYY.M.N` with N the cut's place in its
month, since 2026-10-11: one site installs this plugin, so the number only has
to go up and say how old an install is. See [docs/VERSIONING.md](docs/VERSIONING.md).

<sub>Built for [juanlentino.com](https://juanlentino.com).</sub>
