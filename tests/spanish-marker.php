<?php
/**
 * Every page that code prints, drawn in Spanish with a mark around each
 * sentence that was asked for: no visible sentence is without one, each has its
 * Spanish in languages/es/, and none reaches what is stored, cached or mailed.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/spanish-marker.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/spanish-page.php';
require SNT_PATH . 'inc/spanish-text.php';
require __DIR__ . '/lib/spanish-marks.php';
require __DIR__ . '/lib/spanish-stats-site.php';
require __DIR__ . '/lib/spanish-coded-site.php';
require __DIR__ . '/lib/spanish-verify-site.php';
require __DIR__ . '/lib/spanish-provenance-site.php';

echo "The check itself\n";
draw( 'es' );
ok( array( 'and a title', 'Bare words' ) === bare_text( '<p title="and a title">Bare words</p><p>⟦Dicho ⟦dentro⟧ así⟧ 12.345</p><script>var x;</script>' ), 'a sentence nobody asked for is found, in the text and in what is read aloud' );
ok( array() === bare_text( '<p>Plataforma</p><p><span lang="en">Not translated yet</span></p><p>Google</p>', array( 'Google' ) ), 'one from the lookup, one marked as English and a name are not' );
undraw();
$GLOBALS['ever'] = array();

echo "\nThe pages\n";
surface( '/estadisticas/', static fn() => stats_page(), array( 'Google-Extended', 'Google', 'Estados Unidos', 'Alemania', 'La nota uno', 'Privacidad', ' min 05 s' ) );
$GLOBALS['transients'][ SN_PUBLIC_STATS_CACHE_KEY ] = array( 'none' => true );
surface( 'the same page, nothing measured', static fn() => call_user_func( $GLOBALS['shortcodes']['sn_public_stats'] ) );
surface( 'its calendar, every day read, from a Wednesday to a Thursday', static fn() => sn_public_stats_rhythm_html( array( 'daily' => array( '2026-12-02' => 10, '2026-12-03' => 20 ) ) ) );
$machines = array( 'views' => 12, 'machines' => array( 'total' => 9, 'split' => array( 'verified' => 4, 'unverified' => 5 ), 'train' => array( 'claimed' => 3, 'verified' => 1, 'unverified' => 2 ) ) );
surface( 'its machine reads, from a snapshot with fewer parts', static fn() => sn_public_stats_machines_html( $machines ) . sn_public_stats_training_html( $machines ) );
$colophon = array( 'Signal & Noise Tools', 'ab12ab12', 'b12ab12' );
surface( '/colofon/', static fn() => sn_colophon_shortcode(), $colophon );
$GLOBALS['fonts'] = array( 'heading' => array( 'name' => 'Bebas Neue', 'fontFace' => array( 1 ) ), 'body' => array( 'name' => 'Georgia' ) );
surface( 'the same page, with a font of the reader\'s computer', static fn() => sn_colophon_shortcode(), $colophon );
unset( $GLOBALS['fonts'] );
surface( '/verificar/', static fn() => verify_page(), VERIFY_NAMES );
surface( '/madurez/', static fn() => sn_maturity_index_shortcode() );
$board = surface( '/madurez/hoja-de-ruta/', static fn() => sn_maturity_roadmap_shortcode() );
ok( false === strpos( $board, 'lang="en"' ), 'every line of the board in the code has its Spanish' );
$formats = static fn( $draw ) => implode( '', array_map( static fn( $f ) => $draw( array( 'format' => $f ) ), array( 'full', 'table', 'principles', 'scope', 'compact' ) ) );
foreach ( array( 'analitica' => 'analytics', 'firma-y-verificacion' => 'prov', 'ia' => 'ai', 'operaciones' => 'ops', 'accesibilidad' => 'a11y', 'aprendizaje-automatico' => 'ml', 'lectura-por-maquinas' => 'machine' ) as $slug => $page ) {
	surface( "/madurez/$slug/", static fn() => $formats( "sn_{$page}_maturity_shortcode" ), OPERATORS );
}
$machine = static fn() => sn_machine_maturity_shortcode();
draw( 'es' );
$html = $machine();
undraw();
ok( false !== strpos( $html, 'leyeron las condiciones publicadas de este sitio 12 veces en los últimos 30 días. Última medición: hace 3 días.' ), 'the count of reads and its age are one Spanish sentence' );
ok( false !== strpos( $html, 'OpenAI leyó este sitio 13.000 veces y nunca mandó un lector de vuelta.' ), 'a count of machine reads takes the Spanish form of a number' );
foreach ( array( 'measured once, an hour ago' => array( 'captured_at' => time() - 7 * HOUR_IN_SECONDS, 'by_surface' => array( 'robots' => 1 ) ), 'measured, none' => array( 'captured_at' => time() ), 'never measured' => null ) as $when => $snap ) {
	$GLOBALS['options']['sn_mr_snapshot'] = $snap;
	surface( "the same page, $when", $machine, OPERATORS );
}
surface( 'its sentence for one operator that has no count', static fn() => snt_mr_giveback_sentence( array( 'label' => 'OpenAI', 'status' => 'not_measurable' ) ) . snt_mr_giveback_sentence( array( 'label' => 'OpenAI' ) ) );

surface( 'the steps of /firma-de-origen/', static fn() => sn_prov_verify_shortcode( array() ), array( 'Ed25519', 'KEY=', 'vN.json', 'payload.algo', 'sn-normalize-v1', 'sn-normalize-v2', 'content_hash', 'signature', 'ots verify vN.ots' ) );
foreach ( array( 'one' => array( 'documents' => 1, 'all_time' => 1, 'last_30' => 1 ), 'many' => array( 'documents' => 3, 'all_time' => 40, 'last_30' => 7 ), 'no last 30 days' => array( 'documents' => 3, 'all_time' => 40, 'last_30' => null ) ) as $n => $reading ) {
	surface( "its line of DOI downloads, $n", static fn() => snt_prov_doi_line_html( $reading, array( 'label' => '' ) ), array( 'Zenodo' ) );
}
surface( 'the reading time', static fn() => '<p class="sn-note-meta-line">' . $GLOBALS['shortcodes']['sn_reading_time']( array() ) . '</p>' );
surface( 'the reading path of a note', static fn() => snt_ml_reading_path_shortcode(), array( 'Alpha & the <Signal>', 'La nota uno', 'A path' ) );

echo "\nThe label of the DOI line, which the owner writes\n";
$GLOBALS['options'][ SNT_PROV_DOI_OPT ] = array( 'label' => ' Open record ' );
ok( array( array( 'en' => 'Open record', 'where' => 'DOI downloads line' ) ) === sn_es_missing(), 'it is one of the stored sentences to translate' );
$label = static function ( $lang ) {
	draw( $lang );
	$html = snt_prov_doi_line_html( array( 'documents' => 3, 'all_time' => 40, 'last_30' => null ), snt_prov_doi_settings() );
	undraw();
	return $html;
};
ok( false !== strpos( $label( 'es' ), '<span class="sn-doi-proof__label"><span lang="en">Open record</span></span> 3 documentos con DOI · 40 descargas en total' ), 'until then the Spanish page says it in English, marked as English' );
ok( false !== strpos( $label( 'en' ), '<span class="sn-doi-proof__label">Open record</span> 3 documents with DOIs · 40 downloads all time' ), 'the English page is as it was' );
$GLOBALS['options'][ SNT_PROV_DOI_OPT ] = array( 'label' => 'Open record', 'enabled' => false );
ok( array() === sn_es_missing(), 'with the line off there is nothing to translate' );
unset( $GLOBALS['options'][ SNT_PROV_DOI_OPT ] );

echo "\nA roadmap line the owner changed\n";
$code   = sn_maturity_roadmap_static_board();
$edited = $code;
$edited['Analytics']['done'][0] = 'A line only the setting has';
$GLOBALS['options']['snt_maturity_roadmap_board'] = array( 'v' => 2, 'board' => $edited, 'base' => $code );
$board = surface( 'the board with it', static fn() => sn_maturity_roadmap_shortcode() );
ok( 1 === substr_count( $board, 'lang="en"' ) && false !== strpos( $board, '<li><span lang="en">A line only the setting has</span></li>' ), 'it is said in English and marked as English; the rest is in Spanish' );
ok( array( array( 'en' => 'A line only the setting has', 'where' => 'Roadmap' ) ) === sn_es_missing(), 'and it is the one sentence still to translate' );
draw( 'es' );
$es = sn_maturity_roadmap_board();
undraw();
ok( $es === sn_maturity_roadmap_board() && array_keys( $code ) === array_keys( $es ), 'the board itself is the same in both languages' );
$index = static function ( $lang ) {
	draw( $lang );
	$html = sn_maturity_index_shortcode();
	undraw();
	return $html;
};
ok( 7 === substr_count( $index( 'en' ), 'class="sn-maturity-ladder"' ) && 7 === substr_count( $index( 'es' ), 'class="sn-maturity-ladder"' ), 'every family of the index finds its lines in the board, in both languages' );
ok( false !== strpos( $index( 'en' ), '5 done' ) && false !== strpos( $index( 'es' ), '5 hechos' ), 'and counts them in words' );
unset( $GLOBALS['options']['snt_maturity_roadmap_board'] );

echo "\nThe colophon's links and its plain text\n";
draw( 'es' );
$items = sn_colophon_items();
foreach ( sn_colophon_links() as $slug => $links ) {
	foreach ( $links as $link ) {
		ok( false !== strpos( $items[ $slug ][1], $link[0] ), "the row holds the words of its link: $link[0]" );
	}
}
ok( array( 'Platform', 'Code' ) === array_slice( array_keys( sn_colophon_plain_facts() ), 0, 2 ), 'the plain facts, one file for the site, stay in English' );
undraw();

echo "\nEvery sentence of the files was drawn\n";
$never = never_drawn();
ok( array() === $never, count( $GLOBALS['ever'] ) . ' sentences' . ( $never ? '; not drawn by any page above: ' . implode( ' / ', $never ) : '' ) );

result();
