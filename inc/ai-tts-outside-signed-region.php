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
 * ponytail: on a theme without blocks nothing is moved, because there is no
 * post-content block to place the player by (the "Cited by" aside has the same
 * limit). On a block theme a template that runs `the_content` in the main loop
 * and has no post-content block would show no player; give the hold a window
 * (pre_render_block to this filter) if a template like that ever exists.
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
	if ( ! is_string( $player ) || '' === $player || (int) $post_id <= 0 || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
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
	$held = $GLOBALS['snt_tts_held'] ?? null;
	if ( ! is_array( $held ) || sn_cit_block_queried_post_id( $instance ) !== $held[0] ) {
		return $html;
	}
	unset( $GLOBALS['snt_tts_held'] );
	return $held[1] . $html;
}

// Last on both: the hold sees the markup after any other filter has shaped it,
// and the player is added after every filter that reads the element's own tag.
add_filter( 'wpai_tts_player_markup', 'snt_tts_hold_player', PHP_INT_MAX, 2 );
add_filter( 'render_block_core/post-content', 'snt_tts_place_player', PHP_INT_MAX, 3 );
