<?php
/**
 * Standalone test: a Spanish note or Page gets a new address and a new title
 * from one table (inc/note-es-rename-table.php, inc/note-es-rename.php). The old
 * address leads to the new one, what a person changed stays, an address in use
 * is not taken, and a text of the engine's stays the engine's.
 *
 * Run: php tests/note-es-rename.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
$table = sn_note_es_renames(); // The one that ships.
require __DIR__ . '/lib/note-es-moves.php';
$w = &$GLOBALS['w'];

echo "Group: a note and a Page\n";
$fresh();
$note = $at( 'notas/la-procedencia-viaja', array( 'title' => 'La procedencia viaja', 'excerpt' => 'Resumen.', 'meta' => array( '_sn_seo_title' => 'Buscar', '_sn_og_card_title' => 'Tarjeta' ) ) );
$up   = $at( 'madurez', array( 'english' => 'maturity' ) );
$page = $at( 'madurez/origen', array( 'english' => 'maturity/origin', 'title' => 'Origen' ) );
$rows = array(
	'notas/la-procedencia-viaja' => array( 'address' => 'notas/la-firma-viaja', 'title' => array( 'La procedencia viaja', 'La firma viaja' ) ),
	'madurez/origen'             => array( 'address' => 'madurez/firma', 'title' => array( 'Origen', 'Firma' ) ),
);
$admin();
ok( 'la-firma-viaja' === $name( $note ) && 'La firma viaja' === $title( $note ) && 'publish' === get_post_status( $note ), 'the note has its new address and title, and stays published' );
ok( 'madurez/firma' === $name( $page ) && 'Firma' === $title( $page ) && $up === (int) get_post( $page )->post_parent, 'so does the Page, below the same one' );
ok( snt_test_leads( 'notas/la-procedencia-viaja', $note ) && snt_test_leads( 'madurez/origen', $page ), 'the old address of each leads to it' );
ok( ! sn_note_es_hand_edited( $note ) && ! sn_note_es_hand_edited( $page ), 'neither counts as edited by hand' );
ok( 'Resumen.' === get_post( $note )->post_excerpt && 'Buscar' === get_post_meta( $note, '_sn_seo_title', true ) && 'Tarjeta' === get_post_meta( $note, '_sn_og_card_title', true ) && array() === $why(), 'its summary, search title and card title are as they were, and nothing is written down as refused' );
$to = static fn( $href ) => sn_lang_link_target( $href )['url'] ?? '';
ok( 'https://example.test/notas/la-firma-viaja/' === $to( '/notes/note-1/' ) && 'https://example.test/madurez/firma/' === $to( '/maturity/origin/' ), 'a link to the English address leads to the new Spanish one, on every page that has it' );

echo "\nGroup: the other fields, when the table names them\n";
$fresh();
$note = $at( 'notas/uno', array( 'title' => 'Uno', 'excerpt' => 'Resumen.', 'meta' => array( '_sn_seo_title' => 'Buscar', '_sn_og_card_title' => 'A mano' ) ) );
$rows = array( 'notas/uno' => array( 'address' => 'notas/uno', 'summary' => array( 'Resumen.', 'Otro "resumen" \\ más.' ), 'search_title' => array( 'Buscar', 'Encontrar' ), 'card_title' => array( 'Tarjeta', 'Otra' ) ) );
$admin();
ok( 'Otro "resumen" \\ más.' === get_post( $note )->post_excerpt && 'Encontrar' === get_post_meta( $note, '_sn_seo_title', true ) && ! sn_note_es_hand_edited( $note ), 'they change, and the text is still the engine\'s' );
ok( 'A mano' === get_post_meta( $note, '_sn_og_card_title', true ) && 'Uno' === $title( $note ) && 'uno' === $name( $note ), 'one that reads otherwise than the table says stays, and so does what the table does not name' );

echo "\nGroup: what a person changed\n";
$fresh();
$mine  = $at( 'notas/dos', array( 'title' => 'Dos' ) );
wp_update_post( array( 'ID' => $mine, 'post_title' => 'Mi título' ) );
$moved = $at( 'notas/mi-direccion', array( 'title' => 'Tres' ) );
$draft = $at( 'notas/cuatro', array( 'title' => 'Cuatro', 'status' => 'draft' ) );
$plain = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Lab', 'post_name' => 'lab' ) );
$rows  = array(
	'notas/dos'    => array( 'address' => 'notas/dos-bis', 'title' => array( 'Dos', 'Dos bis' ) ),
	'notas/tres'   => array( 'address' => 'notas/tres-bis', 'title' => array( 'Tres', 'Tres bis' ) ),
	'notas/cuatro' => array( 'address' => 'notas/cuatro-bis', 'title' => array( 'Cuatro', 'Cuatro bis' ) ),
	'lab'          => array( 'address' => 'laboratorio', 'title' => array( 'Lab', 'Laboratorio' ) ),
);
$admin();
ok( 'Mi título' === $title( $mine ) && 'dos-bis' === $name( $mine ) && sn_note_es_hand_edited( $mine ), 'a title you changed stays, the address moves, and the text is still yours' );
ok( 'mi-direccion' === $name( $moved ) && 'Tres' === $title( $moved ), 'a note you gave another address stays as it is' );
ok( 'cuatro-bis' === $name( $draft ) && 'draft' === get_post_status( $draft ), 'a draft is renamed too, and stays a draft' );
ok( 'lab' === $name( $plain ) && 'Lab' === $title( $plain ), 'a Page that is not the Spanish side of another is not touched' );

echo "\nGroup: an address in use\n";
$fresh();
$taken = array( 'nota' => 'slug taken', 'pagina' => 'slug taken', 'archivo' => 'slug taken', 'reenvio' => 'redirect exists', 'feed' => 'slug taken', 'de-otra' => 'redirect exists' );
$list  = $at( 'notas', array( 'english' => 'notes' ) );
$at( 'notas/nota' ); $at( 'notas/pagina', array( 'english' => 'notes/page' ) );
wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_name' => 'archivo', 'post_parent' => $list ) );
$w['redirects'][] = '/notas/reenvio'; update_post_meta( $at( 'notas/otra' ), '_wp_old_slug', 'de-otra' );
$ids = array();
foreach ( $taken as $slug => $reason ) { $ids[ $slug ] = $at( "notas/v-$slug", array( 'title' => "V $slug" ) ); $rows[ "notas/v-$slug" ] = array( 'address' => "notas/$slug", 'title' => array( "V $slug", "N $slug" ) ); }
$admin();
foreach ( $taken as $slug => $reason ) { ok( "v-$slug" === $name( $ids[ $slug ] ) && $reason === ( $why()[ "notas/$slug" ] ?? '' ) && "N $slug" === $title( $ids[ $slug ] ), "notas/$slug: the note keeps its address, \"$reason\" is written down, and its title changes" ); }
wp_update_post( array( 'ID' => $ids['de-otra'], 'post_name' => 'de-otra' ) ); $w['meta'][ $ids['de-otra'] ]['_wp_old_slug'] = 'v-de-otra';
$rows = array( 'notas/de-otra' => array( 'address' => 'notas/v-de-otra' ) ); $admin();
ok( 'v-de-otra' === $name( $ids['de-otra'] ), 'an address that the note itself had before is free for it' );

echo "\nGroup: a Page and the one below it\n";
$fresh();
$up = $at( 'arriba', array( 'english' => 'above' ) ); $under = $at( 'arriba/abajo', array( 'english' => 'above/below' ) );
$w['opt'][ SN_LANG_SEED_OPT ] = array( 'created' => array( 'arriba' => $up, 'arriba/abajo' => $under ), 'skipped' => array( 'cima' => 'already paired' ), 'queued' => 5 );
$rows = array( 'arriba' => array( 'address' => 'cima' ), 'arriba/abajo' => array( 'address' => 'cima/base' ) );
$admin();
ok( 'cima' === $name( $up ) && 'cima/base' === $name( $under ) && snt_test_leads( 'arriba', $up ) && snt_test_leads( 'arriba/abajo', $under ), 'both move, in one run, and each old address is remembered' );
$kept = $w['opt'][ SN_LANG_SEED_OPT ];
ok( array( 'cima' => $up, 'cima/base' => $under ) == $kept['created'] && array() === $kept['skipped'] && 5 === $kept['queued'], 'what the seed wrote down follows them' );

echo "\nGroup: the table that ships\n";
$expected = array( // Address on the site, new address, title on the site, new title.
	array( 'notas/dos-tipos-de-procedencia', 'notas/dos-tipos-de-verificacion', 'Dos tipos de procedencia', 'Dos tipos de verificación' ),
	array( 'notas/la-procedencia-tiene-que-seguir-siendo-optativa', 'notas/la-firma-de-origen-tiene-que-ser-optativa', 'La procedencia tiene que seguir siendo optativa', 'La Firma de Origen tiene que seguir siendo optativa' ),
	array( 'notas/por-que-las-plataformas-esperan-para-adoptar-la-procedencia', 'notas/por-que-las-plataformas-esperan', 'Por qué las plataformas esperan para adoptar la procedencia', 'Por qué las plataformas esperan para adoptar la Firma de Origen' ),
	array( 'notas/la-procedencia-es-para-las-personas-no-contra-la-ia', 'notas/la-firma-de-origen-es-para-las-personas', 'La procedencia es para las personas, no contra la IA', 'La Firma de Origen es para las personas, no contra la IA' ),
	array( 'notas/donde-tiene-que-registrarse-la-procedencia', 'notas/donde-tiene-que-hacerse-la-firma-de-origen', 'Dónde tiene que registrarse la procedencia', 'Dónde tiene que hacerse la Firma de Origen' ),
	array( 'notas/la-procedencia-es-un-problema-del-cfo', 'notas/la-firma-de-origen-es-un-problema-del-cfo', 'La procedencia es un problema del CFO', 'La Firma de Origen es un problema del CFO' ),
	array( 'notas/la-procedencia-firma-la-afirmacion-no-la-verdad', 'notas/la-firma-de-origen-dice-quien-lo-dijo', 'La procedencia firma la afirmación, no la verdad', 'La Firma de Origen dice quién lo dijo, no si es verdad' ),
	array( 'madurez/prueba-de-origen', 'madurez/firma-y-verificacion', 'Prueba de origen', 'Firma y verificación' ),
);
foreach ( $expected as list( $old, $new, $was, $is ) ) { ok( array( 'address' => $new, 'title' => array( $was, $is ) ) === ( $table[ $old ] ?? null ), "$old becomes $new, \"$is\"" ); }
$to = array_column( $table, 'address' );
ok( $to === array_unique( $to ) && $to === preg_grep( '~^[a-z0-9-]+(/[a-z0-9-]+)*$~D', $to ), 'no two rows want one address, and each is made of a to z, figures and hyphens' );
ok( ! isset( $table['notas/la-procedencia-es-la-mitad-equivocada'] ), 'the note on the art market keeps its title, where the word is the trade\'s own' );
$fresh(); $rows = $table; $spanish = array_column( sn_lang_pages(), 'title', 'path' );
ok( array() === array_filter( $table, static fn( $row, $old ) => dirname( $row['address'] ) !== ( $table[ dirname( $old ) ]['address'] ?? dirname( $old ) ) || sanitize_title( basename( $row['address'] ) ) !== basename( $row['address'] ), ARRAY_FILTER_USE_BOTH ), 'each address is one, below the same Page as before' );
ok( array() === array_filter( $table, static fn( $row ) => ! str_starts_with( $row['address'], 'notas/' ) && $row['title'][1] !== ( $spanish[ $row['address'] ] ?? '' ) ), 'the list of Pages says the same addresses and titles' );
$at( 'madurez', array( 'english' => 'maturity' ) ); $ids = array();
foreach ( $table as $old => $row ) { $ids[ $old ] = $at( $old, array( 'title' => $row['title'][0] ) + ( str_starts_with( $old, 'notas/' ) ? array() : array( 'english' => array_search( $row['address'], array_map( static fn( $r ) => $r['path'], sn_lang_pages() ), true ) ) ) ); }
$admin();
ok( array() === array_filter( $table, static fn( $row, $old ) => $row['title'][1] !== $title( $ids[ $old ] ) || basename( $row['address'] ) !== get_post( $ids[ $old ] )->post_name, ARRAY_FILTER_USE_BOTH ) && array() === $why(), 'every row does what it says, and none is refused' );
done();
