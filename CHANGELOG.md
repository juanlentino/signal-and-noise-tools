# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.28] - 2026-12-29 — The Richter notes are back on the music pages, and Last error gives Spotify's own reason

### Fixed
- **The Richter releases on `/music/` and `/musica/` have their stage-manager note again, in English and in Spanish.** The first admin load after the update writes it once, on each Richter release that has no note.
- **Last error on S&N › Connections › Discography gives Spotify's own reason after the HTTP number,** when its answer has one.

