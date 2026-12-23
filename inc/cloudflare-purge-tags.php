<?php
/**
 * Signal & Noise Tools: the cache tags and the no-store rule for the pages,
 * feeds, files and REST answers WordPress builds.
 *
 * The theme tags pages, the listed feeds and its machine files at
 * template_redirect 100. An answer that leaves earlier (a sitemap, a post's
 * Markdown copy, the résumé's files, a redirect, a 304) or that never gets
 * there (REST) takes its tags here, by the theme's own rules: the site's tag;
 * the note's tag when the answer is about one note; the lists' tag when it is
 * about a page that lists notes, or not about one post. So one purge by tag
 * reaches an answer at whatever address and query string the edge stored it.
 *
 * A reader with a session, post-password or commenter cookie gets answers made
 * for that reader. They leave with core's no-cache headers. For the last two
 * cookies the rule is also the last word on every answer, whatever
 * Cache-Control its route has written.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is this answer made for one reader? Asked of the cookie names alone, with
 * any theme: the session, the post password and the commenter's own.
 *
 * @return bool
 */
function sn_cf_answer_is_personal() {
	return (bool) preg_grep( '/^(?:wordpress_logged_in_|wp-postpass_|comment_author_)/', array_keys( $_COOKIE ) );
}

/**
 * Front-end answers. The theme's header replaces this tag on what it tags.
 *
 * @param array<string,mixed> $headers Headers WordPress is about to send.
 * @return array<string,mixed>
 */
function sn_cf_answer_headers( $headers ) {
	$headers = (array) $headers;
	if ( sn_cf_tagged() && function_exists( 'sn_edge_cache_tags' ) && function_exists( 'sn_edge_cache_note_id' ) && function_exists( 'sn_edge_cache_request_lists' ) ) {
		$headers['Cache-Tag'] = sn_edge_cache_tags( 'html', sn_edge_cache_note_id(), ! is_singular() || sn_edge_cache_request_lists() );
	}
	return sn_cf_answer_is_personal() ? array_merge( $headers, wp_get_nocache_headers() ) : $headers;
}
add_filter( 'wp_headers', 'sn_cf_answer_headers' );

/**
 * REST answers. Sent once core has built the answer it will send, so every
 * form of an address (?_envelope, ?_jsonp) carries the tags.
 *
 * @param bool           $served  Whether the answer has been served already.
 * @param mixed          $result  Unused.
 * @param mixed          $request Unused.
 * @param WP_REST_Server $server  The server that sends it.
 * @return bool
 */
function sn_cf_rest_answer_tags( $served, $result, $request, $server ) {
	if ( sn_cf_tagged() && function_exists( 'sn_edge_cache_tags' ) ) {
		$server->send_header( 'Cache-Tag', sn_edge_cache_tags( 'html', 0, true ) );
	}
	return $served;
}
add_filter( 'rest_pre_serve_request', 'sn_cf_rest_answer_tags', 5, 4 );

/**
 * Core sends REST its no-cache headers for a signed-in reader; so do these.
 *
 * @param bool $send Whether core sends them already.
 * @return bool
 */
function sn_cf_rest_answer_no_store( $send ) {
	return $send || sn_cf_answer_is_personal();
}
add_filter( 'rest_send_nocache_headers', 'sn_cf_rest_answer_no_store' );

/**
 * PHP runs core's no-cache function as the headers leave, after all that a
 * route has sent, so a route that writes its own Cache-Control obeys the rule
 * and needs no line of its own. The theme registers a callback of its own for
 * anonymous requests only, told by the same cookie names and the login's.
 *
 * @return bool Whether this request's answer leaves that way.
 */
function sn_cf_answer_no_store_last() {
	return preg_grep( '/^(?:wp-postpass_|comment_author_)/', array_keys( $_COOKIE ) ) && header_register_callback( 'nocache_headers' );
}
sn_cf_answer_no_store_last();
