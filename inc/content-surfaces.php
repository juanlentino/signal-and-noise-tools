<?php
/**
 * Signal & Noise Tools: the slugs other files look pages up by, and the filter
 * that scopes the /notes query loop to the Notes category.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTES_CATEGORY_SLUG = 'notes';
const SN_PROVENANCE_SLUG     = 'provenance';
const SN_ABOUT_SLUG          = 'about';
const SN_RESUME_SLUG         = 'resume';
const SN_NOW_SLUG            = 'now';
const SN_USES_SLUG           = 'uses';
const SN_NOTES_QUERY_ID      = 42;

/**
 * Filter the Notes index query loop (queryId 42 in templates/page-notes.html)
 * to surface only Notes-category posts. Keeping the category restriction
 * here — rather than baked as an ID into block markup — means the template
 * works regardless of the term ID assigned at install time.
 */
add_filter( 'query_loop_block_query_vars', function( $query, $block ) {
	$context_query_id = $block->context['queryId'] ?? null;
	if ( SN_NOTES_QUERY_ID !== $context_query_id ) {
		return $query;
	}
	$query['category_name'] = SN_NOTES_CATEGORY_SLUG;
	return $query;
}, 10, 2 );
