<?php
/**
 * Signal & Noise Tools: the sitemap of the tags in Spanish. Core lists a tag at
 * its English address, so its Spanish one has a provider of its own. Loaded by
 * inc/bilingual-routes-head.php when core sets its sitemaps up.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tags with enough notes read in Spanish (sn_lang_tag_is_ready()). */
class SN_Sitemap_Spanish_Tags extends WP_Sitemaps_Provider {

	/** Core reads both. */
	public function __construct() {
		$this->name        = 'etiquetas';
		$this->object_type = 'term';
	}

	/**
	 * One page holds them all.
	 *
	 * ponytail: core's limit is 2000 addresses a page; cut it in pages if the tags ever get near.
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Unused.
	 * @return array<int,array{loc:string}>
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		$tags = 1 === (int) $page_num && sn_lang_pages_ready() ? get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => true ) ) : array();
		$tags = is_array( $tags ) ? array_filter( $tags, 'sn_lang_tag_is_ready' ) : array();
		return array_values( array_map( static fn( $tag ) => array( 'loc' => sn_lang_tag_url( $tag ) ), $tags ) );
	}

	/**
	 * @param string $object_subtype Unused.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		return $this->get_url_list( 1 ) ? 1 : 0;
	}
}
