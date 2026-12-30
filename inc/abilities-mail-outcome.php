<?php
/**
 * Signal & Noise Tools: the site's mail on the local read door, as
 * sn-status{mail}. The same record as the Dashboard's Needs attention line
 * (inc/mail-outcome.php). Reads only: it sends nothing.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function () {
	wp_register_ability( 'signal-noise/mail-status', array(
		'label'               => 'Mail Status',
		'description'         => 'What the mail server said about the site\'s own email. `state` is refused (its last answer was a refusal), accepted, or unknown (nothing sent since the record began). `refused_since` is when the refusals began, null while mail is taken. `last_failure` is the last refusal ({at, code, message}; an address in it reads [address]), kept after mail is taken again, so read `state` first. `accepted` counts the emails taken since `counting_since`: taken by the server, not delivered to an inbox. Times are Unix seconds. Never a recipient, a subject or a text. Read-only: it sends nothing. Read it through sn-status{mail}.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_mail_status',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'state'          => array( 'type' => 'string', 'enum' => array( 'refused', 'accepted', 'unknown' ) ),
				'refused_since'  => array( 'type' => array( 'integer', 'null' ) ),
				'last_failure'   => array( 'type' => array( 'object', 'null' ) ),
				'accepted'       => array( 'type' => 'integer' ),
				'counting_since' => array( 'type' => array( 'integer', 'null' ) ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ), // absorbed: read via sn-status{mail}.
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
		),
	) );
} );

/**
 * Ability execute callback: signal-noise/mail-status.
 *
 * @return array{state:string,refused_since:int|null,last_failure:array|null,accepted:int,counting_since:int|null}
 */
function snt_ability_mail_status() {
	$o       = snt_mail_outcome_get();
	$refused = snt_mail_outcome_refused();
	return array(
		'state'          => null !== $refused ? 'refused' : ( $o['accepted'] > 0 ? 'accepted' : 'unknown' ),
		'refused_since'  => null !== $refused ? $refused['since'] : null,
		'last_failure'   => $o['last_failure'],
		'accepted'       => $o['accepted'],
		'counting_since' => $o['since'] > 0 ? $o['since'] : null,
	);
}
