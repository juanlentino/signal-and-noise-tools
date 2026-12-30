<?php
/**
 * Signal & Noise Tools: what a stranger may read of a post now.
 *
 * Two questions, asked by everything that reads a post's stored text and
 * prints it, signs it or indexes it for people who are not signed in:
 *
 *   sn_post_text_is_public()         is the text of this post public at all?
 *   sn_scheduled_visible_content()   which part of its body is on the page now:
 *                                    no hidden block, no closed Scheduled one.
 *
 * Both read what is stored, never the reader: the edge keeps one copy of a page
 * for everybody, so an answer cannot depend on one visitor's password cookie.
 *
 * The AI text reader, snt_ai_extract_post_text(), and several suggestions ask a
 * third one before a post's text goes in a prompt:
 *
 *   sn_post_has_password()           has this post a password, or the post that
 *                                    this revision belongs to?
 *
 * A title is another matter. WordPress shows the title of a post with a
 * password, so ask is_post_publicly_viewable() before printing one.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/schedule-engine-query-parts.php'; // sn_schedule_is_open().

/**
 * Whether a post's text is public: published, and without a password.
 *
 * @param WP_Post|object|null $post
 * @return bool
 */
function sn_post_text_is_public( $post ) {
	return is_object( $post )
		&& 'publish' === (string) ( $post->post_status ?? '' )
		&& '' === (string) ( $post->post_password ?? '' );
}

/**
 * Whether a post has a password. A revision or an autosave has an empty
 * password field of its own, so the post it belongs to decides; when that post
 * is gone, the answer is yes. Asked before a post's text goes in a prompt.
 *
 * @param WP_Post|object $post
 * @return bool
 */
function sn_post_has_password( $post ) {
	if ( 'revision' === ( $post->post_type ?? '' ) ) {
		$post = $post->post_parent ? get_post( (int) $post->post_parent ) : null; // get_post( 0 ) is the page's own post.
	}
	return ! $post || '' !== (string) ( $post->post_password ?? '' );
}

/**
 * Whether a Scheduled block's window is open now. The block's render callback
 * and sn_scheduled_visible_content() both ask here, so the page and every
 * other reader of the body give one answer.
 *
 * A date is read only when it is a string, as the block's metadata declares it:
 * core drops an attribute of another type before the block renders. It is
 * trimmed, because strtotime( ' UTC' ) is the current time and a blank date
 * means no limit on that side.
 *
 * @param array $attrs The block's attributes: from, until (UTC, `Y-m-d H:i:s`).
 * @return bool
 */
function sn_scheduled_block_is_open( array $attrs ) {
	$from  = is_string( $attrs['from'] ?? null ) ? trim( $attrs['from'] ) : '';
	$until = is_string( $attrs['until'] ?? null ) ? trim( $attrs['until'] ) : '';
	return sn_schedule_is_open( $from, $until, (int) current_time( 'timestamp', true ) ); // UTC, the zone the dates are stored in.
}

/**
 * Whether core prints nothing for a block because its author hides it with the
 * editor's own setting. Core decides it the same way for every type it knows
 * (wp_render_block_visibility_support()). A block that is hidden only on some
 * screen sizes is in the page source, so it is not hidden here.
 *
 * @param string $name  Block type, namespace included.
 * @param array  $attrs The block's attributes.
 * @return bool
 */
function sn_block_is_hidden( $name, array $attrs ) {
	return false === ( $attrs['metadata']['blockVisibility'] ?? null )
		&& WP_Block_Type_Registry::get_instance()->is_registered( $name );
}

/**
 * A stored body as the page holds it now: a hidden block, and a Scheduled block
 * whose window is closed, are cut out whole, with everything nested in them. An
 * open Scheduled block loses only its two delimiters, because the page adds no
 * wrapper either.
 *
 * Core's WP_Block_Processor finds the blocks, as it does for the page itself.
 * Every other byte is returned as stored: nothing is parsed and written again,
 * and a body without such a block comes back identical.
 *
 * @param string $content   Stored block markup (post_content).
 * @param bool   $keep_open Leave an open Scheduled block its two delimiters, for a copy that is stored and has to close on the same date.
 * @return string
 */
function sn_scheduled_visible_content( $content, $keep_open = false ) {
	$content = (string) $content;
	if ( ! preg_match( '~signal-noise/scheduled|blockVisibility|\\\\u~', $content ) ) { // \u: JSON may write any letter of the setting's name that way.
		return $content;
	}
	$out   = '';
	$kept  = 0;
	$open  = 0;
	$block = new WP_Block_Processor( $content );
	while ( $block->next_delimiter() ) {
		$type = $block->get_delimiter_type();
		if ( WP_Block_Processor::CLOSER === $type && 0 === $open ) {
			break; // it closes nothing: core prints the rest of the body as it stands.
		}
		$name      = (string) $block->get_block_type();
		$attrs     = $block->allocate_and_return_parsed_attributes() ?? array();
		$opener    = WP_Block_Processor::OPENER === $type;
		$scheduled = 'signal-noise/scheduled' === $name;
		$cut       = sn_block_is_hidden( $name, $attrs ) || ( $scheduled && $opener && ! sn_scheduled_block_is_open( $attrs ) );
		$span      = $block->get_span();
		if ( $cut || ( $scheduled && ! $keep_open ) ) {
			$out .= substr( $content, $kept, $span->start - $kept );
			if ( $cut && $opener ) {
				$block->extract_full_block_and_advance(); // on to its own closer.
				$span = $block->get_span();
			}
			$kept = $span ? $span->start + $span->length : strlen( $content ); // no closer: core closes it at the end.
		}
		$open += WP_Block_Processor::CLOSER === $type ? -1 : (int) ( $opener && ! $cut );
	}
	return $out . substr( $content, $kept );
}
