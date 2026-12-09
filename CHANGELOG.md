# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.6] - 2026-12-09 — A rights-evidence hold resolves itself, and records carry credited train reads

### Fixed
- **A long daily crawler series no longer shows zeros for days it did not read.** The sensor returns at most 10,000 rows, oldest first, so a 90-day read with `series: "day"` ran out of rows about a month back and every later day showed `first_party: 0`, `ai_training: 0` and empty lists, which reads as "no crawler came". After the day the rows stop, `first_party` and `purposes` are now null, `ai_training` and `ai_surfaces` are left out, and the day's exact total is kept; the day the rows stop on keeps what was read, a floor. A read that is not truncated is unchanged. Admin and remote reads both. The two output schemas are untouched, since the remote one is a pinned contract: their descriptions still say "zero-filled" and get the new wording with contract 39. Test: `tests/machine-readers-daily.php`.

### Changed
- **A rights-evidence month no longer waits for the owner when a train count swings, and each record carries the credited count beside the claimed one.** The more-than-3x rule held a month until the owner lifted it, and it compared counts by claimed user agent; November 2026 was held that way, by four claimed-count reasons. The rule now compares credited train reads (the credit ladder Machine Readers uses, impostors left out) and holds nothing: a swing that survives crediting is written into the record and the month posts when its 72-hour review window ends. A reader of a record composed from now on sees `crawling.train_credited` next to `crawling.train` (unchanged, still by claimed user agent, schema still 2), `identity.credited` saying what the credited count leaves out, and `crawling.train_swing` with both numbers when there is a swing. When the previous month's record kept no credited count, the count is re-read from the sensor and the sentence says so; when it cannot be re-read, the claimed counts are compared and the sentence says that. An aggregate read cut off on or before the month's last day leaves the crawling counts short, so it now composes nothing and holds the month with the reason. A rights stream at its 500-row cap is not a fault: the record posts with `rights_reads.complete: false`, as before. Who placed a hold is stored (`sn_rights_evidence_hold_by`: rule, worker or owner). A rule's hold clears itself: while the month is inside the sensor's window the daily pass composes it whole, and when every stored unposted record has its replacement it swaps them in with one write, then releases the hold, last, if the hold is still the rule's, and the month waits in a new review window; when it does not, the records stay as they were and the hold stays. Machine Readers says who holds a month (a rule, the ledger worker, or you). A month the old rule held is a rule's hold. The owner's hold and a worker refusal's still need Lift. The watch's note names a waiting month whose record states a swing. Posted records are not rewritten. Tests: `tests/rights-evidence-credited.php`, `tests/rights-evidence.php`, `tests/watches.php`.
- **The AI review job runs claude-code-action 1.0.294 with `--permission-mode default`.** The action was pinned at 1.0.269. From 1.0.273 its sessions start in auto mode, where tool calls no allow rule covers go to a safety review and a `prompt` run may edit workspace files; the flag keeps the earlier mode, so the review job behaves as before. CI only: nothing shipped changes.

