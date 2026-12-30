<?php
/**
 * Signal & Noise Tools: the Pages that have a Spanish version, beside the ten
 * the owner wrote. One map says each one's address, its title and who makes
 * it: the engine translates a Page whose words are in its body (`translated`),
 * and the seed publishes one whose words code prints (`coded`).
 *
 * Nothing here is made or offered until the installed theme says that it can
 * show them: add_theme_support( 'sn-pages-in-spanish' ).
 *
 * Loaded by inc/bilingual.php. docs/BILINGUAL.md is the owner-facing write-up.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * English path => the Spanish Page's path, title, kind and description. The
 * title '=' is the English one. A coded Page has no words to translate, so its
 * description is here. A parent comes before its children.
 *
 * @return array<string,array{path:string,title:string,kind:string,description:string}>
 */
function sn_lang_pages(): array {
	$rows = array(
		'provenance'                      => array( 'procedencia', 'Procedencia' ),
		'provenance/over-detection'       => array( 'procedencia/over-detection', '=' ),
		'provenance/as-substrate'         => array( 'procedencia/as-substrate', '=' ),
		'provenance/without-institutions' => array( 'procedencia/without-institutions', '=' ),
		'provenance/objections'           => array( 'procedencia/objeciones', 'Objeciones' ),
		'notes/start-here'                => array( 'notas/empeza-aca', 'Empezá acá' ),
		'accessibility'                   => array( 'accesibilidad', 'Accesibilidad' ),
		'privacy-policy'                  => array( 'privacidad', 'Política de privacidad' ),
		'built-on-core'                   => array( 'hecho-sobre-el-core', 'Hecho sobre el core' ),
		'call'                            => array( 'llamada', 'Llamada' ),
		'now'                             => array( 'ahora', 'Ahora' ),
		'about/uses'                      => array( 'sobre-mi/lo-que-uso', 'Lo que uso' ),
		'workflow'                        => array( 'como-trabajo-con-ia', 'Cómo trabajo con IA' ),
		'stats'                           => array( 'estadisticas', 'Estadísticas', 'Qué se lee en este sitio y desde dónde llegan los lectores, con cifras propias y sin seguir a nadie.' ),
		'colophon'                        => array( 'colofon', 'Colofón', 'Cómo está hecho juanlentino.com, quién lo mantiene y cómo se firma y se fecha cada nota.' ),
		'verify'                          => array( 'verificar', 'Verificar una nota', 'Comprobá en tu navegador que una nota es la que se firmó y cuándo se registró.' ),
		'maturity'                        => array( 'madurez', 'Madurez', 'Los sistemas que sostienen este sitio, uno por página: qué hace cada uno y hasta dónde llega.' ),
		'maturity/analytics'              => array( 'madurez/analitica', 'Analítica', 'Cómo cuenta este sitio sus lecturas: qué mide, qué estima y qué no guarda.' ),
		'maturity/proof-of-origin'        => array( 'madurez/prueba-de-origen', 'Prueba de origen', 'Cómo se firma, se fecha y se puede comprobar cada nota de este sitio.' ),
		'maturity/ai-maturity'            => array( 'madurez/ia', 'IA', 'Cómo participa la IA en este sitio: qué propone, quién lo revisa y dónde están sus límites.' ),
		'maturity/machine-readability'    => array( 'madurez/lectura-por-maquinas', 'Lectura por máquinas', 'Cómo leen las máquinas este sitio: índices, derechos, datos estructurados y accesos con límites.' ),
		'maturity/ops-maturity'           => array( 'madurez/operaciones', 'Operaciones', 'Cómo se vigila este sitio a sí mismo: controles, avisos y cambios con versión.' ),
		'maturity/a11y-maturity'          => array( 'madurez/accesibilidad', 'Accesibilidad', 'Qué hace este sitio para que todas las personas puedan leerlo, y lo que todavía falta.' ),
		'maturity/ml-maturity'            => array( 'madurez/aprendizaje-automatico', 'Aprendizaje automático', 'Cómo calcula este sitio qué notas se parecen, y qué decide una persona.' ),
		'maturity/roadmap'                => array( 'madurez/hoja-de-ruta', 'Hoja de ruta', 'Qué está hecho, qué está planificado y qué se está pensando en cada sistema de este sitio.' ),
	);
	return array_map(
		static fn( $row ) => array(
			'path'        => $row[0],
			'title'       => $row[1],
			'kind'        => isset( $row[2] ) ? 'coded' : 'translated',
			'description' => $row[2] ?? '',
		),
		$rows
	);
}

/** Can the installed theme show these Pages? */
function sn_lang_pages_ready(): bool {
	return (bool) current_theme_supports( 'sn-pages-in-spanish' );
}

/**
 * The map's row of a pair, by the English address, or by the Spanish one when
 * the English one changed. A Page in the Trash, or below one, keeps its row:
 * the suffix that core adds to a slug there is not part of the address.
 *
 * @param int $en_id English Page id.
 * @param int $es_id Its Spanish Page, or 0.
 * @return array{path:string,title:string,kind:string,description:string}|null
 */
function sn_lang_page_row( int $en_id, int $es_id = 0 ): ?array {
	$pages = sn_lang_pages();
	$path  = static fn( $id ) => str_replace( '__trashed', '', (string) get_page_uri( $id ) );
	return $pages[ $path( $en_id ) ] ?? ( $es_id ? array_column( $pages, null, 'path' )[ $path( $es_id ) ] ?? null : null );
}

/** Is this a Spanish Page that the engine wrote? Also one whose English Page is gone. */
function sn_lang_page_is_made( int $es_id ): bool {
	return '' !== (string) get_post_meta( $es_id, '_sn_es_text_hash', true );
}

/** Is this a Spanish Page that the plugin made: translated by the engine, or coded? One the owner wrote is not. */
function sn_lang_page_is_generated( int $id ): bool {
	return sn_lang_page_is_made( $id ) || ( sn_lang_en_counterpart( $id ) && 'coded' === sn_lang_page_kind( $id ) );
}

/**
 * What a Page is, asked from either side of its pair. The only place that
 * decides it: 'written' by the owner, 'translated' by the engine, 'coded' (code
 * prints its words), or '' for a Page with no Spanish side.
 *
 * It is read from what was made, so a later change of the English body does
 * not turn one kind into another.
 *
 * @param int $page_id Page id.
 * @return string
 */
function sn_lang_page_kind( int $page_id ): string {
	if ( 'page' !== get_post_type( $page_id ) ) {
		return '';
	}
	$en  = sn_lang_en_counterpart( $page_id );
	$es  = $en ? $page_id : sn_note_es_any( $page_id );
	$row = sn_lang_page_row( $en ? $en : $page_id, $es );
	if ( sn_lang_page_is_made( $es ? $es : $page_id ) ) {
		return 'translated';
	}
	if ( $es ) {
		return 'coded' === ( $row['kind'] ?? '' ) ? 'coded' : 'written';
	}
	if ( 'coded' !== ( $row['kind'] ?? '' ) || 'verificar' === $row['path'] ) {
		return $row['kind'] ?? '';
	}
	return sn_lang_has_own_text( (string) get_post_field( 'post_content', $page_id ) ) ? 'translated' : 'coded';
}

/**
 * Does a text hold words of its own, beside the shortcodes of this site? Words
 * inside a shortcode are its own too, and so are a shortcode shown as text and
 * a description a screen reader says.
 *
 * @param string $html Stored text.
 * @return bool
 */
function sn_lang_has_own_text( string $html ): bool {
	$left = preg_replace_callback( '/' . get_shortcode_regex() . '/', static fn( $m ) => '[' === $m[1] && ']' === $m[6] ? $m[0] : $m[5], $html );
	return '' !== trim( wp_strip_all_tags( (string) $left ) ) || preg_match( '~<[^>]+\s(?:alt|title|aria-label|placeholder)\s*=\s*["\'][^"\']*\p{L}~iu', (string) $left );
}

/** The Page that an address is under, by id; 0 with none. A media file there is no parent. */
function sn_lang_parent_page( string $path ): int {
	return false === strpos( $path, '/' ) ? 0 : (int) ( get_page_by_path( dirname( $path ), OBJECT, array( 'page' ) )->ID ?? 0 );
}

/**
 * Why a Spanish Page cannot be made at an address, or '' when it can. Nothing
 * that is there is ever written over: a Page, a note, a media file. Core gives
 * a Page another address when a media file has the one it asks for.
 *
 * @param string $path  Spanish path, without the outer slashes.
 * @param int    $en_id English Page id.
 * @return string '', 'slug taken', 'already paired', 'redirect exists' or 'no parent page'.
 */
function sn_lang_address_refusal( string $path, int $en_id ): string {
	if ( sn_note_es_any( $en_id ) ) {
		return 'already paired';
	}
	$note = 0 === strpos( $path, SN_NOTE_ES_SLUG . '/' ) ? substr( $path, strlen( SN_NOTE_ES_SLUG ) + 1 ) : '';
	if ( get_page_by_path( $path, OBJECT, array( 'page', 'post', 'attachment' ) ) || ( '' !== $note && sn_lang_note_at( $note ) ) ) {
		return 'slug taken';
	}
	if ( sn_redirect_target( '/' . $path ) ) {
		return 'redirect exists';
	}
	return false !== strpos( $path, '/' ) && ! sn_lang_parent_page( $path ) ? 'no parent page' : '';
}
