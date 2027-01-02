<?php
/**
 * Standalone test: what an answer of the check may do to a Spanish text that a
 * person edited (inc/note-es-translate-still.php, -catch-up.php): one that says
 * the same stays as it is, a pass that was paid for ends, nothing that a page
 * does not show is sent, and an open editor is waited for.
 *
 * Run: php tests/note-es-answers.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';
$L      = static fn( $u, $t ) => '<a href="https://example.test/' . $u . '">' . $t . '</a>';
$B2     = str_replace( 'ten', 'twelve', $B ); $b2 = str_replace( 'diez', 'doce', $b );
$D      = 'A lamp burns over the pier so that the last boat finds its way home at night.';
$listed = static fn( $es ) => array_column( (array) ( get_post_meta( $es, '_sn_es_unapplied', true ) ?: array() ), 'reason' );
$sent   = static fn( $n ) => implode( "\n", array_column( array_slice( $GLOBALS['w']['checked'], $n ), 'prompt' ) );
$other  = array( 'is' => 'other', 'differs' => 'x / y', 'text' => '' );
$due    = static fn() => sn_note_es_queue_set( array( 'resume_at' => 0 ) ); // Its time has come.
$next   = static function () use ( $due ) { foreach ( sn_note_es_ids( 'queued' ) as $id ) { sn_note_es_set_state( $id, 'done' ); } $due(); $GLOBALS['w']['still'] = null; }; // One left behind by a failure is not in the way of the next case.

echo "Group: it says the same, so it stays\n";
foreach ( array(
	'an emphasis of the person'          => array( $B, str_replace( 'dos inviernos', '<em>dos inviernos</em>', $b ), $B2 ),
	'a link to a Spanish source'         => array( $B . ' ' . $L( 'en', 'More' ), $b . ' ' . $L( 'es', 'Más' ), $B2 . ' ' . $L( 'en', 'More' ) ),
	'a link the person took out'         => array( $B . ' ' . $L( 'en', 'More' ), $b, $B2 . ' ' . $L( 'en', 'More' ) ),
	'over two and a half times as long'  => array( "$B $C", $b . str_repeat( ' Lo explico mejor acá.', 20 ), "$B2 $C" ),
	'under half as long'                 => array( "$B $C", 'Diez monedas, a mano.', "$B2 $C" ),
) as $how => list( $e, $s, $e2 ) ) {
	list( $en, $es ) = $make( 's' . md5( $how ), $p( $A ) . $p( $e ), $p( $a ) . $p( $s ) ); $n = $count();
	$set( $en, $p( $A ) . $p( $e2 ) ); $tick();
	ok( $body( $es ) === $p( $a ) . $p( $s ) && 1 === $count() - $n && 'done' === $state( $en ) && ! $listed( $es ), "$how: kept, with one request" );
}
list( $en, $es ) = $make( 'nomarks', $p( $A ) . $p( $B ), $p( $a ) . $p( str_replace( 'dos', '<em>dos</em>', $b ) ) ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_TEXTS ); delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE );
$was = $body( $es ); $set( $en, $p( str_replace( 'early', 'late', $A ) ) . $p( $B ) ); $tick();
ok( $was === $body( $es ) && ! $stale( $es ), 'an old one without marks, where every text is asked about: kept too' );
list( $en, $es ) = $make( 'samefields', $p( $A ), $p( $a ) );
wp_update_post( wp_slash( array( 'ID' => $es, 'post_excerpt' => "Primera línea.\nSegunda línea, 100%de lino.", 'post_title' => 'El <em>mar</em> y %20 redes' ) ) );
wp_update_post( wp_slash( array( 'ID' => $en, 'post_excerpt' => 'Short one.', 'post_title' => 'Note about the sea' ) ) ); $tick();
ok( "Primera línea.\nSegunda línea, 100%de lino." === get_post( $es )->post_excerpt && 'El <em>mar</em> y %20 redes' === get_post( $es )->post_title && ! $stale( $es ), 'a title and a summary too, byte for byte' );

echo "\nGroup: it changed, and the person had a link of her own in it\n";
$mine = str_replace( 'La red', $L( 'es/red', 'La red' ), $b ); $mine2 = str_replace( 'diez', 'doce', $mine );
list( $en, $es ) = $make( 'ownlink', $p( $A ) . $p( $B ), $p( $a ) . $p( $mine ) ); $n = $count();
$set( $en, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, $mine2 ); $tick();
ok( $body( $es ) === $p( $a ) . $p( $mine2 ) && 1 === $count() - $n, 'the answer keeps her link: written as it came, with one request' );
foreach ( array( // English before and now, hers, the answer, and whether the list says that something of hers went.
	'without her link'                                 => array( $B, $B2, $mine, $b2, true ),
	'without her emphasis'                             => array( $B, $B2, str_replace( 'dos inviernos', '<em>dos inviernos</em>', $b ), $b2, true ),
	'without the second of two like it'                => array( "<em>$B</em>", "<em>$B2</em>", '<em>' . str_replace( 'dos inviernos', '</em>dos <em>inviernos', $b ) . '</em>', "<em>$b2</em>", true ),
	'without a link that English had and has no more'  => array( $L( 'old', 'The net' ) . ' cost ten.', 'The net cost twelve.', $L( 'old', 'La red' ) . ' salió diez, a mano.', 'La red salió doce, a mano.', false ),
	'the same, and only the revision of the English tells' => array( $L( 'old', 'The net' ) . ' cost ten.', 'The net cost twelve.', $L( 'old', 'La red' ) . ' salió diez, a mano.', 'La red salió doce, a mano.', false, SN_NOTE_ES_SOURCE_MORE ),
	'the same, and only its marks tell'                => array( $L( 'old', 'The net' ) . ' cost ten.', 'The net cost twelve.', $L( 'old', 'La red' ) . ' salió diez, a mano.', 'La red salió doce, a mano.', false, 'revisions' ),
) as $how => $case ) {
	list( $e, $e2, $s, $answer, $told ) = $case; $lost = $case[5] ?? '';
	list( $en, $es ) = $make( 'went' . md5( $how ), $p( $A ) . $p( $e ), $p( $a ) . $p( $s ) ); $set( $en, $body( $en ) );
	$set( $en, $p( $A ) . $p( $e2 ) ); delete_post_meta( $es, $lost ); $w['revisions'] = 'revisions' === $lost ? array() : $w['revisions']; $w['still'] = $fix( SN_NOTE_ES_SOURCE_MORE === $lost ? 3 : 1, $answer ); $tick(); // After the title and the summary, which are not known either.
	ok( $body( $es ) === $p( $a ) . $p( $answer ) && (int) $told === count( $listed( $es ) ) && ( ! $told || str_contains( $listed( $es )[0], 'only the Spanish had' ) ), "the answer comes $how: it is written, and " . ( $told ? 'the list says so' : 'nothing is listed' ) );
}
list( $en, $es ) = $make( 'badanswer', $p( $A ) . $p( $B ), $p( $a ) . $p( $mine ) ); $n = $count();
$set( $en, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, $mine2 . '<script>x()</script>' ); $tick();
ok( $body( $es ) === $p( $a ) . $p( $mine ) && 1 === $count() - $n && 1 === count( $listed( $es ) ) && str_contains( $listed( $es )[0], 'La red sale' ), 'the answer cannot be used: her text stays, and the list names it' );
foreach ( array( // The link left the English with other words, and the answer is not one that a text with no tags may have.
	'a tag that stays open' => '<img src="x" onerror="x()"><b>La red salió doce, a mano.',
	'a tag only closed'     => 'La red salió doce, a mano.<img src="x" onerror="x()"></b>',
	'a tag with no end'     => 'La red salió doce, a mano.<img src="x" onerror="x()"',
	'a script'              => 'La red salió doce, a mano.<script>x()</script>',
	'a block of its own'    => 'La red salió doce, a mano.<!-- wp:html --><p>x</p><!-- /wp:html -->',
	'a bracket'             => 'La red salió doce, a mano. [gallery]',
	'a whole tag'           => 'La red salió doce, a <b>mano</b>.',
) as $how => $answer ) {
	$hers = $L( 'old', 'La red' ) . ' salió diez, a mano.';
	list( $en, $es ) = $make( 'shape' . md5( $how ), $p( $A ) . $p( $L( 'old', 'The net' ) . ' cost ten.' ), $p( $a ) . $p( $hers ) );
	$set( $en, $p( $A ) . $p( 'The net cost twelve.' ) ); $w['still'] = $fix( 1, $answer ); $tick(); $w['still'] = null;
	ok( $body( $es ) === $p( $a ) . $p( $hers ) && 1 === count( $listed( $es ) ), "the answer has $how: her text stays, and the list names it" );
	ok( null === sn_note_es_retag( $answer, array( 'text' => 'The net cost twelve.', 'kind' => 'rich' ), sn_note_es_tags_mark( $L( 'old', 'The net' ) ) ), "and with $how there is no text to put new tags in" );
}
ok( '' === sn_note_es_tags_mark( 'The net.' ) && ! in_array( sn_note_es_tags_mark( '<b>The net.' ), array( '', sn_note_es_tags_mark( '<i>The net.' ), sn_note_es_tags_mark( '<b>The net.</b>' ) ), true ), 'tags that do not close have a mark of their own, never that of a text with none' );
list( $en, $es ) = $make( 'bothlinks', $p( $A ) . $p( $B . ' ' . $L( 'two', 'More' ) ), $p( $a ) . $p( $b . ' ' . $L( 'dos', 'Más' ) ) ); $n = $count();
$set( $en, $p( $A ) . $p( $B . ' ' . $L( 'three', 'More' ) ) ); $w['still'] = $fix( 1, $b . ' ' . $L( 'three', 'Más' ) ); $tick(); $w['still'] = null;
ok( $body( $es ) === $p( $a ) . $p( $b . ' ' . $L( 'dos', 'Más' ) ) && $n === $count() && 1 === count( $listed( $es ) ) && str_contains( $listed( $es )[0], 'another link or mark' ), 'the link changed in English and in Spanish: hers stays, nothing is asked, and the list names it' );
list( $en, $es ) = $make( 'twice', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B2 ) );
$two = static fn() => wp_json_encode( array( 'items' => array( array( 'n' => 1, 'differs' => '', 'is' => 'same', 'text' => '' ), array( 'n' => 1, 'differs' => 'ten / diez', 'is' => 'changed', 'text' => $b2 ) ) ) );
$w['still'] = $two; $tick();
ok( $body( $es ) === $p( $a ) . $p( $b ) && $stale( $es ) && 'queued' === $state( $en ), 'a text told about twice in one answer has no answer: it is asked again' );
$w['still'] = $fix( 1, $b2 ); $due(); $tick(); ok( $body( $es ) === $p( $a ) . $p( $b2 ), 'and the next answer counts' );

echo "\nGroup: what is saved brings nothing of its own into the page\n";
$art = static fn( $t ) => "<!-- wp:html -->\n<svg viewBox=\"0 0 9 9\"><text>$t</text></svg>\n<!-- /wp:html -->\n\n";
list( $en, $es ) = $make( 'shown', $p( $A ) . $art( 'Ten of them' ), $p( $a ) . $art( 'Diez, a mano' ) ); $was = $body( $es );
$set( $en, $p( $A ) . $art( 'Six &#91;gallery&#93; of them' ) ); $w['still'] = $fix( 1, 'Seis &#91;gallery&#93;, a mano' ); $tick();
ok( $was === $body( $es ) && $stale( $es ) && str_contains( sn_note_es_state( $en )['reason'], '[gallery]' ), 'a drawing would run what the English shows: nothing is saved, and the reason names it' ); $next();
list( $en, $es ) = $make( 'octets', $p( $A ), $p( $a ) ); $sum = get_post( $es )->post_excerpt;
wp_update_post( wp_slash( array( 'ID' => $en, 'post_excerpt' => 'Short, by [author].' ) ) ); $w['still'] = $fix( 1, 'Corta, de [gal%41lery].' ); $tick();
ok( $sum === get_post( $es )->post_excerpt && $stale( $es ) && str_contains( sn_note_es_state( $en )['reason'], '[gallery]' ), 'nor does a summary, read as it is saved' ); $next();
$mine3 = $b . ' [gallery ids="7"]';
list( $en, $es ) = $make( 'herown', $p( $A ) . $p( $B ), $p( $a ) . $p( $mine3 ) ); $set( $en, $p( str_replace( 'calm', 'rough', $A ) ) . $p( $B ) ); $w['still'] = $fix( 1, str_replace( 'quieto', 'picado', $a ) ); $tick(); $w['still'] = null;
ok( $body( $es ) === $p( str_replace( 'quieto', 'picado', $a ) ) . $p( $mine3 ) && 'done' === $state( $en ), 'a shortcode that she put in the Spanish stays, and the rest is brought up to date' );
ok( null === sn_note_es_brings( array( 'Un [gallery] acá.' ), array( 'A [gallery] here.', '' ) ) && is_wp_error( sn_note_es_brings( array( 'Un [gallery ids="1"] acá.' ), array( 'A [gallery] here.' ) ) ) && is_wp_error( sn_note_es_brings( array( '<p onclick="x()">Acá.</p>' ), array( '<p>Here.</p>' ) ) ) && is_wp_error( sn_note_es_brings( array( '<!-- wp:embed {"url":"https://x.test/"} /-->' ), array( '<p>Here.</p>' ) ) ), 'word for word: another setting, a handler or a block is something new' );
$html = static fn( $x ) => "<!-- wp:html -->\n$x\n<!-- /wp:html -->\n\n";
foreach ( array(
	'a locked sidenote'            => '<!-- wp:signal-noise/sidenote {"content":"The wall is older than the office.","lock":{"move":true,"remove":true}} /-->' . "\n\n",
	'a Key term hidden on phones'  => '<!-- wp:signal-noise/term {"term":"Net","definition":"What holds the fish.","metadata":{"blockVisibility":{"viewport":{"mobile":false}}}} /-->' . "\n\n",
	'a video with a spoken name'   => $html( '<video controls src="https://x.test/a.mp4" aria-label="The boats leave"></video>' ),
	'a field with its two texts'   => $html( '<input type="text" placeholder="Your name here" aria-label="Your name">' ),
	'a picture with its settings'  => $html( '<img src="https://x.test/a.png" decoding="async" srcset="https://x.test/b.png 2x" alt="Three boats at the pier">' ),
	'a drawing with its data'      => $html( '<svg viewBox="0 0 9 9" data-chart="a" aria-label="Three boats"><text>Boats</text></svg>' ),
) as $what => $block ) {
	$n  = count( sn_note_es_values( $block ) ); $said = static fn( $t ) => sn_note_es_put( $block, array_map( static fn( $i ) => "$t $i", range( 1, $n ) ) );
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => "Note $what", 'post_name' => 'k' . md5( $what ), 'post_content' => $p( $A ) . $block, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) ); sn_note_es_queue_note( $id ); $tick(); $es = sn_note_es_for( $id );
	ok( 'done' === $state( $id ) && $es && $body( $es ) !== $body( $id ), "$what: the note is translated" );
	$set( $es, $p( $a ) . $said( 'Lo escribí a mano' ) ); $set( $id, $p( $A ) . $said( 'It says another thing now' ) ); $w['still'] = static fn( $q ) => snt_test_same( $q, array_combine( range( 1, substr_count( $q, '<item ' ) ), array_map( static fn( $i ) => "Ahora dice otra cosa $i", range( 1, substr_count( $q, '<item ' ) ) ) ) ); $tick();
	ok( 'done' === $state( $id ) && $body( $es ) === $p( $a ) . $said( 'Ahora dice otra cosa' ), 'and its Spanish follows a change of those texts' ); $next();
}
$r = sn_note_es_brings( array( $html( '<video controls src="https://x.test/b.mp4" aria-label="Salen los botes"></video>' ) ), array( $html( '<video controls src="https://x.test/a.mp4" aria-label="The boats leave"></video>' ) ) );
ok( is_wp_error( $r ) && str_ends_with( wp_strip_all_tags( $r->get_error_message() ), ': video' ) && is_wp_error( sn_note_es_brings( array( $html( '<img src="a.png" alt="" onerror="x()">' ) ), array( $html( '<img src="a.png" alt="Boats">' ) ) ) ), 'with another address or a handler it is something new, and the reason names it' );

echo "\nGroup: a link or a mark changed in English\n";
$i = 0; $em = static fn( $t ) => "<em>$t</em>"; $cell = static fn( ...$t ) => "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody>" . implode( '', array_map( static fn( $x ) => "<tr><td>$x</td></tr>", $t ) ) . "</tbody></table></figure>\n<!-- /wp:table -->\n\n";
foreach ( array( // English before, Spanish, English now, Spanish expected (null: as it was, and listed).
	'its address'                                          => array( "$B {$L( 'one', 'More' )}", "$b {$L( 'one', 'Más' )}", "$B {$L( 'two?a=1&amp;b=2', 'More' )}", "$b {$L( 'two?a=1&amp;b=2', 'Más' )}" ),
	'its address, and the Spanish has it twice as well'    => array( "$B {$L( 'one', 'More' )} {$L( 'one', 'Here' )}", "$b {$L( 'one', 'Más' )} {$L( 'one', 'Acá' )}", "$B {$L( 'two', 'More' )} {$L( 'two', 'Here' )}", "$b {$L( 'two', 'Más' )} {$L( 'two', 'Acá' )}" ),
	'one of two, which stand the other way round'          => array( "{$L( 'x', 'This' )} and {$L( 'y', 'that' )}.", "{$L( 'y', 'Aquello' )} y {$L( 'x', 'esto' )}.", "{$L( 'x', 'This' )} and {$L( 'z', 'that' )}.", "{$L( 'z', 'Aquello' )} y {$L( 'x', 'esto' )}." ),
	'another attribute of it'                              => array( "$B {$L( 'one', 'More' )}", "$b {$L( 'one', 'Más' )}", "$B " . str_replace( '">', '" rel="nofollow">', $L( 'one', 'More' ) ), "$b " . str_replace( '">', '" rel="nofollow">', $L( 'one', 'Más' ) ) ),
	'an attribute of it goes'                              => array( "$B " . str_replace( '">', '" rel="nofollow">', $L( 'one', 'More' ) ), "$b " . str_replace( '">', '" rel="nofollow">', $L( 'one', 'Más' ) ), "$B {$L( 'one', 'More' )}", "$b {$L( 'one', 'Más' )}" ),
	'both of two'                                          => array( "{$L( 'x', 'This' )} and {$L( 'y', 'that' )}.", "{$L( 'y', 'Aquello' )} y {$L( 'x', 'esto' )}.", "{$L( 'v', 'This' )} and {$L( 'w', 'that' )}.", null ),
	'one of two with the same address'                     => array( "$B {$L( 'one', 'More' )} {$L( 'one', 'Here' )}", "$b {$L( 'one', 'Más' )} {$L( 'one', 'Acá' )}", "$B {$L( 'one', 'More' )} {$L( 'two', 'Here' )}", null ),
	'two change places'                                    => array( "{$L( 'x', 'This' )} and {$L( 'y', 'that' )}.", "{$L( 'x', 'Esto' )} y {$L( 'y', 'aquello' )}.", "{$L( 'y', 'This' )} and {$L( 'x', 'that' )}.", null ),
	'it moves to other words'                              => array( "$B {$L( 'one', 'More' )} here", "$b {$L( 'one', 'Más' )} acá", "$B More {$L( 'one', 'here' )}", null ),
	'an emphasis moves to other words'                     => array( str_replace( 'two winters', $em( 'two winters' ), $B ), str_replace( 'dos inviernos', $em( 'dos inviernos' ), $b ), str_replace( 'net', $em( 'net' ), $B ), null ),
	'only a space in it moves, or a sign is written as an entity' => array( "$B {$L( 'one', 'Salt & rope' )} here", "$b {$L( 'one', 'Sal y soga' )} acá", "$B{$L( 'one', ' Salt &amp; rope ' )}here", "$b {$L( 'one', 'Sal y soga' )} acá" ),
	'it is gone'                                           => array( "$B {$L( 'one', 'More' )}", "$b {$L( 'one', 'Más' )}", "$B More", null ),
	'an emphasis comes'                                    => array( $B, $b, str_replace( 'two winters', $em( 'two winters' ), $B ), null ),
	'the person had put the new one in'                    => array( "$B {$L( 'one', 'More' )}", "$b {$L( 'two', 'Más' )}", "$B {$L( 'two', 'More' )}", "$b {$L( 'two', 'Más' )}" ),
) as $how => list( $e, $s, $e2, $want ) ) {
	list( $en, $es ) = $make( 'tag' . ++$i, $p( $A ) . $p( $e ), $p( $a ) . $p( $s ) ); $n = $count();
	$set( $en, $p( $A ) . $p( $e2 ) ); $tick();
	ok( $body( $es ) === $p( $a ) . $p( $want ?? $s ) && $n === $count() && 'done' === $state( $en ) && (int) ( null === $want ) === count( $listed( $es ) ), "$how: " . ( $want ? 'followed in the Spanish, whose words stay, and nothing is asked' : 'which is which is not sure, so hers stays as it is, and it is listed' ) );
}
list( $en, $es ) = $make( 'taggrew', $p( $A ) . $cell( $L( 'one', 'The net' ), 'None' ), $p( $a ) . $cell( $L( 'one', 'La red, a mano' ), 'Ninguna' ) ); $set( $en, $body( $en ) ); $set( $en, $p( $A ) . $cell( $L( 'two', 'The net' ), 'None', 'Bought' ) ); $tick();
ok( str_contains( $body( $es ), '<td>' . $L( 'two', 'La red, a mano' ) . '</td></tr><tr><td>Ninguna</td>' ) && 'done' === $state( $en ), 'in a table that grew too: her cell stays, with the new address' );
foreach ( array( // What the check says, and the Spanish expected (null: as it was, and listed).
	'it says the same'                                 => array( null, 'two', "$b {$L( 'two', 'Más' )}" ),
	'the correction comes with the earlier address'    => array( "$b2 {$L( 'one', 'Más' )}", 'two', "$b2 {$L( 'two', 'Más' )}" ),
	'the correction has the new one'                   => array( "$b2 {$L( 'two', 'Más' )}", 'two', "$b2 {$L( 'two', 'Más' )}" ),
	'the correction has neither'                       => array( "$b2 {$L( 'six', 'Más' )}", 'two', null ),
	'the correction has none'                          => array( $b2, 'two', null ),
) as $how => list( $said, $to, $want ) ) {
	list( $en, $es ) = $make( 'tag' . ++$i, $p( $A ) . $p( "$B {$L( 'one', 'More' )}" ), $p( $a ) . $p( "$b {$L( 'one', 'Más' )}" ) ); $set( $en, $body( $en ) ); $n = $count(); // Saved once more, so its first text is in a revision.
	$w['still'] = $said ? $fix( 1, $said ) : null; $set( $en, $p( $A ) . $p( "$B2 {$L( $to, 'More' )}" ) ); $tick(); $w['still'] = null;
	ok( $body( $es ) === $p( $a ) . $p( $want ?? "$b {$L( 'one', 'Más' )}" ) && 1 === $count() - $n && 'done' === $state( $en ) && (int) ( null === $want ) === count( $listed( $es ) ), "its words and its address, and $how: " . ( $want ? 'written with the new one, after one request' : 'hers stays as it is, and it is listed; it is not translated anew' ) );
}

list( $en, $es ) = $make( 'tag' . ++$i, $p( $A ) . $p( "$B {$L( 'one', 'More' )}" ), $p( $a ) . $p( "$b {$L( 'two', 'Más' )}" ) ); $set( $en, $body( $en ) ); $n = $count();
$w['still'] = $fix( 1, "$b2 {$L( 'six', 'Más' )}" ); $set( $en, $p( $A ) . $p( "$B2 {$L( 'two', 'More' )}" ) ); $tick(); $w['still'] = null;
ok( $body( $es ) === $p( $a ) . $p( "$b {$L( 'two', 'Más' )}" ) && 1 === $count() - $n && 1 === count( $listed( $es ) ), 'the person had put the new one in, and the correction has neither: hers stays, and it is listed' );

echo "\nGroup: one to look at stays on the list until a person saves it\n";
$hide = static fn( $t ) => str_replace( '<!-- wp:paragraph -->', '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} -->', $p( $t ) ); $A2 = str_replace( 'calm', 'rough', $A );
foreach ( array( // English before, hers, English now, and what the check says.
	'its link is gone from the English'     => array( $p( "$B {$L( 'one', 'More' )}" ), $p( "$b {$L( 'one', 'Más' )}" ), $p( "$B More" ), null ),
	'two links of it trade places'          => array( $p( "{$L( 'x', 'This' )} and {$L( 'y', 'that' )}." ), $p( "{$L( 'x', 'Esto' )} y {$L( 'y', 'aquello' )}." ), $p( "{$L( 'y', 'This' )} and {$L( 'x', 'that' )}." ), null ),
	'a correction of it could not be used'  => array( $p( "$B {$L( 'one', 'More' )}" ), $p( "$b {$L( 'one', 'Más' )}" ), $p( "$B2 {$L( 'two', 'More' )}" ), $b2 ),
	'it is hidden on the Spanish page'      => array( $p( $B ), $hide( $b ), $p( $B2 ), null ),
) as $how => list( $e, $s, $e2, $said ) ) {
	list( $en, $es ) = $make( 'stay' . ++$i, $p( $A ) . $e, $p( $a ) . $s ); $set( $en, $body( $en ) ); $w['still'] = $said ? $fix( 1, $said ) : null; $set( $en, $p( $A ) . $e2 ); $tick(); $w['still'] = null; $one = $listed( $es );
	$n = $count(); $set( $en, $p( $A2 ) . $e2 ); $tick(); $two = $listed( $es ); $cost = $count() - $n; $set( $es, $body( $es ) ); $three = $listed( $es ); $set( $en, $p( $A ) . $e2 ); $tick();
	ok( 1 === count( $one ) && $one === $two && 1 === $cost && array() === $three && array() === $listed( $es ) && 'done' === $state( $en ), "$how, and then another text changes: still listed, for no more requests; saved by a person, it is off the list for good" );
}
list( $en, $es ) = $make( 'stay' . ++$i, $p( $A ) . $p( "$B {$L( 'one', 'More' )}" ), $p( $a ) . $p( "$b {$L( 'one', 'Más' )}" ) ); $set( $en, $body( $en ) ); $set( $en, $p( $A ) . $p( "$B More" ) ); $tick(); $set( $en, $p( $A ) . $p( "$B2 More" ) ); $tick();
ok( str_contains( $body( $es ), 'test/one' ) && 1 === count( $listed( $es ) ), 'its link is gone, and then its words change and say the same: the link is still there, so it is still listed' );
$set( $en, $p( $A ) . $p( "$B2 {$L( 'one', 'More' )}" ) ); $tick(); ok( array() === $listed( $es ) && 'done' === $state( $en ), 'the English has the link again: nothing to look at' );
$set( $en, $p( $A ) . $p( "$B2 More" ) ); $tick(); $one = count( $listed( $es ) ); $set( $en, $p( $A ) ); $tick(); ok( 1 === $one && $p( $a ) === $body( $es ) && array() === $listed( $es ), 'its paragraph goes, and so does what there was to look at' );
$e = "$B {$L( 'one', 'More' )}"; $s = "$b {$L( 'one', '<em>Más</em>' )}"; list( $en, $es ) = $make( 'stay' . ++$i, $p( $A ) . $p( $e ), $p( $a ) . $p( $s ) ); $set( $en, $body( $en ) ); $w['still'] = $fix( 1, "$b2 {$L( 'one', 'Más' )}" );
$set( $en, $p( $A ) . $p( str_replace( $B, $B2, $e ) ) ); $tick(); $w['still'] = null; $one = $listed( $es ); $n = $count(); $set( $en, $p( $A ) . $p( "$B2 {$L( 'two', 'More' )}" ) ); $tick();
ok( 1 === count( $one ) && str_contains( $one[0], 'an emphasis' ) && $one === $listed( $es ) && $n === $count() && str_contains( $body( $es ), "$b2 {$L( 'two', 'Más' )}" ), 'it was corrected without an emphasis of hers, and then only its link changes, with no request: still listed' );
$set( $en, $p( $A ) . $p( "$B2 More" ) ); $tick(); $two = $listed( $es ); $set( $en, $p( $A ) . $p( "$B2 {$L( 'two', 'More' )}" ) ); $tick(); ok( 2 === count( $two ) && $one === $listed( $es ), 'its link goes and comes back: that is listed beside it, and then only the first one is' );
$e = array( $p( $A ) . $p( "{$L( 'x', 'This' )} and {$L( 'y', 'that' )}." ), $p( $A ) . $p( "{$L( 'y', 'This' )} and {$L( 'x', 'that' )}." ) ); list( $en, $es ) = $make( 'stay' . ++$i, $e[0], $p( $a ) . $p( "{$L( 'x', 'Esto' )} y {$L( 'y', 'aquello' )}." ) ); $set( $en, $e[1] ); $tick(); $set( $en, $e[0] ); $tick();
ok( 1 === count( $listed( $es ) ), 'two links of it trade places, and then again: listed once' );

echo "\nGroup: one of a person that is translated again\n";
$title = static fn( $id, $t ) => wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $t ) ) ); $bad = array( 'is' => 'changed', 'differs' => 'x / y', 'text' => '' );
foreach ( array( // What changes, and what the check says.
	'a text, and its correction cannot be used'         => array( static fn( $en ) => $set( $en, $p( $A ) . $p( $B2 ) ), $bad, static fn( $es ) => $body( $es ) ),
	'a title, and its correction cannot be used'        => array( static fn( $en ) => $title( $en, 'Two nets' ), $bad, static fn( $es ) => get_post( $es )->post_title ),
	'a title, and hers seems to be about something else' => array( static fn( $en ) => $title( $en, 'Two nets' ), $other, static fn( $es ) => get_post( $es )->post_title ),
) as $how => list( $change, $said, $text ) ) {
	list( $en, $es ) = $make( 'again' . ++$i, $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $title( $es, 'Una red, a mano' ); $was = $text( $es ); $w['still'] = $fix( 1, $said ); $change( $en ); $tick(); $w['still'] = null; $one = $listed( $es ); $now = $text( $es );
	$n = $count(); $set( $en, str_replace( 'calm', 'rough', $body( $en ) ) ); $tick(); $two = $listed( $es ); $cost = $count() - $n; $set( $es, $body( $es ) ); $three = $listed( $es ); $set( $en, str_replace( 'rough', 'calm', $body( $en ) ) ); $tick();
	ok( $was !== $now && 1 === count( $one ) && str_contains( $one[0], 'translated again' ) && str_contains( $now, substr( $one[0], -8 ) ), "$how: it is translated again, and the list says so" );
	ok( array() !== $two && $one === $two && 1 === $cost && array() === $three && array() === $listed( $es ) && $now === $text( $es ), "$how, and then another text changes: still listed, for no more requests, until she saves it" );
}

echo "\nGroup: a pass that was paid for ends\n";
/** Passes, each when its time has come, while it is queued: how many requests they cost. */
$passes = static function ( $en, $most = 60 ) use ( $tick, $state, $count, $due ) { $n = $count(); for ( $i = 0; $i < $most && 'queued' === $state( $en ); $i++ ) { $due(); $tick(); } return $count() - $n; };
$w['still'] = $fix( 1, $b2 );
list( $en, $es ) = $make( 'off', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) ); $set( $en, $p( $A ) . $p( $B2 ) . $p( $C ) . $p( $D ) ); $w['ability'] = false; $n = $count();
ok( 0 === $passes( $en, 10 ) && 'queued' === $state( $en ) && str_contains( sn_note_es_queue()['reason'], 'is off' ), 'a new text and the translation is switched off: nothing is asked, and it waits' );
$w['ability'] = true; $passes( $en ); ok( str_starts_with( $body( $es ), $p( $a ) . $p( $b2 ) . $p( $c ) ) && 'done' === $state( $en ), 'switched on again: done' );
foreach ( array( 429, 403 ) as $status ) {
	list( $en, $es ) = $make( "no$status", $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) ); $was = $body( $es ); $set( $en, $p( $A ) . $p( $B2 ) . $p( $C ) . $p( $D ) );
	$w['answer'] = static fn() => new WP_Error( 'prompt_client_error', "Refused $status", array( 'status' => $status ) );
	$got = $passes( $en ); $w['answer'] = 'snt_test_spanish';
	ok( 'failed' === $state( $en ) && $got <= 8 * SN_NOTE_ES_TRIES && "Refused $status" === sn_note_es_state( $en )['reason'] && $was === $body( $es ), "the check answers and the translator alone refuses with $status: it ends, after $got requests" ); $next(); $w['still'] = $fix( 1, $b2 );
}
list( $en, $es ) = $make( 'mute', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B2 ) );
$w['still'] = static fn() => '{"items":[]}'; $n = $count(); $held = 0;
while ( 'queued' === $state( $en ) && $count() - $n < 20 ) { $tick(); $held += (int) ( sn_note_es_queue()['resume_at'] > 0 ); if ( $held ) { $due(); } }
ok( SN_NOTE_ES_TRIES === $count() - $n && 'failed' === $state( $en ) && 0 === $held, 'an answer that leaves a text out: three times for that note, and the queue does not wait for it' ); $next();

echo "\nGroup: about something else\n";
list( $en, $es ) = $make( 'other', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) ); $C2 = str_replace( 'last', 'first', $C ); $c2 = str_replace( 'último', 'primer', $c ); $was = $body( $es );
$set( $en, $p( $A ) . $p( $B2 ) . $p( $C2 ) ); $w['still'] = static fn( $q ) => snt_test_same( $q, array( 1 => $other, 2 => $c2 ) ); $n = $count(); $tick();
ok( $was === $body( $es ) && 'failed' === $state( $en ) && str_contains( sn_note_es_state( $en )['reason'], 'La red sale diez monedas' ), 'nothing is written, and the list says which text it is' );
$set( $es, $was ); $tick();
ok( 2 === $count() - $n && 'done' === $state( $en ) && ! $stale( $es ) && $body( $es ) === $p( $a ) . $p( $b ) . $p( $c2 ) && 1 === count( $listed( $es ) ), 'saved by a person: its place is right, so that text is listed and the rest is written' );
for ( $i = 0; $i < 3; $i++ ) { $set( $es, $body( $es ) ); $tick(); }
ok( 2 === $count() - $n, 'and saving it again asks nothing' ); $next();

echo "\nGroup: what no page shows is not sent\n";
$w['still'] = null;
list( $en, $es ) = $make( 'hiddenes', $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $hide( 'Un texto privado, que solo está escondido acá.' ) . $p( $c ) ); $was = $body( $es );
$set( $en, $p( $A ) . $p( $B2 ) . $p( $C2 ) ); $n = count( $w['checked'] ); $tick();
ok( ! str_contains( $sent( $n ), 'privado' ) && str_contains( $sent( $n ), $c ) && $was === $body( $es ) && 1 === count( $listed( $es ) ) && 'done' === $state( $en ), 'a block hidden on the Spanish page: the others are asked about, and the list says so' );
foreach ( array( 'a draft' => array( 'post_status' => 'draft' ), 'private' => array( 'post_status' => 'private' ), 'with a password' => array( 'post_password' => 'x' ) ) as $how => $row ) {
	list( $en, $es ) = $make( 'closed' . md5( $how ), $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); wp_update_post( array( 'ID' => $es ) + $row ); $n = $count();
	$set( $en, $p( $A ) . $p( $B2 ) ); $tick(); $was = $state( $en );
	ok( 0 === $count() - $n && 'failed' === $was && $stale( $es ) && str_contains( sn_note_es_state( $en )['reason'], 'not sent' ), "$how: its text stays here, and the list says why" );
	wp_update_post( array( 'ID' => $es, 'post_status' => 'publish', 'post_password' => '' ) ); $tick();
	ok( 1 === $count() - $n && 'done' === $state( $en ) && ! $stale( $es ), 'published without one: it is checked' ); $next();
}
$S = 'The boat was bought from Anna Smith of 14 Pier Street for ten coins in the spring.'; $S2 = 'The boat was bought from a neighbor for ten coins in the spring.'; $s1 = 'El bote lo compré por diez monedas en la primavera.';
list( $en, $es ) = $make( 'hiddenen', $p( $A ) . $p( $S ), $p( $a ) . $p( $s1 ) ); $set( $en, $body( $en ) );
$set( $en, $p( $A ) . $hide( $S ) . $p( $S2 ) ); $n = count( $w['checked'] ); $tick();
ok( str_contains( $sent( $n ), $S2 ) && ! str_contains( $sent( $n ), 'Anna Smith' ), 'the earlier words of an English text that is hidden now are not sent' );
list( $en, $es ) = $make( 'draftlink', $p( $A ) . $p( 'Bought from ' . $L( 'public', 'the seller' ) . ' for ten coins.' ), $p( $a ) . $p( 'Se lo compré al vendedor por diez monedas.' ) );
$w['revisions'][ $en ][] = array( 'post_content' => $p( $A ) . $p( 'Bought from ' . $L( 'SECRET-DRAFT', 'the seller' ) . ' for ten coins.' ) ) + $w['posts'][ $en ];
$set( $en, $p( $A ) . $p( 'Bought from a neighbor for ten coins.' ) ); $n = count( $w['checked'] ); $tick();
ok( str_contains( $sent( $n ), '<was>Bought from the seller for ten coins.</was>' ) && ! str_contains( $sent( $n ), 'SECRET' ), 'of the others, the words and no address' );

echo "\nGroup: open in the editor\n";
list( $e1, $s1 ) = $make( 'open1', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); list( $e2, $s2 ) = $make( 'open2', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) );
$set( $e1, $p( $A ) . $p( $B2 ) ); $set( $e2, $p( $A ) . $p( $B2 ) ); $w['still'] = $fix( 1, $b2 ); $n = $count();
update_post_meta( $s1, '_edit_lock', time() . ':1' ); $tick(); $tick();
ok( $body( $s1 ) === $p( $a ) . $p( $b ) && 'queued' === $state( $e1 ) && str_contains( sn_note_es_state_words( $s1 ), 'open in the editor' ), 'the Spanish is open: it waits, and the list says for what' );
ok( $body( $s2 ) === $p( $a ) . $p( $b2 ) && 'done' === $state( $e2 ) && 1 === $count() - $n && '' === sn_note_es_queue()['reason'], 'and the next one is taken, in the same pass' );
$set( $s1, $p( str_replace( 'quieto', 'calmo', $a ) ) . $p( $b ) ); update_post_meta( $s1, '_edit_lock', ( time() - 151 ) . ':1' ); $tick();
ok( $body( $s1 ) === $p( str_replace( 'quieto', 'calmo', $a ) ) . $p( $b2 ) && 'done' === $state( $e1 ), 'closed: her save and the new figure are both there' );
$set( $e1, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) ); $was = $body( $s1 );
$w['still'] = static function ( $q ) use ( $s1, $b ) { another_request( static fn() => update_post_meta( $s1, '_edit_lock', time() . ':1' ) ); return snt_test_same( $q, array( 1 => str_replace( 'diez', 'seis', $b ) ) ); }; $tick();
ok( $was === $body( $s1 ) && 'queued' === $state( $e1 ) && $stale( $s1 ) && '' === sn_note_es_queue()['reason'], 'opened while the answer was on its way: not written, and it waits' );
update_post_meta( $s1, '_edit_lock', '1:1' ); $w['still'] = $fix( 1, str_replace( 'diez', 'seis', $b ) ); $tick(); $w['still'] = null;
ok( str_contains( $body( $s1 ), 'seis monedas' ) && 'done' === $state( $e1 ), 'and then it is' ); $next();

echo "\nGroup: the summary that the engine was given\n";
$slug = array_key_first( json_decode( (string) file_get_contents( SNT_PATH . 'data/notes-es.json' ), true ) );
list( $en, $es ) = $make( $slug, $p( $A ), $p( $a ) ); $given = get_post( $es )->post_excerpt; $n = count( $w['checked'] );
wp_update_post( wp_slash( array( 'ID' => $en, 'post_excerpt' => 'Short, and then long.' ) ) ); $w['still'] = $fix( 1, 'Corta, y después larga.' ); $tick();
ok( $given === sn_note_es_known_excerpt( $slug ) && 1 === substr_count( $sent( $n ), '<item' ) && str_contains( $sent( $n ), '<en>Short, and then long.</en>' ) && 'Corta, y después larga.' === get_post( $es )->post_excerpt, 'its English changed: it is asked about, and written' );
delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE ); wp_update_post( wp_slash( array( 'ID' => $en, 'post_excerpt' => 'Long.' ) ) ); $w['still'] = static fn( $q ) => snt_test_same( $q, array( 2 => 'Larga.' ) ); $tick();
ok( 'Corta, y después larga.' === get_post( $es )->post_excerpt && str_contains( $listed( $es )[0] ?? '', 'Corta, y' ) && ! $stale( $es ), 'when it is not known what it was: listed, not written' );
delete_post_meta( $es, SN_NOTE_ES_SOURCE_MORE ); sn_note_es_remember( $en, $es );
ok( 'Long.' === ( get_post_meta( $es, SN_NOTE_ES_SOURCE_MORE, true )['fields']['excerpt'] ?? '' ), 'and it is remembered for one that is in line' );
done();
