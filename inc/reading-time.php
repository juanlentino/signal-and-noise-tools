<?php
/**
 * Signal & Noise Tools — Reading time calculation and caching.
 *
 * Owns:
 *
 *   1. Calculation. `sn_calculate_reading_time()` strips Gutenberg block
 *      comments, shortcodes, and HTML, then divides word count by a
 *      filterable WPM (default 225). One-minute floor so a haiku doesn't
 *      render "0 min read".
 *
 *   2. Caching. Result stored in `_sn_reading_time_minutes` post meta
 *      (private, hidden from the Custom Fields UI). The `[sn_reading_time]`
 *      shortcode reads from this cache, populating lazily on first render.
 *      Rebuilt on `wp_after_insert_post` so edits update immediately.
 *
 * The theme's `inc/notes-index-helpers-display.php` reads the
 * `_sn_reading_time_minutes` post meta directly (stable contract: same meta
 * key as before the move).
 *
 * Moved from theme inc/reading-time.php in Phase 3 (2026-05-16). Function
 * names unchanged.
 *
 * @package SignalNoiseTools
 * @since 1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_READING_TIME_META_KEY = '_sn_reading_time_minutes';
const SN_READING_TIME_DEFAULT_WPM = 225;

/**
 * Compute reading time in whole minutes for a post body.
 *
 * Strips block comments (<!-- wp:* -->), shortcodes, and HTML before
 * counting words. The result is filterable via `sn_reading_time_minutes`
 * if a caller wants to override the calculation (e.g. add code-block
 * weighting).
 *
 * @param int|WP_Post $post Post ID or object.
 * @return int Minutes (>= 1).
 */
function sn_calculate_reading_time( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 1;
	}

	$content = $post->post_content;
	$content = preg_replace( '/<!--\s*\/?wp:[^>]*-->/', ' ', $content ); // strip block delimiters
	$content = strip_shortcodes( $content );
	$content = wp_strip_all_tags( $content );

	$words   = snt_word_count( $content );
	$wpm     = (int) apply_filters( 'sn_reading_time_wpm', SN_READING_TIME_DEFAULT_WPM, $post );
	$wpm     = max( 1, $wpm );
	$minutes = max( 1, (int) ceil( $words / $wpm ) );

	return (int) apply_filters( 'sn_reading_time_minutes', $minutes, $post, $words, $wpm );
}

/**
 * Get the cached reading time, populating the cache on miss.
 *
 * @param int|WP_Post|null $post Post ID, object, or null for current.
 * @return int Minutes (>= 1).
 */
function sn_get_reading_time( $post = null ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 1;
	}

	$cached = get_post_meta( $post->ID, SN_READING_TIME_META_KEY, true );
	if ( '' !== $cached && null !== $cached ) {
		return max( 1, (int) $cached );
	}

	$minutes = sn_calculate_reading_time( $post );
	update_post_meta( $post->ID, SN_READING_TIME_META_KEY, $minutes );
	return $minutes;
}

/**
 * Recompute and cache on every post save. Skips revisions and autosaves.
 */
add_action( 'wp_after_insert_post', function( $post_id, $post, $update, $post_before ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return;
	}
	$minutes = sn_calculate_reading_time( $post );
	update_post_meta( $post_id, SN_READING_TIME_META_KEY, $minutes );
}, 10, 4 );

/**
 * Shortcode: [sn_reading_time] → "X min read".
 *
 * No-args form operates on the current post (the legacy pre-6.5.5
 * behaviour preserved unchanged). With `slug="path/to/page"` the
 * shortcode resolves a different post via `get_page_by_path()` and
 * reports its cached reading time — used by the /provenance pillar
 * index to surface the live read-time of each child long-form rather
 * than hardcoded values that drift when the prose evolves.
 *
 * Returns empty string when the slug-targeted post doesn't exist
 * (e.g., during the brief window after a deploy but before seed
 * migrations have run) OR when it resolves to a non-public post
 * (draft/private/pending/future/trash). The non-public case is
 * deliberately folded onto the same empty return as "not found" so the
 * slug-targeted shortcode can't be used as an existence oracle for
 * unpublished content (see the is_post_publicly_viewable guard below).
 * The empty fallback is visually graceful enough — the migration window
 * is short and self-heals.
 *
 * Format is filterable via `sn_reading_time_format`. The default uses
 * "{minutes} min read"; pass "{minutes}-minute read" for the long form.
 */
add_shortcode( 'sn_reading_time', function( $atts ) {
	$atts = shortcode_atts( array(
		'slug' => '',
	), $atts, 'sn_reading_time' );

	if ( '' !== $atts['slug'] ) {
		$post = get_page_by_path( $atts['slug'] );
		// get_page_by_path() resolves a post by name with NO post_status
		// filter — drafts, private, pending, future, and trashed posts all
		// come back. Combined with the theme's REST-reachable
		// `signal-and-noise/get-reading-time-for-slug` ability (gated only by
		// the blanket `read` cap), returning a real reading time here for a
		// non-public post turns this shortcode into an existence oracle: a
		// subscriber could distinguish "slug exists as a non-public post"
		// (real minutes) from "slug does not exist" (theme's 5-min fallback).
		// Collapse the non-public case onto the same empty-return path as a
		// missing slug so the two are indistinguishable. Mirrors the
		// theme-side get-active-template-structure oracle hardening.
		if ( ! $post || ! is_post_publicly_viewable( $post ) ) {
			return '';
		}
	} else {
		$post = get_post();
		if ( ! $post ) {
			return '';
		}
	}

	$minutes = sn_get_reading_time( $post );
	$format  = (string) apply_filters( 'sn_reading_time_format', '{minutes} min read', $post, $minutes );
	return esc_html( str_replace( '{minutes}', (string) $minutes, $format ) );
} );
