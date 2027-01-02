<?php
/**
 * Native window leaf: Content → Notes in Spanish
 * (apps/sn-dashboard/parts/leaves/content-spanish.php) against its classic
 * twin (inc/note-es-admin-card.php): the same figures, sentence, failures and
 * buttons on both, and nothing on either that the queue would refuse.
 *
 * Run: php tests/os-leaf-content-spanish.php
 */
require_once __DIR__ . '/lib/os-leaf-harness.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

// The figures are set here; tests/note-es-actions.php proves how they are counted.
function sn_note_es_facts(): array { return $GLOBALS['__facts']; }
function sn_note_es_ready() { return true; }
const SN_NOTE_ES_TYPE = 'sn_note_es';
$src = (string) file_get_contents( SNT_PATH . 'inc/note-es-translate-facts.php' );
foreach ( array( 'sn_note_es_sum', 'sn_note_es_how_many', 'sn_note_es_failed', 'sn_note_es_limit_stops_it', 'sn_note_es_status_line', 'sn_note_es_buttons' ) as $fn ) {
	preg_match( '~^function ' . $fn . '\(.*?^}~ms', $src, $m );
	eval( $m[0] );
}
if ( ! function_exists( '_n' ) ) { function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; } }
if ( ! function_exists( 'wp_sprintf_l' ) ) { function wp_sprintf_l( $p, $list ) { return implode( ' and ', $list ); } } // Two at most here.
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); } }
require SNT_PATH . 'inc/admin-render-sections.php';
require SNT_PATH . 'inc/note-es-admin-card.php';
function sn_note_es_pages_url() { return admin_url( 'edit.php?post_type=page&sn_es_made=1' ); } // inc/note-es-admin-pages.php.
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/content-spanish.php';

$base = array( 'total' => 91, 'translated' => 40, 'waiting' => 7, 'stale' => 2, 'look' => 0, 'failed' => array(), 'queued' => 0, 'pending' => 0, 'estimate' => 0.0, 'spend' => 3.456, 'month' => 0.0, 'limit' => 0.0, 'ready' => true, 'queue' => array( 'state' => 'on', 'reason' => '', 'resume_at' => 0 ) );
$both = static function ( array $change ) use ( $base ) {
	$GLOBALS['__facts'] = $change + $base;
	return array( 'classic' => snt_leaf_classic_html( 'sn_admin_render_note_es_section' ), 'kit' => snt_leaf_paint( 'content', 'spanish' ) );
};
$each = static function ( array $html, callable $test ) { return $test( html_entity_decode( $html['classic'], ENT_QUOTES, 'UTF-8' ) ) && $test( html_entity_decode( $html['kit'], ENT_QUOTES, 'UTF-8' ) ); };

ok( isset( \SignalNoise\OpenStationHost\Dashboard\painters()['content/spanish'] ), 'the painter is registered under content/spanish' );

$h = $both( array() );
ok( $each( $h, static fn( $t ) => str_contains( $t, '40' ) && str_contains( $t, '91' ) && ! str_contains( $t, 'Read by you' ) && str_contains( $t, '$3.46' ) && str_contains( $t, 'Up to date.' ) && str_contains( $t, 'edit.php?post_type=sn_note_es' ) ), 'both: the way to the list, translated of how many, the month\'s spend, and where the queue stands' );
ok( $each( $h, static fn( $t ) => ! str_contains( $t, 'note_es_start' ) && ! str_contains( $t, 'note_es_stop' ) ), 'nothing to do: no button on either' );
$h = $both( array( 'look' => 3 ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, '3 notes have a text for you to look at' ) && str_contains( $t, 'With a text to look at' ) ), 'texts to look at: counted and said on both' );
ok( $each( $h, static fn( $t ) => ! str_contains( $t, 'action=edit' ) ), 'with none named, there is no list' );
$h = $both( array( 'look' => 1, 'look_at' => array( array( 'id' => 71, 'title' => 'La <i>red</i>' ) ), 'pages' => array( 'look' => 1, 'look_at' => array( array( 'id' => 72, 'title' => 'Accesibilidad' ) ), 'rows' => array(), 'failed' => array() ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'post=71&action=edit' ) && str_contains( $t, 'post=72&action=edit' ) && str_contains( $t, 'Accesibilidad' ) && str_contains( $t, '<i>red</i>' ) ) && ! str_contains( $h['classic'] . $h['kit'], '<i>red' ), 'both: each note and page with one is named, as the way to its Spanish editor' );
ok( ! preg_match( '~class="(button|sn-fieldset|widefat)~', $h['kit'] ), 'the window has none of wp-admin\'s markup' );

$h = $both( array( 'pending' => 44, 'estimate' => 12.345, 'queue' => array( 'state' => '', 'reason' => '', 'resume_at' => 0 ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'Translate 44 notes' ) && str_contains( $t, 'about $12' ) && str_contains( $t, 'estimate' ) && str_contains( $t, 'note_es_start' ) ), 'before Start: how many notes, and a cost that is called an estimate' );
$h = $both( array( 'pending' => 44, 'estimate' => 0.0, 'queue' => array( 'state' => '', 'reason' => '', 'resume_at' => 0 ) ) );
ok( $each( $h, static fn( $t ) => ! str_contains( $t, '$0' ) && str_contains( $t, 'has no price here' ) ), 'a model without a price: it says so, never $0' );

$h = $both( array( 'pending' => 9, 'queued' => 9, 'queue' => array( 'state' => 'on', 'reason' => 'The key <b>was</b> refused', 'resume_at' => 1893500000 ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'note_es_start' ) && str_contains( $t, 'note_es_stop' ) && str_contains( $t, 'Try now' ) ), 'on hold: Try now and Stop' );
ok( ! str_contains( $h['classic'], '<b>was</b>' ) && ! str_contains( $h['kit'], '<b>was</b>' ) && str_contains( $h['classic'], 'was' ) && str_contains( $h['kit'], 'was' ), 'the reason is escaped on both' );

$one = array( 'id' => 5, 'title' => 'A <i>title</i>', 'reason' => 'It has a block that cannot be read', 'at' => 1767225600 );
$h   = $both( array( 'pending' => 1, 'estimate' => 0.4, 'failed' => array( $one ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, '1 note could not be translated.' ) && ! str_contains( $t, 'Up to date' ) && str_contains( $t, 'Try 1 note again' ) && str_contains( $t, 'about $0.40' ) && ! str_contains( $t, 'wait' ) ), 'only failed notes left: how many, a button to try them again and its cost; not "up to date", and nothing that waits' );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'It has a block that cannot be read' ) && str_contains( $t, 'post=5' ) && str_contains( $t, 'title' ) ), 'a failed note: its title, its reason and its editor, on both' );
ok( ! str_contains( $h['classic'], '<i>title</i>' ) && ! str_contains( $h['kit'], '<i>title</i>' ), 'the title is escaped on both' );
$h = $both( array( 'pending' => 3, 'failed' => array( $one ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, '1 note could not be translated.' ) && str_contains( $t, 'Translate 3 notes' ) ), 'a failed one among others: how many failed, and a button that counts them all' );
$h = $both( array( 'pending' => 2 ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, '2 notes have no Spanish version.' ) && ! str_contains( $t, 'Up to date' ) && str_contains( $t, 'Translate 2 notes' ) ), 'notes without a Spanish one: it says so beside the button' );

$h = $both( array( 'moves' => array( array( 'id' => 6, 'title' => 'Uno <i>x</i>', 'reason' => 'It did not move to /notas/<i>dos</i>/: slug taken', 'at' => 0 ) ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'Uno' ) && str_contains( $t, 'slug taken' ) && str_contains( $t, 'post=6' ) && str_contains( $t, 'Up to date.' ) && ! str_contains( $t, 'Jan 1' ) ) && ! str_contains( $h['classic'] . $h['kit'], '<i>' ), 'both: a note that did not get its new address, with the reason and its editor, and no time' );

$pages = static fn( array $rows, array $more = array() ) => array( 'pages' => $more + array( 'total' => count( $rows ), 'queued' => 0, 'pending' => 0, 'estimate' => 0.0, 'failed' => array(), 'rows' => $rows ) );
$h = $both( $pages( array() ) );
ok( $each( $h, static fn( $t ) => ! str_contains( $t, 'Pages in Spanish' ) ), 'no Page yet: no word about them on either' );
$h = $both( $pages( array( array( 'id' => 7, 'title' => 'Access <i>x</i>', 'url' => 'https://x.test/accesibilidad/', 'state' => 'Up to date' ), array( 'id' => 8, 'title' => 'Now', 'url' => '', 'state' => 'Failed: slug <i>x</i> taken' ) ), array( 'pending' => 1, 'estimate' => 2.0 ) ) );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'Pages in Spanish' ) && str_contains( $t, 'https://x.test/accesibilidad/' ) && str_contains( $t, '/accesibilidad/<' ) && str_contains( $t, 'Up to date' ) && str_contains( $t, 'slug' ) && str_contains( $t, 'edit.php?post_type=page&sn_es_made=1' ) ), 'both: each Page with its address, where it stands, and the way to their list' );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'in one you edited, only what changed is checked' ) ), 'and says that one you edited is not translated again' );
ok( ! str_contains( $h['classic'], '<i>x</i>' ) && ! str_contains( $h['kit'], '<i>x</i>' ), 'escaped on both' );
$h2 = $both( array( 'texts' => array( 'queued' => 0, 'pending' => 1, 'estimate' => 0.1, 'failed' => array( array( 'id' => 0, 'title' => 'A <i>line</i>', 'reason' => 'Cut', 'at' => 1767225600 ) ) ) ) );
ok( $each( $h2, static fn( $t ) => str_contains( $t, '1 sentence could not be translated.' ) && str_contains( $t, 'Try 1 sentence again' ) && str_contains( $t, 'Cut' ) && ! str_contains( $t, 'post=0' ) ) && ! str_contains( $h2['classic'] . $h2['kit'], '<i>line</i>' ), 'a sentence that failed: its words and the reason, with no editor to go to' );
$texts = static fn( array $more ) => $more + array( 'texts' => array( 'queued' => 4, 'pending' => 4, 'estimate' => 0.1, 'failed' => array() ) );
ok( $each( $both( $texts( array() ) ), static fn( $t ) => str_contains( $t, 'Running. 4 sentences are waiting.' ) ) && $each( $both( $texts( array( 'queued' => 2 ) ) ), static fn( $t ) => str_contains( $t, 'Running. 2 notes and 4 sentences are waiting, about one every five minutes.' ) ), 'the pace is that of the notes and the pages: the sentences go together' );
ok( $each( $h, static fn( $t ) => str_contains( $t, 'Translate 1 page' ) && str_contains( $t, 'about $2' ) ), 'and only Pages left: the button and the cost are theirs' );
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
