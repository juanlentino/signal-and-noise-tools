<?php
/**
 * /estadisticas/ and /stats/ (inc/public-stats.php): one payload for both,
 * stored in English, and words, figures, dates, percents and countries made at
 * print in the language of the page. A translated page nobody has read is not
 * named on either.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/public-stats-spanish.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/spanish-page.php';
require SNT_PATH . 'inc/spanish-text.php';
require __DIR__ . '/lib/spanish-stats-site.php';

$has  = static fn( $html, $text ) => false !== strpos( $html, $text );
$data = static fn() => $GLOBALS['transients'][ SN_PUBLIC_STATS_CACHE_KEY ];

$GLOBALS['links']  = array( 88 => 'https://example.com/privacidad/' );
draw( 'en' );
$en        = stats_page();
$stored_en = $data();
draw( 'es' );
$es        = stats_page();
$stored_es = $data();

echo "One payload\n";
ok( $stored_en === $stored_es, 'the payload stored under the Spanish page is the English page\'s, to the byte' );
ok( array( 'US', 'DE', 'Other' ) === array_column( $stored_es['countries'], 'label' ), 'a country is stored as its code' );
ok( array( 'Google', 'Direct', 'Other' ) === array_column( $stored_es['sources'], 'label' ), 'a source is stored by its English label' );
ok( $es === call_user_func( $GLOBALS['shortcodes']['sn_public_stats'] ), 'the second render, from the stored payload, is the same page' );
delete_transient( SN_PUBLIC_STATS_CACHE_KEY );
$GLOBALS['transients'][ SN_PUBLIC_STATS_CACHE_KEY ] = $stored_en;
ok( $es === call_user_func( $GLOBALS['shortcodes']['sn_public_stats'] ), 'and so is one drawn from the payload the English page stored' );

echo "\nIn Spanish\n";
$day = static fn( $back ) => (int) gmdate( 'j', time() - $back * DAY_IN_SECONDS ) . ' ' . substr( SN_ES_MONTHS[ (int) gmdate( 'n', time() - $back * DAY_IN_SECONDS ) - 1 ], 0, 3 );
ok( $has( $es, '>12.345<' ) && ! $has( $es, '12,345' ), 'figures: 12.345' );
ok( $has( $es, $day( 3 ) ) && $has( $es, $day( 30 ) ), 'days: ' . $day( 3 ) );
ok( $has( $es, '>73 %<' ) && $has( $es, '>&lt;1 %<' ) && $has( $es, '<dd>48 %</dd>' ) && 0 === preg_match( '/>[^<>]*\d%/', $es ), 'percents: 73 %, never 73%' );
ok( $has( $es, '<dd>1 min 05 s</dd>' ), 'a time: 1 min 05 s' );
ok( $has( $es, '>Estados Unidos<' ) && $has( $es, '>Alemania<' ), 'countries by their name in Spanish' );
ok( $has( $es, '>Directo<' ) && $has( $es, '>Google<' ) && 2 === substr_count( $es, '>Otros<' ), 'sources: Directo, a brand as it is, Otros' );
ok( $has( $es, '<dd>2.700</dd>' ), 'the reads' );
ok( $has( $es, 'style="width:72.904' ), 'a width is for the browser: it keeps its point' );
ok( $has( $es, '<a href="https://example.com/notes/alpha/" hreflang="en" lang="en">Alpha &amp; the' ), 'a page in English is named by its own title, marked as English, and its link stays on it' );
ok( $has( $es, '<a href="https://example.com/privacidad/">Privacidad</a>' ), 'a page in Spanish needs no mark' );
ok( $has( $es, '<a href="https://example.com/" hreflang="en">Inicio</a>' ), 'Home is said in Spanish' );

echo "\nIn English, as before\n";
foreach ( array( '>12,345<', '>73%<', '>&lt;1%<', '<dd>48%</dd>', '<dd>1m 05s</dd>', '>United States<', '>Direct<', '>Other<', '<dd>2,700</dd>', '<a href="https://example.com/">Home</a>', '<a href="https://example.com/notes/alpha/">Alpha &amp; the', '<a href="https://example.com/privacidad/" lang="es">Privacidad</a>' ) as $text ) {
	ok( $has( $en, $text ), $text );
}

echo "\nA translated page nobody has read\n";
$GLOBALS['links'] = array( 88 => 'https://example.com/privacidad/', 99 => 'https://example.com/notas/uno/' );
$GLOBALS['posts'] = array( (object) array( 'ID' => 88 ), (object) array( 'ID' => 99 ) );
$GLOBALS['unread'] = array( 88 );
ok( array( '/', '/notas/uno', '/notes/alpha' ) === ( static function ( $p ) { sort( $p ); return array_values( array_unique( $p ) ); } )( sn_public_stats_own_paths() ), 'its address is not on the list of Most read' );
ok( '' === sn_public_stats_path_label( '/privacidad/' ), 'a page has no label' );
ok( 'La nota uno' === sn_public_stats_path_label( '/notas/uno/' ), 'a note that was read keeps its own' );
$GLOBALS['unread'] = array( 99 );
ok( 'Privacidad' === sn_public_stats_path_label( '/privacidad/' ) && '' === sn_public_stats_path_label( '/notas/uno/' ), 'the same for a note' );

echo "\nThe live strip's words\n";
$island = static fn( $html ) => json_decode( preg_match( '#id="sn-live-now-config">(.*?)</script>#s', $html, $m ) ? $m[1] : '', true );
ok( array( 'not read', '', 'Home' ) === array( $island( $en )['notRead'], $island( $en )['locale'], $island( $en )['home'] ), 'in English' );
ok( array( 'sin datos', 'es-AR', 'Inicio' ) === array( $island( $es )['notRead'], $island( $es )['locale'], $island( $es )['home'] ), 'in Spanish' );

$live = static function ( $words, $answer ) {
	$cmd = 'node ' . escapeshellarg( __DIR__ . '/js/live-now-public.js' ) . ' ' . escapeshellarg( $answer ) . ' ' . escapeshellarg( json_encode( $words ) );
	return json_decode( (string) shell_exec( $cmd ), true )['after'] ?? array();
};
$answer = json_encode( array( 'now' => 1200, 'today' => null, 'fetched' => 1798548800, 'pages' => array( array( 'label' => 'Home', 'url' => 'https://example.com/', 'readers' => 1 ), array( 'label' => 'Alpha', 'url' => 'https://example.com/notes/alpha/', 'readers' => 1199 ), array( 'label' => 'Privacidad', 'url' => 'https://example.com/privacidad/', 'readers' => 2, 'lang' => 'es' ) ) ) );
$says   = $live( $island( $es ), $answer );
ok( array( '1.200', 'sin datos' ) === array( $says['now'] ?? '', $says['today'] ?? '' ), 'the strip writes 1.200, and sin datos for what the answer leaves out' );
ok( array( 'Inicio: 1 lector', 'Alpha: 1.199 lectores', 'Privacidad: 2 lectores' ) === ( $says['rows'] ?? null ), 'who reads what, with Home by its name here' );
ok( array( array( 'hreflang' => 'en' ), array( 'hreflang' => 'en', 'lang' => 'en' ), array() ) === ( $says['marks'] ?? null ), 'a page in English is marked as it is in Most read, one in Spanish needs no mark' );
ok( array( array(), array(), array( 'lang' => 'es' ) ) === ( $live( $island( $en ), $answer )['marks'] ?? null ), 'the English page marks the one in Spanish only' );
ok( 1 === preg_match( '/^Actualizado: \d\d:\d\d/', $says['meta'] ?? '' ), 'the hour: ' . ( $says['meta'] ?? '' ) );
$says = $live( $island( $es ), 'fail' );
ok( array( 'sin datos', 'Sin medición en este momento.' ) === array( $says['now'] ?? '', $says['meta'] ?? '' ), 'a failed read says so' );
$says = $live( array(), $answer );
ok( 'not read' === ( $says['today'] ?? '' ) && 'Home: 1 reader' === ( $says['rows'][0] ?? '' ), 'without those settings the words are the English ones' );

echo "\nWhere the row of the live list gets its language\n";
ok( array( 'Privacidad', 'https://example.com/privacidad/', 'es' ) === sn_analytics_live_pages_resolve( '/privacidad/' ), 'a page in Spanish says so' );
ok( 2 === count( sn_analytics_live_pages_resolve( '/notes/alpha/' ) ), 'one in English says nothing' );

result();
