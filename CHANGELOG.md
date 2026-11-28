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
- **The S&N Publishing and S&N Operations templates now list after the shell's own.** Their sort keys are 40 and 50, after Commerce, Learning and Publishing (10, 20, 30); they were 1 and 2, which put them first. Test: `tests/desktop-mode-workspaces.php`.

## [2026.11.67] - 2026-11-28 — Two workspace templates split the desk: S&N Publishing and S&N Operations

### Added
- **Two workspace templates split the desk: S&N Publishing and S&N Operations.** On a laptop the Signal & Noise cards filled one desk edge to edge (six columns of about 280 px take all 1,728 points of a 16-inch MacBook Pro). The shell's workspaces keep a widget column each, so the switcher's "New from template" now offers two desks that share the cards with nothing dropped. Publishing holds the queue, provenance, reading, post stats and form submissions; Operations holds systems, traffic, deploy status and the clock. Both keep every app on the rails, open no windows and use the free layout, so cards stay where you drag them. A template is read once when a desk is made from it. Requires OpenStation 1.1.6 or later. Module: `inc/desktop-mode-workspaces.php`. Test: `tests/desktop-mode-workspaces.php` (new), which fails when a card is on neither desk or on both.

### Fixed
- **The WordPress boot rig serves the plugin's own files again.** `tools/wp-boot/router.php` only served files whose real path was inside the WordPress folder, and the plugin is a link to this checkout, so every plugin script and stylesheet fell through to WordPress and came back as a 301. The editor then loaded none of the plugin's scripts on either version, so the Signal & Noise panel was missing on both and the comparison could not see it. The plugin's own folder is now allowed too, and no path segment starting with a dot is served or run (`.git`, `.env`, `.gitattributes`: the plugin folder is the whole checkout). Found on the 7.2 RC3 pass (2026-11-27), where the panel then showed its 11 fields on 7.1.5 and RC3 alike. Development tooling only; nothing here ships.

