# Content pages: from the Content tab to a real Page

Four public pages are written in the plugin, not in the block editor: `/now`,
`/about/uses`, `/resume` and `/workflow`. All four follow one pipeline:

```
Content tab form  ->  plugin option  ->  generator  ->  Page post_content  ->  theme template
```

1. **Form.** Each page has a classic form (`inc/admin-forms/*-page.php`) and a
   native twin (`apps/sn-dashboard/parts/leaves/content-*.php`). Both post the
   same field names to the same `sn_<page>_save` action; a leaf test pins that.
2. **Option.** The handler (`inc/admin-post-actions/`) normalizes the post and
   stores it in an autoload=no option. The option is the source of truth.
3. **Generator.** A pure function turns the option into the Page body.
4. **Page.** The body is written to a real WordPress Page's `post_content`
   (created on the first save that has content). The write passes
   `snt_generated_page_guard()` (`inc/generated-page-contract.php`), which
   refuses a body that lost its structural markers.
5. **Theme.** The theme renders the Page through its own template and CSS.

The edge cache for the page is purged after a save that changed it.

On Now, Uses and Workflow, one line under the intro says where the Spanish
Page stands, with a link to it once it is published
(`inc/abilities-content-forms-line.php`, both twins).

| Page | Option | Generator / upsert | Page | Template |
|---|---|---|---|---|
| /now | `sn_now_page` | `inc/page-sync-engine.php` | top-level `now` | `page-now` |
| /about/uses | `sn_uses_page` | `inc/page-sync-engine.php` | child of About, `uses` | `page-uses` |
| /resume | `sn_resume_doc` (drafts: `sn_resume_draft`) | `inc/resume-sync-engine.php` | top-level `resume` | `page-resume` |
| /workflow | `sn_workflow_page` | `inc/workflow-page-render.php` | top-level `workflow` | `page-workflow` |

/now, /uses and /workflow are one `wp:html` block around a wrapper div.
/resume is real block markup (a `wp:html` /resume loses its core block styles;
the contract refuses it).

## The forms from an agent

Two abilities on the local doors reach Now, Uses and Workflow
(`inc/abilities-content-forms*.php`):

- **`signal-noise/content-form-status`** (read) gives each form's parts, its
  fingerprint, its Page and the line about its Spanish Page. For Workflow it
  adds `hidden_rows`, how many map and proof rows are off the page.
- **`signal-noise/content-form-apply`** (write) takes `form`, `fingerprint` and
  `changes`, the parts to replace in the shape the read gives. It is a dry run
  unless `dry_run` is false. A write goes through the form's own save handler,
  so the generator, the schedule check and the purge are the same, and the
  answer is read back from the option and the Page.

In both answers `page.matches_form` says whether the Page holds, byte for byte,
what the form writes. It is false after an edit made on the Page itself, which
the next save replaces, and when kses filtered the markup (Known limits).

A list is replaced whole. An old fingerprint answers 409. A text the form would
not keep as it was sent, a shortcode, an emptied form, and a Page that holds a
scheduled or hidden block are refused, in the dry run too.

The Page itself is not the place to change these texts: `sn-apply` refuses a
change to a field that the next save writes again (`generated_page`, 409), and
`ai-link-apply` refuses a link there. On
/now and /about/uses that is the body. On /workflow it is the body, the title,
the excerpt and the search description. The other search fields can be set.

## The Workflow group

Content > Workflow edits `/workflow`. Data layer: `inc/workflow-page.php`.

- **Page:** Title (the Page title), Dek (the Page excerpt, which becomes the
  meta description).
- **Sample:** Label, Title, Intro, Outcome (optional), Body, in that order on the page and in the form. The result leads and the long Body follows as its evidence; an empty Outcome renders nothing and Body follows Intro. The Body is
  stored verbatim (only NUL bytes are removed) and shown in a focusable
  `<pre><code>` region. On output it is escaped with `esc_html`, and `[` `]`
  are encoded as `&#91;` `&#93;` because WordPress runs shortcodes over
  `post_content`. Every other field gets the same escaping.
- **Map heading** (text, in the card beside Title and Dek) and **Map** (one card per step): Title, Line, Show on page. The heading renders only over at least one shown row.
- **Rules heading** (text, beside the Map heading) and **Rules** (one card per rule): Rule, Explanation. Rendered as an ordered list; the heading renders only over at least one rule.
- **Proof heading** (text, beside the other headings) and **Proof** (Resume's repeater): Title, Link, Line, Show on page. Rendered after the rules as a list of links. A row is public only when ticked, titled, and linked to a path on this site (`/maturity/`) or an https URL.

Row order is display order. A section with no content renders nothing,
heading included. A save with nothing public creates no Page; until then
`/workflow` is a 404.

## The "Show on page" rule (fail closed)

Some map rows name work that must never be public. So a map row reaches the
page only when "Show on page" is checked, and the box is unchecked by
default, including on a newly added row. A missing or malformed flag counts
as hidden.

The filter sits at one point: `sn_workflow_public_data()`. Every public
surface (the Page, core REST `/wp/v2/pages`, the theme's `.json` twin, the
index, llms.txt, provenance signing) reads the generated Page, and the
generator reads only `sn_workflow_public_data()`. A hidden row leaves no
trace: no comment, hidden element, data attribute or CSS-hidden node. Hidden
rows stay in the option, and their text is visible only in the admin forms.
The two abilities above ask the same function which rows are on the page. They
say how many are not, and a write puts those back as they were, in their
places. A proof row that is ticked but has no title or no link that may go
public counts as hidden there too.

If a save leaves nothing public (for example, the last shown row is
unchecked), an existing `/workflow` Page is moved to draft so it stops
showing rows that are no longer public.

Pinned by `tests/workflow-page.php`, `tests/os-leaf-content-workflow.php` and
`tests/content-form-apply.php`.

## Known limits

- **Hiding applies from the next save.** Unchecking a row removes it from the Page from that save on. To remove it from the Page's earlier revisions too, delete those revisions by hand.
- **The sample is verbatim up to core's own filters.** WordPress's `capital_P_dangit` runs over page content and does not skip code blocks, so a sample containing "Wordpress" shows "WordPress".
- **The generated markup assumes an administrator saves it.** A user without `unfiltered_html` gets the page through kses, which drops `tabindex` from the sample block and leaves it unreachable by keyboard.
- **Only a save of the form regenerates the page,** in S&N > Content or with `content-form-apply`. Editing the option by other means (WP-CLI, an import) does not.
