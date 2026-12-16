# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.8] - 2026-12-16 — A no-argument tool answers when sent an argument, and the MCP Adapter parity is tested

### Changed
- **The Core MCP adapter card says how many of this plugin's abilities the adapter would serve.** On AI › MCP Clients, and on the same tile in the OpenStation desktop, one read-only line appears when the adapter is active: "53 of this plugin's abilities are offered by the adapter's default server to MCP clients that have already signed in as an administrator", counted by the adapter's own rule (`McpAbilityExposure::is_public()`), or from the same meta keys when that rule cannot be called, and the line says which. It reads "None" at zero, and says so with the reason when the adapter's default server is switched off (`mcp_adapter_create_default_server`). No setting and no button come with it, and nothing shows while the adapter is absent.
- **The `mcp_adapter_read_door` watch records why the live move waits.** Its ripeness rule is the same. Its text now states, dated 2026-12-16 against adapter 0.7.3, that parity is tested in CI and that the move waits on what the adapter does to the transport the write door shares: it flattens a `WP_Error` from the permission callback, requires a session for every legacy call after `initialize`, and cannot return an invalid-arguments protocol error (`-32602`) from a tool handler.

### Fixed
- **A tool that takes no arguments no longer breaks when it is sent one.** A call such as `signal-noise/get-health-scan` with `{"x":1}` raised an uncaught error on the MCP doors where an answer was owed. The doors publish an empty `properties` as `{}`, an object, and the input check handed that same wire-ready schema to core's `rest_validate_value_from_schema()`, which reads `properties` as an array. Both schema checks ([inc/mcp/mcp-tools-schema-parts.php](inc/mcp/mcp-tools-schema-parts.php)) now give core plain arrays through one helper, `sn_mcp_schema_for_core()`, so the verdict is core's: an extra argument is accepted where the schema allows extras and refused with core's message where it does not. Only a signed-in administrator could reach it. What a client is sent in `tools/list` is unchanged. Test: `tests/mcp-no-arg-tool-on-core.php` (new, on core's real validator).

### Tests
- **Parity with the official MCP Adapter is tested in CI, in a test process only.** `tools/fetch-mcp-adapter-test.sh` fetches the adapter at 0.7.3 (the WordPress.org ZIP, checked against a pinned sha256 before it is unpacked, never inside the repository) and both sweep jobs point `SNT_MCP_ADAPTER` at it. `tests/mcp-adapter-parity-on-adapter.php` builds an adapter server from the real read allowlist and sends the same calls through our door and through the adapter's request handler: the tool list, all 53 input and output schemas, the annotations and a call's `structuredContent` are equal. `tests/mcp-adapter-differences-on-adapter.php` pins each place they differ, one assertion each, saying whether it blocks a live move (sessions for legacy calls, an invalid input answered as a failed run where ours answers `-32602`, an empty-object output that loses its `structuredContent`, ability-backed tools renamed `signal-noise-x`) or does not (the unknown-tool sentence, `2025-03-26`, batches, GET and DELETE, `ttlMs`, slash escaping in the text block, HTTP statuses). `tests/mcp-adapter-anon-on-adapter.php` pins who gets in: a request with no user gets core's 401 `rest_forbidden` on both; with the read kill switch on, ours answers 403 `sn_mcp_read_disabled` and the adapter flattens that to `rest_forbidden`; and the adapter's WP-CLI transport asks no transport permission at all. No server is registered on any site, no route is added, and no door answers anything differently: `tests/mcp-adapter-absent.php` holds that line. The suites fail, never skip, when the adapter is not on disk. The factory's gate fetches the adapter the way it fetches core, and fetches core again when its shared copy predates the REST classes these suites load.

