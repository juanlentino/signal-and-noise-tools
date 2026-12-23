<?php
/**
 * Signal & Noise Tools: what an agent's write asks about the blocks of a post.
 *
 * The active-content refusal (active-content.php) asks here whether a post holds
 * a block that a page shows at some times or never, and whether each block
 * marker has its pair. Built on core: WP_Block_Processor finds the blocks.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/block-delimiters.php';

/**
 * Whether every block marker of a body has its pair, in the whole body and on
 * each page that WordPress makes of it at its page breaks.
 *
 * @param string $body A post's content.
 * @return bool
 */
function snt_sn_apply_blocks_paired( $body ) {
	$pages = explode( '<!--nextpage-->', str_replace( array( '<!-- wp:nextpage -->', '<!-- /wp:nextpage -->' ), '', $body ) ); // As core splits them.
	return ! in_array( null, array_map( 'snt_sn_apply_block_span_tree', array( $body, ...$pages ) ), true );
}

/**
 * Whether a body holds a block that a page shows at some times or never: one on
 * a schedule, or one hidden with WordPress's own setting.
 *
 * @param string $body A post's content.
 * @return bool
 */
function snt_sn_apply_holds_timed_block( $body ) {
	$block = preg_match( '~signal-noise/scheduled|blockVisibility|\\\\u~', $body ) ? new WP_Block_Processor( $body ) : null;
	while ( $block && $block->next_delimiter() ) {
		$settings = $block->allocate_and_return_parsed_attributes() ?? array();
		if ( 'signal-noise/scheduled' === $block->get_block_type() || isset( $settings['metadata']['blockVisibility'] ) ) {
			return true;
		}
	}
	return false;
}
