<?php
/**
 * Tests: a check of a citation that ends before its page answered. Every screen says
 * beside the tier what the last check got: the classic page and the S&N window in their
 * HTTP column, the note's own table beside the time.
 *
 * Run: php tests/citations-no-answer.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/citations-inbox.php';
require __DIR__ . '/lib/os-leaf-harness.php';
function rest_url( $path = '' ) { return 'https://site.example/wp-json/' . $path; }
function get_the_title( $post = 0 ) { return ''; }
require SNT_PATH . 'inc/citations-endpoint.php';
require SNT_PATH . 'inc/admin-glance.php';
require SNT_PATH . 'inc/citations-admin.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/tools-citations.php';

/** A verified citation whose check has $seconds and whose page is $page: what each screen shows after it. */
function shown_after( $page, $seconds ) {
	fresh();
	claim( 'known', 9, 8, array( 'tier' => 'verified', 'last_status' => 200, 'source_title' => 'Known' ) );
	$GLOBALS['web'] = array( 'https://known.example/p' => $page );
	try { sn_cit_verify_row( row( 'known' ), microtime( true ) + $seconds ); } catch ( Error $e ) { unset( $e ); } // the run ended there.
	preg_match( '#<tr><td><span[^>]*>(.*?)</span></td>(?:<td>.*?</td>){3}<td>(.*?)</td><td>(.*?)</td>#s', snt_leaf_classic_html( 'sn_admin_render_citations_section' ), $classic );
	$window = snt_leaf_tables( snt_leaf_paint( 'tools', 'citations' ) )[0]['data'][0];
	return array( array_slice( $classic, 1 ), array( is_array( $window['tier'] ) ? $window['tier']['text'] : $window['tier'], $window['http'] ), sn_cit_last_check_phrase( row( 'known' ) ) );
}
$late = static fn( $page ) => static function () use ( $page ) { usleep( 350000 ); return $page; };

foreach ( array(
	'the page did not answer in time'      => array( $late( new No_Answer() ), 'unverified', 'No response', '1 hour ago, no response' ),
	'its second address was not asked for' => array( $late( array( 302, '', 'https://known.example/q' ) ), 'unverified', '302', '1 hour ago, HTTP 302' ),
	'the run ended during the check'       => array( static function () { throw new Error( 'the run ends here' ); }, 'verified', 'No response', '1 hour ago, no response' ),
) as $case => list( $page, $tier, $http, $phrase ) ) {
	list( $classic, $window, $note ) = shown_after( $page, 0.3 );
	ok( array( $tier, '1 hour ago', $http ) === $classic, "$case: the classic row says $tier and $http" );
	ok( array( $tier, $http ) === $window, '...the S&N window says the same' );
	ok( $phrase === $note, '...and the note\'s own table says: ' . $phrase );
	ok( 'Known' === row( 'known' )->source_title && $tier === row( 'known' )->tier, '...and the stored title is as it was' );
}
list( $classic, $window, $note ) = shown_after( array( 200, LINK ), 60 );
ok( array( 'verified', '1 hour ago', '200' ) === $classic && array( 'verified', '200' ) === $window && '1 hour ago' === $note, 'control: a page that was read says 200, and beside the note only when' );
ok( 'never' === sn_cit_last_check_phrase( (object) array( 'last_checked_gmt' => null, 'last_status' => 0 ) ), 'a claim that nobody has checked says never, not that nothing answered' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
