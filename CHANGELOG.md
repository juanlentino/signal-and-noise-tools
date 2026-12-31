# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.32] - 2026-12-31 — The cache and its alerts settle by themselves, and pages with a search title are translated on WordPress 7.2

### Changed
- **Purges by tag that Cloudflare cannot take yet share one retry.** When many notes are saved in a few minutes, each call by tag that has to wait is covered by one later purge of the whole-site tag, not by a retry of its own. Calls by URL, by prefix and for the whole zone keep their own retry.

### Fixed
- **"Cache refresh refused" leaves Attention when a later purge has covered it.** A confirmed purge of the whole-site tag clears the record of a failed call by tag and takes away the retries of that tag still waiting. A record of a failed purge of URLs, of a prefix or of the whole zone stays until its own call, or a purge of the whole zone, is confirmed, or a later failure takes its place.
- **A cache alert that was mailed stops being due once a later refresh has covered it.** The watch "an alert fired" kept it for 24 hours after the mail. A page that broke, or an alert whose mail did not leave, stays due as before.
- **A search title or description saved by an agent clears its page.** Such a save touches no post, so the stored copy of the page stayed for up to two hours. That one page is cleared after the save now, with its Markdown copy: a note, in English or in Spanish, by its own tag, and a Page by its address.
- **A job that runs only while it has work is not reported late when it starts again.** Cron health counted from its last run before the pause, so the Spanish translation read as hours late in its first minutes. It now counts from the first round after the pause: the job is late once that round is missed by more than one interval. A running job that stops, or whose runs no longer finish, is reported at the same moment as before.
- **A note or page with a search title or description of its own is translated on WordPress 7.2.** Core's filter there writes the attributes of a tag in alphabetical order, and the reader of the answer takes the number and the mark of a text in either order. The suites with core's own hooks use the same filter as a site does.

