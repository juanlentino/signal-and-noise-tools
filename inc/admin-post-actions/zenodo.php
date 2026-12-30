<?php
/**
 * Signal & Noise Tools -- admin post actions: Zenodo (15.11.0).
 *
 * Actions served: zenodo_env_save (the environment switch), zenodo_deposit_batch
 * (one backfill pass, now), zenodo_deposit_one (one document, by id).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The environment switch. */
function sn_handle_zenodo_env_save( $post ) {
	$env = ( isset( $post['zenodo_env'] ) && 'production' === (string) $post['zenodo_env'] ) ? 'production' : 'sandbox';
	// 16.1.1: the ledger's concept DOI rides the same form. An empty box clears
	// it; a paste that is not a DOI is refused before anything is written, so
	// the stored one stays.
	$raw = trim( wp_unslash( (string) ( $post['zenodo_ledger_doi'] ?? '' ) ) );
	$doi = sn_zenodo_normalize_doi( $raw );
	if ( '' !== $raw && '' === $doi ) {
		return 'zenodo_doi_invalid';
	}
	update_option( SN_ZENODO_ENV_OPT, $env );
	update_option( SN_ZENODO_LEDGER_DOI_OPT, $doi );
	return 'zenodo_env_saved';
}

/**
 * The DOI downloads line on /provenance (inc/provenance-doi-line.php): on or
 * off, an optional lead label, the 30-day floor. An unchecked box posts
 * nothing, so absence is off. Purges /provenance when the line changed.
 */
function sn_handle_zenodo_doi_line_save( $post ) {
	$before = snt_prov_doi_line();
	update_option(
		SNT_PROV_DOI_OPT,
		array(
			'enabled' => ! empty( $post['zenodo_doi_line_enabled'] ),
			'label'   => mb_substr( sanitize_text_field( wp_unslash( (string) ( $post['zenodo_doi_line_label'] ?? '' ) ) ), 0, 80 ),
			'floor'   => max( 0, (int) ( $post['zenodo_doi_line_floor'] ?? 0 ) ),
		)
	);
	snt_prov_doi_purge_if_changed( $before );
	return 'zenodo_doi_line_saved';
}

/** One backfill pass, on demand (the same pass the hourly cron runs). */
function sn_handle_zenodo_deposit_batch( $post ) {
	unset( $post );
	if ( ! sn_zenodo_is_enabled() ) {
		return 'zenodo_no_token';
	}
	$r = sn_zenodo_backfill_pass(); // records itself as the last pass
	return $r['published'] > 0 ? 'zenodo_batch_done' : ( $r['attempted'] > 0 ? 'zenodo_batch_failed' : 'zenodo_batch_empty' );
}

/** One document, by id. */
function sn_handle_zenodo_deposit_one( $post ) {
	$id = (int) ( $post['post_id'] ?? 0 );
	if ( $id <= 0 ) {
		return 'zenodo_batch_empty';
	}
	if ( ! sn_zenodo_is_enabled() ) {
		return 'zenodo_no_token';
	}
	$r = sn_zenodo_deposit( $id );
	return $r['ok'] ? 'zenodo_batch_done' : 'zenodo_batch_failed';
}
