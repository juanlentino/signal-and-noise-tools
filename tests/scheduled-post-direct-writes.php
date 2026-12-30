<?php
/**
 * Tests: the writes that do not go through sn-apply leave a scheduled post
 * scheduled: the Apply buttons of the Health, Pattern Adoption and Block
 * Migrations screens and their abilities, the page editors (/now, /about/uses,
 * /workflow, /resume) and the Spanish résumé.
 *
 * WordPress publishes a scheduled post on any write once its time is less than
 * a minute away or has passed. These writes then refuse and change nothing. A
 * post scheduled for later, a draft and a published post take them as before.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/scheduled-post-direct-writes.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
define( 'OBJECT', 'OBJECT' );
define( 'SNT_PATH', dirname( __DIR__ ) . '/' );
foreach ( array( 'NOW' => 'now', 'ABOUT' => 'about', 'USES' => 'uses', 'RESUME' => 'resume' ) as $page => $slug ) { define( "SN_{$page}_SLUG", $slug ); }
require __DIR__ . '/lib/sn-apply-door.php';
function rest_get_authenticated_app_password() { return null; } // a button in wp-admin.
function get_page_by_path( $path ) { $GLOBALS['asked'] = $path; return 'about' === $path ? null : get_post( 7 ); }
function get_post_status( $id ) { return get_post( $id )->post_status; }
function esc_attr( $s ) { return esc_html( $s ); }
function wp_unslash( $v ) { return $v; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function sn_lang_en_counterpart( $id ) { return 9; }
function sn_jsonresume_page( $slug ) { return null; } // /cv/ is not public yet: its text is written, its PDF waits.
function sn_resume_pdf_generate() { sn_resume_sync_page(); return array(); } // the PDF itself has its own suites.
foreach ( array( 'abilities-ai-health', 'abilities-block-migrations', 'abilities-ai-pattern-adoption', 'now-page', 'uses-page', 'page-sync-engine', 'workflow-page', 'workflow-page-render', 'resume-page', 'resume-page-lanes', 'resume-sync-engine', 'resume-draft', 'resume-engine-rev', 'resume-es', 'resume-es-stale', 'abilities-resume-es', 'abilities-content-forms', 'admin-post-actions/content', 'admin-post-actions/workflow', 'admin-post-actions/resume-draft', 'admin-flash-messages' ) as $file ) {
	require_once SNT_PATH . "inc/$file.php";
}

$body = "<!-- wp:paragraph -->\n<p>The first sentence is long enough to be found.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">A heading</h4>\n<!-- /wp:heading -->";
$at   = static fn( $w ) => array( 'post_id' => 7, 'position' => strpos( $body, $w ), 'context_snippet' => '', 'fingerprint' => snt_ai_drift_fingerprint( $body, $w, strpos( $body, $w ) ) );
$told = static fn( $i ) => array( 'post_id' => 7, 'block_fingerprint' => snt_block_fp_fingerprint( parse_blocks( $body )[ $i ], 7, "0/$i" ) );
$pull = "<!-- wp:pullquote -->\n<figure class=\"wp-block-pullquote\"><blockquote><p>The first sentence is long enough to be found.</p></blockquote></figure>\n<!-- /wp:pullquote -->";

/** Store post 7 with this status, dated this many seconds from now, and start a new request. Returns its row. */
function dated( $seconds, $status ) {
	$date = gmdate( 'Y-m-d H:i:s', time() + $seconds );
	$options = $GLOBALS['db']['options'];
	snt_door_post( 7, $GLOBALS['body'], array( 'post_status' => $status, 'post_date' => $date, 'post_date_gmt' => $date ) );
	$GLOBALS['db']['options'] = $options;
	$GLOBALS['seen']          = array( 'posts' => array(), 'options' => array() );
	return $GLOBALS['db']['posts'][7];
}
/** One route, with post 7 in each state. $refused says whether an answer is the route's own refusal. */
function route( $name, callable $go, callable $refused ) {
	echo "\nGroup: $name\n";
	foreach ( array( 'whose time passed five minutes ago' => -300, 'due in half a minute' => 30 ) as $when => $seconds ) {
		$before  = dated( $seconds, 'future' );
		$options = $GLOBALS['db']['options'];
		$said    = $go();
		ok( $refused( $said ), "$name: one $when is refused" );
		ok( $before === $GLOBALS['db']['posts'][7], '...and is not written, so it stays scheduled' );
		ok( $options === $GLOBALS['db']['options'], '...and nothing else is stored' );
	}
	foreach ( array( 'scheduled for next month' => array( 30 * DAY_IN_SECONDS, 'future' ), 'that is a draft' => array( -DAY_IN_SECONDS, 'draft' ), 'that is published' => array( -DAY_IN_SECONDS, 'publish' ) ) as $what => list( $seconds, $status ) ) {
		$before = dated( $seconds, $status );
		$said   = $go();
		$after  = $GLOBALS['db']['posts'][7];
		ok( ! $refused( $said ) && $before['post_content'] !== $after['post_content'] && $status === $after['post_status'] && $before['post_date_gmt'] === $after['post_date_gmt'], "$name: one $what takes the change and keeps its status and date" );
	}
}

echo "\nGroup: the limit is one minute\n";
dated( 58, 'future' );
ok( is_wp_error( snt_sn_apply_schedule_overdue_error( get_post( 7 ) ) ), 'less than a minute away: refused' );
dated( 62, 'future' );
ok( null === snt_sn_apply_schedule_overdue_error( get_post( 7 ) ), 'a little more than a minute away: taken' );

$by_name = static fn( $r ) => is_wp_error( $r ) && 'snt_sn_apply_schedule_overdue' === $r->get_error_code() && 409 === $r->get_error_data()['status'];
route( 'ai-drift-apply', static fn() => snt_ability_ai_drift_apply( array( 'phrase' => 'found', 'replacement' => 'seen' ) + $at( 'found' ) ), $by_name );
route( 'ai-link-apply', static fn() => snt_ability_ai_link_apply( array( 'anchor' => 'first sentence', 'target_url' => 'https://site.example/n8/' ) + $at( 'first sentence' ) ), $by_name );
route( 'block-migrations-apply', static fn() => snt_ability_block_migrations_apply( $told( 2 ) + array( 'migration_type' => 'heading-hierarchy-skip', 'replacement_markup' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">A heading</h2>\n<!-- /wp:heading -->" ) ), $by_name );
route( 'pattern-adoption-apply', static fn() => snt_ability_pattern_adoption_apply( $told( 0 ) + array( 'pattern_type' => 'pull-quote', 'replacement_markup' => $pull ) ), $by_name );

dated( -300, 'future' );
$said = snt_sn_apply_schedule_overdue_error( get_post( 7 ) )->get_error_message();
ok( str_starts_with( $said, 'Nothing was changed.' ) && str_contains( $said, 'would publish it' ) && ! preg_match( '/post_date|cron|fingerprint|core/i', $said ), 'the refusal is a plain sentence that says what to do' );

$n      = 0;
$screen = static fn( $code ) => 'page_schedule_overdue' === $code && 'error' === sn_admin_flash_to_notice( $code )[0];
$resume = sn_resume_doc_get_raw();
$draft  = static function () use ( $resume, &$n ) { $resume['hero']['summary'] = 'Line ' . ( ++$n ); return $resume; };
route( 'the /now editor', static function () use ( &$n ) { return sn_handle_now_save( array( 'now' => array( 'groups' => array( array( 'label' => 'Building', 'items' => 'Thing ' . ( ++$n ) ) ) ) ) ); }, $screen );
route( 'the /about/uses editor', static function () use ( &$n ) { return sn_handle_uses_save( array( 'uses' => array( 'groups' => array( array( 'label' => 'Desk', 'items' => 'Lamp ' . ( ++$n ) . ' | warm' ) ) ) ) ); }, $screen );
route( 'the /workflow editor', static function () use ( &$n ) { return sn_handle_workflow_save( array( 'workflow' => array( 'title' => 'Workflow ' . ( ++$n ), 'dek' => 'How it is made.' ) ) ); }, $screen );
route( 'content-form-apply', static function () use ( &$n ) { return snt_content_form_apply( array( 'form' => 'workflow', 'fingerprint' => snt_content_form_fingerprint( 'workflow' ), 'changes' => array( 'title' => 'Workflow ' . ( ++$n ) ), 'dry_run' => false ) ); }, $by_name );
$GLOBALS['db']['options'][ SN_RESUME_DRAFT_OPTION ] = $draft();
route( 'Publish on the résumé screen', static function () use ( $draft ) {
	$said = sn_handle_resume_publish( array() );
	if ( 'page_schedule_overdue' !== $said ) { $GLOBALS['db']['options'][ SN_RESUME_DRAFT_OPTION ] = $draft(); }
	return $said;
}, $screen );
route( 'Revert on the résumé screen', static fn() => sn_handle_resume_revert( array() ), $screen );
route( 'Generate PDF on the résumé screen', static fn() => sn_handle_resume_pdf_generate( array() ), $screen );
route( 'the Spanish résumé on an admin load', static fn() => sn_resume_es_sync_page(), static fn( $r ) => false === $r );
$spanish = json_decode( sn_resume_es_source_json(), true );
dated( -300, 'future' );
$r = snt_resume_es_apply( array( 'document' => $spanish ) );
ok( is_array( $r ) && true === $r['dry_run'], 'resume-es-apply: a dry run on such a page still shows the change' );
route( 'resume-es-apply', static fn() => snt_resume_es_apply( array( 'document' => $spanish, 'dry_run' => false ) ), $by_name );

echo "\nGroup: a new page engine\n";
$before = dated( -300, 'future' );
delete_option( 'sn_resume_engine_rev' );
sn_resume_engine_regen();
ok( $before === $GLOBALS['db']['posts'][7] && false === get_option( 'sn_resume_engine_rev' ), 'the page is not written, and the next admin load tries again' );
dated( 0, 'publish' );
sn_resume_engine_regen();
ok( $body !== $GLOBALS['db']['posts'][7]['post_content'] && SN_RESUME_ENGINE_REV === get_option( 'sn_resume_engine_rev' ), 'once it is published, the page is written and the revision is noted' );

echo "\nGroup: a page that comes due after its editor asked\n";
$pub = sn_workflow_public_data( array( 'title' => 'Workflow', 'dek' => 'How it is made.' ) );
foreach ( array(
	'/now'      => static fn() => sn_now_upsert_page( sn_now_build_body( array( array( 'label' => 'Building', 'items' => array( 'One thing' ) ) ) ) ),
	'/resume'   => static fn() => sn_resume_upsert_page( sn_resume_page_body( $resume ) ),
	'/workflow' => static fn() => sn_workflow_upsert_page( sn_workflow_page_html( $pub ), $pub ),
) as $path => $write ) {
	$before = dated( 30, 'future' );
	ok( 0 === $write() && $before === $GLOBALS['db']['posts'][7], "$path: the write itself refuses it" );
	dated( DAY_IN_SECONDS, 'future' );
	ok( 7 === $write(), "...and takes $path when it is scheduled for tomorrow" );
}

echo "\nGroup: what cannot publish\n";
dated( -300, 'future' );
ok( 'now_cleared' === sn_handle_now_save( array() ) && 'uses_cleared' === sn_handle_uses_save( array() ), 'clearing the /now or /about/uses list writes no page, so it goes on' );
ok( 'workflow_withdrawn' === sn_handle_workflow_save( array() ) && 'draft' === $GLOBALS['db']['posts'][7]['post_status'], 'clearing /workflow still moves its page to draft' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
