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
- **"Suggest keywords" and "Suggest links" are back in the post editor,** in the Signal & Noise panel. "Suggest keywords" lists words from the saved text. Choosing one fills the Focus keyword field, and it is stored when you save the post. "Suggest links" lists related notes that a published note does not link to yet, with the tags they share, a score and a button that copies the link. Both run only when pressed, and a press makes no AI call.
- **The `link-candidates` ability also returns the tags** that two notes share.

### Changed
- **`/verify/` follows the theme's design.** Its colors, fonts, lines, corners, letter case, label weights and small text come from the theme's design files and the saved look, so a redesign reaches this page too. With today's look its design stays the same, apart from the colors and focus rings named under Fixed.
- **The share images of notes and pages take their four colors from the theme's design files:** ground, title, quiet text and accent. Today's images stay the same. After a redesign, an image shows the new colors once it is drawn again.
- **The résumé pages (`/resume/` and `/cv/`) take their title size, line heights, summary size and capitals from the theme's design.** Each page takes them the next time the plugin writes it: publishing the résumé, making its PDF or applying the Spanish text. A save in the editor does not. They look the same as before. The stored titles are then in normal case, and the design prints them in capitals, so machine text such as `/resume.json` reads "Resume" instead of "RESUME".
- **The Colophon names the fonts the theme uses,** so the sentence stays true after a redesign. It reads the same today.

### Removed
- **Support for The SEO Framework.** That plugin left the site in May 2026. Pages, structured data, sitemaps and redirects answer as before.

### Fixed
- **An edit no longer publishes a scheduled post by accident.** When a post's scheduled time has passed or is less than a minute away, the Apply buttons on Health, Pattern Adoption and Block Migrations, the editors for Now, Uses, Workflow and Resume, and the agent tools behind them change nothing and leave it scheduled. A plain sentence says why and what to do.
- **The roadmap board fits narrow windows.** On `/maturity/roadmap/`, the board was cut at the right edge in windows between about 820 and 970 pixels wide, and in wider ones with larger text. Its columns now stack before that happens.
- **Red text on `/verify/` is easier to read in dark mode:** the stamp of a failed check, the link in the facts box, the tag of a source that disagrees, and the removed words and their version label in Compare versions. The frames of the stamp, the tag and the label follow. The footer links and the hash links in the proof walk are easier to read under the pointer, and the link in the facts box turns to the text color there.
- **Keyboard focus on `/verify/` is easy to see, light and dark.** Every stop of the Tab key has a clear ring, including the open panel, which had none.
- **A confirmed note no longer shows an old number of Bitcoin confirmations.** Its anchor proof in the S&N app, and in the `note-dossier` answer for agents, names the block alone. Notes still waiting keep their count.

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

