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

## [2026.12.30] - 2026-12-30 — More pages can be in Spanish, and an agent on this computer can edit the Now, Uses and Workflow forms

### Added
- **An agent on this computer can read and change the Now, Uses and Workflow forms.** `signal-noise/content-form-status` gives the parts of each form, the fingerprint a change needs, and whether the page still holds what the form writes. `signal-noise/content-form-apply` changes only the parts named and saves as the form does, as a dry run unless asked otherwise. A Workflow row without "Show on page" is counted and its text is never given, and a save keeps it as it was, in its place.
- **Now, Uses and Workflow on S&N › Content say where their Spanish page stands:** up to date, being translated, edited by hand and out of date, or not updated and why, with a link to it.
- **The other public pages can be in Spanish too,** each at its own address, such as `/ahora/`, `/accesibilidad/`, `/privacidad/` and `/estadisticas/`. The same queue translates them after their English page changes, and a save of Now, Uses or Workflow in S&N › Content counts as a change. A page you edited is never written over, and one waits for your Read mark before it reaches search engines. The Provenance pages and their essays stay in English for now. The other pages come with a theme that can show them; with an older theme nothing new happens. Webhooks announce the English page, not its translation.
- **The pages whose words code prints, such as `/estadisticas/`, `/colofon/`, `/verificar/` and `/madurez/`, are published once,** on the first admin page after the plugin and the theme are both updated, and the edge cache is cleared once for all of them. An address that a page, a note, a media file or a redirect already has is left as it is, and the reason is shown. A page under another one waits until the Spanish page above it is there, and the card says so. `/verificar/` is the plugin's own page, as `/verify/` is, so once published it stays the same with any theme.
- **Only what the English page shows is translated.** A hidden block, a Scheduled block that is not open and a Workflow row without "Show on page" stay out, and a Code block keeps its text, marked as English. When something that was translated is hidden, the Spanish side goes to draft at once, notes included, until the next translation, also when its words were changed first. A note that had something hidden when 2026.12.29 translated it does so after its next translation.
- **The tags have their pages in Spanish,** at `/notas/etiquetas/` and `/notas/etiqueta/<slug>/`, and the notes in Spanish have a feed at `/notas/feed/`.
- **S&N › Content › Notes in Spanish lists the pages with their state,** and leads to core's list of Pages with only the translated ones, where each has "Mark as read" and "Translate again". `signal-noise/spanish-notes` and `signal-noise/spanish-notes-status` cover the pages under the same names.
- **A stored sentence without Spanish, such as an edited line of the roadmap or a new tag description, is translated by the same queue** and shown in English until then. `signal-noise/spanish-notes-status` lists which ones and why.
- **Before going back to an older version of the plugin,** put the pages whose words code prints, the translated ones you have not read, and `/notas/empeza-aca/` in any case, to draft. `docs/BILINGUAL.md` has the steps.
- **The pages that code prints speak Spanish.** The stats page, the colophon, the maturity index with its seven pages and its roadmap, and the reading time say every sentence, figure and date in Spanish on their Spanish page. A page in English that a list names there is marked as English for a screen reader, in Most read and in Being read now. The English pages say what they said.
- **`/verificar/` is the verify page in Spanish.** It runs the same four checks in the same scripts. A link at the foot of each page leads to the other with the note that is being checked. Signed text and a publisher's reason for a withdrawal stay in English and are marked as English for a screen reader.
- **A sentence kept in the settings has its Spanish looked up when the page is drawn:** a roadmap line, the description of a tag that has notes. Until it has one, the Spanish page says it in English, marked as English, never a blank.

### Changed
- **hreflang names only pages that search engines may list.** When either page of a pair is marked `noindex`, neither names the other. The EN | ES switch still leads from one to the other.
- **`sn-apply` refuses a change to /now, /about/uses or /workflow that the next save of its form would erase,** in the dry run too, and names `content-form-apply`. The search title and the card title can still be set there, and so can the search description of /now and /about/uses. On /workflow the description is the form's Dek. `ai-link-apply` refuses a link on these pages for the same reason.
- **What is stored, cached or mailed is made in English on every page,** so a visit to a Spanish page never changes what an English one shows.
- **A Spanish page or note with a password is not named on other pages:** not in a list, in a link, in the EN | ES switch or in hreflang.
- **Two labels and a line of the contact form have new Spanish wording.**
- **The EN | ES switch on `/notes/` leads to `/notas/`,** and each names the other in hreflang.
- **On a narrow screen, the table of each maturity page is a stack of rows,** in both languages.

