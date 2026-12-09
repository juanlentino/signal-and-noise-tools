# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.5] - 2026-12-09 — The rights-evidence ability names train_verified, and the local rig serves the theme's files

### Fixed
- **The local rig serves the theme's own files.** `tools/wp-boot/router.php` allowed the docroot and the plugin's symlink target, so every theme stylesheet and script fell through to WordPress and the booted front end loaded unstyled. The theme's symlink target is an allowed root too; dot paths under it still go to WordPress. Not shipped (`tools/` is export-ignored). Test: `tests/wp-boot-router.php` (new).

### Changed
- **`signal-noise/rights-evidence` says what `summary.train_verified` is.** The description named only the reads and train counts; since 2026.12.4 a record's summary also keeps how many train reads Cloudflare verified, when every read of the month could be checked.

