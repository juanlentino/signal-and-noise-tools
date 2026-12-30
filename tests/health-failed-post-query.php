<?php
/**
 * A content check whose list of posts could not be read says so.
 *
 * The database class answers a failed query with an EMPTY list and leaves the
 * reason in last_error, so an empty list alone does not say which of the two
 * happened. Every check that reads posts or attachments is run here on both.
 *
 * Usage: php tests/health-failed-post-query.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'SN_HEALTH_STALE_MONTHS', 12 );
define( 'SN_PROV_LAST_COMMIT_META', '_sn_prov_last_commit' );

$pass = 0;
$fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

function sn_health_pack_check( $label, $findings, $fix_hint = '', $skipped = null ) {
	return array( 'count' => count( $findings ), 'findings' => $findings, 'label' => $label, 'fix_hint' => $fix_hint, 'skipped' => ( is_string( $skipped ) && '' !== $skipped ) ? $skipped : null );
}
function snt_ai_is_available() { return true; }
function sn_health_theme_palettes() { return array( array( 'colors' => array( '#ffffff' ) ) ); }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_theme_mod( $k ) { return 0; }
function get_option( $k, $d = false ) { return $d; }
function __( $t, $d = '' ) { return $t; }

/** Answers every query as the real class does when it fails, or finds nothing. */
$GLOBALS['wpdb'] = new class {
	public $posts      = 'wp_posts';
	public $postmeta   = 'wp_postmeta';
	public $last_error = '';
	public $fails      = false;
	public function prepare( $sql, ...$args ) { return $sql; }
	public function get_results( $sql, $output = null ) {
		$this->last_error = $this->fails ? 'Lost connection to MySQL server during query' : '';
		return array();
	}
	public function get_col( $sql ) { return array(); }
};

foreach ( array( 'health-check-broken-links', 'health-check-missing-alt', 'health-check-orphaned-media', 'health-check-stale-posts', 'health-check-drift-time-phrases', 'health-check-color-drift', 'health-check-unlinked-mentions', 'health-check-search-titles', 'health-link-opportunities' ) as $file ) {
	require_once __DIR__ . "/../inc/$file.php";
}

$checks = array( 'broken_links', 'missing_alt', 'orphaned_media', 'stale_posts', 'stale_posts_evergreen', 'drift_time_phrases', 'color_drift', 'unlinked_mentions', 'search_titles', 'link_opportunities' );
foreach ( $checks as $check ) {
	$run = 'sn_health_check_' . $check;

	$GLOBALS['wpdb']->fails = true;
	$r                      = $run();
	ok( 0 === $r['count'] && is_string( $r['skipped'] ), "$check: a failed query reads as could not run" );
	ok( false === strpos( (string) $r['skipped'], 'MySQL' ), "$check: the reason is ours, not the database's own message" );

	$GLOBALS['wpdb']->fails = false;
	$r                      = $run();
	ok( 0 === $r['count'] && null === $r['skipped'], "$check: an empty list with no error is a check that ran and found nothing" );
}

$GLOBALS['wpdb']->fails = true;
ok( false !== strpos( (string) sn_health_check_missing_alt()['skipped'], 'attachments without alt and attachments with alt and published bodies' ), 'missing_alt names each of its three lists' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
