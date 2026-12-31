<?php
/**
 * The map of the Spanish Pages with the research hub, its papers and its
 * objections in front: a tree that is translated from its root. The rows are
 * the site's own; only their order changes. A suite requires this after its
 * hooks and before it reads the map.
 */
add_filter(
	'sn_lang_pages',
	static fn( $rows ) => array_filter( $rows, static fn( $en ) => str_starts_with( $en, 'provenance' ), ARRAY_FILTER_USE_KEY ) + $rows
);
