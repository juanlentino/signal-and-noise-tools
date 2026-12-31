<?php
/**
 * Signal & Noise Tools -- Content Health check: search titles.
 *
 * Check 28 (15.9.0): published notes whose <title> tag is the aphorism alone.
 *
 * A note's H1 is its voice ("The pen is not the notary") and stays. The title
 * tag is a separate field: the per-post `_sn_seo_title` override, which the
 * three notes that ranked for anything already used in the shape
 * "Aphorism: plain words a reader would search". The 2026-09-17 pressure test
 * against Search Console found 40 of 43 notes without one, 21 never shown to
 * anyone, and half of all impressions on an accidental match. Nobody types
 * the aphorism into Google.
 *
 * A DEFECT, not an advisory: it can reach zero (one line per note) and stay
 * there, and no other surface owns it. It is here so the gap cannot silently
 * reopen with the next scheduled note.
 *
 * The Pages and the notes in Spanish (SN_NOTE_ES_TYPE), published and scheduled,
 * are read on length only: a search title over the ceiling is a finding that
 * links to that page or Spanish note, and one without a search title is not.
 *
 * The judge is PURE (rows in, findings out) so the rule is testable without
 * WordPress; the query is the thin part.
 *
 * @package SignalNoiseTools
 * @since 15.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is this override a title written for search? PURE.
 *
 * Two shapes pass: "Aphorism: plain words" (the ranking notes' shape) and a
 * plain alternative title the owner wrote in full ("Why provenance records do
 * not survive lossy encoding", three scheduled notes on 2026-09-17). What
 * fails is no override at all, or an override that merely repeats the post
 * title, with or without a colon and a word after it.
 *
 * @since 15.9.0
 * @param string $seo_title  The `_sn_seo_title` override (may be empty).
 * @param string $post_title The post's own title (the H1).
 * @return bool
 */
function sn_health_search_title_is_shaped( $seo_title, $post_title = '' ) {
	$seo_title  = trim( (string) $seo_title );
	$post_title = trim( (string) $post_title );
	$norm       = static function ( $t ) {
		return strtolower( preg_replace( '/\s+/', ' ', trim( $t, " \t\n\r\0\x0B:" ) ) );
	};
	// 16.3.1: a title that is itself the query needs no second name. "Where
	// AI actually saves time in record production" was flagged twice: once
	// for an override equal to it, once for having none. The rule assumed
	// every note title is an aphorism; this one is a plain sentence.
	if ( '' !== $post_title && sn_health_title_is_query_shaped( $post_title ) && ( '' === $seo_title || $norm( $seo_title ) === $norm( $post_title ) ) ) {
		return true;
	}
	if ( '' === $seo_title ) {
		return false;
	}
	if ( '' !== $post_title && $norm( $seo_title ) === $norm( $post_title ) ) {
		return false;
	}
	// "Aphorism: X" with fewer than two words after the colon is a stub.
	$at = strpos( $seo_title, ': ' );
	if ( false !== $at && '' !== $post_title && $norm( substr( $seo_title, 0, $at ) ) === $norm( $post_title ) ) {
		return str_word_count( trim( substr( $seo_title, $at + 2 ) ) ) >= 2;
	}
	return str_word_count( $seo_title ) >= 2;
}

/**
 * Is a note's OWN title already the words a searcher types? PURE. Word
 * count cannot tell "Where AI actually saves time in record production"
 * from "Payment systems pay what they can name" (seven words each), so the
 * rule is the searcher's opening word: a title that starts with how, why,
 * what, where, when, which or who, runs six or more words, carries no colon
 * and no sentence-final punctuation, is a query. Everything else is an
 * aphorism until an override says otherwise.
 *
 * @since 16.3.1
 */
function sn_health_title_is_query_shaped( $title ) {
	$t = trim( (string) $title );
	if ( '' === $t || false !== strpos( $t, ':' ) || preg_match( '/[.!?]$/u', $t ) ) {
		return false;
	}
	if ( ! preg_match( '/^(how|why|what|where|when|which|who)\b/i', $t ) ) {
		return false;
	}
	return str_word_count( $t ) >= 6;
}

/**
 * Judge the rows. PURE.
 *
 * @since 15.9.0
 * @param array $rows [{ID, post_title, post_type, seo_title, permalink, edit_url}].
 * @return array Findings in the health row shape.
 */
function sn_health_search_titles_judge( $rows ) {
	$findings = array();
	foreach ( (array) $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$seo     = trim( (string) ( $r['seo_title'] ?? '' ) );
		$type    = (string) ( $r['post_type'] ?? 'post' );
		$is_note = 'post' === $type;
		$note    = '';
		if ( $is_note && ! sn_health_search_title_is_shaped( $seo, $r['post_title'] ?? '' ) ) {
			$note = '' !== $seo
				? 'The SEO title repeats the aphorism. Keep the aphorism as the H1; make the SEO title the plain words a reader would search, or "Aphorism: plain words".'
				: 'No SEO title: the title tag is the aphorism alone. Add "Aphorism: plain words a reader would search" in the post\'s Signal & Noise box.';
		} elseif ( sn_health_search_title_is_long( $seo ) ) {
			// 16.1.2: a good query with no ceiling. Bing flags a title past
			// 70 characters and Google shows about 60; 18 pages ran 71 to 91
			// on 2026-09-18. Pages and Spanish notes are judged on length only:
			// one without an override is not a finding.
			$note = sprintf( 'The SEO title runs %d characters; Bing flags past 70 and Google shows about 60. Cut it to %d or fewer, the query kept.', sn_health_search_title_length( $seo ), SN_HEALTH_SEARCH_TITLE_MAX );
		}
		if ( '' === $note ) {
			continue;
		}
		$findings[] = array(
			'subject_type'  => 'page' === $type ? 'page' : 'post',
			'subject_id'    => (int) ( $r['ID'] ?? 0 ),
			'subject_url'   => (string) ( $r['permalink'] ?? '' ),
			'subject_label' => (string) ( $r['post_title'] ?? '' ),
			'edit_url'      => (string) ( $r['edit_url'] ?? '' ),
			'note'          => $note,
		);
	}
	return $findings;
}

/** 16.1.2: the ceiling. Bing flags past 70, Google shows about 60; 65 keeps both. */
const SN_HEALTH_SEARCH_TITLE_MAX = 65;

/** Characters as a search engine counts them (multibyte aware). PURE. */
function sn_health_search_title_length( $seo_title ) {
	$t = trim( (string) $seo_title );
	return mb_strlen( $t, 'UTF-8' );
}

/** PURE. */
function sn_health_search_title_is_long( $seo_title ) {
	return sn_health_search_title_length( $seo_title ) > SN_HEALTH_SEARCH_TITLE_MAX;
}

/**
 * The rows: every published AND scheduled note with its override. Scheduled
 * on the owner's word (2026-09-17): a note should carry its title before it
 * goes out, not be caught by the check the morning after. A Page or a Spanish
 * note is a row only when it has an override.
 *
 * @since 15.9.0
 * @return array|null Rows, or null when the query could not run.
 */
function sn_health_search_titles_rows() {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return null;
	}
	$rows = $wpdb->get_results(
		"SELECT p.ID, p.post_title, p.post_type, COALESCE( pm.meta_value, '' ) AS seo_title
		 FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} pm
		        ON pm.post_id = p.ID
		       AND pm.meta_key = '_sn_seo_title'
		 WHERE p.post_status IN ( 'publish', 'future' )
		   AND ( p.post_type = 'post' OR ( p.post_type IN ( 'page', 'sn_note_es' ) AND pm.meta_value IS NOT NULL ) )
		 ORDER BY p.post_date_gmt DESC
		 LIMIT 500",
		ARRAY_A
	);
	if ( ! is_array( $rows ) || '' !== (string) ( $wpdb->last_error ?? '' ) ) {
		return null;
	}
	foreach ( $rows as &$r ) {
		$r['permalink'] = (string) get_permalink( (int) $r['ID'] );
		$r['edit_url']  = admin_url( 'post.php?post=' . (int) $r['ID'] . '&action=edit' );
	}
	unset( $r );
	return $rows;
}

/**
 * CHECK 28: notes without a query-shaped title tag.
 *
 * @since 15.9.0
 * @return array
 */
function sn_health_check_search_titles() {
	$rows = sn_health_search_titles_rows();
	return sn_health_pack_check(
		'Notes without a query-shaped title, or a search title over 65 characters (published and scheduled)',
		null === $rows ? array() : sn_health_search_titles_judge( $rows ),
		'The H1 stays the aphorism. Set the SEO title in the post\'s Signal & Noise box as "Aphorism: plain words a reader would search" (the shape the ranking notes already use); it changes only the title tag.',
		null === $rows ? 'The posts table could not be read.' : null
	);
}
