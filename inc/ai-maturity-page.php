<?php
/**
 * Signal & Noise — the AI-maturity explainer ([sn_ai_maturity]).
 * The "how AI participates here" public case-study: the six-layer walk (spec →
 * generate → check → review → mark → bound), the honesty principles, and a
 * coverage map, drawn by sn_maturity_page() (inc/maturity-page.php). STATIC by
 * design: no live counts, no per-reader data.
 *
 * SECURITY CONTRACT (test-enforced in tests/ai-maturity-page.php): this page
 * describes the MODEL, never the LEVERS. No option names, no wp-config
 * constants, no endpoint paths, no tool slugs, no meta keys, no throttle
 * numbers, no allowlist counts appear in any rendered format — the fixture
 * asserts their absence, so a future edit that leaks one reds CI.
 *
 * The scope map uses the 'never' status, because "Note bodies: never" is a
 * commitment, not a roadmap gap, and the page should be able to say so.
 *
 * @package SignalNoiseTools @since 10.10.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/maturity-page.php'; // sn_maturity_page(): the markup and the stylesheet.

/**
 * The layer rows: slug → [label, question, engine], in walk order. Every
 * engine claim is verifiable against shipped behavior; none names a lever.
 * @return array<string,array{0:string,1:string,2:string}>
 */
function sn_ai_maturity_layers() {
	return array(
		'spec'     => array( __( 'Spec', 'signal-and-noise-tools' ), __( 'What is the voice?', 'signal-and-noise-tools' ), __( 'A written register spec every AI surface must satisfy: the excerpt reads as the opening of the argument, never a summary about it; a banned list of machine tells; per-surface length and form rules, anchored by a verbatim example of the target register', 'signal-and-noise-tools' ) ),
		'generate' => array( __( 'Generate', 'signal-and-noise-tools' ), __( 'Who drafts?', 'signal-and-noise-tools' ), __( 'Models draft the surfaces around the work, from instructions that carry the spec itself - so the register is encoded where the words are made, not corrected after the fact', 'signal-and-noise-tools' ) ),
		'check'    => array( __( 'Check', 'signal-and-noise-tools' ), __( 'What catches drift?', 'signal-and-noise-tools' ), __( 'A mechanical pass over every draft: lengths, sentence caps, banned phrases, repeated openers. A draft that fails form never spends a person\'s attention', 'signal-and-noise-tools' ) ),
		'review'   => array( __( 'Review', 'signal-and-noise-tools' ), __( 'Who decides?', 'signal-and-noise-tools' ), __( 'A person reads the drafts and decides. Approved text is applied verbatim through a write path that records a revision, and anything over a limit is rejected whole rather than trimmed to fit', 'signal-and-noise-tools' ) ),
		'mark'     => array( __( 'Mark', 'signal-and-noise-tools' ), __( 'What tracks the unreviewed?', 'signal-and-noise-tools' ), __( 'No model text reaches a published English field on its own: a draft waits in the editor until a person applies it. A model translates the notes and some of the pages into Spanish, and each of those says so. It also translates short texts, such as the description of a tag, which do not say so. The fields an earlier publish-time fill had left marked unreviewed were each reviewed by a person before that fill was retired', 'signal-and-noise-tools' ) ),
		'bound'    => array( __( 'Bound', 'signal-and-noise-tools' ), __( 'What can an agent touch?', 'signal-and-noise-tools' ), __( 'AI agents reach the site only through authenticated, allowlisted access that is logged and rate limited. Reads and writes are kept apart.', 'signal-and-noise-tools' ) ),
	);
}

/**
 * The coverage map: slug → [label, status], statuses whitelisted
 * live|planned|never. THE EXPANSION SEAM: future AI surfaces flip a status
 * through the `sn_ai_maturity_scope` filter instead of re-coding markup.
 * 'never' is a commitment and should only ever move by deliberate owner edit.
 * @return array<string,array{0:string,1:string}>
 */
function sn_ai_maturity_scope() {
	$scope = array(
		'metadata'   => array( __( 'Excerpts & SEO surfaces', 'signal-and-noise-tools' ), 'live' ),
		'alt'        => array( __( 'Image alt text', 'signal-and-noise-tools' ), 'live' ),
		'links'      => array( __( 'Internal link suggestions', 'signal-and-noise-tools' ), 'live' ),
		'tags'       => array( __( 'Tag suggestions', 'signal-and-noise-tools' ), 'live' ),
		// v10.54.0's sentence_replace: an AI may PROPOSE a sentence-scale
		// edit, staged as a revision behind four server-side gates; only a
		// person's acceptance makes it live. The drafting commitment below
		// is untouched — proposing a bounded edit to existing prose is not
		// drafting the work.
		'body_edits' => array( __( 'Sentence-level edit proposals (staged, human-accepted)', 'signal-and-noise-tools' ), 'live' ),
		'ranking'    => array( __( 'Relevance ranking & similarity', 'signal-and-noise-tools' ), 'never' ),
		'bodies'     => array( __( 'Original note bodies (drafting them)', 'signal-and-noise-tools' ), 'never' ),
	);
	return apply_filters( 'sn_ai_maturity_scope', $scope );
}

/**
 * The honesty principles: eight, each verifiable against shipped behavior.
 * Raw strings; escaped at the point of build.
 * @return string[]
 */
function sn_ai_maturity_principles() {
	return array(
		__( 'AI drafts the surfaces around the work, never the work itself: it may propose a sentence-level edit, but nothing reaches a published English body except through a staged revision a person accepts.', 'signal-and-noise-tools' ),
		__( 'A person decides. No model text reaches a published English field until a person applies it. A model translates the notes and some of the pages into Spanish, and each of those says so.', 'signal-and-noise-tools' ),
		__( 'Voice is enforced by a written spec and a mechanical check, not by taste on the day.', 'signal-and-noise-tools' ),
		__( 'A blocklist alone just relocates the machine tell, so the spec encodes the wanted behavior first and bans second.', 'signal-and-noise-tools' ),
		__( 'Reviewed text is never silently altered: anything over a limit is rejected whole, never trimmed to fit.', 'signal-and-noise-tools' ),
		__( 'Agents get the smallest door that does the job: reads and writes are split, and every write is bounded and audited, with a revision to walk back.', 'signal-and-noise-tools' ),
		__( 'Agent access can be switched off instantly, server-side.', 'signal-and-noise-tools' ),
		__( 'What AI may not touch is a decision, not an accident: destructive operations and site-structure levers sit outside agent reach by construction.', 'signal-and-noise-tools' ),
		// 2026-08-14: arrived here by GRADUATION, not by authoring. This was a
		// done row on the hub roadmap board; the done column has a ceiling that
		// forces the oldest shipped rows onto their family page, and this claim
		// was the one that could make the move without being lost — a written
		// document survives the board, whereas a mechanism with no document to
		// point at would have simply vanished with its row. Stated as a
		// standing commitment rather than a past event, because the model is
		// re-argued for each new surface rather than written once.
		//
		// Bound by this file's SECURITY CONTRACT like every other principle:
		// it names the PRACTICE, never a gate, a path, or a residual — the
		// threat model itself is not a public document, and a principle that
		// enumerated what it found would defeat the point of having one.
		__( 'No agent surface ships without a written threat review first.', 'signal-and-noise-tools' ),
	);
}

/**
 * [sn_ai_maturity format="full|table|principles|scope|compact"], drawn by sn_maturity_page().
 *
 * @param array|string $atts Shortcode attributes (core passes '' when bare).
 * @return string
 */
function sn_ai_maturity_shortcode( $atts = array() ) {
	return sn_maturity_page(
		'sn_ai_maturity',
		$atts,
		'sn-ai-maturity',
		array(
			'title'       => __( 'How AI participates in making this site', 'signal-and-noise-tools' ),
			'intro'       => __( 'Six layers, from a written voice spec to bounded agent access. Generators draft the surfaces around the work, a mechanical check and a human decision settle what stands in English, and agents reach the site only through doors built to be narrow.', 'signal-and-noise-tools' ),
			'rows'        => sn_ai_maturity_layers(),
			'principles'  => sn_ai_maturity_principles(),
			'compact'     => __( 'Every AI-drafted surface must satisfy a written voice spec and a mechanical check, and a person decides whether it stands. The work itself stays human.', 'signal-and-noise-tools' ),
			'scope_title' => __( 'Where AI is allowed', 'signal-and-noise-tools' ),
			'scope'       => 'sn_ai_maturity_scope',
		)
	);
}
add_shortcode( 'sn_ai_maturity', 'sn_ai_maturity_shortcode' );
