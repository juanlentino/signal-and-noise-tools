<?php
/**
 * Tests: inc/tag-descriptions-seed.php. The map covers the 23-tag vocabulary
 * with non-empty, period-terminated sentences, and no two are the same.
 *
 * Run: php tests/tag-descriptions-seed.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

require_once __DIR__ . '/../inc/tag-descriptions-seed.php';

echo "tag-descriptions seed\n\n";

echo "Group: the map itself\n";
$map = sn_tag_description_seed_map();
ok( 23 === count( $map ), 'map carries exactly the 23-tag vocabulary (got ' . count( $map ) . ')' );
$all_sentences = true; $all_terminated = true;
foreach ( $map as $name => $s ) {
	if ( ! is_string( $s ) || '' === trim( $s ) ) { $all_sentences = false; }
	if ( '.' !== substr( trim( $s ), -1 ) ) { $all_terminated = false; }
}
ok( $all_sentences, 'every entry is a non-empty sentence' );
ok( $all_terminated, 'every sentence ends with a period' );
ok( count( $map ) === count( array_unique( $map ) ), 'no two tags share a sentence' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
