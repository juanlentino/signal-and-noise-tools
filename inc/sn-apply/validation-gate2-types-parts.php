<?php
/**
 * Signal & Noise Tools: sn_apply gates 1 and 2, the gate 2 check of dismiss.
 *
 * Split from inc/sn-apply/validation.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gate 2 for `dismiss`.
 *
 * THE CONTRACT IS THE ABILITY'S, NOT THE TOOL'S. dismiss-candidate
 * (inc/abilities-dismiss.php) requires surface + post_id + block_fingerprint +
 * candidate_type. It does NOT take sn-scan's candidate_id — an earlier design
 * assumed it did, and assumed the candidate_id was therefore the staleness
 * binding. Both were wrong; the payload mirrors the real input_schema.
 *
 * THE SURFACE ENUM IS EXACTLY THREE. sn-scan has NINE scan_types, so six of
 * them have no dismissal store at all (sn-scan's own description says so). A
 * surface with no store must refuse BY NAME: a silent no-op would report a
 * dismissal that was never recorded, and the caller would keep re-seeing the
 * candidate with no way to tell why.
 *
 * @since 13.47.0
 * @param array $change
 * @return array|WP_Error
 */
function snt_sn_apply_gate2_dismiss( $change ) {
	$payload  = isset( $change['payload'] ) && is_array( $change['payload'] ) ? $change['payload'] : array();
	$findings = array();
	$identity = 'dismiss|' . substr( (string) ( $payload['block_fingerprint'] ?? '' ), 0, 64 );

	foreach ( array( 'surface', 'block_fingerprint', 'candidate_type' ) as $key ) {
		$name   = (string) ( $payload[ $key ] ?? '' );
		$length = strlen( $name );
		if ( preg_match( '/[^A-Za-z0-9_-]/', $name ) ) { // the pattern it declares, as a scan writes these names.
			/* translators: %s: the payload key. */
			$findings[] = snt_sn_validate_finding( 'dismiss', 'payload_shape', 'error', sprintf( __( 'dismiss: payload.%s holds something other than letters, digits, _ and -.', 'signal-and-noise-tools' ), $key ), null, null, array(), $identity );
		}
		if ( $length > 64 ) { // the limit signal-noise/dismiss-candidate declares.
			/* translators: %s: the payload key that is too long. */
			$findings[] = snt_sn_validate_finding( 'dismiss', 'payload_length', 'error', sprintf( __( 'dismiss: payload.%s is longer than 64 characters.', 'signal-and-noise-tools' ), $key ), $length, 64, array(), $identity );
		}
		if ( 0 === $length ) {
			$findings[] = snt_sn_validate_finding(
				'dismiss',
				'payload_complete',
				'error',
				sprintf(
					/* translators: %s: the missing payload key. */
					__( 'dismiss requires payload.%s.', 'signal-and-noise-tools' ),
					$key
				),
				null,
				$key,
				array(),
				$identity
			);
		}
	}

	// THE SURFACE ENUM IS EXACTLY THREE, while sn-scan has NINE scan_types — so
	// six of them have no dismissal store at all (sn-scan's own description says
	// so). Refuse BY NAME: a silent no-op would report a dismissal that was
	// never recorded, and the caller would keep re-seeing the candidate with no
	// way to tell why.
	$surfaces = array( 'block-migrations', 'pattern-adoption', 'corpus-integrity' );
	$surface  = (string) ( $payload['surface'] ?? '' );
	if ( '' !== $surface && ! in_array( $surface, $surfaces, true ) ) {
		$findings[] = snt_sn_validate_finding(
			'dismiss',
			'surface_has_store',
			'error',
			sprintf(
				/* translators: 1: the requested surface, 2: the surfaces that have a store. */
				__( 'No dismissal store exists for surface "%1$s". Dismissible surfaces are: %2$s.', 'signal-and-noise-tools' ),
				$surface,
				implode( ', ', $surfaces )
			),
			$surface,
			implode( ', ', $surfaces ),
			array(),
			$identity
		);
	}

	$kind    = (string) ( $payload['candidate_type'] ?? '' );
	$refused = 'corpus-integrity' === $surface && '' !== $kind && function_exists( 'snt_corpus_integrity_check_refusal' ) ? snt_corpus_integrity_check_refusal( $kind ) : null;
	return snt_sn_apply_gate2_add_refusal( array( 'passed' => empty( $findings ), 'findings' => $findings ), 'dismiss', $refused );
}

