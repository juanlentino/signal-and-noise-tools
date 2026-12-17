<?php
/**
 * Signal & Noise Tools: the block editor's change-label step (2026-12-17).
 *
 * A save from the block editor that changes the signed words of a published
 * note or page is held until the author says what kind of change it is. The
 * label is the same one sn-apply stores (inc/provenance-change-class.php):
 * beside the signed payload, never in it.
 *
 * How it works, on core's own save:
 *   1. assets/editor-change-label.js adds `sn_change_label: "ask"` to the
 *      editor's save through core's `editor.preSavePost` filter.
 *   2. Core's posts controller builds the post it is about to write and hands
 *      it to `rest_pre_insert_{post_type}`. The callback below compares the
 *      signed text before and after with the real normalizer. Unchanged: the
 *      save goes through. Changed: the save answers 409 with the lines that
 *      differ, and nothing is written.
 *   3. The script shows the panel. On a choice it saves again with the label
 *      in place of "ask", and the callback holds it for sn_prov_record().
 *
 * The server holds a save ONLY when the request asked. A save that carries no
 * `sn_change_label` (Quick Edit, the classic editor, an API caller, or this
 * script failing to load) is written exactly as before and mints an unlabeled
 * version. A label that is unknown, or that the correction rule refuses, is
 * dropped: the save is never refused over a label.
 *
 * Not covered: any save path that does not go through the block editor's
 * savePost with this script loaded.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_CHANGE_LABEL_MAX_LINES = 12; // lines shown per side in the panel.

/**
 * The signed lines only one side has, for the panel. Each line is cut to 240
 * characters; the list stops at SNT_CHANGE_LABEL_MAX_LINES.
 *
 * @param string $from Normalized text.
 * @param string $to   Normalized text.
 * @param bool   $cut  False for every line, uncut.
 * @return string[]
 */
function snt_change_label_lines_only_in( $from, $to, $cut = true ) {
	$split = static function ( $s ) { return array_values( array_filter( explode( "\n", (string) $s ), 'strlen' ) ); };
	$lines = array_values( array_diff( $split( $from ), $split( $to ) ) );
	if ( ! $cut ) {
		return $lines; // every line, whole: what the style marks read.
	}
	return array_map(
		static function ( $line ) { return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 240 ) : substr( $line, 0, 240 ); },
		array_slice( $lines, 0, SNT_CHANGE_LABEL_MAX_LINES )
	);
}

/**
 * `rest_pre_insert_{post_type}`: hold, label, or pass an editor save.
 *
 * @param stdClass|WP_Error $prepared The post core is about to write.
 * @param WP_REST_Request   $request
 * @return stdClass|WP_Error
 */
function snt_change_label_on_rest_save( $prepared, $request ) {
	try {
		return snt_change_label_decide( $prepared, $request );
	} catch ( \Throwable $e ) {
		return $prepared; // fail open: a bug here must never stop a save.
	}
}

/** The decision behind snt_change_label_on_rest_save(), which catches anything this throws. */
function snt_change_label_decide( $prepared, $request ) {
	$mode = is_object( $request ) ? $request->get_param( 'sn_change_label' ) : null;
	if ( ! is_string( $mode ) || '' === $mode || ! is_object( $prepared ) || is_wp_error( $prepared ) || empty( $prepared->ID ) ) {
		return $prepared;
	}
	if ( false !== strpos( (string) $request->get_route(), '/autosaves' ) || ! sn_prov_active() ) {
		return $prepared;
	}
	$post = get_post( (int) $prepared->ID );
	if ( ! $post || 'publish' !== $post->post_status || 'publish' !== ( $prepared->post_status ?? 'publish' ) ) {
		return $prepared;
	}
	// The same test sn_prov_on_after_insert() applies before it signs.
	if ( '' === sn_prov_subject_kind( $post ) || '' !== (string) ( $post->post_password ?? '' ) ) {
		return $prepared;
	}
	$old_content = (string) $post->post_content;
	$new_content = isset( $prepared->post_content ) ? (string) $prepared->post_content : $old_content;
	$old_text    = sn_prov_normalize_v2( $old_content );
	$new_text    = sn_prov_normalize_v2( $new_content );
	$old_title   = (string) $post->post_title;
	$new_title   = isset( $prepared->post_title ) ? (string) $prepared->post_title : $old_title;
	if ( $old_text === $new_text && $old_title === $new_title ) {
		return $prepared; // nothing signed moves: no version will be minted.
	}

	if ( 'ask' !== $mode ) {
		if ( in_array( $mode, SN_PROV_CHANGE_CLASSES, true ) && '' === sn_prov_change_class_refusal( $mode, $old_content, $new_content ) ) {
			sn_prov_change_class_set_pending( (int) $post->ID, $mode );
		}
		return $prepared;
	}

	$labels  = array();
	$blocked = array();
	foreach ( SN_PROV_CHANGE_CLASSES as $class ) {
		if ( ! sn_prov_change_class_storable( $class ) ) {
			continue;
		}
		$labels[ $class ] = sn_prov_change_class_label( $class );
		if ( '' !== sn_prov_change_class_refusal( $class, $old_content, $new_content ) ) {
			$blocked[] = $class;
		}
	}
	try { // the part of each line around the change; on any failure, its first 240 characters as before.
		$shown = snt_change_label_excerpts( snt_change_label_lines_only_in( $old_text, $new_text, false ), snt_change_label_lines_only_in( $new_text, $old_text, false ), SNT_CHANGE_LABEL_MAX_LINES );
	} catch ( \Throwable $e ) {
		$shown = array( snt_change_label_lines_only_in( $old_text, $new_text ), snt_change_label_lines_only_in( $new_text, $old_text ) );
	}
	return new WP_Error(
		'sn_change_label_needed',
		__( 'Not saved yet: this change needs a label.', 'signal-and-noise-tools' ),
		array(
			'status'        => 409,
			'removed'       => $shown[0],
			'added'         => $shown[1],
			'title_changed' => $old_title !== $new_title,
			'style'         => function_exists( 'snt_change_label_style_marks' ) ? snt_change_label_style_marks( snt_change_label_lines_only_in( $new_text, $old_text, false ) ) : array(),
			'labels'        => $labels,
			'blocked'       => $blocked,
		)
	);
}

/** Hook the save of every post type that can hold a signed subject. */
function snt_change_label_hook_saves() {
	foreach ( sn_prov_subject_post_types() as $type ) {
		add_filter( "rest_pre_insert_{$type}", 'snt_change_label_on_rest_save', 10, 2 );
	}
}
add_action( 'init', 'snt_change_label_hook_saves', 20 );

/** A label held for a save that minted nothing (coalesced) must not outlive that save. */
function snt_change_label_release( $post_id ) {
	sn_prov_change_class_clear_pending( (int) $post_id );
}
add_action( 'wp_after_insert_post', 'snt_change_label_release', 99 );

/** Load the panel wherever the editor's savePost can save a signed subject: the post editor and the Site Editor. */
function snt_change_label_enqueue( $hook_suffix ) {
	if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php', 'site-editor.php' ), true ) || ! current_user_can( 'edit_posts' ) || ! sn_prov_active() ) {
		return;
	}
	$base = plugins_url( 'assets/', SNT_PATH . 'signal-and-noise-tools.php' );
	wp_enqueue_script( 'snt-editor-change-label-logic', $base . 'editor-change-label-logic.js', array(), SNT_VERSION, true );
	wp_enqueue_script( 'snt-editor-change-label', $base . 'editor-change-label.js', array( 'snt-editor-change-label-logic', 'wp-api-fetch', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-plugins' ), SNT_VERSION, true );
	wp_set_script_translations( 'snt-editor-change-label', 'signal-and-noise-tools' );
}
add_action( 'admin_enqueue_scripts', 'snt_change_label_enqueue' );
