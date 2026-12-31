<?php
/**
 * What a person or an agent is told when a post may not have a share card.
 *
 * Three abilities that make a card run through core's own
 * WP_Ability::execute(), so core checks each answer against its output schema.
 * The card module, the abilities and the admin-bar handler are the real ones.
 * No font is registered here, so a published post answers with the font reason.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/og-card-callers-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

function __( $s ) { return $s; }
function esc_html( $s ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_is_numeric_array( $d ) { return is_array( $d ) && array_is_list( $d ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function _doing_it_wrong( $f, $m ) { $GLOBALS['__wrong'][] = "$f: $m"; }
function wp_slash( $v ) { return $v; }
function current_user_can() { return true; }
function get_post( $p = null ) { return is_object( $p ) ? $p : ( $GLOBALS['__posts'][ (int) $p ] ?? null ); }
function update_post_meta( $id, $k, $v ) { $GLOBALS['__meta'][ $id ][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['__tr'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['__tr'][ $k ] = $v; return true; }
function get_current_user_id() { return $GLOBALS['__uid'] ?? 1; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function post_type_exists() { return true; }
function get_post_type_object() { return (object) array( 'public' => true ); }
function wp_upload_dir() { return array( 'basedir' => sys_get_temp_dir() . '/sn-og-callers-' . getmypid(), 'baseurl' => 'https://example.test/uploads', 'error' => false ); }
function wp_mkdir_p() { return true; }
function wp_register_ability( $name, $args ) { $GLOBALS['__reg'][ $name ] = $args; }
function snt_ability_perm_edit_post() { return true; }
function snt_ai_require_text_generation() { return null; }
function snt_ai_generate_with_constraints() { return 'A card title'; }
function check_ajax_referer() { return true; }
function wp_send_json_error( $data, $status = 200 ) { throw new Exception( $data['message'], $status ); }
if ( ! function_exists( 'imagettftext' ) ) { function imagettftext() {} }

require __DIR__ . '/lib/og-posts-table.php';
require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'class-wp-filter-sentinel.php', 'rest-api.php', 'abilities-api/class-wp-ability.php' ) );
function sn_cf_refresh_record( $id ) { update_post_meta( $id, '_sn_head_touched', time() ); } // inc/cloudflare-purge-record.php, without an edge.
foreach ( array( 'og-card-generator.php', 'abilities-rate-gate.php', 'corpus-inspect.php', 'abilities-update-post-surfaces.php', 'abilities-content.php', 'ai-og-card-title.php', 'abilities-ai-post-editor.php', 'admin-bar-menu-parts.php', 'sn-validate-checks.php', 'sn-apply/validation-gate2-parts.php' ) as $file ) {
	require_once __DIR__ . '/../inc/' . $file;
}
do_action( 'wp_abilities_api_init' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
/** Run a registered ability through core. */
function run( $name, array $input ) {
	return ( new WP_Ability( "signal-noise/$name", $GLOBALS['__reg'][ "signal-noise/$name" ] ) )->execute( $input );
}
/** An error as [ code, status, sentence ]; any other answer as it is. */
function told( $r ) {
	return is_wp_error( $r ) ? array( $r->get_error_code(), $r->get_error_data()['status'] ?? null, $r->get_error_message() ) : $r;
}

$when_published = 'The share card is made when this post is published.';
$never          = 'A post with a password has no share card.';
$fonts          = 'OG card regeneration failed (check that GD + theme fonts are available).';
$cases          = array(
	'draft'                  => array( 'draft', '', $when_published, 409 ),
	'pending'                => array( 'pending', '', $when_published, 409 ),
	'private'                => array( 'private', '', $when_published, 409 ),
	'scheduled'              => array( 'future', '', $when_published, 409 ),
	'published, password'    => array( 'publish', 'pw', $never, 409 ),
	'draft, password'        => array( 'draft', 'pw', $never, 409 ),
	'published (control)'    => array( 'publish', '', $fonts, 500 ),
);
foreach ( $cases as $label => list( $status, $password, $sentence, $code ) ) {
	echo "\nPost: $label\n";
	$GLOBALS['__posts'][7] = (object) array( 'ID' => 7, 'post_type' => 'post', 'post_status' => $status, 'post_password' => $password, 'post_title' => 'T', 'post_content' => 'Body.', 'post_excerpt' => '' );
	$GLOBALS['__meta']     = array();
	$GLOBALS['__tr']       = array();

	ok( array( 'snt_og_failed', $code, $sentence ) === told( run( 'regenerate-og-card', array( 'post_id' => 7 ) ) ), "regenerate-og-card: $code, and the sentence" );

	$r = told( run( 'update-post-surfaces', array( 'post_id' => 7, 'og_card_title' => 'Typed' ) ) );
	ok( array( 'ok' => true, 'post_id' => 7, 'updated' => array( 'og_card_title' ), 'card_regenerated' => false, 'message' => $sentence ) === $r, 'update-post-surfaces: the title is saved, and the sentence is in the answer' );
	ok( 'Typed' === ( $GLOBALS['__meta'][7]['_sn_og_card_title'] ?? '' ), 'control: the typed title is stored' );

	$r = told( run( 'ai-generate-og-card-title', array( 'post_id' => 7 ) ) );
	ok( array( 'ok' => true, 'title' => 'A card title', 'length' => 12, 'card_regenerated' => false, 'card_url' => null, 'message' => $sentence ) === $r, 'ai-generate-og-card-title: core accepts the answer with no card address' );
	ok( 'A card title' === ( $GLOBALS['__meta'][7]['_sn_og_card_title'] ?? '' ), 'control: the written title is stored' );

	$_POST = array( 'post_id' => '7' );
	try {
		sn_handle_quick_regen_og_card();
		$told = null;
	} catch ( Exception $e ) {
		$told = array( $e->getCode(), $e->getMessage() );
	}
	ok( array( $code, $sentence ) === $told, "admin bar: $code, and the same sentence" );

	$told = array();
	foreach ( snt_sn_apply_gate2_validation( 'og_card', array( 'post_id' => 7 ), array() )['findings'] as $f ) {
		$told[] = array( $f['severity'], $f['message'], $f['observed'], $f['expected'] );
	}
	$want = array( array( 'error', $sentence, $status . ( $password ? ', password' : '' ), 'publish, no password' ) );
	ok( ( 409 === $code ? $want : array() ) === $told, 'sn-apply, dry run included: ' . ( 409 === $code ? 'refused with the same sentence, and the state it found' : 'nothing to refuse' ) );
}
$r = told( run( 'update-post-surfaces', array( 'post_id' => 7, 'seo_title' => 'S' ) ) );
ok( '' === ( $r['message'] ?? null ), 'a write that leaves the card title alone has nothing to say about the card' );
ok( empty( $GLOBALS['__wrong'] ), 'core raised no notice on any schema' );
foreach ( array( 'update-post-surfaces', 'ai-generate-og-card-title' ) as $name ) {
	ok( isset( $GLOBALS['__reg'][ "signal-noise/$name" ]['output_schema']['properties']['message'] ), "$name: its schema names the message" );
}

// Cards are made at a steady pace: the same answer the other heavy abilities give.
echo "\nPace\n";
$GLOBALS['__tr'] = array();
$codes = array();
for ( $i = 0; $i <= SNT_OG_CARD_RATE_MAX; $i++ ) {
	$codes[] = told( run( 'regenerate-og-card', array( 'post_id' => 7 ) ) )[0];
}
ok( array( 'snt_og_failed' ) === array_values( array_unique( array_slice( $codes, 0, SNT_OG_CARD_RATE_MAX ) ) ), SNT_OG_CARD_RATE_MAX . ' calls in a row are taken, enough for a batch of notes' );
$r = run( 'regenerate-og-card', array( 'post_id' => 7 ) );
ok( array( 'snt_rate_limited', 429 ) === array( $r->get_error_code(), $r->get_error_data()['status'] ) && 60 === $r->get_error_data()['retry_after'], 'the next one is asked to retry, with the wait' );
$GLOBALS['__uid'] = 2;
ok( 'snt_og_failed' === told( run( 'regenerate-og-card', array( 'post_id' => 7 ) ) )[0], 'each person has their own pace' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
