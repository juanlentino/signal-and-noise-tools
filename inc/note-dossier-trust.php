<?php
/**
 * Signal & Noise Tools — the note dossier: the trust block, and the re-check.
 *
 * Trust is this app's subject, so it is read in full here: the anchor proof
 * from the PUBLIC ledger's record of the newest confirmed version, the signer
 * against the keys the ledger publishes, the citations the note has received.
 * The re-check walks what the server can walk -- the published twin, the
 * ledger record, the published key ids -- and says exactly that; the
 * signature itself is verified by the public /verify page in the reader's
 * browser, and this never claims otherwise.
 *
 * Reads the head of nothing: the ledger record for a PENDING head does not
 * exist yet, so the newest CONFIRMED version is the one with a record. An
 * unreachable ledger is a gap in evidence, never "not anchored".
 *
 * @package SignalNoiseTools
 * @since 13.100.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The newest CONFIRMED commit with version >= 1, or null.
 *
 * @param array $chain sn_prov_get_chain() output.
 * @return array|null
 */
function sn_note_dossier_anchored_commit( array $chain ) {
	for ( $i = count( $chain ) - 1; $i >= 0; $i-- ) {
		$c = $chain[ $i ];
		if ( is_array( $c ) && 'confirmed' === (string) ( $c['status'] ?? '' ) && (int) ( $c['version'] ?? 0 ) >= 1 ) {
			return $c;
		}
	}
	return null;
}

/**
 * Strip an optional 'sha256:' prefix and lowercase, the integrity module's
 * comparison form.
 *
 * @param string $hash
 * @return string
 */
function sn_note_dossier_hash_norm( $hash ) {
	$hash = strtolower( trim( (string) $hash ) );
	return 0 === strpos( $hash, 'sha256:' ) ? substr( $hash, 7 ) : $hash;
}

/**
 * The trust blocks for one note.
 *
 * @param int           $post_id
 * @param callable|null $fetcher callable( string $url ): array{code:int,body:string}; the integrity module's HTTP fetcher by default.
 * @return array<int,array<string,mixed>>
 */
function sn_note_dossier_trust( $post_id, $fetcher = null ) {
	$post = sn_note_dossier_post( $post_id );
	if ( ! $post ) {
		return array();
	}
	$fetcher = is_callable( $fetcher ) ? $fetcher : ( function_exists( 'sn_prov_integrity_http_fetch' ) ? 'sn_prov_integrity_http_fetch' : null );
	$blocks  = array();
	$chain   = function_exists( 'sn_prov_get_chain' ) ? (array) sn_prov_get_chain( $post->ID ) : array();
	$uid     = (string) get_post_meta( $post->ID, '_sn_prov_uid', true );
	$commit  = sn_note_dossier_anchored_commit( $chain );
	$record  = null;

	// ── Anchor proof ─────────────────────────────────────────────────────
	$anchor_door = function_exists( 'snt_desktop_admin_url' ) ? sn_note_dossier_door( __( 'Open Provenance in S&N Dashboard', 'signal-and-noise-tools' ), snt_desktop_admin_url( 'sn-tools', 'provenance' ) ) : null;
	if ( ! $commit ) {
		$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), 'neutral', __( 'No confirmed anchor yet.', 'signal-and-noise-tools' ), __( 'A version is anchored once the ledger confirms it in Bitcoin; a pending anchor has no record to read yet.', 'signal-and-noise-tools' ), __( 'local chain', 'signal-and-noise-tools' ), $anchor_door );
	} elseif ( '' === $uid ) {
		// A confirmed commit whose note carries no `_sn_prov_uid`: the record
		// cannot be LOCATED. A gap in the lookup, never "no anchor".
		$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), 'warning', sprintf( /* translators: %d: version. */ __( 'v%d is confirmed locally, but this note carries no ledger UID.', 'signal-and-noise-tools' ), (int) $commit['version'] ), __( 'Without the UID the ledger record cannot be located; a gap in the lookup, not a missing anchor.', 'signal-and-noise-tools' ), __( 'local chain', 'signal-and-noise-tools' ), $anchor_door );
	} elseif ( ! is_callable( $fetcher ) || ! function_exists( 'sn_prov_integrity_fetch_json' ) || ! function_exists( 'sn_prov_ledger_dir' ) || ! function_exists( 'sn_prov_subject_kind' ) || ! function_exists( 'sn_prov_integrity_ledger_base' ) ) {
		$blocks[] = sn_note_dossier_unreadable( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), __( 'the provenance module', 'signal-and-noise-tools' ) );
	} else {
		$dir = (string) sn_prov_ledger_dir( (string) sn_prov_subject_kind( $post ) );
		$v   = (int) $commit['version'];
		if ( '' === $dir ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), 'warning', __( 'The subject kind could not be resolved.', 'signal-and-noise-tools' ), __( 'The ledger directory was not guessed; a gap, not a verdict.', 'signal-and-noise-tools' ), __( 'public ledger', 'signal-and-noise-tools' ), $anchor_door );
		} else {
			$url = sn_prov_integrity_ledger_base() . $dir . '/' . rawurlencode( $uid ) . '/v' . $v . '.json';
			$res = sn_prov_integrity_fetch_json( $url, $fetcher );
			if ( 404 === (int) $res['code'] ) {
				$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), 'warning', sprintf( /* translators: %d: version number. */ __( 'The ledger holds no record for v%d.', 'signal-and-noise-tools' ), $v ), __( 'A real absence: the record is not there, the ledger answered.', 'signal-and-noise-tools' ), __( 'public ledger', 'signal-and-noise-tools' ), $anchor_door );
			} elseif ( ! is_array( $res['json'] ) ) {
				$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), 'warning', __( 'The public ledger could not be reached.', 'signal-and-noise-tools' ), __( 'A gap in evidence, never "not anchored".', 'signal-and-noise-tools' ), __( 'public ledger', 'signal-and-noise-tools' ), $anchor_door );
			} else {
				$record = $res['json'];
				$ots    = is_array( $record['ots'] ?? null ) ? $record['ots'] : array();
				// A copy from before the confirmation names the transaction it waited in, which can be in another block.
				$txid   = 'pending' === ( $ots['status'] ?? '' ) ? '' : (string) ( $ots['bitcoin_txid'] ?? ( $record['bitcoin_txid'] ?? '' ) );
				$block  = (int) ( $ots['bitcoin_block'] ?? 0 );
				$conf   = isset( $ots['confirmations'] ) ? (int) $ots['confirmations'] : null;
				$same   = '' !== (string) ( $record['content_hash'] ?? '' ) && sn_note_dossier_hash_norm( $record['content_hash'] ) === sn_note_dossier_hash_norm( $commit['content_hash'] ?? '' );
				if ( $block > 0 ) {
					$text = sprintf( /* translators: 1: version, 2: block number. */ __( 'v%1$d anchored in Bitcoin block %2$s', 'signal-and-noise-tools' ), $v, number_format_i18n( $block ) );
					if ( null !== $conf ) {
						$text .= sprintf( /* translators: %d: confirmations. */ _n( ', %d confirmation', ', %d confirmations', $conf, 'signal-and-noise-tools' ), $conf );
					}
					$text .= '.';
				} else {
					$text = sprintf( /* translators: %d: version. */ __( 'v%d is in the ledger; the record names no block yet.', 'signal-and-noise-tools' ), $v );
				}
				$meta = $same ? __( 'The ledger record attests the same content hash.', 'signal-and-noise-tools' ) : __( 'The ledger record attests a DIFFERENT content hash.', 'signal-and-noise-tools' );
				$time = (string) ( $commit['block_time'] ?? '' );
				if ( '' !== $time ) {
					$meta .= ' ' . sprintf( /* translators: %s: block time string. */ __( 'Block time as the worker reported it: %s.', 'signal-and-noise-tools' ), $time );
				}
				$door = '' !== $txid ? sn_note_dossier_door( __( 'View the transaction', 'signal-and-noise-tools' ), 'https://mempool.space/tx/' . rawurlencode( $txid ) ) : $anchor_door;
				$blocks[] = sn_note_dossier_status( 'trust', __( 'Anchor proof', 'signal-and-noise-tools' ), $same ? 'success' : 'danger', $text, $meta, __( 'public ledger', 'signal-and-noise-tools' ), $door );
			}
		}
	}

	// ── Signer ───────────────────────────────────────────────────────────
	$named = (string) ( is_array( $record ) ? ( $record['pubkey_id'] ?? '' ) : '' );
	if ( '' === $named ) {
		$head  = $commit ?: ( $chain ? end( $chain ) : null );
		$named = is_array( $head ) ? (string) ( $head['pubkey_id'] ?? '' ) : '';
	}
	if ( '' === $named ) {
		$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'neutral', __( 'Signer not recorded.', 'signal-and-noise-tools' ), __( 'Commits made before the worker returned a key id carry none; the ledger record names the key when there is one.', 'signal-and-noise-tools' ), __( 'local chain', 'signal-and-noise-tools' ) );
	} elseif ( ! is_callable( $fetcher ) || ! function_exists( 'sn_prov_integrity_keys_probe' ) || ! function_exists( 'sn_prov_key_id' ) ) {
		$blocks[] = sn_note_dossier_unreadable( 'trust', __( 'Signer', 'signal-and-noise-tools' ), __( 'the provenance module', 'signal-and-noise-tools' ) );
	} else {
		$probe    = sn_prov_integrity_keys_probe( $fetcher );
		$ids      = isset( $probe['published_ids'] ) && is_array( $probe['published_ids'] ) ? $probe['published_ids'] : null;
		$verdict  = (string) ( $probe['verdict'] ?? '' );
		$followed = (string) sn_prov_key_id();
		// The probe's VERDICT is read, not only its id list: `key_mismatch` means
		// the ledger publishes the followed id with DIFFERENT bytes, which the id
		// list alone cannot show (the id is still in it). Discarding it painted
		// a swapped key green -- the condition the probe exists to catch.
		if ( 'skipped' === $verdict ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'neutral', sprintf( /* translators: %s: key id. */ __( 'Signed by %s; key ids not checked.', 'signal-and-noise-tools' ), $named ), __( 'No signing key is configured here, so the ledger\'s key list was not compared. A gap, not a mismatch.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		} elseif ( null === $ids ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'warning', sprintf( /* translators: %s: key id. */ __( 'Signed by %s; the ledger\'s key list could not be checked.', 'signal-and-noise-tools' ), $named ), __( 'Could not be checked, not a mismatch.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		} elseif ( 'key_mismatch' === $verdict && $named === $followed ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'danger', sprintf( /* translators: %s: key id. */ __( 'Signed by %s, but the ledger publishes that id with different key bytes.', 'signal-and-noise-tools' ), $named ), __( 'Readers verifying against the ledger\'s key document will not reproduce this site\'s signatures. A fleet condition: it applies to every note signed with the followed key.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		} elseif ( ! in_array( $named, $ids, true ) ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'danger', sprintf( /* translators: %s: key id. */ __( 'Signed by %s, a key the ledger no longer publishes.', 'signal-and-noise-tools' ), $named ), __( 'Readers can no longer verify this signature from the published keys.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		} elseif ( $named === $followed ) {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'success', sprintf( /* translators: %s: key id. */ __( 'Signed by %s, the followed key.', 'signal-and-noise-tools' ), $named ), '', __( 'ledger keys', 'signal-and-noise-tools' ) );
		} elseif ( 'key_mismatch' === $verdict ) {
			// A retired key signed this note; the probe compares the CURRENT key's
			// bytes only, so this note's own key was not compared. Said as such.
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'warning', sprintf( /* translators: 1: key id, 2: the followed key id. */ __( 'Signed by %1$s; the followed key is now %2$s, and the ledger publishes it with different key bytes.', 'signal-and-noise-tools' ), $named, $followed ), __( 'This note\'s own key was not compared: the probe checks the followed key\'s bytes only.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		} else {
			$blocks[] = sn_note_dossier_status( 'trust', __( 'Signer', 'signal-and-noise-tools' ), 'info', sprintf( /* translators: 1: key id, 2: the followed key id. */ __( 'Signed by %1$s; the followed key is now %2$s.', 'signal-and-noise-tools' ), $named, $followed ), __( 'A retired key the ledger still publishes verifies.', 'signal-and-noise-tools' ), __( 'ledger keys', 'signal-and-noise-tools' ) );
		}
	}

	// ── Citations received ───────────────────────────────────────────────
	$rows = function_exists( 'sn_cit_for_post' ) ? (array) sn_cit_for_post( $post->ID, false ) : array();
	if ( array() === $rows ) {
		$blocks[] = sn_note_dossier_text( 'trust', __( 'Citations received', 'signal-and-noise-tools' ), __( 'No citations recorded for this note.', 'signal-and-noise-tools' ), __( 'citation graph', 'signal-and-noise-tools' ) );
	} else {
		$out = array();
		foreach ( $rows as $r ) {
			$tier  = (string) ( $r->tier ?? 'unverified' );
			$host  = (string) wp_parse_url( (string) ( $r->source_url ?? '' ), PHP_URL_HOST );
			$out[] = array(
				'tier'    => array( 'text' => $tier, 'tone' => sn_note_dossier_tone( function_exists( 'sn_cit_tier_pill_kind' ) ? sn_cit_tier_pill_kind( $tier ) : '' ) ),
				// The citing page by its host, as the aside under the note names it: its title is its own text, and this table reaches a model's context.
				'source'  => '' !== $host && function_exists( 'snt_arows_host' ) ? snt_arows_host( $host ) : '(invalid)',
				'checked' => function_exists( 'sn_cit_ago_label' ) ? sn_cit_ago_label( $r->last_checked_gmt ?? null ) : '',
				// The Citations leaf's own reader, so this table and the aside under the note agree.
				'note'    => function_exists( 'sn_cit_approval_state' ) ? sn_cit_approval_state( $r ) : '',
			);
		}
		$blocks[] = sn_note_dossier_table(
			'trust',
			__( 'Citations received', 'signal-and-noise-tools' ),
			array( array( 'key' => 'tier', 'label' => __( 'Tier', 'signal-and-noise-tools' ) ), array( 'key' => 'source', 'label' => __( 'Source', 'signal-and-noise-tools' ) ), array( 'key' => 'checked', 'label' => __( 'Last checked', 'signal-and-noise-tools' ) ), array( 'key' => 'note', 'label' => __( 'On the note', 'signal-and-noise-tools' ) ) ),
			$out,
			__( 'citation graph', 'signal-and-noise-tools' ),
			function_exists( 'snt_desktop_admin_url' ) ? sn_note_dossier_door( __( 'Open Citations in S&N Dashboard', 'signal-and-noise-tools' ), snt_desktop_admin_url( 'sn-tools', 'citations' ) ) : null
		);
	}
	$edits = sn_note_dossier_edits( $chain );
	if ( $edits ) {
		$blocks[] = $edits;
	}
	return $blocks;
}

/**
 * The Edits table: each minted version with the author's change class
 * (2026-10-17) and, since 2026-10-24, the id of the core revision saved with
 * it (inc/provenance-core-revision.php). Only when at least one version is
 * classified or carries a core revision; an empty cell means none. Both are
 * stored beside the signed payload, so the block is sourced as local labels,
 * and a core revision id may name a revision core has since pruned.
 *
 * @param array $chain
 * @return array|null
 */
function sn_note_dossier_edits( array $chain ) {
	if ( ! function_exists( 'sn_prov_change_class_label' ) ) {
		return null;
	}
	$rows       = array();
	$classified = false;
	$revisions  = false;
	foreach ( array_reverse( $chain ) as $c ) {
		if ( ! is_array( $c ) || (int) ( $c['version'] ?? 0 ) < 1 ) {
			continue;
		}
		$label      = sn_prov_change_class_label( $c['change_class'] ?? '' );
		$revision   = (int) ( $c['core_revision_id'] ?? 0 );
		$classified = $classified || '' !== $label;
		$revisions  = $revisions || $revision > 0;
		$rows[]     = array(
			'version'       => 'v' . (int) $c['version'],
			'recorded'      => (string) ( $c['committed_at'] ?? '' ),
			'change_class'  => $label,
			'core_revision' => $revision > 0 ? (string) $revision : '',
		);
	}
	if ( ! $classified && ! $revisions ) {
		return null;
	}
	$columns = array( array( 'key' => 'version', 'label' => __( 'Version', 'signal-and-noise-tools' ) ), array( 'key' => 'recorded', 'label' => __( 'Recorded', 'signal-and-noise-tools' ) ), array( 'key' => 'change_class', 'label' => __( 'Change class', 'signal-and-noise-tools' ) ) );
	$source  = __( 'local chain; the change class is the author\'s label, not signed', 'signal-and-noise-tools' );
	if ( $revisions ) {
		$columns[] = array( 'key' => 'core_revision', 'label' => __( 'Core revision', 'signal-and-noise-tools' ) );
		$source    = __( 'local chain; the change class is a label from the author, not signed; a core revision id names the WordPress revision saved with that version and may point at one core has since pruned', 'signal-and-noise-tools' );
	}
	return sn_note_dossier_table( 'trust', __( 'Edits', 'signal-and-noise-tools' ), $columns, $rows, $source );
}

/**
 * The re-check: what the server can verify about one note, right now.
 *
 * Walks the integrity module's legs -- the published twin, the ledger record
 * of the newest confirmed version, the key ids the ledger publishes -- and
 * returns a verdict the app stores in its state. The Ed25519 signature is
 * verified by the public /verify page in the browser; this verdict names
 * what it checked and never claims more.
 *
 * @param int           $post_id
 * @param callable|null $fetcher As in sn_note_dossier_trust().
 * @return array{post_id:int,tone:string,text:string,meta:string,checked_at:string}
 */
function sn_note_dossier_verify( $post_id, $fetcher = null ) {
	$checked_at = gmdate( 'c' );
	$post       = sn_note_dossier_post( $post_id );
	if ( ! $post ) {
		return array( 'post_id' => (int) $post_id, 'tone' => 'warning', 'text' => __( 'Not a note.', 'signal-and-noise-tools' ), 'meta' => '', 'checked_at' => $checked_at );
	}
	$fetcher = is_callable( $fetcher ) ? $fetcher : ( function_exists( 'sn_prov_integrity_http_fetch' ) ? 'sn_prov_integrity_http_fetch' : null );
	if ( ! is_callable( $fetcher ) || ! function_exists( 'sn_prov_integrity_keys_probe' ) || ! function_exists( 'sn_prov_integrity_check_note' ) ) {
		return array( 'post_id' => (int) $post->ID, 'tone' => 'warning', 'text' => __( 'The verifier is not loaded.', 'signal-and-noise-tools' ), 'meta' => '', 'checked_at' => $checked_at );
	}
	$probe = sn_prov_integrity_keys_probe( $fetcher );
	$ids   = isset( $probe['published_ids'] ) && is_array( $probe['published_ids'] ) ? $probe['published_ids'] : null;
	$r     = sn_prov_integrity_check_note( (int) $post->ID, $fetcher, $ids );
	if ( ! is_array( $r ) ) {
		return array( 'post_id' => (int) $post->ID, 'tone' => 'neutral', 'text' => __( 'Nothing to verify yet: no signed version.', 'signal-and-noise-tools' ), 'meta' => __( 'A note is signed when it is published.', 'signal-and-noise-tools' ), 'checked_at' => $checked_at );
	}
	$failures = array_values( array_map( 'strval', (array) ( $r['failures'] ?? array() ) ) );
	// Outages AND named gaps are warnings: neither is a claim about the note.
	// `subject_kind_unresolved` is the house's own "a gap, never a drift claim".
	$gaps    = array( 'subject_kind_unresolved', 'keys_not_configured' );
	$verdict = (string) ( $probe['verdict'] ?? '' );
	if ( 'keys_unreachable' === $verdict ) {
		$failures[] = 'keys_unreachable';
	} elseif ( 'skipped' === $verdict ) {
		$failures[] = 'keys_not_configured';
	} elseif ( 'key_mismatch' === $verdict ) {
		// The probe compares the FOLLOWED key's bytes. For a note signed with
		// that key this is a real mismatch; for a note signed with a retired key
		// it is a fleet condition this note's own key was not compared under.
		$chain    = function_exists( 'sn_prov_get_chain' ) ? (array) sn_prov_get_chain( (int) $post->ID ) : array();
		$head     = $chain ? end( $chain ) : null;
		$signer   = is_array( $head ) ? (string) ( $head['pubkey_id'] ?? '' ) : '';
		$followed = function_exists( 'sn_prov_key_id' ) ? (string) sn_prov_key_id() : '';
		$failures[] = 'key_mismatch';
		if ( '' !== $signer && $signer !== $followed ) {
			$gaps[] = 'key_mismatch';
		}
	}
	$is_outage = function_exists( 'sn_prov_integrity_is_outage' ) ? 'sn_prov_integrity_is_outage' : static function ( $c ) { return false; };
	$is_gap    = static function ( $c ) use ( $is_outage, $gaps ) { return (bool) call_user_func( $is_outage, $c ) || in_array( $c, $gaps, true ); };
	$real      = array_values( array_filter( $failures, static function ( $c ) use ( $is_gap ) { return ! $is_gap( $c ); } ) );
	$outages   = array_values( array_filter( $failures, $is_gap ) );
	$sentence  = function_exists( 'sn_prov_integrity_failure_sentence' ) ? 'sn_prov_integrity_failure_sentence' : 'strval';
	$anchored  = (int) ( $r['anchored_version'] ?? 0 );
	$version   = (int) ( $r['version'] ?? 0 );
	$uid       = (string) ( $r['uid'] ?? '' );
	// "Checked:" names the legs that RAN and answered, derived from the same
	// facts the verifier acted on -- never a fixed sentence. The twin leg is
	// always attempted; the ledger leg needs a confirmed version, a uid, a
	// resolved subject kind (provenance-integrity.php:353-358) and a reachable
	// ledger; the key-ids leg needs a readable key list.
	$twin_ran   = ! in_array( 'twin_unreachable', $failures, true );
	$ledger_ran = $anchored > 0 && '' !== $uid && ! in_array( 'subject_kind_unresolved', $failures, true ) && ! in_array( 'ledger_unreachable', $failures, true );
	$keys_ran   = is_array( $ids );
	$legs       = array();
	if ( $twin_ran ) {
		$legs[] = __( 'the published twin', 'signal-and-noise-tools' );
	}
	if ( $ledger_ran ) {
		$legs[] = sprintf( /* translators: %d: anchored version. */ __( 'the ledger record for v%d', 'signal-and-noise-tools' ), $anchored );
	}
	if ( $keys_ran ) {
		$legs[] = __( 'the key ids the ledger publishes', 'signal-and-noise-tools' );
	}
	$checked = $legs
		? sprintf( /* translators: %s: comma-separated legs. */ __( 'Checked: %s.', 'signal-and-noise-tools' ), implode( ', ', $legs ) )
		: __( 'Nothing could be checked.', 'signal-and-noise-tools' );
	if ( ! ( $anchored > 0 ) ) {
		$checked .= ' ' . __( 'No confirmed anchor yet, so there is no ledger record to read.', 'signal-and-noise-tools' );
	} elseif ( '' === $uid ) {
		$checked .= ' ' . __( 'This note carries no ledger UID, so no ledger record was located.', 'signal-and-noise-tools' );
	} elseif ( in_array( 'subject_kind_unresolved', $failures, true ) ) {
		$checked .= ' ' . __( 'The ledger record was not looked up: the subject kind could not be resolved.', 'signal-and-noise-tools' );
	}
	if ( ! $keys_ran ) {
		$checked .= ' ' . ( 'skipped' === $verdict
			? __( 'The key ids were not checked: no signing key is configured here.', 'signal-and-noise-tools' )
			: __( 'The key ids could not be read.', 'signal-and-noise-tools' ) );
	}
	$checked .= ' ' . __( 'The signature itself is verified by the public /verify page.', 'signal-and-noise-tools' );
	if ( $real ) {
		return array( 'post_id' => (int) $post->ID, 'tone' => 'danger', 'text' => sprintf( /* translators: %d: version. */ __( 'v%d does not hold.', 'signal-and-noise-tools' ), $version ), 'meta' => implode( '; ', array_map( $sentence, $failures ) ) . '. ' . $checked, 'checked_at' => $checked_at );
	}
	if ( $outages ) {
		return array( 'post_id' => (int) $post->ID, 'tone' => 'warning', 'text' => sprintf( /* translators: %d: version. */ __( 'v%d could not be fully checked.', 'signal-and-noise-tools' ), $version ), 'meta' => implode( '; ', array_map( $sentence, $outages ) ) . '. ' . $checked, 'checked_at' => $checked_at );
	}
	return array( 'post_id' => (int) $post->ID, 'tone' => 'success', 'text' => sprintf( /* translators: %d: version. */ __( 'v%d holds.', 'signal-and-noise-tools' ), $version ), 'meta' => $checked, 'checked_at' => $checked_at );
}
