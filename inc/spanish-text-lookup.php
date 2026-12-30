<?php
/**
 * Signal & Noise Tools: the Spanish of a sentence that code does not hold, such
 * as a roadmap line the owner changed or the description of a tag. It is looked
 * up at print: the files of languages/es/, then the stored translation, then
 * the English, marked as English. Never a blank, and a public request never
 * asks for a translation.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The translation files.
 *
 * @return string[]
 */
function sn_es_files() {
	return (array) glob( dirname( __DIR__ ) . '/languages/es/*.l10n.php' );
}

/**
 * Every sentence of the files, read as data, so it works where none is loaded.
 *
 * @return array<string,string> English => Spanish.
 */
function sn_es_catalog() {
	static $all = null;
	if ( null === $all ) {
		$all = array();
		foreach ( sn_es_files() as $file ) {
			$all += (array) ( ( include $file )['messages'] ?? array() );
		}
	}
	return $all;
}

/**
 * The Spanish of a sentence, or '' when there is none.
 *
 * @param string $en The English.
 * @return string
 */
function sn_es_text( $en ) {
	$en = (string) $en;
	$es = (string) ( sn_es_catalog()[ $en ] ?? '' );
	return '' === $es && '' !== $en && function_exists( 'sn_text_es_stored' ) ? sn_text_es_stored( $en ) : $es;
}

/**
 * A sentence, escaped, in the language of the page being drawn. On a Spanish
 * page without its Spanish it is the English, marked for a screen reader.
 *
 * @param string $en The English.
 * @return string
 */
function sn_es_html( $en ) {
	$en = (string) $en;
	if ( ! sn_es_drawing() || '' === $en ) {
		return esc_html( $en );
	}
	$es = sn_es_text( $en );
	return '' !== $es ? esc_html( $es ) : '<span lang="en">' . esc_html( $en ) . '</span>';
}

/**
 * The stored sentences a visitor reads that have no Spanish yet.
 *
 * @return array<int,array{en:string,where:string}>
 */
function sn_es_missing() {
	return array_values( array_filter( (array) apply_filters( 'sn_text_es_sources', array() ), static fn( $row ) => '' === sn_es_text( $row['en'] ?? '' ) ) );
}

/**
 * The descriptions of the tags, which /notas/etiquetas/ and a tag's page print.
 *
 * @param array $rows Rows so far.
 * @return array
 */
function sn_es_tag_sources( $rows ) {
	$terms = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => true ) ); // a tag with no published note is on no public page.
	foreach ( is_wp_error( $terms ) ? array() : (array) $terms as $term ) {
		if ( '' !== trim( (string) $term->description ) ) {
			$rows[] = array( 'en' => (string) $term->description, 'where' => 'Tag descriptions' );
		}
	}
	return (array) $rows;
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'sn_text_es_sources', 'sn_es_tag_sources' );
}
