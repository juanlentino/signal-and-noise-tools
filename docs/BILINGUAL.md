# The bilingual storefront (English / Spanish)

Ten pages have Spanish versions written by the owner, so managers, artists and labels in Latin America can read them in Spanish. Each note can have one too (**The notes in Spanish**, below), and so can the rest of the public pages (**The other pages in Spanish**, below). A reader who starts in Spanish stays in Spanish, except on a link to a page only in English (**Links on a Spanish page**, below).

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

- **The translation** starts in **S&N › Content › Notes in Spanish** and works one note at a time, about every five minutes (`inc/note-es-translate*.php`). The AI plugin's Content Translation writes it, in the tone of a text of the site (`data/note-es-tone.txt`). Two readings follow: one of the Spanish alone, so that it reads as written in Spanish, and one beside the English, for what it says. The search title and the description are marked in the request, and all three are told their lengths: at most 65 characters, and 130 to 155. A longer one is stored as it came, and Content Health lists a search title over 65. The monthly AI limit in Settings holds it, and the card says why it waits. From then on scheduling, publishing or changing a note queues it, and the Spanish note publishes, changes its date, leaves the site and goes to the Trash with its English one. One that you scheduled by hand goes back to draft too while its English note is not out.
- **Edited by hand:** a Spanish note that you or an agent changed is never translated over. When its English note changes, the queue checks only the texts that changed: one that still says the same stays, one that does not is brought up to date, a new one is translated, and the rest is not touched. When one left the English, the check reads the Spanish one in its place beside it, both as plain words: if it says the same it leaves too, and if not, nothing is written and the reason names it (`sn_note_es_gone()`). When that English is hidden now, nothing is sent: the Spanish one leaves if it shares more figures and starts of words with it than any other block does, and if not, nothing is written. The Spanish of the last 50 that left is kept with the note, and is used again when the same English comes back. Where paragraphs came or went beside a changed one, the changed one is the one that has at least half of its letters in common with the earlier English, if only one has (`sn_note_es_reworded()`). Inside a list, a table, a section or a drawing each text is followed from the place it had (`sn_note_es_inside()`): one that moved takes its Spanish along, unless the person had put hers in that order already, and when that is not certain it is asked about. One that still says the same keeps the links and the emphasis a person gave it. When only a link or another mark of a text changed, nothing is asked: the new one takes the place of the old one in the Spanish (`sn_note_es_retag()`), and so it does in a text whose words changed too. With a link of the person's own there, with two that changed, with one that came or went, or with one that went to other words, that is not certain, so the text stays and is listed. When a correction leaves out a link or an emphasis that only the Spanish had, it is written and listed. When no correction can be used, the text is translated again and listed, unless the Spanish has a link or an emphasis of its own there: then it stays as it is and is listed. A new drawing, picture or heading level of the English is followed too; a block that was set another way in the Spanish is not touched. The check also reads what a changed text of the body said before, as plain words, from the WordPress revisions of the English note when they have it and it is not hidden now: it goes to the same provider again. It goes on counting as edited by hand. A **Key term** may be in the Spanish note only; anything else there needs its English one. When it is not clear which text is which, nothing is written and the reason is in the list: give the Spanish the same paragraphs in the same order and save it, or only save it when it has them already. That is so when a paragraph was split or two were joined, which shows when two in three of the pairs of neighboring words of one text, or a whole sentence of six words or more, went to another (`sn_note_es_has_moved()`), and when a text left and another one came that may be the same one reworded. Two texts of eight words or more with no four neighboring words in common are not (`sn_note_es_is_apart()`), and a paragraph that begins as the corrections of the site do, with "Correction," and the date, is always a new one, also when the last paragraph went in the same edit. The reason names a block that only the Spanish has. Until it is saved no button takes it. From then on its order holds, for its own Key terms too; one of them beside a term that changed is listed and not written. One that is open in the editor waits until it is closed, and one that a person set to draft, to private or behind a password is not sent to the provider: no button takes it, and it is checked by itself once it is published without one. A title, summary or search text that may no longer match is not written: the list of notes, the card, the form of a page and the **Translation** box of its editor say that there is something to look at. The card links to the Spanish editor of each, and so does a line under Failed when its reason asks for something in the Spanish one. A text to look at stays there while the English changes elsewhere, and one of the body costs no new request. It leaves once you save the Spanish one, or when that text is gone, is rewritten or is checked again. To have it translated from the start, move it to the Trash and press **Translate again** there.
- **Published** is what a reader follows: the switch works both ways, a link on a Spanish page to `/notes/<slug>/` leads to the Spanish note, and `/notas/` lists it. A note without a translation is there too, with its English title over its Spanish summary from `data/notes-es.json`, or its English one.
- **What is saved** is read once more (`sn_note_es_brings()`), with the reader that agent writes go through: a shortcode, a block, a script, an event handler or an address that embeds is saved only if the English or the Spanish it was made from has it, the same apart from the words that a reader sees or hears.
- **Search engines** may list a Spanish note as soon as it is published: it is in the sitemap, both pages name each other in hreflang, and IndexNow is told. While its English note is unlisted, off the site or behind a password it says `noindex, follow`, in the page and in a header its Markdown copy carries, and it is out of all of those and of the public visit lists on `/stats/` (`sn_note_es_is_unread()`). A translated page follows the same rule, and the indexing watch and the list of pages to request count its days from when it opened, if that is later than its date (`sn_note_es_open_since()`). They call them days open to search engines. A change of `_sn_noindex` on the English one clears both from the cache. `signal-noise/spanish-notes-status` says under `to_look_at` what a check left in one for a person to look at.
- **English only:** the signature and the ledger, the archive push, webhooks, the English feeds and their hub, related notes, the counts of notes, the health scans (except the length of the search title, which Content Health reads on a Spanish note as on a page) and editorial checks, the reply inbox, and the search coverage and indexing watches. They ask for `post` by name. `tests/note-es-guards.php` runs them with a Spanish note, and `tests/note-es-scope.php` lists every file that names the new type.
- **Schema:** an Article in `es-AR` by the same author, whose `translationOfWork` is the English note.
- **Cache:** saving a Spanish note clears it, its English note and the lists. Publishing it, taking it off the site, and a change other pages show (its title, address, summary, opening words or reading time) clear every page, as they do for an English note. So the first run, with every note to translate, clears the whole site once per published note, about every five minutes until it ends: start it at a quiet hour. Saving an English note clears its Spanish one too. The date a page sends (`Last-Modified`) moves first, and the two notes send the later of their dates, so a browser that kept a copy gets the new page.
- **Tag names** in Spanish are in `inc/note-es-tags.php`, by slug. A tag that is not there shows its English name. A name changed there changes everywhere the tag shows, because none is stored.
- **"Provenance" in Spanish is "Firma de Origen",** with the initials FdO, or "la firma" for short. A text about it says "la Firma de Origen (FdO)" the first time; one that names it once or twice gives no initials. The general idea is said plainly: "de dónde viene", "quién la hizo". "Procedencia" stays where a law, a standard or another trade uses it as its own word. It is never "firma digital". The model is told this in `inc/note-es-translate-voice.php`, which acts on new translations and changes no text that is already there.
- **The address** comes from the Spanish title when the note is made (`inc/note-es-mend.php`). A decimal comma becomes a dash, so "3,3 por ciento" is `3-3-por-ciento`. You can change it in the editor as on any post: the old one leads to the new one.
- **A new address or title for a note or page that is already there** is a row of `inc/note-es-rename-table.php`: the address it has, the one it gets, and its title as it reads now and as it will read. For a page, change its row in `sn_lang_pages()` too. Each row is done once, on the first admin page after the update; a run that stops halfway is finished by the next admin page (`inc/note-es-mend.php`, `inc/note-es-rename.php`). A row counts as done also when nothing is at its old address: a note or page that gets that address later keeps it, and its title. A row that a later version adds or changes is done then.
  - The old address leads to the new one with a 301. Links to the English address need nothing: they are turned into the Spanish one when a page is shown.
  - A title or an address that you changed stays. So do the search title, the card title and the summary, unless the row names them.
  - An address in use is never taken. The reason is shown under **Failed** in **S&N › Content › Notes in Spanish**, with a link to the editor, and beside the note or page in `signal-noise/spanish-notes-status`. It is kept in `sn_spanish_pages_seeded_v1`, under `skipped`. The row is not tried again: change the address in the editor, and the reason goes.
  - A text that the engine wrote still counts as the engine's, so its English note goes on updating it.
- **`/notas/`** is a Page paired with `/notes/`, made and published once, on the first admin page after the plugin and a theme that can draw it (`add_theme_support( 'sn-notes-in-spanish' )`) are both installed. Until then `/notas/`, `/es/notes/` and `/es/notas/` lead to `/notes/`.
- **The feed** of the notes in Spanish is `/notas/feed/`: the published ones, newest first, each with its title, its summary and its link (`inc/bilingual-feed.php`).

### Going back to a version without the notes in Spanish

These steps are for a plugin older than 2026.12.29. The Spanish notes stay stored, and the English site needs nothing. Before you start, put the other pages in Spanish to draft, as the next section says. The addresses under `/notas/` need these steps, one straight after the other, because the older version does not know them:

1. Install the older plugin and theme.
2. Set the Page **Notas** (`/notas/`) to draft. Its address then leads to `/notes/`, and the menu, the switch and the sitemap let go of it.
3. Open **Settings › Permalinks** once. Nothing needs saving: opening it makes the address rules again, and `/notas/<slug>/` answers "not found". Until then it leads to the home page.
4. Clear the cache, so that no stored copy keeps the address of the home page.

When you update again:

1. Open any admin page. The address rules are made again, and the Spanish notes answer.
2. Publish the Page **Notas** again. It stays a draft until you do, because it is published by itself only once.
3. Publish the other pages that you put to draft. They stay drafts until you do, too.
4. Press **Translate again** on any page or note whose English one you changed meanwhile, and on the notes first translated meanwhile.

## The other pages in Spanish

`inc/bilingual-pages.php` is the list: each English address with its Spanish one, its title and who makes it. The Spanish side is an ordinary Page with the same row, `_sn_en_counterpart`. Nothing is made until the installed theme can show these pages (`add_theme_support( 'sn-pages-in-spanish' )`), so the plugin and the theme can be updated in either order.

`sn_lang_page_kind()` says what a page is, from either side of the pair:

- **translated:** its words are in its body, such as `/accessibility/` or `/now/`. The queue of the notes translates it, with the same Start button, two readings, monthly limit and rules: a change of the English page translates it again, and one you edited follows text by text, as a note does. Search engines may list it from the day it is published, by the rule of the notes. Now, Uses and Workflow follow a save of their form in **S&N › Content**.
- **coded:** code prints its words, such as `/stats/`, `/colophon/`, `/verify/` and `/maturity/`. It is published once, on the first admin page after both updates. One whose English page was not public then is not made by itself later: ask for it through `signal-noise/spanish-notes` once it is.
- **written:** you wrote it. Nothing changes it.

The research pages are of the first kind. `/provenance/` is `/firma-de-origen/`, titled "Firma de Origen", and the three essays and the objections are below it. An essay keeps its English title and the last part of its address; the objections are `/firma-de-origen/objeciones/`. Neither the hub nor the objections is a pillar: a pillar is listed among the essays.

A row added to `sn_lang_pages()` after the first run does not enter the queue by itself. **Translate** in S&N › Content › Notes in Spanish takes it once the queue has nothing left, and so does a save of its English page. The five research pages enter it this way.

What to know:

- **Where to look.** S&N › Content › Notes in Spanish lists these pages with their state. **Open the list of translated pages** leads to core's list of Pages with only those, where each row has **Translate again**. An agent on this computer has the same in `signal-noise/spanish-notes-status` and `signal-noise/spanish-notes`.
- **An address in use is never taken.** When a page, a note, a media file or a redirect holds the address, or the English page has a Spanish one already, nothing is made and the reason is shown. After you free it, ask for the page again through `signal-noise/spanish-notes`. For a translated one, **Translate** in S&N › Content › Notes in Spanish does it too, once the queue has nothing left.
- **A page under another one** goes below the Spanish page of its English parent, at whatever address that one has. It keeps its place in the queue until that page is there, and its row says so. When the page above failed, **Translate** takes both again. When it is one that you write, such as `/sobre-mi/`, the page below is translated once you have made it.
- **Only what the English page shows is translated.** A hidden block, a Scheduled block that is not open and a Workflow row without **Show on page** stay out. When you hide something that was translated, the Spanish page goes to draft in the same moment and comes back with the next translation. It does so too when you hide anything new while a translated text has other words than when it was translated, because the hidden text may be that one. Publish it yourself if you want it out before that.
- **Webhooks** announce the English page and one that you wrote in Spanish, not a translated or a coded one.
- **It follows its English page.** One that goes to draft, to the Trash or gets a password takes its Spanish one off the site, and one marked `noindex` marks it too. Neither of the two then names the other in hreflang.
- **A script, a style, an event handler and the page inside a frame** go to the Spanish side as they are. Core's tag processor says where each one ends (`inc/note-es-translate-pieces.php`). Where it is not certain that a browser ends an element at the same place, nothing is sent and the reason names the element (`inc/note-es-translate-sure.php`). Examples are a script that is left open, a block inside a tag, markup in the name, the style or the script of a drawing, and a script with markup in it after a drawing that holds HTML, such as one exported from Mermaid or draw.io. Before the drawing, that script is fine.
- **Code and sample text** stay in English, marked `lang="en"`, in a Code block and in the `<pre>`, `<code>`, `<kbd>` and `<samp>` of a Custom HTML block. The titles of the papers do too. So do the papers themselves. A pillar page that presents one can have a Spanish version, which links to the same English document. Code inside a sentence goes to the translation with its sentence and has no mark: the model is told to leave it as it is, so look at it on the page.
- **A block the translation cannot read,** such as Preformatted, stops that page, and its row names the block. With a Code block in its place the text stays as it is and the rest is translated.
- **The tags** have their pages at `/notas/etiquetas/` and `/notas/etiqueta/<slug>/` (`inc/bilingual-routes.php`). A tag's page is offered to search engines when enough of its notes are published in Spanish and may be listed (`sn_lang_tag_is_ready()`), as the English one is.
- **Under `/notas/`** an address belongs to the note that has it, then to a tag, then to a Page. A new note cannot take `empeza-aca`, `etiquetas`, `etiqueta` or `feed`.
- **Sentences kept in a setting,** such as a line of the roadmap or the description of a tag, come from the files in `languages/es/`. One that the files do not have is translated by the same queue and kept in `sn_text_es_store` (`inc/text-es-store.php`). Until then it shows in English, marked `lang="en"`.
- **`/verificar/` is drawn by the plugin,** as `/verify/` is. Once published it stays that page, out of search, with any theme.
- **Before you go back to 2026.12.29,** which has the notes in Spanish and not these pages, put to draft the coded pages and `/notas/empeza-aca/`. Install it and clear the cache. `/notas/` and the notes stay on the site, but a version that has the Read mark says `noindex` on each note without one. When you update again, publish those pages, and press **Translate again** on any whose English one you changed meanwhile.
- **Before you go back to an older one than that,** put the same pages to draft. Then follow [the steps for `/notas/`](#going-back-to-a-version-without-the-notes-in-spanish).
- **Tests:** `tests/page-es*.php` and `tests/text-es-store.php`.

## Where the Spanish copy goes

The ten written pages are CMS pages, and their text is the Page body. **S&N → Content** has no fields for them: its editors cover Now, Uses, Résumé and Workflow only. So the Spanish copy goes into each Spanish Page in the block editor, the same way the English copy goes into the English page.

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
- **Footer meta-nav:** the labels are in Spanish, and each link (Now, Accessibility, Colophon, Stats, Privacy) goes to the published Spanish page where one exists. One that goes to an English page carries `hreflang="en"` and says "(en inglés)" in its name, for a screen reader.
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

- **Sitemap.** A published Spanish page is a Page, so core `wp-sitemaps` lists it. The notes have a sitemap of their own there, with every published one whose English note is listed, and so do the tags' pages in Spanish that are ready. A translated page is listed as soon as it is published, while its English one is listed.
- **Cache.** There is no APO. HTML is cached by a Cloudflare Cache Rule, and pages are tagged `sn-render`. Saving any Page purges the tag, so the Spanish and English pages purge together. `/inicio/` also gets the `sn-lists` tag (theme `sn_edge_cache_request_lists()`), so a note save refreshes it the way it refreshes the home page. Saving a release note purges the tag too.
- **Analytics.** The cookieless beacon records `location.pathname`. `/musica` is stored as its own path, separate from `/music`, with no change. `/cv` and `/contacto` count as `/resume` and `/contact` do in the North Star and in the direct visits to the contact page. A note in Spanish counts as a note, and `/notas/` as the notes list, in the North Star and in the session funnels. `/firma-de-origen/` and the pages below it count with `/provenance/` in the North Star. Its other sections and the funnels' other steps name English paths, so they do not count the other Spanish pages. Add their paths there if you want them counted.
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

To have it translated, add its row to `sn_lang_pages()`: the rest follows. To write it yourself:

1. Create a Page with its Spanish slug (for example `/prensa/`), write the copy, and set **Spanish version of** to the English page. Publish it.
2. That is all the code needs: the toggle, hreflang, `lang`, `og:locale`, the template, the fallback and every link to the page all follow from the row.
3. If the English page is gated by slug somewhere (an `is_page( 'press' )` check), change it to `sn_lang_is_page( 'press' )` so the gate also opens on the Spanish page.
4. If the page should appear in the one-time seed for fresh installs, add it to `sn_lang_seed_map()`. A slug is seeded once per site, on the first admin load after it is added.

Tests: `tests/bilingual*.php`, `tests/note-es*.php` and `tests/discography-notes.php` (plugin), `tests/lang-toggle.php`, `tests/lang-chrome.php` and `tests/spanish-pages.php` (theme).

## Sentences that code prints

The stats page, the colophon, the maturity pages, the roadmap, the verify page and a few short pieces are printed by code, so their Spanish is not in a page's body. It is in `languages/es/`, one file per page: `<page>.l10n.php`, core's own format, English => Spanish. There is no `.po` or `.mo`.

- **When it applies.** `inc/spanish-text.php` loads the files while a public Spanish page is drawn and unloads them at its end. The site's language does not change, and wp-admin, REST, feeds, mail and the English pages never see them. Figures take the Spanish form (13.000) and dates the Spanish order (18 dic 2026) in the same stretch.
- **A sentence in code** needs only `__()`, `_n()` or one of their escaping forms, with the domain `signal-and-noise-tools`, and its line in the page's file. Write a whole sentence with `%s` in it, never pieces: Spanish puts them in another order.
- **A sentence in a setting** (a roadmap line, the description of a tag that has notes, the label of the DOI line once its page is in Spanish) is printed with `sn_es_html()`: the files first, then the stored translation, then the English, marked `lang="en"`. Add it to the filter `sn_text_es_sources` as `array( 'en' => ..., 'where' => ... )` so it is listed as one to translate.
- **What is stored, cached, mailed or used as a key** is made in English: wrap it in `sn_lang_in_english( $callback )`.
- **A script** gets its sentences as data in the page. A row of Being read now names its page's language when that is Spanish, so `assets/live-now.js` marks a title in the other language, on `/stats/` and on `/estadisticas/`, as Most read does. `/verificar/` prints `languages/es/verify-script.l10n.php` as JSON, and `assets/js/prov-verify-core.js` looks each one up with `t()`. States, levels and sources keep their English words in `data-` attributes, which the stylesheet reads.
- **The verify page** answers at `/verify/`, and at `/verificar/` once that Page is published: `sn_lang_route()` says so, with any theme. Both are `noindex`, and each names its own address as canonical.

**Changing a sentence:** change the English in the code and the same line in the file, both sides. `tests/spanish-files.php` fails when a file holds a sentence the code no longer says, when a figure or a tag is missing, when one English sentence has two Spanish ones, and when a term is not said with its one word (`TERMS` in that test). `tests/spanish-marker.php` draws every page with a mark around each sentence and fails on one that nobody looked up, that has no Spanish, or that reaches something stored or sent, and on a line of the files that no page drew: add the page or the state that says it. The words themselves are the ones in the notes: note is *nota*, ledger is *libro de registros*, anchor is *ancla*, verdict is *veredicto*, vendor is *proveedor*. Voseo, no lunfardo, no long dashes.

Tests: `tests/spanish-*.php`, `tests/public-stats-spanish.php`, `tests/provenance-verify-spanish.php` and `tests/prov-verify-words.php`.
