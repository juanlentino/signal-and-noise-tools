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
- **The change-label dialog marks house-style slips in the lines a save adds.** When an editor save is held for a label, the added lines are read for em dashes, spellings that are not American, the banned phrases, and the other tells a pattern can see ("quietly", "not just X but Y", a hedge cluster, three sentences of the same length in a row). What is found is listed in the dialog under "Style marks in the added lines", as text with a count and the words themselves, for example "Spelling that is not American: 2 (colour, centre)". The marks are advice only: they never hold, refuse or change a save, and a clean save shows no such section. Em dashes and the tells come from the anti-tell pass's own counter and the banned phrases from the existing lexicon ([inc/editor-change-label-style.php](inc/editor-change-label-style.php)). Spelling is read against a word list built from the spelling dictionaries themselves: all 2,589 lowercase words of four letters or more that the British or Canadian Aspell dictionary accepts and the American one does not ([data/spelling/](data/spelling/README.md), with the command that built it and the dictionary source's copyright notice), plus "whilst" and "amongst", which the American dictionary accepts and the house does not use. Limits: the check knows only what those dictionaries know, so a typo or a British word missing from them is not caught; a word the American dictionary also accepts ("towards", "gaol") is not marked; a quoted British source is marked like any other text; an edited line counts as added in full, so a mark may be for words that were already there; and the banned-phrase list marks "leverage" and "landscape" in any sense. Not yet run in a browser.

### Tests
- **Style marks are tested on the plugin's own detectors and the shipped word list.** `tests/editor-change-label-style.php` (new, 20): em dashes counted across lines and not confused with a hyphen or an en dash; spellings that are not American counted and named in order, twelve unrelated British spellings in one line all marked and their twelve American forms not, words that only share a stem left alone; the list itself is sorted, lowercase, free of duplicates and of ten common American words, and its source's copyright notice is beside it; banned phrases named; "not just" reported once. `tests/editor-change-label.php` (26) adds that a hold carries the marks, reads them from the whole line past the 240 characters shown, and that a mark never refuses a save or a label. `tests/editor-change-label-logic.php` (23, Node) adds that the dialog lists them as plain text under their own heading.

## [2026.12.10] - 2026-12-17 — Editorial Notes is no longer locked

### Changed
- **The AI plugin's Editorial Notes is no longer locked off.** Since 2026-11-06 this plugin forced that feature off along with Editorial Updates, because its suggestions feed the feature that rewrites a note and saves it. Read at the AI plugin 1.6.0, Editorial Notes changes no signed words: it runs only when the owner clicks "Generate Editorial Notes" in the editor, saves each suggestion as a core Note (a held comment of type `note`, which core keeps out of public comment queries and counts) and writes that Note's id into the block's delimiter, as core does for a Note added by hand. It never saves the post. The lock is removed and the feature answers to its own checkbox in the AI plugin again, which is off unless the owner turns it on. **What a visitor sees: nothing changes**, on or off. With it on, each click sends the text of every reviewable block to the AI provider, one request per block, four at a time, with no upper limit in the code (the AI plugin's documentation says 25 a run; its 1.6.0 source has no such cap), so a long note costs one request per paragraph, heading, list item, image or table. Core may also email the post author for each new Note, as it does for a Note added by hand, unless its Notes notification option is off; how many emails a run sends was not measured. The suggestions are advice to apply by hand, because Editorial Updates stays locked, as does WebMCP. The note ids reach the stored post only when the owner next saves it, and they sit in block delimiters, outside the signed text. Not yet run with the real AI plugin on the live site.

### Tests
- **A note id leaves the signed text alone, tested on the real normalizer and core's block parser.** `tests/ai-editorial-notes-signed-text.php` (new) signs one note body with and without note ids, in the single and the list form core writes, on a paragraph, a heading and the theme's void sidenote and pull-quote blocks (their real attribute names): the signed text and its hash are byte-identical, and a real edit to the words still changes them. Core's own `WP_Block_Parser` reads the id as a block attribute, and the HTML each block carries is byte-identical with and without it. Not covered here: what a dynamic block's own render does with its attributes, which belongs to that block. `tests/ai-ai-dedupe.php` now pins two locks and that Editorial Notes passes through in both directions.

