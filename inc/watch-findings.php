<?php
/**
 * Signal & Noise Tools: the finding an agent stores against a ripe watch.
 *
 * One finding per watch, kept only while it is about the watch's current
 * state (the key in inc/watch-remedies.php, which loads this file), and the
 * forms it is printed in: lines for the morning brief, one line for the
 * Systems card and the Attention queue. Nothing here changes a watch.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One option, not autoloaded: watch id => { key, text, recommend, at }. */
const SNT_WATCH_FINDINGS_OPT = 'sn_watch_findings';

/** The caps on a stored finding, in characters. */
const SNT_WATCH_FINDING_TEXT_MAX      = 2000;
const SNT_WATCH_FINDING_RECOMMEND_MAX = 300;

/**
 * Store an agent's finding for one watch state. Plain text only, capped. One
 * finding per watch: a newer one replaces it.
 *
 * @param string $id        Watch id.
 * @param string $key       The state key the finding is about.
 * @param string $text      What was found.
 * @param string $recommend The one recommended action, or ''.
 * @return array{key:string,text:string,recommend:string,at:int}
 */
function snt_watch_finding_set( $id, $key, $text, $recommend = '' ) {
	$all = get_option( SNT_WATCH_FINDINGS_OPT, array() );
	$all = is_array( $all ) ? $all : array();
	$row = array(
		'key'       => (string) $key,
		'text'      => mb_substr( sanitize_textarea_field( (string) $text ), 0, SNT_WATCH_FINDING_TEXT_MAX ),
		'recommend' => mb_substr( sanitize_text_field( (string) $recommend ), 0, SNT_WATCH_FINDING_RECOMMEND_MAX ),
		'at'        => time(),
	);
	$all[ (string) $id ] = $row;
	update_option( SNT_WATCH_FINDINGS_OPT, $all, false );
	return $row;
}

/**
 * The finding for a ripe watch, only while it is about the watch's current
 * state. A finding written for a state that has since changed is stale and
 * reads null: old advice under new facts is worse than none.
 *
 * @param array $row A ripe watch row.
 * @return array{text:string,recommend:string,at:int}|null
 */
function snt_watch_finding( array $row ) {
	$all = get_option( SNT_WATCH_FINDINGS_OPT, array() );
	$f   = is_array( $all ) ? ( $all[ (string) ( $row['id'] ?? '' ) ] ?? null ) : null;
	if ( ! is_array( $f ) || '' === (string) ( $f['text'] ?? '' ) || ! hash_equals( snt_watch_state_key( $row ), (string) ( $f['key'] ?? '' ) ) ) {
		return null;
	}
	return array( 'text' => (string) $f['text'], 'recommend' => (string) ( $f['recommend'] ?? '' ), 'at' => (int) ( $f['at'] ?? 0 ) );
}

/** The longest one-line finding, in characters, before it is cut. */
const SNT_WATCH_FINDING_SHORT_MAX = 200;

/**
 * A ripe watch's current finding as one line for a card or a list row: marked
 * AI and dated, the recommendation when there is one, else the start of the
 * text. '' when there is none for this state.
 *
 * @param array $row A ripe watch row.
 * @return string
 */
function snt_watch_finding_short( array $row ) {
	$f = snt_watch_finding( $row );
	if ( null === $f ) {
		return '';
	}
	$say = '' !== $f['recommend'] ? $f['recommend'] : $f['text'];
	if ( mb_strlen( $say ) > SNT_WATCH_FINDING_SHORT_MAX ) {
		$say = rtrim( mb_substr( $say, 0, SNT_WATCH_FINDING_SHORT_MAX ) ) . '...';
	}
	return 'AI, ' . gmdate( 'M j', $f['at'] ) . ': ' . $say;
}

/**
 * A finding as lines for the morning brief: the text, said to be AI-written
 * and dated, then the recommendation. PURE.
 *
 * @param array|null $finding From snt_watch_finding().
 * @return array<int,string>
 */
function snt_watch_finding_lines( $finding ) {
	if ( ! is_array( $finding ) || '' === (string) ( $finding['text'] ?? '' ) ) {
		return array();
	}
	$lines = array( 'AI finding, ' . gmdate( 'M j', (int) ( $finding['at'] ?? 0 ) ) . ': ' . (string) $finding['text'] );
	if ( '' !== (string) ( $finding['recommend'] ?? '' ) ) {
		$lines[] = 'Recommended: ' . (string) $finding['recommend'];
	}
	return $lines;
}
