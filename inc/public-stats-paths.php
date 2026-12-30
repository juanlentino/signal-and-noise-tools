<?php
/**
 * Signal & Noise Tools: the pages "Most read" on /stats may name.
 *
 * The address a visitor asked for is never printed. It is looked up in this map,
 * and the page's own path stands in the list: the home page, the archives,
 * published notes and pages with no password, and tag archives. An address that
 * leads to one of them now, by a rename, a merged tag or a redirect, counts for
 * that page. A page the owner hides from search, or a translation not yet
 * read, is named here no more than in the live list. An address that reads as a
 * code (link-codes.php) is never in this map, so no code, and no number of one,
 * reaches a public page.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every address that counts for one of those pages, in lowercase, with the
 * page's own path.
 *
 * @return array<string,string>
 */
function sn_public_stats_own_paths() {
	$own = array();
	foreach ( array_keys( snt_arows_real_paths() ) as $path ) {
		$own[ strtolower( $path ) ] = $path;
	}
	$path_of = static fn( $url ) => sn_analytics_canonical_path( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
	$public  = array( 'post_type' => array( 'post', 'page', 'sn_note_es' ), 'post_status' => 'publish', 'posts_per_page' => -1, 'no_found_rows' => true, 'update_post_term_cache' => false );
	$hidden  = get_posts( $public + array( 'meta_key' => '_sn_noindex', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- once an hour, with the payload.
	$unread  = array_filter( get_posts( array( 'post_type' => array( 'page', 'sn_note_es' ) ) + $public ), static fn( $p ) => function_exists( 'sn_note_es_is_unread' ) ? sn_note_es_is_unread( $p->ID ) : 'sn_note_es' === get_post_type( $p->ID ) && ! sn_note_es_is_read( $p->ID ) );
	foreach ( array_merge( $hidden, $unread, get_posts( $public + array( 'has_password' => true ) ) ) as $post ) {
		$own[ strtolower( $path_of( get_permalink( $post ) ) ) ] = ''; // its address is its own, and counts for no other page.
	}
	$before = array();
	foreach ( get_posts( $public + array( 'meta_key' => '_wp_old_slug' ) ) as $post ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- as above.
		$now = $path_of( get_permalink( $post ) );
		foreach ( (array) get_post_meta( $post->ID, '_wp_old_slug' ) as $slug ) {
			$before[ rtrim( dirname( $now ), '/' ) . '/' . $slug ] = $now;
		}
	}
	foreach ( (array) get_option( 'sn_tag_redirects', array() ) as $merged => $kept ) { // tag-consolidation-redirects.php: slug => the slug it was merged into.
		$link = get_term_link( (string) $kept, 'post_tag' );
		if ( is_string( $link ) ) {
			$before[ dirname( $path_of( $link ) ) . '/' . $merged ] = $path_of( $link );
		}
	}
	$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( function_exists( 'sn_redirects_all' ) ? array_keys( sn_redirects_all() ) : array() as $from ) {
		$to  = (string) ( sn_redirect_target( $from )['to'] ?? '' ); // where a visitor is sent: maybe to another site, or to /?p=1.
		$now = $path_of( $to ) ?: '/'; // the bare site address is the home page.
		if ( 0 !== strcasecmp( $home, (string) wp_parse_url( $to, PHP_URL_HOST ) ) ) {
			unset( $before[ $from ] ); // an old name too.
		} elseif ( '/' !== $now || ! wp_parse_url( $to, PHP_URL_QUERY ) ) {
			$before[ $from ] = $now;
		}
	}
	do { // once more while a redirect to a redirect finds its page.
		$known = count( $own );
		foreach ( $before as $from => $now ) {
			if ( isset( $own[ strtolower( $now ) ] ) ) {
				$own += array( strtolower( $from ) => $own[ strtolower( $now ) ] );
			}
		}
	} while ( count( $own ) > $known );
	return array_filter( $own, static fn( $path, $from ) => '' !== $path && '' === sn_link_code_from_path( $from ) . sn_link_code_from_path( $path ), ARRAY_FILTER_USE_BOTH );
}
