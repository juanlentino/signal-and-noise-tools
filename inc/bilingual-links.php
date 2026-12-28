<?php
/**
 * Signal & Noise Tools: a reader who starts in Spanish stays in Spanish.
 *
 * On a Spanish page every link inside the site goes to the Spanish page when
 * there is one, wherever the link was typed: the menu, the body, a button, the
 * footer, the form. When the page is only in English the link says so, with a
 * small visible "(en inglés)" and hreflang="en". The stored text is not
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
	$id = '/' === $path ? (int) get_option( 'page_on_front' ) : (int) ( get_page_by_path( trim( $path, '/' ) )->ID ?? 0 );
	if ( $id && sn_lang_en_counterpart( $id ) ) {
		return array( 'lang' => 'es', 'url' => (string) $href );
	}
	$es = $id ? sn_lang_es_counterpart( $id ) : 0;
	if ( ! $es ) {
		return array( 'lang' => 'en', 'url' => (string) $href );
	}
	$query    = (string) wp_parse_url( $href, PHP_URL_QUERY );
	$fragment = (string) wp_parse_url( $href, PHP_URL_FRAGMENT );
	return array(
		'lang' => 'es',
		'url'  => sn_lang_page_url( $es ) . ( '' === $query ? '' : '?' . $query ) . ( '' === $fragment ? '' : '#' . $fragment ),
	);
}

/**
 * Is this the address of the Spanish contact page? It is a form page, so the
 * browser is told not to load it ahead of a click (core's own class for that;
 * /contact/* is in the site's list, inc/speculation-rules.php).
 *
 * @param string $url An address on this site.
 * @return bool
 */
function sn_lang_link_is_form( $url ) {
	$page = get_page_by_path( trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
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
		$says = null !== $tags->get_attribute( 'hreflang' );
		if ( 'es' === $target['lang'] && ! $says ) {
			if ( $target['url'] !== $href ) {
				$tags->set_attribute( 'href', $target['url'] );
			}
			if ( sn_lang_link_is_form( $target['url'] ) ) {
				$tags->add_class( 'no-prerender' );
				$tags->add_class( 'no-prefetch' );
			}
			continue;
		}
		if ( ! $says ) {
			$tags->set_attribute( 'hreflang', 'en' );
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
