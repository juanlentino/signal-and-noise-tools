<?php
/**
 * Signal & Noise Tools: where a Spanish Page can be. Its parent is the Spanish
 * Page of its English parent, and an address that something else has is never
 * taken.
 *
 * Loaded by inc/bilingual.php. The addresses are in bilingual-pages.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Page that a Spanish Page goes below: the Spanish one of its English
 * Page's parent, at whatever address it has. Another Page at the address above
 * is not it.
 *
 * @param string $path  Spanish path, without the outer slashes.
 * @param int    $en_id English Page id.
 * @return int Its id; 0 when there is none, and for a path of one part.
 */
function sn_lang_parent_page( string $path, int $en_id ): int {
	$above = false === strpos( $path, '/' ) ? 0 : (int) ( get_post( $en_id )->post_parent ?? 0 );
	return $above ? sn_note_es_any( $above ) : 0;
}

/**
 * What has an address, or '' when it is free: a Page, a note or a media file,
 * or a redirect. Core gives a Page another address when a media file has the
 * one it asks for.
 *
 * @param string $path An address of the site, without the outer slashes.
 * @return string '', 'slug taken' or 'redirect exists'.
 */
function sn_lang_address_taken( string $path ): string {
	$note = 0 === strpos( $path, SN_NOTE_ES_SLUG . '/' ) ? substr( $path, strlen( SN_NOTE_ES_SLUG ) + 1 ) : '';
	if ( get_page_by_path( $path, OBJECT, array( 'page', 'post', 'attachment' ) ) || ( '' !== $note && sn_lang_note_at( $note ) ) ) {
		return 'slug taken';
	}
	return sn_redirect_target( '/' . $path ) ? 'redirect exists' : '';
}

/**
 * Why a Spanish Page cannot be made at an address, or '' when it can. Nothing
 * that is there is ever written over.
 *
 * @param string $path  Spanish path, without the outer slashes.
 * @param int    $en_id English Page id.
 * @return string '', 'slug taken', 'already paired', 'redirect exists' or 'no parent page'.
 */
function sn_lang_address_refusal( string $path, int $en_id ): string {
	if ( sn_note_es_any( $en_id ) ) {
		return 'already paired';
	}
	$parent = sn_lang_parent_page( $path, $en_id );
	$why    = sn_lang_address_taken( $parent ? get_page_uri( $parent ) . '/' . basename( $path ) : $path );
	return '' === $why && ! $parent && false !== strpos( $path, '/' ) ? 'no parent page' : $why;
}
