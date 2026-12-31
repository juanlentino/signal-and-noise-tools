<?php
/**
 * Signal & Noise Tools: the Spanish notes and Pages that get another address or
 * another title. Data only; inc/note-es-rename.php reads it.
 *
 * Loaded by inc/note-es-mend.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address on the site => what it becomes. A row is used once, and again when it
 * changes, so one that was used can stay. What moved is found at the address it
 * has now: a second move is a new row.
 *
 *   'address'  The new address, whole, or the same one. Only its last part is
 *              read: a Page stays below the Page it is under, which has a row of
 *              its own when it changes too.
 *   'title'    array( as it is stored now, as it will be ). It changes only
 *              where it reads letter by letter as on the left.
 *   'search_title', 'card_title', 'summary'
 *              The same, for a row that changes them too.
 *
 * A Page that is in sn_lang_pages() has there the new address and title.
 *
 * @return array<string,array>
 */
function sn_note_es_renames(): array {
	$music = 'notas/la-musica-tiene-un-problema-de-metadata-que-vale-miles-de-millones-de-dolares';
	return (array) apply_filters(
		'sn_note_es_renames',
		array(
			$music => array(
				'address' => $music,
				'title'   => array( 'La música tiene un problema de metadata que vale miles de millones de dólares', 'La música tiene un problema de metadata que cuesta miles de millones de dólares' ),
			),
			'llamada' => array(
				'address' => 'llamada',
				'title'   => array( 'Llamada', 'Reservá una llamada de 15 minutos' ),
			),
			'hecho-sobre-el-core' => array(
				'address' => 'hecho-sobre-el-core',
				'title'   => array( 'Hecho sobre el core', 'Hecho sobre el core de WordPress' ),
			),
			'notas/dos-tipos-de-procedencia' => array(
				'address' => 'notas/dos-tipos-de-verificacion',
				'title'   => array( 'Dos tipos de procedencia', 'Dos tipos de verificación' ),
			),
			'notas/la-procedencia-tiene-que-seguir-siendo-optativa' => array(
				'address' => 'notas/la-firma-de-origen-tiene-que-ser-optativa',
				'title'   => array( 'La procedencia tiene que seguir siendo optativa', 'La Firma de Origen tiene que seguir siendo optativa' ),
			),
			'notas/por-que-las-plataformas-esperan-para-adoptar-la-procedencia' => array(
				'address' => 'notas/por-que-las-plataformas-esperan',
				'title'   => array( 'Por qué las plataformas esperan para adoptar la procedencia', 'Por qué las plataformas esperan para adoptar la Firma de Origen' ),
			),
			'notas/la-procedencia-es-para-las-personas-no-contra-la-ia' => array(
				'address' => 'notas/la-firma-de-origen-es-para-las-personas',
				'title'   => array( 'La procedencia es para las personas, no contra la IA', 'La Firma de Origen es para las personas, no contra la IA' ),
			),
			'notas/donde-tiene-que-registrarse-la-procedencia' => array(
				'address' => 'notas/donde-tiene-que-hacerse-la-firma-de-origen',
				'title'   => array( 'Dónde tiene que registrarse la procedencia', 'Dónde tiene que hacerse la Firma de Origen' ),
			),
			'notas/la-procedencia-es-un-problema-del-cfo' => array(
				'address' => 'notas/la-firma-de-origen-es-un-problema-del-cfo',
				'title'   => array( 'La procedencia es un problema del CFO', 'La Firma de Origen es un problema del CFO' ),
			),
			'notas/la-procedencia-firma-la-afirmacion-no-la-verdad' => array(
				'address' => 'notas/la-firma-de-origen-dice-quien-lo-dijo',
				'title'   => array( 'La procedencia firma la afirmación, no la verdad', 'La Firma de Origen dice quién lo dijo, no si es verdad' ),
			),
			'madurez/prueba-de-origen' => array(
				'address' => 'madurez/firma-y-verificacion',
				'title'   => array( 'Prueba de origen', 'Firma y verificación' ),
			),
		)
	);
}
