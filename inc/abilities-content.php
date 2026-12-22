<?php
/**
 * Signal & Noise Tools — Abilities API: content-facing artifacts.
 *
 * Two abilities for per-post content artifacts and feed-level activity:
 *   - signal-noise/regenerate-og-card  (category: content)
 *   - signal-noise/get-rss-stats        (category: diagnostics)
 *
 * Both touch user-visible content surfaces — OG cards are the social-share
 * artifact, RSS stats expose feed-subscriber activity. Co-located here so
 * a future "content audit" reviewer reads one file to cover both.
 *
 * Extracted from inc/abilities-registration.php by the v4.1.3 split (B-11).
 *
 * @package SignalNoiseTools
 * @since 4.1.3 (registrations from 2.0.4 + 3.7.5)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	wp_register_ability( 'signal-noise/regenerate-og-card', array(
		'label'               => 'Regenerate Open Graph card image',
		'description'         => 'Rebuilds the social-share card image (/wp-content/uploads/sn-og/post-{ID}.png) for a single post. Use after editing post title or featured image. Only a published post without a password has a card; for any other post nothing is made and the error says why.',
		'category'            => 'content',
		'permission_callback' => 'snt_ability_perm_edit_post',
		'execute_callback'    => 'snt_ability_regenerate_og_card',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'properties'           => array(
				'post_id' => array(
					'type'        => 'integer',
					'description' => 'The WordPress post ID whose OG card should be regenerated.',
					'minimum'     => 1,
					'examples'    => array( 42, 1023 ),
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'        => array( 'type' => 'boolean' ),
				'image_url' => array( 'type' => 'string', 'format' => 'uri' ),
				'message'   => array( 'type' => 'string' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations' => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			),
		),
	) );

	wp_register_ability( 'signal-noise/get-rss-stats', array(
		'label'               => 'Get RSS feed activity statistics',
		'description'         => 'Returns the most recent RSS feed request timestamp + 24h / 7d / 30d totals + unique visitor counts, plus feed opens (7d / 30d totals and top notes, a floor: "at least"). Backed by the sn_rss_tracker module. Use to verify RSS feed traffic before changing feed structure or auditing crawler activity.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_get_rss_stats_local',
		'input_schema'        => array(
			// See the purge-all-caches comment: a bodyless call arrives as null and
			// core runs it with the top-level default.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'   => array( 'type' => 'boolean' ),
				'data' => array(
					'type'        => 'object',
					'description' => 'Stats payload from sn_rss_tracker_window_stats_multi().',
					'properties'  => array(
						'last_request'          => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'UTC timestamp of the most recent RSS feed request (Y-m-d H:i:s), or null if no requests recorded.',
						),
						'last_request_relative' => array(
							'type'        => 'string',
							'description' => 'Human-readable relative time (e.g. "3 hours ago"). Empty string when no last_request.',
						),
						'windows'               => array(
							'type'                 => 'object',
							'description'          => 'Per-window aggregate counts. Keys are day-counts (1, 7, 30). Each value has total request count + count of distinct ua_hash values.',
							'additionalProperties' => array(
								'type'       => 'object',
								'properties' => array(
									'total'   => array(
										'type'        => 'integer',
										'description' => 'Total RSS feed requests in this window.',
										'minimum'     => 0,
									),
									'uniques' => array(
										'type'        => 'integer',
										'description' => 'Distinct ua_hash count in this window (proxy for unique subscriber clients).',
										'minimum'     => 0,
									),
								),
							),
						),
						'subscribers'           => array(
							'type'        => array( 'object', 'null' ),
							'description' => 'Subscribers as reported by the readers (inc/feed-subscribers.php). A CEILING: per day, each aggregator fetcher\'s max self-reported count per feed, plus 1 per direct reader (distinct UA with no count); estimate_7d is the busiest day in the last 7. Never add it to feed_opens or feed clicks. Null when the module is not loaded.',
							'properties'  => array(
								'basis'          => array( 'type' => 'string', 'enum' => array( 'ceiling' ) ),
								'window'         => array( 'type' => 'string', 'enum' => array( 'max_day_7d' ) ),
								'note'           => array( 'type' => 'string' ),
								'estimate_7d'    => array( 'type' => 'integer', 'minimum' => 0 ),
								'peak_day'       => array( 'type' => array( 'string', 'null' ) ),
								'aggregators'    => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'fetcher'     => array( 'type' => 'string' ),
											'subscribers' => array( 'type' => 'integer', 'minimum' => 0 ),
										),
									),
								),
								'direct_readers' => array( 'type' => 'integer', 'minimum' => 0 ),
								'flagged'        => array(
									'type'        => 'array',
									'description' => 'Fetchers whose claim exceeded 1,000,000 and was capped: likely spoofed.',
									'items'       => array( 'type' => 'string' ),
								),
							),
						),
						'counts_304_since'      => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'Local door only (2026-10-24): the UTC day (Y-m-d) the request counts began to include conditional fetches (304), which core answers. A step up in total from that day is measurement, not growth. Null before the first count.',
						),
						'feed_opens'            => array(
							'type'        => array( 'object', 'null' ),
							'description' => 'Feed opens from the pixel in each full-text feed item (inc/feed-opens.php). A FLOOR, read as "at least": readers that block images never load it. Null when the module is not loaded.',
							'properties'  => array(
								'basis'     => array( 'type' => 'string', 'enum' => array( 'floor' ) ),
								'note'      => array( 'type' => 'string' ),
								'total_7d'  => array( 'type' => 'integer', 'minimum' => 0 ),
								'total_30d' => array( 'type' => 'integer', 'minimum' => 0 ),
								'top_30d'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'post_id' => array( 'type' => 'integer' ),
											'title'   => array( 'type' => 'string' ),
											'opens'   => array( 'type' => 'integer', 'minimum' => 0 ),
										),
									),
								),
							),
						),
					),
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		),
	) );

	wp_register_ability( 'signal-noise/merge-tags', array(
		'label'               => 'Merge duplicate post tags',
		'description'         => 'Folds one or more source post tags into a canonical tag: reassigns every post to the canonical tag, deletes the sources, and 301-redirects the old /notes/tag/ archives. Destructive and not idempotent. Use to consolidate near-duplicate tags (e.g. "AI-Generated Music" + "AI Generated Music").',
		'category'            => 'content',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_merge_tags',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'from_slugs', 'into_slug' ),
			'properties'           => array(
				'from_slugs' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'minItems'    => 1,
					'description' => 'Slugs of the source tags to fold in.',
				),
				'into_slug'  => array(
					'type'        => 'string',
					'description' => 'Slug of the canonical tag to keep.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'          => array( 'type' => 'boolean' ),
				'posts_moved' => array( 'type' => 'integer' ),
				'into_slug'   => array( 'type' => 'string' ),
				'message'     => array( 'type' => 'string' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => false,
			),
		),
	) );

	wp_register_ability( 'signal-noise/prune-unused-tags', array(
		'label'               => 'Delete unused (zero-post) tags',
		'description'         => 'Deletes every post_tag term that has zero posts. Destructive. Use to clear tag cruft after merges/imports.',
		'category'            => 'content',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_prune_unused_tags',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'      => array( 'type' => 'boolean' ),
				'deleted' => array( 'type' => 'array' ),
				'count'   => array( 'type' => 'integer' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
		),
	) );

	wp_register_ability( 'signal-noise/describe-tags', array(
		'label'               => 'Draft tag descriptions (AI)',
		'description'         => 'Drafts the one-sentence description for undescribed, in-use tags, in the house voice — the few-shot examples are the owner-approved seed sentences (v13.23.0), so the register is pinned to signed-off prose. Named tags only, or every undescribed in-use tag when tags is omitted; zero-post tags are refused with reason unused_prune_instead (their fix is pruning, the tag_hygiene rule). AI-billed (feature tag_describe in the monthly itemization), capped at 10 drafts per call (over-cap targets return over_per_run_cap). Read-only: returns drafts; apply-tag-description writes one.',
		'category'            => 'content',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_describe_tags',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'tags' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'Tag NAMES to draft for. Omit to target every undescribed in-use tag.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'        => array( 'type' => 'boolean' ),
				'suggested' => array( 'type' => 'array' ),
				'skipped'   => array( 'type' => 'array' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			// Generative → not idempotent (two runs draft different prose),
			// but returns-only, so readonly stays true (the excerpt precedent).
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => false ),
		),
	) );

	wp_register_ability( 'signal-noise/apply-tag-description', array(
		'label'               => 'Write one tag description',
		'description'         => 'Writes ONE tag description, only where the term\'s description is still empty — the seed\'s never-clobber rule, so an owner edit in wp-admin always wins the race (a non-empty description returns status skipped_nonempty, not an error). No AI call: pair with describe-tags, or pass a hand-written sentence.',
		'category'            => 'content',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_apply_tag_description',
		'input_schema'        => array(
			'type'                 => 'object',
			'required'             => array( 'name', 'description' ),
			'properties'           => array(
				'name'        => array( 'type' => 'string', 'description' => 'The tag NAME (as wp-admin displays it).' ),
				'description' => array( 'type' => 'string', 'description' => 'The one-sentence description to write.' ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'     => array( 'type' => 'boolean' ),
				'name'   => array( 'type' => 'string' ),
				'status' => array( 'type' => 'string' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			// Writes taxonomy data, but only-if-empty makes replays safe:
			// the second identical call is skipped_nonempty.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
		),
	) );
} );

/**
 * Execute callback for signal-noise/regenerate-og-card.
 */
function snt_ability_regenerate_og_card( $input ) {
	$post_id = (int) $input['post_id'];
	$post    = get_post( $post_id );
	if ( ! $post ) {
		return new WP_Error( 'snt_post_not_found', sprintf( 'Post %d not found.', $post_id ), array( 'status' => 404 ) );
	}

	if ( ! function_exists( 'sn_generate_og_card' ) ) {
		return new WP_Error( 'snt_og_unavailable', 'OG card generator not available.', array( 'status' => 500 ) );
	}

	// sn_generate_og_card() returns true only when the PNG was written. The
	// sentence says why it was not: a post that may not have a card is a
	// conflict with the post's state (409), anything else a server fault (500).
	$ok = sn_generate_og_card( $post_id );
	if ( ! $ok ) {
		return new WP_Error( 'snt_og_failed', sn_og_card_failure_message( $post ), array( 'status' => sn_og_card_allowed_for_post( $post ) ? 500 : 409 ) );
	}

	$image_url = function_exists( 'sn_og_image_url_for_post' ) ? sn_og_image_url_for_post( $post ) : '';

	return array(
		'ok'        => true,
		'image_url' => $image_url,
		'message'   => sprintf( 'OG card regenerated for "%s".', wp_strip_all_tags( get_the_title( $post ) ) ),
	);
}

/**
 * Execute callback for signal-noise/get-rss-stats.
 * Thin wrapper around snt_cmd_impl_rss_stats().
 *
 * @since 3.7.5
 */
function snt_ability_get_rss_stats() {
	if ( ! function_exists( 'snt_cmd_impl_rss_stats' ) ) {
		return new WP_Error( 'snt_helper_unavailable', 'RSS-stats helper unavailable.', array( 'status' => 500 ) );
	}
	return snt_cmd_impl_rss_stats();
}

/**
 * Execute callback for signal-noise/get-rss-stats (the local door): the shared
 * payload plus data.counts_304_since. The remote twin keeps
 * snt_ability_get_rss_stats(), so its pinned contract does not move.
 *
 * @return array|WP_Error
 */
function snt_ability_get_rss_stats_local() {
	$out = snt_ability_get_rss_stats();
	if ( is_array( $out ) && isset( $out['data'] ) && is_array( $out['data'] ) ) {
		$day                             = function_exists( 'sn_rss_tracker_counts_304_since' ) ? sn_rss_tracker_counts_304_since() : '';
		$out['data']['counts_304_since'] = '' === $day ? null : $day;
	}
	return $out;
}

/**
 * Execute callback for signal-noise/merge-tags. Resolves from/into slugs to post_tag
 * term ids and merges (sn_tag_merge in inc/tag-consolidation.php).
 *
 * @param array $input { from_slugs:[string], into_slug:string }.
 * @return array { ok, posts_moved, into_slug, message }.
 */
function snt_ability_merge_tags( $input ) {
	$from_slugs = isset( $input['from_slugs'] ) ? (array) $input['from_slugs'] : array();
	$into_slug  = isset( $input['into_slug'] ) ? (string) $input['into_slug'] : '';
	$from_ids   = array();
	$unresolved = array();
	foreach ( $from_slugs as $s ) {
		$s = (string) $s;
		$t = get_term_by( 'slug', $s, 'post_tag' );
		if ( $t ) {
			$from_ids[] = (int) $t->term_id;
		} else {
			$unresolved[] = $s;
		}
	}
	if ( ! empty( $unresolved ) ) {
		return array(
			'ok'          => false,
			'posts_moved' => 0,
			'into_slug'   => $into_slug,
			'message'     => sprintf( 'Unknown tag slug(s): %s.', implode( ', ', $unresolved ) ),
		);
	}
	$into = get_term_by( 'slug', $into_slug, 'post_tag' );
	if ( ! $into || ! $from_ids || ! function_exists( 'sn_tag_merge' ) ) {
		return array( 'ok' => false, 'posts_moved' => 0, 'into_slug' => $into_slug, 'message' => 'Unknown tag slug(s).' );
	}
	$res = sn_tag_merge( $from_ids, (int) $into->term_id );
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'posts_moved' => 0, 'into_slug' => $into_slug, 'message' => $res->get_error_message() );
	}
	return array( 'ok' => true, 'posts_moved' => (int) $res['posts_moved'], 'into_slug' => (string) $res['into_slug'], 'message' => 'Merged.' );
}


/**
 * Ability execute: delete all zero-post tags.
 *
 * @return array|WP_Error
 */
function snt_ability_prune_unused_tags() {
	if ( ! function_exists( 'sn_tag_find_unused' ) || ! function_exists( 'sn_tag_delete_unused' ) ) {
		return new WP_Error( 'snt_tag_prune_unavailable', 'Tag pruning is unavailable.', array( 'status' => 500 ) );
	}
	$ids = array_map( function ( $r ) { return (int) $r['term_id']; }, sn_tag_find_unused() );
	if ( ! $ids ) {
		return array( 'ok' => true, 'deleted' => array(), 'count' => 0 );
	}
	$res = sn_tag_delete_unused( $ids );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	return array( 'ok' => true, 'deleted' => $res['deleted'], 'count' => $res['count'] );
}

/**
 * Execute callback for signal-noise/describe-tags.
 * Thin wrapper around snt_ai_tag_describe_impl().
 *
 * @since 13.25.0
 */
function snt_ability_describe_tags( $input ) {
	if ( ! function_exists( 'snt_ai_tag_describe_impl' ) ) {
		return new WP_Error( 'snt_tag_describe_unavailable', 'Tag-description drafting is unavailable.', array( 'status' => 500 ) );
	}
	$tags = ( is_array( $input ) && isset( $input['tags'] ) && is_array( $input['tags'] ) ) ? $input['tags'] : array();
	return snt_ai_tag_describe_impl( $tags );
}

/**
 * Execute callback for signal-noise/apply-tag-description.
 * Thin wrapper around snt_ai_tag_describe_apply_impl().
 *
 * @since 13.25.0
 */
function snt_ability_apply_tag_description( $input ) {
	if ( ! function_exists( 'snt_ai_tag_describe_apply_impl' ) ) {
		return new WP_Error( 'snt_tag_describe_unavailable', 'Tag-description writing is unavailable.', array( 'status' => 500 ) );
	}
	return snt_ai_tag_describe_apply_impl(
		isset( $input['name'] ) ? (string) $input['name'] : '',
		isset( $input['description'] ) ? (string) $input['description'] : ''
	);
}
