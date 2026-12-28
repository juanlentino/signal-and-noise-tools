<?php
/**
 * Tests for inc/seo-schema.php JSON-LD @graph enrichments (v4.8.1, T2–T5).
 *
 * Covers the four structured-data additions:
 *   - T2 Article: wordCount / timeRequired / keywords / articleSection
 *   - T3 Person:  image (ImageObject, og → site-icon fallback)
 *   - T4 CollectionPage: mainEntity ItemList of recent posts
 *   - T5 WebSite:  potentialAction SearchAction (/notes/?s=)
 *
 * Pure-PHP CLI harness. seo-schema.php is require_once'd against inline WP
 * stubs whose return values are driven by mutable $GLOBALS so each test can
 * set up its own fixture (singular vs not, terms present vs absent, og vs
 * site-icon, N recent posts, etc.).
 *
 * @since plugin v4.8.1
 */

// SECURITY: Prevent web access. Test fixture, not a runtime module.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

// ─── Mutable test state ───────────────────────────────────────────────
$GLOBALS['__ss'] = array(
	'is_singular_post'   => false,
	'queried'            => null,   // WP_Post-ish stdClass or null
	'settings'           => array(),
	'terms'              => array(), // [ "{$id}|{$tax}" => [names] ] or WP_Error
	'reading_time'       => 4,
	'recent_posts'       => array(), // array of post objects for get_posts()
	'site_icon'          => '',
	'og_filter'          => null,    // callable mutating sn_og_image_url
);

// ─── WP stubs ─────────────────────────────────────────────────────────
if ( ! function_exists( 'is_singular' ) ) {
	function is_singular( $type = '' ) {
		// Article/WebPage emitters call is_singular('post'); collection uses none.
		// 15.7.0: the Article builder also asks is_singular('page') for pillars.
		if ( 'page' === $type ) {
			return (bool) ( $GLOBALS['__ss']['is_page'] ?? false );
		}
		return (bool) $GLOBALS['__ss']['is_singular_post'];
	}
}
if ( ! function_exists( 'is_home' ) ) {
	function is_home() {
		return (bool) ( $GLOBALS['__ss']['is_home'] ?? false );
	}
}
if ( ! function_exists( 'is_page' ) ) {
	function is_page( $page = '' ) {
		if ( ! ( $GLOBALS['__ss']['is_page'] ?? false ) ) {
			return false;
		}
		if ( '' === $page ) {
			return true;
		}
		$queried = $GLOBALS['__ss']['queried'] ?? null;
		$slug    = is_object( $queried ) && isset( $queried->post_name ) ? $queried->post_name : '';
		return $page === $slug;
	}
}
if ( ! function_exists( 'is_front_page' ) ) {
	function is_front_page() {
		return (bool) ( $GLOBALS['__ss']['is_front_page'] ?? false );
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['__ss']['meta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_queried_object' ) ) {
	function get_queried_object() {
		return $GLOBALS['__ss']['queried'];
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = null ) {
		$id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;
		return 'https://example.com/notes/post-' . $id . '/';
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = null ) {
		if ( is_object( $post ) && isset( $post->post_title ) ) {
			return $post->post_title;
		}
		$id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;
		return 'Title ' . $id;
	}
}
if ( ! function_exists( 'get_post_time' ) ) {
	function get_post_time( $format, $gmt = false, $post = null ) {
		return '2026-06-01T00:00:00+00:00';
	}
}
if ( ! function_exists( 'get_post_modified_time' ) ) {
	function get_post_modified_time( $format, $gmt = false, $post = null ) {
		return '2026-06-02T00:00:00+00:00';
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '/' ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $what ) {
		return 'Example';
	}
}
if ( ! function_exists( 'sn_setting' ) ) {
	function sn_setting( $key, $default = '' ) {
		return array_key_exists( $key, $GLOBALS['__ss']['settings'] )
			? $GLOBALS['__ss']['settings'][ $key ]
			: $default;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		if ( 'sn_og_image_url' === $hook && is_callable( $GLOBALS['__ss']['og_filter'] ) ) {
			return call_user_func( $GLOBALS['__ss']['og_filter'], $value );
		}
		return $value;
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s, $breaks = false ) { // core's second argument: one line.
		$s = preg_replace( '/<[^>]*>/', '', (string) $s );
		return trim( $breaks ? preg_replace( '/[\r\n\t ]+/', ' ', $s ) : $s );
	}
}
if ( ! function_exists( 'strip_shortcodes' ) ) {
	function strip_shortcodes( $s ) {
		return preg_replace( '/\[[^\]]*\]/', '', (string) $s );
	}
}
if ( ! function_exists( 'wp_get_post_terms' ) ) {
	function wp_get_post_terms( $post_id, $taxonomy, $args = array() ) {
		$key = $post_id . '|' . $taxonomy;
		return $GLOBALS['__ss']['terms'][ $key ] ?? array();
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return ( $thing instanceof WP_Error_Stub );
	}
}
// v10.24.0: snt_word_count() is a real runtime dependency (pure module).
require_once __DIR__ . '/../inc/word-count.php';
require_once __DIR__ . '/lib/wp-core-blocks.php'; // core's own WP_Block_Processor, for a Scheduled block.
function current_time( $type, $gmt = 0 ) { return strtotime( '2026-06-01 12:00:00 UTC' ); }
if ( ! function_exists( 'sn_get_reading_time' ) ) {
	function sn_get_reading_time( $post = null ) {
		return (int) $GLOBALS['__ss']['reading_time'];
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$posts = $GLOBALS['__ss']['recent_posts'];
		// As core: has_password false keeps only the posts without one.
		return false === ( $args['has_password'] ?? null ) ? array_values( array_filter( $posts, static fn( $p ) => '' === (string) ( $p->post_password ?? '' ) ) ) : $posts;
	}
}
if ( ! function_exists( 'get_site_icon_url' ) ) {
	function get_site_icon_url( $size = 512 ) {
		return (string) $GLOBALS['__ss']['site_icon'];
	}
}
if ( ! function_exists( 'sn_post_settings_get_description' ) ) {
	function sn_post_settings_get_description( $id ) {
		return '';
	}
}
if ( ! function_exists( 'get_post_ancestors' ) ) {
	function get_post_ancestors( $post ) {
		return $GLOBALS['__ancestors'] ?? array();
	}
}
function is_post_publicly_viewable( $id ) { return ! in_array( $id, $GLOBALS['__withdrawn'] ?? array(), true ); }

class WP_Error_Stub {}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $cb = null, $priority = 10, $accepted_args = 1 ) {}
}


require_once __DIR__ . '/../inc/seo-schema.php';

// ─── Harness ──────────────────────────────────────────────────────────
$pass = 0;
$fail = 0;
function ss_eq( $e, $a, $msg ) {
	global $pass, $fail;
	if ( $e === $a ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $e, true ) . "\n    Actual:   " . var_export( $a, true ) . "\n"; }
}
function ss_true( $c, $msg ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "  PASS: $msg\n"; } else { $fail++; echo "  FAIL: $msg\n"; }
}

echo "seo-schema.php JSON-LD enrichment suite — plugin v4.8.1\n";

// ─── T2: Article enrichment ──────────────────────────────────────────
echo "\nT2: Article enrichment (wordCount / timeRequired / keywords / articleSection)\n";

$post           = new stdClass();
$post->ID       = 7;
$post->post_title   = 'My Post';
$post->post_content = 'Hello there [shortcode] world this is some body text.';
$GLOBALS['__ss']['is_singular_post'] = true;
$GLOBALS['__ss']['queried']          = $post;
$GLOBALS['__ss']['reading_time']     = 4;
$GLOBALS['__ss']['terms']            = array(
	'7|post_tag'  => array( 'foo', 'bar' ),
	'7|category'  => array( 'Music', 'Audio' ),
);

$article = sn_schema_article();
ss_true( is_array( $article ), 'Article schema is built on a singular post' );
ss_true( isset( $article['wordCount'] ) && is_int( $article['wordCount'] ) && $article['wordCount'] > 0, 'wordCount is a positive int' );
ss_eq( 'PT4M', $article['timeRequired'] ?? null, 'timeRequired === PT4M' );
$words              = $article['wordCount'];
$post->post_content = $post->post_content . ' <!-- wp:signal-noise/scheduled {"from":"2099-01-01 00:00:00"} --><p>Five words that open later.</p><!-- /wp:signal-noise/scheduled -->';
ss_eq( $words, sn_schema_article()['wordCount'], 'wordCount counts the words the page shows now' );
$post->post_password = 'pw';
$locked              = sn_schema_article();
unset( $post->post_password );
ss_true( 'My Post' === ( $locked['headline'] ?? '' ) && ! isset( $locked['wordCount'] ) && ! isset( $locked['timeRequired'] ) && ! isset( $locked['isAccessibleForFree'] ), 'a post with a password: its title, without a word count, a reading time or a free-to-read mark' );
$post->post_title = "On\r\n\t Trust  and\nTime ";
ss_eq( 'On Trust and Time', sn_schema_article()['headline'] ?? null, 'the headline is on one line, whatever line ends the title holds' );
$post->post_title = 'My Post';
ss_eq( 'foo, bar', $article['keywords'] ?? null, 'keywords === "foo, bar"' );
// 15.9.2: dateModified is the PROVENANCE COMMIT when there is one; the row's
// post_modified only without it. A title-tag override on every note bumped
// post_modified on all 43 and told Google every note changed that day.
ss_eq( '2026-06-02T00:00:00+00:00', $article['dateModified'] ?? null, 'without a provenance commit, dateModified is post_modified (the fallback)' );
$GLOBALS['__ss']['meta'][7]['_sn_prov_last_commit_gmt'] = '2026-05-20 10:30:00';
$article = sn_schema_article();
ss_eq( '2026-05-20T10:30:00+00:00', $article['dateModified'] ?? null, 'THE PIN: with a provenance commit, dateModified is the commit, not the later post_modified' );
unset( $GLOBALS['__ss']['meta'][7]['_sn_prov_last_commit_gmt'] );
ss_true( true === ( $article['isAccessibleForFree'] ?? null ), 'the Article says it is free to read' );
ss_true( isset( $article['license'] ) && false !== strpos( (string) $article['license'], '/license.xml' ), 'the Article names the RSL license the edge links as rel=license' );
ss_eq( 'Music', $article['articleSection'] ?? null, 'articleSection === first category name' );

// 15.7.0: a pillar PAGE (`_sn_pillar` meta) gets an Article too; a plain page does not.
echo "\n15.7.0: pillar pages carry an Article; plain pages do not\n";
$saved = $GLOBALS['__ss'];
$GLOBALS['__ss']['is_singular_post'] = false;
$GLOBALS['__ss']['is_page']          = true;
$GLOBALS['__ss']['queried']          = (object) array( 'ID' => 12, 'post_name' => 'over-detection', 'post_parent' => 0, 'post_content' => 'The essay body, five words.', 'post_date' => '2026-07-25 10:00:00' );
$GLOBALS['__ss']['meta']             = array( 12 => array( '_sn_pillar' => '1' ) );
$pillar = sn_schema_article();
ss_true( is_array( $pillar ) && 'Article' === $pillar['@type'] && 'https://example.com/notes/post-12/#article' === $pillar['@id'], 'a pillar page builds an Article with its own @id' );
ss_true( isset( $pillar['datePublished'], $pillar['dateModified'], $pillar['mainEntityOfPage'] ), 'with dates and mainEntityOfPage, what get-citation reads' );
$GLOBALS['__ss']['meta'] = array( 12 => array() );
ss_true( null === sn_schema_article(), 'a plain page (no _sn_pillar) builds none' );
$GLOBALS['__ss'] = $saved;

// T2 negative: no terms → keys absent.
echo "\nT2 negative: no terms → keywords/articleSection absent\n";
$GLOBALS['__ss']['terms'] = array(); // empty for all
$article2 = sn_schema_article();
ss_true( ! isset( $article2['keywords'] ), 'keywords absent when no tags' );
ss_true( ! isset( $article2['articleSection'] ), 'articleSection absent when no categories' );
// wordCount + timeRequired still present (content + reading-time fn exist).
ss_true( isset( $article2['wordCount'] ), 'wordCount still present (content non-empty)' );
ss_true( isset( $article2['timeRequired'] ), 'timeRequired still present (reading-time fn exists)' );

// T2 WP_Error guard: wp_get_post_terms returns WP_Error → keys absent, no fatal.
echo "\nT2 WP_Error guard: term lookup error → keys absent\n";
$GLOBALS['__ss']['terms'] = array(
	'7|post_tag' => new WP_Error_Stub(),
	'7|category' => new WP_Error_Stub(),
);
$article3 = sn_schema_article();
ss_true( ! isset( $article3['keywords'] ), 'keywords absent on WP_Error' );
ss_true( ! isset( $article3['articleSection'] ), 'articleSection absent on WP_Error' );

// ─── T3: Person ImageObject ──────────────────────────────────────────
echo "\nT3: Person image (og url → site-icon fallback → absent)\n";
$GLOBALS['__ss']['og_filter'] = null;
$GLOBALS['__ss']['settings']  = array( 'og.default_image_url' => 'https://example.com/og.png' );
$GLOBALS['__ss']['site_icon'] = '';
$person = sn_schema_person();
ss_eq( 'ImageObject', $person['image']['@type'] ?? null, 'Person.image.@type === ImageObject (og set)' );
ss_eq( 'https://example.com/og.png', $person['image']['url'] ?? null, 'Person.image.url === og url' );
ss_eq( 'https://example.com/#/schema/PersonImage', $person['image']['@id'] ?? null, 'Person.image.@id === PersonImage ref' );

// og empty + site-icon set → url is the icon.
$GLOBALS['__ss']['settings']  = array( 'og.default_image_url' => '' );
$GLOBALS['__ss']['site_icon'] = 'https://example.com/icon-512.png';
$person2 = sn_schema_person();
ss_eq( 'https://example.com/icon-512.png', $person2['image']['url'] ?? null, 'Person.image.url falls back to site-icon' );

// both empty → image key absent.
$GLOBALS['__ss']['settings']  = array( 'og.default_image_url' => '' );
$GLOBALS['__ss']['site_icon'] = '';
$person3 = sn_schema_person();
ss_true( ! isset( $person3['image'] ), 'Person.image absent when og + site-icon both empty' );
// sameAs/jobTitle/knowsAbout untouched.
ss_true( isset( $person3['sameAs'] ) && isset( $person3['jobTitle'] ) && isset( $person3['knowsAbout'] ), 'sameAs/jobTitle/knowsAbout untouched' );

// 2026-11: Person.name. The field when it is set, else the site title: a
// field saved empty printed "name": "". Never the page's author: one node,
// one name on every page.
echo "\nT3b: Person.name (the field, else the site title, the same on every page)\n";
$ss_was = array( $GLOBALS['__ss']['settings'], $GLOBALS['__ss']['is_singular_post'], $GLOBALS['__ss']['queried'] );
$GLOBALS['__ss']['settings']         = array( 'identity.person_name' => 'Juan Example' );
$GLOBALS['__ss']['is_singular_post'] = true;
$GLOBALS['__ss']['queried']          = (object) array( 'ID' => 9, 'post_author' => 5 );
ss_eq( 'Juan Example', sn_schema_person()['name'] ?? null, 'Person.name is the field when it is set' );
$GLOBALS['__ss']['settings'] = array( 'identity.person_name' => '' );
ss_eq( 'Example', sn_schema_person()['name'] ?? null, 'field empty, a post in view: the site title, never an empty name and never the post\'s author' );
$GLOBALS['__ss']['is_singular_post'] = false;
$GLOBALS['__ss']['queried']          = null;
ss_eq( 'Example', sn_schema_person()['name'] ?? null, 'field empty, no post in view: the same site title' );
list( $GLOBALS['__ss']['settings'], $GLOBALS['__ss']['is_singular_post'], $GLOBALS['__ss']['queried'] ) = $ss_was;

// REGRESSION (v4.8.1 adversarial fix 1): Person is the cross-URL-stable
// author+publisher entity. Its image must NOT vary per-post. The
// sn_og_image_url filter is per-post by design (og-card-generator returns the
// article's featured image/card on singular views), so Person.image must read
// the configured value DIRECTLY and bypass that filter. Register a hostile
// per-post filter and assert the stable configured value still wins.
echo "\nT3 regression: Person.image bypasses per-post sn_og_image_url filter\n";
$GLOBALS['__ss']['settings']  = array( 'og.default_image_url' => 'https://example.com/og.png' );
$GLOBALS['__ss']['site_icon'] = '';
$GLOBALS['__ss']['og_filter'] = function ( $value ) {
	return 'https://x/post-99.png';
};
$person4 = sn_schema_person();
ss_eq( 'https://example.com/og.png', $person4['image']['url'] ?? null, 'Person.image.url stays stable (configured value), NOT the per-post filtered url' );
$GLOBALS['__ss']['og_filter'] = null;

// ─── T4: CollectionPage ItemList ─────────────────────────────────────
echo "\nT4: CollectionPage mainEntity ItemList\n";
$GLOBALS['__ss']['is_home'] = true;
$p1 = new stdClass(); $p1->ID = 11; $p1->post_title = 'First';
$p2 = new stdClass(); $p2->ID = 12; $p2->post_title = 'Second';
$p3 = new stdClass(); $p3->ID = 13; $p3->post_title = 'Third';
$GLOBALS['__ss']['recent_posts'] = array( $p1, $p2, $p3 );
$coll = sn_schema_collection_page();
ss_eq( 'ItemList', $coll['mainEntity']['@type'] ?? null, 'mainEntity.@type === ItemList' );
ss_eq( 3, isset( $coll['mainEntity']['itemListElement'] ) ? count( $coll['mainEntity']['itemListElement'] ) : 0, 'itemListElement has 3 entries' );
ss_eq( 1, $coll['mainEntity']['itemListElement'][0]['position'] ?? null, 'first position === 1' );
ss_eq( 3, $coll['mainEntity']['itemListElement'][2]['position'] ?? null, 'third position === 3' );
// v6.24.0: each ListItem wraps an Article node carrying the SAME @id the
// single-note page mints (<permalink>#article), so Google reconciles the list
// with the full Article entities across pages instead of reading a bare URL list.
$elem0 = $coll['mainEntity']['itemListElement'][0] ?? array();
$item0 = $elem0['item'] ?? array();
ss_eq( 'Article', $item0['@type'] ?? null, 'each ListItem.item is an Article node' );
ss_true( false !== strpos( (string) ( $item0['@id'] ?? '' ), '#article' ), 'item.@id carries the #article anchor (reconciles with the single-page Article)' );
ss_true( ! empty( $item0['url'] ) && ! empty( $item0['headline'] ), 'item has url + headline' );
ss_eq( 'First', $item0['headline'] ?? null, 'first headline === stripped title' );
ss_true( ! empty( $item0['datePublished'] ), 'item carries datePublished' );

// The list names the notes without a password, numbered without a gap.
$locked = new stdClass(); $locked->ID = 14; $locked->post_title = 'With a password'; $locked->post_password = 'x';
$GLOBALS['__ss']['recent_posts'] = array( $p1, $locked, $p2 );
$listed = sn_schema_collection_page()['mainEntity']['itemListElement'] ?? array();
ss_eq( array( array( 1, 'First' ), array( 2, 'Second' ) ), array_map( static fn( $e ) => array( $e['position'], $e['item']['headline'] ), $listed ), 'the ItemList names only notes without a password' );

// empty get_posts → mainEntity absent.
$GLOBALS['__ss']['recent_posts'] = array();
$coll2 = sn_schema_collection_page();
ss_true( ! isset( $coll2['mainEntity'] ), 'mainEntity absent when no recent posts' );

// ─── T5: WebSite SearchAction ────────────────────────────────────────
echo "\nT5: WebSite potentialAction SearchAction\n";
$site = sn_schema_website();
ss_eq( 'SearchAction', $site['potentialAction']['@type'] ?? null, 'potentialAction.@type === SearchAction' );
ss_eq(
	'https://example.com/notes/?s={search_term_string}',
	$site['potentialAction']['target']['urlTemplate'] ?? null,
	'urlTemplate === <home>/notes/?s={search_term_string} (exact)'
);
ss_eq( 'EntryPoint', $site['potentialAction']['target']['@type'] ?? null, 'target.@type === EntryPoint' );
ss_eq( 'required name=search_term_string', $site['potentialAction']['query-input'] ?? null, 'query-input === required name=search_term_string' );
// {search_term_string} token survives JSON encoding.
$json = wp_json_encode_test( $site );
ss_true( false !== strpos( $json, '{search_term_string}' ), '{search_term_string} survives JSON_UNESCAPED_SLASHES encoding' );

// v4.14.2: JSON_HEX_TAG prevents a </script> breakout from any string field
// (e.g. an admin-set identity field). Behaviorally transparent to JSON-LD.
$breakout = wp_json_encode_test( array( 'name' => 'Evil</script><script>alert(1)</script>' ) );
ss_true( false === strpos( $breakout, '<' ), 'JSON_HEX_TAG escapes < so a string field cannot break out of <script>' );
ss_true( false === strpos( $breakout, '</script>' ), 'no literal </script> survives in the encoded JSON-LD' );
ss_eq( 'Evil</script><script>alert(1)</script>', json_decode( $breakout, true )['name'] ?? null, 'the escaped value round-trips intact via json_decode (transparent to JSON-LD consumers)' );

function wp_json_encode_test( $data ) {
	// Mirrors inc/seo-schema.php's JSON-LD emitter (v4.14.2 added JSON_HEX_TAG).
	return json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

// ─── T6: Person credentials (occupation / education / awards / memberships / worksFor) ───
echo "\nT6: Person credentials graph\n";
$GLOBALS['__ss']['settings'] = array();
$pc          = sn_schema_person();
$occupations = array_map( function ( $o ) { return $o['name'] ?? ''; }, (array) ( $pc['hasOccupation'] ?? array() ) );
ss_true( in_array( 'Music Producer', $occupations, true ), 'hasOccupation includes Music Producer' );
ss_true( in_array( 'Audio Engineer', $occupations, true ), 'hasOccupation includes Audio Engineer' );
ss_eq( 'CollegeOrUniversity', $pc['alumniOf'][0]['@type'] ?? null, 'alumniOf entries are CollegeOrUniversity' );
ss_eq( 'Full Sail University', $pc['alumniOf'][0]['name'] ?? null, 'alumniOf includes Full Sail University' );
ss_eq( 'Westcliff University', $pc['alumniOf'][1]['name'] ?? null, 'alumniOf includes Westcliff University' );
ss_true( in_array( 'Valedictorian, Full Sail University', (array) ( $pc['award'] ?? array() ), true ), 'award includes Full Sail valedictorian' );
ss_eq( 'The Recording Academy', $pc['memberOf'][0]['name'] ?? null, 'memberOf includes The Recording Academy' );
ss_eq( 'The Latin Recording Academy', $pc['memberOf'][1]['name'] ?? null, 'memberOf includes The Latin Recording Academy' );
ss_eq( 'Panacea', $pc['worksFor']['name'] ?? null, 'worksFor === Panacea' );
ss_eq( '2016', $pc['worksFor']['foundingDate'] ?? null, 'worksFor.foundingDate === 2016' );

// ─── T6b: Person.sameAs carries the ORCID identity link (v9.2.2) ───
// The /about page publicly displays an ORCID iD; sameAs is the reconciliation
// link search + answer engines use to fuse this Person with its authoritative
// researcher profile. The visible identifier must appear in the structured data
// too. Merged into the (filterable) sameAs with a dedupe guard, so a configured
// social-profile list is preserved and the ORCID is never duplicated.
echo "\nT6b: Person.sameAs ORCID identity link\n";
$orcid_url = 'https://orcid.org/0009-0006-8151-5920';

// empty settings → sameAs still carries the ORCID (emitted from code, not settings).
$GLOBALS['__ss']['settings'] = array();
$po = sn_schema_person();
ss_true( in_array( $orcid_url, (array) ( $po['sameAs'] ?? array() ), true ), 'sameAs includes the ORCID identity link (no configured profiles)' );

// configured social profiles are preserved; the ORCID is appended, not clobbered.
$GLOBALS['__ss']['settings'] = array(
	'social.same_as' => array( 'https://x.com/juan_lentino', 'https://linkedin.com/in/juanlentino' ),
);
$po2      = sn_schema_person();
$same_as2 = (array) ( $po2['sameAs'] ?? array() );
ss_true( in_array( 'https://x.com/juan_lentino', $same_as2, true ), 'sameAs keeps the configured social profiles' );
ss_true( in_array( $orcid_url, $same_as2, true ), 'sameAs appends the ORCID alongside social profiles' );

// idempotent: ORCID appears exactly once even if already present in the setting.
$GLOBALS['__ss']['settings'] = array( 'social.same_as' => array( $orcid_url ) );
$po3   = sn_schema_person();
$count = count( array_keys( (array) ( $po3['sameAs'] ?? array() ), $orcid_url, true ) );
ss_eq( 1, $count, 'ORCID appears exactly once (dedupe guard) when already configured' );
$GLOBALS['__ss']['settings'] = array();

// v9.4.0: the ORCID is ALSO emitted as an identifier PropertyValue (schema.org
// best practice, and what ORCID's own JSON-LD serves) alongside the sameAs link.
$pid = sn_schema_person();
ss_eq( 'PropertyValue', $pid['identifier']['@type'] ?? null, 'Person.identifier is a PropertyValue' );
ss_eq( $orcid_url, $pid['identifier']['value'] ?? null, 'identifier.value is the ORCID URL' );
ss_eq( 'ORCID', $pid['identifier']['propertyID'] ?? null, 'identifier.propertyID names ORCID' );

// ─── T7: ProfilePage on identity pages (mainEntity → Person) ───
echo "\nT7: ProfilePage on identity pages\n";
$GLOBALS['__ss']['is_singular_post'] = true;
$GLOBALS['__ss']['is_page']          = true;
$GLOBALS['__ss']['queried']          = (object) array( 'ID' => 9, 'post_title' => 'About', 'post_name' => 'about' );
$pp = sn_schema_webpage();
ss_eq( 'ProfilePage', $pp['@type'] ?? null, 'about → @type ProfilePage' );
ss_eq( 'https://example.com/#/schema/Person', $pp['mainEntity']['@id'] ?? null, 'ProfilePage.mainEntity → Person @id' );
$GLOBALS['__ss']['queried'] = (object) array( 'ID' => 10, 'post_title' => 'Random', 'post_name' => 'random-page' );
$wpg = sn_schema_webpage();
ss_eq( 'WebPage', $wpg['@type'] ?? null, 'non-identity page stays WebPage' );
ss_true( ! isset( $wpg['mainEntity'] ), 'non-identity page has no mainEntity' );
// 2026-10-22: pages carried no dateModified at all. Same clock as the Article
// and the sitemap lastmod: the provenance commit, else post_modified.
ss_eq( '2026-06-02T00:00:00+00:00', $wpg['dateModified'] ?? null, 'a WebPage carries dateModified (post_modified when no commit)' );
ss_eq( '2026-06-02T00:00:00+00:00', $pp['dateModified'] ?? null, 'a ProfilePage carries dateModified too' );
$GLOBALS['__ss']['meta'][10]['_sn_prov_last_commit_gmt'] = '2026-09-14 05:10:06';
$wpg = sn_schema_webpage();
ss_eq( '2026-09-14T05:10:06+00:00', $wpg['dateModified'] ?? null, 'a page with a provenance commit dates from the commit, as the sitemap lastmod does' );
unset( $GLOBALS['__ss']['meta'][10]['_sn_prov_last_commit_gmt'] );

// ─── T8: ProfessionalService + OfferCatalog on /services ───
echo "\nGroup: v10.0.0 — the virtual-route schema branch is removed\n";
// sn_schema_route_meta()/sn_seo_route_meta() are gone with the pages-to-CMS
// flip; real Pages take the is_singular() branch. Pinned by absence.
ss_true( ! function_exists( 'sn_schema_route_meta' ), 'sn_schema_route_meta() no longer exists' );
require_once __DIR__ . '/lib/inc-population.php'; // the module and its three parts files (split 2026-10-16)
$sn_schema_src = snt_test_seo_schema_src();
ss_true( '' !== $sn_schema_src && false === strpos( $sn_schema_src, 'sn_schema_route_meta()' ), 'no call site remains in seo-schema.php' );


// ─── v10.62.1: the breadcrumb REFERENCE tracks the breadcrumb NODE ───
// GSC (first detected 2026-05-18, homepage the one affected item): the
// WebPage builder emitted breadcrumb:{@id} unconditionally while
// sn_schema_breadcrumb_list() deliberately nulls on the front page — a
// dangling reference Google resolves to an empty breadcrumb (Missing field
// "itemListElement"). The two must share one gate.
echo "\nGroup: breadcrumb reference/node parity (v10.62.1)\n";
$GLOBALS['__ss']['is_singular_post'] = true;
$GLOBALS['__ss']['is_page']          = true;
$GLOBALS['__ss']['is_front_page']    = true;
$GLOBALS['__ss']['queried']          = (object) array( 'ID' => 11, 'post_title' => 'Home', 'post_name' => 'home' );
$front = sn_schema_webpage();
ss_true( is_array( $front ) && ! isset( $front['breadcrumb'] ), 'front page: WebPage carries NO breadcrumb reference (node is never built there)' );
ss_true( null === sn_schema_breadcrumb_list(), 'front page: the node builder still returns null (unchanged)' );

$GLOBALS['__ss']['is_front_page'] = false;
$GLOBALS['__ss']['queried']       = (object) array( 'ID' => 12, 'post_title' => 'Some Page', 'post_name' => 'some-page' );
$inner = sn_schema_webpage();
ss_true( isset( $inner['breadcrumb']['@id'] ), 'non-front page: the reference is present' );
$crumbs = sn_schema_breadcrumb_list();
ss_true( is_array( $crumbs ) && ! empty( $crumbs['itemListElement'] ), 'non-front page: the node exists with a non-empty itemListElement' );
ss_eq( $crumbs['@id'] ?? null, $inner['breadcrumb']['@id'] ?? 'MISSING', 'reference @id and node @id agree — the dangling-ref class is closed both ways' );

echo "\nGroup: the breadcrumb names the parents a visitor can open\n";
$GLOBALS['__ss']['queried']->post_parent = 41;
$GLOBALS['__ancestors'] = array( 41, 40 ); // nearest first, as core returns them.
$at = static fn( $list ) => array_column( $list['itemListElement'], 'position' );
ss_eq( array( 1, 2, 3, 4 ), $at( sn_schema_breadcrumb_list() ), 'home, two public parents, the page' );
$GLOBALS['__withdrawn'] = array( 40 );
ss_eq( array( 1, 2, 3 ), $at( sn_schema_breadcrumb_list() ), 'a parent that is not public is left out, and the positions stay in step' );
$GLOBALS['__withdrawn'] = array( 40, 41 );
ss_eq( array( 1, 2 ), $at( sn_schema_breadcrumb_list() ), 'with no public parent: home and the page' );
$GLOBALS['__ancestors'] = $GLOBALS['__withdrawn'] = array();
$GLOBALS['__ss']['queried']->post_parent = 0;

echo "\nGroup: a post with a password has no description in either node\n";
$was = $GLOBALS['__ss']['queried'];
$GLOBALS['__ss']['queried'] = (object) array( 'ID' => 13, 'post_title' => 'A note', 'post_name' => 'a-note', 'post_content' => '', 'post_excerpt' => 'Words of the post.', 'post_password' => '' );
ss_eq( array( 'Words of the post.', 'Words of the post.' ), array( sn_schema_article()['description'] ?? null, sn_schema_webpage()['description'] ?? null ), 'without one, the Article and the WebPage carry it' );
$GLOBALS['__ss']['queried']->post_password = 'x';
ss_eq( array( null, null, true, true ), array( sn_schema_article()['description'] ?? null, sn_schema_webpage()['description'] ?? null, isset( sn_schema_article()['headline'] ), isset( sn_schema_webpage()['name'] ) ), 'with one, neither does, and both keep their title' );
$GLOBALS['__ss']['queried'] = $was;

$GLOBALS['__ss']['is_front_page'] = false;

// ─── /notes: WebPage and CollectionPage must not share one @id (#1224) ───
// is_page('notes') is also_singular(), so both sn_schema_webpage() and
// sn_schema_collection_page() used to build for the same request, each
// minting '@id' => the /notes/ URL — one graph, two nodes, one @id.
echo "\nGroup: /notes duplicate @id (#1224)\n";
$GLOBALS['__ss']['is_singular_post'] = true;
$GLOBALS['__ss']['is_page']          = true;
$GLOBALS['__ss']['is_front_page']    = false;
$GLOBALS['__ss']['queried']          = (object) array( 'ID' => 20, 'post_title' => 'Notes', 'post_name' => 'notes' );
// 2026-11-17: GitHub in sameAs (linked on /resume); the full name as alternateName.
ss_true( in_array( 'https://github.com/juanlentino', (array) $pid['sameAs'], true ), 'sameAs includes the GitHub profile' );
ss_eq( array( 'Juan Martín Lentino', 'Juan Martin Lentino' ), $pid['alternateName'] ?? null, 'alternateName is the full name, with and without the accent' );
ss_true( false === stripos( json_encode( $pid ), 'Pablo' ), 'nothing names the unrelated namesake' );
$notes_webpage = sn_schema_webpage();
ss_true( null === $notes_webpage, 'sn_schema_webpage() returns null on /notes — CollectionPage owns that @id' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
