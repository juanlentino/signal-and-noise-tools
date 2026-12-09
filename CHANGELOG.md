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
- **The local rig serves the theme's own files.** `tools/wp-boot/router.php` allowed the docroot and the plugin's symlink target, so every theme stylesheet and script fell through to WordPress and the booted front end loaded unstyled. The theme's symlink target is an allowed root too; dot paths under it still go to WordPress. Not shipped (`tools/` is export-ignored). Test: `tests/wp-boot-router.php` (new).

### Changed
- **`signal-noise/rights-evidence` says what `summary.train_verified` is.** The description named only the reads and train counts; since 2026.12.4 a record's summary also keeps how many train reads Cloudflare verified, when every read of the month could be checked.

## [2026.12.4] - 2026-12-09 — A stored finding shows where the due watch shows, and a rights hold says what Cloudflare verified

### Added
- **A stored finding shows where the due watch shows.** The Systems card prints one line beside "Watch due: ...", and the Attention queue's watch row carries the same line after the evidence: "AI, Dec 2: " then the recommendation, or the start of the finding (cut at 200 characters, marked "...") when it has none. Only a finding for the watch's current state prints. `snt_watch_finding_short()` in `inc/watch-findings.php` (new: the finding functions moved there from `inc/watch-remedies.php`, which loads it). Tests: `tests/watch-remedies.php`, `tests/desktop-status-extra.php`, `tests/openstation-app-attention.php`.

### Changed
- **A rights-evidence hold for a count that moved more than 3x now says how much of each count Cloudflare verified.** The November hold named four families whose training counts fell together; the read showed almost all of them were one unverified client presenting AI-crawler user agents, which the reason did not say. The kept summary now carries `train_verified` (from the record's identity block, only for a month with no day from before verification was recorded), and the reason ends "(Cloudflare verified 40 of 2275 then, 13 of 525 now)", or "(... now)" alone when the earlier month kept none. The rule itself is unchanged: it still compares the counts as collected, by claimed user agent (owner ruling 2026-10-01), and nothing here posts, holds or lifts. A hold already stored keeps its old text. `inc/rights-evidence-review.php`. Test: `tests/rights-evidence.php` (R2c to R2g).
- **The `archive_push_failed` watch tells a failure that will retry from one that will not.** Its state key begins `retrying:` while any failing note has a retry booked and `failed:` when none has, so a finding written while the archive was out is not shown once the retries run out and the note needs a hand. `inc/archive-push-status.php`. Test: `tests/archive-push.php`.

