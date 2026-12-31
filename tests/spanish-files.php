<?php
/**
 * The files of languages/es/, sentence by sentence: each one is still said by
 * the code, and its Spanish keeps the figures, names, tags and spaces that the
 * code fills in or prints around. One English sentence has one Spanish, and one
 * term has one word.
 *
 * Run: php tests/spanish-files.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require_once __DIR__ . '/lib/inc-population.php';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? $pass++ : $fail++; echo ( $c ? '  ok  - ' : '  FAIL - ' ) . "$m\n"; }

/** What a sentence is filled with and the tags it holds, in an order that does not depend on the words. */
function parts( $text ) {
	preg_match_all( '~%(?:\d+\$)?[sdf]|%%|\{\w+\}|</?[a-z][^>]*>~', $text, $m );
	sort( $m[0] );
	return $m[0];
}
/** The space or line break a sentence starts and ends with. */
function edges( $text ) {
	return array( substr( $text, 0, strlen( $text ) - strlen( ltrim( $text ) ) ), substr( $text, strlen( rtrim( $text ) ) ) );
}
/** What is wrong with one entry of a file, '' when nothing is. */
function wrong( $en, $es ) {
	$from = explode( "\0", $en );
	$to   = explode( "\0", $es );
	if ( count( $from ) !== count( $to ) ) {
		return 'not as many forms';
	}
	foreach ( $from as $i => $one ) {
		$rules = array(
			'blank'                 => '' === trim( $to[ $i ] ),
			'a figure or a tag'     => parts( $one ) !== parts( $to[ $i ] ),
			'a space at the edge'   => edges( $one ) !== edges( $to[ $i ] ),
			'a long dash'           => 1 === preg_match( '/[\x{2013}\x{2014}]/u', $to[ $i ] ),
			'a mark that is not Spanish' => 1 === preg_match( '/["\x{201C}\x{201D}]/u', strip_tags( $to[ $i ] ) ),
		);
		if ( array_filter( $rules ) ) {
			return implode( ', ', array_keys( array_filter( $rules ) ) );
		}
	}
	return '';
}

/** A term of the English => the word its Spanish has for it, on every page. */
const TERMS = array(
	'~\bvendor~i'                                   => '~proveedor~iu',
	'~\buptime\b~i'                                 => '~disponibilidad~iu',
	'~\bbuild (?:attestation|minutes)\b~i'          => '~compilaci~iu',
	'~\bvoice spec\b~i'                             => '~especificación de voz~iu',
	'~\b(?:flagged as|likely) automated\b~i'        => '~automatizad~iu',
	'~\bread-only\b~i'                              => '~solo lectura~iu',
	'~\bforward-secret\b~i'                         => '~una vez pasado el día~iu',
	'~\brelease gates\b~i'                          => '~antes de publicar~iu',
	'~\bcommit(?:s|ted)\b.*\bhash\b~i'              => '~queda registrado|ya registra|ancla en Bitcoin~iu',
);
/** The terms of $en that $es says with another word. */
function other_words( $en, $es ) {
	return array_keys( array_filter( TERMS, static fn( $word, $term ) => preg_match( $term, $en ) && ! preg_match( $word, $es ), ARRAY_FILTER_USE_BOTH ) );
}

echo "The check itself\n";
ok( '' === wrong( "%d day\0%d days", "%d día\0%d días" ) && '' === wrong( '<code>%1$s</code> at %2$s', 'A las %2$s, <code>%1$s</code>' ), 'a good entry passes, with its words in another order' );
ok( array( 'not as many forms', 'blank, a figure or a tag', 'a figure or a tag', 'a space at the edge', 'a long dash' ) === array( wrong( "%d day\0%d days", '%d días' ), wrong( '%s', '' ), wrong( '<b>%s</b>', '<b>%d</b>' ), wrong( 'in ', 'en' ), wrong( 'a', "a \u{2014} b" ) ), 'each kind of mistake is named' );
ok( array() === other_words( 'by the vendor, read-only', 'por el proveedor, de solo lectura' ) && array( '~\buptime\b~i' ) === other_words( 'Uptime', 'Tiempo' ), 'so is a term said with another word' );

$root = dirname( __DIR__ ) . '/';
$code = '';
foreach ( array_merge( snt_test_inc_files(), glob( $root . 'assets/js/*.js' ) ) as $file ) {
	$code .= str_replace( array( "\\'", '\\n' ), array( "'", "\n" ), (string) file_get_contents( $file ) ) . "\n";
}
$said = array();
echo "\nThe files\n";
foreach ( glob( $root . 'languages/es/*' ) as $file ) {
	$name = basename( $file );
	$data = include $file;
	ok( 1 === preg_match( '/^[a-z0-9-]+\.l10n\.php$/', $name ) && 'signal-and-noise-tools' === ( $data['domain'] ?? '' ) && 'nplurals=2; plural=(n != 1);' === ( $data['plural-forms'] ?? '' ), "$name: a file of this plugin, with the plural rule of Spanish" );
	$bad = array();
	$old = array();
	$word = array();
	foreach ( $data['messages'] as $key => $es ) {
		$en    = (string) preg_replace( '/^[^\x04]*\x04/', '', (string) $key ); // without its context.
		$shown = str_replace( "\0", ' | ', substr( $en, 0, 70 ) );
		$what  = wrong( $en, (string) $es );
		if ( '' !== $what ) {
			$bad[] = "$shown ($what)";
		}
		foreach ( other_words( $en, (string) $es ) as $term ) {
			$word[] = "$shown ($term)";
		}
		foreach ( explode( "\0", $en ) as $form ) {
			if ( false === strpos( $code, "'$form'" ) && false === strpos( $code, "\"$form\"" ) ) {
				$old[] = $shown;
			}
		}
		$said[ (string) $key ][ (string) $es ][] = $name;
	}
	ok( array() === $bad, "$name: each keeps what the code fills in" . ( $bad ? ': ' . implode( ' / ', $bad ) : '' ) );
	ok( array() === $word, "$name: each term has its one word" . ( $word ? ': ' . implode( ' / ', $word ) : '' ) );
	ok( array() === $old, "$name: each is still in the code" . ( $old ? ': ' . implode( ' / ', $old ) : '' ) );
}
$two = array_keys( array_filter( $said, static fn( $ways ) => count( $ways ) > 1 ) );
ok( count( $said ) > 600 && array() === $two, count( $said ) . ' sentences, each said one way in every file' . ( $two ? ': ' . implode( ' / ', $two ) : '' ) );

echo "\nThe name of provenance\n";
// Someone else's word stays: the art market's, a vendor's, the one the note is about, the standards', and twice that of a software build.
$stays = array( 'arte, «procedencia» es', 'como «procedencia para', 'palabra «procedencia» hay', 'de procedencia de', 'de procedencia de', 'de procedencia del' );
$found = array();
foreach ( array_merge( array( $root . 'data/notes-es.json', $root . 'inc/resume-markdown.php' ), glob( $root . 'inc/seed-content/*' ), glob( $root . 'inc/bilingual-*.php' ), glob( $root . 'languages/es/*' ) ) as $file ) {
	preg_match_all( '~\S+ \S*procedencia\S* \S+|firma (?:digital|electrónica)|prueba de (?:autoría|origen)~iu', (string) file_get_contents( $file ), $m );
	$found = array_merge( $found, $m[0] );
}
ok( $stays === $found, 'the Spanish of the plugin says "Firma de Origen", and "procedencia" only where it is someone else\'s word' . ( $stays === $found ? '' : ': ' . implode( ' / ', array_merge( array_diff( $found, $stays ), array_diff( $stays, $found ) ) ) ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
