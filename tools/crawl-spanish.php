<?php
/**
 * Read every page of the site as a visitor gets it and say where a reader who
 * starts in Spanish would leave Spanish. Reads only.
 *
 *   php tools/crawl-spanish.php https://juanlentino.com
 *
 * On a Spanish page it reports: a link to an English page that has a Spanish
 * one; a link to a page only in English that does not say so; a broken link;
 * a switch that misses the page's own pair; and a wrong lang, canonical,
 * hreflang, og:locale, title, description or sitemap entry. On an English
 * page: a link to a Spanish page outside the switch. Exit code 1 when it
 * finds any. The page reader is tools/lib/spanish-page.php.
 *
 * tests/bilingual-links-on-core.php holds the same rule in CI, on the code
 * that writes the links.
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
require __DIR__ . '/lib/spanish-page.php';

$base = rtrim( (string) ( $argv[1] ?? '' ), '/' );
if ( ! preg_match( '~^https?://[^/]+$~', $base ) ) {
	fwrite( STDERR, "Give the site's address: php tools/crawl-spanish.php https://juanlentino.com\n" );
	exit( 2 );
}

$sitemap = sn_crawl_get( array( $base . '/wp-sitemap-posts-page-1.xml' ) );
preg_match_all( '~<loc>([^<]+)</loc>~', (string) reset( $sitemap )['body'], $m );
$listed = array_map( 'sn_crawl_key', $m[1] );
$pages  = array();
$todo   = array_unique( array_merge( array( $base . '/', $base . '/inicio/' ), $m[1] ) );
$bad    = array();

// Every page of the sitemap, then what the Spanish ones link to.
while ( $todo ) {
	$found = array();
	foreach ( sn_crawl_get( $todo ) as $url => $r ) {
		$page = sn_crawl_page( $r, $base );
		$pages[ sn_crawl_key( $url ) ] = $page;
		foreach ( 'es' === $page['lang2'] ? $page['links'] : array() as $link ) {
			$found[ sn_crawl_key( $link['url'] ) ] = $link['url'];
		}
	}
	$todo = array_values( array_diff_key( $found, $pages ) );
}

foreach ( $pages as $url => $page ) {
	$es  = 'es' === $page['lang2'];
	$say = static function ( $what ) use ( &$bad, $url, $base ) {
		$bad[] = substr( $url, strlen( $base ) ) . '  ' . $what;
	};
	foreach ( $page['links'] as $link ) {
		$to = $pages[ sn_crawl_key( $link['url'] ) ] ?? null;
		if ( $link['switch'] ) {
			if ( sn_crawl_key( $link['url'] ) !== sn_crawl_key( $page['alternates'][ $es ? 'en' : 'es' ] ?? '' ) && $page['alternates'] ) {
				$say( "the switch goes to {$link['url']}, not to this page's pair" );
			}
			continue;
		}
		if ( null === $to ) {
			continue;
		}
		if ( ! $es ) {
			if ( 'es' === $to['lang2'] ) {
				$say( "\"{$link['name']}\" goes to the Spanish {$link['url']}" );
			}
			continue;
		}
		if ( $to['status'] >= 400 ) {
			$say( "\"{$link['name']}\" is broken: {$link['url']} ({$to['status']})" );
		} elseif ( 'es' !== $to['lang2'] && isset( $to['alternates']['es'] ) ) {
			$say( "\"{$link['name']}\" goes to English {$link['url']}; the Spanish page is {$to['alternates']['es']}" );
		} elseif ( 'es' !== $to['lang2'] && ( ! $link['says'] || 'en' !== $link['hreflang'] ) ) {
			$say( "\"{$link['name']}\" does not say that {$link['url']} is in English" );
		}
	}
	if ( ! $es || 200 !== $page['status'] ) {
		continue;
	}
	$en = $pages[ sn_crawl_key( $page['alternates']['en'] ?? '' ) ] ?? null;
	foreach ( array(
		"lang is {$page['lang']}"                       => 'es-AR' === $page['lang'],
		"canonical is {$page['canonical']}"             => sn_crawl_key( $page['canonical'] ) === $url,
		"og:locale is {$page['locale']}"                => 'es_AR' === $page['locale'],
		'hreflang is not en, es and x-default'          => array( 'en', 'es', 'x-default' ) === array_keys( $page['alternates'] ),
		'the English page does not name this one back'  => $en && sn_crawl_key( $en['alternates']['es'] ?? '' ) === $url,
		'the title is missing or the English one'       => '' !== $page['title'] && $en && $en['title'] !== $page['title'],
		'the description is missing or in English'      => '' !== $page['description'] && ! preg_match( '~\b(?:the|and|with|for)\b~i', $page['description'] ),
		'it has no switch'                              => (bool) array_filter( array_column( $page['links'], 'switch' ) ),
		'the sitemap does not list it'                  => in_array( $url, $listed, true ),
	) as $what => $right ) {
		if ( ! $right ) {
			$say( $what );
		}
	}
}

$spanish = array_filter( $pages, static fn( $p ) => 'es' === $p['lang2'] );
echo $bad ? implode( "\n", $bad ) . "\n" : '';
printf( "%d pages read, %d in Spanish, %d links on those, %d problems.\n", count( $pages ), count( $spanish ), array_sum( array_map( static fn( $p ) => count( $p['links'] ), $spanish ) ), count( $bad ) );
exit( $bad || ! $spanish ? 1 : 0 );
