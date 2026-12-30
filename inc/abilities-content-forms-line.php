<?php
/**
 * Signal & Noise Tools: the line about the Spanish Page on the Now, Uses and
 * Workflow forms, for the classic form, the native leaf and the two abilities
 * (inc/abilities-content-forms.php). The sentence is the engine's
 * (sn_note_es_page_line()); without it, or before the Page exists, no line.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/sn-apply/generated-page.php'; // snt_content_form_pages().

/**
 * Where the Spanish Page of a form stands, in plain text.
 *
 * @param string $form now, uses or workflow.
 * @return array{state:string,text:string,url:string}|null url is '' until the Spanish Page is published.
 */
function snt_content_form_spanish( string $form ): ?array {
	$page = function_exists( 'sn_note_es_page_line' ) ? get_page_by_path( snt_content_form_pages()[ $form ]['path'] ) : null;
	return $page ? sn_note_es_page_line( (int) $page->ID ) : null;
}

/** The line on the classic form. */
function snt_content_form_spanish_classic( string $form ): void {
	$line = snt_content_form_spanish( $form );
	if ( ! $line ) {
		return;
	}
	echo '<p class="sn-field-helper">' . esc_html( $line['text'] );
	if ( '' !== $line['url'] ) {
		echo ' <a href="' . esc_url( $line['url'] ) . '" hreflang="es" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( $line['url'], PHP_URL_PATH ) ) . '</a>';
	}
	echo '</p>';
}

/** The same line for the native leaf, from the kit. */
function snt_content_form_spanish_kit( string $form ): string {
	$line = snt_content_form_spanish( $form );
	if ( ! $line ) {
		return '';
	}
	$link = '' === $line['url'] ? '' : ' ' . snt_kit_link( (string) wp_parse_url( $line['url'], PHP_URL_PATH ), $line['url'] );
	return '<p class="snt-hint">' . snt_kit_esc( $line['text'] ) . $link . '</p>';
}
