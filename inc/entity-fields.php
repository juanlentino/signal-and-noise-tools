<?php
/**
 * Signal & Noise Tools: the per-post settings as fields in core's Entity
 * Fields API (WordPress 7.2).
 *
 * Core 7.2 lets a plugin declare the fields of an entity once, in PHP, and its
 * list screens (DataViews) offer them as columns. This declares the meta of
 * inc/post-settings.php and the Spanish pair row of inc/bilingual.php for
 * posts and pages, ADDED to core's own fields: nothing of core's is updated,
 * unregistered or reordered, and no default view is changed. A registered
 * field is available and hidden until the owner turns its column on.
 *
 * READ-ONLY, ON PURPOSE. Each field is `readOnly`, with sorting and filtering
 * off:
 *  - The REST API cannot sort or filter posts by this meta, so a sortable or
 *    filterable column would offer a control that does nothing.
 *  - Editing stays where it is, in the block editor panel
 *    (assets/post-settings-panel.js), which hands a default value back as
 *    null so the meta row is DELETED rather than stored as '' or '0'. An
 *    editable field needs a `setValue` that keeps that rule, in a script
 *    module, and a place in the edit form (the view-config filter), which
 *    would show the same setting twice beside the panel. Not built here.
 *
 * NO SCRIPT MODULE. The id is `meta.<key>`: DataViews resolves a dotted id as
 * a path into the record (its default getValue), and a post record carries
 * `meta` for keys registered with show_in_rest, which these are. Same keys,
 * same sanitizers, same edit_post check: this reads what REST already serves
 * to a user who can edit the post.
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta key => [ core field type, label ]. One row per key the two modules
 * register; tests/entity-fields.php fails when the two lists differ.
 *
 * @return array<string,array{0:string,1:string}>
 */
function snt_entity_field_map() {
	return array(
		'_sn_noindex'            => array( 'boolean', __( 'Noindex', 'signal-and-noise-tools' ) ),
		'_sn_nofollow'           => array( 'boolean', __( 'Nofollow', 'signal-and-noise-tools' ) ),
		'_sn_noarchive'          => array( 'boolean', __( 'Noarchive', 'signal-and-noise-tools' ) ),
		'_sn_noimageindex'       => array( 'boolean', __( 'Noimageindex', 'signal-and-noise-tools' ) ),
		'_sn_evergreen'          => array( 'boolean', __( 'Evergreen', 'signal-and-noise-tools' ) ),
		'_sn_prov_sign'          => array( 'boolean', __( 'Signed page', 'signal-and-noise-tools' ) ),
		'_sn_pillar'             => array( 'boolean', __( 'Pillar page', 'signal-and-noise-tools' ) ),
		'_sn_pillar_designation' => array( 'text', __( 'Pillar designation', 'signal-and-noise-tools' ) ),
		'_sn_seo_title'          => array( 'text', __( 'SEO title', 'signal-and-noise-tools' ) ),
		'_sn_meta_description'   => array( 'text', __( 'Meta description', 'signal-and-noise-tools' ) ),
		'_sn_focus_keyword'      => array( 'text', __( 'Focus keyword', 'signal-and-noise-tools' ) ),
		'_sn_og_card_title'      => array( 'text', __( 'Social card title', 'signal-and-noise-tools' ) ),
		'_sn_canonical_url'      => array( 'url', __( 'Canonical URL', 'signal-and-noise-tools' ) ),
		'_sn_og_image_url'       => array( 'url', __( 'Social image URL', 'signal-and-noise-tools' ) ),
		'_sn_en_counterpart'     => array( 'integer', __( 'English counterpart (page ID)', 'signal-and-noise-tools' ) ),
	);
}

/**
 * The field definitions for one post type: only keys registered for it.
 *
 * @param string $post_type Post type.
 * @return array<int,array<string,mixed>>
 */
function snt_entity_fields_for( $post_type ) {
	$fields = array();
	foreach ( snt_entity_field_map() as $key => $def ) {
		if ( ! registered_meta_key_exists( 'post', $key, $post_type ) ) {
			continue;
		}
		$fields[] = array(
			'id'            => 'meta.' . $key,
			'type'          => $def[0],
			'label'         => $def[1],
			'readOnly'      => true,
			'enableSorting' => false,
			'filterBy'      => false,
		);
	}
	return $fields;
}

/** Register on core's own action; a WordPress without the API does nothing. */
function snt_entity_fields_register() {
	if ( ! function_exists( 'wp_register_entity_fields' ) ) {
		return;
	}
	foreach ( array( 'post', 'page' ) as $post_type ) {
		$fields = snt_entity_fields_for( $post_type );
		if ( array() !== $fields ) {
			wp_register_entity_fields( 'signal-and-noise-tools', 'postType', $post_type, $fields );
		}
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_entity_fields_api_init', 'snt_entity_fields_register' );
}
