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
- **Sentence, link and batched text edits by an agent leave a scheduled post scheduled.** A live sentence replacement, link reshape, unlink or list of edits on a scheduled post whose time has passed, or is less than a minute away, is refused, and the post stays scheduled.
- **The time of the last full purge changes only when Cloudflare confirms the purge,** and the purge is retried when Cloudflare is busy.
- **AI cost figures keep an amount that another request stored while the call ran** (`inc/ai-copilot-spend.php`).
- **The dashboard's 30-day trend covers the site's own days,** so in the evening it starts and ends on the right day.
- **The deploy status keeps the list of GitHub workflow runs after the first poll.**
- **The call log keeps a failed agent call whose error message holds a malformed character.** A refused edit in a batch logs no PHP warning and keeps its full error data.
- **The abilities catalog names each ability's category,** and the weekly-report prompt for agents names tools the read door offers.

### Changed
- **The seven system pages of the maturity hub share one renderer and one stylesheet.** They read and look the same.
- **`sn-posts` reads one page from the database instead of up to 2,000 posts,** and paging no longer ends there. `sn-scan` and `sn-posts` share one cursor.
- **One function stores the eight analytics and edge rollup tables,** and a statement that fails is logged for each of them.
- The first gate of the agent write door builds each kind of answer in one place, with the same decisions, codes and texts.
- The analytics settings ask the collector Worker once, and the salt window reads the same answer as the version card.
- The page-view rollup asks Analytics Engine with one form of its query; the fallback from site time to UTC days stays.
- Six remote reads take their output schema from the local read. The remote contract stays 38.
- The weekly digest passes its timeout through the shared AI function.
- Top pages, Pages losing readers and Custom events use the shared table function, and the Overview reads its six tables in one loop.
- The record of why no feature of the AI plugin is switched off is a decision document (`docs/adr/adr-0003-ai-plugin-features.md`).

### Removed
- The plugin's own "Related notes" box (the theme prints that section), the link isolation report that no scan filled, the short analytics narrative that nothing printed with its filter `sn_analytics_narrator`, and the list of pipelines between the corpus abilities and their functions (`inc/ml-pipelines.php`).
- The `--erratum` flag of `wp sn rights-evidence dry-run`: the erratum it composed is on the ledger.
- The plugin's fallback for the `content` ability category, which WordPress registers, and second copies of the BM25, median and path key functions.

## [2026.12.20] - 2026-12-24 — The north star counts the page groups you choose, and short AI drafts use Claude Haiku 5.5

### Changed
- **Share-card titles, drift phrases, and the plugin's own meta descriptions and excerpts are drafted by Claude Haiku 5.5** (`inc/ai-bootstrap/model-routes.php`; it was Haiku 4.5). It lists at a tenth of the price. The price table and the built-in model list know it, and the table has the prices of Sonnet 5.6, Opus 5.6 and Fable 5.2 too. Tests: `tests/ai-bootstrap.php`, `tests/insights-generation-budget.php`, `tests/ai-model-catalog.php`.
- **The object cache's comment with its counters is left out of public pages** (`inc/core-fingerprint.php`), about 400 bytes in each. Test: `tests/core-fingerprint.php`.

### Fixed
- **The north star counts the page groups that were chosen, and only those.** Saved lists are laid over their default by position, and this default held all four groups, so a shorter choice was read back with others beside it. The default list is empty now, which the reading takes as every group (`inc/settings-defaults-parts.php`). Test: `tests/settings-list-defaults.php` (new) saves and reads all 15 selections, and finds a default list with entries anywhere in the settings. Saving the form as it is shown still answers that nothing changed (`inc/north-star-settings.php`).
- **The instruction for drafted tag descriptions asks for no em dash** (`inc/ai-tag-describe.php`). Test: `tests/ai-tag-describe.php`.

