<?php
/**
 * What the scripts of /verify/ write, in Spanish: each sentence goes through
 * the lookup, the list in languages/es/verify-script.l10n.php is exactly theirs,
 * and a run on the Spanish page ends in Spanish with its states still in the
 * words the stylesheet knows.
 *
 * Run: php tests/prov-verify-words.php (needs Node)
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? $pass++ : $fail++; echo ( $c ? '  ok  - ' : '  FAIL - ' ) . "$m\n"; }

$root = dirname( __DIR__ ) . '/';
$file = ( include $root . 'languages/es/verify-script.l10n.php' )['messages'];

/** The script without its comments. */
$code = static fn( $name ) => (string) preg_replace( array( '~/\*.*?\*/~s', '~(^|\s)//[^\n]*~' ), array( '', '$1' ), (string) file_get_contents( $root . "assets/js/$name.js" ) );
const LITERAL = "'((?:[^'\\\\\\n]|\\\\.)*)'";

echo "The sentences\n";
$asked = array();
$bare  = array();
foreach ( array( 'prov-verify-core', 'prov-verify', 'prov-verify-diff', 'prov-verify-tabs' ) as $name ) {
	preg_match_all( '~(\b(?:t|later)\(\s*)?' . LITERAL . '~', $code( $name ), $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$text = str_replace( "\\'", "'", $one[2] );
		if ( '' !== $one[1] ) {
			$asked[ $text ] = true;
		} elseif ( ! in_array( $text, array( 'use strict', 'nofollow noopener', 'Home', 'End' ), true ) && preg_match( '~\p{L}{2,}[,.:;]? \p{L}{2,}|^\p{Lu}\p{Ll}+[.…]?$~u', $text ) ) {
			$bare[] = "$name: $text"; // Home and End are keys of the keyboard.
		}
	}
}
preg_match( '~var STATE = \{(.*?)\};~s', $code( 'prov-verify-core' ), $m );
preg_match_all( '~' . LITERAL . '~', $m[1] ?? '', $states );
$asked += array_fill_keys( $states[1], true ); // a state goes through the lookup as a value.
ok( count( $asked ) > 120 && array() === $bare, 'every one goes through the lookup' . ( $bare ? ': ' . implode( ' / ', $bare ) : '' ) );
$missing = array_diff( array_keys( $asked ), array_keys( $file ) );
ok( array() === $missing, 'every one has its Spanish' . ( $missing ? ': ' . implode( ' / ', $missing ) : '' ) );
$unused = array_diff( array_keys( $file ), array_keys( $asked ) );
ok( array() === $unused, 'and the list holds no other' . ( $unused ? ': ' . implode( ' / ', $unused ) : '' ) );

$node = trim( (string) shell_exec( 'command -v node' ) );
if ( '' === $node ) {
	ok( false, 'node is on this machine, so the scripts can run' );
	echo "\nResult: $pass passed, $fail failed.\n";
	exit( 1 );
}
/** A run of the page's scripts. $words: English => what the page says. */
$run = static fn( $words, $case ) => (array) json_decode( (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/prov-verify-words.js' ) . ' ' . escapeshellarg( (string) json_encode( $words, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT ) ) . ' ' . escapeshellarg( $case ) ), true );
$marks = array_map( static fn( $es ) => "⟦{$es}⟧", $file );

echo "\nA run, sentence by sentence\n";
foreach ( array( 'pass', 'edited', 'forged', 'retracted', 'none', 'nocore' ) as $case ) {
	$out  = $run( $marks, $case );
	$left = array();
	foreach ( $out['said'] ?? array() as $where => $text ) {
		$text = (string) preg_replace( '~\{[^{}]*\}~u', '', $text ); // in the record's own words, marked as English.
		do {
			$text = (string) preg_replace( '~⟦[^⟦⟧]*⟧~u', '', $text, -1, $n );
		} while ( $n > 0 );
		if ( preg_match( '~\p{L}{2,} \p{L}{2,}|^\s*\p{Lu}\p{Ll}+~u', $text ) ) {
			$left[] = "$where: $text";
		}
	}
	ok( count( $out['said'] ?? array() ) >= ( 'nocore' === $case ? 1 : 10 ) && array() === $left, "$case: nothing is said outside the lookup" . ( $left ? ': ' . implode( ' / ', $left ) : '' ) );
}

echo "\nWhat a visitor reads\n";
$es = $run( $file, 'pass' );
ok( 'Auténtica' === $es['said']['verdict-word'] && '✓ PASA' === $es['said']['signature state'], 'a note that passes, in Spanish' );
ok( 'Nota 3fa85f64-5717-4562-b3fc-2c963f66afa6 · versión 2 · el autor etiqueta esta versión como una corrección; la etiqueta no es parte de lo que se verifica' === $es['said']['verdict-meta'], 'its version and the label the author gave it' );
ok( 'PASS' === $es['attrs']['signature']['data-state'] && 'pass' === $es['attrs']['verdict']['data-level'], 'the state and the level stay in the words the stylesheet reads' );
ok( array( 'site credential + independent ledger agree', 'independent ledger', 'site credential', 'Bitcoin chain (mempool-confirmed)' ) === $es['walk'] && false !== strpos( $es['said']['walk-steps'], 'la credencial del sitio y el libro independiente coinciden' ), 'so does the source of each value, which is read in Spanish' );
ok( false !== strpos( $es['said']['compare'], 'v1: ancla pendiente de confirmación, firmada el 2026-10-01T10:00:00Z' ) && false !== strpos( $es['said']['compare'], '{The words of the note' ), 'two versions side by side: the labels in Spanish, the signed text marked as English' );
ok( '?note=3fa85f64-5717-4562-b3fc-2c963f66afa6' === ( $es['attrs']['other']['search'] ?? '' ), 'the link to the other language carries the note being checked' );
$es = $run( $file, 'retracted' );
ok( 'El editor retiró este registro (2026-10-05). {The hash covered the wrong bytes.} Puede que la firma y los bytes estén intactos. Lo que se retiró es lo que el registro afirma: no te bases en eso.' === $es['said']['verdict-line'], 'a withdrawn record: the publisher\'s reason stays in English and says so' );
ok( false !== strpos( $es['said']['retraction-rows'], 'Qué estaba mal' ) && false !== strpos( $es['said']['retraction-rows'], '{block: 912346}. No lo tomes como vigente' ), 'and so do its details' );

echo "\nThe English page\n";
$en = $run( array(), 'pass' );
ok( 'Authentic' === $en['said']['verdict-word'] && 'Signed by the published key, byte-for-byte intact, matching what is published now, and anchored in the Bitcoin chain.' === $en['said']['verdict-line'] && 'Done.' === $en['said']['status-line'], 'without a list the scripts say their own English' );
$en = $run( array( 'Done.' => 'Listo.' ), 'pass' );
ok( 'Listo.' === $en['said']['status-line'] && 'Authentic' === $en['said']['verdict-word'], 'a sentence that is not in the list is said in English, never left blank' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
