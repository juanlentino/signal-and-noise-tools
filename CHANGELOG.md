# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.9] - 2026-12-17 — MCP calls refuse non-object arguments, and Text to Speech is protected instead of locked

### Changed
- **The AI plugin's Text to Speech is no longer locked off; its player is kept outside the signed part of a note.** Since 2026-11-06 this plugin forced that feature off, because its "Listen to this post" player is added through `the_content` and so landed inside the post-content element, the region the public ledger's checker compares with the signed text (the way MailPoet's form failed all 50 notes in October). The lock is removed and the feature answers to its own checkbox in the AI plugin again, which is off unless the owner turns it on. **What a visitor sees: nothing changes**, unless Text to Speech is on in the AI plugin and audio has been generated for a note. This plugin cannot read that setting from outside the site: if it was switched on before the lock, the feature's editor panel returns on install. When that happens, the player appears on that note's page directly above the note's text, after the title: the same place the AI plugin puts it, one step outside the content element, so a keyboard or screen-reader user meets the title, then the player, then the note. The note's signed text, its content hash and every provenance check stay what they were. The AI plugin still builds its own player; this plugin prints that same markup one step earlier, and only while a post-content block is being rendered. Anywhere else the content runs, such as a note's own content feed, the player stays where the AI plugin put it; only where it lands on the page moved (`inc/ai-tts-outside-signed-region.php`, through the AI plugin's own `wpai_tts_player_markup` filter and the same post-content hook the "Cited by" list uses). On a theme without blocks nothing is moved. The other three locks (Editorial Updates, Editorial Notes, WebMCP) are unchanged. Read at the AI plugin 1.6.0; not yet run against the real AI plugin on the live site.

### Fixed
- **An MCP `tools/call` whose `arguments` is not an object is refused.** The MCP specification defines `arguments` as an object. On both doors a string, a number or a boolean used to run the tool with no arguments, so a malformed call read as a success. A non-empty list was handed to the tool as input keyed 0, 1, and so on, which every tool this plugin ships already refused, with an unrelated message ("0 is not a valid property of Object."). Each is now refused with JSON-RPC `-32602`, "Invalid arguments: arguments must be an object.", before the permission check and before the tool runs, and is recorded the way the existing invalid-input refusal is: `invalid_input` in telemetry on both doors, and a denied row in the write door's audit log. Unchanged: absent `arguments`, `null` and `{}` mean "no arguments". So does an empty list `[]`, because the request body is decoded to associative arrays, where `{}` and `[]` are the same value. For the same reason an object whose keys are exactly "0", "1", and so on in order reads as a list and is refused; no tool declares such keys. The read-only remote bridge route is a separate path and is not changed. Pinned by `tests/mcp-non-object-arguments-on-core.php` on core's real `WP_Ability`, and the adapter comparison in `tests/mcp-adapter-differences-on-adapter.php` now records that both doors refuse.

### Tests
- **Text to Speech outside the signed region is tested on core's own post-content block.** `tests/ai-tts-outside-signed-region.php` runs core's hook API and core's `core/post-content` render callback with a faithful copy of the AI plugin's player callback (1.6.0, `Text_To_Speech.php` lines 68 and 268 to 315). With the feature off, the rendered note is byte-identical with and without this change. With it on, the player is a sibling before the element, the element is byte-identical to the feature-off element, the region the ledger checker reads holds the signed bytes only, and the content hash recomputed from it is unchanged; a query-loop post gets no player. Outside a post-content block (a content feed), and when another filter short-circuits the block, the AI plugin's output is left as it wrote it and nothing is taken. A post-content block for another post inside the note's own content (a query loop) does not end the note's hold. `tests/ai-ai-dedupe.php` now pins three locks and that Text to Speech passes through in both directions.

