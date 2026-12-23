<?php
/**
 * Signal & Noise Tools: the active-content refusal for agent writes.
 *
 * sn_apply writes RAW markup (create_draft never runs kses, and a block edit
 * stores the caller's serialized blocks byte for byte). An agent credential
 * could therefore add a script, a frame or an inline handler that runs in
 * every reader's browser. So the post as stored is compared with the post as
 * the change would leave it, for every type that edits a body, and the text
 * fields of a change or a new draft are read whole. What the change adds is
 * refused by name, with the constructs found.
 *
 * @package SignalNoiseTools
 * @since 2026.10.26
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../surface-fields.php';
require_once __DIR__ . '/active-constructs.php';

/**
 * The active constructs a fragment carries, each name once.
 *
 * @param string $fragment Markup or prose the change adds.
 * @return string[] Construct names, e.g. array( '<script', 'onerror=' ). Empty when clean.
 */
function snt_sn_apply_active_constructs( $fragment ) {
	return array_values( array_unique( array_column( snt_sn_apply_active_found( $fragment ), 0 ) ) );
}

/**
 * The named 422 for a fragment that carries active content, or true.
 *
 * @param string $fragment What the change adds.
 * @param string $field    Where it came from, for the message (e.g. "payload.blocks").
 * @return true|WP_Error snt_sn_apply_active_content (422), data.constructs listing what was found.
 */
function snt_sn_apply_active_content_error( $fragment, $field ) {
	return snt_sn_apply_active_refusal( snt_sn_apply_active_constructs( $fragment ), $field );
}

/**
 * The named 422 when a splice into existing content ADDS active content, or true.
 *
 * A plain-prose replacement has no `<`, so the fragment check passes it, yet
 * spliced inside an attribute value (an alt, a title) a `"` closes the value
 * and the rest becomes attributes: `" onmouseover="alert(1)`. So the whole
 * post is read before and after the splice, and any construct that is new or
 * whose own text changed is refused. One the post already carried, word for
 * word, is not new.
 *
 * @param string $before The post content before the splice.
 * @param string $after  The post content after it.
 * @param string $field  Where the spliced text came from, for the message.
 * @return true|WP_Error snt_sn_apply_active_content (422), data.constructs listing what the splice added.
 */
function snt_sn_apply_splice_active_error( $before, $after, $field ) {
	$key_of = static function ( array $construct ) { return implode( "\0", $construct ); };
	$had    = array_count_values( array_map( $key_of, snt_sn_apply_active_in_body( $before ) ) );
	$added  = array();
	foreach ( snt_sn_apply_active_in_body( $after ) as $construct ) {
		$key         = $key_of( $construct );
		$had[ $key ] = ( $had[ $key ] ?? 0 ) - 1;
		if ( $had[ $key ] < 0 ) {
			$added[] = $construct[0];
		}
	}
	if ( snt_sn_apply_held_blocks( $before ) !== snt_sn_apply_held_blocks( $after ) ) {
		$added[] = 'a change to a scheduled or hidden block';
	}
	return snt_sn_apply_active_refusal( $added, $field . ' (as spliced into the post)' );
}

/**
 * The blocks of a body that a page shows at some times or never: one on a
 * schedule, and one hidden with WordPress's own setting. Each whole, as stored,
 * so a write leaves it as the owner saved it. It may stand somewhere else.
 *
 * @param string $body A post's content.
 * @return string[] Sorted.
 */
function snt_sn_apply_held_blocks( $body ) {
	$held  = array();
	$block = preg_match( '~signal-noise/scheduled|blockVisibility~', $body ) ? new WP_Block_Processor( $body ) : null;
	while ( $block && $block->next_delimiter() ) {
		$start    = $block->get_span()->start;
		$settings = $block->allocate_and_return_parsed_attributes() ?? array();
		if ( 'signal-noise/scheduled' !== $block->get_block_type() && ! isset( $settings['metadata']['blockVisibility'] ) ) {
			continue;
		}
		if ( WP_Block_Processor::OPENER === $block->get_delimiter_type() ) {
			$block->extract_full_block_and_advance(); // on to its own closer.
		}
		$span   = $block->get_span();
		$held[] = substr( $body, $start, ( $span ? $span->start + $span->length : strlen( $body ) ) - $start );
	}
	sort( $held );
	return $held;
}

/**
 * The named 422 for constructs found, each name once, or true when there are none.
 *
 * @param string[] $found Construct names.
 * @param string   $field Where they came from, for the message.
 * @return true|WP_Error
 */
function snt_sn_apply_active_refusal( array $found, $field ) {
	if ( array() === $found ) {
		return true;
	}
	$found = array_values( array_unique( $found ) );
	return new WP_Error(
		'snt_sn_apply_active_content',
		sprintf(
			/* translators: 1: payload field name, 2: comma-separated list of constructs such as "<script, onerror=". */
			__( '%1$s holds something an agent write may not add: %2$s. Agent writes never add or change scripts, frames, embeds, forms, event handlers, script URLs, custom CSS, or a style that sets a position. A block, a block setting, a shortcode, an element or an attribute outside the plain ones is refused too: the owner adds it in the editor. An id or an anchor is lowercase words joined by hyphens, and none of those the page keeps for itself. Every tag they add ends with its own >, and a < in prose, or a < or > in an attribute, is written &lt; or &gt;. To show a shortcode or an address as text in a paragraph, write [ as &#91; and // as &#47;&#47;.', 'signal-and-noise-tools' ),
			$field,
			implode( ', ', $found )
		),
		array(
			'status'     => 422,
			'constructs' => $found,
		)
	);
}

/**
 * Gate 2's active-content findings for every change that edits a body or sets a
 * text field: the post as stored against the post as the change would leave it.
 * The dispatcher calls it once, so every such type is held to it on the dry run
 * and before the write. A new draft and the roadmap board each have their own
 * reading (create-draft.php, roadmap-board.php).
 *
 * @param array       $gate2       Gate-2 result, extended in place.
 * @param array       $resolved    Output of snt_sn_apply_resolve_target().
 * @param string|null $new_content Gate 1's proposed body; null for a type that has none.
 * @param array       $payload     The change's payload: each text field is read as sent, then as core stores plain text.
 */
function snt_sn_apply_active_content_gate( array &$gate2, array $resolved, $new_content, array $payload = array() ) {
	$post = get_post( (int) ( $resolved['post_id'] ?? $resolved['attachment_id'] ?? 0 ) );
	if ( ! $post ) {
		return;
	}
	$read   = array( snt_sn_apply_splice_active_error( (string) $post->post_content, (string) $new_content, 'change.payload' ) );
	$fields = array( 'excerpt' => 1, 'text' => 1, 'alt_text' => 1 ) + snt_surface_meta_keys();
	foreach ( array_intersect_key( array_filter( $payload, 'is_string' ), $fields ) as $field => $sent ) {
		// A page prints an excerpt as markup. The others are plain words, where a < is a <.
		$check  = 'excerpt' === $field
			? static fn( $text ) => snt_sn_apply_splice_active_error( (string) $post->post_excerpt, $text, 'change.payload.excerpt' )
			: static fn( $text ) => snt_sn_apply_active_refusal( array_column( snt_sn_apply_active_text( $text ), 0 ), "change.payload.$field" );
		$active = $check( $sent );
		$read[] = is_wp_error( $active ) ? $active : $check( sanitize_textarea_field( $sent ) );
	}
	foreach ( array_filter( $read, 'is_wp_error' ) as $active ) {
		$gate2['checks'][]   = 'active_content';
		$gate2['findings'][] = snt_sn_validate_finding( 'active_content', 'active_content', 'error', $active->get_error_message(), implode( ', ', $active->get_error_data()['constructs'] ), null, array(), 'active_content' );
	}
}
