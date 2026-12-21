<?php
/**
 * Signal & Noise: the verified citation graph, the owner's approval.
 *
 * A citation is listed under a note only after the owner chooses to show it.
 * This file is what the Citations leaf (inc/citations-admin.php) and its
 * native twin (apps/sn-dashboard/parts/leaves/tools-citations-parts.php) both
 * read for one row: its state in words, the one action it offers, and the
 * classic table cell. The write is sn_cit_set_approved() in the store, behind
 * the citation_approval action (inc/admin-post-actions/citations.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a row is on its note, in words. The state is read from the tier AND
 * the approval: an approved row whose tier is no longer public is not shown,
 * and one approved at another public tier waits for the owner again.
 *
 * @param object $r A row of the citations table.
 * @return string
 */
function sn_cit_approval_state( $r ) {
	if ( ! sn_cit_tier_is_public( (string) ( $r->tier ?? '' ) ) ) {
		return __( 'Not shown', 'signal-and-noise-tools' );
	}
	return sn_cit_row_is_shown( $r )
		? __( 'Shown on the note', 'signal-and-noise-tools' )
		: __( 'Waiting for you', 'signal-and-noise-tools' );
}

/**
 * The one action a row offers the owner: hide a row that is shown, show a
 * public-tier row that is waiting (never approved, or approved at another
 * tier), or hide an approved row whose tier is no longer public. Null when
 * there is nothing to do.
 *
 * @param object $r A row of the citations table.
 * @return array{approved:int,label:string,name:string}|null `approved` is the value to post;
 *         `name` is the accessible name: the label, then the source without its scheme.
 */
function sn_cit_approval_action( $r ) {
	if ( (int) ( $r->id ?? 0 ) < 1 ) {
		return null;
	}
	$is_public = sn_cit_tier_is_public( (string) ( $r->tier ?? '' ) );
	if ( ! $is_public && 1 !== (int) ( $r->approved ?? 0 ) ) {
		return null;
	}
	$is_approved = sn_cit_row_is_shown( $r ) || ! $is_public; // what Hide undoes.
	$label       = $is_approved ? __( 'Hide from the note', 'signal-and-noise-tools' ) : __( 'Show on the note', 'signal-and-noise-tools' );
	$source      = (string) preg_replace( '#^https?://#i', '', (string) ( $r->source_url ?? '' ) );
	return array(
		'approved' => $is_approved ? 0 : 1,
		'label'    => $label,
		/* translators: 1: the button's words, 2: the citing page, host and path. */
		'name'     => sprintf( __( '%1$s: %2$s', 'signal-and-noise-tools' ), $label, $source ),
	);
}

/**
 * The classic "On the note" cell: the state in words, then a one-button form
 * on the citation_forget path (admin-post, the dispatcher's nonce and
 * capability). Returned escaped.
 *
 * @param object $r A row of the citations table.
 * @return string
 */
function sn_cit_approval_cell( $r ) {
	$html   = esc_html( sn_cit_approval_state( $r ) );
	$action = sn_cit_approval_action( $r );
	if ( null === $action || ! function_exists( 'sn_admin_post_url' ) ) {
		return $html;
	}
	return $html
		. '<form method="post" action="' . esc_url( sn_admin_post_url( 'citation_approval' ) ) . '">'
		. '<input type="hidden" name="action" value="sn_citation_approval" />'
		. '<input type="hidden" name="claim" value="' . esc_attr( (string) (int) $r->id ) . '" />'
		. '<input type="hidden" name="approved" value="' . esc_attr( (string) $action['approved'] ) . '" />'
		. '<button type="submit" class="button button-small" aria-label="' . esc_attr( $action['name'] ) . '">' . esc_html( $action['label'] ) . '</button>'
		. '</form>';
}
