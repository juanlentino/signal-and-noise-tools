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
foreach ( array( 'sn_note_es_limit_stops_it', 'sn_note_es_status_line', 'sn_note_es_buttons' ) as $fn ) {
	preg_match( '~^function ' . $fn . '\(.*?^}~ms', $src, $m );
	eval( $m[0] );
}
if ( ! function_exists( '_n' ) ) { function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); } }
require SNT_PATH . 'inc/admin-render-sections.php';
require SNT_PATH . 'inc/note-es-admin-card.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/content-spanish.php';

$base = array( 'total' => 91, 'translated' => 40, 'waiting' => 7, 'read' => 12, 'stale' => 2, 'failed' => array(), 'queued' => 0, 'pending' => 0, 'estimate' => 0.0, 'spend' => 3.456, 'month' => 0.0, 'limit' => 0.0, 'ready' => true, 'queue' => array( 'state' => 'on', 'reason' => '', 'resume_at' => 0 ) );
$both = static function ( array $change ) use ( $base ) {
	$GLOBALS['__facts'] = $change + $base;
	return array( 'classic' => snt_leaf_classic_html( 'sn_admin_render_note_es_section' ), 'kit' => snt_leaf_paint( 'content', 'spanish' ) );
};
$each = static function ( array $html, callable $test ) { return $test( html_entity_decode( $html['classic'], ENT_QUOTES, 'UTF-8' ) ) && $test( html_entity_decode( $html['kit'], ENT_QUOTES, 'UTF-8' ) ); };

ok( isset( \SignalNoise\OpenStationHost\Dashboard\painters()['content/spanish'] ), 'the painter is registered under content/spanish' );

$h = $both( array() );
ok( $each( $h, static fn( $t ) => str_contains( $t, '40' ) && str_contains( $t, '91' ) && str_contains( $t, '12' ) && str_contains( $t, '$3.46' ) && str_contains( $t, 'Up to date.' ) && str_contains( $t, 'edit.php?post_type=sn_note_es' ) ), 'both: the way to the list, translated of how many, read, the month\'s spend, and where the queue stands' );
ok( $each( $h, static fn( $t ) => ! str_contains( $t, 'note_es_start' ) && ! str_contains( $t, 'note_es_stop' ) ), 'nothing to do: no button on either' );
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
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
