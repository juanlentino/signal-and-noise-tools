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
- **Share-card titles, drift phrases, and the plugin's own meta descriptions and excerpts are drafted by Claude Haiku 5.5** (`inc/ai-bootstrap/model-routes.php`; it was Haiku 4.5). It lists at a tenth of the price. The price table and the built-in model list know it, and the table has the prices of Sonnet 5.6, Opus 5.6 and Fable 5.2 too. Tests: `tests/ai-bootstrap.php`, `tests/insights-generation-budget.php`, `tests/ai-model-catalog.php`.
- **The object cache's comment with its counters is left out of public pages** (`inc/core-fingerprint.php`), about 400 bytes in each. Test: `tests/core-fingerprint.php`.

### Fixed
- **The north star counts the page groups that were chosen, and only those.** Saved lists are laid over their default by position, and this default held all four groups, so a shorter choice was read back with others beside it. The default list is empty now, which the reading takes as every group (`inc/settings-defaults-parts.php`). Test: `tests/settings-list-defaults.php` (new) saves and reads all 15 selections, and finds a default list with entries anywhere in the settings. Saving the form as it is shown still answers that nothing changed (`inc/north-star-settings.php`).
- **The instruction for drafted tag descriptions asks for no em dash** (`inc/ai-tag-describe.php`). Test: `tests/ai-tag-describe.php`.

## [2026.12.19] - 2026-12-24 — Short AI suggestions come back whole, and the Identity form keeps every setting

### Fixed
- **Short AI suggestions come back whole.** On Claude 5 models thinking counts toward the length limit of a request, so a feature that asked for a sentence could use up its limit before the sentence started, and showed an error or its fallback. Every AI feature that sets no request options of its own now asks for low effort and gets a ceiling with room for the thinking, as the Insights scan does, and waits at least 60 seconds. A request that could be served by another model family goes out as before (`inc/ai-bootstrap/generate.php`, `inc/insights-generation-budget.php`). Test: `tests/insights-generation-budget.php`.
- **`/verify/`, the provenance seal and version list on a note, and the numbers on `/maturity/roadmap/` print in light colors.** A reader who chose dark and printed these pages got the colors of the dark palette on paper. The palette of the dark switch applies on screen only, in `assets/css/prov-verify.css`, `assets/maturity-roadmap-front.css` and `assets/provenance-front.css`. Test: `tests/front-dark-on-screen-only.php`.
- **Saving the Identity form keeps the North star settings.** All settings live in one record, and that form writes it whole. It kept the parts of other screens from a list written by hand, and the North star was not on it, so its page groups and limits went back to the defaults. The form now keeps every part it does not hold (`inc/settings-save-parts.php`). Test: `tests/settings-save-preserves-subtrees.php`.

### Changed
- **The note under the lists on /stats says that sources this site does not know by name are grouped as Other too** (`inc/public-stats-sections.php`). Test: `tests/public-stats.php`.

