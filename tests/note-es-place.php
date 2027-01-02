<?php
/**
 * Standalone test: which Spanish text is the one of an English text that
 * changed, in a note that a person edited (inc/note-es-translate-place.php).
 * When that is not clear nothing is written, and what a person made of the
 * Spanish (a group, a term of its own, a hidden block) stays.
 *
 * Run: php tests/note-es-place.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';
$word  = static fn( $t, $d, $hide = false ) => '<!-- wp:signal-noise/term {' . ( $hide ? '"metadata":{"blockVisibility":false},' : '' ) . '"term":"' . $t . '","definition":"' . $d . '"} /-->' . "\n\n";
$D     = 'The lamp is lit at seven by the oldest of the fishermen.'; $d = 'El farol lo prende a las siete el más viejo de los pescadores, escrito a mano.';
$half  = explode( '. ', $B ); $half[0] .= '.';
$shown = static fn( $es ) => 'publish' === get_post_status( $es ) ? sn_scheduled_visible_content( $body( $es ) ) : '';
/** One change of the English, with its first text in the revisions: what one pass leaves, and what it cost. */
$run = static function ( $was, $es_body, $now ) use ( &$k, $make, $set, $body, $tick, $count, $state, $stale ) {
	list( $en, $es ) = $make( 'n' . ++$k, $was, $es_body ); $set( $en, $body( $en ) ); $set( $en, $now ); $n = $count(); $tick();
	return array( 'en' => $en, 'es' => $es, 'same' => $es_body === $body( $es ), 'state' => $state( $en ), 'stale' => $stale( $es ), 'asked' => $count() - $n, 'body' => $body( $es ), 'why' => sn_note_es_state( $en )['reason'] );
};
$refused = static fn( $r ) => $r['same'] && 'failed' === $r['state'] && $r['stale'] && 0 === $r['asked'] && str_contains( $r['why'], 'not clear which' );
$k = 0;

echo "Group: a text of the person that no English one claims\n";
$three = array( $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) ); $B2 = str_replace( 'ten', 'twelve', $B );
foreach ( array(
	'split in two'                 => $p( $A ) . $p( $half[0] ) . $p( $half[1] ) . $p( $C ),
	'joined with the one after it' => $p( $A ) . $p( "$B $C" ),
	'edited and moved to the top'  => $p( $B2 ) . $p( $A ) . $p( $C ),
	'a heading now, and edited'    => $p( $A ) . "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">$B2</h2>\n<!-- /wp:heading -->\n\n" . $p( $C ),
) as $how => $now ) {
	ok( $refused( $run( $three[0], $three[1], $now ) ), "$how: nothing is written or asked, and the list says why" );
}
$r = $run( $p( 'Up we go.' ) . $p( 'Down it is.' ) . $p( 'Here we are.' ), $p( 'Ahora arriba.' ) . $p( 'Va para abajo.' ) . $p( 'Acá estamos.' ), $p( 'Here we are, at last.' ) . $p( 'Up we go.' ) . $p( 'Down it is.' ) );
ok( $refused( $r ), 'as many as before, and too short to tell by their words: not taken by their place' );
$X = 'The registry opened in spring and took nine hundred claims in its first week, most of them from small labels.'; $Y = 'Nobody read them.';
$x = 'El registro abrió en primavera y en la primera semana recibió novecientos reclamos, casi todos de sellos chicos, a mano.'; $y = 'Nadie los leyó, a mano.';
$one = array( $p( $A ) . $p( "$X $Y" ) . $p( $C ), $p( $a ) . $p( "$x $y" ) . $p( $c ) ); $two = array( $p( $A ) . $p( $X ) . $p( $Y ) . $p( $C ), $p( $a ) . $p( $x ) . $p( $y ) . $p( $c ) );
foreach ( array(
	'split, with a short second part'              => array( $one, $two[0] ),
	'split and edited, with a short second part'   => array( $one, $p( $A ) . $p( str_replace( 'nine', 'six', $X ) ) . $p( $Y ) . $p( $C ) ),
	'split, and its second part is at the top now' => array( $one, $p( $Y ) . $p( $A ) . $p( $X ) . $p( $C ) ),
	'split, and the one after it went'             => array( $one, $p( $A ) . $p( $X ) . $p( $Y ) ),
	'joined with a short one'                      => array( $two, $one[0] ),
	'joined with a short one, the other way round' => array( $two, $p( $A ) . $p( "$Y $X" ) . $p( $C ) ),
	'joined with a short one, and a new one came'  => array( $two, $p( $A ) . $p( "$X $Y" ) . $p( $D ) . $p( $C ) ),
) as $how => list( $of, $now ) ) {
	ok( $refused( $run( $of[0], $of[1], $now ) ), "$how: nothing is written or asked, and the list says why" );
}
$Z = 'The harbor office closes at noon from May to the end of August.';
foreach ( array(
	'a sentence goes to the end of another paragraph'  => array( $p( $A ) . $p( "$X $Z" ) . $p( $C ), $p( $A ) . $p( $X ) . $p( "$C $Z" ) ),
	'two sentences change places'                      => array( $p( "$A $B" ) . $p( "$Z $X" ) . $p( $C ), $p( "$A $Z" ) . $p( "$B $X" ) . $p( $C ) ),
) as $how => list( $was, $now ) ) {
	$hers = $p( "$a $b" ) . $p( "$x La oficina del puerto cierra al mediodía, a mano." ) . $p( $c ); ok( $refused( $run( $was, $hers, $now ) ), "$how: nothing is written or asked, and the list says why" );
}
$r = $run( $p( $A ) . $p( "$X $Z" ) . $p( $C ), $p( $a ) . $p( "$x El puerto cierra al mediodía, a mano." ) . $p( $c ), $p( $A ) . $p( $X ) . $p( "$C Nobody reads it." ) );
ok( 'done' === $r['state'] && $r['same'] && 1 === $r['asked'], 'a sentence goes, and another one comes elsewhere: both paragraphs are asked about' );
$X2 = str_replace( 'nine hundred claims in its first week', 'six hundred claims in its first month', $X );
foreach ( array(
	'a correction quotes the words that went'      => 'Correction, December 31, 2026. An earlier version said the registry “took nine hundred claims in its first week”. Its own report gives six hundred, in a month.',
	'a pull quote repeats words that are still in' => 'Most of them from small labels.',
) as $how => $add ) {
	$r = $run( ...$one, ...array( $p( $A ) . $p( "$X2 $Y" ) . $p( $C ) . $p( $add ) ) );
	ok( 'done' === $r['state'] && str_starts_with( $r['body'], $one[1] ) && 4 === substr_count( $r['body'], '<p>' ), "$how, beside the text that changed: it is a new one" );
}

echo "\nGroup: one went and another one came\n";
$date = '<strong>Correction, December 31, 2026.</strong> '; $odd = 'An earlier version made a claim that the source does not support. The paragraph has been removed.'; $told = static fn( $t ) => $date . 'An earlier version said: “' . $t . '” The sentence has been removed.'; $E = 'The pier was painted again in May, and the man who did it asked for no money at all.';
$years = array( array( $p( $A ), $p( $B ), $p( "$C Not in 1987, 1990 or 2004." ) ), array( $p( $a ), $p( $b ), $p( "$c Ni en 1987, 1990 o 2004." ) ) ); $was = array_map( 'implode', $years );
foreach ( array( // English before and hers, English now, and what of hers stays.
	'a paragraph went, and a correction at the end says so'      => array( $was, $years[0][0] . $years[0][2] . $p( $date . $odd ), $years[1][0] . $years[1][2] ),
	'the last one went, and a correction stands in its place'    => array( $was, $years[0][0] . $years[0][1] . $p( $date . $odd ), $years[1][0] . $years[1][1] ),
	'the correction quotes the whole paragraph that went'        => array( $was, $years[0][0] . $years[0][2] . $p( $told( $B ) ), $years[1][0] . $years[1][2] ),
	'the last one went, and a correction that quotes it came'    => array( $was, $years[0][0] . $years[0][1] . $p( $told( "$C Not in 1987, 1990 or 2004." ) ), $years[1][0] . $years[1][1] ),
	'a paragraph went, and another one about something else came' => array( $was, $years[0][0] . $years[0][2] . $p( $E ), $years[1][0] . $years[1][2] ),
) as $how => list( $of, $now, $stay ) ) {
	$r = $run( $of[0], $of[1], $now ); ok( 'done' === $r['state'] && ! $r['stale'] && str_starts_with( $r['body'], $stay ) && 3 === substr_count( $r['body'], '<p>' ) && 2 === substr_count( $r['body'], 'a mano' ), "$how: the Spanish of the first goes, and the new one is translated" );
}
foreach ( array( 'changed' => "$X2 $Y", 'went' => $Y ) as $how => $now ) {
	$r = $run( ...$one, ...array( $p( $A ) . $p( $now ) . $p( $C ) . $p( $told( $X ) ) ) );
	ok( 'done' === $r['state'] && str_contains( implode( array_column( $w['checked'], 'prompt' ) ), "<en>$now</en><es>$x $y</es>" ) && 4 === substr_count( $r['body'], '<p>' ), "a sentence $how, and a correction quotes all of it: her paragraph is asked about, and the correction is a new one" );
}
foreach ( array( 'the last one' => array( 0, 1 ), 'one in the middle' => array( 0, 2 ) ) as $which => $keep ) {
	$pick = static fn( $side ) => implode( array_intersect_key( $side, array_flip( $keep ) ) ); $hers = $pick( $years[1] ) . $p( '<strong>Corrección, 31 de diciembre de 2026.</strong> Eso no estaba en la fuente, a mano.' );
	foreach ( array( 'a correction' => $odd, 'a correction that quotes it' => "$B $C Not in 1987, 1990 or 2004." ) as $what => $says ) {
		list( $en, $es ) = $make( 'did' . $keep[1] . md5( $what ), ...$was ); $set( $en, $body( $en ) ); $set( $es, $hers ); $set( $en, $pick( $years[0] ) . $p( $date . $says ) ); $tick();
		ok( $hers === $body( $es ) && 'done' === $state( $en ), "$which went, $what came, and she did the same in hers: it stays as it is" );
	}
}
$fix3 = array( $p( $A ) . $p( $date . $odd ), $p( $a ) . $p( '<strong>Corrección, 31 de diciembre de 2026.</strong> Eso no estaba en la fuente, a mano.' ) );
$r = $run( $fix3[0], $fix3[1], $p( $A ) . $p( $date . str_replace( 'The paragraph', 'That paragraph', $odd ) ) ); ok( $r['same'] && 1 === $r['asked'] && 'done' === $r['state'], 'a correction that was there is reworded: it keeps her Spanish' );
ok( $refused( $run( ...$was, ...array( $years[0][0] . $years[0][2] . $p( 'Nets are dear.' ) ) ) ), 'the new one is too short to tell that it is another one: not clear' );
list( $en, $es ) = $make( 'nowords', ...$was ); $set( $en, $years[0][0] . $years[0][2] . $p( $E ) ); $w['revisions'] = array(); $n = $count(); $tick();
ok( $was[1] === $body( $es ) && 'failed' === $state( $en ) && $n === $count(), 'nor when no revision says what went' );

list( $en, $es ) = $make( 'unknown', ...$three ); $set( $en, $p( $A ) . $p( $B ) . $p( str_replace( 'last', 'first', $C ) ) . $p( $D ) ); $w['revisions'] = array(); $n = $count(); $tick();
ok( $three[1] === $body( $es ) && 'failed' === $state( $en ) && $n === $count(), 'one changed and one came after it, and no revision says what it was: not clear' );
$r = $run( ...$three, ...array( $p( $A ) . $p( $B ) ) ); ok( $p( $a ) . $p( $b ) === $r['body'] && 'done' === $r['state'] && 1 === $r['asked'], 'one that only went is clear: its Spanish goes, once it was read (tests/note-es-gone.php)' );
$r = $run( ...$three, ...array( $p( $D ) . $three[0] ) ); ok( str_ends_with( $r['body'], $three[1] ) && 'done' === $r['state'], 'and so is one that only came' );

foreach ( array( 'after' => $p( $b ) . $p( $c ), 'before' => $p( $a ) . $p( $b ) ) as $where => $hers ) {
	$r = $run( $three[0] . $p( $D ), $hers . $p( $d ), $p( $A ) . $p( $C ) . $p( $D ) );
	ok( $refused( $r ), "the person had taken out one paragraph, and the one $where it goes from the English: not clear" );
	$n = $count(); $set( $r['es'], $p( $a ) . $p( $c ) . $p( $d ) ); $tick(); ok( 'done' === $state( $r['en'] ) && $p( $a ) . $p( $c ) . $p( $d ) === $body( $r['es'] ) && $n === $count(), 'put in order and saved: taken as it stands' );
}

echo "\nGroup: a table or a list that grew\n";
$tab = static fn( ...$rows ) => "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody>" . implode( '', array_map( static fn( $r ) => "<tr><td>$r[0]</td><td>$r[1]</td></tr>", $rows ) ) . "</tbody></table></figure>\n<!-- /wp:table -->\n\n";
$r = $run( $p( $A ) . $tab( array( 'The net', 'None' ), array( 'The boat', 'None' ) ), $p( $a ) . $tab( array( 'La red', 'Ninguna' ), array( 'El bote', 'Ninguno' ) ), $p( $A ) . $tab( array( 'The net', 'None' ), array( 'The boat', 'None' ), array( 'The hook', 'Bought' ) ) );
ok( 'done' === $r['state'] && str_contains( $r['body'], '<td>La red</td><td>Ninguna</td></tr><tr><td>El bote</td><td>Ninguno</td></tr><tr><td>Theo hooko</td>' ), 'a row was added: only its words are translated, and of two equal English cells each keeps its own Spanish' );
foreach ( array( 'first' => array( $p( $A ) . $p( $B ) . $p( 'And that is all.' ), $p( $a ) . $p( $b ) . $p( 'Y nada más que eso.' ) ), 'second' => array( $p( $A ) . $p( 'And that is all.' ) . $p( $B ), $p( $a ) . $p( 'Y eso es todo.' ) . $p( $b ) ) ) as $which => list( $now, $want ) ) {
	$r = $run( $p( $A ) . $p( 'And that is all.' ) . $p( $B ) . $p( 'And that is all.' ), $p( $a ) . $p( 'Y eso es todo.' ) . $p( $b ) . $p( 'Y nada más que eso.' ), $now );
	ok( $want === $r['body'] && 'done' === $r['state'], "of two equal English paragraphs the $which goes: so does its own Spanish" );
}

echo "\nGroup: a block that the person changed\n";
$group = static fn( $in ) => "<!-- wp:group {\"className\":\"mine\"} -->\n<div class=\"wp-block-group mine\">" . trim( $in ) . "</div>\n<!-- /wp:group -->\n\n";
$until = static fn( $in ) => "<!-- wp:signal-noise/scheduled {\"until\":\"2099-01-01 00:00:00\"} -->\n" . trim( $in ) . "\n<!-- /wp:signal-noise/scheduled -->\n\n";
foreach ( array( 'a group' => $group, 'dates' => $until ) as $how => $in ) {
	$r = $run( $three[0], $p( $a ) . $in( $p( $b ) ) . $p( $c ), $p( $A ) . $p( $B ) . $p( str_replace( 'last', 'first', $C ) ) );
	ok( $refused( $r ), "$how around one Spanish text, and another English one changes: it stays" );
	ok( str_contains( $r['why'], 'a group' === $how ? '(group)' : '(scheduled)' ) && str_contains( $r['why'], 'La red sale diez monedas' ), 'and the list names the block that is in the way' );
}
$quote = static fn( $t ) => "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->\n\n";
$r = $run( $three[0], $p( $a ) . $p( $b ) . $quote( 'Una cita que puse yo.' ) . $p( $c ), $p( $A ) . $p( $B2 ) . $p( $C ) );
ok( $refused( $r ) && str_contains( $r['why'], '(quote)' ) && str_contains( $r['why'], 'Una cita que puse yo' ), 'a quote that only the Spanish has: it stays, and it is named' );
$r = $run( $three[0], $three[1], $p( $A ) . $p( $half[0] ) . $p( $half[1] ) . $p( $C ) ); ok( $refused( $r ) && ! str_contains( $r['why'], '(' ), 'with no such block, none is named' );
$r = $run( $p( $A ) . $tab( array( 'The net', 'None' ) ), $p( $a ) . str_replace( 'has-fixed-layout', 'mine', $tab( array( 'La red', 'Ninguna' ) ) ), $p( $A ) . $tab( array( 'The net', 'None' ), array( 'The boat', 'Rented' ) ) );
ok( $refused( $r ), 'a table that the person set in another way, and a row comes in English: it stays' );

echo "\nGroup: what is not a word\n";
$draw  = static fn( $y, $t, $t2 ) => "<!-- wp:html -->\n<svg viewBox=\"0 0 9 9\"><circle cy=\"$y\"/><text>$t</text><text>$t2</text></svg>\n<!-- /wp:html -->\n\n";
$head  = static fn( $n, $t ) => '<!-- wp:heading ' . ( 2 === $n ? '' : "{\"level\":$n} " ) . "-->\n<h$n class=\"wp-block-heading\">$t</h$n>\n<!-- /wp:heading -->\n\n";
$video = static fn( $v ) => "<!-- wp:embed {\"url\":\"https://video.test/$v\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://video.test/$v\n</div></figure>\n<!-- /wp:embed -->\n\n";
$photo = static fn( $n, $alt, $set = '' ) => "<!-- wp:image $set-->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/$n.png\" alt=\"$alt\"/></figure>\n<!-- /wp:image -->\n\n";
foreach ( array(
	'a point of a drawing'        => array( $draw( 144, '39% of them', 'The boats' ), $draw( 144, '39 % de ellos', 'Los botes' ), $draw( 136, '39% of them', 'The boats' ), $draw( 136, '39 % de ellos', 'Los botes' ) ),
	'the level of a heading'      => array( $head( 2, 'One net' ), $head( 2, 'Una red' ), $head( 3, 'One net' ), $head( 3, 'Una red' ) ),
	'the address of a video'      => array( $video( 'old' ), $video( 'old' ), $video( 'new' ), $video( 'new' ) ),
) as $how => list( $e, $h, $e2, $h2 ) ) {
	$r = $run( $p( $A ) . $e . $head( 3, 'The end' ), $p( $a ) . $h . $head( 3, 'El fin' ), $p( $A ) . $e2 . $head( 3, 'The end' ) );
	ok( $p( $a ) . $h2 . $head( 3, 'El fin' ) === $r['body'] && 'done' === $r['state'] && 0 === $r['asked'], "$how changes: followed with the Spanish words, and nothing is asked" );
}
$w['still'] = $fix( 1, '41 % de ellos' ); $r = $run( $draw( 144, '39% of them', 'The boats' ), $draw( 144, '39 % de ellos', 'Los botes' ), $draw( 136, '41% of them', 'The boats' ) ); $w['still'] = null;
ok( $draw( 136, '41 % de ellos', 'Los botes' ) === $r['body'] && 1 === $r['asked'], 'a point moves with its number: the Spanish gets both' );
$listed = static fn( $es ) => array_column( (array) ( get_post_meta( $es, SN_NOTE_ES_UNAPPLIED, true ) ?: array() ), 'reason' );
foreach ( array(
	'a drawing of her own'  => array( $draw( 144, 'Few', 'The boats' ), $draw( 99, 'Pocos', 'Los botes' ), $draw( 136, 'Few', 'The boats' ), 'Pocos' ),
	'a picture hidden by hand' => array( $photo( 'a', 'A boat' ), $photo( 'a', 'Un bote', '{"metadata":{"blockVisibility":false}} ' ), $photo( 'b', 'A boat' ), 'Un bote' ),
) as $how => list( $e, $h, $e2, $says ) ) {
	$r = $run( $p( $A ) . $e, $p( $a ) . $h, $p( $A ) . $e2 );
	ok( $r['same'] && 'done' === $r['state'] && 1 === count( $listed( $r['es'] ) ) && str_contains( $listed( $r['es'] )[0], $says ), "$how, and the English one changes: hers stays, and it is listed" );
	$set( $r['en'], $p( str_replace( 'calm', 'rough', $A ) ) . $e2 ); $tick();
	ok( 1 === count( $listed( $r['es'] ) ) && str_ends_with( $body( $r['es'] ), $h ), 'and it is still listed after the next change' );
}
$r = $run( $p( $A ) . $photo( 'a', 'A boat' ), $p( $a ) . $photo( 'otra', 'Un bote' ), $p( str_replace( 'calm', 'rough', $A ) ) . $photo( 'a', 'A boat' ) );
ok( str_contains( $r['body'], 'otra.png' ) && array() === $listed( $r['es'] ), 'a picture of her own while the English one is the same: nothing to say' );

echo "\nGroup: a key term that went from the English\n";
$S = 'What the owner paid Anna Smith.'; $s = 'Lo que el dueño le pagó a Anna Smith.'; $net = $word( 'Net', $S ); $red = $word( 'Red', $s ); $sea = $word( 'Sea', 'Salt water.' ); $mar = $word( 'Mar', 'Agua salada.' );
foreach ( array(
	'between two paragraphs' => array( array( $p( $A ), $net, $p( $B ) ), array( $p( $a ), $red, $p( $b ) ) ),
	'the last block'         => array( array( $p( $A ), $p( $B ), $net ), array( $p( $a ), $p( $b ), $red ) ),
	'the first of two terms' => array( array( $p( $A ), $net, $sea, $p( $B ) ), array( $p( $a ), $red, $mar, $p( $b ) ) ),
	'the last of two terms'  => array( array( $p( $A ), $sea, $net, $p( $B ) ), array( $p( $a ), $mar, $red, $p( $b ) ) ),
) as $where => list( $e, $h ) ) {
	foreach ( array( 'deleted' => '', 'hidden' => $word( 'Net', $S, true ) ) as $how => $to ) {
		$r = $run( implode( '', $e ), implode( '', $h ), implode( '', array_replace( $e, array( array_search( $net, $e, true ) => $to ) ) ) );
		ok( implode( '', array_diff( $h, array( $red ) ) ) === $r['body'] && 'done' === $r['state'] && 'publish' === get_post_status( $r['es'] ), "$how, $where: its Spanish goes, and nothing else" );
	}
}
$own = $term( 'Clave' );
$r = $run( $p( $A ) . $net . $p( $B ), $p( $a ) . $red . $own . $p( $b ), $p( $A ) . $word( 'Net', $S, true ) . $p( $B ) );
ok( $r['same'] && 'failed' === $r['state'] && '' === $shown( $r['es'] ), 'hidden beside a term that only the Spanish has: which is which is not clear, so it stays off the site' );
$set( $r['es'], str_replace( 'quieto', 'calmo', $body( $r['es'] ) ) ); $tick();
ok( str_contains( $body( $r['es'] ), 'calmo' ) && '' === $shown( $r['es'] ), 'and a person who saves that draft for another reason does not publish what English hides' );
$r = $run( $p( $A ) . $net . $p( $B ) . $p( $C ) . $p( $D ), $p( $a ) . $red . $p( $b ) . $p( $c ) . $own . $p( $d ), $p( 'A new opening line for everybody.' ) . $p( $A ) . $word( 'Net', 'What is thrown in the water.' ) . $p( $B ) . $p( $C ) . $p( $D ) );
ok( $refused( $r ), 'a term reworded and a paragraph added, beside a term of its own: not clear, and nothing is mixed up' );
$r = $run( $three[0], $p( $a ) . $own . $p( $b ) . $p( $c ) . $term( 'Puerto' ), $p( $A ) . $p( $C ) );
ok( $p( $a ) . $own . $p( $c ) . $term( 'Puerto' ) === $r['body'] && 'done' === $r['state'], 'terms that only the Spanish has stay when a paragraph goes' );

echo "\nGroup: a term of its own, and the person saved the Spanish\n";
$net2 = $word( 'Net', 'What the owner paid Anna Smith, ten coins.' ); $red2 = $word( 'Red', 'Lo que el dueño le pagó a Anna Smith, diez monedas.' );
foreach ( array(
	'behind another block'            => array( $p( $a ) . $red . $p( $b ) . $own . $p( $c ), $p( $A ) . $net2 . $p( $B ) . $p( $C ) . $p( $D ), $p( $a ) . $red2 . $p( $b ) . $own . $p( $c ), 0 ),
	'before another block'            => array( $own . $p( $a ) . $red . $p( $b ) . $p( $c ), $p( $A ) . $net2 . $p( $B ) . $p( $C ) . $p( $D ), $own . $p( $a ) . $red2 . $p( $b ) . $p( $c ), 0 ),
	'just after the one that changed' => array( $p( $a ) . $red . $own . $p( $b ) . $p( $c ), $p( $A ) . $net2 . $p( $B ) . $p( $C ), $p( $a ) . $red . $own . $p( $b ) . $p( $c ), 1 ),
	'just before it'                  => array( $p( $a ) . $own . $red . $p( $b ) . $p( $c ), $p( $A ) . $net2 . $p( $B ) . $p( $C ), $p( $a ) . $own . $red . $p( $b ) . $p( $c ), 1 ),
) as $where => list( $hers, $now, $want, $look ) ) {
	$r = $run( $p( $A ) . $net . $p( $B ) . $p( $C ), $hers, $now ); ok( $refused( $r ), "$where, and the English term changes: not clear" );
	$w['still'] = $fix( 1, 'Lo que el dueño le pagó a Anna Smith, diez monedas.' ); $set( $r['es'], $hers ); $tick(); $w['still'] = null;
	ok( 'done' === $state( $r['en'] ) && str_starts_with( $body( $r['es'] ), $want ) && $look === count( $listed( $r['es'] ) ), $look ? 'saved as it is: checked, and listed instead of written, for it may be the other one' : 'saved as it is: its order says which is which, so the changed one is written and hers stays byte for byte' );
}

echo "\nGroup: what is hidden before the first text\n";
$r = $run( $p( "$A 1987." ) . $p( $B ) . $p( $C ), $p( "$a 1987." ) . $p( $b ) . $p( $c ), str_replace( '<!-- wp:paragraph -->', '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} -->', $p( "$A 1987." ) ) . $p( $B2 ) . $p( $C ) );
ok( $p( $b ) . $p( $c ) === $r['body'] && 1 === $r['asked'] && str_contains( end( $w['checked'] )['prompt'], "<es>$b</es>" ), 'the first is hidden and the second changes: the second is checked beside its own Spanish' );
$code = static fn( $t, $x ) => "<!-- wp:html -->\n<div><p>$t</p><code aria-label=\"$x\"><span lang=\"en\">sha256</span></code></div>\n<!-- /wp:html -->\n\n";
list( $en, $es ) = $make( 'code', $p( $A ) . $code( $B, 'Code' ), $p( $a ) . $code( $b, 'Código' ) ); $set( $en, $p( $A ) . $code( str_replace( 'ten', 'six', $B ), 'Code' ) );
$w['still'] = $fix( 1, str_replace( 'diez', 'seis', $b ) ); $tick(); $w['still'] = null;
ok( $body( $es ) === $p( $a ) . $code( str_replace( 'diez', 'seis', $b ), 'Código' ), 'a labeled piece of code beside a text that is written: byte for byte the same' );
done();
