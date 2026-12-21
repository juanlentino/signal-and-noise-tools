<?php
/**
 * S&N Dashboard — Integrity → Citations, painted from the kit.
 *
 * The classic leaf (inc/citations-admin.php, `sn_admin_render_citations_section()`)
 * paints a glance hero (one card per SN_CIT_TIERS tier, every tier printed even
 * at zero), a wide fieldset with the three-way summary sentence, an explanatory
 * paragraph, the public webmention inbox address, a folded legend of what each
 * tier means, and the up-to-100-row claims table (tier, source, cited page,
 * first seen, last checked, HTTP status). Read-only: the classic leaf offers no
 * form and no `sn_action` — this leaf offers none either.
 *
 * Same readers as the classic leaf: `sn_cit_counts()`, `sn_cit_glance_cards()`,
 * `sn_cit_tier_gloss()`, `sn_cit_summary_sentence()`, `sn_cit_endpoint_url()`,
 * `sn_cit_tier_sentence()`, `sn_cit_table()`, and the same raw
 * `SELECT * FROM {$table} ORDER BY first_seen_gmt DESC LIMIT 100` the classic
 * renderer issues. `sn_cit_render_row()` echoes directly (tier pill markup +
 * two anchors per row), so its per-row logic is mirrored line for line in
 * `citations_row()` (tools-citations-parts.php) rather than reused, per
 * the port brief.
 *
 * @package SignalNoiseTools
 * @since 13.106.0
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	defined( 'OPENSTATION_STANDALONE' ) || exit;
}

require_once __DIR__ . '/tools-citations-parts.php';

/**
 * The glance hero: one `<os-stat>` per tier, in the ladder's order — the SAME
 * cards the classic hero builds (`sn_cit_glance_cards()`), just painted as kit
 * stats instead of `.sn-glance-card` divs.
 *
 * @param array<string,int> $counts From sn_cit_counts().
 * @return string
 */
function citations_glance( array $counts ) {
	$cards = function_exists( 'sn_cit_glance_cards' ) ? sn_cit_glance_cards( $counts ) : array();
	$out   = array();
	foreach ( $cards as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		$tier    = (string) ( $card['label'] ?? '' );
		$kind    = isset( $card['pill']['kind'] ) ? (string) $card['pill']['kind'] : '';
		$note    = isset( $card['pill']['text'] ) ? (string) $card['pill']['text'] : '';
		$caption = function_exists( 'sn_cit_tier_gloss' ) ? sn_cit_tier_gloss( $tier ) : '';
		if ( '' !== $note ) {
			$caption = '' !== $caption ? $caption . ' · ' . $note : $note;
		}
		$out[] = \snt_kit_stat( (string) ( $card['value'] ?? '' ), $tier, $caption, $kind );
	}
	return \snt_kit_grid( $out, 160, 10 );
}

/**
 * The tier key: what each tier means, as an open facts list (tier left, its
 * sentence right) in a small section painted right under the tiles it keys.
 * 2026-10-11 (no folds): it was a closed disclosure inside the claims box.
 *
 * @return string
 */
function citations_legend() {
	$rows = array();
	foreach ( ( defined( 'SN_CIT_TIERS' ) ? SN_CIT_TIERS : array() ) as $tier ) {
		$rows[] = array(
			'label' => $tier,
			'value' => function_exists( 'sn_cit_tier_sentence' ) ? sn_cit_tier_sentence( $tier ) : '',
		);
	}
	return \snt_kit_section( __( 'What the tiers mean', 'signal-and-noise-tools' ), \snt_kit_kv( $rows ) );
}

/**
 * The owner's Show or Hide for each listed citation that has a choice, as
 * compact one-button forms under the table (classic twin: the "On the note"
 * cell, `sn_cit_approval_cell()`). Under the table, not in a cell: a whole
 * os-form is not a slot-cell control (Your devices, 2026-10-15). '' when no
 * listed row has a choice.
 *
 * @param array<int,object> $rows The listed claims.
 * @return string
 */
function citations_approval_forms( array $rows ) {
	$forms = '';
	foreach ( $rows as $r ) {
		$action = function_exists( 'sn_cit_approval_action' ) ? \sn_cit_approval_action( $r ) : null;
		if ( null === $action ) {
			continue;
		}
		$forms .= \snt_kit_form( 'citation_approval', '', array( 'hidden' => array( 'claim' => (string) (int) $r->id, 'approved' => (string) $action['approved'] ), 'submit' => $action['name'], 'inline' => true ) );
	}
	return '' === $forms ? '' : '<os-cluster gap="8" class="snt-actions">' . $forms . '</os-cluster>';
}

/**
 * The leaf.
 *
 * @param array<string,mixed> $ctx tab, sub, state, os.
 * @return string
 */
function paint_tools_citations( array $ctx ) {
	unset( $ctx );
	global $wpdb;
	$counts = function_exists( 'sn_cit_counts' ) ? sn_cit_counts() : array();
	$table  = function_exists( 'sn_cit_table' ) ? sn_cit_table() : '';
	$rows   = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY first_seen_gmt DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	$rows   = is_array( $rows ) ? $rows : array();

	$out  = '<section aria-label="' . \snt_kit_esc( __( 'Citations at a glance', 'signal-and-noise-tools' ) ) . '">' . citations_glance( $counts ) . '</section>'
		. citations_legend();
	$body = '<p class="snt-prose"><b>' . \snt_kit_esc( function_exists( 'sn_cit_summary_sentence' ) ? sn_cit_summary_sentence( $counts ) : '' ) . '</b></p>'
		. '<p class="snt-prose">' . \snt_kit_esc( __( 'A webmention is a claim that someone cited you. Each claim is re-fetched and sorted by what can be checked. A verified or unattributed citation appears under its note after you choose "Show on the note"; a claim whose link has gone, or that could not be reached, is kept here and shown to nobody else.', 'signal-and-noise-tools' ) ) . '</p>'
		. '<p class="snt-prose">' . \snt_kit_esc( __( 'Inbox:', 'signal-and-noise-tools' ) ) . ' ' . \snt_kit_code( function_exists( 'sn_cit_endpoint_url' ) ? sn_cit_endpoint_url() : '', false ) . '</p>'
		. citations_table( $rows, (int) array_sum( array_intersect_key( $counts, array_flip( defined( 'SN_CIT_TIERS' ) ? SN_CIT_TIERS : array() ) ) ) )
		. citations_approval_forms( $rows )
		. citations_forget_form( $rows );
	$out .= \snt_kit_section( __( 'Citations', 'signal-and-noise-tools' ), $body );
	return $out;
}

add_filter(
	'snt_os_dashboard_painters',
	static function ( array $painters ) {
		$painters['tools/citations'] = __NAMESPACE__ . '\\paint_tools_citations';
		return $painters;
	}
);
