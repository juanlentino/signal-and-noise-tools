<?php
/**
 * Tests: signal-noise/ai-link-apply writes as the other edits of the write door
 * do. A call signed by an Application Password has the post for itself, reads
 * the stored row again, and writes when the row still says what the call read.
 * wp-admin's own button calls the same ability with a cookie: it does not ask
 * for the lock of the post and does not wait for it.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/ai-link-apply-one-writer.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
require __DIR__ . '/lib/sn-apply-door.php';

$GLOBALS['signed'] = '';
function rest_get_authenticated_app_password() { return '' === $GLOBALS['signed'] ? null : $GLOBALS['signed']; }
require_once __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
require_once __DIR__ . '/../inc/abilities-ai-health.php';

$anchor = 'a mention of the other note';
$body   = "<!-- wp:paragraph -->\n<p>This paragraph holds $anchor and goes on.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>The second paragraph stays.</p>\n<!-- /wp:paragraph -->";
$link   = '<a href="https://site.example/n8/">' . $anchor . '</a>';
$text   = static fn() => $GLOBALS['db']['posts'][7]['post_content'];
/** Another request stores new text in post 7: the database has it, this request's cache does not. */
$other  = static function () { $GLOBALS['db']['posts'][7]['post_content'] = str_replace( 'The second paragraph stays.', 'Their own words stand here now.', $GLOBALS['db']['posts'][7]['post_content'] ); };
/** One call on post 7, as a new request that has read the post once. $then runs after that reading. */
$call   = static function ( $signed, $then = null ) use ( $anchor, $body ) {
	$GLOBALS['signed'] = $signed;
	$GLOBALS['seen']   = array( 'posts' => array(), 'options' => array() );
	get_post( 7 );
	$GLOBALS['did'] = array();
	if ( $then ) { $then(); }
	return snt_ability_ai_link_apply( array( 'post_id' => 7, 'anchor' => $anchor, 'context_snippet' => '', 'fingerprint' => snt_ai_drift_fingerprint( $body, $anchor, strpos( $body, $anchor ) ), 'target_url' => 'https://site.example/n8/' ) );
};
$agent  = '11111111-2222-3333-4444-555555555555';
$locks  = static fn() => array_values( array_filter( $GLOBALS['did'], static fn( $s ) => str_contains( $s, '_LOCK' ) ) );
$stale  = static fn( $r ) => is_wp_error( $r ) && 'snt_sn_apply_fingerprint_stale' === $r->get_error_code() && 409 === $r->get_error_data()['status'];

echo "Group: a call signed by an Application Password\n";
snt_door_post( 7, $body );
$r = $call( $agent );
ok( is_array( $r ) && true === $r['ok'] && 7 === $r['post_id'] && $anchor === $r['anchor'] && 'https://site.example/n8/' === $r['target_url'] && str_contains( $text(), $link ), 'the link goes in, and the answer keeps its keys' );
$lock = preg_match( "/GET_LOCK\( '(snt_[0-9a-f]{32})', 5 \)/", implode( "\n", $GLOBALS['did'] ), $m ) ? $m[1] : 'none';
$did  = array_values( array_filter( $GLOBALS['did'], static fn( $s ) => ! str_contains( $s, 'options' ) ) );
$from = (int) array_search( "SELECT GET_LOCK( '$lock', 5 )", $did, true );
ok( array( "SELECT GET_LOCK( '$lock', 5 )", 'read posts 7', 'write posts 7', "SELECT RELEASE_LOCK( '$lock' )" ) === array_slice( $did, $from, 4 ), 'it takes the lock of its post, reads the stored row, writes, and frees the lock' );

snt_door_post( 7, $body );
$r = $call( $agent, $other );
ok( str_contains( $text(), 'Their own words' ), 'another request stored the post after this one read it: that text stays' );
ok( $stale( $r ) && ! str_contains( $text(), $link ), '...and the answer is the 409 of the write door' );
$r = $call( $agent );
ok( is_array( $r ) && str_contains( $text(), 'Their own words' ) && str_contains( $text(), $link ), 'the same call after a new reading goes in beside it' );

foreach ( array( 'post_title' => 'Their title', 'post_excerpt' => 'Their excerpt', 'post_status' => 'private' ) as $field => $value ) {
	snt_door_post( 7, $body );
	$r = $call( $agent, static function () use ( $field, $value ) { $GLOBALS['db']['posts'][7][ $field ] = $value; } );
	ok( $stale( $r ) && $value === $GLOBALS['db']['posts'][7][ $field ] && $body === $text(), "the same for the $field" );
}

snt_door_post( 7, $body );
$GLOBALS['wpdb']->answer = '0';
$r = $call( $agent );
ok( is_wp_error( $r ) && 'snt_sn_apply_post_busy' === $r->get_error_code() && 409 === $r->get_error_data()['status'] && $body === $text(), 'the lock is still taken after the wait: the write door\'s own 409 for it, and nothing is written' );
$GLOBALS['wpdb']->answer = '1';

echo "\nGroup: wp-admin's own button\n";
snt_door_post( 7, $body );
$GLOBALS['wpdb']->answer = '0';
$r = $call( '' );
ok( is_array( $r ) && true === $r['ok'] && str_contains( $text(), $link ) && array() === $locks(), 'a call with a cookie does not ask for the lock of the post and writes while another call holds it' );
$GLOBALS['wpdb']->answer = '1';

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
