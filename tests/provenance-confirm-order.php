<?php
/**
 * Two calendars put one text into two Bitcoin transactions, in two blocks. A
 * pending version shows the transaction and the count of the last message. A
 * confirmed one keeps neither, whichever path confirms it and in every order
 * of arrival: its proof is its block.
 * Run: php tests/provenance-confirm-order.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'SN_PROV_CRED_TEST', true );
define( 'SN_PROV_DID_TEST', true );
class WP_REST_Request { public function __construct( private string $body ) {} public function get_body() { return $this->body; } }
class WP_REST_Response { public function __construct( public $data = null, public $status = 200 ) {} }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function get_permalink( $p ) { return 'https://site.example/n/'; }
function get_the_date( $f, $p ) { return '2026-07-01T14:32:00-04:00'; }
function add_shortcode() { return true; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return esc_html( $t ); }
function esc_url( $u ) { return (string) $u; }
function wp_kses( $s, $a = array() ) { return (string) $s; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
$GLOBALS['SN_PROV_RENDER_GUARD_OFF'] = true;
require __DIR__ . '/lib/provenance-world.php';
foreach ( array( 'render', 'did', 'credential' ) as $part ) { require_once SNT_PATH . "inc/provenance-$part.php"; }

const TX_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'; // the first calendar's, in block 900100.
const TX_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'; // the second calendar's.
const BLOCK_B = 900200;
$say = array(
	'A' => array( 'status' => 'pending', 'bitcoin_txid' => TX_A, 'confirmations' => 2 ),
	'B' => array( 'status' => 'pending', 'bitcoin_txid' => TX_B, 'confirmations' => 5 ),
	'C' => array( 'status' => 'confirmed', 'bitcoin_block' => BLOCK_B ),
);
$n = 0;
/** A note whose version 1 was sent and waits for Bitcoin. */
$waiting = function () use ( &$n ) { $GLOBALS['w']['ots'] = 'pending'; $id = save( ++$n, array( 'post_content' => 'text' ) ); event( $id ); return $id; };
$head = fn( $id ) => sn_prov_get_chain( $id )[0];
/** The Worker's callback, as its handler receives it. */
$tell = fn( $id, array $m ) => sn_prov_confirm_handler( new WP_REST_Request( json_encode( $m + array( 'note_uid' => sn_prov_note_uid( $id ), 'version' => 1, 'content_hash' => $head( $id )['content_hash'], 'ts' => time() ) ) ) )->status;
/** Is it confirmed, with its block and no transaction, in the chain, the credential, the chip and the panel? */
$clean = function ( $id ) use ( $head ) {
	$c      = $head( $id );
	$anchor = sn_prov_credential( $id, null )['evidence'][0]['anchor'];
	$shown  = json_encode( $anchor ) . sn_prov_render_chip( $id ) . sn_prov_render_panel( $id );
	return 'confirmed' === $c['status'] && ! array_key_exists( 'bitcoin_txid', $c ) && ! array_key_exists( 'confirmations', $c )
		&& BLOCK_B === $c['bitcoin_block'] && 'confirmed' === $anchor['status'] && BLOCK_B === $anchor['block'] && ! str_contains( $shown, TX_A ) && ! str_contains( $shown, TX_B ) && ! str_contains( $shown, '/6' );
};

echo "The callback, in every order of arrival\n";
foreach ( array( 'ABC', 'BAC', 'ACB', 'BCA', 'CAB', 'CBA', 'ABAC', 'ACC' ) as $order ) {
	$id = $waiting(); $done = false; $right = true;
	foreach ( str_split( $order ) as $m ) {
		$code = $tell( $id, $say[ $m ] );
		$done = $done || 'C' === $m;
		if ( $done ) { $right = $right && ( 'C' === $m ? 200 : 404 ) === $code && $clean( $id ); continue; }
		$chip  = sn_prov_render_chip( $id );
		$right = $right && 200 === $code && $say[ $m ] === array_intersect_key( $head( $id ), $say[ $m ] )
			&& str_contains( $chip, 'Pending · ' . $say[ $m ]['confirmations'] . '/6' ) && str_contains( $chip, '/tx/' . $say[ $m ]['bitcoin_txid'] );
	}
	ok( $right, "$order: pending shows the last message, confirmed shows the block alone", json_encode( array_diff_key( $head( $id ), array( 'payload' => 1 ) ) ) );
}

echo "The other paths that confirm\n";
$id = $waiting(); $tell( $id, $say['A'] );
$GLOBALS['w']['ots_more'] = array( 'bitcoin_block' => BLOCK_B, 'bitcoin_txid' => TX_A, 'confirmations' => 2 );
sn_prov_reconcile_post( $id );
ok( $clean( $id ), 'the ledger record, read by the sweep, even when it still names the transaction', json_encode( array_diff_key( $head( $id ), array( 'payload' => 1 ) ) ) );
$GLOBALS['w']['code'] = 502; $id = $waiting(); $GLOBALS['w']['code'] = 202; // the answer to the first send was lost.
$GLOBALS['w']['ots']    = 'confirmed';
$GLOBALS['w']['during'] = fn() => $tell( $id, $say['A'] );
sn_prov_reconcile_post( $id );
ok( 'confirmed' === $head( $id )['status'] && ! isset( $head( $id )['bitcoin_txid'] ) && ! isset( $head( $id )['confirmations'] ), 'the answer to a second send', json_encode( array_diff_key( $head( $id ), array( 'payload' => 1 ) ) ) );

echo "The transaction and its count belong together\n";
$id = $waiting(); $tell( $id, $say['A'] ); $tell( $id, array( 'status' => 'pending', 'bitcoin_txid' => TX_B ) );
ok( TX_B === $head( $id )['bitcoin_txid'] && ! isset( $head( $id )['confirmations'] ), 'a new transaction does not take the count of the old one' );
$id = $waiting(); $tell( $id, $say['A'] ); $tell( $id, array( 'status' => 'pending', 'confirmations' => 5 ) );
ok( ! isset( $head( $id )['bitcoin_txid'] ) && 5 === $head( $id )['confirmations'], 'a count without a transaction is not put on the old one' );
$id = $waiting(); $tell( $id, $say['A'] ); $tell( $id, array( 'bitcoin_txid' => TX_B ) + $say['C'] );
ok( TX_B === $head( $id )['bitcoin_txid'] && ! isset( $head( $id )['confirmations'] ), 'a transaction that the confirmation itself names is accepted, without the old count' );
$id = $waiting(); $tell( $id, $say['A'] ); $before = $head( $id );
sn_prov_update_commit( $id, 1, array( 'dispatch_attempted' => 5 ), $before['content_hash'] );
ok( array( 'dispatch_attempted' => 5 ) + $before == $head( $id ), 'a write about something else leaves them' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
