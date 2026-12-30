# ADR-0003: The AI plugin's features follow the AI plugin's own settings

- **Status:** Accepted
- **Date:** 2026-12-17 (released in 2026.12.14)
- **Applies to:** signal-and-noise (WP plugin), beside the official AI plugin (`ai/ai`)
- **Supersedes:** none

## Context

The official AI plugin adds features to the post editor. Some do a job this plugin also does.
Some work on a published, signed note. Each one has its own setting in the AI plugin.

## Decision

1. **This plugin switches none of them off.** The AI plugin's own setting decides. What this
   plugin needs is attached by hook or protected in place:
   - Excerpt and meta description: the AI plugin writes them, with this plugin's description
     field and the house voice attached (`inc/ai-official-generators.php`).
   - Text to Speech: the player is printed before the post content element, outside the signed
     text (`inc/ai-tts-outside-signed-region.php`).
   - Editorial Notes: the id it writes into a block is not signed text
     (`tests/ai-editorial-notes-signed-text.php`).
   - Editorial Updates and WebMCP: both save through the editor's own save, so the label step
     treats them like a hand edit (`inc/editor-change-label.php`).
   - Content Translation: it translates the notes to Spanish (`inc/note-es-translate.php`). Its
     editor button writes over the text on screen, so its script is left out of the editor of an
     English note or page (`inc/ai-official-complement.php`). Everywhere else it is there.
2. **Alt text and tags stay on both sides** (owner decision, 2026-06-23). The two do different
   jobs in different places:
   - Alt text: this plugin starts from the health check that finds images without it
     (`inc/ai-alt-text-suggest.php`). The AI plugin's button works on one image in the editor.
   - Tags: this plugin judges the tags a note already carries (`inc/jev-tags.php`). The AI
     plugin suggests terms for one post in the editor.

   Look at this again if the AI plugin adds a site-wide review of either.
