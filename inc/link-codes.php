<?php
/**
 * Signal & Noise Tools: coded résumé links (owner request, 2026-10-31), and the
 * Spanish CV's (owner request, 2026-12-22).
 *
 * Each person the owner contacts gets their own link, /r/CODE for the résumé
 * and /cv/CODE for the CV (2 to 40 characters: lowercase letters, digits,
 * hyphens; no registry, any code works). It serves the page itself, 200 with no
 * redirect, so the code survives email apps and link wrappers that drop the
 * referrer. The page's own canonical (/resume/, /cv/) stands; the coded copy is
 * noindex in the meta and in an X-Robots-Tag header (the edge's Markdown twin
 * copies only the header).
 * Postless, so it never reaches the sitemap or the llms files.
 *
 * Nothing new is stored. The beacon already records location.pathname, so
 * the code is read back out of the stored path (sn_link_code_from_path()),
 * and the rest of that visitor-day comes from the same visitor-day hash the
 * analytics already keep. No cookie, no browser storage, no identifier.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_LINK_CODE_PATTERN = '~^/(r|cv)/([a-z0-9-]{2,40})/?$~';

/**
 * What the site answers under a page's address, never a code under /cv/: the
 * feeds (json is the theme's), the embed, trackbacks and paging. A bare number
 * is a code there too: /cv/ is one page, so a page number names nothing.
 */
const SN_LINK_CODE_CORE_WORDS = '~^(?:feed|rdf|rss2?|atom|json|embed|trackback|page\d+|comment-page-\d+)$~';

/**
 * The code in a site path, or ''. PURE. /r/hera is 'hera' and /cv/hera is
 * 'cv/hera', so one person's two links are told apart wherever a code is read.
 * The stored path is the raw location.pathname, so both /r/hera and /r/hera/
 * are one code. The reports read the path alone: a page published under /cv/
 * would be listed there as a code.
 *
 * @param mixed $path A path, no query string.
 * @return string
 */
function sn_link_code_from_path( $path ) {
	if ( ! preg_match( SN_LINK_CODE_PATTERN, (string) $path, $m ) ) {
		return '';
	}
	if ( 'r' === $m[1] ) {
		return $m[2];
	}
	return preg_match( SN_LINK_CODE_CORE_WORDS, $m[2] ) ? '' : 'cv/' . $m[2];
}

/**
 * The page a code shows: 'cv' for cv/CODE, else 'resume'. PURE.
 *
 * @param string $code From sn_link_code_from_path().
 * @return string
 */
function sn_link_code_page( $code ) {
	return str_starts_with( (string) $code, 'cv/' ) ? 'cv' : 'resume';
}

/**
 * The paths that can hold a code, as SQL on the column named. A LIKE is wider
 * than a code, so the rows are read with sn_link_code_from_path(); the plain
 * /cv/ is left out here, because its visits would fill a capped read. PURE.
 *
 * @param string $column A column name.
 * @return string
 */
function sn_link_code_paths_sql( $column ) {
	return "({$column} LIKE '/r/%' OR ({$column} LIKE '/cv/%' AND {$column} != '/cv/'))";
}

/**
 * Whether a stored path is served content: a real page, or a coded link. The
 * one test the path rows, the unmatched report and its breakdown
 * share, so their sums agree. PURE.
 *
 * @param string             $canonical A canonical stored path (no query, no trailing slash).
 * @param array<string,bool> $real      Canonical content paths.
 * @return bool
 */
function sn_path_is_served( $canonical, array $real ) {
	return isset( $real[ (string) $canonical ] ) || '' !== sn_link_code_from_path( $canonical );
}

/**
 * The page or file under /cv/ that has a code's name, in any state, or null.
 *
 * @param string $code From sn_link_code_from_path().
 * @return WP_Post|null
 */
function sn_link_code_own_page( $code ) {
	return 'cv' === sn_link_code_page( $code ) ? get_page_by_path( $code ) : null;
}

/**
 * The code this request asks for, or ''. A page or a file under /cv/ that this
 * visitor can open is what it is and not a code; any other name is a code.
 *
 * @param string|null $uri A request URI; null reads the current request's.
 * @return string
 */
function sn_link_code_requested( $uri = null ) {
	$uri = null === $uri ? ( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ) : (string) $uri; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- matched against a strict pattern, never echoed.
	$code = sn_link_code_from_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$page = sn_link_code_own_page( $code );
	return $page && ( is_post_publicly_viewable( $page ) || current_user_can( 'read_post', $page->ID ) ) ? '' : $code;
}

/**
 * request: a code asks WordPress for the résumé page or the CV itself. A bad
 * code, or no published page, leaves the request alone: the normal 404.
 *
 * @param array       $vars Query vars.
 * @param string|null $uri  Request URI (tests).
 * @return array
 */
function sn_link_code_request( $vars, $uri = null ) {
	$code = sn_link_code_requested( $uri );
	if ( '' === $code ) {
		return $vars;
	}
	$page = function_exists( 'sn_jsonresume_page' ) ? sn_jsonresume_page( sn_link_code_page( $code ) ) : null;
	return $page ? array( 'page_id' => (int) $page->ID ) : $vars;
}
add_filter( 'request', 'sn_link_code_request' );

/**
 * redirect_canonical: core would send a coded link to its page's own address and
 * lose the code.
 *
 * @param string|false $redirect The redirect core computed.
 * @param string|null  $uri      Request URI (tests).
 * @return string|false
 */
function sn_link_code_no_redirect( $redirect, $uri = null ) {
	return '' === sn_link_code_requested( $uri ) ? $redirect : false;
}
add_filter( 'redirect_canonical', 'sn_link_code_no_redirect' );

/**
 * sn_seo_robots_directives: the coded copy is noindex; the résumé is not.
 *
 * @param array       $directives Robots directives.
 * @param string|null $uri        Request URI (tests).
 * @return array
 */
function sn_link_code_robots( $directives, $uri = null ) {
	return '' === sn_link_code_requested( $uri ) ? $directives : array_merge( (array) $directives, array( 'noindex' ) );
}
add_filter( 'sn_seo_robots_directives', 'sn_link_code_robots' );

/**
 * wp_headers: the same noindex as a header, which the edge's Markdown twin
 * of the page keeps (it copies x-robots-tag, never the meta tag).
 *
 * @param array       $headers Response headers.
 * @param string|null $uri     Request URI (tests).
 * @return array
 */
function sn_link_code_headers( $headers, $uri = null ) {
	if ( '' !== sn_link_code_requested( is_string( $uri ) ? $uri : null ) ) {
		$headers['X-Robots-Tag'] = 'noindex';
	}
	return $headers;
}
add_filter( 'wp_headers', 'sn_link_code_headers' );

/**
 * The admin Live list's coded rows, from the same rows as "being read now":
 * one per code, both spellings summed, most readers first. A page every
 * visitor finds under /cv/ is a page, listed with the pages. Admin only; the
 * public list never names a code. PURE given the pages.
 *
 * @param array $rows AE rows { path, readers }.
 * @return array<int,array{label:string,url:string,readers:int}>
 */
function sn_link_codes_live_from_rows( array $rows ) {
	$by = array();
	foreach ( $rows as $row ) {
		$code = is_array( $row ) ? sn_link_code_from_path( $row['path'] ?? '' ) : '';
		if ( '' !== $code ) {
			$by[ $code ] = ( $by[ $code ] ?? 0 ) + max( 0, (int) ( $row['readers'] ?? 0 ) );
		}
	}
	$out = array();
	foreach ( array_filter( $by ) as $code => $readers ) {
		$own = sn_link_code_own_page( $code );
		if ( $own && is_post_publicly_viewable( $own ) ) {
			continue;
		}
		$slug  = sn_link_code_page( $code );
		$page  = function_exists( 'sn_jsonresume_page' ) ? sn_jsonresume_page( $slug ) : null;
		$title = $page ? html_entity_decode( (string) get_the_title( $page->ID ), ENT_QUOTES, 'UTF-8' ) : '';
		$title = '' !== $title ? $title : ( 'cv' === $slug ? __( 'CV', 'signal-and-noise-tools' ) : __( 'Resume', 'signal-and-noise-tools' ) );
		$url   = $page ? (string) get_permalink( $page->ID ) : home_url( "/{$slug}/" );
		/* translators: 1: the page's title, 2: a link code. */
		$out[] = array( 'label' => sprintf( __( '%1$s via %2$s', 'signal-and-noise-tools' ), $title, basename( (string) $code ) ), 'url' => $url, 'readers' => (int) $readers );
	}
	usort( $out, static fn( $a, $b ) => $b['readers'] <=> $a['readers'] ?: strcmp( $a['label'], $b['label'] ) );
	return $out;
}
