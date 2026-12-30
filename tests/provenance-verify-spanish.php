<?php
/**
 * /verify/ and /verificar/ are one document in two languages: which address
 * answers, what each one names as its own, the link between them, and the
 * sentences the scripts get. The sentences themselves: tests/spanish-marker.php
 * and tests/prov-verify-words.php.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/provenance-verify-spanish.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/spanish-page.php';
require SNT_PATH . 'inc/spanish-text.php';
require __DIR__ . '/lib/spanish-verify-site.php';

echo "The address\n";
ok( ! sn_prov_verify_is_request( '/verificar/' ), 'while the Spanish pages are not served, /verificar/ is not this page' );
$GLOBALS['route'] = 'tags';
ok( ! sn_prov_verify_is_request( '/verificar/' ), 'nor is it for another Spanish address' );
$GLOBALS['route'] = 'verify';
ok( sn_prov_verify_is_request( '/verificar' ) && sn_prov_verify_is_request( '/verificar/?note=abc&v=2' ), 'when they are, it is, with a slash and a query or without' );
ok( ! sn_prov_verify_is_request( '/verificar-algo/' ) && ! sn_prov_verify_is_request( '/madurez/verificar/' ), 'a path that only looks like it is not' );
ok( sn_prov_verify_is_request( '/verify/' ), 'and /verify/ stays' );

echo "\nThe document\n";
$uid = '3fa85f64-5717-4562-b3fc-2c963f66afa6';
draw( 'es' );
$es = verify_page( array( 'note' => $uid, 'v' => '3', 'kind' => 'page' ) );
undraw();
ok( 1 === ( $GLOBALS['rewritten'] ?? 0 ), 'the links of the Spanish document go through the same step as those of any Spanish page' );
draw( 'en' );
$en = verify_page( array( 'note' => $uid, 'v' => '3', 'kind' => 'page' ) );
undraw();
ok( 1 === $GLOBALS['rewritten'], 'those of the English one do not' );
$canonical = static fn( $html ) => preg_match( '~<link rel="canonical" href="([^"]+)">~', $html, $m ) ? $m[1] : '';
ok( 'https://example.com/verificar/' === $canonical( $es ) && 'https://example.com/verify/' === $canonical( $en ), 'each one names its own address' );
ok( false !== strpos( $es, 'content="noindex, nofollow"' ) && false !== strpos( $en, 'content="noindex, nofollow"' ), 'and neither is offered to a search' );
ok( false !== strpos( $es, '<html lang="es-AR">' ) && false !== strpos( $es, '<h1>Verificar una nota</h1>' ), 'the Spanish one says its language' );
ok( false !== strpos( $es, 'El registro <strong>no</strong> se borró.' ), 'the emphasis stays on the word it was on' );

echo "\nThe link to the other language\n";
$link = static fn( $html ) => preg_match( '~<a class="sn-lang-switch__seg"[^>]*>[^<]*</a>~', $html, $m ) ? html_entity_decode( $m[0], ENT_QUOTES ) : '';
ok( '<a class="sn-lang-switch__seg" href="https://example.com/verify/?note=' . $uid . '&v=3&kind=page" hreflang="en" lang="en">English</a>' === $link( $es ), 'the Spanish page has one, with the note being checked' );
ok( '<a class="sn-lang-switch__seg" href="https://example.com/verificar/?note=' . $uid . '&v=3&kind=page" hreflang="es-AR" lang="es-AR">Español</a>' === $link( $en ), 'and so has the English one' );
$bad = verify_page( array( 'note' => '"><script>x', 'v' => '3', 'kind' => 'page' ) );
ok( false !== strpos( $link( $bad ), 'href="https://example.com/verificar/"' ), 'without a valid note it carries nothing' );
$GLOBALS['ready'] = false;
ok( '' === $link( verify_page() ), 'while the theme cannot show the Spanish pages there is no link' );
$GLOBALS['ready'] = true;
$GLOBALS['pair']  = array();
ok( '' === $link( verify_page() ), 'and while the page has one language there is no link' );

echo "\nThe sentences of the scripts\n";
$island = static fn( $html ) => preg_match( '~<script type="application/json" id="sn-verify-words-data">(.*?)</script>~s', $html, $m ) ? json_decode( $m[1], true ) : null;
ok( null === $island( $en ), 'the English page prints none: the scripts say their own' );
$words = $island( $es );
ok( is_array( $words ) && 'PASA' === $words['PASS'] && ( include SNT_PATH . 'languages/es/verify-script.l10n.php' )['messages'] === $words, 'the Spanish page prints all of them, as data' );
ok( strpos( $es, 'id="sn-verify-words-data"' ) < strpos( $es, 'prov-verify-core.js' ), 'before the scripts that read them' );

result();
