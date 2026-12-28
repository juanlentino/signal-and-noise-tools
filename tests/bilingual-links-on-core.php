<?php
/**
 * A link on a Spanish page never leads to an English page that has a Spanish
 * one, and a link to a page only in English says so (inc/bilingual-links.php).
 * Runs on core's real WP_HTML_Tag_Processor, over the shipped Spanish texts
 * and over every way an address is typed.
 *
 * tools/crawl-spanish.php holds the same rule against a running site.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/bilingual-links-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

require_once __DIR__ . '/lib/wp-core-blocks.php';
$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
if ( ! is_file( "$inc/plugin.php" ) ) {
	echo "FAIL: core is not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n";
	echo "Result: 0 passed, 1 failed.\n";
	exit( 1 );
}
require "$inc/plugin.php";
require_once __DIR__ . '/lib/wp-core-kses.php';
function __( $s, $d = null ) { return $s; }
function wp_has_noncharacters( string $text ): bool { return false; }
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'sanitize_title' ) ) { function sanitize_title( $s ) { return strtolower( (string) $s ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $s ) { return $s; } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return (string) $s; } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }

// The site: every pair, by path, and two pages only in English. 1 is the front page.
$GLOBALS['pairs'] = array(
	'about' => 'sobre-mi', 'music' => 'musica', 'services' => 'servicios', 'services/music' => 'servicios/musica',
	'services/consulting' => 'servicios/consultoria', 'resume' => 'cv', 'contact' => 'contacto', 'contact/personal' => 'contacto/personal',
);
$GLOBALS['paths'] = array( 1 => 'home', 2 => 'inicio' );
$GLOBALS['meta']  = array( 2 => 1 );
foreach ( $GLOBALS['pairs'] as $en => $es ) {
	$GLOBALS['paths'][] = $en;
	$GLOBALS['paths'][] = $es;
	$GLOBALS['meta'][ array_key_last( $GLOBALS['paths'] ) ] = array_key_last( $GLOBALS['paths'] ) - 1;
}
$GLOBALS['paths'][] = 'notes';
$GLOBALS['paths'][] = 'about/uses';
$GLOBALS['paths'][] = 'later';
$GLOBALS['paths'][] = 'despues';
$GLOBALS['draft']   = array( array_key_last( $GLOBALS['paths'] ) );
$GLOBALS['meta'][ $GLOBALS['draft'][0] ] = $GLOBALS['draft'][0] - 1;
$GLOBALS['q']       = 2;
$GLOBALS['is404']   = false;
function get_page_by_path( $p, $o = 'OBJECT', $t = 'page' ) { $id = array_search( $p, $GLOBALS['paths'], true ); return $id ? (object) array( 'ID' => $id, 'post_name' => basename( $p ) ) : null; }
function get_post_meta( $id, $k, $s ) { return $GLOBALS['meta'][ $id ] ?? ''; }
function get_post_type( $id ) { return isset( $GLOBALS['paths'][ $id ] ) ? 'page' : false; }
function get_post_status( $id ) { return in_array( $id, $GLOBALS['draft'], true ) ? 'draft' : 'publish'; }
function get_post_field( $f, $id ) { return 'post_name' === $f ? basename( $GLOBALS['paths'][ $id ] ) : ''; }
function get_posts( $a ) { return array_keys( array_filter( $GLOBALS['meta'], static fn( $en, $id ) => (int) $en === (int) $a['meta_value'] && 'publish' === get_post_status( $id ), ARRAY_FILTER_USE_BOTH ) ); }
function get_option( $k, $d = false ) { return 'page_on_front' === $k ? 1 : $d; }
function get_queried_object_id() { return $GLOBALS['q']; }
function is_singular( $t = '' ) { return ! $GLOBALS['is404']; }
function is_404() { return $GLOBALS['is404']; }
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function get_permalink( $id ) { return 'https://x.test/' . $GLOBALS['paths'][ $id ] . '/'; }

require __DIR__ . '/../inc/bilingual.php';

/** The links of some HTML: [ [ address, hreflang, classes ], ... ]. */
function links( $html ) {
	$out = array();
	$t   = new WP_HTML_Tag_Processor( $html );
	while ( $t->next_tag( 'A' ) ) { $out[] = array( (string) $t->get_attribute( 'href' ), $t->get_attribute( 'hreflang' ), (string) $t->get_attribute( 'class' ) ); }
	return $out;
}

echo "Group: every pair, every way to type it\n";
$wrong = array();
foreach ( $GLOBALS['pairs'] as $en => $es ) {
	foreach ( array( "/$en", "/$en/", "https://x.test/$en", "https://x.test/$en/", "https://X.test/$en/", "http://x.test/$en/", " /$en/ " ) as $href ) {
		foreach ( array( '' => '', '?topic=Consulting' => '?topic=Consulting', '#how' => '#how', '?a=1&b=2#c' => '?a=1&b=2#c' ) as $tail => $kept ) {
			$got = links( sn_lang_links_in_spanish( '<p><a href="' . esc_html( rtrim( $href ) . $tail ) . '">ir</a></p>' ) )[0];
			if ( "https://x.test/$es/$kept" !== $got[0] || null !== $got[1] ) { $wrong[] = "$href$tail => {$got[0]}"; }
		}
	}
}
ok( ! $wrong, count( $GLOBALS['pairs'] ) . ' pairs, 28 ways each, all lead to the Spanish page with the query and fragment kept' . ( $wrong ? ': ' . implode( ', ', array_slice( $wrong, 0, 5 ) ) : '' ) );
ok( 'https://x.test/inicio/' === links( sn_lang_links_in_spanish( '<a href="/">x</a>' ) )[0][0], 'the front page leads to /inicio/' );

echo "\nGroup: the shipped Spanish texts\n";
foreach ( glob( __DIR__ . '/../inc/seed-content/{contacto*,servicios*}.html', GLOB_BRACE ) as $file ) {
	$out = array_filter( links( sn_lang_links_in_spanish( file_get_contents( $file ) ) ), static function ( $l ) {
		$path = trim( (string) sn_lang_link_path( $l[0], 'x.test' ), '/' );
		return isset( $GLOBALS['pairs'][ $path ] ) || ( '' === $path && null !== sn_lang_link_path( $l[0], 'x.test' ) );
	} );
	ok( ! $out, basename( $file ) . ' has no link to an English page that has a Spanish one' );
}

echo "\nGroup: a page only in English says so\n";
$h = sn_lang_links_in_spanish( '<p>Está <a href="/about/uses">Lo que uso</a>.</p>' );
ok( '<p>Está <a hreflang="en" href="/about/uses">Lo que uso<span class="sn-en-tag" lang="es"> (en inglés)</span></a>.</p>' === $h, 'the words are inside the link, so its name has them, with hreflang="en"' );
foreach ( array(
	'an icon keeps its name'                 => '<a href="/notes/" aria-label="Notas (en inglés)"><svg></svg></a>',
	'a link that says it is not told twice'  => '<a href="/notes/">Notas en inglés</a>',
	'nor one followed by the words'          => '<a href="/notes/">acá</a> (en inglés)',
) as $what => $in ) {
	ok( false === strpos( sn_lang_links_in_spanish( $in ), 'sn-en-tag' ) && 'en' === links( sn_lang_links_in_spanish( $in ) )[0][1], $what );
}

$h = sn_lang_links_in_spanish( '<a href="/notes/" aria-label="Notas: todas"><svg></svg></a><a href="/notes/" aria-label="Notas: todas">Notas</a>' );
ok( 2 === substr_count( $h, 'aria-label="Notas: todas (en inglés)"' ) && 1 === substr_count( $h, 'sn-en-tag' ), 'a link with a name of its own says it in the name too' );
$long = '<a href="/notes/">acá</a> (en inglés) ' . str_repeat( 'ñ', 60 );
ok( false === strpos( sn_lang_links_in_spanish( $long ) . sn_lang_links_in_spanish( str_replace( 'ñ ', '', $long . 'x' ) ), 'sn-en-tag' ) && false === strpos( sn_lang_links_in_spanish( '<a href="/notes/">acá</a>  (en inglés)' . str_repeat( 'ñ', 60 ) ), 'sn-en-tag' ), 'whatever letters follow' );

echo "\nGroup: what is left alone\n";
foreach ( array( 'https://other.test/about/', 'mailto:a@example.com', 'tel:+1', '#top', '', '/wp-content/uploads/a.pdf', '/resume.pdf', '?p=1', 'javascript:void(0)', '//other.test/music/', '/?s=mix', '/?p=5', 'https://x.test/?a=1&page_id=9' ) as $href ) {
	$in = '<a href="' . $href . '">x</a>';
	ok( $in === sn_lang_links_in_spanish( $in ), '' === $href ? 'an empty address' : $href );
}
$switch = '<a class="sn-lang-switch__seg" href="https://x.test/about/" hreflang="en">EN</a>';
ok( $switch === sn_lang_links_in_spanish( $switch ), 'the EN | ES switch still leads to English' );
$es = '<a href="/musica/">Música</a>';
ok( $es === sn_lang_links_in_spanish( $es ), 'a Spanish link' );
$es = '<a href="/musica/" hreflang="es">Música</a>';
ok( $es === sn_lang_links_in_spanish( $es ), 'and one that says it is Spanish' );
$en = '<a href="/music/" hreflang="en">Music</a>';
ok( '/music/' === links( sn_lang_links_in_spanish( $en ) )[0][0] && false !== strpos( sn_lang_links_in_spanish( $en ), 'sn-en-tag' ), 'a link typed as English keeps its address and says so' );

echo "\nGroup: the contact page is not loaded ahead of a click\n";
ok( 'no-prerender no-prefetch' === links( sn_lang_links_in_spanish( '<a href="/contact/">x</a>' ) )[0][2] && 'no-prerender no-prefetch' === links( sn_lang_links_in_spanish( '<a href="/contacto/">x</a>' ) )[0][2], 'core\'s two classes, whichever address was typed' );
ok( 'no-prerender no-prefetch' === links( sn_lang_links_in_spanish( '<a href="/contact/personal/">x</a>' ) )[0][2], 'nor the page under it' );
ok( '' === links( sn_lang_links_in_spanish( '<a href="/music/">x</a>' ) )[0][2], 'other links have none' );

echo "\nGroup: a draft is not a counterpart\n";
$l = links( sn_lang_links_in_spanish( '<a href="/later/">x</a>' ) )[0];
ok( '/later/' === $l[0] && 'en' === $l[1], 'until the Spanish page is published the link stays English and says so' );

echo "\nGroup: only on a Spanish page\n";
$armed = static function () { remove_all_filters( 'wp_template_enhancement_output_buffer' ); do_action( 'wp_before_include_template' ); return (bool) has_filter( 'wp_template_enhancement_output_buffer' ); };
ok( $armed(), '/inicio/ is read' );
$GLOBALS['q'] = 1;
ok( ! $armed(), 'the English home is not' );
$GLOBALS['is404'] = true; $GLOBALS['q'] = 0;
foreach ( array( '/servicios/nada/' => 'es', '/musica/x?y=1' => 'es', '/es/' => 'es', '/services/nothing/' => 'en', '/nada/' => 'en' ) as $uri => $lang ) {
	$_SERVER['REQUEST_URI'] = $uri;
	ok( $lang === sn_lang_current(), "not found: $uri is read as $lang" );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
