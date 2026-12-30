<?php
/**
 * What tools/crawl-spanish.php needs to know about one page.
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

/**
 * A page's address without its query, fragment and last slash.
 *
 * @param string $url Address.
 * @return string
 */
function sn_crawl_key( $url ) {
	return rtrim( (string) preg_replace( '~[?#].*$~', '', html_entity_decode( (string) $url ) ), '/' );
}

/**
 * Read addresses, six at a time.
 *
 * @param string[] $urls Addresses.
 * @return array<string,array{status:int,body:string,url:string}>
 */
function sn_crawl_get( $urls ) {
	$out = array();
	foreach ( array_chunk( $urls, 6 ) as $six ) {
		$all = curl_multi_init();
		$one = array();
		foreach ( $six as $url ) {
			$one[ $url ] = curl_init( $url );
			curl_setopt_array( $one[ $url ], array( CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'crawl-spanish' ) );
			curl_multi_add_handle( $all, $one[ $url ] );
		}
		do {
			curl_multi_exec( $all, $running );
			curl_multi_select( $all );
		} while ( $running );
		foreach ( $one as $url => $c ) {
			$out[ $url ] = array(
				'status' => (int) curl_getinfo( $c, CURLINFO_RESPONSE_CODE ),
				'body'   => (string) curl_multi_getcontent( $c ),
				'url'    => (string) curl_getinfo( $c, CURLINFO_EFFECTIVE_URL ),
			);
		}
	}
	return $out;
}

/**
 * One page, read.
 *
 * @param array  $r    A sn_crawl_get() row.
 * @param string $base The site's address.
 * @return array
 */
function sn_crawl_page( $r, $base ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . ( '' === $r['body'] ? '<p></p>' : $r['body'] ) );
	$x    = new DOMXPath( $dom );
	$get  = static fn( $q ) => trim( (string) $x->evaluate( "string($q)" ) );
	$page = array(
		'status'      => $r['status'],
		'lang'        => $get( '/html/@lang' ),
		'lang2'       => substr( $get( '/html/@lang' ), 0, 2 ),
		'canonical'   => $get( '//link[@rel="canonical"]/@href' ),
		'locale'      => $get( '//meta[@property="og:locale"]/@content' ),
		'title'       => $get( '//title' ),
		'description' => $get( '//meta[@name="description"]/@content' ),
		'noindex'     => false !== strpos( $get( '//meta[@name="robots"]/@content' ), 'noindex' ),
		'alternates'  => array(),
		'pair'        => '',
		'links'       => array(),
	);
	foreach ( $x->query( '//link[@rel="alternate"][@hreflang]' ) as $l ) {
		$page['alternates'][ $l->getAttribute( 'hreflang' ) ] = $l->getAttribute( 'href' );
	}
	foreach ( $x->query( '//body//a[@href]' ) as $a ) {
		$href = trim( $a->getAttribute( 'href' ) );
		$url  = '/' === substr( $href, 0, 1 ) && '//' !== substr( $href, 0, 2 ) ? $base . $href : $href;
		if ( 0 !== strpos( $url . '/', $base . '/' ) || preg_match( '~/wp-(admin|content|json|login)|\.[a-z0-9]{1,8}$~i', sn_crawl_key( $url ) ) && sn_crawl_key( $url ) !== $base ) {
			continue;
		}
		$text   = trim( (string) preg_replace( '~\s+~u', ' ', $a->textContent ) );
		$after  = $a->nextSibling ? substr( ltrim( $a->nextSibling->textContent ), 0, 24 ) : '';
		$seen   = '' === $text ? $a->getAttribute( 'aria-label' ) : $text . $after;
		$page['links'][] = array(
			'url'      => $url,
			'name'     => '' === $text ? $a->getAttribute( 'aria-label' ) : $text,
			'says'     => false !== mb_stripos( $seen, 'en inglés' ),
			'hreflang' => $a->getAttribute( 'hreflang' ),
			'switch'   => false !== strpos( $a->getAttribute( 'class' ), 'sn-lang-switch__seg' ),
		);
	}
	// The page in the other language: hreflang names it, and so does the switch,
	// which a note not yet read by the owner has without hreflang.
	$switch       = array_column( array_filter( $page['links'], static fn( $l ) => $l['switch'] ), 'url' );
	$page['pair'] = sn_crawl_key( $page['alternates'][ 'es' === $page['lang2'] ? 'en' : 'es' ] ?? $switch[0] ?? '' );
	return $page;
}
