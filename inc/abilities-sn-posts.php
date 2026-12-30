<?php
/**
 * Signal & Noise Tools — Abilities API: sn_posts (MCP consolidation, session 3).
 *
 * Consolidated tool absorbing `signal-noise/list-posts` +
 * `signal-noise/get-post-content` (~/.claude/session-data/SN-MCP-new/
 * sn-remaining-specs.md, sn_posts section). NEW ALONGSIDE OLD: neither
 * absorbed ability is touched, unregistered, or deleted — both stay live on
 * the read door. Registered as its OWN slug, `signal-noise/sn-posts`
 * (deviation from the spec's bare `sn_posts` — see the file docblock in
 * inc/abilities-sn-site-facts.php for the shared naming rationale).
 *
 * Deliberately THIN: every query/row primitive is reused verbatim from
 * inc/corpus-inspect.php (snt_corpus_page, snt_corpus_post_row,
 * snt_corpus_post_type_allowed, snt_corpus_post_type_error,
 * SNT_CORPUS_STATUSES, SNT_CORPUS_MAX_CONTENT_IDS), and the search surfaces
 * through inc/surface-fields.php (2026-10-29). This file adds only the
 * scope-union dispatch, cursor pagination, and the reject-never-truncate
 * content cap on top of them. Same visibility as the tools it absorbs: all
 * five non-trash statuses (pre-publish collision checking is the point),
 * double-gated by manage_options + the MCP door's own auth.
 *
 * Cursor: the spec (sn-mcp-consolidation.md's "shared conventions") never
 * defines a concrete cursor ENCODING, only that one exists — an opaque
 * base64(offset) is used here (see snt_sn_posts_encode_cursor /
 * _decode_cursor), a deviation by necessity.
 *
 * @package SignalNoiseTools
 * @since 10.26.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/surface-fields.php';

const SNT_SN_POSTS_DEFAULT_MAX = 100;
/**
 * 2026-10-29: the search surfaces a row carries, read through
 * snt_surface_value() (the reader sn-apply's surfaces diff uses). focus_keyword
 * is written there too but is not a search surface, so it is not listed.
 */
const SNT_SN_POSTS_SURFACE_FIELDS = array( 'seo_title', 'meta_description', 'og_card_title' );
const SNT_SN_POSTS_MAX_CAP     = 100;
/**
 * v13.108.0 — the dossier cap, deliberately FIVE where include_content's is 20.
 * A body is one database column. A dossier is several subsystem reads PER POST
 * (the ledger record, the durable analytics table, the Search Console sync, the
 * edge-freshness verdict, the related-notes kernel), so the honest ceiling is
 * much lower than the one for content and is not derived from it.
 */
const SNT_SN_POSTS_MAX_DOSSIER_IDS = 5; // `max` clamps silently to this ceiling — not a reject (only include_content's cap rejects).

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/sn-posts', array(
		'label'               => 'List or fetch corpus posts (consolidated)',
		'description'         => 'Consolidated post query, absorbing list-posts (metadata), get-post-content (bodies) and note-dossier (the per-note dossier) into one record: each is an opt-in FIELD, not a different shape. scope selects the target set: {kind:"all"} (default) walks every non-trash post of scope.post_type (default "post"); {kind:"post_ids", post_ids:[...]} fetches a bounded ID set, unknown/trashed IDs reported in `missing` rather than silently dropped; {kind:"modified_since", modified_since:"<date>"} walks posts modified at/after that date, newest-modified first; {kind:"post_type", post_type:"<type>"} walks one specific registered+public type. include_content:true attaches full post_content per row but is REJECTED (422, never silently truncated) when the resolved scope exceeds 20 posts — narrow the scope instead. status:[\'future\',...] narrows to those post statuses (publish/future/draft/pending/private; default all five) and is applied BEFORE pagination, so count and cursor describe the set actually returned. fields:[\'post_date\',...] returns only those row keys - post_id is ALWAYS included whether asked for or not, because a row nobody can identify is not a smaller answer. An unknown field name is a 422 naming it and listing the valid ones, never a silently full row. \'content\' is selectable only with include_content:true. include_dossier:true attaches the full note dossier per row and REQUIRES scope.kind \"post_ids\" (a dossier is several subsystem reads per post, so it is not available across a corpus walk); it is capped at 5 posts and REJECTS (422) above that rather than truncating, and \'dossier\' is selectable in fields only with include_dossier:true. dossier_days in {7,30,90} (default 30) sets the window for its analytics tiles; Search Console keeps its own. A dossier that cannot be composed arrives as an error block ON the row, never omitted. seo_title, meta_description and og_card_title (the search surfaces sn-apply\'s surfaces type writes) are row keys under every scope, outside include_content\'s cap, read through the same accessor as that type\'s dry-run `before`; an unset one is "", never omitted or null. An English note\'s row carries spanish {post_id, url, state, read, out_of_date} and a Spanish note\'s row carries original {post_id, url}; both keys are on every row, null where they do not apply. include_surface_checks:true attaches surface_checks per row: meta_description and seo_title each as {length, status} with status ok, short, long or empty, graded by sn-validate\'s description guideline range and the search-title health check\'s ceiling (seo_title has no floor, so it is never short). Informational only; \'surface_checks\' is selectable in fields only with that flag. include_staged_changes:true attaches staged_changes per row, with the dossier\'s scope and cap: the title, body and excerpt changes staged with sn-apply mode:"revision" that wait to be accepted, newest first, each {revision_id, staged_at (UTC), fields, can_accept, reason}. can_accept and reason are sn-apply\'s own check, so they say what restore_revision would answer about the staged text. An accepted change is left out, and so is one whose text the post already has. A change staged before revisions recorded what they propose cannot be told from an earlier save and is not listed, so an empty list does not rule one out. The same flag attaches staged_meta_pending: the search fields staged for the post (meta key -> proposed value, as in restore_revision\'s dry run; empty: none). They make no revision, so they are not in staged_changes; the next restore_revision accepted on the post writes them, unless apply_staged_meta is false. A staged alt text waits under its image and is in neither. Paginated via an opaque cursor (max default/cap 100 per page); the post_ids scope always returns its whole bounded set in one page. Same visibility as list-posts/get-post-content: all five non-trash statuses (publish/future/draft/pending/private) across registered public types, gated by manage_options + the MCP door\'s own auth.',
		'category'            => 'tools',
		'permission_callback' => 'snt_ability_perm_read_corpus',
		'execute_callback'    => 'snt_ability_sn_posts',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(), // A bodyless call arrives as null; core runs it with this default, and every field has its own.
			'properties'           => array(
				'scope'           => array(
					'type'                 => 'object',
					'properties'           => array(
						'kind'           => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'post_ids', 'modified_since', 'post_type' ),
							'default' => 'all',
						),
						'post_ids'       => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer', 'minimum' => 1 ),
						),
						'modified_since' => array( 'type' => 'string' ),
						'post_type'      => array( 'type' => 'string', 'default' => 'post' ),
					),
					'additionalProperties' => false,
				),
				'include_content' => array( 'type' => 'boolean', 'default' => false ),
				'include_dossier' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Attach the full note dossier per row. scope.kind must be "post_ids" and the set is capped at ' . SNT_SN_POSTS_MAX_DOSSIER_IDS . '.' ),
				'dossier_days'    => array( 'type' => 'integer', 'enum' => array( 7, 30, 90 ), 'default' => 30, 'description' => 'Window for the dossier\'s analytics tiles. Search Console keeps its own window.' ),
				'include_surface_checks' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Attach surface_checks per row: length and status (ok, short, long, empty) for meta_description and seo_title.' ),
				'include_staged_changes' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Attach staged_changes and staged_meta_pending per row: the text changes and the search fields staged with sn-apply that wait to be accepted. scope.kind must be "post_ids" and the set is capped at ' . SNT_SN_POSTS_MAX_DOSSIER_IDS . '.' ),
				// Both default to "everything", so a caller who omits them sees
				// byte-identical output to before these existed.
				'status'          => array(
					'type'  => 'array',
					// The enum is advertised only when the corpus helper is
					// loaded. Registration must not hard-depend on another
					// file's constant: this callback runs on
					// wp_abilities_api_init, and a suite that loads this file
					// alone fataled on it. Runtime validation in
					// snt_sn_posts_resolve_status() is the real gate and reads
					// the same constant, so there is still one source of truth.
					'items' => defined( 'SNT_CORPUS_STATUSES' )
						? array( 'type' => 'string', 'enum' => SNT_CORPUS_STATUSES )
						: array( 'type' => 'string' ),
				),
				'fields'          => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'cursor'          => array( 'type' => array( 'string', 'null' ), 'default' => null ),
				'max'             => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => SNT_SN_POSTS_MAX_CAP, 'default' => SNT_SN_POSTS_DEFAULT_MAX ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'       => array( 'type' => 'boolean' ),
				'posts'    => array( 'type' => 'array' ),
				'count'    => array( 'type' => 'integer' ),
				'missing'  => array( 'type' => 'array' ),
				'filtered' => array( 'type' => 'array' ),
				'cursor'   => array( 'type' => array( 'string', 'null' ) ),
				'has_more' => array( 'type' => 'boolean' ),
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
} );

/* ════════════════════════════════════════════════════════════════════════
 * Cursor codec — opaque base64(offset). See file docblock for why this
 * encoding (the spec names no concrete scheme).
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * @param int $offset
 * @return string
 */
function snt_sn_posts_encode_cursor( $offset ) {
	return base64_encode( (string) max( 0, (int) $offset ) );
}

/**
 * Decode a cursor into an offset. Absent/null/empty cursor means "start from
 * the top" (offset 0). A malformed cursor is distinguished (null return) so
 * the caller can 422 rather than silently restart the walk.
 *
 * @param mixed $cursor
 * @return int|null Offset, or null when the cursor is present but malformed.
 */
function snt_sn_posts_decode_cursor( $cursor ) {
	if ( null === $cursor || '' === $cursor ) {
		return 0;
	}
	if ( ! is_string( $cursor ) ) {
		return null;
	}
	$decoded = base64_decode( $cursor, true );
	if ( false === $decoded || '' === $decoded || 1 !== preg_match( '/^\d+$/', $decoded ) ) {
		return null;
	}
	return (int) $decoded;
}

/* ════════════════════════════════════════════════════════════════════════
 * Execute
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * Shared 422 for a malformed/invalid scope.
 *
 * @param string $message
 * @return WP_Error
 */
function snt_sn_posts_scope_error( $message ) {
	return new WP_Error( 'snt_posts_bad_scope', $message, array( 'status' => 422 ) );
}

/**
 * The scope='post_ids' path: a bounded, unpaginated fetch (mirrors
 * get-post-content's semantics exactly — "give me exactly these IDs").
 *
 * @param array $scope
 * @param bool  $include_content
 * @return array|WP_Error
 */
function snt_sn_posts_resolve_post_ids( $scope, $include_content, $fields = null, $statuses = null, $include_dossier = false, $dossier_days = 30, $include_surface_checks = false, $include_staged_changes = false ) {
	$ids = isset( $scope['post_ids'] ) ? array_values( array_unique( array_map( 'intval', (array) $scope['post_ids'] ) ) ) : array();
	if ( empty( $ids ) ) {
		return snt_sn_posts_scope_error( __( 'scope.kind "post_ids" requires a non-empty scope.post_ids array.', 'signal-and-noise-tools' ) );
	}
	if ( $include_content && count( $ids ) > SNT_CORPUS_MAX_CONTENT_IDS ) {
		return new WP_Error(
			'snt_posts_content_cap_exceeded',
			sprintf(
				/* translators: %d: maximum posts per include_content:true call. */
				__( 'include_content:true is capped at %d posts; this scope resolves to more. Narrow scope.post_ids instead of relying on pagination.', 'signal-and-noise-tools' ),
				SNT_CORPUS_MAX_CONTENT_IDS
			),
			array( 'status' => 422 )
		);
	}

	if ( $include_dossier && count( $ids ) > SNT_SN_POSTS_MAX_DOSSIER_IDS ) {
		return new WP_Error(
			'snt_posts_dossier_cap_exceeded',
			sprintf(
				/* translators: %d: maximum posts per include_dossier:true call. */
				__( 'include_dossier:true is capped at %d posts; this scope resolves to more. Narrow scope.post_ids — a dossier is several subsystem reads per post, so this cap rejects rather than truncating.', 'signal-and-noise-tools' ),
				SNT_SN_POSTS_MAX_DOSSIER_IDS
			),
			array( 'status' => 422 )
		);
	}

	if ( $include_staged_changes && count( $ids ) > SNT_SN_POSTS_MAX_DOSSIER_IDS ) {
		return snt_sn_posts_scope_error(
			sprintf(
				/* translators: %d: maximum posts per include_staged_changes:true call. */
				__( 'include_staged_changes:true is capped at %d posts, because it reads every revision of each. Narrow scope.post_ids.', 'signal-and-noise-tools' ),
				SNT_SN_POSTS_MAX_DOSSIER_IDS
			)
		);
	}

	$rows    = array();
	$missing  = array();
	$filtered = array(); // exists, but excluded by the status filter - NOT the same as missing
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( ! $post
			|| ! in_array( (string) ( $post->post_status ?? '' ), SNT_CORPUS_STATUSES, true )
			|| ! snt_corpus_post_type_allowed( (string) ( $post->post_type ?? '' ) ) ) {
			$missing[] = $id;
			continue;
		}
		// A post that EXISTS but does not match the status filter is not
		// "missing" - missing means unknown or trashed. Collapsing the two
		// would leave a caller unable to tell "no such id" from "that one is a
		// draft and you asked for future", which is the same one-slot-for-two-
		// states mistake this codebase keeps paying for.
		if ( null !== $statuses && ! in_array( (string) ( $post->post_status ?? '' ), $statuses, true ) ) {
			$filtered[] = (int) $id;
			continue;
		}
		$row = snt_sn_posts_attach_surfaces( snt_corpus_post_row( $post ), $include_surface_checks );
		if ( $include_content ) {
			$row['content'] = (string) ( $post->post_content ?? '' );
		}
		if ( $include_dossier ) {
			// v13.108.0: note-dossier absorbed as an opt-in FIELD, new alongside
			// old — signal-noise/note-dossier stays registered and untouched.
			// A dossier that cannot be composed is reported as an error block on
			// the row, never omitted and never a zero: a row silently missing its
			// dossier reads as "nothing to say", which is the one thing it is not.
			$dossier = snt_ability_note_dossier( array( 'post_id' => (int) $id, 'days' => (int) $dossier_days ) );
			$row['dossier'] = is_wp_error( $dossier )
				? array( 'error' => $dossier->get_error_code(), 'message' => $dossier->get_error_message() )
				: $dossier;
		}
		if ( $include_staged_changes ) {
			$row['staged_changes']      = snt_sn_apply_waiting_changes( (int) $id );
			$row['staged_meta_pending'] = snt_sn_apply_pending_staged_meta_for_post( (int) $id );
		}
		$rows[] = snt_sn_posts_project( $row, $fields );
	}

	return array(
		'ok'       => true,
		'posts'    => $rows,
		'count'    => count( $rows ),
		'missing'  => $missing,
		'filtered' => $filtered,
		'cursor'   => null,
		'has_more' => false,
	);
}

/**
 * The scope='all'|'post_type'|'modified_since' path. Core filters, orders and
 * pages; see snt_corpus_page().
 *
 * @param string $kind
 * @param array  $scope
 * @param bool   $include_content
 * @param int    $offset
 * @param int    $max
 * @return array|WP_Error
 */
function snt_sn_posts_resolve_walk( $kind, $scope, $include_content, $offset, $max, $fields = null, $statuses = null, $include_surface_checks = false ) {
	$post_type = isset( $scope['post_type'] ) && '' !== trim( (string) $scope['post_type'] ) ? (string) $scope['post_type'] : 'post';
	if ( 'post_type' === $kind && ( ! isset( $scope['post_type'] ) || '' === trim( (string) $scope['post_type'] ) ) ) {
		return snt_sn_posts_scope_error( __( 'scope.kind "post_type" requires a non-empty scope.post_type.', 'signal-and-noise-tools' ) );
	}
	if ( ! snt_corpus_post_type_allowed( $post_type ) ) {
		return snt_corpus_post_type_error(); // Reused verbatim from inc/corpus-inspect.php.
	}

	$since_ts = null;
	if ( 'modified_since' === $kind ) {
		$since_raw = isset( $scope['modified_since'] ) ? (string) $scope['modified_since'] : '';
		$since_ts  = '' !== $since_raw ? strtotime( $since_raw . ' UTC' ) : false;
		if ( false === $since_ts ) {
			return snt_sn_posts_scope_error( __( 'scope.kind "modified_since" requires a parseable scope.modified_since date/time string.', 'signal-and-noise-tools' ) );
		}
	}
	$found = snt_corpus_page( $post_type, $since_ts, null === $statuses ? SNT_CORPUS_STATUSES : $statuses, $offset, $max );
	$page  = $found['posts'];
	$total = $found['total'];

	if ( $include_content && $total > SNT_CORPUS_MAX_CONTENT_IDS ) {
		return new WP_Error(
			'snt_posts_content_cap_exceeded',
			sprintf(
				/* translators: 1: maximum posts per include_content:true call. 2: how many the scope actually resolved to. */
				__( 'include_content:true is capped at %1$d posts; this scope resolves to more (%2$d). Narrow the scope (e.g. scope.kind "post_ids") instead of relying on pagination.', 'signal-and-noise-tools' ),
				SNT_CORPUS_MAX_CONTENT_IDS,
				$total
			),
			array( 'status' => 422 )
		);
	}

	$rows = array();
	foreach ( $page as $p ) {
		$row = snt_sn_posts_attach_surfaces( snt_corpus_post_row( $p ), $include_surface_checks );
		if ( $include_content ) {
			$row['content'] = (string) ( $p->post_content ?? '' );
		}
		$rows[] = snt_sn_posts_project( $row, $fields );
	}

	$next_offset = $offset + count( $page );
	$has_more    = $next_offset < $total;

	return array(
		'ok'       => true,
		'posts'    => $rows,
		'count'    => count( $rows ),
		'missing'  => array(),
		'filtered' => array(), // only ever populated by the post_ids scope
		'cursor'   => $has_more ? snt_sn_posts_encode_cursor( $next_offset ) : null,
		'has_more' => $has_more,
	);
}

/**
 * Ability execute callback: signal-noise/sn-posts.
 *
 * @param array|null $input Validated (defensively, not schema-enforced — see
 *                          inc/corpus-inspect.php's siblings for the same
 *                          convention) against input_schema above.
 * @return array|WP_Error
 */
/**
 * The row keys sn-posts can return, derived from the row builder itself so the
 * two cannot drift. `content` is appended separately by the content paths and
 * is therefore selectable only when include_content is true.
 *
 * @return string[]
 */
function snt_sn_posts_field_names() {
	static $keys = null;
	if ( null === $keys ) {
		// Build one row from an empty post object: the SHAPE is what is wanted,
		// not the values. A hardcoded list here would be a second source of
		// truth that silently loses a key the day the row gains one.
		$probe = (object) array( 'ID' => 0 );
		$keys  = array_keys( snt_sn_posts_attach_surfaces( (array) snt_corpus_post_row( $probe ), false ) );
	}
	return $keys;
}

/**
 * Attach the search surfaces, on request their length checks, and the other
 * language's side to one row.
 * WP_Query primes the meta cache for a walk, so this costs no query per
 * row there; the bounded post_ids path pays at most one per post.
 *
 * @param array $row
 * @param bool  $include_checks
 * @return array
 */
function snt_sn_posts_attach_surfaces( array $row, $include_checks ) {
	foreach ( SNT_SN_POSTS_SURFACE_FIELDS as $field ) {
		$row[ $field ] = snt_surface_value( $row['post_id'], $field );
	}
	if ( $include_checks ) {
		$row['surface_checks'] = array(
			'meta_description' => snt_surface_length_check( 'meta_description', $row['meta_description'] ),
			'seo_title'        => snt_surface_length_check( 'seo_title', $row['seo_title'] ),
		);
	}
	// The other language: inc/abilities-spanish-notes-status.php.
	return function_exists( 'snt_spanish_row_fields' ) ? $row + snt_spanish_row_fields( $row['post_id'], $row['post_type'] ) : $row;
}

/**
 * Validate and normalize the `fields` selector.
 *
 * post_id is forced in. A caller asking for a narrower row still needs to know
 * which post each row IS; returning anonymous rows would be a smaller payload
 * and a worse answer.
 *
 * @param mixed $raw             The raw fields input.
 * @param bool  $include_content Whether content is available to select.
 * @return string[]|WP_Error|null Null when unset (return the full row).
 */
function snt_sn_posts_resolve_fields( $raw, $include_content, $include_dossier = false, $include_surface_checks = false, $include_staged_changes = false ) {
	if ( null === $raw || ( is_array( $raw ) && array() === $raw ) ) {
		return null; // unset - full row, unchanged behavior
	}
	if ( ! is_array( $raw ) ) {
		return new WP_Error( 'snt_posts_bad_fields', __( 'fields must be an array of row key names.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}

	$valid = snt_sn_posts_field_names();
	if ( $include_content ) {
		$valid[] = 'content';
	}
	if ( $include_dossier ) {
		$valid[] = 'dossier';
	}
	if ( $include_surface_checks ) {
		$valid[] = 'surface_checks';
	}
	if ( $include_staged_changes ) {
		array_push( $valid, 'staged_changes', 'staged_meta_pending' );
	}

	$out = array( 'post_id' );
	foreach ( $raw as $f ) {
		$f = (string) $f;
		if ( 'content' === $f && ! $include_content ) {
			return new WP_Error(
				'snt_posts_bad_fields',
				__( 'fields names "content", which is only available with include_content:true. Set that flag, or drop the field.', 'signal-and-noise-tools' ),
				array( 'status' => 422 )
			);
		}
		if ( 'surface_checks' === $f && ! $include_surface_checks ) {
			return new WP_Error(
				'snt_posts_bad_fields',
				__( 'fields names "surface_checks", which is only available with include_surface_checks:true. Set that flag, or drop the field.', 'signal-and-noise-tools' ),
				array( 'status' => 422 )
			);
		}
		if ( ! in_array( $f, $valid, true ) ) {
			return new WP_Error(
				'snt_posts_bad_fields',
				sprintf(
					/* translators: 1: the unknown field name, 2: comma-separated list of valid names. */
					__( 'fields names an unknown key "%1$s". Valid keys: %2$s.', 'signal-and-noise-tools' ),
					$f,
					implode( ', ', $valid )
				),
				array( 'status' => 422 )
			);
		}
		if ( ! in_array( $f, $out, true ) ) {
			$out[] = $f;
		}
	}
	return $out;
}

/**
 * Validate the `status` selector.
 *
 * @param mixed $raw
 * @return string[]|WP_Error|null Null when unset (all statuses).
 */
function snt_sn_posts_resolve_status( $raw ) {
	if ( null === $raw || ( is_array( $raw ) && array() === $raw ) ) {
		return null;
	}
	if ( ! is_array( $raw ) ) {
		return new WP_Error( 'snt_posts_bad_status', __( 'status must be an array of post statuses.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	$out = array();
	foreach ( $raw as $st ) {
		$st = (string) $st;
		if ( ! in_array( $st, SNT_CORPUS_STATUSES, true ) ) {
			return new WP_Error(
				'snt_posts_bad_status',
				sprintf(
					/* translators: 1: the unknown status, 2: comma-separated valid statuses. */
					__( 'status names an unknown value "%1$s". Valid: %2$s.', 'signal-and-noise-tools' ),
					$st,
					implode( ', ', SNT_CORPUS_STATUSES )
				),
				array( 'status' => 422 )
			);
		}
		if ( ! in_array( $st, $out, true ) ) {
			$out[] = $st;
		}
	}
	return $out;
}

/**
 * Project a row down to the selected fields, preserving the row's own key
 * order so output stays stable regardless of the order they were requested in.
 *
 * @param array         $row
 * @param string[]|null $fields
 * @return array
 */
function snt_sn_posts_project( array $row, $fields ) {
	if ( null === $fields ) {
		return $row;
	}
	$out = array();
	foreach ( $row as $k => $v ) {
		if ( in_array( $k, $fields, true ) ) {
			$out[ $k ] = $v;
		}
	}
	return $out;
}

function snt_ability_sn_posts( $input ) {
	$input = is_array( $input ) ? $input : array();
	$scope = is_array( $input['scope'] ?? null ) ? $input['scope'] : array();
	$kind  = isset( $scope['kind'] ) ? (string) $scope['kind'] : 'all';
	if ( ! in_array( $kind, array( 'all', 'post_ids', 'modified_since', 'post_type' ), true ) ) {
		return snt_sn_posts_scope_error( __( 'scope.kind must be one of: all, post_ids, modified_since, post_type.', 'signal-and-noise-tools' ) );
	}

	$include_content = ! empty( $input['include_content'] );
	$include_dossier = ! empty( $input['include_dossier'] );
	$dossier_days    = isset( $input['dossier_days'] ) && in_array( (int) $input['dossier_days'], array( 7, 30, 90 ), true )
		? (int) $input['dossier_days']
		: 30;
	$include_surface_checks = ! empty( $input['include_surface_checks'] );
	// The checks read thresholds owned by two later-loaded files; refuse by
	// name rather than grade against a missing constant.
	if ( $include_surface_checks && ( ! defined( 'SNT_SN_VALIDATE_META_DESC_SOFT_MIN' ) || ! defined( 'SN_HEALTH_SEARCH_TITLE_MAX' ) ) ) {
		return new WP_Error( 'snt_helper_unavailable', __( 'Surface check thresholds not loaded.', 'signal-and-noise-tools' ), array( 'status' => 500 ) );
	}

	// The dossier is a per-note deep read, so it is bound to a BOUNDED scope.
	// Refusing here names the fix; allowing it on a walk would invite a caller to
	// ask for it across the corpus and discover the cost as a timeout.
	if ( $include_dossier && 'post_ids' !== $kind ) {
		return snt_sn_posts_scope_error( __( 'include_dossier:true requires scope.kind "post_ids" — a dossier is several subsystem reads per post and is not available across a corpus walk.', 'signal-and-noise-tools' ) );
	}

	$include_staged_changes = ! empty( $input['include_staged_changes'] );
	if ( $include_staged_changes && 'post_ids' !== $kind ) {
		return snt_sn_posts_scope_error( __( 'include_staged_changes:true requires scope.kind "post_ids": it reads every revision of each post.', 'signal-and-noise-tools' ) );
	}

	$fields = snt_sn_posts_resolve_fields( $input['fields'] ?? null, $include_content, $include_dossier, $include_surface_checks, $include_staged_changes );
	if ( is_wp_error( $fields ) ) {
		return $fields;
	}
	$statuses = snt_sn_posts_resolve_status( $input['status'] ?? null );
	if ( is_wp_error( $statuses ) ) {
		return $statuses;
	}

	$offset = snt_sn_posts_decode_cursor( $input['cursor'] ?? null );
	if ( null === $offset ) {
		return new WP_Error( 'snt_posts_bad_cursor', __( 'cursor is malformed.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}

	$max = isset( $input['max'] ) && is_numeric( $input['max'] ) ? (int) $input['max'] : SNT_SN_POSTS_DEFAULT_MAX;
	$max = max( 1, min( $max, SNT_SN_POSTS_MAX_CAP ) ); // Clamp, never reject — only include_content's cap rejects.

	if ( 'post_ids' === $kind ) {
		return snt_sn_posts_resolve_post_ids( $scope, $include_content, $fields, $statuses, $include_dossier, $dossier_days, $include_surface_checks, $include_staged_changes );
	}
	return snt_sn_posts_resolve_walk( $kind, $scope, $include_content, $offset, $max, $fields, $statuses, $include_surface_checks );
}
