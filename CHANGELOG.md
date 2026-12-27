# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.22] - 2026-12-27 — The public pages follow the theme's design, and small fixes on the admin screens

### Changed
- **The MCP read door no longer lists `get-analytics-summary`,** and neither does the public agent card. Call `sn-metrics` with section `analytics_summary` for the same figures. The ability itself stays for the dashboard, the AI Copilot and REST.
- **The stats, colophon, maturity and roadmap pages, the proof panel and the reading path read the theme's design names** for lines, corners, shadows, letter case, small text, label weights and transition times, with today's values as the fallback, so the pages look the same. Frames and marks that show a state keep their own values.

### Fixed
- **The daily self-check counts a section whose error is empty as a section that read** (`inc/scheduled-reads.php`).
- **The refusals line on AI > Agent tools says "1 time" when the busiest rule declined one write,** in the classic page and in the desktop window.
- **"5xx by status code" on Measurement > Analytics gives a code such as 503 without naming who answered,** because that count does not hold it. The codes only Cloudflare returns, 520 to 527, keep their meaning.
- **A save on Settings > General comes back to the section that was open,** in the classic page and in the desktop window.
- **The open sub-tab and section stay marked in the desktop window** after a save or a refresh, for the eye, the keyboard and screen readers, and a link to one section of Settings > General opens it.
- **The message after a save in the desktop window leaves with its screen.** Opening another tab or sub-tab ends it, and it does not come back with the screen.
- **A tab or sub-tab opened in the desktop window starts at the top.** A link to one place on a screen still goes to that place.
- **The test run fetches the WordPress files it needs with two git requests** (`tools/fetch-wp-test-core.sh`), and stops when one of them does not exist.

