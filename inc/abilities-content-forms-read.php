<?php
/**
 * Signal & Noise Tools: what the Now, Uses and Workflow forms hold, for an
 * agent on this computer. A Workflow row that is not on the page is counted
 * and its text is not given: snt_content_form_parts() is the only reader the
 * answers use, and it takes a row only when sn_workflow_public_data() does.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Workflow's two lists whose rows can stay off the page. */
const SNT_CONTENT_FORM_WALLED = array( 'map', 'proof' );

/**
 * Whether a Workflow row is on the page, as the page itself decides.
 *
 * @param string $list map or proof.
 * @param array  $row  A stored row.
 */
function snt_content_form_row_shows( string $list, array $row ): bool {
	return array() !== sn_workflow_public_data( array( $list => array( $row ) ) )[ $list ];
}

/** The stored Workflow document, hidden rows included. It stays inside this feature. */
function snt_content_form_workflow_doc(): array {
	return sn_workflow_page_get() ?? sn_workflow_normalize( array() );
}

/** The parts of a Workflow document that may be shown: every field, and the rows that are on the page. */
function snt_content_form_workflow_parts( array $doc ): array {
	foreach ( SNT_CONTENT_FORM_WALLED as $list ) {
		$shown        = array_filter( $doc[ $list ], static fn( $row ) => snt_content_form_row_shows( $list, $row ) );
		$doc[ $list ] = array_values( array_map( static fn( $row ) => array_diff_key( $row, array( 'show' => 1 ) ), $shown ) );
	}
	return $doc;
}

/** The groups in a stored Now or Uses text. */
function snt_content_form_groups( string $form, string $raw ): array {
	return 'now' === $form ? sn_now_parse_sections( $raw ) : sn_uses_parse_groups( $raw );
}

/**
 * The parts of a form as they are stored, without the rows that stay off the page.
 *
 * @param string $form now, uses or workflow.
 * @return array<string,mixed>
 */
function snt_content_form_parts( string $form ): array {
	if ( 'workflow' === $form ) {
		return snt_content_form_workflow_parts( snt_content_form_workflow_doc() );
	}
	$stored = 'now' === $form ? sn_now_page_get() : sn_uses_page_get();
	return array( 'groups' => snt_content_form_groups( $form, $stored['raw'] ?? '' ) );
}

/**
 * The fingerprint of a form: everything it stores, hidden rows included.
 *
 * @param string $form now, uses or workflow.
 */
function snt_content_form_fingerprint( string $form ): string {
	$option = array( 'now' => SN_NOW_PAGE_OPTION, 'uses' => SN_USES_PAGE_OPTION, 'workflow' => SN_WORKFLOW_PAGE_OPTION )[ $form ];
	return hash( 'sha256', $form . serialize( get_option( $option ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- hashed, never read back; JSON fails on bytes the sample body may hold.
}

/** The body a form writes to its Page, from what it stores. */
function snt_content_form_body( string $form ): string {
	return match ( $form ) {
		'now'      => sn_now_build_body( sn_now_page_sections() ),
		'uses'     => sn_uses_current_body(),
		'workflow' => sn_workflow_page_html( sn_workflow_public_data() ),
	};
}

/**
 * The Page of a form, and whether it holds what the form writes today. It does
 * not after an edit made on the Page itself, or when WordPress took something
 * out of the markup on the way in.
 *
 * @return array{id:int,status:string,url:string,matches_form:bool}
 */
function snt_content_form_page( string $form ): array {
	$page = get_page_by_path( snt_content_form_pages()[ $form ]['path'] );
	return array(
		'id'           => $page ? (int) $page->ID : 0,
		'status'       => $page ? (string) $page->post_status : '',
		'url'          => $page ? (string) get_permalink( $page->ID ) : '',
		'matches_form' => $page && snt_content_form_body( $form ) === (string) $page->post_content,
	);
}

/**
 * Execute signal-noise/content-form-status.
 *
 * @param array|null $input {form?: string}.
 * @return array|WP_Error
 */
function snt_content_form_status( $input = null ) {
	$asked = is_array( $input ) ? ( $input['form'] ?? null ) : null;
	$forms = array_keys( snt_content_form_pages() );
	if ( null !== $asked && ! in_array( $asked, $forms, true ) ) {
		return snt_content_form_error( 'input', 'form is one of ' . implode( ', ', $forms ) );
	}
	$out = array();
	foreach ( null === $asked ? $forms : array( $asked ) as $form ) {
		$parts        = snt_content_form_parts( $form );
		$out[ $form ] = array( 'parts' => $parts );
		if ( 'workflow' === $form ) {
			$doc = snt_content_form_workflow_doc();
			foreach ( SNT_CONTENT_FORM_WALLED as $list ) {
				$out[ $form ]['hidden_rows'][ $list ] = count( $doc[ $list ] ) - count( $parts[ $list ] );
			}
		}
		$out[ $form ] += array(
			'fingerprint' => snt_content_form_fingerprint( $form ),
			'page'        => snt_content_form_page( $form ),
			'spanish'     => snt_content_form_spanish( $form ),
		);
	}
	return array( 'forms' => $out );
}
