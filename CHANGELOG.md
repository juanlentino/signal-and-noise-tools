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
- **A failed Internet Archive push now retries on its own while the archive is out.** A note's first publish asked Save Page Now once and retried once, 30 minutes later; a longer outage left the `archive_push_failed` watch due for a week with nothing to do but push by hand. The first failure is still retried at 30 minutes. After that, a failure that is not a refusal (a 5xx, a timeout, no answer) is retried once a day, each as its own single cron event, up to eight attempts in all (`SN_ARCHIVE_PUSH_MAX`, `sn_archive_push_next_delay()` in `inc/archive-push.php`). A refusal (401 or 403) is not retried past the first retry, because the keys are wrong and only the owner can fix that. Past the first, an attempt runs only when the failure before it booked it, so running an event twice still asks nothing. An accepted request ends the series and clears the watch. While a retry is booked the watch note ends ", a retry is booked", so a due watch that will heal itself reads as one. Test: `tests/archive-push.php`.

## [2026.12.1] - 2026-12-02 — The résumé says Buenos Aires, and its JSON and vCard give the country as a country

### Changed
- **The seed copies of About, Services and Consulting no longer place the practice in Orlando.** The owner moved back to Buenos Aires and the live pages were corrected on 2026-12-01 (About 391, Sobre mí 3640, Services 395, Servicios 3642, Consulting 3876, Consultoría 3878): the three consulting lines on the hubs read "Remote" and "A distancia", the Consulting line reads "Remote." and "A distancia.", and About says the freelance practice is remote. `inc/seed-content/` now matches (`about-body.html`, `services-hub.html`, `servicios-hub.html`, `services-consulting.html`, `servicios-consultoria.html`), so a rebuild from seed does not bring Orlando back. The seeds are written once by migrations that have already run, so nothing changes on the live site. The Music line ("across Buenos Aires, Orlando, and everywhere in between") is history and stays.
- **The résumé seeds give Buenos Aires, Argentina as the location.** `inc/seed-content/resume-data.json` and `resume-data-es.json` (contact line, and the Spanish PDF location) and the operations default in `inc/resume-operations-setup.php` said Orlando, FL, and the Spanish contact line also drops "| Disponible para reubicarme", as the live CV did; the live résumé and CV were already changed by the owner and through `resume-es-apply`. The four body hashes the tests pin over the seed are recomputed (`tests/resume-one.php`, `tests/resume-variants.php`): the rendered bodies differ in the location line only, and the engine revision stays 7.
- **The résumé's machine-readable files give a country as a country.** A contact line "City, Country" used to be split at the comma into city and region, so `/resume/json-resume.json` said region "Argentina" and the vCard put Argentina in the region field. A second part that names a known country (`SN_JSONRESUME_COUNTRIES` in `inc/resume-jsonresume-parts.php`, Argentina today) is now JSON Resume's `countryCode` ("AR") and the vCard ADR's country field, and the Markdown file still prints "Buenos Aires, Argentina". Any other second part stays a region ("Orlando, FL"). The page and the PDF print the line as written and do not change. Tests: `tests/resume-jsonresume.php`, `tests/resume-formats.php`.

