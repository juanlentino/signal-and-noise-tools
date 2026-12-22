<?php
/**
 * Signal & Noise Tools: the active-content refusal for agent writes.
 *
 * sn_apply writes RAW markup (create_draft never runs kses, and a block edit
 * stores the caller's serialized blocks byte for byte). An agent credential
 * could therefore add a script, a frame or an inline handler that runs in
 * every reader's browser. So the post as stored is compared with the post as
 * the change would leave it, for every type that edits a body, and the title,
 * text and excerpt of a new draft are read whole. What the change adds is
 * refused by name, with the constructs found.
 *
 * @package SignalNoiseTools
 * @since 2026.10.26
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
 * word, never blocks an unrelated edit.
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
	return snt_sn_apply_active_refusal( array_values( array_unique( $added ) ), $field . ' (as spliced into the post)' );
}

/**
 * The named 422 for constructs found, or true when there are none.
 *
 * @param string[] $found Construct names.
 * @param string   $field Where they came from, for the message.
 * @return true|WP_Error
 */
function snt_sn_apply_active_refusal( array $found, $field ) {
	if ( array() === $found ) {
		return true;
	}
	return new WP_Error(
		'snt_sn_apply_active_content',
		sprintf(
			/* translators: 1: payload field name, 2: comma-separated list of constructs such as "<script, onerror=". */
			__( '%1$s holds something an agent write may not add: %2$s. Agent writes never add or change scripts, frames, embeds, forms, event handlers, script URLs, custom CSS, or a style that sets a position. An element a post does not usually hold is refused too: add it in the editor. Every tag they add is closed, and a < in prose, or a < or > in an attribute, is written &lt; or &gt;. To show a shortcode or an address as text, write [ as &#91; and // as &#47;&#47;.', 'signal-and-noise-tools' ),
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
 * Gate 2's active-content finding for every change that edits a body or sets an
 * excerpt: the post as stored against the post as the change would leave it. The
 * dispatcher calls it once, so every such type is held to it on the dry run and
 * before the write.
 *
 * @param array       $gate2       Gate-2 result, extended in place.
 * @param array       $resolved    Output of snt_sn_apply_resolve_target().
 * @param string|null $new_content Gate 1's proposed body; null for a type that has none.
 * @param string|null $new_excerpt The excerpt the change sets; null when it sets none.
 */
function snt_sn_apply_active_content_gate( array &$gate2, array $resolved, $new_content, $new_excerpt = null ) {
	$new  = array_filter( array( 'post_content' => $new_content, 'post_excerpt' => $new_excerpt ), 'is_string' );
	$post = array() === $new ? null : get_post( (int) ( $resolved['post_id'] ?? 0 ) );
	foreach ( $post ? $new : array() as $field => $text ) {
		$active = snt_sn_apply_splice_active_error( (string) $post->$field, $text, 'post_excerpt' === $field ? 'change.payload.excerpt' : 'change.payload' );
		if ( ! is_wp_error( $active ) ) {
			continue;
		}
		$gate2['checks'][]   = 'active_content';
		$gate2['findings'][] = snt_sn_validate_finding( 'active_content', 'active_content', 'error', $active->get_error_message(), implode( ', ', $active->get_error_data()['constructs'] ), null, array(), 'active_content' );
	}
}
