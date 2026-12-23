<?php
/**
 * Tests: a citing page is credited to the site it is on, and pages are fetched
 * over a pinned connection.
 *
 * Run: php tests/citations-credit.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/citations-inbox.php';

echo "Group: a page is credited to the site it is on\n";
fresh();
claim( 'moved', 9, 8, array( 'tier' => 'verified', 'approved' => 1, 'approved_tier' => 'verified' ) );
$GLOBALS['web'] = array( 'https://moved.example/p' => array( 302, '', 'https://other.example/p' ), 'https://other.example/p' => array( 200, '<title>Other</title>' . LINK ) );
sn_cit_verify_batch();
ok( 'unverified' === row( 'moved' )->tier && 302 === (int) row( 'moved' )->last_status && array( 'https://moved.example/p' ) === $GLOBALS['asked'], 'a redirect to another site is not followed: the claim reads unverified, with the status of the redirect' );
fresh();
claim( 'same', 1, null, array( 'source_url' => 'http://same.example/p' ) );
$GLOBALS['web'] = array( 'http://same.example/p' => array( 301, '', 'https://Same.example/p' ), 'https://same.example/p' => array( 301, '', 'https://www.same.example/p/' ), 'https://www.same.example/p' => array( 200, LINK ) );
sn_cit_verify_batch();
ok( 'verified' === row( 'same' )->tier && 3 === count( $GLOBALS['asked'] ), 'a redirect to https and to www. of the same site is followed' );
fresh();
claim( 'plain', 1, null );
$GLOBALS['web'] = array( 'https://plain.example/p' => array( 200, str_replace( 'rel="me"', '', LINK ) ), 'https://plain.example/.well-known/did.json' => array( 302, '', 'https://other.example/did.json' ), 'https://other.example/did.json' => array( 200, '{"id":"did:web:other.example"}' ) );
sn_cit_verify_batch();
ok( 'unattributed' === row( 'plain' )->tier, 'an identity document on another site does not identify this one' );

echo "\nGroup: pages are fetched over a pinned connection\n";
fresh();
claim( 'any', 1, null );
$GLOBALS['web']['https://any.example/p'] = array( 200, LINK );
$GLOBALS['pin'] = false;
ok( 0 === sn_cit_verify_batch() && array() === $GLOBALS['asked'] && null === row( 'any' )->last_checked_gmt, 'where the pin cannot be set, the run asks for no page and marks no claim as checked' );
$GLOBALS['pin'] = true;
ok( 1 === sn_cit_verify_batch() && 'verified' === row( 'any' )->tier, 'where it can, the same claim is checked' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
