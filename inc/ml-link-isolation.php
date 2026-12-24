<?php
/**
 * Signal & Noise: the link graph (ML pipeline #8).
 *
 * How many published notes and pages link to each other: where one href
 * points (snt_ml_link_target_path()) and the links in and out of every post
 * (snt_ml_link_graph()). inc/ml-link-graph-paths.php reads it by path.
 *
 * Related but different neighbours, so nobody rebuilds one of these by accident:
 *   - link-candidates  suggests links to ADD from one post (outbound, per-post).
 *   - unlinked_mentions finds one note naming another without linking it (pairs).
 *   - this            counts the links that exist, across the WHOLE graph.
 *
 * No new model, no network, no hooks.
 *
 * @package SignalNoiseTools
 * @since 10.83.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 2026-10-22: the path half of the graph (pages as nodes), split out for the line cap.
require_once __DIR__ . '/ml-link-graph-paths.php';

/**
 * The internal path an href points at, in lookup form (lowercased join key),
 * or '' when it points nowhere of ours. snt_ml_link_graph() matches a row
 * that carries a path by this whole path, and a row without one by its slug.
 *
 * THE WHOLE CORRECTNESS STORY LIVES HERE. `/notes/foo/`, `/notes/foo`,
 * `https://juanlentino.com/notes/foo/?utm=x#s` and the protocol-relative form
 * are one target. Too strict and every note reads as isolated; too loose and
 * none does. Both failures are silent, which is why this is a separate, pure,
 * directly-tested function rather than a regex inline in the walk.
 *
 * The slug is the final path SEGMENT, never `/notes/` plus the slug: the
 * permalink base is a site setting, and hardcoding it would make the whole
 * measure wrong the day that changes, and quietly.
 *
 * @param string $href     Raw href attribute value.
 * @param string $our_host Site host; defaults to home_url()'s.
 * @return string Lowercased path, or '' for external / root / unusable hrefs.
 */
function snt_ml_link_target_path( $href, $our_host = null ) {
	$href = trim( (string) $href );
	if ( '' === $href ) {
		return '';
	}
	// A bare fragment is a same-page jump, never a link to another note.
	if ( '#' === $href[0] ) {
		return '';
	}
	// Non-navigational schemes: mailto:, tel:, javascript:, data: …
	if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) && ! preg_match( '#^https?://#i', $href ) ) {
		return '';
	}

	if ( null === $our_host ) {
		$our_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}
	$our_host = strtolower( ltrim( (string) $our_host, '.' ) );

	// Protocol-relative (//host/path) — give parse_url a scheme to work with.
	$candidate = ( 0 === strpos( $href, '//' ) ) ? 'https:' . $href : $href;

	if ( preg_match( '#^https?://#i', $candidate ) ) {
		$host = strtolower( (string) wp_parse_url( $candidate, PHP_URL_HOST ) );
		if ( '' === $host || $host !== $our_host ) {
			return ''; // A different host is not our corpus, whatever its path says.
		}
		$path = (string) wp_parse_url( $candidate, PHP_URL_PATH );
	} else {
		// Relative. Strip query/fragment by hand: parse_url on a bare path is
		// fine, but this keeps the two branches obviously identical.
		$path = (string) preg_replace( '/[?#].*$/', '', $candidate );
	}

	$path = trim( (string) $path, '/' );
	if ( '' === $path ) {
		return ''; // The site root is not a note.
	}
	return snt_ml_path_key( '/' . $path );
}

/**
 * The link graph over published notes. PURE over post objects (v13.65.0):
 * slug => {post_id, title, slug, status, inbound, outbound, linked_from}.
 *
 * A target is counted ONCE per source (two links from one note are one
 * edge), self-links are not reachability, and a link to anything that is
 * not a published note is not an edge. It answers "how many notes link to
 * THIS one" for the coverage and disagreement readers.
 *
 * @param array  $posts WP_Post-like objects (ID, post_name, post_title, post_status, post_content).
 * @param string $host  The site host.
 * @return array<string,array>
 */
function snt_ml_link_graph( $posts, $host ) {
	$rows    = array();
	$bodies  = array();
	$by_path = array(); // lookup path => row key, for rows that carry `sn_path`.
	$by_slug = array(); // slug => row key, for rows that do not (notes, as before).
	foreach ( (array) $posts as $post ) {
		$slug = strtolower( (string) ( $post->post_name ?? '' ) );
		$path = (string) ( $post->sn_path ?? '' );
		$key  = '' !== $path ? $path : $slug;
		if ( '' === $key || isset( $rows[ $key ] ) ) {
			continue; // No address, no target; a duplicate address is one node.
		}
		$rows[ $key ] = array(
			'post_id'     => (int) $post->ID,
			'title'       => (string) ( $post->post_title ?? '' ),
			'slug'        => $slug,
			'status'      => (string) ( $post->post_status ?? '' ),
			'post_type'   => (string) ( $post->post_type ?? 'post' ),
			'inbound'     => 0,
			'outbound'    => 0,
			'linked_from' => array(),
		);
		if ( '' !== $path ) {
			$by_path[ snt_ml_path_key( $path ) ] = $key;
		} else {
			$by_slug[ $slug ] = $key;
		}
		// 2026-10-22: rendered outbound paths when the caller has them (sn_out_paths).
		$bodies[ $key ] = is_array( $post->sn_out_paths ?? null ) ? $post->sn_out_paths : snt_ml_outbound_paths( (string) ( $post->post_content ?? '' ), $host );
	}
	foreach ( $bodies as $source => $targets ) {
		$seen = array();
		foreach ( $targets as $target_path ) {
			$parts  = explode( '/', $target_path );
			$target = $by_path[ $target_path ] ?? ( $by_slug[ (string) end( $parts ) ] ?? null );
			if ( null === $target || $target === $source || isset( $seen[ $target ] ) ) {
				continue;
			}
			$seen[ $target ] = true;
			++$rows[ $target ]['inbound'];
			++$rows[ $source ]['outbound'];
			$rows[ $target ]['linked_from'][] = $rows[ $source ]['post_id'];
		}
	}
	return $rows;
}
