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
- **The contact page is in Spanish at `/contacto/`, with `/contacto/personal/`.** Both are published and paired with the English pages on the next admin load after the update; a page or a redirect already at those addresses is left as it is. The form is the one on `/contact/`: the same fields, topics, spam checks and mail, with labels, choices, errors and the message after sending in Spanish. A topic in the address is preselected as before. The words are in `inc/bilingual-form-strings.php`.
- **S&N › Settings has a Spanish availability line, shown on `/contacto/`.** While it is empty, the page shows the English line marked as English. Both need theme 2026.12.15. The update fills it once when the English line is "Available for any type of work".
- **`tools/crawl-spanish.php` reads the running site and lists where a Spanish reader would leave Spanish:** links, the EN | ES switch, lang, hreflang, canonical, title, description and sitemap of every page. `tests/bilingual-links-on-core.php` holds the rule for links in CI.

### Changed
- **Links on a Spanish page lead to the Spanish page when there is one.** This covers the menu, the text, buttons, the footer and the form, and keeps the query and the fragment. A link typed with a post's number (`/?p=12`) or without a leading slash is left as it is. Stored text does not change.
- **On a Spanish page, a link to a page only in English says "(en inglés)" and has `hreflang="en"`.** A link that said it already is not told twice.
- **An address without a page under a Spanish page is answered in Spanish,** such as `/servicios/nada/`. The words of that page come with the theme.
- **Visits to `/cv` and `/contacto` count as visits to `/resume` and `/contact`** in the North Star and in the direct visits to the contact page. The North Star can read higher from this version on.
- **The notes in the code say what the code does today and are shorter.** The code is the same.

## [2026.12.25] - 2026-12-28 — Old webmention claims leave by themselves, top pages count viewed visits, and the code is about 1,750 lines shorter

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

