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
- **A ripe watch says who acts on it, and an agent can leave a finding under it.** `signal-noise/watches` now gives every watch a `remedy`: `code` (a change in this repository), `diagnose` (an agent investigates and writes a finding; the owner or a fixed rule decides) or `owner` (account security, never automated). The map is `SNT_WATCH_REMEDIES` in `inc/watch-remedies.php` (new), and a watch registered without one fails `tests/watch-remedies.php`. A ripe row also carries `key`, a stable key for its current state: day and hour counters in the note ("25 days since publish") do not change it, and `index_gap` keys on the pages that are out. New write-door ability `signal-noise/watch-finding-set` (`inc/abilities-watch-finding.php`) stores plain text (at most 2000 characters) and one recommended action (at most 300) against a ripe watch's id and key; it is refused when the watch is not ripe or the key is no longer current, and it changes no watch, clears none and lifts no hold. The finding rides its ripe row as `finding`, and the morning brief prints it under the watch as "AI finding, <date>" then "Recommended". A finding written for a state that has since changed is not shown. Stored in one option, `sn_watch_findings`, not autoloaded. The write door goes from 19 tools to 20; the remote door is unchanged. No admin screen changes. Tests: `tests/watch-remedies.php` and `tests/watch-finding-set.php` (new), `tests/abilities-watches.php`, `tests/morning-brief.php`, `tests/search-console-index-watch.php`.

## [2026.12.1] - 2026-12-02 — The résumé says Buenos Aires, and its JSON and vCard give the country as a country

### Changed
- **The seed copies of About, Services and Consulting no longer place the practice in Orlando.** The owner moved back to Buenos Aires and the live pages were corrected on 2026-12-01 (About 391, Sobre mí 3640, Services 395, Servicios 3642, Consulting 3876, Consultoría 3878): the three consulting lines on the hubs read "Remote" and "A distancia", the Consulting line reads "Remote." and "A distancia.", and About says the freelance practice is remote. `inc/seed-content/` now matches (`about-body.html`, `services-hub.html`, `servicios-hub.html`, `services-consulting.html`, `servicios-consultoria.html`), so a rebuild from seed does not bring Orlando back. The seeds are written once by migrations that have already run, so nothing changes on the live site. The Music line ("across Buenos Aires, Orlando, and everywhere in between") is history and stays.
- **The résumé seeds give Buenos Aires, Argentina as the location.** `inc/seed-content/resume-data.json` and `resume-data-es.json` (contact line, and the Spanish PDF location) and the operations default in `inc/resume-operations-setup.php` said Orlando, FL, and the Spanish contact line also drops "| Disponible para reubicarme", as the live CV did; the live résumé and CV were already changed by the owner and through `resume-es-apply`. The four body hashes the tests pin over the seed are recomputed (`tests/resume-one.php`, `tests/resume-variants.php`): the rendered bodies differ in the location line only, and the engine revision stays 7.
- **The résumé's machine-readable files give a country as a country.** A contact line "City, Country" used to be split at the comma into city and region, so `/resume/json-resume.json` said region "Argentina" and the vCard put Argentina in the region field. A second part that names a known country (`SN_JSONRESUME_COUNTRIES` in `inc/resume-jsonresume-parts.php`, Argentina today) is now JSON Resume's `countryCode` ("AR") and the vCard ADR's country field, and the Markdown file still prints "Buenos Aires, Argentina". Any other second part stays a region ("Orlando, FL"). The page and the PDF print the line as written and do not change. Tests: `tests/resume-jsonresume.php`, `tests/resume-formats.php`.

