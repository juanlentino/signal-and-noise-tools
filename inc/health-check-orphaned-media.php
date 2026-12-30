<?php
/**
 * Signal & Noise Tools -- Content Health check: orphaned media.
 *
 * Check 2: orphaned media -- image attachments not used as a featured image and not referenced in any post body or site chrome. AI verdict + force-delete.
 *
 * Loaded by the inc/health-checks.php orchestrator, which owns the shared
 * constants and sn_health_pack_check().
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ─────────────────────────────────────────────────────────────────────
 * CHECK 2: orphaned media
 * An attachment is orphaned if:
 *   - It's not the _thumbnail_id of any post (featured image)
 *   - Its basename does NOT appear in any post's post_content
 *   - Older than 7 days (skip recently uploaded that may not yet be linked)
 * ───────────────────────────────────────────────────────────────────── */
/**
 * A COUNT(*), or null when the database did not answer: a count always has a
 * number, so nothing at all is a failed read and never zero.
 *
 * @param string $sql A prepared COUNT(*) query.
 * @return int|null
 */
function sn_health_reference_count( $sql ) {
	global $wpdb;
	$count = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each caller prepares it.
	return null === $count || '' !== (string) ( $wpdb->last_error ?? '' ) ? null : (int) $count;
}

/**
 * Whether an image attachment is referenced anywhere we can detect (so it is NOT
 * an orphan).
 *
 * v6.48.2: broadened well beyond the original v4.x "original basename in a
 * PUBLISHED post body" search, which over-flagged real images as orphans:
 *   - Gutenberg references an image by its ID class `wp-image-<id>` and by its
 *     SIZED URL (`photo-1024x576.jpg`), never the original basename — so every
 *     block-inserted, non-full-size image read as an orphan.
 *   - The site logo + site icon are stored in theme_mods/options, never a post
 *     body — so they read as orphans too.
 *   - References in drafts / scheduled / private posts (and edited FSE templates,
 *     which are wp_template/wp_template_part posts) were excluded by `publish`-only.
 *
 * Signals — ANY one means "referenced": featured image; site logo / site icon;
 * the `wp-image-<id>` class in any non-trash post body; the original basename OR
 * any generated size's exact filename in any non-trash post body OR in post meta.
 *
 * Conservative by design: when unsure, count the attachment as USED. A missed
 * orphan is harmless; a FALSE orphan erodes trust and risks a wrong deletion.
 * A read the database did not answer is null, never false: only false says that
 * nothing refers to the image.
 *
 * @param int    $id       Attachment ID.
 * @param string $guid     Attachment guid (the full-size URL).
 * @param array  $featured Flipped set (id => true) of featured-image ids.
 * @param array  $chrome   Flipped set (id => true) of site logo / site icon ids.
 * @return bool|null True if referenced (not an orphan), null if it could not be checked.
 *
 * @since 6.48.2
 */
function sn_health_attachment_is_referenced( $id, $guid, $featured, $chrome ) {
	global $wpdb;
	$id = (int) $id;

	if ( isset( $featured[ $id ] ) || isset( $chrome[ $id ] ) ) {
		return true;
	}

	// Block-inserted images carry class="wp-image-<id>" regardless of the rendered
	// size — the single most reliable signal on a modern block/FSE site.
	$block_ref = sn_health_reference_count( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_content REGEXP %s LIMIT 1",
		'wp-image-' . $id . '([^0-9]|$)'
	) );
	if ( 0 !== $block_ref ) {
		return null === $block_ref ? null : true;
	}

	// Filenames to search: the guid's basename, the file core actually stores
	// (_wp_attached_file: photo-scaled.jpg for a large upload, which the guid
	// never names), the pre-scale original, and every generated size's exact
	// filename (photo-WxH.ext) from the attachment metadata. The classic editor
	// and direct-URL references use THESE, not the wp-image-<id> class. Needles
	// are only ever added: this list is a delete guard. The record is read fresh:
	// core keeps a failed read as "has none".
	$needles = array( wp_basename( (string) $guid ) );
	wp_cache_delete( $id, 'post_meta' );
	foreach ( array( 'get_attached_file', 'wp_get_original_image_path' ) as $read ) {
		$file = $read( $id );
		if ( '' !== (string) ( $wpdb->last_error ?? '' ) ) {
			wp_cache_delete( $id, 'post_meta' );
			return null;
		}
		if ( is_string( $file ) && '' !== $file ) {
			$needles[] = wp_basename( $file );
		}
	}
	$meta = wp_get_attachment_metadata( $id ); // kept by the reads above.
	if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) ) {
				$needles[] = (string) $size['file'];
			}
		}
	}
	$needles = array_values( array_unique( array_filter( $needles ) ) );

	foreach ( $needles as $needle ) {
		$like = '%' . $wpdb->esc_like( $needle ) . '%';
		// ...in any non-trash post body (posts, pages, edited FSE templates)...
		$in_body = sn_health_reference_count( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_content LIKE %s LIMIT 1",
			$like
		) );
		if ( 0 !== $in_body ) {
			return null === $in_body ? null : true;
		}
		// ...or in ANOTHER post's meta (OG-image, custom-field / ACF image
		// references). Excludes the attachment's OWN row: `_wp_attached_file`
		// and `_wp_attachment_metadata` on post_id = $id already contain this
		// exact basename, which would otherwise self-match every attachment.
		$in_meta = sn_health_reference_count( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id <> %d AND meta_value LIKE %s LIMIT 1",
			$id,
			$like
		) );
		if ( 0 !== $in_meta ) {
			return null === $in_meta ? null : true;
		}
	}

	return false;
}

/**
 * Where an attachment is served from: core's answer (_wp_attached_file under
 * the current uploads URL), or the guid when core has none. The guid is the
 * URL at upload time, so it goes stale on a domain or uploads-path change.
 *
 * @param int    $id   Attachment ID.
 * @param string $guid Attachment guid.
 * @return string
 */
function sn_health_attachment_url( $id, $guid ) {
	$url = wp_get_attachment_url( (int) $id );
	return is_string( $url ) && '' !== $url ? $url : (string) $guid;
}

/**
 * Build the featured-image + site-chrome reference sets the orphan signals need.
 *
 * v10.28.1: extracted from sn_health_check_orphaned_media() so the apply-time
 * TOCTOU re-check (sn_health_attachment_is_referenced_now) consults the SAME
 * sets the scan does — parity by construction, not by copy.
 *
 * @return array{0:array<int,true>,1:array<int,true>}|null [featured, chrome] flipped sets, null when one could not be read.
 *
 * @since 10.28.1
 */
function sn_health_reference_sets() {
	global $wpdb;
	$failed = static fn() => '' !== (string) ( $wpdb->last_error ?? '' ); // the next read clears it, so ask after each.

	$used_as_featured = $wpdb->get_col(
		"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id'"
	);
	if ( ! is_array( $used_as_featured ) || $failed() ) {
		return null;
	}
	$used_as_featured = array_flip( array_map( 'intval', $used_as_featured ) );

	// v6.48.2: site logo + site icon are referenced via theme_mods/options, never
	// a post body, so the body search alone false-flagged them as orphans.
	$site_chrome = array();
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( $failed() ) { return null; }
	if ( $logo_id > 0 ) { $site_chrome[ $logo_id ] = true; }
	$icon_id = (int) get_option( 'site_icon' );
	if ( $failed() ) { return null; }
	if ( $icon_id > 0 ) { $site_chrome[ $icon_id ] = true; }

	return array( $used_as_featured, $site_chrome );
}

/**
 * Live re-check: is this attachment referenced RIGHT NOW?
 *
 * Rebuilds the reference sets and runs the full scan-time signal battery for a
 * single attachment. Used by snt_ai_orphan_apply_impl() to close the TOCTOU gap
 * between the orphan scan that flagged the attachment and the destructive apply.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $guid          Attachment guid (the full-size URL).
 * @return bool|null True if referenced, null if it could not be checked. Only false is safe to delete.
 *
 * @since 10.28.1
 */
function sn_health_attachment_is_referenced_now( $attachment_id, $guid ) {
	$sets = sn_health_reference_sets();
	return null === $sets ? null : sn_health_attachment_is_referenced( (int) $attachment_id, (string) $guid, $sets[0], $sets[1] );
}

/**
 * The scan behind the check and sn-scan's orphan_media source.
 *
 * @return array{findings:array<int,array<string,mixed>>,unchecked:int|null,reason:string}
 *         unchecked: images the database did not answer for, null when nothing was scanned.
 */
function sn_health_orphaned_media_scan() {
	global $wpdb;

	$findings  = array();
	$unchecked = 0;
	$one_week_ago = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );

	// v4.1.1 (B-02): restrict to image MIME types. The AI orphan-suggest impl
	// rejects non-image attachments with a 422 (Suggest button always fails on
	// PDFs/videos/audio). Filtering at the SQL layer prevents the false-positive
	// Suggest UX entirely. Non-image orphans are an acceptable scope omission
	// today — the AI verdict heuristics are tuned for image filenames, not docs.
	$attachments = $wpdb->get_results( $wpdb->prepare(
		"SELECT ID, post_title, guid, post_date_gmt
		 FROM {$wpdb->posts}
		 WHERE post_type = 'attachment'
		   AND post_mime_type LIKE 'image/%%'
		   AND post_date_gmt < %s
		 ORDER BY post_date_gmt DESC
		 LIMIT 500",
		$one_week_ago
	), ARRAY_A );
	if ( ! is_array( $attachments ) || '' !== (string) ( $wpdb->last_error ?? '' ) ) {
		return array( 'findings' => array(), 'unchecked' => null, 'reason' => 'The attachment query failed, so nothing was scanned. The check retries on the next scan.' );
	}

	// Build the featured-image + site-chrome sets once (shared with the
	// apply-time re-check — see sn_health_reference_sets).
	$sets = sn_health_reference_sets();
	if ( null === $sets ) {
		return array( 'findings' => array(), 'unchecked' => null, 'reason' => 'The featured images, the logo and the site icon could not be read, so nothing was scanned. The check retries on the next scan.' );
	}
	list( $used_as_featured, $site_chrome ) = $sets;

	foreach ( $attachments as $att ) {
		$id       = (int) $att['ID'];
		$basename = wp_basename( (string) $att['guid'] );
		if ( '' === $basename ) { continue; }

		$used = sn_health_attachment_is_referenced( $id, (string) $att['guid'], $used_as_featured, $site_chrome );
		if ( false !== $used ) {
			$unchecked += null === $used ? 1 : 0;
			continue;
		}

		$findings[] = array(
			'subject_type'  => 'attachment',
			'subject_id'    => $id,
			'subject_url'   => sn_health_attachment_url( $id, $att['guid'] ),
			'subject_label' => (string) $att['post_title'] . ' (' . $basename . ')',
			'edit_url'      => admin_url( 'post.php?post=' . $id . '&action=edit' ),
			'note'          => 'Not referenced in any post body or meta, and not a featured image, logo, or site icon.',
		);
	}

	return array(
		'findings'  => $findings,
		'unchecked' => $unchecked,
		'reason'    => $unchecked < 1 ? '' : sprintf(
			/* translators: %d: images. */
			_n( '%d image could not be checked, because the database did not answer, so it is not listed. The check retries on the next scan.', '%d images could not be checked, because the database did not answer, so they are not listed. The check retries on the next scan.', $unchecked, 'signal-and-noise-tools' ),
			$unchecked
		),
	);
}

function sn_health_check_orphaned_media() {
	$scan = sn_health_orphaned_media_scan();
	return sn_health_pack_check( 'Orphaned media', $scan['findings'], 'Open each in Media → review whether it can be deleted.', $scan['reason'] );
}
