<?php
/**
 * Signal & Noise Tools: signal-noise/watch-finding-set, the one write an
 * agent has on a watch.
 *
 * An agent that investigated a ripe watch stores what it found: text and one
 * recommended action, against the watch's current state key
 * (inc/watch-remedies.php). The morning brief and signal-noise/watches show
 * it. It changes no watch, clears none and lifts no hold: acting on a finding
 * is the owner's, or a fixed rule's.
 *
 * Write door only (inc/mcp/mcp-capabilities.php). Not on the remote door.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_abilities_api_init',
	static function () {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'signal-noise/watch-finding-set',
			array(
				'label'               => __( 'Watch finding set', 'signal-and-noise-tools' ),
				'description'         => __( 'Store what you found about one ripe watch: `text` (plain text, at most 2000 characters) and an optional `recommend`, the one action you recommend (at most 300). `id` and `key` come from signal-noise/watches (a ripe row\'s id and key): the write is refused unless that watch is ripe right now and `key` is its current key, so a finding is never attached to a state that has moved; a stale key answers with the current one. One finding per watch, a newer one replaces it, and it stops showing once the watch\'s state changes. It stores text and nothing else: it changes no watch, clears none and lifts no hold. The morning brief and signal-noise/watches show it as AI-written.', 'signal-and-noise-tools' ),
				'category'            => 'maintenance',
				'permission_callback' => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'    => 'snt_ability_watch_finding_set',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'        => array( 'type' => 'string', 'description' => 'A ripe watch\'s id, from signal-noise/watches.' ),
						'key'       => array( 'type' => 'string', 'description' => 'That row\'s key, as read.' ),
						'text'      => array( 'type' => 'string', 'maxLength' => SNT_WATCH_FINDING_TEXT_MAX ),
						'recommend' => array( 'type' => 'string', 'maxLength' => SNT_WATCH_FINDING_RECOMMEND_MAX, 'default' => '' ),
					),
					'required'             => array( 'id', 'key', 'text' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
				),
			)
		);
	}
);

/**
 * Execute callback: signal-noise/watch-finding-set.
 *
 * @param array|null $input id, key, text, recommend.
 * @return array|WP_Error
 */
function snt_ability_watch_finding_set( $input ) {
	$input = is_array( $input ) ? $input : array();
	$id    = (string) ( $input['id'] ?? '' );
	$text  = trim( (string) ( $input['text'] ?? '' ) );
	if ( '' === $text ) {
		return new WP_Error( 'snt_watch_finding_empty', 'A finding needs text.', array( 'status' => 400 ) );
	}
	foreach ( (array) snt_watches_ripe() as $row ) {
		if ( ! is_array( $row ) || $id !== (string) ( $row['id'] ?? '' ) ) {
			continue;
		}
		$key = snt_watch_state_key( $row );
		if ( ! hash_equals( $key, (string) ( $input['key'] ?? '' ) ) ) {
			return new WP_Error( 'snt_watch_key_stale', 'The watch\'s state changed since you read it. Read signal-noise/watches again.', array( 'status' => 409, 'key' => $key ) );
		}
		$f = snt_watch_finding_set( $id, $key, $text, (string) ( $input['recommend'] ?? '' ) );
		return array(
			'stored'  => true,
			'id'      => $id,
			'key'     => $key,
			'finding' => array( 'text' => $f['text'], 'recommend' => $f['recommend'], 'at' => gmdate( 'c', $f['at'] ) ),
		);
	}
	return new WP_Error( 'snt_watch_not_ripe', 'That watch is not ripe right now, so there is nothing to attach a finding to.', array( 'status' => 409 ) );
}
