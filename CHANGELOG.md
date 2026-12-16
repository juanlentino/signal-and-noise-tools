# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

### Changed

- **The AI plugin's Text to Speech is no longer locked off; its player is kept outside the signed part of a note.** Since 2026-11-06 this plugin forced that feature off, because its "Listen to this post" player is added through `the_content` and so landed inside the post-content element, the region the public ledger's checker compares with the signed text (the way MailPoet's form failed all 50 notes in October). The lock is removed and the feature answers to its own checkbox in the AI plugin again, which is off unless the owner turns it on. **What a visitor sees: nothing changes.** No player appears on any page unless the owner turns Text to Speech on in the AI plugin and generates audio for a note. When that happens, the player appears on that note's page directly above the note's text, after the title: the same place the AI plugin puts it, one step outside the content element, so a keyboard or screen-reader user meets the title, then the player, then the note. The note's signed text, its content hash and every provenance check stay what they were. The AI plugin still builds and prints its own player; only where it lands moved (`inc/ai-tts-outside-signed-region.php`, through the AI plugin's own `wpai_tts_player_markup` filter and the same post-content hook the "Cited by" list uses). On a theme without blocks nothing is moved. The other three locks (Editorial Updates, Editorial Notes, WebMCP) are unchanged. Read at the AI plugin 1.6.0; not yet run against the real AI plugin on the live site.

### Tests

- **Text to Speech outside the signed region is tested on core's own post-content block.** `tests/ai-tts-outside-signed-region.php` runs core's hook API and core's `core/post-content` render callback with a faithful copy of the AI plugin's player callback (1.6.0, `Text_To_Speech.php` lines 68 and 268 to 315). With the feature off, the rendered note is byte-identical with and without this change. With it on, the player is a sibling before the element, the element is byte-identical to the feature-off element, the region the ledger checker reads holds the signed bytes only, and the content hash recomputed from it is unchanged; a query-loop post gets no player. `tests/ai-ai-dedupe.php` now pins three locks and that Text to Speech passes through in both directions.

## [2026.12.8] - 2026-12-16 — A no-argument tool answers when sent an argument, and the MCP Adapter parity is tested

### Changed
- **The Core MCP adapter card says how many of this plugin's abilities the adapter would serve.** On AI › MCP Clients, and on the same tile in the OpenStation desktop, one read-only line appears when the adapter is active: "53 of this plugin's abilities are offered by the adapter's default server to MCP clients that have already signed in as an administrator", counted by the adapter's own rule (`McpAbilityExposure::is_public()`), or from the same meta keys when that rule cannot be called, and the line says which. It reads "None" at zero, and says so with the reason when the adapter's default server is switched off (`mcp_adapter_create_default_server`). No setting and no button come with it, and nothing shows while the adapter is absent.
- **The `mcp_adapter_read_door` watch records why the live move waits.** Its ripeness rule is the same. Its text now states, dated 2026-12-16 against adapter 0.7.3, that parity is tested in CI and that the move waits on what the adapter does to the transport the write door shares: it flattens a `WP_Error` from the permission callback, requires a session for every legacy call after `initialize`, and cannot return an invalid-arguments protocol error (`-32602`) from a tool handler.

### Fixed
- **A tool that takes no arguments no longer breaks when it is sent one.** A call such as `signal-noise/get-health-scan` with `{"x":1}` raised an uncaught error on the MCP doors where an answer was owed. The doors publish an empty `properties` as `{}`, an object, and the input check handed that same wire-ready schema to core's `rest_validate_value_from_schema()`, which reads `properties` as an array. Both schema checks ([inc/mcp/mcp-tools-schema-parts.php](inc/mcp/mcp-tools-schema-parts.php)) now give core plain arrays through one helper, `sn_mcp_schema_for_core()`, so the verdict is core's: an extra argument is accepted where the schema allows extras and refused with core's message where it does not. Only a signed-in administrator could reach it. What a client is sent in `tools/list` is unchanged. Test: `tests/mcp-no-arg-tool-on-core.php` (new, on core's real validator).

### Tests
- **Parity with the official MCP Adapter is tested in CI, in a test process only.** `tools/fetch-mcp-adapter-test.sh` fetches the adapter at 0.7.3 (the WordPress.org ZIP, checked against a pinned sha256 before it is unpacked, never inside the repository) and both sweep jobs point `SNT_MCP_ADAPTER` at it. `tests/mcp-adapter-parity-on-adapter.php` builds an adapter server from the real read allowlist and sends the same calls through our door and through the adapter's request handler: the tool list, all 53 input and output schemas, the annotations and a call's `structuredContent` are equal. `tests/mcp-adapter-differences-on-adapter.php` pins each place they differ, one assertion each, saying whether it blocks a live move (sessions for legacy calls, an invalid input answered as a failed run where ours answers `-32602`, an empty-object output that loses its `structuredContent`, ability-backed tools renamed `signal-noise-x`) or does not (the unknown-tool sentence, `2025-03-26`, batches, GET and DELETE, `ttlMs`, slash escaping in the text block, HTTP statuses). `tests/mcp-adapter-anon-on-adapter.php` pins who gets in: a request with no user gets core's 401 `rest_forbidden` on both; with the read kill switch on, ours answers 403 `sn_mcp_read_disabled` and the adapter flattens that to `rest_forbidden`; and the adapter's WP-CLI transport asks no transport permission at all. No server is registered on any site, no route is added, and no door answers anything differently: `tests/mcp-adapter-absent.php` holds that line. The suites fail, never skip, when the adapter is not on disk. The factory's gate fetches the adapter the way it fetches core, and fetches core again when its shared copy predates the REST classes these suites load.

