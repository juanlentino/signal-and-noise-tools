<?php
/**
 * The sentences code prints, in Spanish (inc/spanish-text.php): when the files
 * are loaded, figures and dates while they are, the way back to English for what
 * is stored, and the lookup for a sentence that comes from a setting. Runs on
 * core's real hooks.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/spanish-text.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/spanish-page.php';
require SNT_PATH . 'inc/spanish-text.php';

$known = 'Platform'; // a row of the colophon.
$say   = static fn() => __( $known, 'signal-and-noise-tools' ) . '|' . number_format_i18n( 1234.5, 1 ) . '|' . wp_date( 'F j, Y', 1798550000 );
$en    = 'Platform|1,234.5|December 29, 2026';
$es    = 'Plataforma|1.234,5|29 de diciembre de 2026';

echo "When the files are loaded\n";
ok( $en === $say(), 'before the page is drawn, everything is in English' );
$draw = static function () { do_action( 'template_redirect' ); return sn_es_drawing(); };
foreach ( array( 'is_admin', 'is_feed', 'is_robots', 'is_trackback' ) as $guard ) {
	$GLOBALS['is'] = array( $guard => true );
	ok( false === $draw() && array() === $GLOBALS['loaded'], "none on $guard()" );
}
$GLOBALS['is']   = array();
$GLOBALS['lang'] = 'en';
ok( false === $draw() && $en === $say(), 'none on an English page' );
$GLOBALS['lang'] = 'es';
$before = array();
add_action( 'template_redirect', static function () use ( &$before ) { $before[] = sn_es_drawing(); }, 0 );
ok( true === $draw() && count( glob( SNT_PATH . 'languages/es/*.l10n.php' ) ) === count( $GLOBALS['loaded'] ), 'every file on a Spanish page' );
ok( array( true ) === $before, 'and before the routes answer, at 0' );
ok( array() === array_filter( $GLOBALS['loaded'], static fn( $a ) => 2 !== count( $a ) || 'signal-and-noise-tools' !== $a[0] ), 'under the language of the request: no locale is named' );
ok( $es === $say(), 'words, figures and dates are in Spanish: ' . $say() );

echo "\nFigures and dates\n";
$dates = array( 'F j, Y' => '29 de diciembre de 2026', 'F Y' => 'diciembre de 2026', 'M j' => '29 dic', 'M j, Y' => '29 dic 2026', 'Y-m-d' => '2026-12-29', 'H:i' => '07:53', 'c' => '2026-12-29T07:53:20-05:00' );
foreach ( $dates as $f => $want ) {
	ok( $want === wp_date( $f, 1798548800 ), "$f is " . wp_date( $f, 1798548800 ) );
}
ok( '1 mar' === wp_date( 'M j', gmmktime( 0, 0, 0, 3, 1, 2026 ), new DateTimeZone( 'UTC' ) ), 'the day is the one of the zone that was asked for' );
ok( '13.000' === number_format_i18n( 13000 ) && '7' === number_format_i18n( 7 ), 'thousands take a point' );

echo "\nIn English, for what is stored\n";
$GLOBALS['in'] = null;
$got = sn_lang_in_english( static function () use ( $say ) { $GLOBALS['in'] = sn_es_drawing(); return $say() . '|' . _n( '%d download all time', '%d downloads all time', 2, 'signal-and-noise-tools' ) . '|' . sn_es_html( 'Platform' ); } );
ok( $en . '|%d downloads all time|Platform' === $got, 'the original words, figures and dates, and the value comes back' );
ok( false === $GLOBALS['in'] && true === sn_es_drawing(), 'nothing is drawn in Spanish inside, and it is again after' );
ok( $es === $say(), 'the page goes on in Spanish' );
try { sn_lang_in_english( static function () { throw new RuntimeException( 'x' ); } ); } catch ( RuntimeException $e ) { $caught = true; }
ok( ! empty( $caught ) && $es === $say(), 'after an error inside, too' );
ok( $en === sn_lang_in_english( static fn() => sn_lang_in_english( $say ) ), 'one inside another' );
ok( $es === $say(), 'and the page is still in Spanish' );

echo "\nThe lookup\n";
$GLOBALS['stored'] = array( 'A line the owner changed' => 'Una línea que cambió el dueño <b>' );
function sn_text_es_stored( string $en ): string { return $GLOBALS['stored'][ $en ] ?? ''; }
ok( 'Plataforma' === ( sn_es_catalog()['Platform'] ?? '' ), 'the catalog reads the files as data' );
ok( 'Plataforma' === sn_es_text( 'Platform' ), 'a sentence of the files' );
ok( 'Una línea que cambió el dueño <b>' === sn_es_text( 'A line the owner changed' ), 'else the stored one' );
ok( '' === sn_es_text( 'Nobody translated <this>' ) && '' === sn_es_text( '' ), 'else nothing' );
ok( 'Una línea que cambió el dueño &lt;b&gt;' === sn_es_html( 'A line the owner changed' ), 'printed escaped' );
ok( '<span lang="en">Nobody translated &lt;this&gt;</span>' === sn_es_html( 'Nobody translated <this>' ), 'without Spanish it is the English, marked as English' );
ok( '' === sn_es_html( '' ), 'an empty sentence prints nothing' );

echo "\nWhat is still to translate\n";
$GLOBALS['terms'] = array( (object) array( 'description' => 'About a tag', 'name' => 'x' ), (object) array( 'description' => ' ', 'name' => 'y' ), (object) array( 'description' => 'Platform', 'name' => 'z' ), (object) array( 'description' => 'About a tag no note has', 'name' => 'w', 'count' => 0 ) );
add_filter( 'sn_text_es_sources', static fn( $r ) => array_merge( $r, array( array( 'en' => 'A line the owner changed', 'where' => 'Roadmap' ) ) ) );
$rows = apply_filters( 'sn_text_es_sources', array() );
ok( array( 'About a tag', 'Platform', 'A line the owner changed' ) === array_column( $rows, 'en' ), 'the descriptions of the tags with notes are sources, an empty one is not' );
ok( array( array( 'en' => 'About a tag', 'where' => 'Tag descriptions' ) ) === sn_es_missing(), 'the list holds only what has no Spanish' );

echo "\nAfter the page\n";
do_action( 'shutdown' );
ok( 'signal-and-noise-tools' === ( $GLOBALS['unloaded'] ?? '' ) && false === sn_es_drawing() && $en === $say(), 'the files are unloaded and everything is in English again' );
ok( 'Platform &amp;' === sn_es_html( 'Platform &' ) && 'Platform' === sn_es_html( 'Platform' ), 'outside a Spanish page the lookup prints the English, escaped' );
ok( 'Plataforma' === sn_es_text( 'Platform' ), 'and the text can still be asked for, as wp-admin does' );

result();
