<?php
/**
 * signal-noise/watch-finding-set (inc/abilities-watch-finding.php): the one
 * write an agent has on a watch. It stores text against a ripe watch's
 * current state and changes nothing else.
 *
 * Run: php tests/watch-finding-set.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
}
$GLOBALS['__opt']  = array();
$GLOBALS['__reg']  = array();
$GLOBALS['__ripe'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__opt'][ $k ] = $v; return true; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function __( $s, $d = null ) { return $s; }
function add_action( $h, $cb, $p = 10, $a = 1 ) { if ( 'wp_abilities_api_init' === $h ) { $cb(); } }
function wp_register_ability( $slug, $args ) { $GLOBALS['__reg'][ $slug ] = $args; }
function snt_watches_ripe( $now = null, $rows = null ) { return $GLOBALS['__ripe']; }

require __DIR__ . '/../inc/watch-remedies.php';
require __DIR__ . '/../inc/abilities-watch-finding.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; }
}

echo "watch-finding-set\n\n";

$reg = $GLOBALS['__reg']['signal-noise/watch-finding-set'] ?? null;
ok( is_array( $reg ) && 'snt_ability_perm_manage_options' === $reg['permission_callback'], 'registered, for the owner only' );
ok( false === $reg['meta']['annotations']['readonly'] && false === $reg['meta']['annotations']['destructive'], 'a write, not a destructive one' );
ok( array( 'id', 'key', 'text' ) === $reg['input_schema']['required'] && false === $reg['input_schema']['additionalProperties'], 'input is id, key and text, with an optional recommend and nothing else' );
$root = dirname( __DIR__ );
ok( false !== strpos( (string) file_get_contents( "$root/inc/mcp/mcp-capabilities.php" ), "'signal-noise/watch-finding-set'," ), 'on the write door allowlist' );
$remote = '';
foreach ( glob( "$root/inc/abilities-remote-*.php" ) as $f ) { $remote .= (string) file_get_contents( $f ); }
ok( '' !== $remote && false === strpos( $remote . (string) file_get_contents( "$root/inc/mcp/mcp-remote-guard.php" ), 'watch-finding' ), 'and not on the remote door' );

$row = array( 'id' => 'index_gap', 'label' => 'l', 'note' => '4 pages not indexed, 25 days since publish' );
$key = snt_watch_state_key( $row );

// Not ripe: nothing to attach a finding to.
$GLOBALS['__ripe'] = array();
$r = snt_ability_watch_finding_set( array( 'id' => 'index_gap', 'key' => $key, 'text' => 'x' ) );
ok( $r instanceof WP_Error && 'snt_watch_not_ripe' === $r->get_error_code() && array() === $GLOBALS['__opt'], 'refused when the watch is not ripe right now, and nothing is stored' );

// Ripe, but the state moved since the agent read it.
$GLOBALS['__ripe'] = array( $row );
$r = snt_ability_watch_finding_set( array( 'id' => 'index_gap', 'key' => 'index_gap:000000000000', 'text' => 'x' ) );
ok( $r instanceof WP_Error && 'snt_watch_key_stale' === $r->get_error_code() && array() === $GLOBALS['__opt'], 'refused when the key is not the watch\'s current key' );
ok( $key === ( $r->data['key'] ?? '' ), 'and the refusal carries the current key, so the agent can read again' );

$r = snt_ability_watch_finding_set( array( 'id' => 'index_gap', 'key' => $key, 'text' => '   ' ) );
ok( $r instanceof WP_Error && 'snt_watch_finding_empty' === $r->get_error_code() && array() === $GLOBALS['__opt'], 'an empty finding is refused' );

// The write itself.
$r = snt_ability_watch_finding_set( array( 'id' => 'index_gap', 'key' => $key, 'text' => 'In the sitemap, linked from /services.', 'recommend' => 'Click Request indexing' ) );
ok( is_array( $r ) && true === $r['stored'] && 'index_gap' === $r['id'] && $key === $r['key'], 'stored against the ripe watch and its key' );
ok( 'In the sitemap, linked from /services.' === $r['finding']['text'] && 'Click Request indexing' === $r['finding']['recommend'], 'and it answers with what was stored' );
ok( 1 === preg_match( '/^\d{4}-\d\d-\d\dT/', (string) $r['finding']['at'] ), 'with the time as ISO 8601' );
ok( array( SNT_WATCH_FINDINGS_OPT ) === array_keys( $GLOBALS['__opt'] ), 'it writes its own option and nothing else' );
ok( 'In the sitemap, linked from /services.' === snt_watch_finding( $row )['text'], 'and the reader returns it for that state' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
