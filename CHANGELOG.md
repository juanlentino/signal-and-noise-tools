# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.11] - 2026-12-17 — The block editor asks for a change label before it saves new signed text

### Added
- **The change-label dialog marks house-style slips in the lines a save adds.** When an editor save is held for a label, the added lines are read for em dashes, spellings that are not American, the banned phrases, and the other tells a pattern can see ("quietly", "not just X but Y", a hedge cluster, three sentences of the same length in a row). What is found is listed in the dialog under "Style marks in the added lines", as text with a count and the words themselves, for example "Spelling that is not American: 2 (colour, centre)". The marks are advice only: they never hold, refuse or change a save, and a clean save shows no such section. Em dashes and the tells come from the anti-tell pass's own counter and the banned phrases from the existing lexicon ([inc/editor-change-label-style.php](inc/editor-change-label-style.php)). Spelling is read against a word list built from the spelling dictionaries themselves: all 2,589 lowercase words of four letters or more that the British or Canadian Aspell dictionary accepts and the American one does not ([data/spelling/](data/spelling/README.md), with the command that built it and the dictionary source's copyright notice), plus "whilst" and "amongst", which the American dictionary accepts and the house does not use. Limits: the check knows only what those dictionaries know, so a typo or a British word missing from them is not caught; a word the American dictionary also accepts ("towards", "gaol") is not marked; a quoted British source is marked like any other text; an edited line counts as added in full, so a mark may be for words that were already there; and the banned-phrase list marks "leverage" and "landscape" in any sense. Not yet run in a browser.

### Tests
- **Style marks are tested on the plugin's own detectors and the shipped word list.** `tests/editor-change-label-style.php` (new, 20): em dashes counted across lines and not confused with a hyphen or an en dash; spellings that are not American counted and named in order, twelve unrelated British spellings in one line all marked and their twelve American forms not, words that only share a stem left alone; the list itself is sorted, lowercase, free of duplicates and of ten common American words, and its source's copyright notice is beside it; banned phrases named; "not just" reported once. `tests/editor-change-label.php` (26) adds that a hold carries the marks, reads them from the whole line past the 240 characters shown, and that a mark never refuses a save or a label. `tests/editor-change-label-logic.php` (23, Node) adds that the dialog lists them as plain text under their own heading.

