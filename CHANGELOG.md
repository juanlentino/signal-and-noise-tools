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
- **The block editor asks what kind of change it is before it saves new signed text.** When a save from the block editor would change the signed words or the title of a published note or signed page, the save is held and a dialog, "Label this change", lists the lines removed and added and asks for the kind of change: reading aid, correction, copy edit, claim changed, or no label. Save writes the post with that label beside the new version, the same label the apply tool stores; Cancel or Escape saves nothing and leaves the edits in the editor. A save that only touches settings, a block's hidden attributes (a Note's id, for one) or anything else outside the signed text is not held, and neither is a draft, an autosave or a preview. The existing rule holds: a save that adds a correction notice cannot be labeled a reading aid or a copy edit, and the dialog leaves those two out. The server compares the text with the signing normalizer itself and holds a save only when the editor asked for the check, so every other path (Quick Edit, the classic editor, the MCP doors, any API caller, or this script failing to load) saves exactly as before and mints an unlabeled version; a label that is unknown or refused is dropped, never a reason to refuse the save. Built on core's `editor.preSavePost` filter, `rest_pre_insert_{post_type}` and core's Modal and RadioControl ([inc/editor-change-label.php](inc/editor-change-label.php), [assets/editor-change-label.js](assets/editor-change-label.js)). While the dialog is open, core's own "Updating failed" notice sits behind it with the text "Not saved yet: this change needs a label."; it clears on Save and stays after Cancel. **Not yet run in a browser**: tested on the real normalizer, core's REST request and error classes, and the real script against a stand-in editor. A page saved from the Site Editor was not checked.

### Tests
- **The change-label step is tested on both sides.** `tests/editor-change-label.php` (new, 20) runs the save filter on the real normalizer and label rules: held only when asked and the signed words or title change; never for a note id, a draft, an autosave, a password-protected post or a post that is not a subject; a chosen label is held for the version, an unknown or refused one is dropped without refusing the save. `tests/editor-change-label-logic.php` (new, 19, Node) runs the decisions and the real panel script against a stand-in `wp`: a throwing filter fails open, the hold opens a titled dialog with a labeled radio group, Save saves once with the choice, the next save asks again, and Cancel saves nothing.

## [2026.12.10] - 2026-12-17 — Editorial Notes is no longer locked

### Changed
- **The AI plugin's Editorial Notes is no longer locked off.** Since 2026-11-06 this plugin forced that feature off along with Editorial Updates, because its suggestions feed the feature that rewrites a note and saves it. Read at the AI plugin 1.6.0, Editorial Notes changes no signed words: it runs only when the owner clicks "Generate Editorial Notes" in the editor, saves each suggestion as a core Note (a held comment of type `note`, which core keeps out of public comment queries and counts) and writes that Note's id into the block's delimiter, as core does for a Note added by hand. It never saves the post. The lock is removed and the feature answers to its own checkbox in the AI plugin again, which is off unless the owner turns it on. **What a visitor sees: nothing changes**, on or off. With it on, each click sends the text of every reviewable block to the AI provider, one request per block, four at a time, with no upper limit in the code (the AI plugin's documentation says 25 a run; its 1.6.0 source has no such cap), so a long note costs one request per paragraph, heading, list item, image or table. Core may also email the post author for each new Note, as it does for a Note added by hand, unless its Notes notification option is off; how many emails a run sends was not measured. The suggestions are advice to apply by hand, because Editorial Updates stays locked, as does WebMCP. The note ids reach the stored post only when the owner next saves it, and they sit in block delimiters, outside the signed text. Not yet run with the real AI plugin on the live site.

### Tests
- **A note id leaves the signed text alone, tested on the real normalizer and core's block parser.** `tests/ai-editorial-notes-signed-text.php` (new) signs one note body with and without note ids, in the single and the list form core writes, on a paragraph, a heading and the theme's void sidenote and pull-quote blocks (their real attribute names): the signed text and its hash are byte-identical, and a real edit to the words still changes them. Core's own `WP_Block_Parser` reads the id as a block attribute, and the HTML each block carries is byte-identical with and without it. Not covered here: what a dynamic block's own render does with its attributes, which belongs to that block. `tests/ai-ai-dedupe.php` now pins two locks and that Editorial Notes passes through in both directions.

