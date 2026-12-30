<?php
/**
 * Signal & Noise Tools: SEO, the meta resolvers (the paged var, the singular title and description, the description store, the per-view meta, the tags glossary).
 *
 * The file header of inc/seo.php describes the module; that file requires this one.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-text.php'; // sn_post_text_is_public(), sn_scheduled_visible_content().

/**
 * The current /notes listing page number (≥1). Reads the main-query 'paged'
 * var, which is reliable for a non-front Page like /notes/ (WP only reassigns
 * paged→page for the static front page), with a raw $_GET fallback for the
 * documented is_page('notes') routing ambiguity.
 */
function sn_seo_current_paged() {
	$paged = (int) get_query_var( 'paged' );
	if ( $paged < 1 && isset( $_GET['paged'] ) ) {
		$paged = (int) $_GET['paged']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only public page-number, no state change
	}
	return max( 1, $paged );
}

/**
 * Resolve the singular page title for <title>/og:title/twitter:title.
 *
 * Precedence: _sn_seo_title per-page override → sn_seo_singular_title theme
 * fallback (defaults '') → get_the_title(). The site name is appended for every
 * singular EXCEPT a post and a title written in the override.
 * Named + pure so the chain is CLI-testable independent of document_title_parts.
 *
 * @since 9.3.0
 * @param WP_Post|object $post
 * @return string
 */
function sn_seo_resolve_singular_title( $post ) {
	$written  = function_exists( 'sn_post_settings_get_seo_title' )
		? (string) sn_post_settings_get_seo_title( $post->ID )
		: '';
	$override = $written;
	if ( '' === $override ) {
		$override = (string) apply_filters( 'sn_seo_singular_title', '', $post );
	}
	$base = ( '' !== $override )
		? wp_strip_all_tags( $override )
		: wp_strip_all_tags( get_the_title( $post ) );
	// A NOTE's title tag carries no site-name suffix, in either language: Google
	// paints the site name on its own line from the WebSite schema (which every
	// page emits), and the notes' titles are "Aphorism: plain words" (median 84
	// characters with the suffix, display cut near 60), so the suffix is the part
	// that would be cut.
	// Neither does an OVERRIDE on any type: a written search title is the whole
	// title, and with the suffix the pillars' overrides run 73 to 91 characters
	// (Bing flags a title past 70). A page WITHOUT an override keeps the page and
	// site name shape, and so does a title the theme's route filter supplies.
	if ( '' !== $written || in_array( (string) ( $post->post_type ?? '' ), array( 'post', 'sn_note_es' ), true ) ) {
		return $base;
	}
	$site = sn_setting( 'identity.site_name', get_bloginfo( 'name' ) );
	return $base . ' — ' . $site;
}

/**
 * Resolve the singular meta description for <meta name="description">,
 * og:description, and twitter:description.
 *
 * Precedence: _sn_meta_description per-post override → post_excerpt (stripped) →
 * sn_seo_singular_description theme-route fallback (defaults '') → the English
 * counterpart's description, for a Spanish page with none.
 * The override is returned RAW (the meta box stores plain text; unlike the title
 * path, which strips it), only the excerpt is stripped, and an excerpt that is
 * empty() (including the literal '0') falls through to the filter. Named + pure
 * so the chain is CLI-testable independent of the wp_head emission, and so the
 * Analytics descriptionless-Pages recommendation can reuse the same resolution.
 *
 * @since 9.7.0
 * @param WP_Post|object $post
 * @return string
 */
function sn_seo_resolve_singular_description( $post ) {
	$override = function_exists( 'sn_post_settings_get_description' )
		? sn_post_settings_get_description( $post->ID )
		: '';
	if ( '' !== $override ) {
		return $override;
	}
	if ( ! empty( $post->post_excerpt ) ) {
		return wp_strip_all_tags( $post->post_excerpt );
	}
	$filtered = (string) apply_filters( 'sn_seo_singular_description', '', $post );
	// A Spanish page with no description of its own takes its English page's
	// (docs/BILINGUAL.md: an empty Spanish field falls back to English).
	$en = ( '' === $filtered && function_exists( 'sn_lang_en_counterpart' ) ) ? sn_lang_en_counterpart( (int) ( $post->ID ?? 0 ) ) : 0;
	// One level only: an "English" page that is itself paired (a mis-pairing)
	// would recurse.
	$en = ( $en && ! sn_lang_en_counterpart( $en ) ) ? $en : 0;
	$en = $en ? get_post( $en ) : null;
	return sn_post_text_is_public( $en ) ? sn_seo_description_for_post( $en ) : $filtered; // only a public page lends its text.
}

/**
 * The description a singular view prints: the meta description, og, twitter
 * and both JSON-LD nodes. The resolved text goes through sn_seo_view_description,
 * and a post with a password prints none: core withholds its excerpt too.
 *
 * It asks for the stored password only. Whether this visitor may open the post
 * is already decided when the view renders, so the owner's preview of a draft
 * keeps its description. The resolvers stay as they are: the owner's own checks
 * read a protected page's description through them.
 *
 * @param WP_Post|object $post        The viewed post.
 * @param string         $description Its resolved description.
 * @return string
 */
function sn_seo_view_description( $post, $description ) {
	return '' === (string) ( $post->post_password ?? '' ) ? (string) apply_filters( 'sn_seo_view_description', $description, $post ) : '';
}

/**
 * The seo_copy.* settings key whose value SHIPS as this Page's meta
 * description, or '' when the Page takes its description from the post itself
 * (override -> excerpt -> filter).
 *
 * THE route table, in one place. sn_seo_description_for_post() below reads it
 * for the value; sn_validate's meta_description resolver reads it to decide
 * WHICH store to grade, since these three routes never emit
 * _sn_meta_description.
 *
 * A fourth route-served Page is added HERE, once.
 *
 * @since 13.109.3
 * @param object|null $post A Page post object ( ->ID, ->post_name ).
 * @return string Settings key, or '' when the post itself is the source.
 */
function sn_seo_description_setting_key( $post ) {
	if ( ! is_object( $post ) ) {
		return '';
	}
	$front = (int) get_option( 'page_on_front' );
	$id    = (int) ( $post->ID ?? 0 );
	$slug  = (string) ( $post->post_name ?? '' );

	if ( $front && $id === $front ) {
		return 'seo_copy.home_description';
	}
	if ( 'notes' === $slug ) {
		return 'seo_copy.notes_description';
	}
	if ( 'provenance' === $slug ) {
		return 'seo_copy.provenance_description';
	}
	return '';
}

/**
 * The meta description sn_seo_meta_for_current_view() WOULD emit for a given
 * Page post: that function's per-route description branches, keyed
 * on the post's identity (not conditional tags), so a caller can evaluate an
 * arbitrary Page outside its own request. Used by the Analytics
 * descriptionless-Pages recommendation, which walks every published Page.
 *
 * The route branches live in sn_seo_description_setting_key() above. Keep that
 * table in sync with sn_seo_meta_for_current_view(): the
 * seo-description-for-post test pins each branch through both functions.
 *
 * @param object|null $post A Page post object ( ->ID, ->post_name, ->post_excerpt ).
 * @return string
 */
function sn_seo_description_for_post( $post ) {
	if ( ! is_object( $post ) ) {
		return '';
	}
	$key = sn_seo_description_setting_key( $post );
	if ( '' !== $key ) {
		return (string) sn_setting( $key, '' );
	}
	return sn_seo_resolve_singular_description( $post );
}

/**
 * Resolve the active page's effective title + description for SEO meta.
 * Returns [ $title, $description, $url ]; any field may be an empty string.
 *
 * The front page, /notes and /provenance entries take precedence over the
 * singular resolvers, so those pages get curated copy.
 */
function sn_seo_meta_for_current_view() {
	$title       = '';
	$description = '';
	$url         = '';

	if ( is_front_page() ) {
		$title       = sn_setting( 'seo_copy.home_title', '' );
		$description = sn_setting( 'seo_copy.home_description', '' );
		$url         = home_url( '/' );
	} elseif ( function_exists( 'sn_lang_route_head' ) && sn_lang_route_head() ) {
		// Ahead of the English tag branches: a tag's Spanish address is a tag archive too.
		list( $description, $url ) = sn_lang_route_head();
	} elseif ( function_exists( 'sn_notes_is_tags_request' ) && sn_notes_is_tags_request() ) {
		// The /notes/tags/ glossary is a theme route WordPress sees as a 404 the
		// theme clears, so no conditional below matches it. The theme owns the
		// <title>; this supplies the canonical and the description.
		$title       = '';
		$description = sn_seo_tags_glossary_description();
		$url         = home_url( '/notes/tags/' );
	} elseif ( is_page( 'notes' ) || is_home() ) {
		$title       = sn_setting( 'seo_copy.notes_title', '' );
		$description = sn_setting( 'seo_copy.notes_description', '' );
		$url         = home_url( '/notes/' );
		// Paged pages self-canonical (do NOT collapse to /notes/).
		// Flows to both <link rel="canonical"> and og:url, which read $url.
		$paged = sn_seo_current_paged();
		if ( $paged > 1 ) {
			$url = add_query_arg( 'paged', $paged, $url );
		}
	} elseif ( function_exists( 'is_tag' ) && is_tag() ) {
		// Each page of a tag archive lists different notes, so each needs its own
		// canonical, and the emitter reads only $url.
		//
		// TITLE IS DELIBERATELY LEFT EMPTY. The document_title_parts filter
		// returns WP's own parts untouched when this is '', and the theme's
		// pre_get_document_title already supplies the right title. A title set
		// here would REPLACE that string.
		//
		// The description is the term's own, never a fabricated one: an unwritten
		// tag description stays empty and this view emits no og:description.
		$term = get_queried_object();
		if ( $term && isset( $term->term_id ) ) {
			$description = trim( wp_strip_all_tags( (string) term_description( $term ) ) );
			$link        = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$url   = (string) $link;
				$paged = sn_seo_current_paged();
				if ( $paged > 1 ) {
					// Pretty pagination: /tag/<slug>/page/N/ is the URL that
					// actually serves, so the canonical must be that and not
					// a ?paged= variant of it.
					$url = trailingslashit( $url ) . 'page/' . $paged . '/';
				}
			}
		}
	} elseif ( is_page( 'provenance' ) ) {
		$title       = sn_setting( 'seo_copy.provenance_title', '' );
		$description = sn_setting( 'seo_copy.provenance_description', '' );
		$url         = home_url( '/provenance/' );
	} elseif ( is_singular() ) {
		$post  = get_queried_object();
		// Its resolver decides the title, and whether the site name follows it.
		$title = $post ? sn_seo_resolve_singular_title( $post ) : '';
		// The same resolver the Analytics descriptionless-Pages recommendation
		// reads. Its theme-route filter serves template-driven Pages that carry no
		// excerpt (/about, /contact, /colophon, /music).
		$description = $post ? sn_seo_resolve_singular_description( $post ) : '';
		$url         = $post ? (string) apply_filters( 'sn_seo_view_url', get_permalink( $post ), $post ) : ''; // inc/resume-lane-address.php: /resume's operations lane.
		// The same lane names its own title and description. View-level, not the
		// sn_seo_singular_* filters: those lose to a written description and an
		// excerpt, and can take the site-name suffix.
		$title       = $post ? (string) apply_filters( 'sn_seo_view_title', $title, $post ) : '';
		$description = $post ? sn_seo_view_description( $post, $description ) : '';
	}

	return array( $title, $description, $url );
}

/**
 * The /notes/tags/ glossary's description, from the live tag count. PURE
 * given the count; the count is every non-empty tag.
 *
 * @since 16.1.2
 * @param int|null $count Injected for tests; null reads the taxonomy.
 * @return string
 */
function sn_seo_tags_glossary_description( $count = null ) {
	if ( null === $count ) {
		$count = function_exists( 'wp_count_terms' ) ? wp_count_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => true ) ) : 0;
		$count = is_wp_error( $count ) ? 0 : (int) $count;
	}
	$count = (int) $count;
	if ( $count < 1 ) {
		return __( 'Every tag on the notes, with what it gathers and how many notes carry it.', 'signal-and-noise-tools' );
	}
	/* translators: %d: number of tags. */
	return sprintf( __( 'The %d tags on the notes, each with what it gathers and how many notes carry it.', 'signal-and-noise-tools' ), $count );
}

