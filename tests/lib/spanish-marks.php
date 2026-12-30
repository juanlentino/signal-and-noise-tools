<?php
/**
 * Reads a page drawn with $GLOBALS['marking'] on and lists what it says that
 * did not come from the Spanish files. Needs tests/lib/spanish-page.php and
 * inc/spanish-text.php.
 */

$GLOBALS['ever'] = array(); // the English of every sentence that was drawn, asked for or looked up.

/**
 * The words of $html that a visitor reads and no translation gave: text, and
 * the attributes that are read aloud or shown. Left out: what is between two
 * marks, a sentence the lookup found in the files, anything marked as English,
 * numbers, and $names (names, titles and words that are data).
 *
 * @param string   $html  The page.
 * @param string[] $names Text that is right as it is.
 * @return string[]
 */
function bare_text( $html, array $names = array() ) {
	$html = (string) preg_replace( '~<(script|style)\b.*?</\1>~s', '', $html );
	do { // the innermost first: a sentence can hold another.
		$html = (string) preg_replace( '~⟦[^⟦⟧]*⟧~u', '', $html, -1, $found );
	} while ( $found > 0 );
	$html = (string) preg_replace( '~<(\w+)\b[^>]*\slang="en"[^>]*>.*?</\1>~s', '', $html );
	preg_match_all( '~\s(?:aria-label|title|placeholder|alt)="([^"]*)"|<meta name="description" content="([^"]*)"|>([^<]+)<~', ">$html<", $m );
	$texts = array();
	foreach ( array_filter( array_merge( $m[1], $m[2], $m[3] ), 'strlen' ) as $text ) {
		$text = trim( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		$known = array_search( $text, sn_es_catalog(), true );
		if ( false !== $known ) {
			$GLOBALS['ever'][ $known ] = true;
			continue;
		}
		$text = str_replace( $names, '', $text );
		if ( preg_match( '/\p{L}{2,}/u', $text ) ) {
			$texts[] = $text;
		}
	}
	return array_values( array_unique( $texts ) );
}

/** The sentences asked for since the last call that no file holds. */
function without_spanish() {
	$out               = array_diff( array_keys( $GLOBALS['asked'] ), array_keys( sn_es_catalog() ) );
	$GLOBALS['ever']  += $GLOBALS['asked'];
	$GLOBALS['asked']  = array();
	return array_map( static fn( $s ) => str_replace( "\0", ' | ', $s ), array_values( $out ) );
}

/**
 * The sentences of the files that no surface of this test drew. Two files have
 * a test of their own: the search texts, and what the verify page's scripts
 * write (tests/prov-verify-words.php).
 *
 * @return string[]
 */
function never_drawn() {
	$out = array();
	foreach ( glob( SNT_PATH . 'languages/es/*.l10n.php' ) as $file ) {
		if ( ! in_array( basename( $file ), array( 'seo.l10n.php', 'verify-script.l10n.php' ), true ) ) {
			$out = array_merge( $out, array_keys( array_diff_key( ( include $file )['messages'], $GLOBALS['ever'] ) ) );
		}
	}
	return array_map( static fn( $s ) => str_replace( "\0", ' | ', $s ), $out );
}

// What outlives the page. A mark in any of them is Spanish that was stored or sent.
$GLOBALS['kept'] = array();
function keeps( $what, $value ) {
	if ( false !== strpos( json_encode( $value, JSON_UNESCAPED_UNICODE ), '⟦' ) ) {
		$GLOBALS['kept'][] = $what;
	}
	return true;
}
function update_option( $k, $v, $autoload = null ) { return keeps( "update_option $k", $v ); }
function update_post_meta( $id, $k, $v ) { return keeps( "update_post_meta $k", $v ); }
function set_site_transient( $k, $v, $ttl = 0 ) { return keeps( "set_site_transient $k", $v ); }
function wp_cache_set( $k, $v, $group = '', $ttl = 0 ) { return keeps( "wp_cache_set $k", $v ); }
function wp_mail( ...$a ) { return keeps( 'wp_mail', $a ); }

/** Draw one surface with marks and check the three rules on it. */
function surface( $name, callable $page, array $names = array() ) {
	$GLOBALS['marking'] = true;
	$GLOBALS['asked']   = array();
	$GLOBALS['kept']    = array();
	draw( 'es' );
	$html = (string) $page();
	undraw();
	$GLOBALS['marking'] = false;
	$bare               = bare_text( $html, $names );
	$missing            = without_spanish();
	ok( strlen( $html ) > 40 && array() === $bare, "$name: every sentence is asked for" . ( $bare ? ': ' . implode( ' / ', $bare ) : '' ) );
	ok( array() === $missing, "$name: every sentence has its Spanish" . ( $missing ? ': ' . implode( ' / ', $missing ) : '' ) );
	ok( array() === $GLOBALS['kept'], "$name: none is stored or sent " . implode( ', ', $GLOBALS['kept'] ) );
	return $html;
}
