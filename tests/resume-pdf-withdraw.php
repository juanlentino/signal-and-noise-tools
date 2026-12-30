<?php
/**
 * The résumé's PDF file in uploads exists only while /resume is published
 * without a password (inc/resume-pdf/withdraw.php, and Generate itself).
 *
 * Generate runs for real through Dompdf, on a document without résumé
 * settings: the one that has a file (tests/resume-pdf-generate.php).
 *
 * Run: php tests/resume-pdf-withdraw.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

define( 'SN_RESUME_SLUG', 'resume' );
define( 'OBJECT', 'OBJECT' );
function get_page_by_path( $p ) { return 'resume' === $p ? ( $GLOBALS['page'] ?? null ) : null; }
require_once __DIR__ . '/lib/resume-pdf-harness.php';
require_once __DIR__ . '/lib/resume-pages-table.php';
$GLOBALS['wpdb']->pages = static fn() => isset( $GLOBALS['page'] ) ? array( array( 'resume', $GLOBALS['page']->post_status, $GLOBALS['page']->post_password ) ) : array();
require_once __DIR__ . '/../inc/resume-pdf/withdraw.php';
function sn_page_schedule_overdue( $path ) { return false; }
require_once __DIR__ . '/../inc/admin-flash-messages.php';
require_once __DIR__ . '/../inc/admin-post-actions/resume-draft.php';

$plain = sn_resume_doc_normalize( sn_resume_seed_doc() ); // no résumé settings.
$dir   = $GLOBALS['tmp'] . '/resume/';
$files = static function () use ( $dir ) { clearstatcache(); return array( file_exists( $dir . SN_RESUME_PDF_FILE ), file_exists( $dir . SN_RESUME_PDF_RETIRED_FILE ) ); };
$box   = static fn() => implode( "\n", array_column( sn_resume_pdf_variant_lines(), 'text' ) );
$base  = 'https://example.test/up/resume/' . SN_RESUME_PDF_FILE;
/** A site with a generated file, the retired name beside it, and /resume public. */
$start = static function () use ( $plain, $dir ) {
	$GLOBALS['not_public'] = false;
	$GLOBALS['page']       = (object) array( 'ID' => 1, 'post_status' => 'publish', 'post_password' => '' );
	sn_test_pdf_reset( $plain, array( 'sn_resume_engine_rev' => 7 ) );
	sn_resume_pdf_generate();
	file_put_contents( $dir . SN_RESUME_PDF_RETIRED_FILE, '%PDF-old' );
	$GLOBALS['purged'] = array();
};
/** The page leaves the public: a draft, or behind a password. */
$hide = static function ( $status = 'draft', $password = '' ) {
	$GLOBALS['not_public'] = true;
	$GLOBALS['page']       = (object) array( 'ID' => 1, 'post_status' => $status, 'post_password' => $password );
};

echo "Group: /resume stops being public\n";
$start();
$link = sn_resume_pdf_link( '' );
sn_resume_pdf_withdraw();
ok( array( true, true ) === $files() && array() === $GLOBALS['purged'], 'while it is public the file stays and nothing is purged' );
$hide();
sn_resume_pdf_withdraw();
ok( array( false, false ) === $files(), 'the file and the one with the old name go' );
ok( ! isset( $GLOBALS['opts']['sn_resume_pdf'] ) && 'by hand' === sn_resume_pdf_link( 'by hand' ), 'so do its facts: no link names it' );
ok( in_array( $base, $GLOBALS['purged'], true ) && in_array( $link, $GLOBALS['purged'], true ), 'and its addresses are purged, the ?v= one included' );
ok( ! isset( $GLOBALS['opts']['sn_resume_engine_rev'] ), 'the next admin load renders /resume again, without the link' );
$GLOBALS['purged'] = array();
sn_resume_pdf_withdraw();
ok( array() === $GLOBALS['purged'], 'with nothing left, nothing more is sent' );
$start();
$GLOBALS['not_public'] = true;
$GLOBALS['page']       = null;
sn_resume_pdf_withdraw();
ok( array( false, false ) === $files() && isset( $GLOBALS['opts']['sn_resume_engine_rev'] ), 'the page deleted: the files go, and no admin load creates it again' );
$start();
$hide( 'publish', 'pw' );
sn_resume_pdf_withdraw();
ok( array( false, false ) === $files(), 'a password on the page: the files go' );
foreach ( array( 'wp_after_insert_post' => 'every save', 'after_delete_post' => 'every deletion', 'sn_schedule_reconcile' => 'every tick' ) as $hook => $when ) {
	ok( in_array( 'sn_resume_pdf_withdraw', $GLOBALS['hooks'][ $hook ] ?? array(), true ), "it is asked after $when" );
}

echo "\nGroup: a page that could not be read\n";
foreach ( array( 'the database answers with an error' => 'Lost connection', 'the database does not answer' => '', 'the lookup remembers no page, and the page is there' => null ) as $how => $down ) {
	$start();
	$facts = $GLOBALS['opts'];
	$GLOBALS['not_public'] = true; // what the lookup answers.
	$GLOBALS['wpdb']->down = $down;
	sn_resume_pdf_withdraw();
	ok( array( true, true ) === $files() && $facts === $GLOBALS['opts'] && array() === $GLOBALS['purged'], "$how: the file, its facts and its link stay, and nothing is purged" );
	$e = sn_resume_pdf_generate();
	ok( is_wp_error( $e ) && 0 === strpos( $e->get_error_message(), 'Could not check whether /resume is public' ) && array( true, true ) === $files(), 'Generate says it could not check, and keeps the file' );
}
$GLOBALS['wpdb']->down = '';
$hide();
sn_resume_pdf_withdraw();
$kept = $files();
$GLOBALS['wpdb']->down = null;
sn_resume_pdf_withdraw();
ok( array( true, true ) === $kept && array( false, false ) === $files(), 'a draft that could not be read keeps its file until the next check reads it' );

echo "\nGroup: a file that cannot be removed\n";
$start();
$hide();
chmod( $dir, 0555 );
$locked = ! is_writable( $dir );
sn_resume_pdf_withdraw();
if ( $locked ) {
	ok( array( true, true ) === $files() && 'The PDF file could not be removed.' === ( $GLOBALS['opts']['sn_resume_pdf']['error'] ?? '' ), 'it is recorded beside the facts of the file' );
	ok( false !== strpos( $box(), 'The PDF file could not be removed.). The file above is still the one served.' ), 'and the PDF box says so' );
}
chmod( $dir, 0755 );
sn_resume_pdf_withdraw();
ok( array( false, false ) === $files() && ! isset( $GLOBALS['opts']['sn_resume_pdf'] ), 'the next check removes it' );

echo "\nGroup: Generate and Publish while /resume is not public\n";
$e = sn_resume_pdf_generate();
ok( is_wp_error( $e ) && array( false, false ) === $files(), 'Generate writes no file' );
ok( 'resume_pdf_failed' === sn_handle_resume_pdf_generate( array() ) && false !== strpos( $box(), '/resume is not published, or has a password, and its PDF is a public file. Publish the page, then press Generate.)' ) && false !== strpos( $box(), 'Nothing is served.' ), 'and the PDF box says why' );
$GLOBALS['opts']['sn_resume_draft'] = array( 'hero' => array( 'summary' => 'Another opening.' ) + $plain['hero'] ) + $plain;
ok( 'resume_published_pdf_failed' === sn_handle_resume_publish( array() ) && array( false, false ) === $files(), 'Publish stores the text, writes no file and says the PDF was not rebuilt' );
$GLOBALS['not_public'] = false;
$GLOBALS['page']       = (object) array( 'ID' => 1, 'post_status' => 'publish', 'post_password' => '' );
$GLOBALS['opts']['sn_resume_draft'] = $plain;
ok( 'resume_published' === sn_handle_resume_publish( array() ) && array( true, false ) === $files() && false === strpos( $box(), 'failed' ), 'with the page public again, Publish builds it and the reason is gone' );

sn_test_pdf_cleanup();
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
