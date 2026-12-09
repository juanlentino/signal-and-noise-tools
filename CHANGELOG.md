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
- **A stored finding shows where the due watch shows.** The Systems card prints one line beside "Watch due: ...", and the Attention queue's watch row carries the same line after the evidence: "AI, Dec 2: " then the recommendation, or the start of the finding (cut at 200 characters, marked "...") when it has none. Only a finding for the watch's current state prints. `snt_watch_finding_short()` in `inc/watch-findings.php` (new: the finding functions moved there from `inc/watch-remedies.php`, which loads it). Tests: `tests/watch-remedies.php`, `tests/desktop-status-extra.php`, `tests/openstation-app-attention.php`.

### Changed
- **A rights-evidence hold for a count that moved more than 3x now says how much of each count Cloudflare verified.** The November hold named four families whose training counts fell together; the read showed almost all of them were one unverified client presenting AI-crawler user agents, which the reason did not say. The kept summary now carries `train_verified` (from the record's identity block, only for a month with no day from before verification was recorded), and the reason ends "(Cloudflare verified 40 of 2275 then, 13 of 525 now)", or "(... now)" alone when the earlier month kept none. The rule itself is unchanged: it still compares the counts as collected, by claimed user agent (owner ruling 2026-10-01), and nothing here posts, holds or lifts. A hold already stored keeps its old text. `inc/rights-evidence-review.php`. Test: `tests/rights-evidence.php` (R2c to R2g).
- **The `archive_push_failed` watch tells a failure that will retry from one that will not.** Its state key begins `retrying:` while any failing note has a retry booked and `failed:` when none has, so a finding written while the archive was out is not shown once the retries run out and the note needs a hand. `inc/archive-push-status.php`. Test: `tests/archive-push.php`.

## [2026.12.3] - 2026-12-08 — Tested up to WordPress 7.2, and the Secrets API watch no longer mistakes a plugin for core

### Changed
- **`Tested up to: 7.2`.** WordPress 7.2.0 shipped on 2026-12-08 and the site updated the same day. Checked against what shipped, not the roadmap: no function, method or hook this plugin uses is deprecated or removed in 7.1 or 7.2 (diffing the 7.0.9 and 7.2.0 stubs; every `next_token()` here is the HTML API's, not the deprecated `WP_Block_Parser::next_token`); the AI Client's `using_*` calls reach the new `WP_AI_Client_Builder` base class unchanged; the standalone sweep passes on the core files from the `7.2` branch; `tools/stub-parity.php` reports 0 failing against the 7.2.0 stubs. `tools/fetch-wp-test-core.sh` now fetches `7.2` by default, so CI runs on what production runs, and the PHPStan note says the `^7.0` stubs constraint now resolves to 7.2.0. `tests/manifest-floor.php` pins the reported `tested` to 7.2. What 7.2.0 did and did not ship is recorded in `docs/ops/wordpress-7-2-roadmap-read.md`.

### Fixed
- **The Secrets API watch no longer ripens on a plugin's `wp_set_secret`.** `secrets_api_keyring_storage` used the WordPress version as proof that `wp_set_secret` was core's. The Secrets API was pulled from 7.2 at RC1 and 7.2.0 shipped without it, but the feature plugin on the site still defines the function, so the watch read ripe on 7.2.0 and asked for the keyring move (#1625) against a plugin's API. It now also asks where the function is defined (`snt_watch_function_file()`), and only a file in core's own `wp-includes` counts (`snt_watch_is_core_file()`, pure, slash-normalized). A plugin's copy stays pending with a note naming its directory (`snt_watch_file_label()`, three segments, no server layout), and an unreadable definition site stays pending and says so. The watch's text and the #65551 watch's text now cite 7.2.0, which still clears a key it cannot validate (`connectors.php` line 743). Test: `tests/watches.php`.

