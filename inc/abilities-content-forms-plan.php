<?php
/**
 * Signal & Noise Tools: a change to the Now, Uses or Workflow form, worked out
 * before anything is stored. What was sent has to be what the form would keep,
 * word for word, or it is refused with the part named. The Workflow rows that
 * stay off the page are put back in their places, and no message has their text.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The parts of a form: '' is a text, a list holds the shape of its rows. In the order the forms store them. */
function snt_content_form_shape( string $form ): array {
	return array(
		'now'      => array( 'groups' => array( array( 'label' => '', 'items' => array( '' ) ) ) ),
		'uses'     => array( 'groups' => array( array( 'label' => '', 'items' => array( array( 'name' => '', 'note' => '' ) ) ) ) ),
		'workflow' => array(
			'title'         => '',
			'dek'           => '',
			'sample'        => array( 'label' => '', 'title' => '', 'intro' => '', 'body' => '', 'outcome' => '' ),
			'map_heading'   => '',
			'map'           => array( array( 'title' => '', 'line' => '' ) ),
			'rules_heading' => '',
			'rules'         => array( array( 'rule' => '', 'explanation' => '' ) ),
			'proof_heading' => '',
			'proof'         => array( array( 'title' => '', 'url' => '', 'line' => '' ) ),
		),
	)[ $form ];
}

/**
 * Stop working out a change. snt_content_form_apply() answers with the reason.
 *
 * @throws InvalidArgumentException Always.
 */
function snt_content_form_refuse( string $why ): never {
	throw new InvalidArgumentException( $why ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the caller and answered as JSON, never printed.
}

/**
 * A sent value in the given shape. A key left out of a row is empty; one the
 * row does not have (show among them) is refused.
 *
 * @param mixed  $shape From snt_content_form_shape().
 * @param mixed  $value What was sent.
 * @param string $at    Where it is, for the message.
 * @return mixed
 */
function snt_content_form_fit( $shape, $value, string $at ) {
	if ( is_string( $shape ) ) {
		return is_string( $value ) ? $value : snt_content_form_refuse( "$at must be a text" );
	}
	if ( array_is_list( $shape ) ) {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			snt_content_form_refuse( "$at must be a list" );
		}
		return array_map( static fn( $i ) => snt_content_form_fit( $shape[0], $value[ $i ], "{$at}[{$i}]" ), array_keys( $value ) );
	}
	if ( ! is_array( $value ) || array_diff_key( $value, $shape ) ) {
		snt_content_form_refuse( "$at takes only " . implode( ', ', array_keys( $shape ) ) . '. A Workflow row that is sent is on the page; rows that stay off it are for S&N > Content > Workflow' );
	}
	$out = array();
	foreach ( $shape as $key => $inner ) {
		$out[ $key ] = snt_content_form_fit( $inner, $value[ $key ] ?? ( is_string( $inner ) ? '' : array() ), "$at.$key" );
	}
	return $out;
}

/**
 * The rows of a Workflow list with the sent ones in the places of the shown
 * ones. Every hidden row keeps its place, and rows beyond those go last.
 *
 * @param string $list   map or proof.
 * @param array  $stored Its stored rows.
 * @param array  $sent   The rows to show.
 */
function snt_content_form_weave( string $list, array $stored, array $sent ): array {
	$out = array();
	foreach ( $stored as $row ) {
		if ( ! snt_content_form_row_shows( $list, $row ) ) {
			$out[] = $row;
		} elseif ( $sent ) {
			$out[] = array_shift( $sent ) + array( 'show' => true );
		}
	}
	return array_merge( $out, array_map( static fn( $row ) => $row + array( 'show' => true ), $sent ) );
}

/**
 * What a change would leave: the fields for the form's save, the form as it
 * would be stored, its parts, and the body of its Page.
 *
 * @param string $form    now, uses or workflow.
 * @param array  $changes The parts to replace, by name. The sample takes some of its fields.
 * @return array{post:array,kept:array,parts:array,body:string}
 */
function snt_content_form_plan( string $form, array $changes ): array {
	$shape = snt_content_form_shape( $form );
	$next  = snt_content_form_parts( $form );
	foreach ( $changes as $part => $value ) {
		if ( ! isset( $shape[ $part ] ) ) {
			snt_content_form_refuse( "changes to $form take only " . implode( ', ', array_keys( $shape ) ) );
		}
		$value         = 'sample' === $part && is_array( $value ) ? array_replace( $next['sample'], $value ) : $value;
		$next[ $part ] = snt_content_form_fit( $shape[ $part ], $value, $part );
	}
	if ( 'workflow' === $form ) {
		$fields = $next;
		foreach ( SNT_CONTENT_FORM_WALLED as $list ) {
			$fields[ $list ] = snt_content_form_weave( $list, snt_content_form_workflow_doc()[ $list ], $next[ $list ] );
		}
		$kept   = sn_workflow_normalize( $fields, false );
		$parts  = snt_content_form_workflow_parts( $kept );
		$body   = sn_workflow_page_html( sn_workflow_public_data( $kept ) );
	} else {
		$fields = $next;
		$raw    = 'now' === $form ? sn_now_rows_to_text( wp_slash( $next['groups'] ) ) : sn_uses_rows_to_text( wp_slash( $next['groups'] ) );
		if ( null === $raw ) {
			snt_content_form_refuse( 'each group needs a label and needs at least one item, and a note needs a name' );
		}
		$parts = array( 'groups' => snt_content_form_groups( $form, $raw ) );
		$kept  = $parts;
		$body  = 'now' === $form ? sn_now_build_body( $parts['groups'] ) : sn_uses_dossier_html( $parts['groups'] );
	}
	if ( '' === $body ) {
		snt_content_form_refuse( 'the page would have nothing to show. Clearing a form is done in S&N > Content' );
	}
	foreach ( array_keys( $changes ) as $part ) {
		if ( $next[ $part ] !== $parts[ $part ] ) {
			snt_content_form_refuse( "$part would not be kept as it was sent. The form keeps plain text: no tags, no space at the ends, one line where the field is one line, no | in a name, no empty row, and for a proof row a title and a link that starts with / or https://" );
		}
	}
	return array( 'post' => array( $form => $fields ), 'kept' => $kept, 'parts' => $parts, 'body' => $body );
}
