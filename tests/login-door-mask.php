<?php
/**
 * Standalone test: 5xx paths show the custom sign-in address as /(login).
 *
 * The two functions that read the edge 5xx rows return each path with the
 * address replaced, so every screen, ability and mail built on them does too.
 * The answer's shape stays.
 *
 * Run: php tests/login-door-mask.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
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
$row = static fn( $v, $n = 1 ) => array( 'value' => $v, 'requests' => $n, 'bytes' => 0 );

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

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
