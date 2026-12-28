<?php
/**
 * The credential's two dates, validFrom and credentialSubject.datePublished,
 * are the signed payload's published_at, letter for letter, in every version.
 * A payload without a usable one falls back to the post's GMT time.
 * Run: php tests/provenance-credential-date.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'SN_PROV_CRED_TEST', true );
define( 'SN_PROV_DID_TEST', true );
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function get_permalink( $p ) { return 'https://site.example/n/'; }
function get_the_date( $f, $p ) { return '2026-03-10T07:00:00-05:00'; } // the site's own zone: never the record's words.
function get_gmt_from_date( $d ) { return gmdate( 'Y-m-d H:i:s', strtotime( $d . ' UTC' ) + 5 * 3600 ); }
require __DIR__ . '/lib/provenance-world.php';
foreach ( array( 'did', 'credential' ) as $part ) { require_once SNT_PATH . "inc/provenance-$part.php"; }

$dates = static function ( $id, $v = null ) {
	$vc = sn_prov_credential( $id, $v );
	return array( $vc['validFrom'] ?? null, $vc['credentialSubject']['datePublished'] ?? null );
};
$signed = static fn( $id, $v = null ) => json_decode( (string) base64_decode( (string) ( sn_prov_credential( $id, $v )['proof']['signedPayloadB64'] ?? '' ) ), true )['published_at'] ?? null;

echo "Each version carries the date it signed\n";
save( 1, array( 'post_content' => 'one', 'post_date' => '2026-03-10 07:00:00', 'post_date_gmt' => '2026-03-10 12:00:00' ) );
event( 1 );
age( 1, 7200 );
save( 1, array( 'post_content' => 'two', 'post_date' => '2026-03-11 07:00:00', 'post_date_gmt' => '2026-03-11 12:00:00' ) );
event( 1 );
ok( 'v1:confirmed v2:confirmed' === versions( 1 ), 'a note with two recorded versions', versions( 1 ) );
ok( '2026-03-10T12:00:00Z' === $signed( 1, 1 ) && array( $signed( 1, 1 ), $signed( 1, 1 ) ) === $dates( 1, 1 ), 'version 1: both dates are the signed one', json_encode( $dates( 1, 1 ) ) );
ok( '2026-03-11T12:00:00Z' === $signed( 1 ) && array( $signed( 1 ), $signed( 1 ) ) === $dates( 1 ), 'version 2: its own signed date, not version 1\'s', json_encode( $dates( 1 ) ) );

echo "\nA payload without a usable date\n";
/** The same note, its newest version signed over other words. */
$resign = static function ( $change ) {
	$chain = sn_prov_get_chain( 1 );
	$n     = count( $chain ) - 1;
	$chain[ $n ]['payload']      = $change( $chain[ $n ]['payload'] );
	$chain[ $n ]['content_hash'] = sn_prov_content_hash( sn_prov_canonical_json( $chain[ $n ]['payload'] ) );
	sn_prov_put_chain( 1, $chain );
};
$resign( static fn( $p ) => array_diff_key( $p, array( 'published_at' => 1 ) ) );
ok( array( '2026-03-11T12:00:00Z', '2026-03-11T12:00:00Z' ) === $dates( 1 ), 'none: the post\'s GMT time', json_encode( $dates( 1 ) ) );
foreach ( array( '', '2026-03-09', '2026-03-09 12:00:00', '2026-03-09T12:00:00', array( 'x' ) ) as $bad ) {
	$resign( static fn( $p ) => array( 'published_at' => $bad ) + $p );
	ok( array( '2026-03-11T12:00:00Z', '2026-03-11T12:00:00Z' ) === $dates( 1 ), 'not an instant (' . json_encode( $bad ) . '): the post\'s GMT time', json_encode( $dates( 1 ) ) );
}
$GLOBALS['w']['posts'][1]->post_date_gmt = '0000-00-00 00:00:00';
wp_cache_delete( 1, 'posts' );
ok( array( '2026-03-11T12:00:00Z', '2026-03-11T12:00:00Z' ) === $dates( 1 ), 'and with no GMT time stored, the local one converted, never as it stands', json_encode( $dates( 1 ) ) );
$resign( static fn( $p ) => array( 'published_at' => '2026-03-09T08:00:00-04:00' ) + $p );
ok( array( '2026-03-09T08:00:00-04:00', '2026-03-09T08:00:00-04:00' ) === $dates( 1 ), 'a signed instant with an offset is kept as signed', json_encode( $dates( 1 ) ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
