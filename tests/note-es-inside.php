<?php
/**
 * Standalone test: a block with several texts (a table, a list, a section, a
 * drawing) whose English changed, in a note that a person edited
 * (inc/note-es-translate-inside.php). Each text is compared with the one that
 * stood in its place, and a Spanish text goes where its English one went.
 *
 * Run: php tests/note-es-inside.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';
$tab  = static fn( ...$rows ) => "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody>" . implode( '', array_map( static fn( $r ) => '<tr><td>' . implode( '</td><td>', $r ) . '</td></tr>', $rows ) ) . "</tbody></table></figure>\n<!-- /wp:table -->\n\n";
$list = static fn( ...$t ) => "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( "\n\n", array_map( static fn( $x ) => "<!-- wp:list-item -->\n<li>$x</li>\n<!-- /wp:list-item -->", $t ) ) . "</ul>\n<!-- /wp:list -->\n\n";
$part = static fn( ...$t ) => "<!-- wp:group -->\n<div class=\"wp-block-group\">" . implode( "\n\n", array_map( static fn( $x ) => trim( $p( $x ) ), $t ) ) . "</div>\n<!-- /wp:group -->\n\n";
$draw = static fn( ...$t ) => "<!-- wp:html -->\n<svg viewBox=\"0 0 9 9\">" . implode( '', array_map( static fn( $x ) => "<text y=\"$x[0]\">$x[1]</text>", $t ) ) . "</svg>\n<!-- /wp:html -->\n\n";
$k    = 0;
$listed = static fn( $es ) => array_column( (array) ( get_post_meta( $es, SN_NOTE_ES_UNAPPLIED, true ) ?: array() ), 'reason' );
/** One change of the English, with its first text in the revisions: what one pass leaves, and what it cost. $first: the pass of the update, which finds nothing remembered but the marks. */
$run = static function ( $was, $hers, $now, $first = false ) use ( &$k, $make, $set, $body, $tick, $count, $state, $stale, $listed ) {
	list( $en, $es ) = $make( 'i' . ++$k, $was, $hers ); $set( $en, $body( $en ) ); $first ? delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE ) : null; $set( $en, $now ); $n = $count(); $tick();
	return array( 'en' => $en, 'es' => $es, 'state' => $state( $en ), 'stale' => $stale( $es ), 'asked' => $count() - $n, 'body' => $body( $es ), 'look' => $first ? array_filter( $listed( $es ), static fn( $why ) => ! str_contains( $why, 'Nota' ) && ! str_contains( $why, 'Short' ) ) : $listed( $es ), 'sent' => 0 === $count() - $n ? '' : end( $GLOBALS['w']['checked'] )['prompt'] );
};
$figures = static function ( $q ) { // A model that reads a figure: another one is a change, and the rest says the same.
	preg_match_all( '~<item n="(\d+)"[^>]*>(?:<was>.*?</was>)?<en>(.*?)</en><es>(.*?)</es></item>~s', $q, $m, PREG_SET_ORDER );
	return snt_test_same( $q, array_column( array_filter( $m, static fn( $x ) => preg_replace( '~\D~', '', $x[2] ) !== preg_replace( '~\D~', '', $x[3] ) ), 2, 1 ) );
};

echo "Group: a text changed into words that stand elsewhere\n";
$w['still'] = $figures;
$r = $run( $tab( array( 'Digital', '26%' ), array( 'Television', '25%' ) ), $tab( array( 'Lo digital', '26%' ), array( 'La tele', '25%' ) ), $tab( array( 'Digital', '25%' ), array( 'Television', '25%' ) ) );
ok( $tab( array( 'Lo digital', '25%' ), array( 'La tele', '25%' ) ) === $r['body'] && 1 === $r['asked'] && 1 === substr_count( $r['sent'], '<item' ) && str_contains( $r['sent'], '<was>26%</was><en>25%</en><es>26%</es>' ), 'a cell takes the figure of the row below it: that cell alone is asked about, and corrected' );
$r = $run( $p( $A ) . $p( "$C The net." ) . $part( 'The net.', $B ), $p( $a ) . $p( "$c La red, a mano." ) . $part( 'La red, sola.', $b ), $p( $A ) . $p( 'The net.' ) . $part( 'The net.', $B ) );
ok( 1 === $r['asked'] && 1 === substr_count( $r['sent'], '<item' ) && str_contains( $r['sent'], "<en>The net.</en><es>$c La red, a mano.</es>" ), 'a paragraph loses a sentence, and what is left stands in a section too: it is asked about' );
$half = explode( '. ', $B ); $two = array( 'La red sale diez monedas, a mano.', 'Aguanta dos inviernos, a mano.' ); $rows = static fn( $f ) => $tab( array( 'Digital', $f ), array( 'Television', '25%' ) );
list( $en, $es ) = $make( 'split', $p( $B ) . $rows( '26%' ), $p( $b ) . $rows( '26%' ) ); $set( $es, $p( $two[0] ) . $p( $two[1] ) . $rows( '26%' ) ); $set( $en, $p( "$half[0]." ) . $p( $half[1] ) . $rows( '25%' ) ); $tick();
ok( $p( $two[0] ) . $p( $two[1] ) . $rows( '25%' ) === $body( $es ) && 'done' === $state( $en ), 'the same beside a paragraph that was split in both: the cell is corrected all the same' );

echo "\nGroup: texts that change places\n";
foreach ( array(
	'two items of a list'      => array( $list( $A, $B, $C ), $list( $a, $b, $c ), $list( $A, $C, $B ), $list( $a, $c, $b ) ),
	'two paragraphs of a section' => array( $part( $A, $B, $C ), $part( $a, $b, $c ), $part( $B, $A, $C ), $part( $b, $a, $c ) ),
	'two rows, with a cell that both have' => array( $tab( array( 'The net of 1987', 'None' ), array( 'The boat of 1990', 'None' ) ), $tab( array( 'La red de 1987', 'Ninguna' ), array( 'El bote de 1990', 'Ninguno' ) ), $tab( array( 'The boat of 1990', 'None' ), array( 'The net of 1987', 'None' ) ), $tab( array( 'El bote de 1990', 'Ninguno' ), array( 'La red de 1987', 'Ninguna' ) ) ),
	'two labels that stand twice in it' => array( $draw( array( 1, 'SEL' ), array( 2, 'DIS' ), array( 3, 'SEL' ), array( 4, 'DIS' ) ), $draw( array( 1, 'ELE' ), array( 2, 'DIS' ), array( 3, 'ELE' ), array( 4, 'DIS' ) ), $draw( array( 2, 'DIS' ), array( 1, 'SEL' ), array( 3, 'SEL' ), array( 4, 'DIS' ) ), $draw( array( 2, 'DIS' ), array( 1, 'ELE' ), array( 3, 'ELE' ), array( 4, 'DIS' ) ) ),
	'two labels, each at its own point of the drawing' => array( $draw( array( 1, 'Boats' ), array( 2, 'Nets' ) ), $draw( array( 1, 'Botes' ), array( 2, 'Redes' ) ), $draw( array( 2, 'Nets' ), array( 1, 'Boats' ) ), $draw( array( 2, 'Redes' ), array( 1, 'Botes' ) ) ),
) as $how => list( $was, $hers, $now, $want ) ) {
	$r = $run( $was, $hers, $now ); ok( $want === $r['body'] && 'done' === $r['state'] && ! $r['look'], "$how: each Spanish text goes with its English one" );
}
$r = $run( $tab( array( 'Shows', '30%' ), array( 'Digital', '26%' ), array( 'Television', '20%' ) ), $tab( array( 'Lo vivo', '30%' ), array( 'Lo digital', '26%' ), array( 'La tele', '20%' ) ), $tab( array( 'Television', '40%' ), array( 'Shows', '28%' ), array( 'Digital', '20%' ) ) );
ok( $tab( array( 'La tele', '40%' ), array( 'Lo vivo', '28%' ), array( 'Lo digital', '20%' ) ) === $r['body'] && 1 === $r['asked'], 'a table sorted again with new figures: every row has its own name and figures' );
$w['still'] = null; $r = $run( $list( $A, $B ), $list( $a, $b ), $list( $B, str_replace( 'calm', 'rough', $A ) ) );
ok( $list( $b, $a ) === $r['body'] && str_contains( $r['sent'], "<was>$A</was>" ) && str_contains( $r['sent'], "<es>$a</es>" ), 'two change places and one of them is edited: it is asked about beside its own Spanish' );
$hers = $tab( array( 'El bote de 1990', '10 monedas' ), array( 'La red de 1987', '6 monedas' ) ); list( $en, $es ) = $make( 'both', $tab( array( 'The net of 1987', '6 coins' ), array( 'The boat of 1990', '10 coins' ) ), $tab( array( 'La red de 1987', '6 monedas' ), array( 'El bote de 1990', '10 monedas' ) ) );
$set( $en, $tab( array( 'The boat of 1990', '10 coins' ), array( 'The net of 1987', '6 coins' ) ) ); $set( $es, $hers ); $n = $count(); $tick();
ok( $hers === $body( $es ) && $n === $count() && 'done' === $state( $en ), 'the person sorted hers too, which its figures show: it stays as it is' );
$other = static fn( $q ) => snt_test_same( $q, array( 1 => array( 'is' => 'other', 'text' => '' ) ) );
$w['still'] = $other; $r = $run( $list( 'Up we go.', 'Down it is.' ), $list( 'Va para abajo.', 'Ahora arriba.' ), $list( 'Down it is.', 'Up we go.' ) ); $w['still'] = null;
ok( $list( 'Va para abajo.', 'Ahora arriba.' ) === $r['body'] && 'failed' === $r['state'] && 1 === $r['asked'], 'nothing in them tells whether she did: it is asked, and with a no nothing is written' );
$set( $r['es'], $r['body'] ); $tick(); ok( $list( 'Va para abajo.', 'Ahora arriba.' ) === $body( $r['es'] ) && 'done' === $state( $r['en'] ), 'saved by her: taken in the order it has' );

echo "\nGroup: a drawing of her own\n";
foreach ( array( 'known' => false, 'not known yet' => true ) as $how => $first ) {
	$hers = $draw( array( 7, 'Botes' ), array( 8, 'Redes' ) ); $r = $run( $draw( array( 1, 'Boats' ), array( 2, 'Nets' ) ), $hers, $draw( array( 2, 'Nets' ), array( 1, 'Boats' ) ), $first );
	ok( $hers === $r['body'] && 'done' === $r['state'] && 1 === count( $r['look'] ), "its labels are written in another order in English, and what it was is $how: hers stays, and it is listed" );
	$set( $r['en'], $body( $r['en'] ) . $p( $A ) ); $tick(); ok( str_starts_with( $body( $r['es'] ), $hers ) && 'done' === $state( $r['en'] ) && 1 === count( array_filter( $listed( $r['es'] ), static fn( $why ) => str_contains( $why, 'Botes' ) ) ), 'and it is still listed after the next change' );
}
$w['still'] = null;

echo "\nGroup: the first pass, when the links and the drawing of before are not known\n";
$link = static fn( $to, $t ) => $p( "<a href=\"/$to/\">$t</a>" );
foreach ( array(
	'a link'    => array( $link( 'old', 'See the net before the boats leave.' ), $link( 'old', 'Mirá la red, a mano.' ), $link( 'new', 'See the net before the boats leave.' ), 'another link or mark' ),
	'a drawing' => array( $draw( array( 1, 'Boats' ) ), $draw( array( 1, 'Botes' ) ), $draw( array( 9, 'Boats' ) ), 'The drawing, the picture' ),
) as $what => $x ) {
	foreach ( array( 'changed', 'as it was' ) as $how ) {
		list( $en, $es ) = $make( 'f' . ++$k, $x[0] . $p( $A ), $x[1] . $p( $a ) ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
		$set( $en, 'changed' === $how ? $x[2] . $p( $A ) : $x[0] . $p( $A ) . $p( $C ) ); $tick(); $said = implode( ' ', sn_note_es_to_look_at( $es ) );
		ok( 'done' === $state( $en ) && str_starts_with( $body( $es ), $x[1] . rtrim( $p( $a ) ) ) && ( 'changed' === $how ? str_contains( $said, $x[3] ) : '' === $said ), "$what, $how: the Spanish stays, and " . ( 'changed' === $how ? 'the list says so' : 'there is nothing to look at' ) );
	}
}

foreach ( array( 'the model says the same' => array( '', 1 ), 'a correction with the old link' => array( 'Mirá <a href="/old/">las doce redes</a>, a mano.', 2 ), 'a correction that has the new one' => array( 'Mirá <a href="/new/">las doce redes</a>, a mano.', 0 ) ) as $how => list( $answer, $told ) ) {
	$hers = $p( 'Mirá <a href="/old/">las diez redes</a>, a mano.' ); // Its words and its link change in one edit.
	list( $en, $es ) = $make( 'f' . ++$k, $p( 'See <a href="/old/">the ten nets</a>.' ) . $p( $A ), $hers . $p( $a ) ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
	$set( $en, $p( 'See <a href="/new/">the twelve nets</a>.' ) . $p( $A ) ); $w['still'] = '' === $answer ? null : static fn( $q ) => snt_test_same( $q, array( substr_count( $q, '<item ' ) => $answer ) ); $tick(); $w['still'] = null;
	$said = implode( ' ', sn_note_es_to_look_at( $es ) );
	ok( 'done' === $state( $en ) && $body( $es ) === ( 1 === $told ? $hers : $p( $answer ) ) . $p( $a ) && str_contains( $said, $told ? 'another link or mark' : 'This text was corrected' ), "its words and its link, and $how: " . ( 1 === $told ? 'her text stays' : 'it is written' ) . ', and the list says so' );
}

done();
