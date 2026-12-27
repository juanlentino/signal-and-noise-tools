<?php
/**
 * Signal & Noise Tools: the Spanish résumé, /cv/ and JuanLentino_CV.pdf.
 *
 * Not a second résumé system (owner, 2026-10-15: no new screen in the
 * settings). The Spanish text is stored in the option sn_resume_doc_es, written
 * by the signal-noise/resume-es-apply ability, in the same shape as the English
 * document (owner, 2026-11-12: a Spanish update is never a plugin update). The
 * bundled seed-content/resume-data-es.json only seeds a fresh install. With
 * operations settings (variants.operations) it renders as the one résumé, as
 * /resume does (inc/resume-page-lanes.php). The same page builder and the
 * same PDF template render it, with their headings switched to Spanish
 * (inc/resume-lang.php). Contact details (LinkedIn, email, website, and the
 * phone the PDF check refuses) always come from the live English document, so they
 * are never duplicated and never committed.
 *
 * When it renders: the /cv/ page (a Spanish page paired to /resume, seeded as
 * a draft by inc/bilingual-seed.php) is filled whenever the Spanish file, the
 * English contact details or the page engine's revision (SN_RESUME_ENGINE_REV,
 * the bump that re-renders /resume) change, on the next admin load; the PDF is
 * regenerated with it, and every time the English PDF is generated. The PDF
 * exists only while /cv/ is published without a password. The page's status is
 * never touched: the owner publishes /cv/.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/resume-lang.php';

const SN_RESUME_ES_SLUG     = 'cv';
const SN_RESUME_ES_PDF_FILE = 'JuanLentino_CV.pdf';
const SN_RESUME_ES_PDF_OPT  = 'sn_resume_pdf_es';
const SN_RESUME_ES_SYNC_OPT = 'sn_resume_es_synced';
const SN_RESUME_ES_DOC_OPT  = 'sn_resume_doc_es'; // the Spanish text, stored (owner, 2026-11-12: never a plugin update again).

/**
 * The Spanish source as JSON text: the stored option when one has been
 * written (signal-noise/resume-es-apply), else the bundled file, which only
 * seeds a fresh install.
 *
 * @return string
 */
function sn_resume_es_source_json() {
	$stored = get_option( SN_RESUME_ES_DOC_OPT );
	if ( is_string( $stored ) && is_array( json_decode( $stored, true ) ) && array() !== json_decode( $stored, true ) ) {
		return $stored; // a stored value that does not decode to a document falls back to the seed, so /cv never goes blank.
	}
	return (string) file_get_contents( __DIR__ . '/seed-content/resume-data-es.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- bundled file.
}

/**
 * The Spanish document: the file, plus the English contact details and the
 * Spanish PDF's URL. Normalized like the English one. Pure over its inputs.
 *
 * @param array       $es  The decoded Spanish file.
 * @param array|null  $en  The live English document.
 * @param string      $pdf The Spanish PDF URL, or ''.
 * @return array|null
 */
function sn_resume_es_merge( $es, $en, $pdf ) {
	if ( ! is_array( $es ) || ! function_exists( 'sn_resume_doc_normalize' ) ) {
		return null;
	}
	$en                       = is_array( $en ) ? $en : array();
	$es['hero']['linkedin']   = (string) ( $en['hero']['linkedin'] ?? '' );
	$es['hero']['pdf_url']    = (string) $pdf;
	foreach ( array( 'email', 'phone', 'website' ) as $k ) { // the phone only for the PDF check: it is never printed.
		$es['pdf'][ $k ] = $en['pdf'][ $k ] ?? '';
	}
	return sn_resume_doc_normalize( $es );
}

/**
 * The Spanish document as the site renders it now.
 *
 * @return array|null
 */
function sn_resume_es_doc() {
	$raw  = json_decode( sn_resume_es_source_json(), true );
	$meta = get_option( SN_RESUME_ES_PDF_OPT );
	$pdf  = is_array( $meta ) ? (string) ( $meta['url'] ?? '' ) : '';
	return sn_resume_es_merge( $raw, function_exists( 'sn_resume_doc_get' ) ? sn_resume_doc_get() : null, $pdf );
}

/**
 * Run $fn with the résumé rendering in Spanish, and always switch back.
 *
 * @param callable $fn What to render.
 * @return mixed
 */
function sn_resume_es_render( callable $fn ) {
	sn_resume_lang( 'es' );
	try {
		return $fn();
	} finally {
		sn_resume_lang( 'en' );
	}
}

/**
 * Fill /cv/ with the Spanish body. Only a page paired to /resume is written,
 * and only its content: its status stays the owner's.
 *
 * @return bool Whether /cv/ now holds the current body.
 */
function sn_resume_es_sync_page() {
	$page = get_page_by_path( SN_RESUME_ES_SLUG, OBJECT, 'page' );
	$doc  = sn_resume_es_doc();
	if ( ! $page || ! $doc || ! function_exists( 'sn_lang_en_counterpart' ) || ! sn_lang_en_counterpart( (int) $page->ID ) ) {
		return false;
	}
	$body = (string) sn_resume_es_render( static fn() => sn_resume_page_body( $doc, (string) ( $doc['hero']['pdf_url'] ?? '' ) ) ); // one résumé when it carries operations settings, else the single body.
	if ( '' === $body ) {
		return false;
	}
	if ( $body === (string) $page->post_content ) {
		return true;
	}
	if ( snt_sn_apply_schedule_overdue_error( $page ) ) {
		return false;
	}
	return ! is_wp_error( wp_update_post( wp_slash( array( 'ID' => (int) $page->ID, 'post_content' => $body ) ), true ) );
}

/**
 * Render JuanLentino_CV.pdf beside the English PDF, then refresh /cv/ so its
 * Download button carries the new ?v=. A failure is logged and recorded on the
 * Spanish PDF's facts (the PDF box shows it); a success writes fresh facts.
 *
 * @return bool
 */
function sn_resume_es_pdf_generate() {
	if ( null === sn_jsonresume_page( SN_RESUME_ES_SLUG ) ) {
		sn_resume_es_sync_page(); // its text stays current; its PDF waits for the page.
		return false;
	}
	$doc = sn_resume_es_doc();
	$loc = function_exists( 'sn_resume_pdf_location' ) ? sn_resume_pdf_location() : null;
	if ( ! $doc || null === $loc || ! wp_mkdir_p( $loc['dir'] ) ) {
		return sn_resume_es_pdf_failed( new WP_Error( 'sn_resume_pdf_uploads', 'No Spanish document, or uploads/resume is unavailable.' ) );
	}
	$name   = (string) apply_filters( 'sn_resume_pdf_name', get_bloginfo( 'name' ) );
	$cfg    = sn_resume_variant_config( $doc, 'operations' );
	$view   = $doc;
	if ( null !== $cfg ) { // the one résumé's layout, as the English PDF (inc/resume-pdf/operations.php).
		$view                   = sn_resume_doc_view( $doc, 'operations' );
		$view['pdf']['website'] = '';
		$cfg['built']           = function_exists( 'sn_resume_built_for' ) ? sn_resume_built_for( $doc, 'operations' ) : array();
		$cfg['earlier_compact'] = true; // two pages, as the English PDF (inc/resume-pdf/operations.php).
		$cfg['title']           = $name . ' · Currículum';
		$cfg['credits']         = sn_resume_es_render( static fn() => function_exists( 'sn_resume_credits_url' ) ? sn_resume_credits_url() : '' );
	}
	$site   = null !== $cfg ? home_url( '/cv/' ) : home_url( '/' );
	$result = sn_resume_es_render( static fn() => sn_resume_pdf_render( $view, $name, $loc['dir'] . '/.font-cache', false, $site, $cfg ) );
	if ( is_wp_error( $result ) ) {
		return sn_resume_es_pdf_failed( $result );
	}
	if ( 0 !== strpos( (string) $result['bytes'], '%PDF-' ) ) {
		return sn_resume_es_pdf_failed( new WP_Error( 'sn_resume_pdf_invalid', 'The renderer did not return a PDF.' ) );
	}
	$final = $loc['dir'] . '/' . SN_RESUME_ES_PDF_FILE;
	if ( false === file_put_contents( $final . '.tmp', $result['bytes'] ) || ! rename( $final . '.tmp', $final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- atomic write inside uploads.
		return sn_resume_es_pdf_failed( new WP_Error( 'sn_resume_pdf_write', 'Could not write the PDF file.' ) );
	}
	$hash = hash( 'sha256', $result['bytes'] );
	$url  = $loc['url'] . '/' . SN_RESUME_ES_PDF_FILE;
	update_option( SN_RESUME_ES_PDF_OPT, array( 'sha256' => $hash, 'url' => $url . '?v=' . substr( $hash, 0, 8 ), 'generated' => gmdate( 'c' ) ), false );
	if ( function_exists( 'sn_cf_purge_prefix' ) ) {
		sn_cf_purge_prefix( $url ); // with every ?v= it had.
	}
	sn_resume_es_sync_page();
	return true;
}
add_action( 'sn_resume_pdf_generated', 'sn_resume_es_pdf_generate' );

/**
 * The Spanish PDF is a file in a public folder, so it exists only while /cv/ is
 * published without a password. Asked after every save and deletion, and on the
 * five-minute tick.
 */
function sn_resume_es_pdf_check() {
	$loc  = function_exists( 'sn_resume_pdf_location' ) ? sn_resume_pdf_location() : null;
	$file = null === $loc ? '' : $loc['dir'] . '/' . SN_RESUME_ES_PDF_FILE;
	if ( '' === $file || ! file_exists( $file ) || null !== sn_jsonresume_page( SN_RESUME_ES_SLUG ) ) {
		return;
	}
	wp_delete_file( $file );
	if ( file_exists( $file ) ) { // still there: the PDF box says so, and the next check tries again.
		sn_resume_pdf_record_error( SN_RESUME_ES_PDF_OPT, new WP_Error( 'sn_resume_pdf_delete', 'The PDF file could not be removed.' ) );
		return;
	}
	delete_option( SN_RESUME_ES_PDF_OPT );
	delete_option( SN_RESUME_ES_SYNC_OPT ); // so the first admin load after /cv/ is public again builds it.
	if ( function_exists( 'sn_cf_purge_prefix' ) ) {
		sn_cf_purge_prefix( $loc['url'] . '/' . SN_RESUME_ES_PDF_FILE );
	}
}
add_action( 'wp_after_insert_post', 'sn_resume_es_pdf_check', 40, 0 );
add_action( 'after_delete_post', 'sn_resume_es_pdf_check', 40, 0 );
add_action( 'sn_schedule_reconcile', 'sn_resume_es_pdf_check', 10, 0 ); // SN_SCHEDULE_RECONCILE_HOOK (inc/schedule-engine.php).

/**
 * Log and record a failed Spanish PDF, so it is never a silent false.
 *
 * @param WP_Error $error What failed.
 * @return false
 */
function sn_resume_es_pdf_failed( $error ) {
	error_log( '[signal-and-noise-tools] Spanish CV PDF not built: ' . $error->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: a failed build must be visible in the host error log.
	if ( function_exists( 'sn_resume_pdf_record_error' ) ) {
		sn_resume_pdf_record_error( SN_RESUME_ES_PDF_OPT, $error );
	}
	return false;
}

/**
 * What /cv/ was last rendered from: the Spanish file, the English contact
 * details it takes, and the page engine's revision, so the bump that
 * re-renders /resume re-renders /cv/ once too.
 *
 * @param array $en  The live English document.
 * @param int   $rev The page engine's revision (SN_RESUME_ENGINE_REV).
 * @return string
 */
function sn_resume_es_sync_state( $en, $rev ) {
	$contact = array( $en['hero']['linkedin'] ?? '' );
	foreach ( array( 'email', 'phone', 'website' ) as $k ) {
		$contact[] = $en['pdf'][ $k ] ?? ''; // Only what sn_resume_es_merge() takes.
	}
	return md5( sn_resume_es_source_json() . wp_json_encode( $contact ) . '|rev:' . (int) $rev );
}

/**
 * On an admin load: when the Spanish file, the English contact details or the
 * page engine's revision have changed since the last render, render /cv/ and
 * its PDF again. Waits until the /cv/ page exists.
 */
function sn_resume_es_maybe_sync() {
	if ( ! current_user_can( 'publish_pages' ) || ! get_page_by_path( SN_RESUME_ES_SLUG, OBJECT, 'page' ) ) {
		return;
	}
	$state = sn_resume_es_sync_state( function_exists( 'sn_resume_doc_get' ) ? sn_resume_doc_get() : array(), SN_RESUME_ENGINE_REV )
		. ( null === sn_jsonresume_page( SN_RESUME_ES_SLUG ) ? ':unpublished' : '' ); // so publishing /cv/ builds its PDF.
	if ( get_option( SN_RESUME_ES_SYNC_OPT ) === $state || get_transient( 'sn_resume_es_backoff' ) ) {
		return;
	}
	// Recorded only on success, so a failed render is retried; a failure backs
	// off ten minutes so heartbeat and admin-ajax do not re-run Dompdf.
	if ( sn_resume_es_pdf_generate() || sn_resume_es_sync_page() ) {
		update_option( SN_RESUME_ES_SYNC_OPT, $state, false );
	} else {
		set_transient( 'sn_resume_es_backoff', 1, 10 * MINUTE_IN_SECONDS );
	}
}
add_action( 'admin_init', 'sn_resume_es_maybe_sync', 20 );
