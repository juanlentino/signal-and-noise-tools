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
- **A citation appears under a note after the owner approves it, at the tier it has when approved.** When the hourly check moves a citation to another tier, it reads "Waiting for you" again and returns to the note once the owner approves it at the new tier; a citation whose tier comes back to the one already approved returns on its own. Integrity > Citations has an "On the note" column: each row reads "Shown on the note", "Waiting for you" or "Not shown", with a "Show on the note" or "Hide from the note" button named with its source. The summary sentence counts the citations waiting. The S&N Dashboard twin has the same column, with its buttons under the table (`inc/citations-approval.php`, `inc/admin-post-actions/citations.php`).

### Changed
- **Citations already shown under notes are hidden until approved.** The citations table gains `approved` (0 for every row, existing ones included) and `approved_tier` columns, and the "Cited by" list prints a row with a public tier, `approved = 1` and `approved_tier` equal to its tier. The schema version is recorded once both columns exist. Open Integrity > Citations and choose "Show on the note" for each citation to list (`inc/citations-store.php`, `inc/citations-render.php`).
- **A note's dossier says which citations are on the note.** The "Citations received" table in the Signal & Noise app has an "On the note" column with the same words as Integrity > Citations (`inc/note-dossier-trust.php`).
- **The forget hint names the tiers it applies to.** Integrity > Citations says asserted and unverified claims can be forgotten, on the form and in the notice after it (`inc/citations-admin.php`, `inc/admin-flash-messages.php`).
- **A citation under a note is shown by its site's domain.** The "Cited by" list links each source by domain on both tiers (`inc/citations-render.php`).
- **The two MCP routes are not listed in the REST index.** Both carry `show_in_index => false`, as the bridge already did (`inc/mcp/mcp-endpoint.php`).
- **The public MCP server card carries no version.** The handshake still states it to a signed-in administrator (`inc/agent-discovery.php`).
- **The adapter suites run against MCP Adapter 0.7.4.** The test pin in `tools/fetch-mcp-adapter-test.sh` moves from 0.7.3 to 0.7.4 (version and sha256). Every parity and difference assertion holds unchanged on 0.7.4. Tests only: nothing the plugin ships changes.

### Documentation
- **The README's label step line says what the step does.** One sentence in the "Built on core" section was shortened; nothing in the plugin changes.
- **The README says how the plugin builds on core.** A new "Built on core" section lists what the plugin uses from WordPress 7.2 (Abilities API, AI client, Entity Fields, the MCP Adapter's filters), what it hands to the AI plugin (a stats provider, request-log rows, Workspace declarations, house voice, Markdown sections), and that it switches none of the AI plugin's experiments off, each with the file to open. README only: nothing the plugin does changes.

## [2026.12.14] - 2026-12-21 — WebMCP is unlocked; no AI plugin experiment is locked off

### Fixed
- **CI installs its dev tools again.** `roave/security-advisories` refuses PHP below 8.3.38 as of 2026-12-21 (it did not on 2026-12-17), so `composer install` failed in the PHPStan and coding-standards jobs on every pull request. The Composer platform pin in `composer.json` moves from 8.3.37 to 8.3.38. Dev tooling only: nothing the plugin ships changes.

### Changed
- **WebMCP is no longer locked off; no AI plugin experiment is locked any more.** This is the AI plugin's editor experiment, which gives an agent browser 14 tools in the block editor (read the post, set the title, insert, edit, move and remove blocks, undo, save, publish), not this site's public WebMCP bridge. Read at AI 1.6.0: it loads only on the post editor's two screens for a signed-in user, has no server route and nothing an anonymous caller can reach. The lock in [inc/ai-ai-dedupe.php](inc/ai-ai-dedupe.php) is removed, with the publish tool kept (owner decision, 2026-12-17); the AI plugin's own setting decides whether it runs, and it is off until switched on there. Both writing tools end in the editor's `savePost()`, so a change to a published note's signed words is held by the change-label step like a hand save: the tool reports a failed save and the dialog opens. Not covered, and accepted: the publish tool on a post that is not published at the time (a draft, or a private, pending or scheduled post) is not held, because there is no published signed text to compare, so an agent can make any of them public with no dialog, and upstream's only guard is the tool's description asking it to confirm with the person; a password-protected post is not held either; an agent browser drives the page and can answer the dialog itself, so the dialog prevents a silent version but does not prove a person chose the label; and the lock never stopped an agent browser signed in to the admin from typing in the editor and pressing Publish. The tools are given to anyone signed in who can open the post editor, not only an administrator, and any other admin script can add its own through upstream's registry. What leaves the site when a tool is called: the title, the status and a short text preview of each block go to the model the agent browser uses, drafts included. Not run on the live site or in any browser.

### Tests
- `tests/ai-ai-dedupe.php` (13): WebMCP follows the AI plugin's setting in both directions, and no lock is wired. `tests/editor-change-label.php` (36): the publish tool's save on an already published note is held; on a draft, private, pending or scheduled post it is not, which pins the stated limit.

