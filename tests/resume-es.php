<?php
/**
 * Tests: the Spanish résumé (inc/resume-es.php, inc/resume-lang.php). One
 * Spanish file renders /cv/ and JuanLentino_CV.pdf through the same builder
 * and template as /resume; English output is untouched.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SNT_TEST_WITH_BLOCKS_PHP', true ); // The /resume body is serialized by core's get_comment_delimited_block_content().
require_once __DIR__ . '/lib/wp-core-blocks.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

if ( ! function_exists( 'wp_kses' ) ) { function wp_kses( $s, $allowed ) { return strip_tags( (string) $s, '<strong><em><a>' ); } }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_email( $s ) { return (string) $s; }
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__options'][ $k ] = $v; return true; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['__hooks'][ $h ][] = array( $cb, $p, $n ); }
function apply_filters( $t, $v ) { return $v; }
$GLOBALS['__page'] = null; $GLOBALS['__updates'] = array();
function get_page_by_path( $p ) { return empty( $GLOBALS['__missed'] ) ? $GLOBALS['__page'] : null; } // `__missed`: the lookup remembers no page.
require_once __DIR__ . '/lib/resume-pages-table.php';
$GLOBALS['wpdb']->pages = static fn() => $GLOBALS['__page'] ? array( array( 'cv', $GLOBALS['__page']->post_status, $GLOBALS['__page']->post_password ) ) : array();
function wp_slash( $v ) { return $v; }
function wp_update_post( $a ) { $GLOBALS['__updates'][] = $a; return $a['ID']; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
if ( ! class_exists( 'WP_Error' ) ) { class WP_Error { private $m; function __construct( $c = '', $m = '' ) { $this->m = $m; } function get_error_message() { return $this->m; } } }
function sn_lang_en_counterpart( $id ) { return 1184; }
function current_user_can( $c ) { return true; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t = 0 ) { return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
if ( ! defined( 'SN_RESUME_SLUG' ) ) { define( 'SN_RESUME_SLUG', 'resume' ); }
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }

require_once dirname( __DIR__ ) . '/inc/sn-apply/plan-changes.php'; // whether a scheduled post may be written now.
require_once __DIR__ . '/../inc/resume-page.php';
require_once __DIR__ . '/../inc/resume-sync-engine.php';
require_once __DIR__ . '/../inc/resume-es.php';
require_once __DIR__ . '/../inc/resume-jsonresume-route.php'; // sn_jsonresume_page(): is /cv/ public?
require_once __DIR__ . '/../inc/resume-pdf/withdraw.php'; // sn_resume_page_state(): the same, asked of the database.
require_once __DIR__ . '/../inc/resume-engine-rev.php'; // The real SN_RESUME_ENGINE_REV.

echo "\nTest: the Spanish file\n";
$raw = json_decode( (string) file_get_contents( __DIR__ . '/../inc/seed-content/resume-data-es.json' ), true );
ok( is_array( $raw ), 'resume-data-es.json is valid JSON' );
$flat = json_encode( $raw );
ok( false === strpos( $flat, '"phone"' ) && false === strpos( $flat, '"email"' ), 'no contact details in the committed file: they come from the live English document' );

$en  = sn_resume_doc_normalize( sn_resume_seed_doc() );
$en['pdf']['phone'] = '+1 555 0100'; $en['pdf']['email'] = 'juan@example.test'; $en['hero']['linkedin'] = 'https://www.linkedin.com/in/juanlentino';
$es  = sn_resume_es_merge( $raw, $en, 'https://x.test/uploads/resume/JuanLentino_CV.pdf?v=abcd1234' );
ok( is_array( $es ), 'the Spanish document normalizes' );
ok( '+1 555 0100' === $es['pdf']['phone'] && 'juan@example.test' === $es['pdf']['email'] && 'https://www.linkedin.com/in/juanlentino' === $es['hero']['linkedin'], 'contact details are taken from the English document' );
ok( count( $es['experience'] ) === 3 && count( $es['publications'] ) === 3 && count( $es['skills'] ) === 10, 'every section carries over (3 employers, 3 papers, 10 skill rows)' );

echo "\nTest: rendering\n";
$es_body = sn_resume_es_render( static fn() => sn_resume_body_html( $es ) );
ok( 'en' === sn_resume_lang(), 'the render language is switched back to English afterwards' );
foreach ( array( '>Curriculum vitae</h1>', 'Descargar PDF', '01 · Experiencia profesional', '>Credenciales</h2>', '>Publicaciones</h2>', '>Habilidades</h2>', 'Trayectoria anterior' ) as $needle ) {
	ok( false !== strpos( $es_body, $needle ), "the Spanish body says \"$needle\"" );
}
ok( false !== strpos( $es_body, 'JuanLentino_CV.pdf?v=abcd1234' ), 'the Download button points at the Spanish PDF' );
ok( false === strpos( $es_body, 'Download PDF' ) && false === strpos( $es_body, '>Resume<' ), 'no English heading leaks into /cv/' );
$en_body = sn_resume_body_html( $en );
ok( false !== strpos( $en_body, '>Resume<' ) && false !== strpos( $en_body, 'Download PDF' ) && false === strpos( $en_body, 'Descargar' ), 'the English body is untouched' );

echo "\nTest: filling /cv/\n";
$GLOBALS['__page'] = (object) array( 'ID' => 3650, 'post_status' => 'publish', 'post_password' => '', 'post_content' => '' );
$GLOBALS['__options'][ SN_RESUME_ES_PDF_OPT ] = array( 'url' => 'https://x.test/uploads/resume/JuanLentino_CV.pdf?v=abcd1234' );
ok( true === sn_resume_es_sync_page() && 1 === count( $GLOBALS['__updates'] ), '/cv/ is written once' );
ok( array( 'ID', 'post_content' ) === array_keys( $GLOBALS['__updates'][0] ), 'only its content is written: the status stays the owner\'s' );
$GLOBALS['__page']->post_content = $GLOBALS['__updates'][0]['post_content'];
ok( true === sn_resume_es_sync_page() && 1 === count( $GLOBALS['__updates'] ), 'an unchanged body is not written again' );
$GLOBALS['__page'] = null;
ok( false === sn_resume_es_sync_page(), 'no /cv/ page yet: nothing to fill' );

echo "\nTest: a page-engine bump re-renders /cv/ once\n";
// No sn_resume_pdf_location() here, so the PDF step fails and the sync falls
// through to the page write: this exercises the page branch only.
$live = sn_resume_doc_get();
$rev  = SN_RESUME_ENGINE_REV;
ok( sn_resume_es_sync_state( $live, $rev ) !== sn_resume_es_sync_state( $live, $rev + 1 ) && sn_resume_es_sync_state( $live, $rev ) === sn_resume_es_sync_state( $live, $rev ), 'the engine revision is part of what /cv/ was rendered from (same inputs, same state)' );
$GLOBALS['__page']    = (object) array( 'ID' => 3650, 'post_status' => 'publish', 'post_password' => '', 'post_content' => '' );
$GLOBALS['__updates'] = array();
$GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ] = sn_resume_es_sync_state( $live, $rev - 1 );
sn_resume_es_maybe_sync();
ok( 1 === count( $GLOBALS['__updates'] ) && array( 'ID', 'post_content' ) === array_keys( $GLOBALS['__updates'][0] ) && sn_resume_es_sync_state( $live, $rev ) === $GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ], 'last synced under the previous revision: /cv/\'s content is rewritten and the current state recorded' );
$GLOBALS['__page']->post_content = 'stale';
sn_resume_es_maybe_sync();
ok( 1 === count( $GLOBALS['__updates'] ), 'once: the next admin load leaves /cv/ alone' );

echo "\nTest: the Spanish PDF exists only while /cv/ is public\n";
$GLOBALS['__dir'] = sys_get_temp_dir() . '/sn-resume-es-' . getmypid(); mkdir( $GLOBALS['__dir'] );
$GLOBALS['__prefixes'] = array();
if ( true ) { // declared here, not hoisted: the cases above run without them.
	function sn_resume_pdf_location() { return array( 'dir' => $GLOBALS['__dir'], 'url' => 'https://x.test/uploads/resume' ); }
	function wp_mkdir_p( $d ) { return is_dir( $d ); }
	function wp_delete_file( $f ) { if ( empty( $GLOBALS['__stuck'] ) ) { unlink( $f ); } }
	function sn_resume_pdf_record_error( $k, $e ) { $GLOBALS['__options'][ $k ]['error'] = $e->get_error_message(); }
	function delete_option( $k ) { unset( $GLOBALS['__options'][ $k ] ); return true; }
	function sn_cf_purge_prefix( $u ) { $GLOBALS['__prefixes'][] = $u; return true; }
	function get_bloginfo( $k ) { return 'Name'; }
	function home_url( $p = '' ) { return 'https://x.test' . $p; }
	function sn_resume_pdf_render() { return array( 'bytes' => '%PDF-1.7' ); }
}
$file  = $GLOBALS['__dir'] . '/' . SN_RESUME_ES_PDF_FILE;
$check = static function () { sn_resume_es_pdf_check(); clearstatcache(); };
$public = sn_resume_es_sync_state( $live, $rev );
foreach ( array( 'a draft' => array( 'draft', '' ), 'behind a password' => array( 'publish', 'pw' ) ) as $how => $page ) {
	$GLOBALS['__page'] = (object) array( 'ID' => 3650, 'post_status' => 'publish', 'post_password' => '', 'post_content' => 'x' );
	$GLOBALS['__prefixes'] = array();
	ok( true === sn_resume_es_pdf_generate() && file_exists( $file ) && isset( $GLOBALS['__options'][ SN_RESUME_ES_PDF_OPT ]['sha256'] ), '/cv/ public: Generate writes the file and its facts' );
	ok( array( 'https://x.test/uploads/resume/JuanLentino_CV.pdf' ) === $GLOBALS['__prefixes'], 'and drops every older ?v= copy at the edge' );
	$GLOBALS['__prefixes'] = array();
	$check();
	ok( file_exists( $file ) && array() === $GLOBALS['__prefixes'], 'and the check leaves them' );
	$GLOBALS['__page'] = (object) array( 'ID' => 3650, 'post_status' => $page[0], 'post_password' => $page[1], 'post_content' => 'x' );
	$GLOBALS['__stuck'] = true;
	$check();
	ok( file_exists( $file ) && array() === $GLOBALS['__prefixes'] && '' !== (string) ( $GLOBALS['__options'][ SN_RESUME_ES_PDF_OPT ]['error'] ?? '' ), "/cv/ is $how and the file cannot be removed: nothing is purged, and the PDF box says so" );
	$GLOBALS['__stuck'] = false;
	$GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ] = $public;
	$check();
	ok( ! file_exists( $file ) && ! isset( $GLOBALS['__options'][ SN_RESUME_ES_PDF_OPT ] ), "/cv/ is $how: the file and its facts go" );
	ok( array( 'https://x.test/uploads/resume/JuanLentino_CV.pdf' ) === $GLOBALS['__prefixes'], 'and every ?v= copy at the edge, in one purge' );
	$check();
	ok( 1 === count( $GLOBALS['__prefixes'] ), 'with no file, nothing more is sent' );
	ok( false === sn_resume_es_pdf_generate() && ! file_exists( $file ) && ! isset( $GLOBALS['__options'][ SN_RESUME_ES_PDF_OPT ]['error'] ), "Generate writes no file while /cv/ is $how, and reports no failure" );
	$last = end( $GLOBALS['__updates'] );
	ok( false === strpos( $last['post_content'], 'JuanLentino_CV.pdf' ) && array( 'ID', 'post_content' ) === array_keys( $last ), 'and /cv/ is rendered without the Download button, its status untouched' );
	$GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ] = $public;
	sn_resume_es_maybe_sync();
	ok( $public !== $GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ], 'what /cv/ was synced as says it was not public, so publishing it builds the PDF again' );
	// Withdrawn and published again with no admin load in between.
	$GLOBALS['__page'] = (object) array( 'ID' => 3650, 'post_status' => 'publish', 'post_password' => '', 'post_content' => 'x' );
	sn_resume_es_pdf_generate();
	$GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ] = $public;
	$GLOBALS['__page']->post_status = 'private';
	$check();
	$GLOBALS['__page']->post_status = 'publish';
	sn_resume_es_maybe_sync();
	ok( file_exists( $file ) && $public === $GLOBALS['__options'][ SN_RESUME_ES_SYNC_OPT ], 'published again at once: the next admin load builds it' );
}
$GLOBALS['__prefixes'] = array();
$facts                 = $GLOBALS['__options'];
$GLOBALS['__missed']   = true;
foreach ( array( 'the database answers with an error' => 'Lost connection', 'the database does not answer' => '', 'the lookup remembers no page, and the page is there' => null ) as $how => $down ) {
	$GLOBALS['wpdb']->down = $down;
	$check();
	ok( file_exists( $file ) && $facts === $GLOBALS['__options'] && array() === $GLOBALS['__prefixes'], "$how: the file, its facts and its link stay, and nothing is purged" );
	if ( ! file_exists( $file ) ) { touch( $file ); $GLOBALS['__options'] = $facts; $GLOBALS['__prefixes'] = array(); }
}
$GLOBALS['__missed'] = false;
unlink( $file );
foreach ( array( 'wp_after_insert_post' => 'every save', 'after_delete_post' => 'every deletion', 'sn_schedule_reconcile' => 'every tick' ) as $hook => $when ) {
	ok( in_array( 'sn_resume_es_pdf_check', array_column( $GLOBALS['__hooks'][ $hook ] ?? array(), 0 ), true ), "it is asked after $when" );
}
rmdir( $GLOBALS['__dir'] );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
