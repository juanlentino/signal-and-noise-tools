<?php
/**
 * Signal & Noise Tools: what a stranger may read of a post now.
 *
 * Two questions, asked by everything that reads a post's stored text and
 * prints it, signs it or indexes it for people who are not signed in:
 *
 *   sn_post_text_is_public()         is the text of this post public at all?
 *   sn_scheduled_visible_content()   which part of its body is on the page now?
 *
 * Both read what is stored, never the reader: the edge keeps one copy of a page
 * for everybody, so an answer cannot depend on one visitor's password cookie.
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
 * A stored body as the page holds it now: a Scheduled block whose window is
 * closed is cut out whole, with everything nested in it, and an open one loses
 * only its two delimiters, because the page adds no wrapper either.
 *
 * Core's WP_Block_Processor finds the blocks, as it does for the page itself.
 * Every other byte is returned as stored: nothing is parsed and written again,
 * and a body without a Scheduled block comes back identical.
 *
 * @param string $content Stored block markup (post_content).
 * @return string
 */
function sn_scheduled_visible_content( $content ) {
	$content = (string) $content;
	if ( false === strpos( $content, 'signal-noise/scheduled' ) ) {
		return $content;
	}
	$out   = '';
	$kept  = 0;
	$block = new WP_Block_Processor( $content );
	while ( $block->next_delimiter( 'signal-noise/scheduled' ) ) {
		$span = $block->get_span();
		$out .= substr( $content, $kept, $span->start - $kept );
		if ( WP_Block_Processor::OPENER === $block->get_delimiter_type() && ! sn_scheduled_block_is_open( $block->allocate_and_return_parsed_attributes() ?? array() ) ) {
			$block->extract_full_block_and_advance(); // closed: on to its own closer.
			$span = $block->get_span();
		}
		$kept = $span ? $span->start + $span->length : strlen( $content ); // no closer: core closes it at the end.
	}
	return $out . substr( $content, $kept );
}
