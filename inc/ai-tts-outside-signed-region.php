<?php
/**
 * Signal & Noise Tools: the official AI plugin's Text to Speech player sits
 * outside the signed region.
 *
 * Text to Speech (feature id `text-to-speech`) prints a "Listen to this post"
 * audio player on singular views by PREPENDING it to `the_content`, at the
 * default priority 10 (read at the AI plugin 1.6.0:
 * includes/Experiments/Text_To_Speech/Text_To_Speech.php, lines 68 and 268 to
 * 315). Whatever goes through `the_content` lands inside the post-content
 * element, and that element is the region the public ledger's checker compares
 * with the signed text: MailPoet's slide-in form, appended the same way, failed
 * the public check on all 50 notes on 2026-10-02 with every signature intact.
 * That is why this feature was locked off on 2026-11-06.
 *
 * Since 2026-12-16 it is protected in place and the lock is gone
 * (inc/ai-ai-dedupe.php). The AI plugin's callback still runs and still builds
 * its own player. Its own `wpai_tts_player_markup` filter is where the markup
 * is taken, so `the_content` carries the note and nothing else, and the same
 * markup is printed as a sibling immediately BEFORE the post-content element:
 * the mechanism the "Cited by" aside uses (inc/citations-render.php,
 * sn_cit_render_after_content), on the other side of the element. Reading and
 * focus order: title, player, note. The AI plugin's own description says
 * "above the post", and it still is.
 *
 * Every singular view is treated alike, signed or not, so a page that is
 * signed later is already covered.
 *
 * The player is only taken while a post-content block is being rendered: the
 * hold is armed on `pre_render_block` for that block and disarmed when the
 * block's own filter runs. It is a count, not a flag: a post-content block for
 * another post inside the note's own content (a query loop) arms and disarms
 * while the note's block is still open. Anywhere else `the_content` runs in the main loop
 * (a note's own content feed, /<note>/feed/?withoutcomments=1, is one), there
 * is no element to place the player by, so the AI plugin's output stands as it
 * wrote it. The same holds on a theme without blocks.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Take the player out of `the_content` and keep it for the post-content block.
 *
 * @param mixed $player  The AI plugin's player markup.
 * @param int   $post_id The post it plays.
 * @return mixed '' when the player is held, else what came in.
 */
function snt_tts_hold_player( $player, $post_id = 0 ) {
	if ( empty( $GLOBALS['snt_tts_armed'] ) || ! is_string( $player ) || '' === $player || (int) $post_id <= 0 ) {
		return $player;
	}
	$GLOBALS['snt_tts_held'] = array( (int) $post_id, $player );
	return '';
}

/**
 * Print the held player before the post-content element of the note it plays.
 *
 * @param string $html     The rendered core/post-content block.
 * @param array  $block    The parsed block (unused).
 * @param object $instance The WP_Block, for the post it renders.
 * @return string
 */
function snt_tts_place_player( $html, $block = array(), $instance = null ) {
	$GLOBALS['snt_tts_armed'] = max( 0, (int) ( $GLOBALS['snt_tts_armed'] ?? 0 ) - 1 );
	$held = $GLOBALS['snt_tts_held'] ?? null;
	if ( ! is_array( $held ) || sn_cit_block_queried_post_id( $instance ) !== $held[0] ) {
		return $html;
	}
	unset( $GLOBALS['snt_tts_held'] );
	return $held[1] . $html;
}

/**
 * Arm the hold for one post-content block. Not when another filter has already
 * answered for the block: core then skips the block's own filters, and nothing
 * would disarm it.
 *
 * @param string|null $pre   A short-circuit render, or null.
 * @param array       $block The parsed block.
 * @return string|null
 */
function snt_tts_arm_hold( $pre, $block = array() ) {
	if ( null === $pre && 'core/post-content' === ( $block['blockName'] ?? '' ) ) {
		$GLOBALS['snt_tts_armed'] = (int) ( $GLOBALS['snt_tts_armed'] ?? 0 ) + 1;
	}
	return $pre;
}
add_filter( 'pre_render_block', 'snt_tts_arm_hold', PHP_INT_MAX, 2 );

// Last on both: the hold sees the markup after any other filter has shaped it,
// and the player is added after every filter that reads the element's own tag.
add_filter( 'wpai_tts_player_markup', 'snt_tts_hold_player', PHP_INT_MAX, 2 );
add_filter( 'render_block_core/post-content', 'snt_tts_place_player', PHP_INT_MAX, 3 );
