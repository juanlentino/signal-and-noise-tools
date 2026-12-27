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
- **The MCP read door no longer lists `get-analytics-summary`,** and neither does the public agent card. Call `sn-metrics` with section `analytics_summary` for the same figures. The ability itself stays for the dashboard, the AI Copilot and REST.
- **The stats, colophon, maturity and roadmap pages, the proof panel and the reading path read the theme's design names** for lines, corners, shadows, letter case, small text, label weights and transition times, with today's values as the fallback, so the pages look the same. Frames and marks that show a state keep their own values. Small text there has a floor of 11px for readers whose browser is set to a small text size.

### Fixed
- **The daily self-check counts a section whose error is empty as a section that read** (`inc/scheduled-reads.php`).
- **The refusals line on AI > Agent tools says "1 time" when the busiest rule declined one write,** in the classic page and in the desktop window.
- **"5xx by status code" on Measurement > Analytics gives a code such as 503 without naming who answered,** because that count does not hold it. The codes only Cloudflare returns, 520 to 527, keep their meaning.
- **A save on Settings > General comes back to the section that was open,** in the classic page and in the desktop window.
- **The open sub-tab and section stay marked in the desktop window** after a save or a refresh, for the eye, the keyboard and screen readers, and a link to one section of Settings > General opens it.
- **The message after a save in the desktop window leaves with its screen.** Opening another tab or sub-tab ends it, and it does not come back with the screen.
- **A tab or sub-tab opened in the desktop window starts at the top.** A link to one place on a screen still goes to that place.
- **The test run fetches the WordPress files it needs with two git requests** (`tools/fetch-wp-test-core.sh`), and stops when one of them does not exist.

## [2026.12.21] - 2026-12-26 — Agent edits leave scheduled posts scheduled, and the installed plugin is about 41,000 lines smaller

### Fixed
- **Sentence, link and batched text edits by an agent leave a scheduled post scheduled.** A live sentence replacement, link reshape, unlink or list of edits on a scheduled post whose time has passed, or is less than a minute away, is refused, and the post stays scheduled.
- **The time of the last full purge changes only when Cloudflare confirms the purge,** and the purge is retried when Cloudflare is busy.
- **AI cost figures keep an amount that another request stored while the call ran** (`inc/ai-copilot-spend.php`).
- **The dashboard's 30-day trend covers the site's own days,** so in the evening it starts and ends on the right day.
- **The deploy status keeps the list of GitHub workflow runs after the first poll.**
- **The call log keeps a failed agent call whose error message holds a malformed character.** A refused edit in a batch logs no PHP warning and keeps its full error data.
- **The abilities catalog names each ability's category,** and the weekly-report prompt for agents names tools the read door offers.
- **A single phrase edit or a new excerpt sent by an agent leaves a scheduled post scheduled.** When the post's time has passed, or is less than a minute away, the edit is refused.
- **The purge record and the owner device lists keep both changes when two are made at the same moment.**
- **The Provenance page keeps its commits table current when it stays open for a long time.**
- **An agent's single link, block change or restored revision leaves a scheduled post scheduled.** When the post's time has passed, or is less than a minute away, the call is refused and nothing is written.
- **/music keeps its last good Spotify data when Spotify fails during the daily sync,** and the music screen shows the error.
- **A confirmed note names its block and no waiting transaction.** While a note waits, its transaction and its count belong together, and a note that names only its block takes no transaction from a ledger record that still waits.
- Six desktop screens use their full layout: Settings General and Front end, Agent tools, MCP Clients, Login defense and Measurement Analytics.
- A printed maturity roadmap holds its folded items.
- The classic Cron tab keeps the history button after Run now and shows the result in the row.
- In the confirm box, Enter on Cancel or on the close button cancels.
- The Posts table tells screen readers its sort direction.
- A new Jev credit cycle starts at $0.
- The health scan history stores the number of advisories.

### Changed
- **The seven system pages of the maturity hub share one renderer and one stylesheet.** They read and look the same.
- **`sn-posts` reads one page from the database instead of up to 2,000 posts,** and paging no longer ends there. `sn-scan` and `sn-posts` share one cursor.
- **One function stores the eight analytics and edge rollup tables,** and a statement that fails is logged for each of them.
- The first gate of the agent write door builds each kind of answer in one place, with the same decisions, codes and texts.
- The analytics settings ask the collector Worker once, and the salt window reads the same answer as the version card.
- The page-view rollup asks Analytics Engine with one form of its query; the fallback from site time to UTC days stays.
- Six remote reads take their output schema from the local read. The remote contract stays 38.
- Top pages, Pages losing readers and Custom events use the shared table function, and the Overview reads its six tables in one loop.
- The record of why no feature of the AI plugin is switched off is a decision document (`docs/adr/adr-0003-ai-plugin-features.md`).
- **The plugin's PHP hooks and calls into OpenStation use its current names only.** The scripts still accept the older names. Tables in the desktop windows rely on OpenStation 1.1.16 or later to become cards on a phone.
- The SN Traffic card asks the site for less data on each refresh and shows the same.
- Both Citations screens read their list through one function, and the desktop Redirects screen reads only the report it shows.
- The sitemap takes its dates from the function the structured data uses.
- Share cards are drawn without a PHP function that is deprecated since 8.5.
- The abilities catalog holds the quick reference; the older detailed section is gone.
- **The AI summary in Analytics is kept while its facts stay the same, for up to a month,** so repeat views ask the AI once.
- The refresh recommendation names each cooling post and links it to its editor.
- The live surge line compares readers with readers, and gives no verdict when they were not read.
- The firewall reading takes one request, and its stored log keeps only the fields the screens and checks use.
- **One counter counts words everywhere,** so the figure on most notes moves by a few percent.
- **The analytics reads follow the stored verdict of the finished comparison between the old and the new data,** and a watch comes due if that verdict is lost.
- Share images print their measured size, or 1200 by 630 when it cannot be measured.
- The Now and Uses editors say what clearing the list does, and the plugin's "View details" window shows the header's description and the version of the update on offer.
- The size of the plugin folder is measured with WordPress' own functions.
- The log of agent calls keeps neither a fingerprint of the arguments nor a count of results, and a failed ping to the feed hub goes to the error log.
- The continuous tests name PHP 8.5 as the production version.
- The operations page says that a theme or plugin update replaces the old version whole, and the maturity index names clean updates. The analytics page no longer lists the AI attention sentence of the removed weekly digest.

### Removed
- The plugin's own "Related notes" box (the theme prints that section), the link isolation report that no scan filled, the short analytics narrative that nothing printed with its filter `sn_analytics_narrator`, and the list of pipelines between the corpus abilities and their functions (`inc/ml-pipelines.php`).
- The `--erratum` flag of `wp sn rights-evidence dry-run`: the erratum it composed is on the ledger.
- The plugin's fallback for the `content` ability category, which WordPress registers, and second copies of the BM25, median and path key functions.
- **Two bundled packages that only draw SVG images in a PDF,** about 19,300 lines. The resume PDFs look and read the same (`docs/RESUME-PDF.md`).
- Analytics window code that the shared reports replaced, a second Cited by filter that never printed on a block theme, and the special cases for MailPoet's subscription page.
- The one-time 90-day analytics re-roll script. The figures and the date they are exact from are unchanged.
- **The "Run narration" command and the weekly digest it wrote,** with the abilities `run-narration` and `get-narration`. The analytics digest, the insights scan and the security digest stay.
- **The finished one-time jobs** that created the first pages, changed their texts, wrote tag descriptions, moved settings and repaired stored data. A new empty install starts without those pages.
- The "TF-IDF vs embeddings" comparison, the Cloudways screen, the share image size settings and the "Re-anchor genesis" button. The genesis status and root stay on the Provenance screen.
- In the classic command palette, the entries WordPress lists itself and the five newest notes.
- The abilities `duplicate-body-scan`, `near-duplicate-scan` and `block-migrations-scan` (`sn-scan` gives the same results), the `shape-stability` tool with its ledger, the `concise` option of the excerpt and description tools, three change types of `sn-apply` that no call could use, the older single `gap` of the content queue, and the agent resource `sn://changelog-latest`.
- The clean-up of old deploy files with its rows in Site Health and Tools, and two GitHub workflows with no work left.

