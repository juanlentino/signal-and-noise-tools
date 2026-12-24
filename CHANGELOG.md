# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.20] - 2026-12-24 — The north star counts the page groups you choose, and short AI drafts use Claude Haiku 5.5

### Changed
- **Share-card titles, drift phrases, and the plugin's own meta descriptions and excerpts are drafted by Claude Haiku 5.5** (`inc/ai-bootstrap/model-routes.php`; it was Haiku 4.5). It lists at a tenth of the price. The price table and the built-in model list know it, and the table has the prices of Sonnet 5.6, Opus 5.6 and Fable 5.2 too. Tests: `tests/ai-bootstrap.php`, `tests/insights-generation-budget.php`, `tests/ai-model-catalog.php`.
- **The object cache's comment with its counters is left out of public pages** (`inc/core-fingerprint.php`), about 400 bytes in each. Test: `tests/core-fingerprint.php`.

### Fixed
- **The north star counts the page groups that were chosen, and only those.** Saved lists are laid over their default by position, and this default held all four groups, so a shorter choice was read back with others beside it. The default list is empty now, which the reading takes as every group (`inc/settings-defaults-parts.php`). Test: `tests/settings-list-defaults.php` (new) saves and reads all 15 selections, and finds a default list with entries anywhere in the settings. Saving the form as it is shown still answers that nothing changed (`inc/north-star-settings.php`).
- **The instruction for drafted tag descriptions asks for no em dash** (`inc/ai-tag-describe.php`). Test: `tests/ai-tag-describe.php`.

