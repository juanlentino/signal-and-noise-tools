<?php
/**
 * Signal & Noise Tools: the feed of the notes in Spanish, /notas/feed/. The
 * published ones, newest first, each with its title, its summary and its link.
 * The feed's own title, description, language and address are the Spanish
 * list's. It asks search engines not to list it, as every feed here does
 * (seo-noindex-parts.php).
 *
 * Loaded by inc/bilingual.php. The address itself: bilingual-routes.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Is this request the feed of the notes in Spanish? */
function sn_lang_is_feed(): bool {
	return 'feed' === sn_lang_route() && is_feed();
}

add_filter( 'get_wp_title_rss', static fn( $title ) => sn_lang_is_feed() ? 'Notas | ' . get_bloginfo( 'name' ) : $title );
add_filter( 'option_rss_use_excerpt', static fn( $value ) => sn_lang_is_feed() ? 1 : $value );
add_filter( 'sn_websub_hub', static fn( $hub ) => sn_lang_is_feed() ? '' : $hub ); // Only a note in English tells the hub (websub.php), so this feed names none.

/**
 * get_bloginfo_rss: what the feed says about itself.
 *
 * @param string $info The site's own value.
 * @param string $show Which one.
 * @return string
 */
function sn_lang_feed_info( $info, $show ) {
	if ( ! in_array( $show, array( 'description', 'language', 'url' ), true ) || ! sn_lang_is_feed() ) {
		return $info;
	}
	if ( 'language' === $show ) {
		return SN_LANG_ES_TAG;
	}
	$list = 'description' === $show ? get_page_by_path( SN_NOTE_ES_SLUG ) : null;
	return 'url' === $show ? home_url( '/' . SN_NOTE_ES_SLUG . '/' ) : esc_html( $list ? (string) get_post_meta( $list->ID, '_sn_meta_description', true ) : '' );
}
add_filter( 'get_bloginfo_rss', 'sn_lang_feed_info', 10, 2 );
