# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.31] - 2026-12-31 — The research pages can be in Spanish, as Firma de Origen, and the Spanish notes use that name

### Added
- **The research pages can be in Spanish:** `/provenance/` at `/firma-de-origen/`, with the title "Firma de Origen", and the three essays and the objections below it. The essays keep their English titles, and the papers stay in English at their own addresses. **Translate** in S&N › Content › Notes in Spanish takes the five pages once the queue has nothing left. Search engines may list all five from the day they are published, without the Read mark; only the essays are pillars.
- **A Spanish note or page that is already there can get a new address and a new title** from one table in the plugin (`inc/note-es-rename-table.php`), once for each row, on the first admin page after the update. The old address leads to the new one with a 301. A title or address you changed stays, an address in use is not taken, and the text goes on following its English page. One that did not get its new address or title is listed with the reason in S&N › Content › Notes in Spanish and in `signal-noise/spanish-notes-status`, until you change it by hand.
- **Content Health reads the search title of a Spanish note, published or scheduled, on length only,** as it does for a page: one over 65 characters is listed with a link to that note.

### Changed
- **"Provenance" is "Firma de Origen" in new Spanish translations,** with the initials FdO in a text about it. The general idea is said in plain words, and "procedencia" stays where a law, a standard or another trade uses it as its own word. A text that is already translated keeps its words until its English page changes.
- **The Spanish that the plugin itself prints says "Firma de Origen" too:** the maturity pages, the roadmap, the contact form, the summaries of the notes, the Markdown copy of the CV, and the CV and contact page a new install starts with. The colophon says "firma criptográfica" for the signature made with the site's key.
- **Seven Spanish notes have a new title and address,** such as "Dos tipos de verificación" at `/notas/dos-tipos-de-verificacion/`, and the maturity page on signing is "Firma y verificación" at `/madurez/firma-y-verificacion/`. The old addresses lead to the new ones.
- **The tag "Provenance adoption" is "Adopción de la Firma de Origen" in Spanish.**
- **The tag for the royalties nobody could match is "Regalías black box" in Spanish,** the name the trade uses, and new translations say "black box" for them, as do the Spanish summaries of the two notes that name them. "Caja negra" stays for a machine nobody can look into.
- **The North Star counts `/firma-de-origen/` and the pages below it with `/provenance/`.**
- **The instructions for a new translation and for its two readings say how the name is used in a sentence:** not "la firma firma" but another verb or subject, one "firma" of two that are close together, no nationality after the name, and "las FdO" for more than one. They also give the length of the two texts a search result shows, which the request marks: at most 65 characters for the search title, in words a person would search, and 130 to 155 for the description. A longer one is stored as it came.
- **Jev gets the instructions of each question as one text,** the question and then its note, for every question the plugin asks.

### Fixed
- **The address of a Spanish note keeps the two parts of a figure in its title:** the decimal comma becomes a dash, so "3,3 por ciento" gives `3-3-por-ciento`. The notes that are there get theirs once, on the first admin page after the update, and the address each had leads to it. An address you chose stays.
- **A Spanish page goes below the Spanish page of its English parent,** at whatever address that one has.
- **`/llamada/` says in its title that the call takes 15 minutes, as the English page does,** and `/hecho-sobre-el-core/` names WordPress in its title. Both titles, and the one of the Spanish note on the industry's metadata problem, get their new words once, in the same step; a title you edited stays.

