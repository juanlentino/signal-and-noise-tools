# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

### Fixed
- **Release notes on S&N › Connections › Discography are all kept when the box is saved in the S&N window.** Its form keeps one value for each field name, so a save kept only the last row. Each row now has names of its own. A note that was lost has to be typed again.

## [2026.12.26] - 2026-12-28 — A link on a Spanish page leads to the Spanish page when there is one, and the contact page is in Spanish too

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

