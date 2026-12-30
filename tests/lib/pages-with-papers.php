<?php
/**
 * The map of the Spanish Pages with a hub, its papers and a page under it in
 * front: a tree that is translated from its root, which the site's own map does
 * not have now. A suite requires this after its hooks and before it reads the map.
 */
add_filter(
	'sn_lang_pages',
	static fn( $rows ) => array(
			'provenance'                      => array( 'procedencia', 'Procedencia' ),
			'provenance/over-detection'       => array( 'procedencia/over-detection', '=' ),
			'provenance/as-substrate'         => array( 'procedencia/as-substrate', '=' ),
			'provenance/without-institutions' => array( 'procedencia/without-institutions', '=' ),
			'provenance/objections'           => array( 'procedencia/objeciones', 'Objeciones' ),
	) + $rows
);
