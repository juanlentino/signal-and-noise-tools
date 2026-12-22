# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

### Changed
- **The `security` job and its helper files are removed from the workflows.** Every other check runs as before. CI only: nothing that ships changes.
- **The release archive leaves out the pre-commit configuration** (`.gitattributes`). Test: `tests/export-ignore.php`.
- **The CI comments and lane names call PHP 8.6 a stable release.** The 8.6 lane reads "newest stable, non-blocking" and the 8.5 lane "readiness". What each lane runs is unchanged.
- **The agent card states its own version, `1.0.0`, and the JSON Resume files have no `meta.version`.** The card's `version` names the interface the card describes, and is raised when that interface changes (`inc/agent-a2a.php`). In the two JSON Resume documents `$schema` already names the format's version, and `meta` keeps the canonical address, the last change and the authorship proof (`inc/resume-jsonresume.php`). Tests: `tests/agent-a2a.php`, `tests/resume-jsonresume.php`.
- **The focus keyword and the two Jev readings on a note are in REST's edit context.** The block editor and the Site Editor's page list ask for that context, and core answers a save in it (`inc/post-settings.php`, `inc/jev-tells.php`, `inc/jev-collision.php`). Test: `tests/rest-meta-contexts-on-core.php` (new), which lists every key each context answers.
- **A signed-out page request that names an author gets the site's 404 page.** One rule on WordPress's `request` filter answers the `author` and `author_name` parameters on any page, the author archive with its pages and feeds, and a form body. Signed-in requests are unchanged, and `sn_security_block_author_enum` switches the rule off (`inc/security-headers.php`). The 404 log leaves out requests with either parameter, and author archives (`inc/redirects-handler.php`, `inc/redirects-404-log.php`). Tests: `tests/author-query-on-core.php` (new), `tests/security-headers.php`, `tests/redirects-handler.php`, `tests/redirects-404-log.php`.
- **The public username check, its watch and its Site Health row say what they compare, in fewer words** (`inc/security-public-username.php`, `inc/watches.php`).
- **The custom login address module decides by the script a request runs as well as by its address.** The form has one address, the custom one at the site root. The module's URL filter changes core's own sign-in address and leaves every other URL as it is, another site's included. The audit log counts visitors only, not the site's own daily check.
- **A share card exists only while its post is published without a password.** The page's `og:image`, the generator and the save sync ask one test, `sn_og_card_allowed_for_post()`, and the last two ask it about the stored post (`inc/og-card-generator-resolve-parts.php`). A scheduled note gets its card at the moment it goes live. The generator asks again when a card is drawn, and the five-minute tick checks the card folder against the stored posts (`inc/og-card-generator-hooks-parts.php`). Tests: `tests/og-card-published-only.php`, `tests/og-card-folder-check.php` and `tests/og-card-callers-on-core.php` (new).
- **Removing a card clears its address at the edge, with every query string.** `sn_cf_purge_prefix()` sends one purge by prefix (`inc/cloudflare-purge-api-parts.php`), and the sender purges the zone when Cloudflare refuses the prefix, at once or on a retry (`inc/cloudflare-purge-send.php`).
- **Setting a card title on a post that may not have a card says why no card was made.** The title is saved, and `update-post-surfaces`, `ai-generate-og-card-title` and `sn-apply` return the reason in `message`. Asking to regenerate the card of such a post is refused with the same sentence, in the admin bar and in a dry run of `sn-apply` too.

## [2026.12.15] - 2026-12-21 — Citations wait for the owner's approval, and public pages say what the site does

### Added
- **A citation appears under a note after the owner approves it, at the tier it has when approved.** When a later check moves a citation to another tier, it reads "Waiting for you" again and returns to the note once the owner approves it at the new tier; a citation whose tier comes back to the one already approved returns on its own. Integrity > Citations has an "On the note" column: each row reads "Shown on the note", "Waiting for you" or "Not shown", with a "Show on the note" or "Hide from the note" button named with its source. The summary sentence counts the citations waiting. The S&N Dashboard twin has the same column, with its buttons under the table (`inc/citations-approval.php`, `inc/admin-post-actions/citations.php`).

### Changed
- **The roadmap and the AI maturity page say less, in plainer sentences.** The roadmap board drops six rows and shortens three; Operations has no planned row, and the board says "none" there. Three sentences on the AI maturity page are shorter. The coverage lists on the machine readability and operations pages lose one item each.
- **The release tool accepts a released section whose bullets were reworded.** `tools/cut-release.sh` knows a bullet by its lead (its bold title, or its first 60 characters), so it still refuses a bullet added under a released heading and names it. Test: `tests/cut-release-grown-guard.php` (new).
- **Citations already shown under notes are hidden until approved.** The citations table gains `approved` (0 for every row, existing ones included) and `approved_tier` columns, and the "Cited by" list prints a row with a public tier, `approved = 1` and `approved_tier` equal to its tier. The schema version is recorded once both columns exist. Open Integrity > Citations and choose "Show on the note" for each citation to list (`inc/citations-store.php`, `inc/citations-render.php`).
- **A note's dossier says which citations are on the note.** The "Citations received" table in the Signal & Noise app has an "On the note" column with the same words as Integrity > Citations (`inc/note-dossier-trust.php`).
- **The forget hint names the tiers it applies to.** Integrity > Citations says asserted and unverified claims can be forgotten, on the form and in the notice after it (`inc/citations-admin.php`, `inc/admin-flash-messages.php`).
- **A citation under a note is shown by its site's domain.** The "Cited by" list links each source by domain on both tiers (`inc/citations-render.php`).
- **The two MCP routes are not listed in the REST index.** Both carry `show_in_index => false`, as the bridge already did (`inc/mcp/mcp-endpoint.php`).
- **The public MCP server card carries no version.** The handshake still states it to a signed-in administrator (`inc/agent-discovery.php`).
- **A switched-off MCP door answers a caller who is not signed in as any other route does.** The same status, code and message with the switch on or off. On the read and write routes a signed-in caller below the door's capability gets the usual capability answer, and an administrator is told the door is disabled (`inc/mcp/mcp-read-guard.php`, `inc/mcp/mcp-endpoint.php`, `inc/mcp/mcp-remote-guard.php`).
- **Front-end asset URLs carry a file timestamp.** `snt_asset_ver()` in `inc/asset-ver.php` answers the file's modification time for each front-end stylesheet and script (`tests/asset-version.php`).
- **The colophon's header line links each changelog by name.** It reads "Theme changelog · plugin changelog" (`inc/colophon-page.php`).
- **The adapter suites run against MCP Adapter 0.7.4.** The test pin in `tools/fetch-mcp-adapter-test.sh` moves from 0.7.3 to 0.7.4 (version and sha256). Every parity and difference assertion holds unchanged on 0.7.4. Tests only: nothing the plugin ships changes.

### Documentation
- **Internal working papers are no longer part of the public repository.** The developer documentation stays under `docs/`.
- **Security reporting has a root SECURITY.md.** It says how to report a vulnerability privately and what is in scope. The README, AI.md and the three most recent changelog entries are reworded, and the colophon's Code and Hosting rows are shortened.
- **The README's label step line says what the step does.** One sentence in the "Built on core" section was shortened; nothing in the plugin changes.
- **The README says how the plugin builds on core.** A new "Built on core" section lists what the plugin uses from WordPress 7.2 (Abilities API, AI client, Entity Fields, the MCP Adapter's filters), what it hands to the AI plugin (a stats provider, request-log rows, Workspace declarations, house voice, Markdown sections), and that it switches none of the AI plugin's experiments off, each with the file to open. README only: nothing the plugin does changes.

