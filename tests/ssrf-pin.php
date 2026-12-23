<?php
/**
 * Tests: the connection pin, on real cURL handles. A request is bound to the
 * addresses the guard accepted, under the name the handle holds, and a request
 * that core holds to public addresses fails when only refused ones are left.
 *
 * Nothing leaves this machine: cURL answers every name under .localhost itself,
 * and a small server listens on 127.0.0.1. Nothing listens on ::1, so a pin to
 * ::1 ends in "could not connect" (7), and a connection (0) means that cURL chose
 * the address.
 *
 * Run: php tests/ssrf-pin.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
if ( ! function_exists( 'curl_exec' ) ) { echo "Result: 0 passed, 0 failed. No cURL here.\n"; exit( 0 ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url( $p = '' ) { return 'http://own.localhost' . $p; }
$GLOBALS['external'] = '';
function apply_filters( $hook, $value, ...$args ) { return 'http_request_host_is_external' === $hook ? $GLOBALS['external'] === $args[0] : $value; }
$GLOBALS['unpinned'] = '';
function update_option( $k, $v, $a = null ) { $GLOBALS['unpinned'] = $v['host']; return true; }

// The name server, as each test sets it: host => addresses. 127.0.0.9 is the one the guard refuses.
$GLOBALS['dns']     = array();
$GLOBALS['lookups'] = 0;
function sn_ssrf_resolve_host_all( $host ) { ++$GLOBALS['lookups']; return $GLOBALS['dns'][ $host ] ?? array(); }
function sn_ssrf_resolve_host( $host ) { return $GLOBALS['dns'][ $host ][0] ?? ''; }
function sn_ssrf_ip_blocked( $ip ) { return ! in_array( $ip, array( '::1', '127.0.0.1' ), true ); }

require __DIR__ . '/../inc/ssrf-guard.php';

$server = stream_socket_server( 'tcp://127.0.0.1:0' );
$port   = (int) substr( strrchr( stream_socket_get_name( $server, false ), ':' ), 1 );
/** Connect to a host through the pin and return cURL's error number. $asked is the address WordPress was given, when it is not the one on the handle. */
function connect( $host, $safe = false, $asked = null ) {
	global $port;
	$GLOBALS['unpinned'] = '';
	$GLOBALS['lookups']  = 0;
	$handle = curl_init( "http://$host:$port/" );
	curl_setopt_array( $handle, array( CURLOPT_CONNECT_ONLY => true, CURLOPT_TIMEOUT => 3, CURLOPT_PROXY => '', CURLOPT_RETURNTRANSFER => true ) );
	sn_ssrf_pin_curl_handle( $handle, array( 'reject_unsafe_urls' => $safe ), 'http://' . ( $asked ?? $host ) . ":$port/" );
	curl_exec( $handle );
	return curl_errno( $handle );
}
ok( 0 === connect( 'nobody.localhost' ) && 'nobody.localhost' === $GLOBALS['unpinned'], 'control: a name without an answer reaches the server through cURL, and is recorded' );

echo "\nGroup: the guard's answer is the one the connection uses\n";
$GLOBALS['dns']['a.localhost'] = array( '::1' );
ok( ! sn_ssrf_host_blocked( 'a.localhost' ), 'the guard accepts the host' );
$GLOBALS['dns']['a.localhost'] = array( '127.0.0.9' );
ok( 7 === connect( 'a.localhost', true ) && 0 === $GLOBALS['lookups'] && '' === $GLOBALS['unpinned'], 'an answer that changes after the check is not asked for' );
$GLOBALS['dns']['a.localhost'] = array();
ok( 7 === connect( 'a.localhost' ), 'nor is one missing: the accepted address is used while the name server is down' );
ok( 7 === connect( 'A.localhost' ), 'capital letters are the same host' );
$GLOBALS['dns']['b.localhost'] = array( '::1' );
ok( ! sn_ssrf_host_blocked( 'B.localhost.' ), 'the guard reads a host with a final dot as the same name' );
$GLOBALS['dns']['b.localhost'] = array( '127.0.0.9' );
ok( 7 === connect( 'b.localhost', true ), '...and the connection finds what it accepted' );
ok( sn_ssrf_host_blocked( 'b.localhost' ) && 1 === connect( 'b.localhost', true ), 'a later refusal takes the earlier answer back' );

echo "\nGroup: the name on the handle\n";
$GLOBALS['dns']['xn--bcher-kva.localhost'] = array( '::1' );
$GLOBALS['dns']['bücher.localhost']        = array( '::1' );
ok( 7 === connect( 'xn--bcher-kva.localhost', false, 'bücher.localhost' ), 'an international name is pinned in the form that is sent' );
ok( sn_ssrf_host_blocked( 'bücher.localhost' ), 'the guard is asked about that form: any other is refused' );
$GLOBALS['dns']['e.localhost'] = array( '::1' );
ok( 7 === connect( 'E.localhost' ) && 1 === $GLOBALS['lookups'], 'a host the guard was not asked about is looked up in the one spelling' );
$GLOBALS['dns']['second.localhost'] = array( '::1' );
ok( 7 === connect( 'second.localhost', false, 'first.localhost' ), 'after a redirect the new host is the one that is pinned' );

echo "\nGroup: only refused addresses are left\n";
$GLOBALS['dns']['c.localhost'] = array( '127.0.0.9' );
ok( 1 === connect( 'c.localhost', true ) && '' === $GLOBALS['unpinned'], 'a request held to public addresses fails before it connects' );
ok( 0 === connect( 'c.localhost' ) && 'c.localhost' === $GLOBALS['unpinned'], 'any other request goes on, and is recorded' );
$GLOBALS['dns']['own.localhost'] = array( '127.0.0.9' );
ok( 0 === connect( 'own.localhost', true ), "so does one to the site's own host" );
$GLOBALS['external'] = 'c.localhost';
ok( 0 === connect( 'c.localhost', true ), "and one to a host that core's filter lets through" );
$GLOBALS['external'] = '';
$GLOBALS['dns']['d.localhost'] = array( '127.0.0.9', '::1' );
ok( sn_ssrf_host_blocked( 'd.localhost' ) && 7 === connect( 'd.localhost', true ), 'an allowed address among refused ones is the one that is pinned' );
ok( 0 === connect( 'nobody.localhost', true ) && 'nobody.localhost' === $GLOBALS['unpinned'], 'a name server that does not answer stops nothing, and is recorded' );

echo "\nGroup: what a pin needs\n";
/** Whether a PHP without this function says that it can pin. */
function pins_without( $name ) { return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d disable_functions=' . $name . ' -r ' . escapeshellarg( "define( 'ABSPATH', '/' ); require '" . dirname( __DIR__ ) . "/inc/ssrf-guard.php'; echo sn_ssrf_pinning_available() ? 'yes' : 'no';" ) ); }
ok( 'yes' === pins_without( 'curl_share_init' ), 'both cURL functions Requests asks for are there: a connection can be pinned' );
ok( 'no' === pins_without( 'curl_init' ) && 'no' === pins_without( 'curl_exec' ), 'without either, Requests uses another transport and nothing is pinned' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
