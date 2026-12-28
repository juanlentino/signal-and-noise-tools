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
- **Settings › Analytics: the explanations use the full width of their card,** as on Measurement › Analytics.
- **The Cron tab keeps the row of an unscheduled event for five seconds,** so its result can be read before the row leaves.
- **Two notes beside the firewall readings say only what the plugin reads today.**
- **The analytics keep reading the current dataset when the option that records the dataset check is missing.** The check's final answer is now in the code and is used only then; a stored answer, good or bad, still wins. The watch still comes due while the option is missing and says what the reads follow, and so does the "Cutover check" line of the SN Systems card.
- **The credential of a note or page carries the publish date its record signed.** `validFrom` and `datePublished` are now the signed `published_at`, letter for letter, in UTC. They used to be written in the site's current time zone. The proof, the signed bytes and every other field are unchanged.
- **Measurement › Analytics says when a visitor viewed more than 200 paths in a day.** The analytics worker (2.5.0) sends only the 200 most viewed paths of such a visitor-day and says how many there were, today and yesterday together. The line under "Views today" names that number when it is above zero. An older worker does not send it, and then nothing is said.
- **The résumé's machine-readable files give their last change in UTC.** `lastModified` in the JSON Resume, `updated` in the Markdown file and `REV` in the vCard are now the page's stored GMT time.
- **Health reads more of the login guard's status:** whether its per-account limit refuses or only counts, whether its outcome channel is configured, and whether a list it downloads is old by its own date. A version of the worker that does not report them is unknown, never a finding.

### Fixed
- **The commands on `/verify/` can be copied and run.** The last two stood on one line; each now has its own.
- **The small labels on `/stats/` stay small on a phone.** "Being read now", "Sources", "Countries" and "Who the machines are" showed there at almost twice their size.
- **Analytics, Posts: the column header the keyboard is on has an outline.**
- **The stored reads survive an answer with no rows.** When Analytics Engine answers the nightly or hourly read with no rows at all and days of that window already hold reads, nothing from that answer is stored and the log names those days; a day not stored yet stays not measured. A quiet day beside a day with rows, or with no reads stored in the window, is still recorded as measured with none.
- **The "Cutover check" line of the SN Systems card asks for a look whenever the stored verdict is not ok or holds no proven events,** the same rule as its watch.

## [2026.12.23] - 2026-12-27 — /verify/ follows the theme's design, and link and keyword suggestions are back in the post editor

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

