<?php
/**
 * Standalone tests for the owner's approval of a citation: the admin-post
 * handler's flash codes, and the state and action a claims row offers.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( '__' ) ) { function __( $t, $d = '' ) { return $t; } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); } }
function sn_admin_post_url( $action = '' ) { return 'https://example.test/wp-admin/admin-post.php?_wpnonce=n-' . $action; }

// The store's writer, as a spy: what it was asked, and what it answers.
$GLOBALS['__set'] = array(); $GLOBALS['__set_ok'] = true;
function sn_cit_set_approved( $id, $approved ) { $GLOBALS['__set'][] = array( $id, $approved ); return $GLOBALS['__set_ok']; }

require __DIR__ . '/../inc/citations-core.php';
require __DIR__ . '/../inc/admin-post-actions/citations.php';
$approval = __DIR__ . '/../inc/citations-approval.php';
if ( is_file( $approval ) ) { require $approval; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
echo "citation graph: owner approval\n\n";

echo "the handler\n";
$h = function_exists( 'sn_handle_citation_approval' );
ok( $h && 'citation_shown' === sn_handle_citation_approval( array( 'claim' => '7', 'approved' => '1' ) ) && array( array( 7, true ) ) === $GLOBALS['__set'], 'approving answers citation_shown and asks the store to approve that row' );
$GLOBALS['__set'] = array();
ok( $h && 'citation_hidden' === sn_handle_citation_approval( array( 'claim' => '7', 'approved' => '0' ) ) && array( array( 7, false ) ) === $GLOBALS['__set'], 'hiding answers citation_hidden and asks the store to hide that row' );
$GLOBALS['__set_ok'] = false;
ok( $h && 'citation_approval_none' === sn_handle_citation_approval( array( 'claim' => '7', 'approved' => '1' ) ), 'a row the store did not change (a non-public tier, a missing row) answers citation_approval_none' );
$GLOBALS['__set_ok'] = true; $GLOBALS['__set'] = array();
ok( $h && 'citation_approval_none' === sn_handle_citation_approval( array() ) && 'citation_approval_none' === sn_handle_citation_approval( array( 'claim' => 'x', 'approved' => '1' ) ) && 'citation_approval_none' === sn_handle_citation_approval( array( 'claim' => '7' ) ) && 'citation_approval_none' === sn_handle_citation_approval( array( 'claim' => '7', 'approved' => 'yes' ) ) && array() === $GLOBALS['__set'], 'no claim, a non-number, no choice or an unknown choice writes nothing' );
$flash = (string) file_get_contents( __DIR__ . '/../inc/admin-flash-messages.php' );
foreach ( array( 'citation_shown', 'citation_hidden', 'citation_approval_none' ) as $code ) {
	ok( 1 === preg_match( "/'$code'\s+=> array\( '(success|info)', '[^'\x{2014}\x{2013}]+' \)/u", $flash ), "$code has a plain message with no dash" );
}
$map = (string) file_get_contents( __DIR__ . '/../inc/admin-post-handler.php' );
ok( 1 === preg_match( "/'citation_approval'\s+=> 'sn_handle_citation_approval'/", $map ), 'the dispatcher maps citation_approval, so the nonce and the capability check are its own' );

echo "\nthe row's state and action\n";
$f   = function_exists( 'sn_cit_approval_state' ) && function_exists( 'sn_cit_approval_action' ) && function_exists( 'sn_cit_approval_cell' );
$row = static fn( $tier, $approved, $id = 5, $approved_tier = null ) => (object) array( 'id' => $id, 'tier' => $tier, 'approved' => $approved, 'approved_tier' => $approved_tier ?? ( '1' === $approved ? $tier : '' ), 'source_url' => 'https://www.blog.example/2026/post', 'target_url' => 'https://example.test/notes/x/' );
ok( $f && 'Waiting for you' === sn_cit_approval_state( $row( 'verified', '0' ) ) && 'Waiting for you' === sn_cit_approval_state( $row( 'unattributed', '0' ) ), 'a public-tier row not yet approved reads "Waiting for you"' );
ok( $f && 'Shown on the note' === sn_cit_approval_state( $row( 'verified', '1' ) ), 'an approved public-tier row reads "Shown on the note"' );
ok( $f && 'Not shown' === sn_cit_approval_state( $row( 'asserted', '0' ) ) && 'Not shown' === sn_cit_approval_state( $row( 'unverified', '1' ) ), 'a non-public tier reads "Not shown", approved or not' );
$a = $f ? sn_cit_approval_action( $row( 'verified', '0' ) ) : null;
ok( $f && array( 'approved' => 1, 'label' => 'Show on the note', 'name' => 'Show on the note: www.blog.example/2026/post' ) === $a, 'a waiting row offers "Show on the note", named with its source host' );
$a = $f ? sn_cit_approval_action( $row( 'unattributed', '1' ) ) : null;
ok( $f && array( 'approved' => 0, 'label' => 'Hide from the note', 'name' => 'Hide from the note: www.blog.example/2026/post' ) === $a, 'a shown row offers "Hide from the note"' );
ok( $f && 0 === ( sn_cit_approval_action( $row( 'asserted', '1' ) )['approved'] ?? null ), 'an approved row whose tier dropped can still be hidden' );
ok( $f && null === sn_cit_approval_action( $row( 'asserted', '0' ) ) && null === sn_cit_approval_action( $row( 'verified', '0', 0 ) ), 'a non-public unapproved row, or a row with no id, offers nothing' );
$moved = $row( 'verified', '1', 5, 'unattributed' );
ok( $f && 'Waiting for you' === sn_cit_approval_state( $moved ) && 1 === ( sn_cit_approval_action( $moved )['approved'] ?? null ) && 'Show on the note' === ( sn_cit_approval_action( $moved )['label'] ?? '' ), 'approved as unattributed, now verified: reads "Waiting for you" and offers "Show on the note" again' );
$moved = $row( 'unattributed', '1', 5, 'verified' );
ok( $f && 'Waiting for you' === sn_cit_approval_state( $moved ) && 1 === ( sn_cit_approval_action( $moved )['approved'] ?? null ), 'approved as verified, now unattributed: waiting again' );
$dropped = $row( 'asserted', '1', 5, 'unattributed' );
ok( $f && 'Not shown' === sn_cit_approval_state( $dropped ) && 'Hide from the note' === ( sn_cit_approval_action( $dropped )['label'] ?? '' ), 'approved, then the tier dropped to a non-public one: "Not shown", and Hide is still offered' );
ok( $f && 'Shown on the note' === sn_cit_approval_state( $row( 'unattributed', '1', 5, 'unattributed' ) ), 'the tier came back to the one the owner approved: shown again' );
$cell = $f ? sn_cit_approval_cell( $row( 'verified', '0' ) ) : '';
ok( $f && 0 === strpos( $cell, 'Waiting for you' ) && false !== strpos( $cell, '<form method="post" action="https://example.test/wp-admin/admin-post.php?_wpnonce=n-citation_approval">' ) && false !== strpos( $cell, '<input type="hidden" name="action" value="sn_citation_approval" />' ) && false !== strpos( $cell, '<input type="hidden" name="claim" value="5" />' ) && false !== strpos( $cell, '<input type="hidden" name="approved" value="1" />' ), 'the cell states the row in words, then a real form on the citation_forget path: the action, the claim, the choice' );
ok( $f && 1 === preg_match( '#<button type="submit" class="button button-small" aria-label="Show on the note: www\.blog\.example/2026/post">Show on the note</button>#', $cell ), 'a real submit button whose accessible name starts with its visible words and includes the source host' );
ok( $f && 'Not shown' === sn_cit_approval_cell( $row( 'unverified', '0' ) ), 'a row with nothing to do is its state alone, no form' );
$evil = $row( 'verified', '0' ); $evil->source_url = 'https://x.example/"><script>1</script>';
ok( $f && false === strpos( sn_cit_approval_cell( $evil ), '<script>' ), 'a hostile source URL is escaped in the button name' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
