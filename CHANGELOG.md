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
- **The queue of the Spanish notes books its event again by itself.** When the site's list of scheduled events is stored without it and a note is waiting, the job that runs every five minutes puts it back, with nobody on an admin page. Start does the same when it finds the queue running. A queue that was stopped stays stopped.

## [2027.1.1] - 2027-01-02 — A Spanish note edited by hand follows its English one by itself

### Changed
- **A Spanish note or page you edited follows its English one by itself.** When the English changes, only the texts that changed are checked. One that still says the same stays as it is, one that does not is brought up to date, and every other correction stays. A changed paragraph keeps its Spanish when a new one comes beside it, such as a correction at the end, or when the one beside it goes: the earlier English in the revisions says which it was. Texts of a list, a table, a section or a drawing that trade places take their Spanish along, and a figure that changed is checked where it stands. When a text leaves the English, the Spanish one in its place is read once beside it, and it goes only if it says the same. It is kept, and comes back if its English does. When only a link changed, your words stay and the new link takes the place of the old one, with no request to the model. If it is not certain where it goes, as when it moved to other words or two links traded addresses, your text stays and is listed. A correction that leaves out a link or an emphasis that only the Spanish had is listed too, and so is a text that was translated again because no correction of it could be used. If it is not clear which Spanish text belongs to which English one, as when a paragraph was split, two were joined, or a sentence moved to another one, nothing is written and the list says why, with the block that is in the way if there is one. When the Spanish has the same paragraphs in the same order already, saving it is enough. That one has no "Try again" until you put it in order and save it, and neither has one that is a draft, private or behind a password until you publish it. What you save is taken in the order it has, with the Key terms that only the Spanish has. One that is open in the editor waits until you close it. While one waits for that check, the form of its page in S&N › Content says so.
- **The ones marked "out of date" take their place in the queue once,** on the first admin page after the update. If that stops half way, or an older version of the plugin ran in between, a later admin page takes the rest. A title, summary or search text that may no longer match is not written. The list of notes, the card, the form of a page and the Translation box in the editor, which pages have now too, say that there is something to look at. The card names each of those notes and pages, as the way to its Spanish editor, and a failed one leads there too when its reason asks for something in the Spanish one. A text to look at stays listed while the English changes elsewhere, until you save the Spanish one or that text is gone, rewritten or checked again.
- **Search engines may list a Spanish note or page from the day it is published.** It no longer waits for "Mark as read". A translation stays out while its English one is unlisted, off the site or behind a password. When only that setting of the English one changes, both pages are cleared from the cache. The Read column, its buttons, its checkbox, its count and "Translation not read yet" are gone, for notes and for pages, on both versions of the screen. The first admin page after the update clears the site's cache once and sends IndexNow one list of the notes and pages that were waiting. IndexNow is also told of a translation when its English one is listed again. The indexing watch and the list of pages to request count the days of a translated page from when it opened, if that is later than its date, and call them days open to search engines. So does the morning brief.
- **`signal-noise/spanish-notes` takes start, stop and again.** There is nothing left to mark as read or unread, and `signal-noise/spanish-notes-status` has no `read` in its totals or its rows.
- **The AI page says what a person decides and what a model translates.** In English and in Spanish, the page says that a person applies any model text that reaches a published English field. It also says that a model translates the notes and some of the pages into Spanish, that each of those says so, and that a short text such as the description of a tag does not. `AI.md` and the README follow the same rule. There, and on the page that lists the families, the line about the bodies of the notes speaks of the original ones.

### Added
- **A Spanish text is read once more as it is about to be saved.** A shortcode, a block, a script, an event handler or an address that embeds goes in only if the English or the Spanish it was made from has it, the same apart from the words that a reader sees or hears. If not, nothing is saved and the reason names it.
- **Code in a Custom HTML block goes to the Spanish side as it is:** a script, a style, an event handler and the page inside a frame. The words around it are translated, and so are the spoken name of a frame or a text field, the text in a field, and a picture's text with a `>` in it. If it is not certain where an element ends, such as a script that is left open, nothing is sent and the reason names it.
- **`signal-noise/spanish-notes-status` says what to look at.** Each row has `to_look_at`, the texts a check left for a person to look at.

