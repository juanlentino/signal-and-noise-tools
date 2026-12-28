<?php
/**
 * Signal & Noise: admin POST handlers for the editable content surfaces: Now, Uses, Resume, and their row/text helpers.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: now_save, uses_save, resume_pdf_generate (the resume editor saves drafts: admin-post-actions/resume-draft.php)
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatch a targeted CF edge purge for a content route.
 *
 * The live HTML of /now + /uses is edge-cached (Cache Everything), so without a
 * purge logged-out visitors keep the stale page until TTL while the owner,
 * riding the logged-in cache bypass, sees fresh content. Purge both slash
 * variants: /now and /now/ both answer, so either form may sit in the edge
 * cache. Fire-and-forget via sn_cf_purge_urls, which no-ops when Cloudflare is
 * unconfigured. The function_exists guard covers isolated test bootstraps that
 * load this module without inc/cloudflare-purge.php.
 *
 * @param string $path Route path, e.g. '/now' or '/about/uses'.
 * @return bool Whether a purge request was dispatched.
 */
function sn_content_route_purge( $path ) {
	if ( ! function_exists( 'sn_cf_purge_urls' ) ) {
		return false;
	}
	$path = '/' . trim( (string) $path, '/' );
	return (bool) sn_cf_purge_urls( array( home_url( $path ), home_url( $path . '/' ) ) );
}

/**
 * One structured field → one clean text token. Unslash-then-sanitize
 * (update_option does NOT unslash, so a slashed apostrophe would be stored),
 * then collapse any embedded line break: in the `## Label` document every value
 * is one LINE, and a leaked newline would split an item or forge a header.
 * sanitize_text_field collapses breaks in real WP already; the explicit \R pass
 * keeps the guarantee independent of that implementation detail.
 *
 * @param mixed $value Posted (slashed) scalar.
 * @return string
 */
function sn_content_row_field( $value ) {
	$clean = sanitize_text_field( (string) wp_unslash( is_scalar( $value ) ? $value : '' ) );
	return trim( (string) preg_replace( '/\R+/u', ' ', $clean ) );
}

/**
 * Serialize the Now form's posted group rows back into the canonical
 * `## Label` / `- item` document. The stored format is an internal detail
 * nobody types.
 *
 * Discipline mirrors the parser's:
 *   - fully blank rows are pruned (never refused);
 *   - items under a BLANK label refuse the whole save (null): in text form
 *     they would silently merge into the previous section or vanish;
 *   - a label with NO items refuses too: emitted bare beside a valid group the
 *     document still parses, but the parser drops the bare header, so the
 *     section the owner just typed would vanish behind a "saved";
 *   - every item gets the `- ` prefix, which shields `#`-leading items from
 *     the header regex on the next parse.
 *
 * @param array $groups Posted now[groups] rows (slashed, untrusted).
 * @return string|null Serialized document ('' when every row is blank), or
 *                     null when the rows cannot survive the text format.
 */
function sn_now_rows_to_text( $groups ) {
	$out = array();
	foreach ( (array) $groups as $group ) {
		$group = is_array( $group ) ? $group : array();
		$label = sn_content_row_field( $group['label'] ?? '' );
		$items = array();
		foreach ( (array) ( $group['items'] ?? array() ) as $item ) {
			$item = sn_content_row_field( $item );
			if ( '' !== $item ) {
				$items[] = '- ' . $item;
			}
		}
		if ( '' === $label ) {
			if ( ! empty( $items ) ) {
				return null; // Orphan items: refuse rather than mis-file them.
			}
			continue; // Fully blank row: pruned.
		}
		if ( empty( $items ) ) {
			return null; // Label with no items: the parser would drop it silently.
		}
		$out[] = '## ' . $label;
		foreach ( $items as $line ) {
			$out[] = $line;
		}
		$out[] = '';
	}
	return trim( implode( "\n", $out ) );
}

/**
 * Serialize the Uses form's posted group rows (name/note pairs) back into the
 * canonical `## Label` / `- name | note` document.
 *
 * Same discipline as sn_now_rows_to_text, plus the pipe rule: `|` is the
 * FORMAT's name/note separator, so it is removed from names (a piped name
 * cannot round-trip: the parser would split at it) and preserved in notes
 * (the parser splits on the FIRST pipe only). A note with no name is refused
 * (null): the parser drops name-less lines, so a silent save would lose it.
 *
 * @param array $groups Posted uses[groups] rows (slashed, untrusted).
 * @return string|null Serialized document ('' when every row is blank), or
 *                     null when the rows cannot survive the text format.
 */
function sn_uses_rows_to_text( $groups ) {
	$out = array();
	foreach ( (array) $groups as $group ) {
		$group = is_array( $group ) ? $group : array();
		$label = sn_content_row_field( $group['label'] ?? '' );
		$items = array();
		foreach ( (array) ( $group['items'] ?? array() ) as $item ) {
			$item = is_array( $item ) ? $item : array();
			$name = trim( str_replace( '|', '', sn_content_row_field( $item['name'] ?? '' ) ) );
			$note = sn_content_row_field( $item['note'] ?? '' );
			if ( '' === $name && '' === $note ) {
				continue; // Blank pair: pruned.
			}
			if ( '' === $name ) {
				return null; // Note without a name cannot survive the format.
			}
			$items[] = '- ' . $name . ( '' !== $note ? ' | ' . $note : '' );
		}
		if ( '' === $label ) {
			if ( ! empty( $items ) ) {
				return null; // Orphan pairs: refuse rather than mis-file them.
			}
			continue; // Fully blank row: pruned.
		}
		if ( empty( $items ) ) {
			return null; // Label with no rows: the parser would drop it silently.
		}
		$out[] = '## ' . $label;
		foreach ( $items as $line ) {
			$out[] = $line;
		}
		$out[] = '';
	}
	return trim( implode( "\n", $out ) );
}

/**
 * Normalize a group's `items` from either shape into the array the row
 * serializers expect.
 *
 * The Now / Uses editors render ONE TEXTAREA per section, items separated by
 * newlines, which matches the stored artifact: a text document whose items are
 * lines. An array of items is accepted too, so sn_now_rows_to_text() and
 * sn_uses_rows_to_text() keep their array contract and a stale form (a tab left
 * open, a cached page) still saves instead of silently posting nothing.
 *
 * Blank lines are dropped rather than becoming empty items, so a stray newline
 * never reaches the serializers.
 *
 * @since 10.48.0
 * @param mixed $items Either an array of item strings or a newline-separated string.
 * @return array<int,string>
 */
function sn_content_items_normalize( $items ) {
	if ( is_array( $items ) ) {
		return array_values( $items );
	}
	if ( ! is_string( $items ) || '' === trim( $items ) ) {
		return array();
	}
	$lines = preg_split( '/\R/u', $items );
	$out   = array();
	foreach ( (array) $lines as $line ) {
		$line = trim( (string) $line );
		// A pasted markdown bullet is the obvious thing to type here; accept it
		// rather than emitting "- - thing" on the round trip.
		$line = (string) preg_replace( '/^[-*]\s+/', '', $line );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return $out;
}

/**
 * Save (or clear) the /now page content (Content → Now Page).
 *
 * The structured form (inc/admin-forms/now-page.php) posts now[groups] rows,
 * which serialize into the stored text document. Rows that are all blank, or no
 * rows, clear the stored document and leave the /now Page as it is.
 * sn_content_row_field() keeps the document plain text (the theme escapes every
 * item at the render sink anyway). Every mutation that changes the live page
 * (save or clear) purges the route from the edge; a refused input does not.
 */
function sn_handle_now_save( $post ) {
	$groups = array();
	foreach ( (array) ( $post['now']['groups'] ?? array() ) as $k => $g ) {
		$g            = is_array( $g ) ? $g : array();
		$g['items']   = sn_content_items_normalize( $g['items'] ?? array() );
		$groups[ $k ] = $g;
	}
	$raw = sn_now_rows_to_text( $groups );
	if ( null === $raw ) {
		// The refusal names the card problem, in the terms of the card editor.
		return 'now_incomplete';
	}

	if ( '' === trim( $raw ) ) {
		if ( sn_now_page_save( '' ) ) {
			sn_content_route_purge( '/now' );
		}
		return 'now_cleared';
	}
	if ( empty( sn_now_parse_sections( $raw ) ) ) {
		// Refuse saves that would parse to nothing: the page would keep its
		// content anyway, but a silent "saved" here would lie about what /now
		// is rendering.
		return 'now_unparseable';
	}
	if ( sn_page_schedule_overdue( SN_NOW_SLUG ) ) {
		return 'page_schedule_overdue';
	}
	if ( sn_now_page_save( $raw ) ) {
		sn_content_route_purge( '/now' );
		return 'now_saved';
	}
	// Unchanged DOCUMENT, but the page-sync ENGINE may have changed since the last
	// save, so still re-render. Idempotent and owner-triggered.
	sn_now_sync_page();
	sn_content_route_purge( '/now' );
	return 'now_resynced';
}

/**
 * The /uses counterpart of sn_content_items_normalize(): each line is
 * `name | note`, the exact shape the stored document uses.
 *
 * A note with no name is preserved as a note with no name rather than being
 * dropped here: sn_uses_rows_to_text() refuses that case deliberately, and
 * discarding it at the boundary would turn an explicit refusal into invisible
 * data loss.
 *
 * @since 10.48.0
 * @param mixed $items Either an array of {name,note} arrays or a newline string.
 * @return array<int,array{name:string,note:string}>
 */
function sn_content_pairs_normalize( $items ) {
	if ( is_array( $items ) ) {
		return array_values( $items );
	}
	$out = array();
	foreach ( sn_content_items_normalize( $items ) as $line ) {
		$parts = explode( '|', $line, 2 );
		$out[]  = array(
			'name' => trim( $parts[0] ),
			'note' => isset( $parts[1] ) ? trim( $parts[1] ) : '',
		);
	}
	return $out;
}

/**
 * Save (or clear) the /uses page content (Content → Uses Page).
 *
 * Mirrors sn_handle_now_save: the form (inc/admin-forms/uses-page.php) posts
 * uses[groups] pair rows, blank or absent rows clear the stored document,
 * content with no group is refused rather than silently saved, and a live-page
 * mutation purges /about/uses from the edge.
 */
function sn_handle_uses_save( $post ) {
	$groups = array();
	foreach ( (array) ( $post['uses']['groups'] ?? array() ) as $k => $g ) {
		$g            = is_array( $g ) ? $g : array();
		$g['items']   = sn_content_pairs_normalize( $g['items'] ?? array() );
		$groups[ $k ] = $g;
	}
	$raw = sn_uses_rows_to_text( $groups );
	if ( null === $raw ) {
		return 'uses_incomplete';
	}

	if ( '' === trim( $raw ) ) {
		if ( sn_uses_page_save( '' ) ) {
			sn_content_route_purge( '/about/uses' );
		}
		return 'uses_cleared';
	}
	if ( empty( sn_uses_parse_groups( $raw ) ) ) {
		return 'uses_unparseable';
	}
	if ( sn_page_schedule_overdue( SN_ABOUT_SLUG . '/' . SN_USES_SLUG ) ) {
		return 'page_schedule_overdue';
	}
	if ( sn_uses_page_save( $raw ) ) {
		sn_content_route_purge( '/about/uses' );
		return 'uses_saved';
	}
	// The same re-render as the now_resynced path above.
	sn_uses_sync_page();
	sn_content_route_purge( '/about/uses' );
	return 'uses_resynced';
}

/**
 * resume_pdf_generate: build the resume PDF from the SAVED document (never the
 * posted form; this form carries no document) and publish it at the stable
 * path. The dispatcher has already checked the nonce and manage_options.
 *
 * @param array $post Unused.
 * @return string Flash key.
 */
function sn_handle_resume_pdf_generate( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	if ( sn_page_schedule_overdue( SN_RESUME_SLUG ) ) {
		return 'page_schedule_overdue';
	}
	if ( is_wp_error( sn_resume_pdf_generate() ) ) {
		return 'resume_pdf_failed';
	}
	return function_exists( 'sn_resume_ops_pdf_failed' ) && sn_resume_ops_pdf_failed() ? 'resume_pdf_ops_failed' : 'resume_pdf_generated';
}
