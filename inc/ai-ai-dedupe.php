<?php
/**
 * Signal & Noise Tools — ai/ai duplicate-feature dedupe.
 *
 * 2026-11-09: THE TWO DUPLICATE BLOCKS BELOW ARE GONE. The official excerpt
 * and meta description generators run again, with S&N's storage and voice
 * attached by hook (inc/ai-official-generators.php). What follows about those
 * two is history; no lock remains.
 *
 * 2026-12-16: TEXT TO SPEECH IS NO LONGER LOCKED. It is protected in place
 * (inc/ai-tts-outside-signed-region.php): its player is printed before the
 * post-content element, outside the signed region, and the AI plugin's own
 * setting decides whether the feature runs. Owner rule: never switch a core or
 * Core AI feature off, even for safety; protect it and surface it.
 *
 * 2026-12-17: EDITORIAL NOTES IS NO LONGER LOCKED. Read at ai/ai 1.6.0
 * (src/experiments/editorial-notes/utils/index.ts, createNote): it runs only
 * on a click in the editor, saves each suggestion as a comment of type `note`
 * (held, which core keeps out of public comment queries and counts), and
 * writes that comment's id into the block's `metadata.noteId`, as core does
 * for a Note added by hand. It never saves the post. A note id lives in the
 * block delimiter, which the signing normalizer drops, so the signed text and
 * the version built from it do not move: tests/ai-editorial-notes-signed-text.php
 * pins that on the real normalizer and core's own block parser. It was locked
 * only because it feeds Editorial Updates.
 *
 * 2026-12-17: EDITORIAL UPDATES IS NO LONGER LOCKED. Read at ai/ai 1.6.0
 * (src/experiments/editorial-updates/hooks/useEditorialUpdates.ts): on a click
 * in the editor it rewrites the text of each block that carries a pending
 * Note, marks those Notes resolved, and then calls the editor's own
 * `savePost()`. That save runs core's `editor.preSavePost` filter like any
 * other, so the change-label step (inc/editor-change-label.php) holds it: the
 * dialog shows what the rewrite removes and adds, marks house-style slips in
 * the added lines, and nothing is written unless the owner picks a label and
 * saves. The lock was there because the rewrite would have minted an unlabeled
 * version. Now its save is held whenever that script is loaded (the post
 * editor and the Site Editor) and the note or page is already published. Not
 * held, as for any editor save: a post that is not published at the time (a
 * note unpublished, rewritten and published again gets its version with no
 * dialog), a failure of that script, which fails open, and a pick of "No
 * label", which is the owner's choice. Known
 * rough edges, all the AI plugin's own behavior and left as it is: the Notes
 * are resolved before the save, so after Cancel they stay resolved while the
 * rewrite stays unsaved in the editor; its "blocks refined with AI" message
 * appears while the save is still held; and its "Review in Revisions" link
 * then points at the revision before the rewrite. One provider request is made
 * for each block with a pending Note, four at a time, with no cap in the
 * source. Resolving a Note updates a comment, and core may email the post's
 * author about a Note written by someone else (`wp_notes_notify`); not seen
 * here, and with one author there is no one else. An image description it
 * rewrites is not signed text, so that save is not held.
 *
 * 2026-12-17: WEBMCP IS NO LONGER LOCKED (owner decision, with its publish
 * tool). This is the AI plugin's editor experiment, not this site's public
 * WebMCP bridge. Read at ai/ai 1.6.0 (src/experiments/webmcp/editor-tools.ts,
 * includes/Experiments/WebMCP/WebMCP.php): it registers 14 tools on
 * `document.modelContext` for an agent browser, on post.php and post-new.php
 * only, for a signed-in user; it has no server route and nothing an anonymous
 * caller can reach. Its two writing tools, `editor-save` and `editor-publish`,
 * both end in the editor's own `savePost()` and nothing else persists
 * content, so a change to a published note's signed words is held by the
 * change-label step (inc/editor-change-label.php) like a hand save: the tool
 * reports that the save failed and the dialog opens on the page.
 * What that does NOT cover, and is accepted:
 *   - `editor-publish` on a post that is not published at the time (a
 *     draft, or a private, pending or scheduled post) is not held, as no
 *     such save is: there is no published signed text to compare. An agent
 *     can make any of them public with no dialog; upstream's only guard is
 *     the tool's own description asking the agent to confirm with the person
 *     first. A password-protected post is not held either.
 *   - an agent browser drives the page, so it can answer the dialog itself.
 *     The dialog prevents a silent version; it does not prove a person chose
 *     the label.
 *   - the lock never stopped an agent browser signed in to the admin from
 *     typing in the editor and pressing Update or Publish. It removed the
 *     tools, not the ability.
 * Who gets the tools: anyone signed in who can open the post editor, not only
 * an administrator (upstream can restrict by role; here there is one user).
 * Any other admin script can add tools of its own through upstream's
 * `wpai.webmcp` registry, up to its cap of 30.
 * What leaves the site: the title, the status and a short text preview of
 * each block go to the model the agent browser uses, drafts included.
 * Nothing is sent to this site's own AI provider.
 *
 * The upstream "AI" plugin (folder/file ai/ai; all six ids below re-read at
 * 1.5.0 on 2026-11-09) ships two editor
 * features that DUPLICATE Signal & Noise's own generators:
 *   - meta-description  → duplicates SN's _sn_meta_description field + its
 *                         "Generate with AI" button (and, with no third-party
 *                         SEO plugin active, ai/ai ALSO emits its own
 *                         <meta name="description"> on wp_head pri 1 —
 *                         competing with SN's SEO module: a latent
 *                         double-tag. Disabling the feature stops that emit.)
 *   - excerpt-generation → duplicates SN's post_excerpt "Generate" button.
 *
 * Both are JS editor plugins (registerPlugin), NOT PHP meta boxes — so
 * remove_meta_box does nothing. The clean, server-side off-switch is the
 * per-feature filter ai/ai checks in Abstract_Feature::is_enabled() before
 * Loader::register() runs (stable since ai/ai 0.7.0). Returning false stops
 * the feature registering at all: no enqueue, no bundle, no panel, and the
 * feature's WordPress Ability is not registered either (no orphan).
 *
 * Filters register at plugin-load time (before init), so they are in place
 * before ai/ai's feature loader checks is_enabled(). SN's own generators
 * (assets/ai-meta-description.js, assets/ai-excerpt.js) and ai/ai's other
 * NON-duplicated features (summary, suggest cats/tags, title gen) are
 * deliberately left alone.
 *
 * LOCKED OFF from 2026-11-06 to 2026-12-17, for a different reason from the
 * duplicates above: four experiments (editorial-updates, editorial-notes,
 * webmcp, text-to-speech) could change or reach a signed note outside
 * sn-apply, so its gates and change_class never saw the edit and provenance
 * minted an unlabeled version. Each has since been protected in place and
 * unlocked: see the dated notes above. No lock remains.
 *
 * Locked with them until 2026-12-16, now protected instead:
 *   - text-to-speech adds its player on the_content, the filter that put
 *     MailPoet's slide-in inside the signed region of all 50 notes. Re-read at
 *     ai/ai 1.6.0 (only this one): it is off unless its Settings checkbox is
 *     on (the stored option defaults to false, and a feature that is off is
 *     never registered: Features/Loader.php), it never writes a post's
 *     content, excerpt or title, and what it does write is its own post meta
 *     and one audio attachment, none of which provenance signs.
 *
 * COUPLING CAVEAT: the two duplicate ids below were first verified against
 * ai/ai 1.0.x (audit HEAD c71c9c9, 2026-06-05) and all six again at 1.5.0
 * (2026-11-09). The two duplicate blocks date from 2026-06-06, before the
 * coexistence policy below; handing those two back to the official
 * generators, with the house voice attached by hook, is the open follow-up. ai/ai is
 * explicitly experimental; if a future release renames a feature id, the
 * filter silently no-ops and that feature comes back, an accepted, documented
 * fragility. Re-verify on ai/ai updates. tests/ai-ai-dedupe.php asserts our
 * filters are wired, not that the ids still exist upstream.
 *
 * COEXISTENCE POLICY (deliberate, owner directive 2026-06-23 — "SN should
 * complement the official one"): meta-description + excerpt are DISABLED above
 * because SN's versions do the SAME job on the SAME surface (editor button →
 * the same field), so two would be redundant. But ai/ai's alt-text and
 * suggest-cats/tags are LEFT ENABLED on purpose, because SN's equivalents do a
 * DIFFERENT job on a DIFFERENT surface and COMPLEMENT rather than duplicate:
 *   - SN alt-text (inc/ai-alt-text-suggest.php) is driven by the site-wide
 *     Health "missing_alt" AUDIT — find every image missing alt across the
 *     site, suggest→apply in bulk. ai/ai's is a per-image button in the editor.
 *     One is a11y remediation, the other is inline convenience.
 *   - SN tag fit (inc/jev-tags.php, 16.9.0) reads existing tags only: Jev judges,
 *     never invents a term.
 * They live on separate surfaces (Health page / Content→Tags vs the editor), so
 * there is no double-button collision. Do NOT disable either side — that would
 * delete genuine distinct value. An existing-vocab tag mode is not future:
 * ai/ai's Content Classification has offered "Only suggest existing terms"
 * since it landed in 0.7.0 (read at the 0.7.0 and 1.0.2 tags). It suggests
 * terms for one post in the editor; SN tag fit judges the tags a note
 * already carries, so the surfaces still differ. If a future ai/ai release
 * adds a site-wide alt audit or a site-wide review of attached tags, revisit.
 *
 * @package SignalNoiseTools
 * @since 4.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 2026-11-09: meta-description and excerpt-generation are no longer switched
// off. The official generators run with S&N attached (inc/ai-official-generators.php).
// 2026-12-17: the last lock, on webmcp, is gone too (see the docblock). This file
// now switches nothing off; it stays as the record of why, and as the place a
// future lock would be read against.
