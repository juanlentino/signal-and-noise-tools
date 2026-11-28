# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.11.68] - 2026-11-28 — The S&N desks list after the shell's own workspace templates

### Changed
- **The S&N Publishing and S&N Operations templates now list after the shell's own.** Their sort keys are 40 and 50, after Commerce, Learning and Publishing (10, 20, 30); they were 1 and 2, which put them first. Test: `tests/desktop-mode-workspaces.php`.

