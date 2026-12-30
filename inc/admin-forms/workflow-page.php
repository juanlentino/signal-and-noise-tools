<?php
/**
 * Signal & Noise: Content > Workflow (the /workflow page editor, classic form).
 *
 * Posts `workflow[...]` with action sn_workflow_save to
 * sn_handle_workflow_save() (inc/admin-post-actions/workflow.php). The native
 * twin is apps/sn-dashboard/parts/leaves/content-workflow.php; both post the
 * same field names in the same order (tests/os-leaf-content-workflow.php).
 *
 * Repeaters (map, rules) use the resume editor's <template data-rsm-tpl>
 * rows, cloned by assets/resume-admin.js. A new map row is NOT shown on the
 * page until its "Show on page" box is checked.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../abilities-content-forms-line.php'; // snt_content_form_spanish_classic()

/**
 * One labeled textarea. The newline right after the opening tag is eaten by
 * the browser, so a value that starts with a newline survives a re-edit.
 *
 * @param string $name  Field name.
 * @param string $value Current value.
 * @param string $label Visible label.
 * @param int    $rows  Rows.
 * @param string $class Extra class (`code` for monospace).
 * @param string $hint  Optional hint, tied to the field by aria-describedby.
 */
function sn_wf_textarea( $name, $value, $label, $rows = 3, $class = '', $hint = '' ) {
	$hid = '' !== $hint ? sn_rsm_hint_id( $name ) : '';
	echo '<label class="sn-rsm-field"><span class="sn-rsm-label">' . esc_html( $label ) . '</span>'
		. '<textarea name="' . esc_attr( $name ) . '" rows="' . esc_attr( (string) (int) $rows ) . '" class="' . esc_attr( trim( 'large-text ' . $class ) ) . '"' . ( '' !== $hid ? ' aria-describedby="' . esc_attr( $hid ) . '"' : '' ) . '>' . "\n"
		. esc_textarea( $value ) . '</textarea></label>'
		. ( '' !== $hid ? '<p class="sn-field-helper" id="' . esc_attr( $hid ) . '">' . esc_html( $hint ) . '</p>' : '' );
}

/** One map row: title, line, Show on page. @param string $prefix @param array $row */
function sn_wf_map_row( $prefix, array $row ) {
	echo '<div class="sn-rsm-row sn-rsm-card" data-rsm-row><div class="sn-rsm-card-head">';
	sn_rsm_input( $prefix . '[title]', (string) ( $row['title'] ?? '' ), 'Map step', 'Drafting' );
	sn_rsm_controls();
	echo '</div>';
	sn_rsm_input( $prefix . '[line]', (string) ( $row['line'] ?? '' ), 'Line', 'One sentence on what happens here' );
	echo '<label class="sn-rsm-field"><input type="checkbox" name="' . esc_attr( $prefix . '[show]' ) . '" value="1"' . ( true === ( $row['show'] ?? false ) ? ' checked="checked"' : '' ) . '> Show on page</label>';
	echo '</div>';
}

/** One proof row: title, link, line, Show on page. @param string $prefix @param array $row */
function sn_wf_proof_row( $prefix, array $row ) {
	echo '<div class="sn-rsm-row sn-rsm-card" data-rsm-row><div class="sn-rsm-card-head">';
	sn_rsm_input( $prefix . '[title]', (string) ( $row['title'] ?? '' ), 'Title', 'Maturity index', 'The title is the link text. Name where it goes ("Maturity index"), not "here" or "link".' );
	sn_rsm_controls();
	echo '</div>';
	sn_rsm_input( $prefix . '[url]', (string) ( $row['url'] ?? '' ), 'Link', '/maturity/' );
	sn_rsm_input( $prefix . '[line]', (string) ( $row['line'] ?? '' ), 'Line', 'One sentence on what it proves' );
	echo '<label class="sn-rsm-field"><input type="checkbox" name="' . esc_attr( $prefix . '[show]' ) . '" value="1"' . ( true === ( $row['show'] ?? false ) ? ' checked="checked"' : '' ) . '> Show on page</label>';
	echo '</div>';
}

/** One rule row: rule, explanation. @param string $prefix @param array $row */
function sn_wf_rule_row( $prefix, array $row ) {
	echo '<div class="sn-rsm-row sn-rsm-card" data-rsm-row><div class="sn-rsm-card-head">';
	sn_rsm_input( $prefix . '[rule]', (string) ( $row['rule'] ?? '' ), 'Rule', '' );
	sn_rsm_controls();
	echo '</div>';
	sn_wf_textarea( $prefix . '[explanation]', (string) ( $row['explanation'] ?? '' ), 'Explanation', 3 );
	echo '</div>';
}

/**
 * Render the Workflow section body: the sn_admin_render_section() callback
 * for the Content tab's 'workflow' sub-tab.
 */
function sn_admin_render_workflow_section() {
	$doc = sn_workflow_page_get();
	$doc = is_array( $doc ) ? $doc : sn_workflow_normalize( array() );
	$s   = $doc['sample'];

	$state = sn_workflow_page_state();
	$where = 'publish' === $state['status'] ? '<a href="' . esc_url( home_url( '/workflow' ) ) . '" target="_blank" rel="noopener">/workflow</a>' : '<code>/workflow</code>';
	// The window's words (apps/sn-dashboard/parts/leaves/content-workflow.php), 2026-10-12 audit.
	$reorder = 'Add, remove and reorder rows with their buttons; the page shows them in this order.';

	echo '<form method="post" action="' . esc_url( sn_admin_post_url() ) . '" class="sn-rsm-form">';
	wp_nonce_field( 'sn_workflow_save' );
	echo '<div class="sn-fieldset">';
	echo '<h2 class="sn-fieldset-h">Workflow page</h2>';
	echo '<p class="sn-fieldset-intro">This form is the editor for the ' . wp_kses_post( $where ) . ' page. Saving regenerates it; the page does not exist until a save has something to show. ' . esc_html( sn_workflow_state_line( $state ) ) . '</p>';

	snt_content_form_spanish_classic( 'workflow' );

	sn_rsm_input( 'workflow[title]', $doc['title'], 'Page title', 'Workflow' );
	sn_wf_textarea( 'workflow[dek]', $doc['dek'], 'Dek (also the meta description)', 2 );
	sn_rsm_input( 'workflow[map_heading]', $doc['map_heading'], 'Map heading', 'The rest of the set' );
	sn_rsm_input( 'workflow[rules_heading]', $doc['rules_heading'], 'Rules heading', 'Field rules' );
	sn_rsm_input( 'workflow[proof_heading]', $doc['proof_heading'], 'Proof heading', 'Check it yourself', 'Each heading shows only over rows that are on the page.' );

	echo '<h3>Sample</h3>';
	sn_rsm_input( 'workflow[sample][label]', $s['label'], 'Sample label', 'Sample' );
	sn_rsm_input( 'workflow[sample][title]', $s['title'], 'Sample title', '' );
	sn_wf_textarea( 'workflow[sample][intro]', $s['intro'], 'Intro', 3 );
	sn_wf_textarea( 'workflow[sample][outcome]', $s['outcome'], 'Outcome (optional)', 3, '', 'Shown before the Body. Write it to stand on its own.' );
	sn_wf_textarea( 'workflow[sample][body]', $s['body'], 'Sample body', 14, 'code', 'Shown exactly as typed, whitespace included, in a monospace block.' );
	// A Save under the page fields as well as under the lists, as on the native
	// leaf (2026-10-12 audit): both submit this one form, so either posts it all.
	echo '<div class="sn-fieldset-actions"><button type="submit" name="action" value="sn_workflow_save" class="button button-primary">Save workflow page</button></div>';

	echo '<h3>Map steps</h3>';
	echo '<p class="sn-field-helper">A map step appears on the public page only when "Show on page" is checked. Unchecked steps stay here and nowhere else. ' . esc_html( $reorder ) . '</p>';
	echo '<div class="sn-rsm-list" data-rsm-list="workflow-map">';
	foreach ( $doc['map'] as $i => $row ) {
		sn_wf_map_row( 'workflow[map][' . $i . ']', $row );
	}
	echo '</div><template data-rsm-tpl="workflow-map" data-rsm-token="__M__">';
	sn_wf_map_row( 'workflow[map][__M__]', array() );
	echo '</template><button type="button" class="button sn-rsm-add" data-rsm-add="workflow-map">+ Add map step</button>';

	echo '<h3>Rules</h3>';
	echo '<p class="sn-field-helper">' . esc_html( $reorder ) . '</p>';
	echo '<div class="sn-rsm-list" data-rsm-list="workflow-rules">';
	foreach ( $doc['rules'] as $i => $row ) {
		sn_wf_rule_row( 'workflow[rules][' . $i . ']', $row );
	}
	echo '</div><template data-rsm-tpl="workflow-rules" data-rsm-token="__R__">';
	sn_wf_rule_row( 'workflow[rules][__R__]', array() );
	echo '</template><button type="button" class="button sn-rsm-add" data-rsm-add="workflow-rules">+ Add rule</button>';

	echo '<h3>Proof links</h3>';
	echo '<p class="sn-field-helper">Links to evidence a reader can check. A row shows only when "Show on page" is checked and its link is a path on this site (/maturity/) or an https URL. ' . esc_html( $reorder ) . '</p>';
	echo '<div class="sn-rsm-list" data-rsm-list="workflow-proof">';
	foreach ( $doc['proof'] as $i => $row ) {
		sn_wf_proof_row( 'workflow[proof][' . $i . ']', $row );
	}
	echo '</div><template data-rsm-tpl="workflow-proof" data-rsm-token="__P__">';
	sn_wf_proof_row( 'workflow[proof][__P__]', array() );
	echo '</template><button type="button" class="button sn-rsm-add" data-rsm-add="workflow-proof">+ Add proof link</button>';

	echo '<div class="sn-fieldset-actions"><button type="submit" name="action" value="sn_workflow_save" class="button button-primary">Save workflow page</button></div>';
	echo '</div></form>';
}
