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
- **Old webmention claims that never verified leave by themselves.** A claim leaves when it came in more than 30 days ago, at least three checks of it have started and none verified it, and its page was not read at the last one. The job that checks the claims removes it; its source can send it again. A claim that was verified or unattributed once stays, and so does every claim stored before this version. Integrity › Citations says so.

### Changed
- **The webmention inbox's limit counts the unverified claims that can still leave by themselves.** The other unverified claims no longer take a place, and claims that arrive at the same moment are counted one at a time. When it takes none, its 429 answer now reads "the citation inbox takes no new claim right now; try again later", and the answer is the same when the claims cannot be counted.
- **A citing page is read as cURL hands it over, at most 512,000 bytes of it.** For these requests WordPress does not decode the page a second time.
- **Integrity › Citations says of an empty list only that it was read and holds nothing.** It no longer says that nobody has sent a webmention.
- **PHPStan analyzes `apps/` too.** A mistyped function or class name in a window's file fails the check, as it does in `inc/`.
- **The code in `inc/` and `apps/` asks far less often whether a function exists.** 2,158 checks that always answered yes are gone: the function is in a file the plugin always loads, or in WordPress 7.2, the oldest version the plugin runs on. Another 45 stood around a function's own declaration, as if something else could declare it first, and nothing does. Nothing on the site or in the windows changes.

### Fixed
- **The list of recent notes in the structured data of `/notes/` names only notes without a password.**
- **The "Cutover check" line of the SN Systems card says in plain words what needs a look:** every read, or only the custom-event reads, uses the old dataset. It no longer speaks of a stopped write, which a stored verdict may not say.
- **Three texts about readings that are not there use plain words.** The SN Deploy Status card says in a sentence, on the sign beside a worker, why its version was not read or that no tag of it is known; it used to show the short code the site sends, such as `no-endpoint`. The description of `get-deploy-status` says that a worker whose version could not be read stays in the list, and `cloudflare-status` says when `honest_from` is blank. The values and the shapes are the same.
- **Top pages count a visit only where the visitor viewed the page.** `/` used to add the visitor-days that are stored under it without a page view. The Top pages and Topics lists, the export, `get-analytics-top-content` and the visits by path of `analytics-query` now leave them out, and a path with no view and no such visit is not listed. `get-analytics-top-content` says how many the window had in `viewless_visits`, the figure `analytics_summary` already gives. Days stored before the two were told apart keep the count they had.
- **A revision or an autosave is judged by the password of its post before its text goes to the AI.** The excerpt, description, card title, link, pair, phrase and in-post image suggestions all ask one shared function. A revision whose post is gone gives neither its body nor its excerpt.
- **The alerts watch prints the site's own addresses as they are.** A page, a coded link or a file in WordPress's own folders whose name looks like a key or a number used to read as `{token}`, `{hash}` or `{number}` in the note. Any other path is still cleaned.
- **The 5xx lists an agent reads keep the status and the cache answer of a request for `*`.** The path itself reads as `/{text}`.
- **AI calls that end at the same moment wait their turn to be added.** The month's total, the total by feature, the Copilot, Agents and Other figures, the call log and the Jev meter each wait up to five seconds for the database's named lock, read what is stored then, and add to it. A cost is added without the lock too. When the database does not answer, the Copilot, Agents and Other figures, the call log and the Jev meter keep what they hold.
- **A dated model id in the public price list is compared with the built-in price of the same model without the date.** More than four times away from it, the built-in price stays in use and the settings screen names the id. Such an id used to be compared only with its own earlier price.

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

