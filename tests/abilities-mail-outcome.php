<?php
/**
 * Mail on the local read door: sn-status{mail} says whether the mail server's
 * last answer was a refusal, since when and why, from the same record as the
 * Dashboard's Needs attention line.
 *
 * Run: php tests/abilities-mail-outcome.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$GLOBALS['o'] = array(); $GLOBALS['ab'] = array(); $GLOBALS['init'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; return true; }
function add_action( $h, $cb ) { if ( 'wp_abilities_api_init' === $h ) { $GLOBALS['init'][] = $cb; } }
function wp_register_ability( $slug, $args ) { $GLOBALS['ab'][ $slug ] = $args; }
class WP_Error { private $c; private $m; public function __construct( $c, $m ) { $this->c = $c; $this->m = $m; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } }
require dirname( __DIR__ ) . '/inc/mail-outcome.php';
require dirname( __DIR__ ) . '/inc/abilities-mail-outcome.php';
foreach ( $GLOBALS['init'] as $cb ) { $cb(); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? ++$pass : ++$fail; echo ( $c ? 'PASS' : 'FAIL' ) . ": $m\n"; }

$reg = $GLOBALS['ab']['signal-noise/mail-status'] ?? array();
ok( 'snt_ability_perm_manage_options' === ( $reg['permission_callback'] ?? '' ) && true === ( $reg['meta']['annotations']['readonly'] ?? null ), 'registered, for administrators, read-only' );
ok( false === ( $reg['meta']['mcp']['public'] ?? null ), 'read through sn-status, not a door tool of its own' );

$never = snt_ability_mail_status();
ok( array( 'state' => 'unknown', 'refused_since' => null, 'last_failure' => null, 'accepted' => 0, 'counting_since' => null ) === $never, 'nothing sent yet reads unknown, never fine' );

snt_mail_outcome_failed_cb( new WP_Error( 'wp_mail_failed', 'SMTP Error: could not reach owner@example.test' ) );
$r = snt_ability_mail_status();
ok( 'refused' === $r['state'] && $r['refused_since'] >= time() - 5, 'refused: the state and since when' );
ok( 'wp_mail_failed' === $r['last_failure']['code'] && false !== strpos( $r['last_failure']['message'], 'SMTP Error' ), '   ...with the reason' );
ok( false === strpos( (string) json_encode( $r ), 'example.test' ), '   ...and no address in it' );

snt_mail_outcome_succeeded_cb();
$r = snt_ability_mail_status();
ok( 'accepted' === $r['state'] && null === $r['refused_since'] && 1 === $r['accepted'], 'the next email the server takes ends it' );
ok( 'wp_mail_failed' === $r['last_failure']['code'], '   ...and the last refusal stays beside it, with its date' );
ok( array_keys( $reg['output_schema']['properties'] ) === array_keys( $r ), 'the schema names what the answer carries' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
