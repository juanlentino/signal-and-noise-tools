<?php
/**
 * Signal & Noise Tools: the résumé's PDF in uploads follows /resume.
 *
 * It is a file in a public folder, so it exists only while /resume is published
 * without a password, as the Spanish one does with /cv/
 * (sn_resume_es_pdf_check(), inc/resume-es.php). The one résumé's PDF is not a
 * file: its route asks for the page itself (inc/resume-pdf/operations.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the page at a slug is public, asked of the database itself. The
 * lookup behind sn_jsonresume_page() answers null for a page that is not public
 * and for one that could not be read, and remembers either; a file is removed
 * only on an answer.
 *
 * @param string $slug 'resume' or 'cv'.
 * @return string 'public' (published without a password), 'hidden', 'none' (no
 *                such page), or '' when the database did not answer.
 */
function sn_resume_page_state( $slug ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a fresh read, never a remembered one.
	return (string) $wpdb->get_var( $wpdb->prepare( // one row whatever is there, so null is no answer.
		"SELECT CASE WHEN COUNT(*) = 0 THEN 'none' WHEN SUM( CASE WHEN post_status = 'publish' AND post_password = '' THEN 1 ELSE 0 END ) > 0 THEN 'public' ELSE 'hidden' END FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'page' AND post_parent = 0",
		$slug
	) );
	// phpcs:enable
}

/**
 * Remove the résumé's PDF files, their facts and their copies at the edge when
 * /resume is not public. Asked after every save and deletion, and on the
 * five-minute tick; a page that could not be read keeps them until the next.
 *
 * @return void
 */
function sn_resume_pdf_withdraw() {
	$loc   = sn_resume_pdf_location();
	$files = null === $loc ? array() : array_filter( array( SN_RESUME_PDF_FILE, SN_RESUME_PDF_RETIRED_FILE ), static fn( $f ) => file_exists( $loc['dir'] . '/' . $f ) );
	$page  = $files ? sn_resume_page_state( 'resume' ) : '';
	if ( 'hidden' !== $page && 'none' !== $page ) {
		return;
	}
	$issued = (array) get_option( SN_RESUME_PDF_ISSUED, array() );
	$gone   = array();
	foreach ( $files as $file ) {
		$gone = array_merge( $gone, sn_resume_pdf_retire_file( $loc, $file, $issued ) );
	}
	sn_cf_purge_urls( $gone );
	foreach ( $files as $file ) {
		if ( file_exists( $loc['dir'] . '/' . $file ) ) { // still there: the PDF box says so, and the next check tries again.
			sn_resume_pdf_record_error( sn_resume_pdf_is_one() ? SN_RESUME_OPS_PDF_OPTION : SN_RESUME_PDF_OPTION, new WP_Error( 'sn_resume_pdf_delete', 'The PDF file could not be removed.' ) );
			return;
		}
	}
	delete_option( SN_RESUME_PDF_OPTION );
	// The page names the file, so the next admin load renders it again
	// (sn_resume_engine_regen()). A page that was deleted is not created again.
	if ( 'hidden' === $page ) {
		delete_option( 'sn_resume_engine_rev' );
	}
}
add_action( 'wp_after_insert_post', 'sn_resume_pdf_withdraw', 40, 0 );
add_action( 'after_delete_post', 'sn_resume_pdf_withdraw', 40, 0 );
add_action( 'sn_schedule_reconcile', 'sn_resume_pdf_withdraw', 10, 0 ); // SN_SCHEDULE_RECONCILE_HOOK (inc/schedule-engine.php).
