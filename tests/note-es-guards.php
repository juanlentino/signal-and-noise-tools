<?php
/**
 * What the Spanish notes and pages stay out of. The real handlers run here on
 * the real hooks: a Spanish note and an English one are published, saved,
 * withdrawn and deleted, and every record, event and row the handlers make is
 * compared. The English one is the control: with it, each of them acts.
 *
 * Run: php tests/note-es-guards.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
require __DIR__ . '/lib/note-es-site.php';
function did( $what ) { $GLOBALS['acted'][ $what ] = true; }
function has_term( $t, $x, $id ) { return true; } // even one filed under the notes category.
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function clean_object_term_cache( $id, $t ) {}
function get_page_uri( $p ) { return get_post( $p )->post_name; }
function get_the_author_meta( $f, $id ) { return 'A'; }
function update_post_meta( $id, $k, $v ) { did( $k ); return true; }
function wp_generate_password( ...$a ) { return 'p'; }
function get_terms( $a ) { return array(); }
function delete_post_meta( $id, $k ) { return true; }
function wp_next_scheduled( $h, $a = array() ) { return false; }
function wp_schedule_single_event( $at, $h, $a = array() ) { did( $h ); return true; }
function sn_credential( $k ) { return 'x'; }
function snt_gsc_sync_is_ready() { return true; }
function sn_jev_is_ready() { return false; }
function register_rest_route( ...$a ) {}
function sn_prov_active() { return true; }
function sn_prov_read_again( $id ) {}
function sn_prov_change_class_clear_pending( $id ) {}
function sn_prov_read_failed() { return false; }
function sn_prov_drop_unsent( $id ) { return null; }
function sn_prov_record( $post, $author ) { did( 'provenance record' ); return array(); }
function sn_prov_is_note( $id ) { return has_term( 'notes', 'category', $id ); }
function sn_cf_is_configured() { return false; }
function sn_seo_record_render_change() {} // The pages' date: tests/note-es-dates.php.

require __DIR__ . '/../inc/bilingual.php';
foreach ( array( 'public-text', 'provenance-core-subject-parts', 'archive-push', 'webhooks', 'websub', 'publish-window', 'inbound-pass', 'search-console-coverage', 'ml-artifacts', 'jev-collision', 'jev-tells', 'editor-change-label' ) as $file ) {
	require_once __DIR__ . "/../inc/$file.php";
}
note_es_site();
meta( 20, '_sn_prov_sign', '1' ); // a row no screen offers for this type.
$GLOBALS['options'][ SN_WEBHOOKS_OPTION ] = array( array( 'id' => 'w', 'enabled' => true, 'url' => 'https://r.test/', 'events' => array_keys( sn_webhook_events() ) ) );

/** What acts when a post goes through its life. */
$life = static function ( $id ) {
	$GLOBALS['acted'] = array();
	$post = get_post( $id );
	do_action( 'transition_post_status', 'publish', 'future', $post );
	do_action( 'wp_after_insert_post', $id, $post, true, null );
	do_action( 'transition_post_status', 'publish', 'publish', $post );
	do_action( 'transition_post_status', 'draft', 'publish', $post );
	do_action( 'before_delete_post', $id, $post );
	$acted = array_keys( $GLOBALS['acted'] );
	sort( $acted );
	return $acted;
};

echo "Group: publish, save, withdraw, delete\n";
$control = $life( 10 );
$expected = array( 'provenance record', SN_ARCHIVE_PUSH_HOOK, SN_WEBHOOK_DISPATCH_HOOK, SN_WEBSUB_CRON_HOOK, SN_PUBLISH_WINDOW_META, SN_INBOUND_PASS_PUBLISH_HOOK, SNT_GSC_INSPECT_ONE_HOOK, SNT_ML_REBUILD_ASYNC_HOOK );
ok( array() === array_diff( $expected, $control ), 'the control: an English note is signed, pushed to the archive, sent to webhooks and the feed hub, stamped, linked, inspected and compared' );
ok( array() === $life( 20 ), 'a Spanish note, read by the owner: none of them' );
ok( array() === $life( 21 ), 'nor one not yet read' );

echo "\nGroup: asked directly\n";
ok( 'note' === sn_prov_subject_kind( get_post( 10 ) ) && '' === sn_prov_subject_kind( get_post( 20 ) ) && ! in_array( 'sn_note_es', sn_prov_subject_post_types(), true ), 'not a subject to sign, in any category, with any row' );
snt_change_label_hook_saves();
ok( isset( $GLOBALS['hooks']['rest_pre_insert_post'] ) && ! isset( $GLOBALS['hooks']['rest_pre_insert_sn_note_es'] ), 'its saves are not asked for a change label' );
ok( 'not-a-note' === sn_jev_collision_check( 22 )['error'] && 'not-a-note' === sn_jev_tells_check( 22 )['error'], 'the editorial checks, written for English, refuse it' );
ok( array( 'post:1', 'post:2', 'post:3', 'post:4', 'post:10', 'post:11', 'post:12', 'post:13' ) === array_keys( snt_gsc_coverage_targets() ), 'the coverage sweep inspects the English notes and the pages' );

echo "\nGroup: the pages in Spanish\n";
put( 30, 'page', 'publish', 'now' );   put( 31, 'page', 'publish', 'ahora', array( '_sn_en_counterpart' => 30, '_sn_es_text_hash' => 'h' ) );
put( 32, 'page', 'publish', 'stats' ); put( 33, 'page', 'publish', 'estadisticas', array( '_sn_en_counterpart' => 32 ) );
ok( array( SN_WEBHOOK_DISPATCH_HOOK ) === $life( 30 ) && array( SN_WEBHOOK_DISPATCH_HOOK ) === $life( 2 ), 'the control: an English page is sent to webhooks, and so is one the owner wrote in Spanish' );
ok( array() === $life( 31 ), 'one that the engine translated: none of them' );
meta( 31, '_sn_es_read', '1' );
ok( array() === $life( 31 ), 'nor once it is read' );
ok( array() === $life( 33 ), 'nor one whose words code prints' );
ok( ! isset( snt_gsc_coverage_targets()['post:' . put( 34, 'page', 'publish', 'llamada', array( '_sn_en_counterpart' => 3, '_sn_es_text_hash' => 'h' ) )->ID ] ) && isset( snt_gsc_coverage_targets()['post:31'] ), 'the coverage sweep inspects one once it is read' );

done();
