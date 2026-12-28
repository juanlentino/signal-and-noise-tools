# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.24] - 2026-12-28 — Credentials carry the publish date their record signed, and the commands on /verify/ can be copied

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

