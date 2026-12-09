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
- **A long daily crawler series no longer shows zeros for days it did not read.** The sensor returns at most 10,000 rows, oldest first, so a 90-day read with `series: "day"` ran out of rows about a month back and every later day showed `first_party: 0`, `ai_training: 0` and empty lists, which reads as "no crawler came". After the day the rows stop, `first_party` and `purposes` are now null, `ai_training` and `ai_surfaces` are left out, and the day's exact total is kept; the day the rows stop on keeps what was read, a floor. A read that is not truncated is unchanged. Admin and remote reads both. The two output schemas are untouched, since the remote one is a pinned contract: their descriptions still say "zero-filled" and get the new wording with contract 39. Test: `tests/machine-readers-daily.php`.

### Changed
- **The AI review job runs claude-code-action 1.0.294 with `--permission-mode default`.** The action was pinned at 1.0.269. From 1.0.273 its sessions start in auto mode, where tool calls no allow rule covers go to a safety review and a `prompt` run may edit workspace files; the flag keeps the earlier mode, so the review job behaves as before. CI only: nothing shipped changes.

## [2026.12.5] - 2026-12-09 — The rights-evidence ability names train_verified, and the local rig serves the theme's files

### Fixed
- **The local rig serves the theme's own files.** `tools/wp-boot/router.php` allowed the docroot and the plugin's symlink target, so every theme stylesheet and script fell through to WordPress and the booted front end loaded unstyled. The theme's symlink target is an allowed root too; dot paths under it still go to WordPress. Not shipped (`tools/` is export-ignored). Test: `tests/wp-boot-router.php` (new).

### Changed
- **`signal-noise/rights-evidence` says what `summary.train_verified` is.** The description named only the reads and train counts; since 2026.12.4 a record's summary also keeps how many train reads Cloudflare verified, when every read of the month could be checked.

