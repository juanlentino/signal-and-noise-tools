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
- **The block editor asks what kind of change it is before it saves new signed text.** When a save from the block editor would change the signed words or the title of a published note or signed page, the save is held and a dialog, "Label this change", lists the lines removed and added and asks for the kind of change: reading aid, correction, copy edit, claim changed, or no label. Save writes the post with that label beside the new version, the same label the apply tool stores; Cancel or Escape saves nothing and leaves the edits in the editor. A save that only touches settings, a block's hidden attributes (a Note's id, for one) or anything else outside the signed text is not held, and neither is a draft, an autosave or a preview. The existing rule holds: a save that adds a correction notice cannot be labeled a reading aid or a copy edit, and the dialog leaves those two out. The server compares the text with the signing normalizer itself and holds a save only when the editor asked for the check, so every other path (Quick Edit, the classic editor, the MCP doors, any API caller, or this script failing to load) saves exactly as before and mints an unlabeled version; a label that is unknown or refused is dropped, never a reason to refuse the save. Built on core's `editor.preSavePost` filter, `rest_pre_insert_{post_type}` and core's Modal and RadioControl ([inc/editor-change-label.php](inc/editor-change-label.php), [assets/editor-change-label.js](assets/editor-change-label.js)). While the dialog is open, core's own "Updating failed" notice sits behind it with the text "Not saved yet: this change needs a label."; it clears on Save and stays after Cancel. **Not yet run in a browser**: tested on the real normalizer, core's REST request and error classes, and the real script against a stand-in editor. Also not held, because they are not compared or do not pass through the editor's own save: a change to the date or author alone, a save that makes a post a signed subject in the same step (adding the Notes category, or opting a page in), and a save made through WordPress's save-all panel or the Site Editor. An error inside the check, on either side, lets the save through.

### Tests
- **The change-label step is tested on both sides.** `tests/editor-change-label.php` (new, 22) runs the save filter on the real normalizer and label rules: held only when asked and the signed words or title change; never for a note id, a draft, an autosave, a password-protected post or a post that is not a subject; a chosen label is held for the version, an unknown or refused one is dropped without refusing the save. `tests/editor-change-label-logic.php` (new, 21, Node) runs the decisions and the real panel script against a stand-in `wp`: a throwing filter fails open, the hold opens a titled dialog with a labeled radio group, Save saves once with the choice, the next save asks again, and Cancel saves nothing.

