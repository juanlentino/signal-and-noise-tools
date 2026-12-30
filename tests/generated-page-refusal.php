<?php
/**
 * Tests: sn-apply and the Pages that S&N > Content writes from a form (/now,
 * /about/uses, /workflow). A save of the form writes the Page again, so a
 * change that the next save would erase is refused with the name of the ability
 * that changes the form. What the save leaves alone can still be changed here.
 * A link put in with ai-link-apply has the same answer.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/generated-page-refusal.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
define( 'SN_WORKFLOW_SLUG', 'workflow' );
$GLOBALS['signed'] = ''; // the Application Password of the call; none is wp-admin.
require __DIR__ . '/lib/sn-apply-door.php';
require dirname( __DIR__ ) . '/inc/content-surfaces.php';
const PATHS = array( 'now' => 10, 'about/uses' => 11, 'workflow' => 12 );
function get_page_by_path( $path ) { return isset( PATHS[ $path ] ) ? get_post( PATHS[ $path ] ) : null; }
function wp_get_post_revision( &$id ) { $row = get_post( $id ); return $row && 'revision' === $row->post_type ? $row : null; }
function wp_restore_post_revision( $id ) { return wp_update_post( array( 'ID' => get_post( $id )->post_parent ) + array_intersect_key( get_post( $id, ARRAY_A ), array_flip( array( 'post_title', 'post_content', 'post_excerpt' ) ) ) ); }

$body = "<!-- wp:paragraph -->\n<p>The first sentence is long enough to be found.</p>\n<!-- /wp:paragraph -->";
$hash = snt_corpus_content_hash( $body );
$page = static fn( $id, $slug, array $more = array() ) => snt_door_post( $id, $body, $more + array( 'post_type' => 'page', 'post_name' => $slug ) );
/** The three Pages, another Page, and a note that has the slug of one of them. */
$site = static function () use ( $page, $body ) {
	$page( 10, 'now' ); $page( 11, 'uses', array( 'post_parent' => 5 ) ); $page( 12, 'workflow' ); $page( 13, 'music' );
	snt_door_post( 14, $body, array( 'post_name' => 'now' ) );
};

echo "Group: every kind of change is sorted\n";
$none  = array( 'alt_text', 'og_card', 'anchor_sweep', 'create_draft', 'delete_draft', 'roadmap_board', 'dismiss', 'change_class_backfill' );
$site();
foreach ( SNT_SN_APPLY_CHANGE_TYPES as $type ) {
	if ( in_array( $type, array( 'surfaces', 'restore_revision' ), true ) ) { continue; }
	foreach ( PATHS as $path => $id ) {
		$said = snt_sn_apply_generated_page_refusal( $type, array( 'post_id' => $id ), array() );
		ok( in_array( $type, $none, true ) ? null === $said : is_wp_error( $said ) && 'generated_page' === $said->get_error_code() && 409 === $said->get_error_data()['status'], "$type on /$path: " . ( in_array( $type, $none, true ) ? 'writes nothing the form writes' : 'refused' ) );
	}
}
ok( is_wp_error( snt_sn_apply_generated_page_refusal( 'a_type_to_come', array( 'post_id' => 10 ), array() ) ), 'a kind of change that is not known counts as one that writes the body' );
ok( null === snt_sn_apply_generated_page_refusal( 'sentence_replace', array( 'post_id' => 13 ), array() ) && null === snt_sn_apply_generated_page_refusal( 'sentence_replace', array( 'post_id' => 14 ), array() ), 'another Page, and a note with the same slug, are not touched by this' );
ok( null === snt_sn_apply_generated_page_refusal( 'anchor_sweep', array( 'scope' => 'provenance_anchors' ), array() ), 'a target that is not a post has no Page' );

echo "\nGroup: at the door, dry run, live and staged\n";
$edit = array( 'phrase' => 'The first sentence is long enough to be found.', 'replacement' => 'My own words are long enough as well.' );
foreach ( PATHS as $path => $id ) {
	foreach ( array( 'a dry run' => array( true, 'publish' ), 'a live write' => array( false, 'publish' ), 'a staged one' => array( false, 'revision' ) ) as $how => list( $dry, $mode ) ) {
		$site();
		$before = $GLOBALS['db']['posts'];
		$r      = snt_door( 'sentence_replace', $id, $edit, $hash, $dry, $mode );
		ok( 'generated_page' === $r['code'] && 409 === $r['status'] && true === $r['gates']['fingerprint']['passed'] && str_contains( $r['told'], 'signal-noise/content-form-apply' ), "/$path, $how: refused, and the answer names content-form-apply" );
		ok( $before === $GLOBALS['db']['posts'], '...and nothing is stored' );
	}
}
$site();
ok( snt_door( 'sentence_replace', 13, $edit, $hash, false )['applied'], 'the same change on another Page goes in' );
$site();
$r = snt_door( 'batch', 10, array( 'changes' => array( array( 'type' => 'sentence_replace', 'payload' => $edit ) ) ), $hash, true );
ok( 'generated_page' === $r['code'], 'a batch is refused like the edits in it' );

echo "\nGroup: the fields beside the body\n";
$words = 'A line of words that is long enough to pass every check of its own length here.';
foreach ( array(
	array( 10, 'excerpt', true ), array( 11, 'excerpt', true ), array( 12, 'excerpt', false ),
	array( 10, 'meta_description', true ), array( 11, 'meta_description', true ), array( 12, 'meta_description', false ),
	array( 10, 'seo_title', true ), array( 12, 'seo_title', true ), array( 12, 'og_card_title', true ), array( 12, 'focus_keyword', true ),
) as list( $id, $field, $goes_in ) ) {
	$site();
	$r = snt_door( 'surfaces', $id, array( $field => $words ), null, true );
	ok( $goes_in ? 'ok' === $r['code'] : 'generated_page' === $r['code'], array_search( $id, PATHS, true ) . ", $field: " . ( $goes_in ? 'the save leaves it alone, so it can be set here' : 'the save writes it from the Dek, so it is refused' ) );
}
$site();
ok( 'generated_page' === snt_door( 'surfaces', 12, array( 'excerpt' => '' ), null, true )['code'], 'workflow: clearing the excerpt is refused too' );

echo "\nGroup: accepting a stored version\n";
foreach ( array(
	array( 10, null, false, 'a whole version of /now' ),
	array( 10, 'post_content', false, 'a staged body of /now' ),
	array( 10, 'post_excerpt', true, 'a staged excerpt of /now, which the save leaves alone,' ),
	array( 12, 'post_excerpt', false, 'a staged excerpt of /workflow' ),
	array( 12, 'post_title', false, 'a staged title of /workflow' ),
) as list( $id, $field, $goes_in, $what ) ) {
	$site();
	$row = array( 'post_title' => 'A title', 'post_content' => $body, 'post_excerpt' => 'An excerpt.' );
	$row[ $field ?? 'post_content' ] = 'post_excerpt' === $field ? 'Another excerpt, long enough to pass.' : ( 'post_title' === $field ? 'Another title' : str_replace( 'first', 'second', $body ) );
	snt_door_post( 900, $row['post_content'], array( 'post_type' => 'revision', 'post_parent' => $id, 'post_name' => "$id-revision-v1" ) + $row );
	$GLOBALS['__post_meta'] = $field ? array( 900 => array( SNT_SN_APPLY_STAGED_NOTE => snt_sn_apply_staged_note_for( $GLOBALS['db']['posts'][ $id ], array( $field ) ) ) ) : array();
	$r = snt_door( 'restore_revision', $id, array( 'revision_id' => 900 ), $hash, true );
	ok( $goes_in ? 'ok' === $r['code'] : 'generated_page' === $r['code'], "$what: " . ( $goes_in ? 'can be accepted' : 'refused' ) );
}

echo "\nGroup: a link put in with ai-link-apply\n";
function rest_get_authenticated_app_password() { return '' === $GLOBALS['signed'] ? null : $GLOBALS['signed']; }
require_once __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
require_once __DIR__ . '/../inc/abilities-ai-health.php';
$at = strpos( $body, 'first sentence' );
foreach ( PATHS + array( 'music' => 13 ) as $path => $id ) {
	foreach ( array( 'an agent' => '11111111-2222-3333-4444-555555555555', 'wp-admin' => '' ) as $who => $signed ) {
		$site();
		$GLOBALS['signed'] = $signed;
		$r    = snt_ability_ai_link_apply( array( 'post_id' => $id, 'anchor' => 'first sentence', 'context_snippet' => '', 'fingerprint' => snt_ai_drift_fingerprint( $body, 'first sentence', $at ), 'target_url' => 'https://site.example/n8/' ) );
		$kept = $body === $GLOBALS['db']['posts'][ $id ]['post_content'];
		ok( 13 === $id ? is_array( $r ) && ! $kept : is_wp_error( $r ) && 'generated_page' === $r->get_error_code() && 409 === $r->get_error_data()['status'] && $kept, "/$path, $who: " . ( 13 === $id ? 'another Page takes the link' : 'refused, and nothing is stored' ) );
	}
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
