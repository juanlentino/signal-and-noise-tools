# Changelog

All notable changes to Signal & Noise Tools are documented here.

This file holds two things only: **`## [Unreleased]`**, the working log that
accumulates across pull requests, and the **current release**. Everything older
lives in [docs/changelog/](docs/changelog/).

A pull request does not bump `Version` and does not tag — it closes an issue and
adds a bullet below. A release is a separate, deliberate act:
`tools/cut-release.sh`.

## [Unreleased]

## [2026.12.16] - 2026-12-22 — The sign-in address, share cards and author requests each follow one rule

### Changed
- **The `security` job and its helper files are removed from the workflows.** Every other check runs as before. CI only: nothing that ships changes.
- **The release archive leaves out the pre-commit configuration** (`.gitattributes`). Test: `tests/export-ignore.php`.
- **The CI comments and lane names call PHP 8.6 a stable release.** The 8.6 lane reads "newest stable, non-blocking" and the 8.5 lane "readiness". What each lane runs is unchanged.
- **The agent card states its own version, `1.0.0`, and the JSON Resume files have no `meta.version`.** The card's `version` names the interface the card describes, and is raised when that interface changes (`inc/agent-a2a.php`). In the two JSON Resume documents `$schema` already names the format's version, and `meta` keeps the canonical address, the last change and the authorship proof (`inc/resume-jsonresume.php`). Tests: `tests/agent-a2a.php`, `tests/resume-jsonresume.php`.
- **The focus keyword and the two Jev readings on a note are in REST's edit context.** The block editor and the Site Editor's page list ask for that context, and core answers a save in it (`inc/post-settings.php`, `inc/jev-tells.php`, `inc/jev-collision.php`). Test: `tests/rest-meta-contexts-on-core.php` (new), which lists every key each context answers.
- **A signed-out page request that names an author gets the site's 404 page.** One rule on WordPress's `request` filter answers the `author` and `author_name` parameters on any page, the author archive with its pages and feeds, and a form body. Signed-in requests are unchanged, and `sn_security_block_author_enum` switches the rule off (`inc/security-headers.php`). The 404 log leaves out requests with either parameter, and author archives (`inc/redirects-handler.php`, `inc/redirects-404-log.php`). Tests: `tests/author-query-on-core.php` (new), `tests/security-headers.php`, `tests/redirects-handler.php`, `tests/redirects-404-log.php`.
- **The public username check, its watch and its Site Health row say what they compare, in fewer words** (`inc/security-public-username.php`, `inc/watches.php`).
- **The custom login address module decides by the script a request runs as well as by its address.** The form has one address, the custom one at the site root. The module's URL filter changes core's own sign-in address and leaves every other URL as it is, another site's included. The audit log counts visitors only, not the site's own daily check.
- **A share card exists only while its post is published without a password.** The page's `og:image`, the generator and the save sync ask one test, `sn_og_card_allowed_for_post()`, and the last two ask it about the stored post (`inc/og-card-generator-resolve-parts.php`). A scheduled note gets its card at the moment it goes live. The generator asks again when a card is drawn, and the five-minute tick checks the card folder against the stored posts (`inc/og-card-generator-hooks-parts.php`). Tests: `tests/og-card-published-only.php`, `tests/og-card-folder-check.php` and `tests/og-card-callers-on-core.php` (new).
- **Removing a card clears its address at the edge, with every query string.** `sn_cf_purge_prefix()` sends one purge by prefix (`inc/cloudflare-purge-api-parts.php`), and the sender purges the zone when Cloudflare refuses the prefix, at once or on a retry (`inc/cloudflare-purge-send.php`).
- **Setting a card title on a post that may not have a card says why no card was made.** The title is saved, and `update-post-surfaces`, `ai-generate-og-card-title` and `sn-apply` return the reason in `message`. Asking to regenerate the card of such a post is refused with the same sentence, in the admin bar and in a dry run of `sn-apply` too.

