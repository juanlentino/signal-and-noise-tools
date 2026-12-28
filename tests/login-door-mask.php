<?php
/**
 * Standalone test: how a path of a 5xx is shown.
 *
 * The two functions that read the edge 5xx rows return each path with the
 * custom sign-in address replaced by /(login), so every screen, ability and
 * mail built on them does too. The two abilities answer an agent with the same
 * rows, each path as the site's own address or cleaned
 * (inc/edge-errors-agent-paths.php). The answer's shape stays.
 *
 * Run: php tests/login-door-mask.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', sys_get_temp_dir() . '/sn-5xx-paths-' . getmypid() . '/' ); // the last group puts two files there.
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['__slug'] = 'door-k7q';
$GLOBALS['__rows'] = array();
function sn_setting( $k, $d = '' ) { return 'login.slug' === $k ? $GLOBALS['__slug'] : $d; }
function get_option( $k, $d = false ) { return $d; }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function __( $s ) { return $s; }
$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_';
	/** The dim a prepared query asks for. */
	public function prepare( $q, ...$args ) { foreach ( $args as $a ) { if ( is_string( $a ) && 0 === strpos( $a, 'err_' ) ) { return $a; } } return ''; }
	public function get_results( $dim ) { return $GLOBALS['__rows'][ $dim ] ?? array(); }
	public function get_row() { return array(); }
	public function get_var() { return null; }
};
if ( 'constant' === ( $argv[1] ?? '' ) ) { define( 'SN_LOGIN_SLUG', '/pinned-9x/' ); }
require dirname( __DIR__ ) . '/inc/edge-rollup.php';
if ( defined( 'SN_LOGIN_SLUG' ) ) { echo sn_door_mask( '/pinned-9x' ) . ' ' . sn_door_mask( '/door-k7q' ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
$row = static fn( $v, $n = 1, $bytes = 0 ) => array( 'value' => $v, 'requests' => $n, 'bytes' => $bytes );

// The two readers.
$GLOBALS['__rows'] = array(
	'err_path'        => array( $row( '/door-k7q', 7 ), $row( '/notes/a/', 3 ), $row( '/door-k7q/', 2 ), $row( '/door-k7q-notes/', 1 ) ),
	'err_path_status' => array( $row( '522 dynamic /door-k7q', 7 ) ),
	'err_path_asker'  => array( $row( 'visitor 522 - dynamic /door-k7q', 7 ) ),
	'err_when'        => array( $row( '2026-12-21T03:04 visitor 522 EZE /door-k7q', 7 ) ),
);
$values = static fn( $dim ) => array_column( sn_edge_top_dim( $dim, '2026-12-21', '2026-12-21', 50 ), 'value' );
ok( array( '/(login)', '/notes/a/', '/(login)/', '/door-k7q-notes/' ) === $values( 'err_path' ), 'the failing paths, with the address replaced and every other path as stored' );
ok( array( 7, 3, 2, 1 ) === array_column( sn_edge_top_dim( 'err_path', '2026-12-21', '2026-12-21', 50 ), 'requests' ), 'the counts stay' );
ok( array( '522 dynamic /(login)' ) === $values( 'err_path_status' ), 'the paths by status' );
ok( array( 'visitor 522 - dynamic /(login)' ) === $values( 'err_path_asker' ), 'the paths by who asked' );
$when = sn_edge_errors_when_reading( '2026-12-21', '2026-12-21' )['rows'];
ok( 1 === count( $when ) && '/(login)' === $when[0]['path'] && 522 === $when[0]['edge'] && 'EZE' === $when[0]['colo'], 'the list of when each one happened' );

// Every spelling the sign-in module opens for, and the ones that only look like it.
foreach ( array( '/door-k7q/wp-login.php' => '/(login)/wp-login.php', '/DOOR-K7Q' => '/(login)', '/door%2Dk7q' => '/(login)', '/%64oor-k7q/' => '/(login)', '/%2Fdoor-k7q' => '/(login)', '/blog/door-k7q' => '/blog/(login)' ) as $in => $out ) {
	ok( $out === sn_door_mask( $in ), "$in reads as $out" );
}
foreach ( array( '/door-k7q-notes/', '/door-k7qa', '/my-door-k7q', '/notes/a%20b/', '/', '' ) as $same ) {
	ok( $same === sn_door_mask( $same ), 'stays as stored: ' . ( '' === $same ? '(empty)' : $same ) );
}
$GLOBALS['__slug'] = 'a.b';
ok( '/(login)' === sn_door_mask( '/a.b' ) && '/axb' === sn_door_mask( '/axb' ), 'the address is read as text, not as a pattern' );
$GLOBALS['__slug'] = '';
ok( '/(login)' === sn_door_mask( '/sn-login' ), 'an empty setting means the default address' );
ok( '/(login) /door-k7q' === shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' constant' ), 'the address pinned in wp-config.php comes first' );

// What an agent reads of the same rows: the answers of the two abilities.
function snt_arows_real_paths() { return array( '/' => true, '/notes' => true, '/notes/a' => true, '/notes/0a1b2c3d4e5f6a7b' => true ); }
function sn_cf_monitor_read() { return $GLOBALS['__record']; }
$GLOBALS['__record'] = null;
$GLOBALS['__slug']   = 'door-k7q';
foreach ( array( 'analytics-derive', 'link-codes', 'abilities-edge-errors', 'abilities-cloudflare-status' ) as $inc ) { require dirname( __DIR__ ) . "/inc/$inc.php"; }
$file = '/wp-content/themes/x/Main.0a1b2c3d4e5f.css';
mkdir( ABSPATH . dirname( $file ), 0777, true );
touch( ABSPATH . $file );
touch( ABSPATH . basename( $file ) ); // a file outside WordPress's own folders.
$shown = static function ( array $stored ) use ( $row ) {
	$GLOBALS['__rows'] = array( 'err_path' => array_map( static fn( $p ) => $row( $p, 2 ), $stored ) );
	return array_column( snt_ability_edge_errors_summary()['paths'], 'value' );
};
$own = array( '/', '/notes/0a1b2c3d4e5f6a7b/', '/notes/a', '/r/abcd1234', '/feed/', '/wp-json/', '/wp-json/wp/v2/posts', '/wp-sitemap-posts-post-1.xml', '/.well-known/did.json', $file );
ok( $own === $shown( $own ), 'the site\'s own addresses read as stored: a page, a coded link, the feed, the REST API, a sitemap, a well-known file and a file it ships' );
foreach ( array(
	'/some%20words/here/'                        => '/{text}/here',
	'/Some-Page/'                                => '/some-page',
	'/notes/a/#some words'                       => '/notes/a',
	'/#some words'                               => '/',
	'/someone@example.test'                      => '/{email}',
	'/wp-json/some words'                        => '/wp-json/{text}',
	'/wp-content/themes/x/Gone.0a1b2c3d4e5f.css' => '/wp-content/themes/x/{token}',
	'/Main.0a1b2c3d4e5f.css'                     => '/{token}',
	'/wp-content/../wp-content/themes/x/Main.0a1b2c3d4e5f.css' => '/wp-content/../wp-content/themes/x/{token}',
	'/door-k7q'                                  => '/(login)',
	'/door-k7q/wp-login.php'                     => '/(login)/wp-login.php',
	'/blog/door-k7q'                             => '/blog/(login)',
	'/door-k7q/some words'                       => '/(login)/{text}',
) as $in => $out ) {
	ok( array( $out ) === $shown( array( $in ) ), "$in reads as $out" );
}

$GLOBALS['__rows'] = array( 'err_path' => array( $row( '*' ) ), 'err_path_status' => array( $row( '520 dynamic *', 3 ), $row( '503 - *', 2 ) ) );
$star = snt_ability_edge_errors_summary();
ok( array( $row( '520 dynamic /{text}', 3 ), $row( '503 - /{text}', 2 ) ) === $star['paths_by_status'], 'a request for "*" keeps its status and its cache answer, and reads as text' );
ok( array( $row( '/{text}' ) ) === $star['paths'], 'as it does in the list of paths' );

$today = array( 'day' => gmdate( 'Y-m-d' ) ); // the probes are counted per day.
$GLOBALS['__rows'] = array(
	'err_path'        => array( $row( '/notes/a/', 5, 50 ), $row( '/some words', 4, 40 ), $row( '/other words', 3, 30 ), $row( '/wp-includes/a b.php', 2 ) + $today, $row( '/wp-includes/c d.php' ) + $today ),
	'err_path_status' => array( $row( '503 dynamic /notes/a/', 5 ), $row( '503 dynamic /some words', 4 ), $row( '503 dynamic /other words', 3 ), $row( '522 - /some words' ) ),
	'err_path_asker'  => array( $row( 'visitor 503 503 dynamic /notes/a/', 5 ), $row( 'visitor 503 503 dynamic /some words', 4 ), $row( 'visitor 503 503 dynamic /other words', 3 ), $row( 'worker 503 - dynamic /some words', 2 ) ),
	'err_when'        => array( $row( '2026-12-21T03:05 visitor 503 EZE /some%20words' ), $row( '2026-12-21T03:05 visitor 503 EZE /other%20words' ), $row( '2026-12-21T03:04 visitor 503 EZE /notes/a/', 5 ) ),
);
$stored = sn_edge_errors_reading( 7 );
$edge   = snt_ability_edge_errors_summary();
$cf     = snt_ability_cloudflare_status()['errors_5xx'];
ok( array( $row( '/{text}', 7, 70 ), $row( '/notes/a/', 5, 50 ) ) === $edge['paths'], 'rows that come to one path add up, most first' );
ok( array( 'total' => 3, 'paths' => array( $row( '/wp-includes/{text}', 3 ) ) ) === $edge['probes'], 'so do the probes, and their total stays' );
ok( array( $row( '503 dynamic /{text}', 7 ), $row( '503 dynamic /notes/a/', 5 ), $row( '522 - /{text}' ) ) === $edge['paths_by_status'], 'a path under another status stays its own row' );
$asked = static fn( $path, $origin, $who, $n ) => array( 'path' => $path, 'edge' => 503, 'origin' => $origin, 'cache' => 'dynamic', 'asker' => $who, 'requests' => $n );
ok( 7 === count( $cf['paths_by_day'] ) && array( $asked( '/{text}', '503', 'visitor', 7 ), $asked( '/notes/a/', '503', 'visitor', 5 ), $asked( '/{text}', '-', 'worker', 2 ) ) === $cf['paths_by_day'][0]['paths'], 'each day\'s paths add up per asker and answer' );
$at = static fn( $minute, $path, $n ) => array( 'at' => "2026-12-21T03:$minute", 'asker' => 'visitor', 'edge' => 503, 'colo' => 'EZE', 'path' => $path, 'requests' => $n );
ok( array( $at( '05', '/{text}', 2 ), $at( '04', '/notes/a/', 5 ) ) === $cf['when']['rows'], 'the list of when each one happened adds up per minute and stays newest first' );
$lists = array( 'paths' => 1, 'probes' => 1, 'paths_by_status' => 1 );
ok( array_intersect_key( $edge, $lists ) == array_intersect_key( $cf, $lists ), 'the two abilities give the same lists' );
$lists += array( 'paths_by_day' => 1, 'when' => 1 );
ok( array_keys( $stored ) === array_keys( $cf ) && array_diff_key( $stored, $lists ) === array_diff_key( $cf, $lists ) && array( 'rows', 'more', 'query' ) === array_keys( $cf['when'] ), 'every other field is what the reader gives' );
$GLOBALS['__record'] = array( 'configured' => true, 'fetched_at' => 1, 'token' => null, 'zone' => null, 'firewall' => null );
ok( $cf === snt_ability_cloudflare_status()['errors_5xx'], 'with a stored monitor record too' );
ok( $stored === sn_edge_errors_reading( 7 ) && '/some words' === $stored['paths'][1]['value'] && '/some%20words' === $stored['when']['rows'][0]['path'], 'the reading the screens are built on keeps each path as stored' );
$GLOBALS['__rows'] = array();
$none = snt_ability_cloudflare_status()['errors_5xx'];
ok( array() === $none['paths'] && array( 'stored' => false, 'paths' => null ) === array_slice( $none['paths_by_day'][0], 1 ) && array() === $none['when']['rows'], 'with nothing stored the lists stay empty, and a day with no rows stays null' );
unlink( ABSPATH . $file );
unlink( ABSPATH . basename( $file ) );
foreach ( array( 'wp-content/themes/x', 'wp-content/themes', 'wp-content', '' ) as $dir ) { rmdir( ABSPATH . $dir ); }

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
