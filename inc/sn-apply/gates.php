<?php
/**
 * Signal & Noise Tools — sn_apply gates 3 (mode capability) and 4
 * (idempotency). MCP consolidation session 6b.
 *
 * Gate 1 (fingerprint) and gate 2 (server-side validation) live in
 * inc/sn-apply/executors.php because they are per-change-type — this file
 * holds the two gates that are NOT per-type: capability is checked against
 * the calling IDENTITY, and idempotency is checked against a single store
 * keyed on the caller's idempotency_key, independent of what change.type
 * was requested.
 *
 * ── Gate 3: mode capability ──
 *
 * The rw door's own hardening
 * (kill switch, credential-split, rate limit, audit — inc/mcp/mcp-rw-guard.php,
 * inc/mcp/mcp-rw-audit.php) is DOOR-level and already gates every rw-door
 * tool call before this ability ever runs. Gate 3 is an ABILITY-level layer
 * on TOP of that: even a request that passed the door's credential-split
 * check may be capped to a narrower set of write modes than "publish".
 *
 * "Is this the owner's bound app password" reuses the SAME identity
 * primitives R1 (mcp-rw-guard.php) already established:
 * sn_mcp_rw_bound_uuid() (the door's bound credential) and
 * sn_mcp_rw_authenticated_app_password_uuid() (this request's credential).
 * CORRECTED 2026-09-11 (enforcement audit, Phase 1). This comment used to
 * say the two UUIDs were "ALWAYS equal for any request that reaches this
 * ability at all" because the door denied a mismatch first. That was true of
 * /signal-noise/v1/mcp-rw and FALSE of the native abilities run route
 * (POST /wp-abilities/v1/abilities/signal-noise/sn-apply/run), which
 * reaches this ability with any manage_options application password and
 * never passed through the door. For the life of that gap, THIS GATE was
 * the only thing holding a non-owner app password to mode "revision" — and
 * it held, because it reads the UUIDs itself rather than trusting the door.
 * The run route now carries the door's controls too
 * (sn_mcp_rw_guard_run_route() in mcp-rw-guard.php), so the two layers
 * agree again; but the lesson stands: check the identity here, never assume
 * a door ran. Acceptance test 5 exercises exactly this seam, by stubbing a
 * mismatched authenticated UUID against a real bound UUID — the case that
 * was live, not hypothetical.
 *
 * @package SignalNoiseTools
 * @since 10.40.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../mcp/mcp-rw-lock.php';

if ( ! defined( 'SN_APPLY_IDEMPOTENCY_OPTION' ) ) {
	define( 'SN_APPLY_IDEMPOTENCY_OPTION', 'snt_sn_apply_idempotency_log' );
}
if ( ! defined( 'SN_APPLY_IDEMPOTENCY_CAP' ) ) {
	// Bounded recent-applies store — mirrors inc/mcp/mcp-rw-audit.php's
	// SN_MCP_RW_AUDIT_CAP magnitude (a forensics/replay window, not a
	// permanent ledger).
	define( 'SN_APPLY_IDEMPOTENCY_CAP', 500 );
}
if ( ! defined( 'SN_APPLY_IDEMPOTENCY_BYTES' ) ) {
	// The rows' size, too: an answer carries a post's text before and after.
	define( 'SN_APPLY_IDEMPOTENCY_BYTES', 1048576 );
}
if ( ! defined( 'SN_APPLY_IDEMPOTENCY_RETENTION_DAYS' ) ) {
	define( 'SN_APPLY_IDEMPOTENCY_RETENTION_DAYS', 14 );
}
if ( ! defined( 'SN_APPLY_AUTOKEY_REPLAY_SECONDS' ) ) {
	// Ten minutes: what a retry after a timeout needs. Later, the same words are a new write.
	define( 'SN_APPLY_AUTOKEY_REPLAY_SECONDS', 600 );
}

/* ══════════════════════════════════════════════════════════════════════
 * Gate 3 — mode capability
 * ══════════════════════════════════════════════════════════════════════ */

/**
 * Is the CURRENT request authenticated as the rw door's bound owner
 * credential? Reuses inc/mcp/mcp-rw-guard.php's identity primitives —
 * never a parallel identity scheme.
 *
 * @return bool
 */
function snt_sn_apply_is_owner_credential() {
	if ( ! function_exists( 'sn_mcp_rw_bound_uuid' ) ) {
		return false;
	}
	$bound = (string) sn_mcp_rw_bound_uuid();
	$auth  = (string) sn_mcp_rw_authenticated_app_password_uuid();
	return '' !== $bound && '' !== $auth && hash_equals( $bound, $auth );
}

/**
 * The set of write modes the CURRENT calling identity is granted, before any
 * per-change-type mode-support restriction is applied (see
 * snt_sn_apply_mode_support() in inc/sn-apply/executors.php for that second,
 * independent restriction). Default: the owner's bound credential gets both
 * modes; every other identity gets 'revision' only — a routine credential
 * does not exist yet, so this default is a forward-looking floor, not dead code.
 *
 * @return string[]
 */
function snt_sn_apply_granted_modes() {
	$is_owner = snt_sn_apply_is_owner_credential();
	$default  = $is_owner ? array( 'revision', 'publish' ) : array( 'revision' );

	/**
	 * Filter the write modes granted to the CURRENT calling identity.
	 * Callbacks MUST NOT trust anything from the request itself (args,
	 * headers) as the identity signal — only server-resolved state
	 * (current_user_can(), the authenticated app-password UUID, an explicit
	 * routine-credential registry) is a legitimate input here.
	 *
	 * @param string[] $default  ['revision','publish'] for the owner's bound
	 *                           credential today; ['revision'] otherwise.
	 * @param bool     $is_owner Whether this request authenticated as the
	 *                           rw door's bound owner credential.
	 */
	return (array) apply_filters( 'sn_apply_granted_modes', $default, $is_owner );
}

/**
 * Gate 3: mode capability. Combines two INDEPENDENT restrictions —
 * (a) does the calling identity have this mode at all
 * (snt_sn_apply_granted_modes()), and (b) does this change TYPE even support
 * being staged as a revision at all (snt_sn_apply_mode_support(), which is a
 * structural property of the absorbed impl's write mechanism, not a
 * capability grant — see that function's docblock for the full matrix).
 * Both must hold for the gate to pass; the response distinguishes which one
 * failed via `reason`.
 *
 * @param string $type           One of SNT_SN_APPLY_CHANGE_TYPES.
 * @param string $requested_mode 'revision' or 'publish'.
 * @return array{passed:bool,granted_modes:string[],mode_supported:bool,reason:string|null}
 */
function snt_sn_apply_gate_capability( $type, $requested_mode ) {
	$granted = snt_sn_apply_granted_modes();
	$support = snt_sn_apply_mode_support( $type );
	$modes   = (array) ( $support['modes'] ?? array() );

	$identity_ok = in_array( $requested_mode, $granted, true );
	$type_ok     = in_array( $requested_mode, $modes, true );

	$reason = null;
	if ( ! $type_ok ) {
		$reason = (string) ( $support['reason'] ?? 'This change type cannot be represented in the requested mode.' );
	} elseif ( ! $identity_ok ) {
		$reason = 'The calling credential is not granted the "' . (string) $requested_mode . '" mode.';
	}

	return array(
		'passed'         => $identity_ok && $type_ok,
		'granted_modes'  => array_values( $granted ),
		'mode_supported' => $type_ok,
		'reason'         => $reason,
	);
}

/* ══════════════════════════════════════════════════════════════════════
 * Gate 4 — idempotency
 * ══════════════════════════════════════════════════════════════════════ */

/**
 * Get the idempotency blob, lazy-initializing if missing. Same lazy-init +
 * rows shape idiom as inc/mcp/mcp-rw-audit.php's sn_mcp_rw_audit_get_blob().
 *
 * @return array{rows:array<string,array{ts:int,result:mixed}>}|null Null when the database did not answer.
 */
function snt_sn_apply_idempotency_get_blob() {
	$blob = sn_mcp_rw_stored_log( SN_APPLY_IDEMPOTENCY_OPTION );
	if ( null !== $blob && ( ! isset( $blob['rows'] ) || ! is_array( $blob['rows'] ) ) ) {
		$blob = array( 'rows' => array() );
	}
	return $blob;
}

/**
 * Prune rows older than SN_APPLY_IDEMPOTENCY_RETENTION_DAYS, then keep the
 * most recent ones, as many as fit both SN_APPLY_IDEMPOTENCY_CAP rows and
 * SN_APPLY_IDEMPOTENCY_BYTES. The oldest go first, and the newest always
 * stays, whatever its size.
 *
 * @param array<string,array{ts:int,result:mixed}> $rows
 * @return array<string,array{ts:int,result:mixed}>
 */
function snt_sn_apply_idempotency_prune_rows( $rows ) {
	$cutoff = time() - SN_APPLY_IDEMPOTENCY_RETENTION_DAYS * DAY_IN_SECONDS;
	$rows   = array_filter( $rows, function( $row ) use ( $cutoff ) {
		return isset( $row['ts'] ) && (int) $row['ts'] >= $cutoff;
	} );
	uasort( $rows, function( $a, $b ) {
		return (int) ( $a['ts'] ?? 0 ) <=> (int) ( $b['ts'] ?? 0 );
	} );
	$kept  = 0;
	$bytes = 0;
	foreach ( array_reverse( $rows ) as $row ) {
		$bytes += strlen( serialize( $row ) );
		if ( $kept >= SN_APPLY_IDEMPOTENCY_CAP || ( $kept > 0 && $bytes > SN_APPLY_IDEMPOTENCY_BYTES ) ) {
			break;
		}
		++$kept;
	}
	return array_slice( $rows, -$kept, null, true );
}

/**
 * Canonical target identity for idempotency scoping. Derived from the RAW
 * request target (shape only — existence/validity is gate territory, and
 * this must be computable BEFORE target resolution, since the replay check
 * runs first): 'post:812' | 'attachment:400' | 'scope:provenance_anchors' |
 * 'new_post:<sha256>'. A batch canonicalizes each member and joins them
 * SORTED (a retry that lists the same targets in a different order is
 * still the same logical call). Anything unrecognizable canonicalizes to a
 * hash of its JSON so two different malformed shapes never collide.
 *
 * @param mixed $raw_target The request's `target` value (object or batch array).
 * @param array $change     The request's `change` object — needed ONLY for
 *                           target.new_post (session 6c): unlike every other
 *                           target shape, a new_post target carries no
 *                           existing identity to hash (the post doesn't
 *                           exist yet), so its canonical identity is
 *                           CONTENT-derived from change.payload.title +
 *                           change.payload.content instead — 'new_post:' .
 *                           sha256(title|content). An identical retry
 *                           (same key, same title+content) replays; a
 *                           genuinely different draft (different title or
 *                           content) derives a different hash and is a
 *                           fresh execution even under the SAME
 *                           idempotency_key — deliberately looser than the
 *                           other 8 types' identity (which is the TARGET's
 *                           own identity, independent of payload), because
 *                           for a create there is no target identity yet
 *                           except what the caller is proposing to create.
 *                           Optional and defaults to an empty array so
 *                           every pre-6c call site (and this function's own
 *                           batch recursion) keeps working unchanged for
 *                           every other target shape.
 * Priority caveat (review, v10.40.0): a malformed target carrying BOTH
 * post_id and attachment_id canonicalizes as post:N (fixed priority order,
 * deterministic every call) even for a change type that resolves against
 * attachment_id. The write itself is unaffected — resolve_target() is
 * type-aware — the only consequence is idempotency scoping under a shape
 * no legitimate caller sends.
 *
 * @return string
 */
function snt_sn_apply_canonical_target( $raw_target, array $change = array() ) {
	if ( is_array( $raw_target ) && array_is_list( $raw_target ) ) {
		$members = array_map( function( $member ) use ( $change ) {
			return snt_sn_apply_canonical_target( $member, $change );
		}, $raw_target );
		sort( $members, SORT_STRING );
		return 'batch:' . implode( ',', $members );
	}
	$t = is_array( $raw_target ) ? $raw_target : array();
	if ( isset( $t['post_id'] ) && (int) $t['post_id'] > 0 ) {
		return 'post:' . (int) $t['post_id'];
	}
	if ( isset( $t['attachment_id'] ) && (int) $t['attachment_id'] > 0 ) {
		return 'attachment:' . (int) $t['attachment_id'];
	}
	if ( isset( $t['scope'] ) && '' !== (string) $t['scope'] ) {
		return 'scope:' . (string) $t['scope'];
	}
	if ( true === ( $t['new_post'] ?? null ) ) {
		$payload = (array) ( $change['payload'] ?? array() );
		$title   = (string) ( $payload['title'] ?? '' );
		$content = (string) ( $payload['content'] ?? '' );
		return 'new_post:' . hash( 'sha256', $title . '|' . $content );
	}
	return 'unknown:' . md5( (string) wp_json_encode( $t ) );
}

/**
 * The store key for a caller-supplied idempotency_key, SCOPED TO THE TARGET
 * (adversarial review HIGH, v10.40.0): a reused key on a DIFFERENT target
 * derives a different store key and is therefore simply a fresh execution.
 * This preserves the spec's intent — idempotency protects the RETRY of the
 * same logical call (same key, same target), never a cross-target dedupe.
 * The first cut hashed only the key ('sn_apply|'.$key), so a routine
 * reusing 'batch-item-1' across post 812 then post 907 got 812's stored
 * response (applied:true, 812's revision_id/rollback) replayed for the 907
 * call, with 907 never touched and nothing signaling the mismatch.
 * Hashed (never the raw caller strings as the array key) so an arbitrarily
 * long/malformed key can't bloat the option's key-space.
 *
 * @param string $idempotency_key
 * @param string $canonical_target From snt_sn_apply_canonical_target().
 * @return string
 */
function snt_sn_apply_idempotency_store_key( $idempotency_key, $canonical_target ) {
	return hash( 'sha256', 'sn_apply|' . (string) $idempotency_key . '|' . (string) $canonical_target );
}

/**
 * The change types EXCLUDED from auto-key derivation (v11.5.0) — and the
 * burden of proof each carries. An identical repeat of these is a
 * LEGITIMATE new call, not a retry:
 *
 * - og_card: regenerates a PNG from current state; calling it twice with
 *   identical params is how a card is force-refreshed after a template or
 *   palette change. Deduping it would silently suppress the second render.
 * - anchor_sweep: dispatches a live HTTP sweep to the provenance Worker;
 *   re-sweeping with identical params is routine operations.
 *
 * Neither type writes a post body, so an accidental double-fire cannot
 * produce the duplicated-text corruption class the 2026-08-14 audit was
 * hunting — the exclusion trades replay protection they don't need for
 * repeats they do.
 *
 * DELIBERATELY A VALUE-PINNED LIST (tests/sn-apply-idempotency-autokey.php):
 * a new change type added to SNT_SN_APPLY_CHANGE_TYPES is auto-protected
 * the moment it exists — classification fails closed INTO protection —
 * and extending THIS list is a reviewed edit that must argue its case in
 * this docblock and move the pin.
 *
 * @since 11.5.0
 * @return string[]
 */
function snt_sn_apply_autokey_excluded_types() {
	return array( 'og_card', 'anchor_sweep' );
}

/**
 * The effective idempotency key for a call (v11.5.0): the caller's own key
 * when supplied, a server-derived auto-key for keyless MUTATING calls, and
 * '' (no protection, matching pre-11.5.0 behavior) only for dry runs and
 * the excluded side-effect types.
 *
 * WHY (2026-08-14 reinsertion audit): gate 4 was entirely opt-in — an MCP
 * client whose response timed out and which retried WITHOUT a key got zero
 * replay protection, and every change type was safe only "by accident" via
 * gate-1 fingerprint side effects (content_hash changes after a successful
 * write, so the stale retry 409s). That accidental safety is a property of
 * the CURRENT fingerprint schemes, not a designed invariant; this function
 * makes the invariant real: identical keyless retries dedupe on a hash of
 * the call's own logical identity. A retry comes soon, so an automatic key's
 * answer is replayed for SN_APPLY_AUTOKEY_REPLAY_SECONDS. After that the same
 * call is a new write: the text may have been changed back in between.
 *
 * The derivation folds in mode and the change's type/fingerprint/payload
 * plus the canonical target: any difference in WHAT is being done derives a
 * different key and executes fresh — only the byte-identical retry replays.
 * (A retry that re-serializes its payload in a different key order derives
 * a different key and falls back to the pre-11.5.0 posture: executed, and
 * caught by gate 1's stale fingerprint. Fail-open to the old behavior,
 * never a wrong replay.)
 *
 * Dry runs derive no key: previews never consult nor write the store (the
 * REJECT #10 rule in inc/abilities-sn-apply.php), and repeating one is
 * harmless by construction.
 *
 * @since 11.5.0
 * @param string $caller_key       The caller-supplied idempotency_key ('' if none).
 * @param string $type             change.type.
 * @param string $mode             'revision' | 'publish'.
 * @param bool   $dry_run          The call's dry_run flag.
 * @param array  $change           The full change object (fingerprint + payload read).
 * @param string $canonical_target From snt_sn_apply_canonical_target().
 * @return string The key to use for gate 4 and the record step; '' = none.
 */
function snt_sn_apply_effective_idempotency_key( $caller_key, $type, $mode, $dry_run, $change, $canonical_target ) {
	$caller_key = (string) $caller_key;
	if ( '' !== $caller_key ) {
		return $caller_key; // The caller's contract is unchanged, excluded types included.
	}
	if ( $dry_run ) {
		return '';
	}
	if ( in_array( (string) $type, snt_sn_apply_autokey_excluded_types(), true ) ) {
		return '';
	}
	$change = (array) $change;
	return 'auto:' . hash(
		'sha256',
		(string) $canonical_target
		. '|' . (string) $type
		. '|' . (string) $mode
		. '|' . (string) ( $change['fingerprint'] ?? '' )
		. '|' . (string) wp_json_encode( (array) ( $change['payload'] ?? array() ) )
	);
}

/**
 * Whether a stored answer no longer covers a repeat of its call. Only the
 * answer of an automatic key runs out; one under a caller's own key stands as
 * long as it is kept.
 *
 * @param string $idempotency_key
 * @param array  $row A stored row; `ts` is when its call was answered.
 * @return bool
 */
function snt_sn_apply_idempotency_row_is_over( $idempotency_key, array $row ) {
	return 1 === preg_match( '/^auto:[0-9a-f]{64}$/D', (string) $idempotency_key )
		&& time() - (int) ( $row['ts'] ?? 0 ) > SN_APPLY_AUTOKEY_REPLAY_SECONDS;
}

/**
 * Gate 4: idempotency. Looks up (key, target) — never writes here (the
 * write happens once, in snt_sn_apply_idempotency_record(), only after
 * every gate has passed AND the call actually executed, dry-run or not).
 *
 * Belt-and-braces (review HIGH, layer 2): each stored row also records the
 * canonical target it was executed against; a row whose stored target
 * doesn't match the requested one — impossible under the current key
 * derivation, but a defense against any FUTURE key-derivation change
 * reintroducing cross-target collisions — is reported as a mismatch, never
 * replayed. The caller turns that into a 409 refusal naming both targets.
 *
 * @param string $idempotency_key
 * @param string $canonical_target From snt_sn_apply_canonical_target().
 * @return array{passed:bool,first_seen:int|null,replay:array|null,target_mismatch:array{stored:string,requested:string}|null}
 *         `replay` is the FULL stored response array when this (key, target)
 *         was seen before — the caller (inc/abilities-sn-apply.php) returns
 *         it verbatim (with `replayed:true` stamped on) instead of
 *         re-executing.
 */
function snt_sn_apply_gate_idempotency( $idempotency_key, $canonical_target = '' ) {
	$idempotency_key  = (string) $idempotency_key;
	$canonical_target = (string) $canonical_target;
	if ( '' === $idempotency_key ) {
		// No key supplied — nothing to dedupe against; always a fresh call.
		return array( 'passed' => true, 'first_seen' => null, 'replay' => null, 'target_mismatch' => null );
	}

	$blob = snt_sn_apply_idempotency_get_blob();
	$key  = snt_sn_apply_idempotency_store_key( $idempotency_key, $canonical_target );

	if ( isset( $blob['rows'][ $key ] ) && ! snt_sn_apply_idempotency_row_is_over( $idempotency_key, (array) $blob['rows'][ $key ] ) ) {
		$row           = $blob['rows'][ $key ];
		$stored_target = (string) ( $row['target'] ?? '' );
		if ( '' !== $stored_target && $stored_target !== $canonical_target ) {
			return array(
				'passed'          => false,
				'first_seen'      => (int) ( $row['ts'] ?? 0 ),
				'replay'          => null,
				'target_mismatch' => array( 'stored' => $stored_target, 'requested' => $canonical_target ),
			);
		}
		return array(
			'passed'          => true,
			'first_seen'      => (int) ( $row['ts'] ?? 0 ),
			'replay'          => is_array( $row['result'] ?? null ) ? $row['result'] : null,
			'target_mismatch' => null,
		);
	}

	return array( 'passed' => true, 'first_seen' => null, 'replay' => null, 'target_mismatch' => null );
}

/**
 * Record a NEW (idempotency_key, target) -> response mapping. Called once
 * per genuinely executed call (dry-run included, per the spec: "the
 * interesting evidence is usually what it tried to do") — never called
 * again for a pair already present (that would defeat the whole point: a
 * replay must return the FIRST result), unless its answer is over
 * (snt_sn_apply_idempotency_row_is_over()): then this write's answer takes its place.
 *
 * @param string $idempotency_key
 * @param string $canonical_target From snt_sn_apply_canonical_target().
 * @param array  $response The full response this call is about to return.
 * @return void
 */
function snt_sn_apply_idempotency_record( $idempotency_key, $canonical_target, array $response ) {
	$idempotency_key  = (string) $idempotency_key;
	$canonical_target = (string) $canonical_target;
	if ( '' === $idempotency_key ) {
		return;
	}

	$key = snt_sn_apply_idempotency_store_key( $idempotency_key, $canonical_target );
	$row = array( 'ts' => time(), 'target' => $canonical_target, 'result' => $response );

	// Calls that arrive together take turns on the stored log: each waits up to
	// five seconds for the one before it, then goes on.
	sn_mcp_rw_alone(
		SN_APPLY_IDEMPOTENCY_OPTION,
		'options',
		static function () use ( $key, $row, $idempotency_key ) {
			$blob = snt_sn_apply_idempotency_get_blob();
			if ( null === $blob || ( isset( $blob['rows'][ $key ] ) && ! snt_sn_apply_idempotency_row_is_over( $idempotency_key, (array) $blob['rows'][ $key ] ) ) ) {
				// Unread, the log stays as it is stored. And the first answer stands: a replay returns it, whatever ran after it.
				return;
			}
			$blob['rows'][ $key ] = $row;
			$blob['rows']         = snt_sn_apply_idempotency_prune_rows( $blob['rows'] );
			update_option( SN_APPLY_IDEMPOTENCY_OPTION, $blob, false );
		}
	);
}
