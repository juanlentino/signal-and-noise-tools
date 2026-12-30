<?php
/**
 * Signal & Noise Tools — the resume PDF generator (docs/RESUME-PDF.md, Phase 2).
 *
 * Renders the resume document through inc/resume-pdf/template.php with Dompdf
 * and writes it to a STABLE path, uploads/resume/JuanLentino_Resume_Music.pdf. The
 * generated timestamp, byte size, page count and SHA-256 land in one option;
 * the /resume Download link reads the stable URL plus ?v=<hash prefix>, so a
 * new PDF busts every cache layer without a new file name.
 *
 * Since the one résumé (2026-11-12) that music PDF is only the fallback for a
 * document without résumé settings: with them, Generate builds the résumé PDF
 * (inc/resume-pdf/operations.php) and removes the music file
 * (sn_resume_pdf_build_one()).
 *
 * Why Dompdf: pure PHP, runs on Cloudways PHP 8.4 with no binary, and writes
 * real selectable text (ATS-readable). It lives in lib/pdf/ with its vendor/
 * COMMITTED, because the self-updater ships the tag archive and the dev
 * vendor/ is gitignored. isRemoteEnabled stays off: the template needs no
 * network, and a PDF renderer that fetches URLs is an SSRF surface.
 *
 * @package SignalNoiseTools
 * @since 17.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_RESUME_PDF_OPTION = 'sn_resume_pdf';
const SN_RESUME_PDF_FILE   = 'JuanLentino_Resume_Music.pdf'; // was JuanLentino_Resume.pdf, the one résumé's name since 2026-11-12. Built only without résumé settings (sn_resume_pdf_is_one()).
// The music PDF's old name, removed from uploads on the next Generate so its address redirects to the one résumé's PDF (inc/resume-pdf/operations.php).
const SN_RESUME_PDF_RETIRED_FILE = 'JuanLentino_Resume.pdf';
const SN_RESUME_PDF_ISSUED = 'sn_resume_pdf_issued'; // every ?v= prefix ever linked, newest last.
// One Cloudflare purge call takes 30 URLs: the bare URL plus this many versions.
// ponytail: past 28 generations the oldest ?v= link is no longer purged; chunked purging already exists if that ever matters.
const SN_RESUME_PDF_ISSUED_MAX = 28;

require_once __DIR__ . '/text-check.php'; // the phone tripwire every render passes (sn_resume_pdf_render()).

/**
 * Where the generated file lives.
 *
 * @return array{dir:string,url:string}|null Null when uploads are unavailable.
 */
function sn_resume_pdf_location() {
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
		return null;
	}
	return array(
		'dir' => trailingslashit( $up['basedir'] ) . 'resume',
		'url' => trailingslashit( $up['baseurl'] ) . 'resume',
	);
}

/**
 * Render bytes for a document. Pure given its inputs, so the test suite runs it
 * against fixture data without WordPress.
 *
 * No PDF prints the phone (owner, 2026-11-02: "not in any version: human and
 * machine"). Every render is read back, and one with a phone pattern in it, or
 * the stored phone's digits (7+), is an error: no file, no stream. The stored
 * phone stays in the document only so this check can find it.
 *
 * @param array  $doc       Canonical resume document.
 * @param string $name      Header name.
 * @param string $cache_dir     Writable directory for Dompdf's font metrics cache.
 * @param bool   $unused_phone  Ignored (the phone is never printed); the slot keeps positional callers' meaning.
 * @param string $site_url      The lane's address for the contact line ('' leaves it out).
 * @param array|null $config    A variant's layout (sn_resume_pdf_html()); null is music.
 * @return array{bytes:string,pages:int}|WP_Error
 */
function sn_resume_pdf_render( $doc, $name, $cache_dir, $unused_phone = false, $site_url = '', $config = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- a kept positional slot.
	$lib = dirname( __DIR__, 2 ) . '/lib/pdf';
	if ( ! is_readable( $lib . '/vendor/autoload.php' ) ) {
		return new WP_Error( 'sn_resume_pdf_no_renderer', 'The PDF renderer (lib/pdf/vendor) is missing from this install.' );
	}
	require_once $lib . '/vendor/autoload.php';
	if ( ! is_dir( $cache_dir ) && ! wp_mkdir_p( $cache_dir ) ) {
		return new WP_Error( 'sn_resume_pdf_cache', 'Could not create the PDF font cache directory.' );
	}

	// Dompdf throws on what it cannot lay out: an error to report, not a fatal in the admin.
	try {
		$options = new \Dompdf\Options();
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'isPhpEnabled', false );
		$options->set( 'isFontSubsettingEnabled', true );
		$options->set( 'defaultFont', 'Lato' );
		$options->set( 'fontDir', $cache_dir );
		$options->set( 'fontCache', $cache_dir );
		$options->set( 'chroot', array( $lib, $cache_dir ) );

		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( sn_resume_pdf_html( $doc, $name, $lib . '/fonts', false, (string) $site_url, $config ), 'UTF-8' );
		$dompdf->setPaper( 'letter', 'portrait' );
		$dompdf->addInfo( 'Author', $name ); // the Title is the template's <title>: render() sets it from there, per lane.
		$dompdf->render();

		$out = array(
			'bytes' => (string) $dompdf->output(),
			'pages' => (int) $dompdf->getCanvas()->get_page_count(),
		);
	} catch ( \Throwable $e ) {
		error_log( '[signal-and-noise-tools] résumé PDF render failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: every caller (Generate, the Spanish CV, the operations PDF, the streamed copies) leaves a trace.
		return new WP_Error( 'sn_resume_pdf_render', 'The PDF renderer failed: ' . $e->getMessage() );
	}
	$check = sn_resume_pdf_check( $out['bytes'], $out['pages'], null, (string) ( $doc['pdf']['phone'] ?? '' ) );
	if ( in_array( 'a phone number', $check['flags'], true ) ) {
		return new WP_Error( 'sn_resume_pdf_phone', 'The PDF read back with a phone number, so it was not built. No résumé PDF may carry one: take the number out of the résumé text.' );
	}
	return $out;
}

/**
 * Generate the PDF from the stored document and publish it at the stable path.
 * A failure is recorded beside the last good facts (the PDF box shows it); a
 * success writes fresh facts, which clears it.
 *
 * @return array{sha256:string,bytes:int,pages:int,generated:string,url:string}|WP_Error
 */
function sn_resume_pdf_generate() {
	$out = sn_resume_pdf_build();
	if ( is_wp_error( $out ) ) {
		// The one résumé has no music PDF: a failure is the résumé PDF's (its
		// build records its own; this also catches one before it ran, such as
		// no uploads directory).
		sn_resume_pdf_record_error( sn_resume_pdf_is_one() ? SN_RESUME_OPS_PDF_OPTION : SN_RESUME_PDF_OPTION, $out );
	}
	return $out;
}

/**
 * Whether the stored document has the résumé settings (variants.operations),
 * so /resume is the one résumé and its PDF is the only one built. Without
 * them Generate falls back to the single music PDF.
 *
 * @return bool
 */
function sn_resume_pdf_is_one() {
	return null !== sn_resume_ops_config();
}

/**
 * Generate for the one résumé: no music PDF. Its file (and the old
 * JuanLentino_Resume.pdf) leave uploads, its facts go, the résumé PDF and the
 * Spanish CV are built (sn_resume_pdf_generated, which re-syncs /resume),
 * and every retired address is purged.
 *
 * @param array{dir:string,url:string} $loc Where the PDFs live.
 * @return array|WP_Error The résumé PDF's facts.
 */
function sn_resume_pdf_build_one( array $loc ) {
	$issued  = (array) get_option( SN_RESUME_PDF_ISSUED, array() );
	// Removed whether or not Cloudflare is set up: a static file shadows the redirect.
	$retired = array_merge( sn_resume_pdf_retire_file( $loc, SN_RESUME_PDF_RETIRED_FILE, $issued ), sn_resume_pdf_retire_file( $loc, SN_RESUME_PDF_FILE, $issued ) );
	delete_option( SN_RESUME_PDF_OPTION );
	do_action( 'sn_resume_pdf_generated' );
	$copies = function_exists( 'sn_cf_resume_format_urls' ) ? sn_cf_resume_format_urls( (object) array( 'post_type' => 'page', 'post_name' => 'resume' ) ) : array();
	sn_cf_purge_urls( array_merge( $retired, $copies ) );
	$meta = get_option( SN_RESUME_OPS_PDF_OPTION );
	if ( ! is_array( $meta ) || ! empty( $meta['error'] ) ) {
		return new WP_Error( 'sn_resume_pdf_one', is_array( $meta ) ? (string) $meta['error'] : 'The résumé PDF was not built.' );
	}
	return $meta;
}

/**
 * Record a failed build on a PDF's stored facts, keeping the last good ones
 * (the file still served). The next success overwrites the whole option.
 *
 * @param string   $option The PDF's option.
 * @param WP_Error $error  What failed.
 * @return void
 */
function sn_resume_pdf_record_error( $option, $error ) {
	$prev = get_option( $option );
	update_option( $option, array( 'error' => $error->get_error_message(), 'error_at' => gmdate( 'c' ) ) + ( is_array( $prev ) ? $prev : array() ), false );
}

/**
 * The work of sn_resume_pdf_generate().
 *
 * @return array{sha256:string,bytes:int,pages:int,generated:string,url:string}|WP_Error
 */
function sn_resume_pdf_build() {
	$doc = sn_resume_doc_get();
	if ( ! is_array( $doc ) ) {
		return new WP_Error( 'sn_resume_pdf_no_doc', 'No resume document to render.' );
	}
	$loc = sn_resume_pdf_location();
	if ( null === $loc ) {
		return new WP_Error( 'sn_resume_pdf_uploads', 'The uploads directory is unavailable.' );
	}
	if ( ! wp_mkdir_p( $loc['dir'] ) ) {
		return new WP_Error( 'sn_resume_pdf_mkdir', 'Could not create uploads/resume.' );
	}
	if ( sn_resume_pdf_is_one() ) {
		return sn_resume_pdf_build_one( $loc );
	}
	if ( null === sn_jsonresume_page( 'resume' ) ) {
		return new WP_Error( 'sn_resume_pdf_page', in_array( sn_resume_page_state( 'resume' ), array( 'hidden', 'none' ), true )
			? '/resume is not published, or has a password, and its PDF is a public file. Publish the page, then press Generate.'
			: 'Could not check whether /resume is public, so no file was written. Save the page, then press Generate.' );
	}

	$name   = (string) apply_filters( 'sn_resume_pdf_name', get_bloginfo( 'name' ) );
	// The music variant's layout ("What I've Built" only when switched on).
	$config = sn_resume_pdf_music_config( sn_resume_doc_get_raw() );
	$result = sn_resume_pdf_render( $doc, $name, $loc['dir'] . '/.font-cache', false, home_url( '/resume/' ), $config ); // the music lane's address.
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( 0 !== strpos( $result['bytes'], '%PDF-' ) ) {
		return new WP_Error( 'sn_resume_pdf_invalid', 'The renderer did not return a PDF.' );
	}

	// Atomic publish: a reader never sees a half-written file.
	$final = $loc['dir'] . '/' . SN_RESUME_PDF_FILE;
	$tmp   = $final . '.tmp';
	if ( false === file_put_contents( $tmp, $result['bytes'] ) || ! rename( $tmp, $final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- local atomic write inside uploads.
		return new WP_Error( 'sn_resume_pdf_write', 'Could not write the PDF file.' );
	}

	$meta = array(
		'sha256'    => hash( 'sha256', $result['bytes'] ),
		'bytes'     => strlen( $result['bytes'] ),
		'pages'     => $result['pages'],
		'generated' => gmdate( 'c' ),
		'url'       => $loc['url'] . '/' . SN_RESUME_PDF_FILE,
	);
	$meta['check'] = sn_resume_pdf_check( $result['bytes'], $result['pages'], null, (string) ( $doc['pdf']['phone'] ?? '' ) );
	$previous = get_option( SN_RESUME_PDF_OPTION );
	$issued   = sn_resume_pdf_issued( get_option( SN_RESUME_PDF_ISSUED ), $previous, $meta );
	update_option( SN_RESUME_PDF_ISSUED, $issued, false );
	update_option( SN_RESUME_PDF_OPTION, $meta, false );

	// The Download link carries ?v=<hash>: re-render /resume so it points at
	// this version. That is an ordinary page save, and the save does the page's
	// own purging: this plugin's per-URL Cloudflare purge (the /resume/
	// permalink and its listings). Nothing here repeats it.
	if ( function_exists( 'sn_resume_sync_page' ) ) {
		sn_resume_sync_page();
	}
	// What a page save cannot know about is the file. It used to be cleared by
	// the purge-everything ability, which also emptied Redis and every other
	// page to drop one PDF. Now the file's own addresses go through the per-URL
	// path, which does nothing when Cloudflare is not configured.
	$retired = sn_resume_pdf_retire_file( $loc, SN_RESUME_PDF_RETIRED_FILE, $issued ); // removed whether or not Cloudflare is set up: a static file shadows the redirect.
	// The agent copies name the new ?v= link, so their URLs go with the file's.
	$copies = function_exists( 'sn_cf_resume_format_urls' ) ? sn_cf_resume_format_urls( (object) array( 'post_type' => 'page', 'post_name' => 'resume' ) ) : array();
	sn_cf_purge_urls( array_merge( sn_resume_pdf_purge_urls( $meta, $issued ), $copies, $retired ) );
	// The Spanish CV (inc/resume-es.php) and the operations PDF (inc/resume-pdf/operations.php, priority 20) follow.
	do_action( 'sn_resume_pdf_generated' );
	return $meta;
}

/**
 * Remove a retired PDF from uploads: the music PDF's old name
 * (SN_RESUME_PDF_RETIRED_FILE), and for the one résumé the music PDF itself
 * (SN_RESUME_PDF_FILE). A static file is served before WordPress runs, so its
 * address reaches WordPress (and the old name's redirect to the one résumé's
 * PDF, sn_resume_pdf_retired_redirect()) only once the file is gone.
 *
 * @param array{dir:string,url:string} $loc    Where the PDFs live.
 * @param string                       $file   The file name in uploads/resume.
 * @param string[]                     $issued Every ?v= prefix ever linked.
 * @return string[] The bare URL and every ?v= URL to purge, or none when there was no file.
 */
function sn_resume_pdf_retire_file( array $loc, $file, array $issued ) {
	$old = $loc['dir'] . '/' . $file;
	if ( ! file_exists( $old ) || ! @unlink( $old ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- a missing file is the normal case.
		return array();
	}
	return sn_resume_pdf_purge_urls( array( 'url' => $loc['url'] . '/' . $file ), $issued );
}

/**
 * Every ?v= prefix issued so far, with this generation's added. PURE.
 *
 * ALL of them, not the last two: any old ?v= link (a bookmark, a shared link,
 * a stale copy of /resume) answers with whatever file is on disk when it is
 * next asked for, and the edge then keeps those bytes under that old address
 * for the file's year. So every address ever linked is purged on each
 * generation. The previous option seeds the list on the first run after this
 * shipped.
 *
 * @param mixed               $stored   The stored list, if any.
 * @param mixed               $previous The PDF option before this generation.
 * @param array<string,mixed> $meta     The option about to be written.
 * @return string[] Newest last, capped at SN_RESUME_PDF_ISSUED_MAX.
 */
function sn_resume_pdf_issued( $stored, $previous, array $meta ) {
	$list = is_array( $stored ) ? $stored : array();
	foreach ( array( $previous, $meta ) as $m ) {
		if ( is_array( $m ) && ! empty( $m['sha256'] ) ) {
			$list[] = substr( (string) $m['sha256'], 0, 8 );
		}
	}
	$list = array_values( array_unique( array_filter( $list, static fn( $v ) => is_string( $v ) && 1 === preg_match( '/^[0-9a-f]{8}$/', $v ) ) ) );
	return array_slice( $list, -SN_RESUME_PDF_ISSUED_MAX );
}

/**
 * The file's addresses at the edge after a generation: the bare URL (served
 * for a year by the web server, whatever its bytes) and every ?v= URL issued.
 * PURE.
 *
 * @param array<string,mixed> $meta   The option just written.
 * @param string[]            $issued sn_resume_pdf_issued().
 * @return string[]
 */
function sn_resume_pdf_purge_urls( array $meta, array $issued ) {
	if ( empty( $meta['url'] ) ) {
		return array();
	}
	$urls = array( (string) $meta['url'] );
	foreach ( $issued as $prefix ) {
		$urls[] = (string) $meta['url'] . '?v=' . $prefix;
	}
	return $urls;
}

/**
 * The Download link for /resume: the generated file with a cache-busting hash
 * once one exists, else the hand-set URL from the form.
 *
 * @param string $fallback hero.pdf_url.
 * @return string
 */
function sn_resume_pdf_link( $fallback ) {
	$meta = get_option( SN_RESUME_PDF_OPTION );
	if ( is_array( $meta ) && ! empty( $meta['url'] ) && ! empty( $meta['sha256'] ) ) {
		return $meta['url'] . '?v=' . substr( (string) $meta['sha256'], 0, 8 );
	}
	return (string) $fallback;
}

/**
 * Stream a rendered PDF to the requesting admin as an attachment, never
 * written to disk, so it has no URL anyone else can fetch. The dispatcher has
 * checked the nonce and manage_options. Exits on success; returns a WP_Error
 * for the caller's flash on failure.
 *
 * @param array|null $doc      Document to render.
 * @param string     $filename Attachment name (a fixed string, never input).
 * @param array|null $config   The layout.
 * @return WP_Error|void
 */
function sn_resume_pdf_stream( $doc, $filename, $config = null ) {
	$loc = sn_resume_pdf_location();
	if ( ! is_array( $doc ) || null === $loc ) {
		return new WP_Error( 'sn_resume_pdf_stream', 'No resume document or uploads directory.' );
	}
	$name   = (string) apply_filters( 'sn_resume_pdf_name', get_bloginfo( 'name' ) );
	$result = sn_resume_pdf_render( $doc, $name, $loc['dir'] . '/.font-cache', false, home_url( '/resume/' ), $config ); // music copies: its lane's address.
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Content-Length: ' . strlen( $result['bytes'] ) );
	header( 'X-Robots-Tag: noindex, nofollow' );
	echo $result['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF body, not HTML.
	exit;
}

/**
 * The DRAFT preview: the file Publish would generate. Streamed, never stored.
 * With résumé settings it is the one résumé's PDF (sn_resume_ops_pdf_layout());
 * without, the single résumé's.
 *
 * @return WP_Error|void
 */
function sn_resume_pdf_draft_stream() {
	$parts = sn_resume_pdf_draft_parts( sn_resume_draft_get() );
	return sn_resume_pdf_stream( $parts[0], 'JuanLentino_Resume_draft.pdf', $parts[1] );
}

/**
 * What the draft preview renders: [view, layout]. PURE but for the filters.
 *
 * @param array|null $draft The draft document.
 * @return array{0:mixed,1:array}
 */
function sn_resume_pdf_draft_parts( $draft ) {
	$ops = sn_resume_variant_config( $draft, 'operations' );
	if ( null !== $ops ) {
		$view                   = sn_resume_doc_view( $draft, 'operations' );
		$view['pdf']['website'] = '';
		return array( $view, sn_resume_ops_pdf_layout( $draft, $ops ) );
	}
	return array( sn_resume_doc_view( $draft, 'music' ), sn_resume_pdf_music_config( $draft ) );
}

/**
 * When the public PDF was generated, for people: the stored value is UTC
 * (gmdate 'c', unambiguous in the option), shown in the SITE timezone with the
 * site's own date and time formats (owner, 2026-09-22: the raw UTC stamp read
 * as a time that wasn't theirs). '' when unknown.
 *
 * @param array|false $meta The sn_resume_pdf option.
 * @return string
 */
function sn_resume_pdf_when( $meta ) {
	$ts = is_array( $meta ) ? strtotime( (string) ( $meta['generated'] ?? '' ) ) : false;
	if ( false === $ts ) {
		return '';
	}
	return (string) wp_date( get_option( 'date_format', 'F j, Y' ) . ' \\a\\t ' . get_option( 'time_format', 'g:i a' ), $ts );
}
