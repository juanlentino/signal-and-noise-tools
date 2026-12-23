<?php
/**
 * Signal & Noise Tools: the blocks an agent's write leaves as they are.
 *
 * A Scheduled block, and one hidden with WordPress's own setting, is on the page
 * at some times or never. The active-content refusal (active-content.php) asks
 * here which blocks of a post are held that way, what stands around them, and
 * whether each block marker has its pair. Built on core: WP_Block_Processor
 * finds the blocks.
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
 * The blocks of a body that a page shows at some times or never: one on a
 * schedule, and one hidden with WordPress's own setting. Each whole, as stored,
 * so a write leaves it as the owner saved it.
 *
 * @param string $body A post's content.
 * @return string[]
 */
function snt_sn_apply_held_blocks( $body ) {
	$held  = array();
	$block = preg_match( '~signal-noise/scheduled|blockVisibility|\\\\u~', $body ) ? new WP_Block_Processor( $body ) : null;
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
	return $held;
}

/**
 * What a body is made of besides its words and tags: each comment whole (a block
 * marker is one, and so are the More and page break marks) and each bracket with
 * what it holds, in their order. Two bodies with the same marks go through every
 * step WordPress takes before it reads the blocks in the same way.
 *
 * @param string $body A post's content.
 * @return string[]
 */
function snt_sn_apply_marks( $body ) {
	return preg_match_all( '~<!--.*?(?:-->|\z)|\[[^\[\]]*\]?|\]~s', $body, $marks ) === false ? array( $body ) : $marks[0];
}
