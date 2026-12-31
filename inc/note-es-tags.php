<?php
/**
 * Signal & Noise Tools: the tags' names in Spanish, by slug. A tag that is not
 * here shows its English name. Trade terms and "metadata" stay as they are
 * said, "provenance" is "Firma de Origen" (docs/BILINGUAL.md).
 *
 * Loaded by inc/note-es.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tag slug => Spanish name.
 *
 * @return array<string,string>
 */
function sn_note_es_tag_labels() {
	return array(
		'ai-detection'             => 'Detección de IA',
		'ai-disclosure'            => 'Declaración del uso de IA',
		'ai-music'                 => 'Música con IA',
		'ai-training'              => 'Entrenamiento de IA',
		'artist-verification'      => 'Verificación de artistas',
		'authorship'               => 'Autoría',
		'black-box-royalties'      => 'Regalías black box',
		'c2pa'                     => 'C2PA',
		'content-authenticity'     => 'Autenticidad del contenido',
		'creation-time-capture'    => 'Registro en el momento de crear',
		'cryptographic-signatures' => 'Firmas criptográficas',
		'digital-identity'         => 'Identidad digital',
		'fair-use'                 => 'Uso legítimo (fair use)',
		'freelance-business'       => 'Trabajo independiente',
		'independent-artists'      => 'Artistas independientes',
		'legacy-catalog'           => 'Catálogo existente',
		'music-distribution'       => 'Distribución de música',
		'music-industry'           => 'Industria musical',
		'music-metadata'           => 'Metadata musical',
		'music-production'         => 'Producción musical',
		'music-rights'             => 'Derechos musicales',
		'music-royalties'          => 'Regalías musicales',
		'practical'                => 'Guías prácticas',
		'provenance-adoption'      => 'Adopción de la Firma de Origen',
		'standards'                => 'Estándares',
		'verification-limits'      => 'Límites de la verificación',
		'writing'                  => 'Escritura',
	);
}

/**
 * A tag's name for a Spanish reader. Plain text: escape it where it is printed.
 *
 * @param WP_Term $tag The tag.
 * @return string
 */
function sn_note_es_tag_label( WP_Term $tag ): string {
	return sn_note_es_tag_labels()[ $tag->slug ] ?? $tag->name;
}
