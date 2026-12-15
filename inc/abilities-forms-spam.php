<?php
/**
 * Abilities for the forms spam sweep: a read (what the rules would catch,
 * and each form's own defences) and a write (mark those, switch the free
 * defences on). The write re-scans and refuses any id the rules do not flag.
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
			'signal-noise/forms-spam-scan',
			array(
				'label'               => __( 'Forms spam scan', 'signal-and-noise-tools' ),
				'description'         => __( 'AllTerrain Forms entries in the inbox (read or unread, up to 500) that the content rules would mark spam, each with its id, date, reason (snt:<signals>) and a masked hint of the submitter (initials or j***@domain; never the name or email), and every form\'s own spam settings (honeypot, time trap, hourly rate limit, blocklist), plus rule_case: rule values that differ from a choice only in case and so never match. spam_folder reports, without writing, how many entries already in Spam the rules would have caught on their own (caught_rows with reasons) and which they miss. blocked_daily is the count of submissions the form refused, per site day (newest first, kept 90 days) and per guard (honeypot, time_trap, rate_limit, rule = blocklist or the content rules, challenge, akismet, other): counts only, never content. Read-only; available=false when Forms is not active.', 'signal-and-noise-tools' ),
				'category'            => 'diagnostics',
				'permission_callback' => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'    => 'snt_fs_scan',
				'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
				),
			)
		);
		wp_register_ability(
			'signal-noise/forms-spam-apply',
			array(
				'label'               => __( 'Forms spam apply', 'signal-and-noise-tools' ),
				'description'         => __( 'Mark the given Forms entries spam, through Forms\' own status setter so "Not spam" undoes it; ids the rules do not flag right now are refused. enable_defaults switches on the honeypot, a 3 s time trap and an hourly rate limit on any form that has them off. fix_rule_case rewrites notification, confirmation and field-logic rule values that differ from a dropdown choice only in case (Forms compares them exactly, so "research" never matches the stored "Research"), then re-reads the form to verify. Nothing is deleted.', 'signal-and-noise-tools' ),
				'category'            => 'content',
				'permission_callback' => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'    => 'snt_fs_apply',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'entry_ids'       => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'maxItems' => 500 ),
						'enable_defaults' => array( 'type' => 'boolean', 'default' => false ),
						'fix_rule_case'   => array( 'type' => 'boolean', 'default' => false ),
					),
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
