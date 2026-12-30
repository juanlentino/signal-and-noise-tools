# The bilingual storefront (English / Spanish)

Ten pages have Spanish versions, so managers, artists and labels in Latin America can read them in Spanish, and so can each note (**The notes in Spanish**, below). Everything else on the site stays English-only: the provenance hub, workflow, uses and the colophon. A reader who starts in Spanish stays in Spanish, except on a link to a page only in English (**Links on a Spanish page**, below).

| English | Spanish |
|---|---|
| `/` (Page 383, the front page) | `/inicio/` |
| `/about/` | `/sobre-mi/` |
| `/music/` | `/musica/` |
| `/services/` | `/servicios/` |
| `/services/music/` | `/servicios/musica/` |
| `/services/consulting/` | `/servicios/consultoria/` |
| `/resume/` | `/cv/` (since 2026-10-15) |
| `/contact/` | `/contacto/` |
| `/contact/personal/` | `/contacto/personal/` |
| `/notes/` | `/notas/` |

No plugin does this. It is built into the companion plugin (`inc/bilingual*.php`) and the theme (`inc/lang-toggle.php`).

## The model: one meta row

A Spanish page is an ordinary WordPress Page with its own Spanish slug. It has one extra row, `_sn_en_counterpart`, which holds the English Page's id. That row does two things: it marks the page Spanish, and it pairs the page with its English version. Everything below is read from that row.

- English pages carry nothing. Their URLs did not change.
- There is no `/es/` prefix. WordPress serves `/musica/` like any other Page.
- In the block editor, the row is the **Spanish version of** picker in the Signal & Noise sidebar panel. Set it to the English page on a Spanish page, and leave it at **None** on every English page.

## The notes in Spanish

A note's translation is a post of its own type, **Posts › Notes in Spanish** (`sn_note_es`, `inc/note-es*.php`), at `/notas/<slug>/`. The same row, `_sn_en_counterpart`, names its English note. Every one is made by the translation, beside its English note, so the list has no Add button; you edit it there as any post. English is the original and the signed text.

- **The translation** starts in **S&N › Content › Notes in Spanish** and works one note at a time, about every five minutes (`inc/note-es-translate*.php`). The AI plugin's Content Translation writes it, in the tone of a text of the site (`data/note-es-tone.txt`). Two readings follow: one of the Spanish alone, so that it reads as written in Spanish, and one beside the English, for what it says. The monthly AI limit in Settings holds it, and the card says why it waits. From then on scheduling, publishing or changing a note queues it, and the Spanish note publishes, changes its date, leaves the site and goes to the Trash with its English one. One that you scheduled by hand goes back to draft too while its English note is not out.
- **Edited by hand:** a Spanish note that you or an agent changed is never written over. When its English note changes it is marked out of date in the list. To have it translated from the start, move it to the Trash and press **Translate again** there.
- **Published** is what a reader follows: the switch works both ways, a link on a Spanish page to `/notes/<slug>/` leads to the Spanish note, and `/notas/` lists it. A note without a translation is there too, with its English title over its Spanish summary from `data/notes-es.json`, or its English one.
- **Read** is your mark that you have read it (`_sn_es_read`). Until then the Spanish note says `noindex, follow`, in the page and in a header its Markdown copy carries, neither page names the other in hreflang, and it is out of the sitemap, IndexNow and the public visit lists on `/stats/`. Marking it does the rest at once: both pages are cleared at the edge and IndexNow is told.
- **English only:** the signature and the ledger, the archive push, webhooks, the feeds and their hub, related notes, the counts of notes, the health scans and editorial checks, the reply inbox, and the search coverage and indexing watches. They ask for `post` by name. `tests/note-es-guards.php` runs them with a Spanish note, and `tests/note-es-scope.php` lists every file that names the new type.
- **Schema:** an Article in `es-AR` by the same author, whose `translationOfWork` is the English note.
- **Cache:** saving a Spanish note, or marking it as read, clears it, its English note and the lists. Publishing it, taking it off the site, and a change other pages show (its title, address, summary, opening words or reading time) clear every page, as they do for an English note. So the first run, with every note to translate, clears the whole site once per published note, about every five minutes until it ends: start it at a quiet hour. Saving an English note clears its Spanish one too. The date a page sends (`Last-Modified`) moves first, and the two notes send the later of their dates, so a browser that kept a copy gets the new page.
- **Tag names** in Spanish are in `inc/note-es-tags.php`, by slug. A tag that is not there shows its English name.
- **`/notas/`** is a Page paired with `/notes/`, made and published once, on the first admin page after the plugin and a theme that can draw it (`add_theme_support( 'sn-notes-in-spanish' )`) are both installed. Until then `/notas/`, `/es/notes/` and `/es/notas/` lead to `/notes/`.

### Going back to a version without the notes in Spanish

The Spanish notes stay stored, and the English site needs nothing. The addresses under `/notas/` need these steps, one straight after the other, because the older version does not know them:

1. Install the older plugin and theme.
2. Set the Page **Notas** (`/notas/`) to draft. Its address then leads to `/notes/`, and the menu, the switch and the sitemap let go of it.
3. Open **Settings › Permalinks** once. Nothing needs saving: opening it makes the address rules again, and `/notas/<slug>/` answers "not found". Until then it leads to the home page.
4. Clear the cache, so that no stored copy keeps the address of the home page.

When you update again:

1. Open any admin page. The address rules are made again, and the Spanish notes answer.
2. Publish the Page **Notas** again. It stays a draft until you do, because it is published by itself only once.

## Where the Spanish copy goes

The pages are CMS pages, and their text is the Page body. **S&N → Content** has no fields for them: its editors cover Now, Uses, Résumé and Workflow only. So the Spanish copy goes into each Spanish Page in the block editor, the same way the English copy goes into the English page.

- **Body.** Write it in the Spanish Page's editor.
- **SEO title and meta description.** Use the Spanish Page's own **SEO title** and **Meta description** fields in the Signal & Noise panel.
- **Release notes on /music** (the Richter stage-manager line). These are under **Connections › Discography › Release notes**, with an English and a Spanish field per release.

## The fallback rule: an empty Spanish field shows the English one

- **Body.** An empty Spanish Page body renders the English page's body, while the English page is published without a password. Core's own post-content block wraps it, as the template asks, and the wrapper is marked `lang="en"` so a screen reader reads it in English (`sn_lang_content_fallback_arm()`, `sn_lang_content_fallback_body()`, `sn_lang_content_fallback()`).
- **Meta description.** When the Spanish page has no override and no excerpt, the English page's description is used, by the same rule (`sn_seo_resolve_singular_description()`). For `/inicio/`, that is **S&N → Settings → SEO copy → home description**.
- **SEO title.** There is no English fallback here, because a Spanish page always has a Spanish title. Without an override, the tab shows "Música — Juan Lentino". Set an SEO title on `/inicio/`, since "Inicio" alone says little.
- **Release notes.** An empty Spanish note shows the English note, marked `lang="en"`.
- **Availability line.** `/contacto/` shows **S&N → Settings → Availability line in Spanish**. Empty shows the English line, marked `lang="en"`. An empty English line hides both.
- **Discography labels** ("releases", "All", "Credits", "Liner notes" and the like) and the names of the credited roles (`sn_discography_role_label()`) switch to Spanish on `/musica/`. The stored roles stay in English, and so does the filter. The bridge line under the filters ("A selection. Since 2022 alone…") is the owner's copy, not an interface label, so it stays English and is marked `lang="en"`.

## What each Spanish page gets

| Surface | English page | Spanish page |
|---|---|---|
| `<html lang>` | the site language (`en-US`) | `es-AR` (`language_attributes` filter; the copy is Argentine Spanish, voseo) |
| hreflang | `en`, `es`, `x-default` → English | the same three, reciprocal (the broad `es`, so search offers the page to every Spanish reader) |
| `og:locale` | `en_US` (`identity.locale`) | `es_AR` |
| schema `inLanguage` (WebPage) | `en-US` | `es-AR` |
| canonical | its own URL | its own URL |
| template | its own | the English page's (`page_template_hierarchy`): `/musica/` renders through `page-music.html`, `/inicio/` through `front-page.html` |
| slug gates | `is_page( 'music' )` | `sn_lang_is_page( 'music' )` is also true on `/musica/`, so the music schema, the services schema and the ProfilePage type follow |
| EN / ES toggle | a link to the Spanish page | a link to the English page |

The toggle is the `signal-noise/lang-toggle` block in the theme's header. It renders nothing on a page without a **published** counterpart, so other pages never show it. It is a plain link with `hreflang` and `lang`, and its accessible name keeps the visible "ES" or "EN". It uses no cookie and no storage, and it never redirects based on the browser's language (the site keeps zero device storage and shows no consent banner).

**The header and footer follow the page** (theme `inc/lang-chrome.php`, since theme signal-and-noise#538):
- **Header nav on a Spanish page:** Inicio, Sobre mí, Curriculum vitae, Música, Servicios, Notas, Contacto. Each link goes to the published Spanish page where one exists, and to the English page otherwise.
- **Logo:** links to /inicio/.
- **Labels:** the menu, search and theme-toggle labels are in Spanish.
- **Footer meta-nav:** the labels are in Spanish, but the pages they reach (Now, Accessibility, Colophon, Stats, Privacy) stay English. Each link carries `hreflang="en"` and says "(en inglés)" in its name, for a screen reader.
- **Not found:** an address without a page is Spanish when its first part is a published Spanish page (`/servicios/nada/`) or `es` (`sn_lang_path_is_spanish()`). It gets `templates/404-es.html`, the Spanish menu and `lang="es-AR"`. Any other address gets the English page, which has one line in Spanish that leads to `/inicio/`.

**A draft translation is invisible.** Until the Spanish page is published, the English page shows no toggle and no hreflang. The first five Spanish pages were seeded once as drafts with empty bodies (`sn_lang_seed_pages()`, flag `sn_spanish_pages_seeded_v1`, which also records any slug it skipped). `/contacto/` and `/contacto/personal/` come written (`inc/seed-content/contacto*.html`) and are published on the next admin load after the update.

## Links on a Spanish page

`inc/bilingual-links.php` reads the finished Spanish page once, through core's `wp_template_enhancement_output_buffer`, and settles every link inside the site, wherever it was typed: the menu, the body, a button, the footer, the form. A link typed with a post's number (`/?p=12`) or without a leading slash is left as it is. The stored text does not change, and an English page is not read.

- **The page has a Spanish version:** the link goes there, with its query and fragment (`/contact/?topic=Consulting` becomes `/contacto/?topic=Consulting`).
- **The page is only in English:** the link gets `hreflang="en"` and "(en inglés)" for a screen reader (`.sn-en-tag`, hidden by the theme since 2026-12-29: nothing on the screen says it). It is not added when the text says it already, in the link or right after it, or when the link is an icon: an icon says it in its name.
- **Left alone:** the EN | ES switch, other sites, files, mail, and places on the same page. A search (`/?s=`) is left alone too. A link with its own `hreflang` keeps its address, and one marked `en` says so.

So type the English or the Spanish address in a Spanish page: both arrive. Nothing is needed when a page gains a translation.

**Two checks hold this.** `tests/bilingual-links-on-core.php` fails in CI when a link on a Spanish page leads to an English page that has a Spanish one. `php tools/crawl-spanish.php https://juanlentino.com` reads the running site and says the same of every page, with the switch, `lang`, hreflang, canonical, title, description and sitemap of each. Run it after a release or a round of edits.

## The contact form in Spanish

`/contacto/` shows the same form as `/contact/`: one form, one set of fields, topics, spam checks and mail (`inc/bilingual-form.php`). Only the words a visitor reads change, as the page is drawn, so an entry and its mail read the same from both pages. The words are in `inc/bilingual-form-strings.php`, by their English text.

- **When you edit the form,** a new or changed label shows in English on `/contacto/` until its Spanish is added to that file.
- **The topic** is preselected from `?topic=` with the same values.
- **The reply's language** comes from one hidden field, `sn_form_lang`, that the Spanish form carries.
- **A page the form sends a visitor on to** is the Spanish one when there is one.

## Sitemap, cache, analytics, integrity

- **Sitemap.** A published Spanish page is a Page, so core `wp-sitemaps` lists it. The notes have a sitemap of their own there, with the ones you have read.
- **Cache.** There is no APO. HTML is cached by a Cloudflare Cache Rule, and pages are tagged `sn-render`. Saving any Page purges the tag, so the Spanish and English pages purge together. `/inicio/` also gets the `sn-lists` tag (theme `sn_edge_cache_request_lists()`), so a note save refreshes it the way it refreshes the home page. Saving a release note purges the tag too.
- **Analytics.** The cookieless beacon records `location.pathname`. `/musica` is stored as its own path, separate from `/music`, with no change. `/cv` and `/contacto` count as `/resume` and `/contact` do in the North Star and in the direct visits to the contact page. A note in Spanish counts as a note, and `/notas/` as the notes list, in the North Star and in the session funnels. The North Star's sections and the funnels' other steps name English paths, so they do not count the other Spanish pages. Add their paths there if you want them counted.
- **Integrity reports.** The motion check reads stylesheets, so it is unaffected. The rendered contrast check walks every URL in the sitemap, so published Spanish pages are covered automatically.
- **Out of scope:** `llms.txt` (left English by owner decision; the two new service pages are listed there in English), and the Markdown twins (notes only).

## /cv/ and the Spanish PDF come from one file

/resume is generated from the structured résumé editor (S&N → Content → Résumé). /cv/ and `JuanLentino_CV.pdf` are generated from **the stored Spanish text** (option `sn_resume_doc_es`, written with the `signal-noise/resume-es-apply` ability), in the same shape; `inc/seed-content/resume-data-es.json` only seeds a fresh install (owner, 2026-11-12: a Spanish update is never a release). The same page builder and the same PDF template render it, with their fixed headings in Spanish (`inc/resume-lang.php`, `inc/resume-es.php`). There is no Spanish screen in the settings (owner, 2026-10-15).

- **Contact details** (LinkedIn, email, phone, website, and whether the phone is public) always come from the live English résumé, so the file holds none and the phone never reaches the repo.
- **/cv/ is rendered** on the next admin load after the file, the English contact details or the page engine's revision (`SN_RESUME_ENGINE_REV`, the bump that re-renders /resume) change. Its PDF is rendered with it, and again every time the English PDF is generated (action `sn_resume_pdf_generated`). The PDF exists while /cv/ is published without a password; publishing /cv/ builds it on the next admin load.
- **The page's status is never touched:** the owner publishes /cv/.
- **The English wording does not flow into the Spanish file.** When the English résumé changes, write the Spanish text with `resume-es-apply` (dry run first); no release. It is refused, the dry run included, while the /cv/ page holds a Scheduled or hidden block: take the block out in the editor first.
- **You are told when that happens.** The Résumé screen and the `resume_es_stale` Health check list the English lines changed since the translation (`inc/resume-es-stale.php`). The alert also shows an **English version** code. When updating the Spanish file, set its `translated_from` field to that code: the baseline moves only when the file names the live English, so a typo fix or a partial update cannot clear an alert whose lines are still untranslated. The alert then clears on its own after the update ships.

## The services hub

`/services/` is a hub laid out like a record sleeve, Side A and Side B, and each side opens a child Page: `/services/music/` and `/services/consulting/`. `/servicios/` mirrors it with `/servicios/musica/` and `/servicios/consultoria/`. There is no hub code: every page is an ordinary Page, its text is in its own body in the block editor, and **S&N → Content** has no fields for them.

- **Template.** All six use the custom template **Services** (`page-services`). On a child this matters: without it, `/services/music/` would pick up `page-music.html` through its slug.
- **A side.** A Column with the class `sn-side` inside Columns with the class `sn-sides`. It holds an Image, a Paragraph (`sn-side-key`), a Heading (`sn-side-title`), a Paragraph (`sn-side-line`), a numbered List (`sn-tracks`, italic text in an item is the right-hand note, after a hidden comma for screen readers) and a Paragraph with the link (`sn-side-go`). That one link stretches over the whole side. Its hidden text names the page, so "Play side A" is clear to a screen reader.
- **The photos.** The Consulting photos are crops of the desk photo, in the theme at `assets/images/services/`. To change one, replace the Image in the page body.
- **The rows.** "Who it's for" and "How" on Consulting are Groups with the class `sn-door`. The styles for all of this are in the theme's `assets/css/components-06-catalog-vocabulary.css`.
- **The slug.** `/services/music/` has the slug `music`, the same as `/music/`, so core's `is_page( 'music' )` is true on it. Use `sn_lang_is_page( 'music' )`, which means the top-level page, for any gate on the discography page.
- **The topic.** The Consulting button links to `/contact/?topic=Consulting`, which leads to `/contacto/?topic=Consulting` on the Spanish page. The form's `intent` field preselects from `?topic=`, and the value must match a choice's value exactly.
- **Structured data.** `sn_schema_professional_service()` lists the offerings once, on the hubs. The `sn_schema_service_offerings` filter changes the list.

**Adding a third side:**

1. Create the Page as a child of `/services/`, with the **Services** template. Create its Spanish page as a child of `/servicios/` and set **Spanish version of** to the English page.
2. In the block editor on `/services/` and `/servicios/`, add a Column to `sn-sides` by duplicating a side, and change its text and link. Three sides need the divider and dek checked: the dek says "two ways", and the playhead sits at the middle.
3. Add the page to Key pages in the theme's `inc/llms-txt.php`, to `sn_indexing_core_pages()`, and to the offerings in `sn_schema_professional_service()`.
4. If the slug matches a top-level page, check every `is_page()` gate on that page, as with `music`.

## Adding another page to the bilingual set

1. Create a Page with its Spanish slug (for example `/colofon/`), write the copy, and set **Spanish version of** to the English page. Publish it.
2. That is all the code needs: the toggle, hreflang, `lang`, `og:locale`, the template, the fallback and every link to the page all follow from the row.
3. If the English page is gated by slug somewhere (an `is_page( 'colophon' )` check), change it to `sn_lang_is_page( 'colophon' )` so the gate also opens on the Spanish page.
4. If the page should appear in the one-time seed for fresh installs, add it to `sn_lang_seed_map()`. A slug is seeded once per site, on the first admin load after it is added.

Tests: `tests/bilingual*.php`, `tests/note-es*.php` and `tests/discography-notes.php` (plugin), `tests/lang-toggle.php`, `tests/lang-chrome.php` and `tests/spanish-pages.php` (theme).
