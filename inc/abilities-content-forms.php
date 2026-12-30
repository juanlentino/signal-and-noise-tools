<?php
/**
 * Signal & Noise Tools: the Now, Uses and Workflow forms of S&N > Content for
 * an agent on this computer. signal-noise/content-form-status reads them,
 * signal-noise/content-form-apply changes the named parts and saves as the
 * form does, so the Page and its Spanish one follow. Local doors only.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/abilities-content-forms-line.php';
require_once __DIR__ . '/abilities-content-forms-read.php';
require_once __DIR__ . '/abilities-content-forms-plan.php';
require_once __DIR__ . '/abilities-content-forms-apply.php';

add_action(
	'wp_abilities_api_init',
	static function () {
		$form = array( 'type' => 'string', 'enum' => array( 'now', 'uses', 'workflow' ) );
		$text = array( 'type' => 'string', 'maxLength' => 20000 );
		$row  = static fn( array $keys ) => array( 'type' => 'array', 'maxItems' => 200, 'items' => array( 'type' => 'object', 'properties' => array_fill_keys( $keys, $text ), 'additionalProperties' => false ) );
		wp_register_ability(
			'signal-noise/content-form-status',
			array(
				'label'                 => __( 'Content forms: status', 'signal-and-noise-tools' ),
				'description'           => __( 'What the Now, Uses and Workflow forms of S&N > Content hold. For each form, or for the one named in form: parts, as signal-noise/content-form-apply takes them; the fingerprint it asks for; the Page the form writes, with matches_form false when it holds something else, such as an edit made on the Page itself; and spanish, a sentence about its Spanish Page (null when there is none to speak of). Workflow lists only the map and proof rows that are on the page, and hidden_rows counts the others; their text is never given. Reads only.', 'signal-and-noise-tools' ),
				'category'              => 'content',
				'permission_callback'   => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'      => 'snt_content_form_status',
				'input_schema'          => array( 'type' => 'object', 'default' => array(), 'properties' => array( 'form' => $form ), 'additionalProperties' => false ),
				'output_schema'         => array( 'type' => 'object' ),
				'meta'                  => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			)
		);
		wp_register_ability(
			'signal-noise/content-form-apply',
			array(
				'label'                 => __( 'Content forms: apply', 'signal-and-noise-tools' ),
				'description'           => __( 'Changes the Now, Uses or Workflow form of S&N > Content and saves it as the form does: its Page is written again, and the Spanish Page follows. changes holds only the parts to replace, in the shape signal-noise/content-form-status gives, and a list is replaced whole. now and uses: groups. workflow: title, dek, sample (some of its fields), map_heading, map, rules_heading, rules, proof_heading, proof. map and proof are the rows on the page: a row sent is shown, one left out is removed, and rows that stay off the page keep their place and their text. Refused: an old fingerprint (409), a text the form would not keep as it was sent, a shortcode that is not of this site on now or uses (workflow shows any as text), an emptied form, and a page with a scheduled or hidden block. It is a dry run unless dry_run is false; the answer names the parts changed, the new fingerprint, the Page and its Spanish one. The Page is written whole: when page.matches_form is false in the dry run, what was edited on the Page itself goes.', 'signal-and-noise-tools' ),
				'category'              => 'content',
				'permission_callback'   => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'      => 'snt_content_form_apply',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'form'        => $form,
						'fingerprint' => array( 'type' => 'string', 'minLength' => 1 ),
						'changes'     => array(
							'type'                 => 'object',
							'properties'           => array(
								// The items are texts on now and {name, note} on uses.
								'groups'        => array( 'type' => 'array', 'maxItems' => 200, 'items' => array( 'type' => 'object', 'properties' => array( 'label' => $text, 'items' => array( 'type' => 'array', 'maxItems' => 200, 'items' => array( 'type' => array( 'string', 'object' ), 'maxLength' => 20000, 'properties' => array( 'name' => $text, 'note' => $text ) ) ) ) ) ),
								'title'         => $text,
								'dek'           => $text,
								'sample'        => array( 'type' => 'object', 'properties' => array_fill_keys( array( 'label', 'title', 'intro', 'body', 'outcome' ), $text ), 'additionalProperties' => false ),
								'map_heading'   => $text,
								'map'           => $row( array( 'title', 'line' ) ),
								'rules_heading' => $text,
								'rules'         => $row( array( 'rule', 'explanation' ) ),
								'proof_heading' => $text,
								'proof'         => $row( array( 'title', 'url', 'line' ) ),
							),
							'additionalProperties' => false,
						),
						'dry_run'     => array( 'type' => 'boolean', 'default' => true ),
					),
					'required'             => array( 'form', 'fingerprint', 'changes' ),
					'additionalProperties' => false,
				),
				'output_schema'         => array( 'type' => 'object' ),
				'meta'                  => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
				),
			)
		);
	}
);
