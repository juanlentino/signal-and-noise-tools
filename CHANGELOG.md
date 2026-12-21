# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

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

## [2026.12.14] - 2026-12-21 — WebMCP is unlocked; no AI plugin experiment is locked off

### Fixed
- **CI installs its dev tools again.** `composer install` had begun to fail in the PHPStan and coding-standards jobs on every pull request, so the Composer platform pin in `composer.json` was raised. Dev tooling only: nothing the plugin ships changes.

### Changed
- **WebMCP is no longer locked off; no AI plugin experiment is locked any more.** This is the AI plugin's editor experiment, which gives an agent browser 14 tools in the block editor (read the post, set the title, insert, edit, move and remove blocks, undo, save, publish), not this site's public WebMCP bridge. It runs only in the post editor for a signed-in user, and the AI plugin's own setting decides whether it runs. The lock in [inc/ai-ai-dedupe.php](inc/ai-ai-dedupe.php) is removed. Both writing tools end in the editor's `savePost()`, so a change to a published note's signed words is held by the change-label step like a hand save: the tool reports a failed save and the dialog opens.

### Tests
- `tests/ai-ai-dedupe.php` (13): WebMCP follows the AI plugin's setting in both directions, and no lock is wired. `tests/editor-change-label.php` (36): the publish tool's save on an already published note is held.

