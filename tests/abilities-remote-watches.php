<?php
/**
 * The remote twin of the watches read (contract 38, owner 2026-12-02).
 *
 * NOT byte-identical to signal-noise/watches, on purpose: the remote door is
 * reachable beyond the owner's machine, so a watch whose remedy is `owner`
 * (application passwords, 2FA, public username, login address) goes out
 * without its note, read, why and finding. Every other row passes through.
 *
 * Run: php tests/abilities-remote-watches.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$GLOBALS['__all']  = array();
$GLOBALS['__ripe'] = array();
$GLOBALS['__abilities'] = array();
$GLOBALS['__actions']   = array();
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $h ][] = $c; }
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; return true; }
function snt_watches() { return $GLOBALS['__all']; }
function snt_watches_ripe( $now = null, $rows = null ) { return $GLOBALS['__ripe']; }
$GLOBALS['__opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__opt'][ $k ] = $v; return true; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
class WP_Error { public $code; public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; } }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
$GLOBALS['__allowed'] = array();
function sn_remote_analytics_allows( $slug ) { return in_array( $slug, $GLOBALS['__allowed'], true ); }
require __DIR__ . '/../inc/watch-remedies.php';
require __DIR__ . '/../inc/abilities-watches.php';
require __DIR__ . '/../inc/abilities-remote-set-watches-parts.php';
foreach ( $GLOBALS['__actions']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$SLUG   = 'signal-noise/remote-watches';
$SECRET = 'SECRET-DETAIL user juan, app Phone, at /hidden-door';
$row    = function ( $id, $note ) {
	return array( 'id' => $id, 'label' => "label $id", 'note' => $note, 'read' => "read $id", 'why' => "why $id", 'date_only' => false, 'due' => '' );
};

echo "the registration\n";
$reg = $GLOBALS['__abilities'][ $SLUG ] ?? null;
ok( is_array( $reg ) && 'snt_ability_remote_watches' === $reg['execute_callback'] && 'snt_ability_perm_remote_watches' === $reg['permission_callback'], 'the twin is registered with its own callbacks' );
ok( false === ( $reg['meta']['show_in_rest'] ?? null ) && false === ( $reg['meta']['mcp']['public'] ?? null ) && true === ( $reg['meta']['annotations']['readonly'] ?? null ), 'no public run route, off the local doors, read-only' );
ok( array() === ( $reg['input_schema']['properties'] ?? null ) && false === ( $reg['input_schema']['additionalProperties'] ?? null ), 'it takes no arguments' );
$props = $reg['output_schema']['properties']['ripe']['items']['properties'] ?? array();
ok( array( 'id', 'label', 'remedy', 'key', 'date_only', 'due', 'note', 'read', 'why', 'finding', 'withheld' ) === array_keys( $props ), 'a ripe row declares exactly its eleven keys' );
ok( array( 'id', 'label', 'remedy', 'date_only', 'due' ) === array_keys( $reg['output_schema']['properties']['pending']['items']['properties'] ?? array() ), 'a pending row declares exactly its five keys' );
ok( false !== strpos( (string) ( $reg['description'] ?? '' ), 'NOT byte-identical' ) && false !== strpos( (string) $reg['description'], 'Withheld' ), 'the description says it is not byte-identical and what is withheld' );
ok( ! snt_ability_perm_remote_watches(), 'the permission callback refuses while its slug is not allowed' );
$GLOBALS['__allowed'] = array( 'signal-noise/remote-indexing-requests' );
ok( ! snt_ability_perm_remote_watches(), 'and a sibling slug does not open it' );
$GLOBALS['__allowed'] = array( $SLUG );
ok( snt_ability_perm_remote_watches(), 'it answers for its own slug, as a literal' );

echo "\nthe four owner watches are withheld\n";
$owner = array( 'app_passwords', 'admin_2fa', 'public_username', 'login_door_leak' );
ok( $owner === array_keys( array_filter( SNT_WATCH_REMEDIES, function ( $r ) { return 'owner' === $r; } ) ), 'the owner watches are exactly the four account-security ones' );
foreach ( $owner as $id ) {
	$GLOBALS['__ripe'] = array( $row( $id, $SECRET ) );
	$GLOBALS['__all']  = $GLOBALS['__ripe'];
	snt_watch_finding_set( $id, snt_watch_state_key( $GLOBALS['__ripe'][0] ), "finding $SECRET", "recommend $SECRET" );
	$local = snt_ability_watches( null );
	ok( $SECRET === $local['ripe'][0]['note'] && is_array( $local['ripe'][0]['finding'] ), "$id: the local read carries the note and the finding (control)" );
	$out = snt_ability_remote_watches( null );
	$r   = $out['ripe'][0];
	ok( false === strpos( json_encode( $out ), 'SECRET-DETAIL' ), "$id: nothing of its note or finding leaves on the remote door" );
	ok( true === $r['withheld'] && SNT_REMOTE_WATCH_WITHHELD === $r['note'] && '' === $r['read'] && '' === $r['why'] && null === $r['finding'], "$id: note is the fixed sentence, read and why are empty, finding is null, withheld is true" );
	ok( $id === $r['id'] && "label $id" === $r['label'] && 'owner' === $r['remedy'], "$id: id, label and remedy still say a watch is due" );
	ok( '' !== $local['ripe'][0]['key'] && '' === $r['key'], "$id: the state key, a short hash of the note, does not leave either" );
}

echo "\nthree named watches are withheld too, though an agent may act on them locally\n";
$named = defined( 'SNT_REMOTE_WATCH_WITHHELD_IDS' ) ? SNT_REMOTE_WATCH_WITHHELD_IDS : array();
ok( array( 'file_integrity', 'guard_routes', 'ipv6_build_ranges' ) === array_keys( $named ) && 3 === count( array_filter( $named, function ( $why ) { return is_string( $why ) && '' !== $why; } ) ), 'the named list is exactly file_integrity, guard_routes and ipv6_build_ranges, each with its reason' );
foreach ( array( 'file_integrity' => 'diagnose', 'guard_routes' => 'diagnose', 'ipv6_build_ranges' => 'code' ) as $id => $own ) {
	$GLOBALS['__ripe'] = array( $row( $id, $SECRET ) );
	$GLOBALS['__all']  = $GLOBALS['__ripe'];
	snt_watch_finding_set( $id, snt_watch_state_key( $GLOBALS['__ripe'][0] ), "finding $SECRET", "recommend $SECRET" );
	$local = snt_ability_watches( null );
	ok( $SECRET === $local['ripe'][0]['note'] && is_array( $local['ripe'][0]['finding'] ) && '' !== $local['ripe'][0]['key'], "$id: the local read carries the note, the finding and the key (control)" );
	$out = snt_ability_remote_watches( null );
	$r   = $out['ripe'][0];
	ok( false === strpos( json_encode( $out ), 'SECRET-DETAIL' ), "$id: nothing of its note or finding leaves on the remote door" );
	ok( true === $r['withheld'] && SNT_REMOTE_WATCH_WITHHELD === $r['note'] && '' === $r['read'] && '' === $r['why'] && '' === $r['key'] && null === $r['finding'], "$id: note is the fixed sentence, read, why and key are empty, finding is null, withheld is true" );
	ok( $id === $r['id'] && "label $id" === $r['label'] && $own === $r['remedy'], "$id: id, label and its own remedy still say a watch is due" );
}
ok( 'diagnose' === snt_watch_remedy( 'index_gap' ) && ! isset( $named['index_gap'] ), 'index_gap is outside both rules: not owner, not named (the pass-through control below)' );

echo "\nevery other watch passes through\n";
$GLOBALS['__ripe'] = array( $row( 'index_gap', '4 published notes not indexed' ), $row( 'dompdf_bump', 'Dompdf 3.2.0 is out' ) );
$GLOBALS['__all']  = array_merge( $GLOBALS['__ripe'], array( $row( 'admin_2fa', '' ), array( 'id' => 'wave4_telemetry', 'label' => 'wave 4', 'read' => 'r', 'date_only' => true, 'due' => '2026-12-26' ) ) );
snt_watch_finding_set( 'index_gap', snt_watch_state_key( $GLOBALS['__ripe'][0] ), 'Sitemap lists all four.', 'Click Request indexing' );
$local = snt_ability_watches( null );
$out   = snt_ability_remote_watches( null );
ok( '4 published notes not indexed' === $out['ripe'][0]['note'] && 'read index_gap' === $out['ripe'][0]['read'] && 'why index_gap' === $out['ripe'][0]['why'] && false === $out['ripe'][0]['withheld'], 'a diagnose watch keeps its note, read and why' );
ok( $local['ripe'][0]['finding'] === $out['ripe'][0]['finding'] && 'Sitemap lists all four.' === $out['ripe'][0]['finding']['text'], 'and its finding, as the local read gives it' );
ok( 'code' === $out['ripe'][1]['remedy'] && false === $out['ripe'][1]['withheld'] && null === $out['ripe'][1]['finding'], 'a code watch with no finding passes through with finding null' );
foreach ( $out['ripe'] as $r ) {
	ok( array( 'id', 'label', 'remedy', 'key', 'date_only', 'due', 'note', 'read', 'why', 'finding', 'withheld' ) === array_keys( $r ), "ripe row {$r['id']} carries exactly the declared keys, in order" );
}
ok( array( array( 'id' => 'admin_2fa', 'label' => 'label admin_2fa', 'remedy' => 'owner', 'date_only' => false, 'due' => '' ), array( 'id' => 'wave4_telemetry', 'label' => 'wave 4', 'remedy' => 'code', 'date_only' => true, 'due' => '2026-12-26' ) ) === $out['pending'], 'pending rows are id, label, remedy, date_only and due, with no read' );
ok( $local['counts'] === $out['counts'] && 2 === $out['counts']['ripe'] && 4 === $out['counts']['total'], 'counts are the local ones' );

echo "\nfailing closed\n";
$bad = snt_remote_watches_shape( array( 'ripe' => array( array( 'id' => 'app_passwords', 'label' => 'l', 'note' => $SECRET, 'read' => 'r', 'why' => 'w', 'finding' => array( 'text' => $SECRET ) ) ), 'pending' => array(), 'counts' => array() ) );
ok( true === $bad['ripe'][0]['withheld'] && false === strpos( json_encode( $bad ), 'SECRET-DETAIL' ), 'a row that arrives without a remedy is read from the map, never passed through' );
$new = snt_remote_watches_shape( array( 'ripe' => array( array( 'id' => 'a_watch_nobody_mapped', 'label' => 'l', 'note' => $SECRET, 'read' => 'r', 'why' => 'w', 'key' => 'k', 'finding' => array( 'text' => $SECRET ) ) ), 'pending' => array(), 'counts' => array() ) );
ok( true === $new['ripe'][0]['withheld'] && '' === $new['ripe'][0]['key'] && false === strpos( json_encode( $new ), 'SECRET-DETAIL' ), 'a watch missing from the remedy map is withheld until someone classifies it' );
$err = new WP_Error( 'snt_watches_unavailable' );
ok( $err === snt_remote_watches_shape( $err ), 'an error from the registry passes through untouched' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
