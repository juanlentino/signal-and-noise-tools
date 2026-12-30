<?php
/**
 * Signal & Noise Tools: a reader who starts in Spanish stays in Spanish.
 *
 * On a Spanish page every link inside the site goes to the Spanish page when
 * there is one, wherever the link was typed: the menu, the body, a button, the
 * footer, the form. When the page is only in English the link says so, with a
 * "(en inglés)" for a screen reader and hreflang="en". The stored text is not
 * changed: this works on the finished page, through core's own filter for it
 * (wp_template_enhancement_output_buffer), and only on a Spanish page. An
 * English page is not buffered and leaves as it was.
 *
 * A link that already carries hreflang keeps its address: it says where it
 * goes (the EN | ES switch, the newest note on /inicio/).
 *
 * Loaded by inc/bilingual.php. See that file's header for the model.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_LANG_EN_LABEL = '(en inglés)';

/**
 * The path a link opens as a page of this site, or null when it opens
 * something else: another site, a file, a place on the same page, mail.
 *
 * @param string $href The link's address.
 * @param string $host This site's host.
 * @return string|null Path with a leading slash.
 */
function sn_lang_link_path( $href, $host ) {
	$href  = trim( (string) $href );
	$parts = wp_parse_url( $href );
	if ( '' === $href || '#' === $href[0] || ! is_array( $parts ) ) {
		return null;
	}
	if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
		return null;
	}
	if ( isset( $parts['host'] ) && strtolower( $parts['host'] ) !== strtolower( (string) $host ) ) {
		return null;
	}
	$path = (string) ( $parts['path'] ?? ( isset( $parts['host'] ) ? '/' : '' ) );
	if ( '' === $path || '/' !== $path[0] || preg_match( '~^/wp-(?:admin|content|includes|json|login)|\.[a-z0-9]{1,8}$~i', $path ) ) {
		return null;
	}
	return $path;
}

/**
 * Where a link on a Spanish page should go.
 *
 * @param string $href The link's address.
 * @return array{lang:string,url:string}|null 'es' with the address to use,
 *                                            'en' for a page only in English, null to leave it alone.
 */
function sn_lang_link_target( $href ) {
	$path = sn_lang_link_path( $href, (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	if ( null === $path ) {
		return null;
	}
	$query = (string) wp_parse_url( $href, PHP_URL_QUERY );
	if ( '/' === $path && preg_match( '~(?:^|&)(?:s|p|page_id)=~', $query ) ) {
		return null; // A search or a post by its number, not the front page.
	}
	if ( 0 === strpos( $path, '/' . SN_NOTE_ES_SLUG . '/' ) ) {
		return array( 'lang' => 'es', 'url' => (string) $href ); // The list of notes in Spanish, or one of them.
	}
	$route = sn_lang_route_link( $path );
	if ( '' !== $route ) {
		return array( 'lang' => 'es', 'url' => $route );
	}
	$id = '/' === $path ? (int) get_option( 'page_on_front' ) : (int) ( get_page_by_path( trim( $path, '/' ) )->ID ?? 0 );
	if ( ! $id && preg_match( '~^/notes/([^/]+)/?$~', $path, $note ) ) {
		$id = (int) ( get_page_by_path( $note[1], OBJECT, 'post' )->ID ?? 0 );
	}
	if ( $id && sn_lang_en_counterpart( $id ) ) {
		return array( 'lang' => 'es', 'url' => (string) $href );
	}
	$es = $id ? sn_lang_es_counterpart( $id ) : 0;
	if ( ! $es ) {
		return array( 'lang' => 'en', 'url' => (string) $href );
	}
	$fragment = (string) wp_parse_url( $href, PHP_URL_FRAGMENT );
	return array(
		'lang' => 'es',
		'url'  => sn_lang_page_url( $es ) . ( '' === $query ? '' : '?' . $query ) . ( '' === $fragment ? '' : '#' . $fragment ),
	);
}

/**
 * Is this the address of the Spanish contact page or a page under it? The
 * browser is told not to load those ahead of a click (core's own classes for
 * that), as inc/speculation-rules.php asks for /contact/*. The theme's
 * EN | ES switch asks too.
 *
 * @param string $url An address on this site.
 * @return bool
 */
function sn_lang_link_is_form( $url ) {
	$page = get_page_by_path( explode( '/', trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) )[0] );
	return $page && 'contact' === sn_lang_effective_slug( $page );
}

/**
 * The finished page with its links in the reader's language.
 *
 * @param string $html The page.
 * @return string
 */
function sn_lang_links_in_spanish( $html ) {
	require_once __DIR__ . '/bilingual-links-tags.php'; // Here, so the file can extend core's class.
	$tags = new SN_Lang_Link_Tags( (string) $html );
	while ( $tags->next_tag( 'A' ) ) {
		$href   = $tags->get_attribute( 'href' );
		$target = is_string( $href ) ? sn_lang_link_target( $href ) : null;
		if ( null === $target || $tags->has_class( 'sn-lang-switch__seg' ) ) {
			continue;
		}
		$says = $tags->get_attribute( 'hreflang' );
		if ( 'es' === $target['lang'] && 'en' !== $says ) {
			if ( null === $says && $target['url'] !== $href ) {
				$tags->set_attribute( 'href', $target['url'] );
			}
			if ( sn_lang_link_is_form( $target['url'] ) ) {
				$tags->add_class( 'no-prerender' );
				$tags->add_class( 'no-prefetch' );
			}
			continue;
		}
		if ( null === $says ) {
			$tags->set_attribute( 'hreflang', 'en' );
		}
		$name = $tags->get_attribute( 'aria-label' );
		if ( is_string( $name ) && '' !== trim( $name ) && false === mb_stripos( $name, 'en inglés' ) ) {
			$tags->set_attribute( 'aria-label', $name . ' ' . SN_LANG_EN_LABEL );
		}
		$tags->say_english( SN_LANG_EN_LABEL );
	}
	return $tags->get_updated_html();
}

/**
 * Arm the page filter on a Spanish page only.
 */
function sn_lang_links_arm() {
	if ( 'es' === sn_lang_current() ) {
		add_filter( 'wp_template_enhancement_output_buffer', 'sn_lang_links_in_spanish' );
	}
}
add_action( 'wp_before_include_template', 'sn_lang_links_arm' );
