# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

### Fixed
- **CI installs its dev tools again.** `roave/security-advisories` refuses PHP below 8.3.38 as of 2026-12-21 (it did not on 2026-12-17), so `composer install` failed in the PHPStan and coding-standards jobs on every pull request. The Composer platform pin in `composer.json` moves from 8.3.37 to 8.3.38. Dev tooling only: nothing the plugin ships changes.

### Changed
- **WebMCP is no longer locked off; no AI plugin experiment is locked any more.** This is the AI plugin's editor experiment, which gives an agent browser 14 tools in the block editor (read the post, set the title, insert, edit, move and remove blocks, undo, save, publish), not this site's public WebMCP bridge. Read at AI 1.6.0: it loads only on the post editor's two screens for a signed-in user, has no server route and nothing an anonymous caller can reach. The lock in [inc/ai-ai-dedupe.php](inc/ai-ai-dedupe.php) is removed, with the publish tool kept (owner decision, 2026-12-17); the AI plugin's own setting decides whether it runs, and it is off until switched on there. Both writing tools end in the editor's `savePost()`, so a change to a published note's signed words is held by the change-label step like a hand save: the tool reports a failed save and the dialog opens. Not covered, and accepted: the publish tool on a post that is not published at the time (a draft, or a private, pending or scheduled post) is not held, because there is no published signed text to compare, so an agent can make any of them public with no dialog, and upstream's only guard is the tool's description asking it to confirm with the person; a password-protected post is not held either; an agent browser drives the page and can answer the dialog itself, so the dialog prevents a silent version but does not prove a person chose the label; and the lock never stopped an agent browser signed in to the admin from typing in the editor and pressing Publish. The tools are given to anyone signed in who can open the post editor, not only an administrator, and any other admin script can add its own through upstream's registry. What leaves the site when a tool is called: the title, the status and a short text preview of each block go to the model the agent browser uses, drafts included. Not run on the live site or in any browser.

### Tests
- `tests/ai-ai-dedupe.php` (13): WebMCP follows the AI plugin's setting in both directions, and no lock is wired. `tests/editor-change-label.php` (36): the publish tool's save on an already published note is held; on a draft, private, pending or scheduled post it is not, which pins the stated limit.

## [2026.12.13] - 2026-12-17 — Editorial Updates is unlocked, held by the label step

### Changed
- **Editorial Updates is no longer locked off.** The AI plugin's Editorial Updates rewrites each block that carries a pending Note and then saves through the editor's own `savePost()` (read at AI 1.6.0). That save is held by the change-label step like a hand edit: the dialog shows what the rewrite removes and adds, lists house-style marks for the added lines, and nothing is written unless a label is picked and saved. The lock in [inc/ai-ai-dedupe.php](inc/ai-ai-dedupe.php) is removed; the AI plugin's own setting decides whether the feature runs, and it is off until switched on there. WebMCP stays locked. Known rough edges, all the AI plugin's behavior and left alone: Notes are resolved before the save, so after Cancel they stay resolved while the rewrite sits unsaved in the editor; its "blocks refined with AI" message appears while the save is held; its "Review in Revisions" link then points at the revision before the rewrite. Cost: one provider request for each block with a pending Note, four at a time, with no cap in its source. Resolving a Note updates a comment, and core may email the post's author about a Note someone else wrote; that was not seen here. Limits, as for any editor save: the hold exists only where the change-label script is loaded, which is the post editor and now the Site Editor; a post that is not published at the time is not held, so a note unpublished, rewritten and published again gets its version with no dialog; if the script fails, the save goes through unlabeled; "No label" remains a valid pick. An image description the feature rewrites is not signed text, so that save is not held. Not run on the live site.
- **The change-label step now loads in the Site Editor too.** A signed page can be edited and saved there, by hand or by Editorial Updates, and until now that save carried no request to be checked, so it was written unlabeled. The script was limited to the post editor's two screens ([inc/editor-change-label.php](inc/editor-change-label.php)). This covers a save made through the editor's `savePost`, which is what Editorial Updates calls. The Site Editor's own Save button may go through core's save panel instead, which does not run the filter this step hooks, so a hand save there may still be unheld; that is not verified either way. Not seen in a browser, and not read in core's editor code either: whether the dialog renders in the Site Editor is unknown. If it does not, a held save there shows only core's failure notice; it is still refused before anything is written.

### Tests
- `tests/ai-ai-dedupe.php` (12): Editorial Updates follows the AI plugin's setting in both directions, and one lock remains. `tests/editor-change-label.php` (31): a block rewritten from its Note and saved as the feature saves is held and shown; the picked label rides the next save; a rewritten image description passes. `tests/editor-change-label-screens.php` (new, 5): the script loads on the post editor and the Site Editor and nowhere else.

