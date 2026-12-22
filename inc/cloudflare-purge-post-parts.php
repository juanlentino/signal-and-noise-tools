<?php
/**
 * Signal & Noise: Cloudflare cache purge, the purge on save (the post's URL list, the archive pages, the machine URLs, the sitemaps, the wp_after_insert_post hook).
 *
 * Split from inc/cloudflare-purge.php (house line cap, 2026-10-15); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auto-purge: when a published post is saved, purge that post's URL
 * plus the index URLs that may list/link it (homepage, /notes/,
 * /provenance/, RSS feed). Skips revisions, autosaves, and non-
 * published statuses — only "publish" transitions trigger purges.
 *
 * Filterable: `sn_cf_purge_urls_for_post` lets future code add or
 * remove URLs from the purge list (e.g., taxonomy archives).
 */
/**
 * Every URL a post save invalidates.
 *
 * Extracted from the wp_after_insert_post closure so a test can drive it; the
 * closure could not be called without a WordPress boot, which is why the set it
 * built was never checked against what the edge actually caches.
 *
 * WHAT WAS MISSING (#1008). The list was five hardcoded URLs. Measured against
 * the live edge, three CACHED surfaces were absent from it:
 *
 *   /notes/page/2/ (also 3, 4)     cf-cache-status: HIT
 *   /wp-sitemap.xml                cf-cache-status: HIT
 *   /wp-sitemap-posts-post-1.xml   cf-cache-status: HIT
 *
 * Pagination matters more than it looks: publishing shifts every item across
 * page boundaries, so the pages most likely to be wrong were exactly the ones
 * never purged. And a stale sitemap delays crawler and AI-reader discovery of a
 * new note, which on this site is the point rather than a detail.
 *
 * PAGE COUNT IS DERIVED, NOT LISTED. A hard-coded page count is correct the day
 * it is written and wrong the first time the corpus grows past it - the same rot
 * that put a hardcoded five-URL list here in the first place. Capped, because an
 * unbounded set turns one save into an unbounded number of API calls.
 *
 * NOT ADDED, checked first: `/notes/tags/` is `cf-cache-status: BYPASS` with
 * `no-store, private`, so it cannot go stale, and purging it would be motion
 * without effect. The feeds the edge does hold are purged by
 * sn_cf_machine_urls() below.
 *
 * @since 13.96.2
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @return string[] Absolute URLs, filtered through `sn_cf_purge_urls_for_post`.
 */
function sn_cf_post_purge_urls( $post_id, $post ) {
	// The permalink of the post OBJECT handed in, not a fresh read by id
	// (#1180): on unpublish/trash the caller passes the pre-change post, and a
	// read by id would answer the plain ?p= form the edge never cached.
	$urls = array(
		get_permalink( $post ),
		home_url( '/' ),
		home_url( '/notes/' ),
		home_url( '/provenance/' ),
		home_url( '/notes/feed/' ),
	);

	foreach ( sn_cf_markdown_twin_urls( $post ) as $twin ) {
		$urls[] = $twin;
	}

	// If the saved post is a child page (e.g., /provenance/over-detection/),
	// also purge the parent so its referring listings refresh.
	$parent_id = (int) $post->post_parent;
	if ( $parent_id ) {
		$urls[] = get_permalink( $parent_id );
	}

	foreach ( sn_cf_archive_page_urls( home_url( '/notes/' ), $post->post_type ) as $paged ) {
		$urls[] = $paged;
	}
	foreach ( sn_cf_sitemap_urls( $post->post_type ) as $sitemap ) {
		$urls[] = $sitemap;
	}
	foreach ( sn_cf_machine_urls() as $machine ) {
		$urls[] = $machine;
	}

	/** This filter's contract is unchanged: it still sees the final set. */
	return (array) apply_filters( 'sn_cf_purge_urls_for_post', $urls, $post_id, $post );
}

/**
 * The post's Markdown twin (2026-10-24). The WordPress AI plugin's Markdown
 * Feeds experiment serves it at ?output_format=markdown and answers before the
 * theme's own hook. It carries the tags inc/cloudflare-purge-tags.php gives
 * every answer, so a tag purge clears it with any other parameter, and every
 * save path sends its plain address too. Purging an address the edge does not
 * hold costs nothing.
 *
 * The résumé pages' own copies (sn_cf_resume_format_urls()) go with it.
 *
 * @param WP_Post|object $post The post as the edge holds it (the pre-change post when leaving publish).
 * @return string[] Absolute URLs.
 */
function sn_cf_markdown_twin_urls( $post ) {
	$link = get_permalink( $post );
	$twin = is_string( $link ) && '' !== $link ? array( add_query_arg( 'output_format', 'markdown', $link ) ) : array();
	return array_merge( $twin, sn_cf_resume_format_urls( $post ) );
}

/**
 * /resume's and /cv's agent copies (inc/resume-formats-route.php): Markdown,
 * JSON Resume and vCard. The ?output_format=markdown twin is the permalink's,
 * above. The lane addresses (?lane=operations) left this list with the one
 * résumé (2026-11-12): they were purged once on that upgrade
 * (SN_CF_RESUME_LANE_URLS_RETIRED, inc/split-hero-migration.php). Listed, not
 * derived: purging one the edge does not hold is free.
 *
 * @param WP_Post|object $post
 * @return string[]
 */
function sn_cf_resume_format_urls( $post ) {
	$copies = array(
		'resume' => array( '/resume.md', '/resume/json-resume.json', '/resume/contact.vcf', '/cv.md', '/cv/json-resume.json' ), // /cv's copies take /resume's email and website.
		'cv'     => array( '/cv.md', '/cv/json-resume.json' ),
	);
	$slug   = 'page' === ( $post->post_type ?? '' ) ? (string) ( $post->post_name ?? '' ) : '';
	return function_exists( 'home_url' ) ? array_map( 'home_url', $copies[ $slug ] ?? array() ) : array();
}

/**
 * The lane addresses /resume answered at until the one résumé (2026-11-12),
 * purged once on that upgrade so the edge stops serving the two-lane copies.
 */
const SN_CF_RESUME_LANE_URLS_RETIRED = array( '/resume/?lane=operations', '/resume/?lane=music', '/resume.md?lane=operations', '/resume/json-resume.json?lane=operations', '/resume/?lane=operations&output_format=markdown', '/resume/?output_format=markdown&lane=operations' );

/** Hard ceiling on paginated archive URLs added per save. */
const SN_CF_MAX_ARCHIVE_PAGES = 20;

/**
 * Paginated pages of an archive, page 2 upward.
 *
 * Page 1 is the archive URL itself and is already in the set; adding
 * `/page/1/` would purge a URL nothing links to.
 *
 * @param string $base      Archive URL, trailing-slashed.
 * @param string $post_type Post type whose count drives the page count.
 * @return string[]
 */
function sn_cf_archive_page_urls( $base, $post_type ) {
	if ( ! function_exists( 'wp_count_posts' ) || ! function_exists( 'get_option' ) ) {
		return array();
	}
	$counts = wp_count_posts( $post_type );
	$published = is_object( $counts ) && isset( $counts->publish ) ? (int) $counts->publish : 0;
	$per_page  = (int) get_option( 'posts_per_page', 10 );
	if ( $published < 1 || $per_page < 1 ) {
		return array();
	}

	$pages = (int) ceil( $published / $per_page );
	if ( $pages > SN_CF_MAX_ARCHIVE_PAGES ) {
		$pages = SN_CF_MAX_ARCHIVE_PAGES;
	}

	$out = array();
	for ( $n = 2; $n <= $pages; $n++ ) {
		$out[] = trailingslashit( $base ) . 'page/' . $n . '/';
	}

	return $out;
}

/**
 * The feeds and the two llms files: what a reader or an agent polls for a
 * new note.
 *
 * The theme gives these five minutes at the edge with stale serving, so the
 * edge holds them and a save has to purge them.
 *
 * THE THEME'S LIST, NOT A COPY OF IT. The theme caches a closed set of feed
 * addresses (sn_edge_cache_feed_paths(): every core format plus JSON at both
 * bases) and leaves every other feed on no-cache; this purges exactly that
 * set, so a format the theme adds is purged without an edit here. A theme
 * without the function caches none of this, and there is nothing to purge.
 *
 * NOT ADDED, checked first: /.well-known/agents.json and /opensearch.xml carry
 * nothing a post save changes, so purging them would be motion without effect.
 *
 * @return string[]
 */
function sn_cf_machine_urls() {
	if ( ! function_exists( 'home_url' ) || ! function_exists( 'sn_edge_cache_feed_paths' ) ) {
		return array();
	}
	$paths = array_merge( (array) sn_edge_cache_feed_paths(), array( '/llms.txt', '/llms-full.txt' ) );
	return array_map( 'home_url', array_values( array_filter( $paths, 'is_string' ) ) );
}

/**
 * The sitemap index plus the sub-sitemap pages a save of this post type changes.
 *
 * The index is where a crawler starts; the sub-sitemap is where the new note
 * actually appears, and the tag sitemap is where a new tag on it does. All
 * three are edge-cached (2026-11-10: the post_tag page answered
 * cf-cache-status: EXPIRED, so the edge holds it too).
 *
 * The URLs and the page counts are core's, asked for rather than rebuilt: the
 * page size goes through `wp_sitemaps_max_urls` and the count through the
 * provider's own query, and get_sitemap_url() knows plain permalinks. A
 * sub-sitemap core does not list answers false and is dropped. Capped like the
 * archive pages, for the same reason.
 *
 * @param string $post_type Post type.
 * @return string[]
 */
function sn_cf_sitemap_urls( $post_type ) {
	if ( ! function_exists( 'get_sitemap_url' ) || ! function_exists( 'wp_sitemaps_get_server' ) ) {
		return array();
	}
	$urls     = array( get_sitemap_url( 'index' ) );
	$subtypes = array( 'posts' => (string) $post_type );
	if ( is_object_in_taxonomy( $post_type, 'post_tag' ) ) {
		$subtypes['taxonomies'] = 'post_tag';
	}
	foreach ( $subtypes as $name => $subtype ) {
		$provider = wp_sitemaps_get_server()->registry->get_provider( $name );
		$pages    = $provider ? min( SN_CF_MAX_ARCHIVE_PAGES, (int) $provider->get_max_num_pages( $subtype ) ) : 0;
		for ( $n = 1; $n <= $pages; $n++ ) {
			$urls[] = get_sitemap_url( $name, $subtype, $n );
		}
	}

	return array_values( array_filter( $urls ) );
}

/**
 * Clear every copy the edge can hold of a post, and of the pages that list it.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    The post as it was published: its addresses are the ones the edge knows.
 * @return void
 */
function sn_cf_purge_post_copies( $post_id, $post ) {
	if ( sn_cf_tagged() ) {
		sn_cf_purge_tag();
		sn_cf_purge_urls( array_merge( sn_cf_sitemap_urls( $post->post_type ), sn_cf_markdown_twin_urls( $post ) ) );
		return;
	}
	sn_cf_purge_urls( sn_cf_post_purge_urls( $post_id, $post ) );
}

// A published post deleted without the trash runs no save hook. After the
// delete, so no request in between can store the page again.
add_action( 'after_delete_post', function( $post_id, $post ) {
	if ( 'publish' === $post->post_status && in_array( $post->post_type, array( 'post', 'page' ), true ) && sn_cf_is_configured() ) {
		sn_cf_purge_post_copies( $post_id, $post );
	}
}, 30, 2 );

add_action( 'wp_after_insert_post', function( $post_id, $post, $update, $post_before ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return;
	}
	$is_published  = 'publish' === $post->post_status;
	$was_published = ( $post_before instanceof WP_Post ) && 'publish' === $post_before->post_status;
	if ( ! $is_published && ! $was_published ) {
		return; // never on the edge: draft -> draft, draft -> trash, and so on.
	}
	if ( ! sn_cf_is_configured() ) {
		return;
	}

	// #1180: LEAVING publish (unpublish, trash, private) purges the same set
	// an edit does, computed from the PRE-CHANGE post -- the permalink the
	// edge actually holds. $post already carries the new status, and its
	// permalink would be ?p=ID (trash also renames post_name to *__trashed).
	// 21.0.0: with a theme that tags its cached responses (15.2.0+), one tag
	// purge refreshes every page, feed and machine file; seen clearing the live
	// edge on 2026-10-03 (a no-change save turned unrelated pages from HIT to
	// MISS). The sitemaps are core's: they carry the lists' tag and go by URL as well. The
	// URL list, the first-publish zone purge and the post-save probe remain
	// only as the path for an older theme.
	// 2026-10-13: a note save that changed nothing another page lists purges
	// that note's tag and the lists' tag instead (inc/cloudflare-purge-save.php).
	if ( sn_cf_tagged() ) {
		if ( sn_cf_save_is_narrow( $post_id, $post, $post_before ) ) {
			sn_cf_purge_note( $post_id, $post );
			return;
		}
		sn_cf_purge_post_copies( $post_id, $is_published ? $post : $post_before );
		return;
	}

	if ( ! $is_published ) {
		sn_cf_purge_post_copies( $post_id, $post_before );
		return;
	}

	// v10.52.6: a Note entering publish for the FIRST time changes every page on
	// the site, not just its own. Each rendered page embeds the site-wide notes
	// index (the `{"t":…,"u":…}` list that feeds search and related-notes), so a
	// new publication makes every cached page's copy of that index incomplete.
	// The URL list below cannot express that, and the freshness probe cannot see
	// it either — it checks /, /notes/ and /provenance/, never an individual
	// Note. Measured 2026-08-05: the cached copy of a Note was 104,516 bytes
	// against 115,431 from origin, and its embedded index was missing an entry.
	//
	// So a first publication purges the zone; an ORDINARY EDIT keeps the narrow
	// list, because an edit changes that Note's page and its listings, not the
	// index every other page carries. New publications run about one a week
	// here, so this is a rare full purge, not a routine one.
	//
	// The test is a transition INTO publish, not $update: $update is true for a
	// draft that already existed as a row, which is exactly the case that adds a
	// new entry to the index.
	if ( ! $was_published ) {
		/**
		 * Filters whether a first publication purges the whole zone.
		 *
		 * @since 10.52.6
		 *
		 * @param bool    $purge_all Whether to purge everything.
		 * @param int     $post_id   Post ID.
		 * @param WP_Post $post      Post object.
		 */
		if ( apply_filters( 'sn_cf_purge_all_on_first_publish', true, $post_id, $post ) ) {
			sn_cf_purge_everything();
			return;
		}
	}

	$urls = sn_cf_post_purge_urls( $post_id, $post );
	sn_cf_purge_urls( $urls );

	// v11.10.0: the purge above is fire-and-forget and CANNOT report whether it
	// worked. On 2026-08-15 three of them ran against one Note and the edge kept
	// serving a 27-hour-old render for fifty minutes; the public provenance
	// ledger went red for it three times while this code path looked healthy.
	// Schedule a probe that checks the URL a reader would actually get, and
	// escalates once to a zone purge if it is still stale. Rescheduling is
	// deliberate: three saves in ten minutes should probe once, after the last.
	sn_cf_schedule_probe( $post_id );
}, 30, 4 );

