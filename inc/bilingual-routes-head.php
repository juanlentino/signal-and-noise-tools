<?php
/**
 * Signal & Noise Tools: what the head says at /notas/etiquetas/ and
 * /notas/etiqueta/<tag>/. A tag's Spanish address is a tag archive for
 * WordPress too, so inc/seo-*.php ask here before their own tag branches. The
 * theme owns the <title>, as it does in English.
 *
 * Loaded by inc/bilingual.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The description and the canonical of a view of the tags in Spanish; null on
 * any other view. A tag whose description has no Spanish yet has none here.
 *
 * @return array{0:string,1:string}|null
 */
function sn_lang_route_head(): ?array {
	$route = sn_lang_route();
	if ( ! in_array( $route, array( 'tags', 'tag' ), true ) ) {
		return null;
	}
	$url = (string) ( sn_lang_route_pair()['es'] ?? '' );
	if ( 'tags' === $route ) {
		return array( sn_seo_tags_glossary_description(), $url );
	}
	$tag = get_queried_object();
	$en  = $tag instanceof WP_Term ? (string) $tag->description : '';
	return array( '' !== $en && function_exists( 'sn_es_text' ) ? trim( wp_strip_all_tags( sn_es_text( $en ) ) ) : '', $url );
}

add_action(
	'wp_sitemaps_init',
	static function ( $sitemaps ) {
		require_once __DIR__ . '/bilingual-routes-sitemap.php';
		$sitemaps->registry->add_provider( 'etiquetas', new SN_Sitemap_Spanish_Tags() );
	}
);
