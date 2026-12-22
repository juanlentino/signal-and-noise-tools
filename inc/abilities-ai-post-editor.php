<?php
/**
 * Signal & Noise Tools — Abilities API: AI content generation (post editor).
 *
 * Three abilities wrapping the post-editor AI features:
 *   - signal-noise/ai-generate-meta-description  (writes _sn_meta_description)
 *   - signal-noise/ai-generate-og-card-title     (writes _sn_og_card_title, and rebuilds the PNG of a post that may have a card)
 *   - signal-noise/ai-generate-excerpt           (returns text; caller writes post_excerpt)
 *
 * All three back the post-editor meta-box buttons in the AI Tools section.
 * Co-located here because they share auth (edit_post on $input.post_id) and
 * a similar shape (single post_id input, text output).
 *
 * Extracted from inc/abilities-registration.php by the v4.1.3 split (B-11).
 *
 * @package SignalNoiseTools
 * @since 4.1.3 (registrations from 2.5.0)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	wp_register_ability( 'signal-noise/ai-generate-meta-description', array(
		'label'               => 'Generate SEO meta description with AI',
		'description'         => 'Generates a 140-160 character meta description from post content via the WP AI Client. Returns the text; the caller writes it to the _sn_meta_description post meta override.',
		'category'            => 'ai-generation',
		'permission_callback' => 'snt_ability_perm_edit_post',
		'execute_callback'    => 'snt_ability_ai_generate_meta_description',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'properties'           => array(
				'post_id' => array(
					'type'        => 'integer',
					'description' => 'The WordPress post ID to summarize.',
					'minimum'     => 1,
					'examples'    => array( 42, 1023 ),
				),
				'concise' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Tighten output to the shortest on-brand form.',
				),
				// v10.6.1: the plugin stores no focus keyword, so a caller that
				// knows it (agent, SEO grading workflow) passes it explicitly;
				// the prompt requires it verbatim in the description. Absent,
				// the generator falls back to the title's topic noun.
				'focus_keyword' => array(
					'type'        => 'string',
					'description' => 'SEO focus keyword that must appear verbatim in the description.',
					'maxLength'   => 80,
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'          => array( 'type' => 'boolean' ),
				'description' => array( 'type' => 'string' ),
				'length'      => array( 'type' => 'integer' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			// Generative + mutates _sn_meta_description: each call yields a
			// different value, so a retry is NOT a no-op (see draft-release-notes).
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			),
		),
	) );

	wp_register_ability( 'signal-noise/ai-generate-og-card-title', array(
		'label'               => 'Generate OG card title with AI',
		'description'         => 'Generates a 60-90 character punchy variant of the post title via the WP AI Client, writes to _sn_og_card_title post meta, AND re-runs sn_generate_og_card so the social-share PNG of a published post without a password reflects the new title immediately. For any other post the title is saved, card_url is null and message says why no card was made.',
		'category'            => 'ai-generation',
		'permission_callback' => 'snt_ability_perm_edit_post',
		'execute_callback'    => 'snt_ability_ai_generate_og_card_title',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'properties'           => array(
				'post_id' => array(
					'type'        => 'integer',
					'description' => 'The WordPress post ID.',
					'minimum'     => 1,
					'examples'    => array( 42, 1023 ),
				),
				// No `concise` input: unlike meta-desc/excerpt there is no
				// *_SYSTEM_CONCISE variant for OG titles (already capped at 60
				// tokens), so the wrapper + impl never read it. Declaring it would
				// be a dead contract that misleads an agent caller.
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'               => array( 'type' => 'boolean' ),
				'title'            => array( 'type' => 'string' ),
				'length'           => array( 'type' => 'integer' ),
				'card_regenerated' => array( 'type' => 'boolean' ),
				'card_url'         => array( 'type' => array( 'string', 'null' ), 'format' => 'uri' ), // null: no card was made.
				'message'          => array( 'type' => 'string' ), // Why no card was made; '' otherwise.
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			// Generative + mutates _sn_og_card_title AND regenerates the PNG: a
			// retry produces a different title and rewrites the card. Not idempotent.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			),
		),
	) );

	wp_register_ability( 'signal-noise/ai-generate-excerpt', array(
		'label'               => 'Generate post excerpt with AI',
		'description'         => 'Generates a 50-75 word, 2-3 sentence excerpt from post content via the WP AI Client. Returns the text; the caller writes it to WP\'s native post_excerpt field.',
		'category'            => 'ai-generation',
		'permission_callback' => 'snt_ability_perm_edit_post',
		'execute_callback'    => 'snt_ability_ai_generate_excerpt',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'properties'           => array(
				'post_id' => array(
					'type'        => 'integer',
					'description' => 'The WordPress post ID to summarize.',
					'minimum'     => 1,
					'examples'    => array( 42, 1023 ),
				),
				'concise' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Tighten output to the shortest on-brand form.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'      => array( 'type' => 'boolean' ),
				'excerpt' => array( 'type' => 'string' ),
				'length'  => array( 'type' => 'integer' ),
				'words'   => array( 'type' => 'integer' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			// Returns text only (the caller writes post_excerpt), but every run
			// spends AI credit, so it is not readonly (2026-10-26 audit, N4): the
			// run route takes it as POST and no client treats it as free to repeat.
			// Generative, so a retry returns different prose → not idempotent.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			),
		),
	) );
} );

/**
 * Ability execute callback: signal-noise/ai-generate-meta-description.
 * Thin wrapper around snt_ai_meta_desc_impl().
 * @since 3.7.5
 */
function snt_ability_ai_generate_meta_description( $input ) {
	if ( ! function_exists( 'snt_ai_meta_desc_impl' ) ) {
		return new WP_Error( 'snt_helper_unavailable', 'Meta-desc helper unavailable.', array( 'status' => 500 ) );
	}
	return snt_ai_meta_desc_impl(
		(int) $input['post_id'],
		! empty( $input['concise'] ),
		(string) ( $input['focus_keyword'] ?? '' )
	);
}

/**
 * Ability execute callback: signal-noise/ai-generate-og-card-title.
 * Thin wrapper around snt_ai_og_card_title_impl().
 * @since 3.7.5
 */
function snt_ability_ai_generate_og_card_title( $input ) {
	if ( ! function_exists( 'snt_ai_og_card_title_impl' ) ) {
		return new WP_Error( 'snt_helper_unavailable', 'OG-title helper unavailable.', array( 'status' => 500 ) );
	}
	return snt_ai_og_card_title_impl( (int) $input['post_id'] );
}

/**
 * Ability execute callback: signal-noise/ai-generate-excerpt.
 * Thin wrapper around snt_ai_excerpt_impl().
 * @since 3.7.5
 */
function snt_ability_ai_generate_excerpt( $input ) {
	if ( ! function_exists( 'snt_ai_excerpt_impl' ) ) {
		return new WP_Error( 'snt_helper_unavailable', 'Excerpt helper unavailable.', array( 'status' => 500 ) );
	}
	return snt_ai_excerpt_impl( (int) $input['post_id'], ! empty( $input['concise'] ) );
}
