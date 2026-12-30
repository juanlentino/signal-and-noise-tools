<?php
/**
 * Signal & Noise Tools: the audio and video a feed attaches to a post.
 *
 * Core keeps the address of every audio and video file in a post's stored text
 * as an enclosure, and its RSS and Atom feeds print them. Here both follow
 * inc/public-text.php: an enclosure of a closed Scheduled block is not kept and
 * not printed, and core looks for it again when the block opens.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-text.php'; // sn_scheduled_visible_content().

/**
 * The addresses in a post's stored text that its page does not hold now, read
 * and written as core reads and writes an enclosure.
 *
 * @param WP_Post|object|null $post
 * @return string[]
 */
function sn_urls_off_the_page( $post ) {
	$body = (string) ( $post->post_content ?? '' );
	$seen = sn_scheduled_visible_content( $body );
	if ( $seen === $body ) {
		return array();
	}
	$urls = static fn( $text ) => array_map( 'strip_fragment_from_url', wp_extract_urls( $text ) );
	return array_diff( $urls( $body ), $urls( $seen ), array( '' ) );
}

/**
 * @param string[] $links   The addresses core is about to look at.
 * @param int      $post_id
 * @return string[]
 */
function sn_enclosure_links_on_the_page( $links, $post_id ) {
	$off = sn_urls_off_the_page( get_post( $post_id ) );
	return array_filter( (array) $links, static fn( $link ) => ! in_array( strip_fragment_from_url( $link ), $off, true ) );
}
add_filter( 'enclosure_links', 'sn_enclosure_links_on_the_page', 10, 2 );

/**
 * One enclosure of the feed item being printed. Core hands over the finished
 * tag, with the address in quotes and escaped.
 *
 * @param string $tag
 * @return string
 */
function sn_enclosure_tag_on_the_page( $tag ) {
	foreach ( sn_urls_off_the_page( get_post() ) as $url ) {
		if ( str_contains( (string) $tag, '"' . esc_url( $url ) . '"' ) && '' !== esc_url( $url ) ) {
			return '';
		}
	}
	return $tag;
}
add_filter( 'rss_enclosure', 'sn_enclosure_tag_on_the_page' );
add_filter( 'atom_enclosure', 'sn_enclosure_tag_on_the_page' );

/**
 * Ask core to look for the enclosures of a post whose Scheduled block has just
 * opened, the way it asks when a post is published (_publish_post_hook(), which
 * runs for posts and not for pages).
 *
 * @param int $post_id
 * @return void
 */
function sn_schedule_queue_enclosures( $post_id ) {
	if ( 'publish' !== get_post_status( $post_id ) || 'post' !== get_post_type( $post_id ) ) {
		return;
	}
	add_post_meta( $post_id, '_encloseme', '1', true );
	if ( ! wp_next_scheduled( 'do_pings' ) ) {
		wp_schedule_single_event( time(), 'do_pings' );
	}
}
