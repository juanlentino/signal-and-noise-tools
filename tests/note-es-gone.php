<?php
/**
 * Standalone test: a text that left the English of a note that a person edited.
 * Its Spanish leaves only once the check has read the two together, or, when
 * that English is hidden and may not be sent, when its own words tell. It is
 * kept, and it comes back with its English.
 *
 * Run: php tests/note-es-gone.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';
$hide  = static fn( $t ) => str_replace( '<!-- wp:paragraph -->', '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} -->', $p( $t ) );
$list  = static fn( ...$t ) => "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( "\n\n", array_map( static fn( $x ) => "<!-- wp:list-item -->\n<li>$x</li>\n<!-- /wp:list-item -->", $t ) ) . "</ul>\n<!-- /wp:list -->\n\n";
$sent  = static fn( $n ) => implode( "\n", array_column( array_slice( $GLOBALS['w']['checked'], $n ), 'prompt' ) );
$other = array( 'is' => 'other', 'text' => '' ); $no = static fn( $q ) => snt_test_same( $q, array( 1 => $other ) );
$make2 = static function ( ...$note ) use ( $make, $set, $body ) { $ids = $make( ...$note ); $set( $ids[0], $body( $ids[0] ) ); return $ids; }; // Its first text is in a revision once it is saved again.
$three = array( $p( $A ) . $p( $B ) . $p( $C ), $p( $a ) . $p( $b ) . $p( $c ) );
$turned = static function ( $name ) use ( $make2, $set, $tick, $three, $p, $a, $b, $c ) { list( $en, $es ) = $make2( $name, ...$three ); $set( $es, $p( $a ) . $p( $c ) . $p( $b ) ); $tick(); return array( $en, $es ); }; // She put the last two the other way round, and it is up to date.

echo "Group: a paragraph goes from the English\n";
list( $en, $es ) = $make2( 'goes', ...$three ); $n = count( $w['checked'] ); $set( $en, $p( $A ) . $p( $C ) ); $tick();
ok( $p( $a ) . $p( $c ) === $body( $es ) && 'done' === $state( $en ) && 1 === count( $w['checked'] ) - $n && 1 === substr_count( $sent( $n ), '<item' ) && str_contains( $sent( $n ), "><en>$B</en><es>$b</es>" ), 'hers goes, after one request that reads it beside the English that went' );
$a2 = '<a href="https://example.test/draft">two winters</a>'; $b2 = str_replace( 'dos inviernos', '<a href="https://example.test/mia">dos inviernos</a>', $b );
list( $en, $es ) = $make2( 'links', $p( $A ) . $p( str_replace( 'two winters', $a2, $B ) ) . $p( $C ), $p( $a ) . $p( $b2 ) . $p( $c ) ); $n = count( $w['checked'] ); $set( $en, $p( $A ) . $p( $C ) ); $tick();
ok( str_contains( $sent( $n ), "><en>$B</en><es>$b</es>" ) && $p( $a ) . $p( $c ) === $body( $es ), 'with links in them: the words of both are sent, and no address, so a link is no difference' );
$w['still'] = $no; list( $en, $es ) = $turned( 'turned' ); $was = $body( $es ); $n = $count(); $set( $en, $p( $A ) . $p( $C ) ); $tick();
ok( $was === $body( $es ) && 'failed' === $state( $en ) && $stale( $es ) && 1 === $count() - $n && str_contains( sn_note_es_state( $en )['reason'], 'Nadie vende el último pescado' ), 'hers stand in another order, and the one in its place says something else: nothing is written, and the list names it' );
$set( $es, $was ); $tick(); ok( $was === $body( $es ) && 'failed' === $state( $en ) && 2 === $count() - $n, 'saved as it is: asked once more, and nothing is written' );
$set( $es, $p( $a ) . $p( $c ) ); $tick(); $n = $count(); $set( $es, $body( $es ) ); $tick();
ok( $p( $a ) . $p( $c ) === $body( $es ) && 'done' === $state( $en ) && ! $stale( $es ) && $n === $count(), 'she takes out the one that has no English: it is in line, and saving it again asks nothing' );
$w['still'] = $fix( 1, 'Otra cosa.' ); list( $en, $es ) = $make2( 'fact', ...$three ); $set( $en, $p( $A ) . $p( $C ) ); $tick(); $one = array( $three[1] === $body( $es ), $state( $en ) ); $set( $es, $three[1] ); $tick();
ok( array( true, 'failed' ) === $one && $p( $a ) . $p( $c ) === $body( $es ) && 'done' === $state( $en ), 'a fact of it differs: nothing is written, and once she saves it, it goes' );
$w['still'] = null; list( $en, $es ) = $make( 'unknown', ...$three ); $set( $en, $p( $A ) . $p( $C ) ); $w['revisions'] = array(); $n = $count(); $tick();
ok( $three[1] === $body( $es ) && 'failed' === $state( $en ) && $n === $count(), 'no revision says what went: nothing is written' );
foreach ( array( 'yes' => null, 'no' => $no ) as $how => $model ) {
	$w['still'] = $model; list( $en, $es ) = $make2( "item$how", $p( $A ) . $list( $A, $B, $C ), $p( $a ) . $list( $a, $b, $c ) ); $n = count( $w['checked'] ); $set( $en, $p( $A ) . $list( $A, $C ) ); $tick();
	ok( $p( $a ) . ( $model ? $list( $a, $b, $c ) : $list( $a, $c ) ) === $body( $es ) && ( $model ? 'failed' : 'done' ) === $state( $en ) && 1 === substr_count( $sent( $n ), '<item' ) && str_contains( $sent( $n ), "><en>$B</en><es>$b</es>" ), "an item of a list goes, and the check says $how: " . ( $model ? 'nothing is written' : 'so does hers' ) );
}
list( $en, $es ) = $make2( 'only', $list( $A, $B, $C ), $list( $a, $b, $c ) ); $set( $en, $list( $A, $C ) ); $w['still'] = null; $tick(); ok( $list( $a, $c ) === $body( $es ) && 'done' === $state( $en ), 'the same in a note that is one list: hers goes' );
$w['still'] = $no; list( $en, $es ) = $make2( 'double', $p( $A ) . $list( $A, $B, $B ), $p( $a ) . $list( $a, $b, 'Lo mismo otra vez, a mano.' ) ); $n = count( $w['checked'] ); $set( $en, $p( $A ) . $list( $A, $B ) ); $tick();
ok( str_contains( $sent( $n ), '<es>Lo mismo otra vez, a mano.</es>' ) && str_contains( $body( $es ), 'otra vez' ) && 'failed' === $state( $en ), 'one of two items with the same words goes: the second Spanish one is read too' );
$w['still'] = null;

echo "\nGroup: what may not be sent\n";
$S = 'The boat of 1987 was bought from Anna Smith for ten coins.'; $s = 'El bote de 1987 se lo compré a Anna Smith por diez monedas.'; $shown = static fn( $es ) => 'publish' === get_post_status( $es );
list( $en, $es ) = $make2( 'hidden', $p( $A ) . $p( $S ) . $p( $B ), $p( $a ) . $p( $s ) . $p( $b ) ); $n = $count(); $set( $en, $p( $A ) . $hide( $S ) . $p( $B ) ); $tick();
ok( $p( $a ) . $p( $b ) === $body( $es ) && $shown( $es ) && $n === $count(), 'hidden in English: nothing is sent, and hers goes, for it shares its names and figures' );
list( $en, $es ) = $make2( 'hidden2', $p( $A ) . $p( $S ) . $p( $B ), $p( $a ) . $p( $b ) . $p( $s ) ); $n = $count(); $set( $en, $p( $A ) . $hide( $S ) . $p( $B ) ); $tick();
ok( $p( $a ) . $p( $b ) . $p( $s ) === $body( $es ) && ! $shown( $es ) && 'failed' === $state( $en ) && $n === $count(), 'the same with hers in another order: nothing is written or sent, and it stays off the site' );
$S3 = str_replace( 'ten', '10', $S ); $s3 = str_replace( 'diez', '10', $s ); $O = 'The pier of Smith is 10 years old.'; $o = 'El muelle de Smith tiene 10 años.';
list( $en, $es ) = $make2( 'hidden3', $p( $S3 ) . $p( $A ) . $p( $O ) . $p( $B ), $p( $o ) . $p( $a ) . $p( $s3 ) . $p( $b ) ); $n = $count(); $set( $en, $hide( $S3 ) . $p( $A ) . $p( $O ) . $p( $B ) ); $tick();
ok( str_contains( $body( $es ), $p( $o ) ) && ! $shown( $es ) && 'failed' === $state( $en ) && $n === $count(), 'hers is two places away, and the one in its place shares a name and a figure with it: nothing is written or sent, and it stays off the site' );
list( $en, $es ) = $make2( 'hers', $p( $A ) . $p( $S ) . $p( $B ), $p( $a ) . $hide( $s ) . $p( $b ) ); $n = count( $w['checked'] ); $set( $en, $p( $A ) . $p( str_replace( 'ten', 'six', $B ) ) ); $tick();
ok( $p( $a ) . $p( $b ) === $body( $es ) && ! str_contains( $sent( $n ), 'Smith' ), 'hidden on the Spanish page: its words are not sent either' );

echo "\nGroup: it comes back\n";
$S2 = str_replace( 'Anna', '<a href="https://example.test/anna">Anna</a>', $S ); $s2 = str_replace( 'Anna', '<a href="https://example.test/anna">Anna</a>', $s );
foreach ( array(
	'taken out'                 => array( $p( $A ) . $p( $S2 ) . $p( $B ), $p( $a ) . $p( $s2 ) . $p( $b ), $p( $A ) . $p( $B ) ),
	'hidden'                    => array( $p( $A ) . $p( $S ) . $p( $B ), $p( $a ) . $p( $s ) . $p( $b ), $p( $A ) . $hide( $S ) . $p( $B ) ),
	'an item taken out'         => array( $p( $A ) . $p( $C ) . $list( $A, $S, $B ), $p( $a ) . $p( $c ) . $list( $a, $s, $b ), $p( $A ) . $p( $C ) . $list( $A, $B ) ),
) as $how => list( $e, $h, $less ) ) {
	list( $en, $es ) = $make2( 'back' . md5( $how ), $e, $h ); $set( $en, $less ); $tick(); $gone = $h !== $body( $es ); $set( $en, preg_replace( '/calm/', 'rough', $less, 1 ) ); $tick(); $n = $count(); $set( $en, $e ); $w['still'] = null; $tick();
	ok( $gone && $h === $body( $es ) && 'done' === $state( $en ) && 1 >= $count() - $n, "$how, another change, and put back: hers is there again, byte for byte" );
}
list( $en, $es ) = $make2( 'backlook', $p( $A ) . $p( $S ) . $p( $B ), $p( $a ) . $p( $s ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B ) ); $tick();
update_post_meta( $es, SN_NOTE_ES_UNAPPLIED, array( array( 'n' => 1, 'reason' => 'x' ) ) ); $set( $es, $body( $es ) ); $n = $count(); $set( $en, $p( $A ) . $p( $S ) . $p( $B ) ); $tick();
ok( $p( $a ) . $p( $s ) . $p( $b ) === $body( $es ) && $n === $count(), 'the same after she saved hers to clear what there was to look at' );
list( $en, $es ) = $make2( 'backlink', $p( $A ) . $p( $S2 ) . $p( $B ), $p( $a ) . $p( $s2 ) . $p( $b ) ); $set( $en, $p( $A ) . $p( $B ) ); $tick(); $set( $en, $p( $A ) . $p( str_replace( '/anna', '/smith', $S2 ) ) . $p( $B ) ); $tick();
ok( str_contains( $body( $es ), 'test/smith' ) && ! str_contains( $body( $es ), 'test/anna' ), 'back with another link: it is not that text, so it is translated' );
done();
