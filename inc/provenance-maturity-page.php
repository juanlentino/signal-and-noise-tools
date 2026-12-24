<?php
/**
 * Signal & Noise — the provenance-maturity explainer ([sn_provenance_maturity]).
 * The "how provenance works" public case-study: the four-layer walk (canonical →
 * signed → anchored → verifiable), the honesty principles, and a coverage map,
 * drawn by sn_maturity_page() (inc/maturity-page.php). STATIC by design: no live
 * counts, no per-reader data — so it publishes on a public page as the portfolio
 * artifact. The coverage map is the expansion seam: sn_prov_maturity_scope()
 * runs through the `sn_prov_maturity_scope` filter, so the planned site-provenance
 * arcs (Pages, Media — see the 2026-07-29 design spec) flip a status flag instead
 * of re-coding markup.
 * @package SignalNoiseTools @since 10.5.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/maturity-page.php'; // sn_maturity_page(): the markup and the stylesheet.

/**
 * The layer rows: slug → [label, question, engine], in walk order. Every engine
 * claim is verifiable against the shipped modules (provenance-core / -did /
 * -webhook / -verify) and the CHANGELOG.
 * @return array<string,array{0:string,1:string,2:string}>
 */
function sn_prov_maturity_layers() {
	return array(
		'canonical'  => array( __( 'Canonical', 'signal-and-noise-tools' ), __( 'What exactly is signed?', 'signal-and-noise-tools' ), __( 'Deterministic normalization (sn-normalize, versioned per record, currently v2, which also signs the text carried in the theme\'s dynamic-block attributes) of the published text into canonical JSON (recursively sorted keys, stable bytes), hashed with SHA-256; the same bytes any independent implementation can rebuild', 'signal-and-noise-tools' ) ),
		'signed'     => array( __( 'Signed', 'signal-and-noise-tools' ), __( 'Who vouches for it?', 'signal-and-noise-tools' ), __( 'An Ed25519 signature over those exact bytes, the public key published as did:web and pinned off-site by an external key mirror and a DNS record - trust that leaves the site. The key mirror publishes history, not just the current key: retired keys stay listed inside dated validity windows so signatures made under them still verify, and the next key is committed by hash before it is ever used', 'signal-and-noise-tools' ) ),
		'anchored'   => array( __( 'Anchored', 'signal-and-noise-tools' ), __( 'When did it exist?', 'signal-and-noise-tools' ), __( 'OpenTimestamps commits each version hash into Bitcoin, and every edit appends a new version to a public git ledger - a chain that records what changed and when', 'signal-and-noise-tools' ) ),
		'verifiable' => array( __( 'Verifiable', 'signal-and-noise-tools' ), __( 'Can a reader check?', 'signal-and-noise-tools' ), __( 'A verifier at /verify runs in the reader\'s own browser (WebCrypto) and settles four plain-language verdicts - signature, content hash, live match, Bitcoin anchor - with no trust in this server', 'signal-and-noise-tools' ) ),
	);
}

/**
 * The coverage map: slug → [label, status], statuses whitelisted live|planned.
 * THE EXPANSION SEAM: the site-provenance arcs (Pages, then Media) ship their
 * page-facing story by filtering a status to 'live' — the markup never changes.
 * @return array<string,array{0:string,1:string}>
 */
function sn_prov_maturity_scope() {
	// Planned rows (Pages, Media) moved to the hub-wide [sn_maturity_roadmap]
	// — the per-page scope shows what is anchored TODAY; the roadmap owns the
	// future tense. The seam still accepts 'planned' rows via the filter for
	// the release that flips one live.
	$scope = array(
		'notes' => array( __( 'Notes', 'signal-and-noise-tools' ), 'live' ),
	);
	return apply_filters( 'sn_prov_maturity_scope', $scope );
}

/**
 * The honesty principles: eight, each verifiable against shipped behavior.
 * Raw strings; escaped at the point of build.
 * @return string[]
 */
function sn_prov_maturity_principles() {
	return array(
		__( 'Provenance proves integrity and time, never truth - a signed mistake is still a mistake, provably mine and provably dated.', 'signal-and-noise-tools' ),
		__( 'Verification runs in the reader\'s browser, never on this server - a site vouching for itself proves nothing.', 'signal-and-noise-tools' ),
		__( 'Key trust leaves the site: the public key is pinned by an external mirror and a DNS record, so a quietly swapped key is catchable.', 'signal-and-noise-tools' ),
		__( 'Every version is kept: edits append to the chain, never overwrite it.', 'signal-and-noise-tools' ),
		__( 'Network failure never impersonates cryptographic failure: an unreachable check reads unreachable, never failed.', 'signal-and-noise-tools' ),
		__( 'Unpublished and password-protected content never reaches the ledger, the credential, or the card.', 'signal-and-noise-tools' ),
		__( 'The Bitcoin anchor walk names itself honestly: an attestation across independent sources, not an inclusion proof.', 'signal-and-noise-tools' ),
		__( 'No certificate authority, no annual ritual: trust is open keys plus Bitcoin, both inspectable by anyone.', 'signal-and-noise-tools' ),
	);
}

/**
 * [sn_provenance_maturity format="full|table|principles|scope|compact"], drawn by sn_maturity_page().
 *
 * @param array|string $atts Shortcode attributes (core passes '' when bare).
 * @return string
 */
function sn_prov_maturity_shortcode( $atts = array() ) {
	return sn_maturity_page(
		'sn_provenance_maturity',
		$atts,
		'sn-prov-maturity',
		array(
			'title'       => __( 'How content provenance works', 'signal-and-noise-tools' ),
			'intro'       => __( 'Four layers, each answering one question. Everything is deterministic - normalization, signing, anchoring - and the final judgment belongs to the reader: verification happens client-side, in your browser, against keys and anchors that live outside this site.', 'signal-and-noise-tools' ),
			'rows'        => sn_prov_maturity_layers(),
			'principles'  => sn_prov_maturity_principles(),
			'compact'     => __( 'Every published Note is canonicalized, signed, Bitcoin-anchored, and verifiable in your own browser - provenance honest by construction.', 'signal-and-noise-tools' ),
			'scope_title' => __( 'Coverage', 'signal-and-noise-tools' ),
			'scope'       => 'sn_prov_maturity_scope',
		)
	);
}
add_shortcode( 'sn_provenance_maturity', 'sn_prov_maturity_shortcode' );
