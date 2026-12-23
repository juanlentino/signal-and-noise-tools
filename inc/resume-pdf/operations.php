<?php
/**
 * Signal & Noise Tools: the operations résumé PDF (inc/resume-variants.php).
 *
 * Built by the same Generate press as the music PDF (it follows the
 * sn_resume_pdf_generated action, as the Spanish CV does). Since the one résumé
 * (owner, 2026-11-12) it is /resume's only PDF: the page's Download links
 * it, and the format list and llms.txt name it; it stays out of sitemaps, and
 * the noindex header keeps it out of search. It is not a file in
 * uploads: a static file's headers are the web server's, and the owner was
 * unsure a Cloudflare rule was available for one (2026-11-01). The bytes are kept in an
 * option and served by WordPress at /resume/<file name> with X-Robots-Tag:
 * noindex, nofollow; every generation reads that header back.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_RESUME_OPS_PDF_OPTION = 'sn_resume_pdf_operations';
const SN_RESUME_OPS_PDF_BYTES  = 'sn_resume_pdf_operations_bytes'; // base64: a binary string in a utf8mb4 column could be mangled.

/**
 * The operations PDF's stable address: /resume/<file name>.
 *
 * @param string $file
 * @return string
 */
function sn_resume_ops_pdf_url( $file ) {
	return home_url( '/resume/' . $file );
}

/**
 * The operations PDF's link: its address plus ?v=<first 8 of the SHA-256>, as
 * the music Download has (sn_resume_pdf_link()), so a new file busts every
 * cache layer. '' while it is not live: never a link to a 404.
 *
 * @param string|null $file The configured file name; null reads the stored résumé's.
 * @return string
 */
function sn_resume_ops_pdf_link( $file = null ) {
	$meta = get_option( SN_RESUME_OPS_PDF_OPTION );
	// The name the route serves now (sn_resume_ops_pdf_maybe_serve()), not the stored URL: a rename's build may have failed.
	$file = $file ?? ( sn_resume_ops_config()['pdf_file'] ?? '' );
	return '' !== (string) $file && sn_resume_ops_pdf_live() && ! empty( $meta['sha256'] ) ? sn_resume_ops_pdf_url( $file ) . '?v=' . substr( (string) $meta['sha256'], 0, 8 ) : '';
}

/**
 * Whether the operations PDF is there to link: generated, stored as a PDF,
 * and not withdrawn. Only a phone number in it withdraws it; a file with
 * another flag stays published, the flag shown in the PDF box. The page's
 * Download, the format list and llms.txt all ask.
 *
 * @return bool
 */
function sn_resume_ops_pdf_live() {
	$meta = get_option( SN_RESUME_OPS_PDF_OPTION );
	return is_array( $meta ) && ! empty( $meta['url'] ) && '' !== sn_resume_ops_pdf_bytes();
}

/**
 * Whether the last Generate failed to build the operations PDF. A success
 * writes facts without `error`, and removed settings delete them.
 *
 * @return bool
 */
function sn_resume_ops_pdf_failed() {
	$meta = get_option( SN_RESUME_OPS_PDF_OPTION );
	return is_array( $meta ) && ! empty( $meta['error'] );
}

/**
 * The stored operations PDF, or '' when there is none or it is not a PDF.
 *
 * @return string
 */
function sn_resume_ops_pdf_bytes() {
	static $src = null, $out = ''; // decoded once per stored value, not on every call.
	$b64 = (string) get_option( SN_RESUME_OPS_PDF_BYTES, '' );
	if ( $b64 !== $src ) {
		$bytes = base64_decode( $b64, true );
		$src   = $b64;
		$out   = false !== $bytes && 0 === strpos( $bytes, '%PDF-' ) ? $bytes : '';
	}
	return $out;
}

/**
 * Whether a URL answers with X-Robots-Tag noindex. Null when it could not be read.
 *
 * @param string $url
 * @return bool|null
 */
function sn_resume_pdf_noindex( $url ) {
	if ( ! function_exists( 'wp_remote_head' ) ) {
		return null;
	}
	$res = wp_remote_head( add_query_arg( 'check', (string) time(), $url ), array( 'timeout' => 8, 'redirection' => 0 ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	return false !== stripos( (string) wp_remote_retrieve_header( $res, 'x-robots-tag' ), 'noindex' );
}

/**
 * The résumé PDF's layout over its settings: What I've Built, earlier career
 * one line per role (two pages, owner 2026-11-12), the Info Title and the
 * verified-credits line. Generate and the draft preview both use it, so the
 * preview is the file Publish would build.
 *
 * @param array|null $raw    Stored document or draft.
 * @param array      $config sn_resume_variant_config( $raw, 'operations' ).
 * @return array
 */
function sn_resume_ops_pdf_layout( $raw, array $config ) {
	$config['built']           = sn_resume_built_for( $raw, 'operations' );
	$config['earlier_compact'] = true;
	$config['title']           = (string) apply_filters( 'sn_resume_pdf_name', get_bloginfo( 'name' ) ) . ' · Résumé'; // the Info Title (the template's <title>).
	$config['credits']         = function_exists( 'sn_resume_credits_url' ) ? sn_resume_credits_url() : ''; // "Verified credits: …/music".
	return $config;
}

/**
 * Render, check and publish the operations PDF. Null when the operations
 * résumé has no settings yet. A failure is recorded beside the last good
 * facts, so the PDF box says so instead of showing an old success.
 *
 * @return array|WP_Error|null The stored facts.
 */
function sn_resume_ops_pdf_generate() {
	$out = sn_resume_ops_pdf_build();
	if ( is_wp_error( $out ) ) {
		sn_resume_pdf_record_error( SN_RESUME_OPS_PDF_OPTION, $out );
	}
	// Generate syncs /resume before this file is built; sync again so the
	// page's Download follows the file (an identical body is not rewritten).
	if ( function_exists( 'sn_resume_sync_page' ) ) {
		sn_resume_sync_page();
	}
	return $out;
}

/**
 * The work of sn_resume_ops_pdf_generate().
 *
 * @return array|WP_Error|null
 */
function sn_resume_ops_pdf_build() {
	$raw    = function_exists( 'sn_resume_doc_get_raw' ) ? sn_resume_doc_get_raw() : null;
	$config = sn_resume_variant_config( $raw, 'operations' );
	$loc    = sn_resume_pdf_location(); // for Dompdf's font cache only; the PDF itself is not written there.
	if ( null === $config ) {
		$prev = get_option( SN_RESUME_OPS_PDF_OPTION );
		delete_option( SN_RESUME_OPS_PDF_BYTES ); // settings removed: no file, and no facts naming one.
		delete_option( SN_RESUME_OPS_PDF_OPTION );
		if ( ! empty( $prev['url'] ) && function_exists( 'sn_cf_purge_urls' ) ) {
			sn_cf_purge_urls( array( (string) $prev['url'] ) ); // and the edge stops serving the last one.
		}
		return null;
	}
	$view = sn_resume_doc_view( $raw, 'operations' );
	if ( empty( $view['experience'] ) && empty( $view['publications'] ) ) {
		return new WP_Error( 'sn_resume_pdf_empty', 'The operations résumé has no experience and no publications to show.' );
	}
	if ( null === $loc || ! wp_mkdir_p( $loc['dir'] ) ) {
		return new WP_Error( 'sn_resume_pdf_uploads', 'The uploads directory is unavailable.' );
	}
	$config          = sn_resume_ops_pdf_layout( $raw, $config );
	$view['pdf']['website'] = ''; // the résumé's own address, whatever the stored Website says.
	$name            = (string) apply_filters( 'sn_resume_pdf_name', get_bloginfo( 'name' ) );
	$result          = sn_resume_pdf_render( $view, $name, $loc['dir'] . '/.font-cache', false, home_url( '/resume/' ), $config ); // the one résumé's address (2026-11-12).
	$url             = sn_resume_ops_pdf_url( $config['pdf_file'] );
	// A phone in it is never served (the render refuses it): the last file goes too.
	if ( is_wp_error( $result ) && 'sn_resume_pdf_phone' === $result->get_error_code() ) {
		$linked = sn_resume_ops_pdf_link(); // the ?v= address the page links now, if any.
		delete_option( SN_RESUME_OPS_PDF_BYTES );
		delete_option( SN_RESUME_OPS_PDF_OPTION ); // nothing is served, so nothing may link it (sn_resume_ops_pdf_live()).
		if ( function_exists( 'sn_cf_purge_urls' ) ) {
			sn_cf_purge_urls( array_values( array_filter( array( $url, $linked ) ) ) ); // and the edge stops serving the last one.
		}
		return new WP_Error( 'sn_resume_pdf_phone', 'The operations PDF read back with a phone number; it was not published.' );
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( 0 !== strpos( (string) $result['bytes'], '%PDF-' ) ) {
		return new WP_Error( 'sn_resume_pdf_invalid', 'The renderer did not return a PDF.' );
	}
	$check = sn_resume_pdf_check( $result['bytes'], $result['pages'], 2, (string) ( $raw['pdf']['phone'] ?? '' ) );
	update_option( SN_RESUME_OPS_PDF_BYTES, base64_encode( $result['bytes'] ), false );
	// Read back: update_option() is false for an unchanged value too, and a large one can fail to store.
	if ( sn_resume_ops_pdf_bytes() !== $result['bytes'] ) {
		return new WP_Error( 'sn_resume_pdf_write', 'The operations PDF could not be stored.' );
	}
	if ( function_exists( 'sn_cf_purge_urls' ) ) {
		sn_cf_purge_urls( array( $url ) );
	}
	$noindex = sn_resume_pdf_noindex( $url );
	if ( true !== $noindex ) {
		$check['flags'][] = null === $noindex ? 'the noindex header could not be read' : 'no X-Robots-Tag: noindex header';
	}
	$meta = array(
		'sha256'    => hash( 'sha256', $result['bytes'] ),
		'bytes'     => strlen( $result['bytes'] ),
		'pages'     => $result['pages'],
		'generated' => gmdate( 'c' ),
		'url'       => $url,
		'check'     => $check,
	);
	update_option( SN_RESUME_OPS_PDF_OPTION, $meta, false );
	return $meta;
}
add_action( 'sn_resume_pdf_generated', 'sn_resume_ops_pdf_generate', 20 );

/**
 * Serve the operations PDF at /resume/<file name>, noindex. Anything else
 * passes through untouched.
 */
function sn_resume_ops_pdf_maybe_serve() {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to one fixed path, never echoed.
	if ( 0 !== strpos( $path, '/resume/' ) || '.pdf' !== substr( $path, -4 ) ) {
		return; // every other request: no document read on the hot path.
	}
	$config = sn_resume_ops_config();
	if ( null === $config || '/resume/' . $config['pdf_file'] !== $path ) {
		return;
	}
	$bytes = null !== sn_jsonresume_page( 'resume' ) ? sn_resume_ops_pdf_bytes() : '';
	if ( '' === $bytes ) {
		return; // not generated yet, or /resume is not public: the ordinary 404.
	}
	status_header( 200 );
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: inline; filename="' . $config['pdf_file'] . '"' );
	header( 'Content-Length: ' . strlen( $bytes ) );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: public, max-age=300' ); // Generate purges this URL.
	echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF bytes.
	exit;
}
add_action( 'template_redirect', 'sn_resume_ops_pdf_maybe_serve', 0 );

/** Names the one résumé's PDF had before, served at /resume/<name> (2026-11-01 to 2026-11-12). */
const SN_RESUME_OPS_PDF_RETIRED = array( 'JuanLentino_Resume_Operations.pdf' );

/**
 * Where an old résumé PDF address goes now: the one résumé's PDF, with its
 * ?v=, or '' when the path is not an old address, is the current one, or no
 * PDF is live to send it to. The old addresses: any retired /resume/<name>,
 * and the music PDF's old uploads file (SN_RESUME_PDF_RETIRED_FILE), which
 * reaches WordPress once Generate has removed it.
 *
 * @param string $path Request path, without the query string.
 * @return string
 */
function sn_resume_pdf_retired_target( $path ) {
	$cfg = sn_resume_ops_config();
	if ( null === $cfg || '/resume/' . $cfg['pdf_file'] === $path ) {
		return '';
	}
	$old = array_map( static fn( $f ) => '/resume/' . $f, SN_RESUME_OPS_PDF_RETIRED );
	$loc = defined( 'SN_RESUME_PDF_RETIRED_FILE' ) && function_exists( 'sn_resume_pdf_location' ) ? sn_resume_pdf_location() : null;
	if ( null !== $loc ) {
		$old[] = (string) wp_parse_url( $loc['url'] . '/' . SN_RESUME_PDF_RETIRED_FILE, PHP_URL_PATH );
	}
	return in_array( $path, $old, true ) ? sn_resume_ops_pdf_link( $cfg['pdf_file'] ) : '';
}

/**
 * Send an old résumé PDF address to the current one (301). Anything else
 * passes through untouched.
 */
function sn_resume_pdf_retired_redirect() {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to fixed paths, never echoed.
	if ( '.pdf' !== substr( $path, -4 ) ) {
		return; // every other request: no document read on the hot path.
	}
	$to = sn_resume_pdf_retired_target( $path );
	if ( '' !== $to && wp_safe_redirect( $to, 301, 'Signal & Noise Tools' ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'sn_resume_pdf_retired_redirect', 0 );

require_once __DIR__ . '/operations-box.php'; // what the PDF box says about it.
