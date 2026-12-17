<?php
/**
 * The style marks the change-label dialog shows for the lines a save adds
 * (inc/editor-change-label-style.php), on the plugin's own detectors: the
 * anti-tell pass's regex counter (inc/jev-tells.php, sn_jev_tells_deterministic)
 * and the banned-phrase lexicon (inc/sn-validate-checks.php).
 *
 * Advisory only: a mark never holds, refuses or changes a save.
 *
 * Run: php tests/editor-change-label-style.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}
function add_action() { return true; }
function add_filter() { return true; }
function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
require_once SNT_PATH . 'inc/jev-tells.php';
require_once SNT_PATH . 'inc/sn-validate-checks.php';
require_once SNT_PATH . 'inc/editor-change-label-style.php';

$marks = static function ( array $lines ) {
	$out = array();
	foreach ( snt_change_label_style_marks( $lines ) as $m ) { $out[ $m['mark'] ] = $m; }
	return $out;
};

ok( array() === snt_change_label_style_marks( array( 'A plain line in American English, with nothing to flag.' ) ), 'clean added lines carry no marks' );
ok( array() === snt_change_label_style_marks( array() ), 'no added lines, no marks' );

$m = $marks( array( "One clause \u{2014} then another.", "A second \u{2014} and a third \u{2014} dash." ) );
ok( 3 === ( $m['em_dash']['count'] ?? 0 ) && 'Em dash' === $m['em_dash']['label'], 'em dashes are counted across every added line, by the anti-tell pass\'s own counter' );
ok( ! isset( $marks( array( 'A hyphen-ated word and an en dash 1990–1995.' ) )['em_dash'] ), 'a hyphen and an en dash are not em dashes' );

$m = $marks( array( 'The colour of the centre was organised by the programme, whilst travelling.' ) );
ok( 6 === ( $m['not_american']['count'] ?? 0 ) && 'Spelling that is not American' === $m['not_american']['label'], 'spellings that are not American are counted' );
ok( 'colour, centre, organised, programme, whilst, travelling' === ( $m['not_american']['detail'] ?? '' ), 'and named, in the order they appear, so the author can find them' );
ok( ! isset( $marks( array( 'The color of the center was organized by the program while traveling. Our hour of flour.' ) )['not_american'] ), 'American spellings, and words that merely end like British ones, are not marked' );
ok( ! isset( $marks( array( 'An analysis by an optimistic analyst put the emphasis on one organism and a cancellation.' ) )['not_american'] ), 'words that share a stem with a British spelling but are spelled the same in both are not marked' );
$m = $marks( array( 'Colour here.', 'More COLOUR there, and behaviours too.' ) );
ok( 3 === $m['not_american']['count'] && 'Colour, behaviours' === $m['not_american']['detail'], 'a repeated word is counted each time and named once; case and plural are kept as written' );
$m = $marks( array( 'A paediatric oestrogen dose by the kerb of a grey two-storey house: mould, a plough, cosy pyjamas, sound judgement, and the tyre he must practise on.' ) );
ok( 12 === ( $m['not_american']['count'] ?? 0 ), 'the list is the dictionaries\' own difference, not a hand-picked few: twelve unrelated British spellings in one line are all marked' );
ok( ! isset( $marks( array( 'A pediatric estrogen dose by the curb of a gray two-story house: mold, a plow, cozy pajamas, sound judgment, and the tire he must practice on.' ) )['not_american'] ), 'and their twelve American forms are not' );
ok( 1 === ( $marks( array( "The colour's hue." ) )['not_american']['count'] ?? 0 ), 'a possessive is read by its word' );

ok( ! isset( $marks( array( 'A likeable imposter in an oversized coat okayed the omelette and the whisky.' ) )['not_american'] ), 'a spelling the dictionary rates as an equal American variant is not marked' );
$m = $marks( array( 'The cancelled catalogue, sombre and ageing, was cataloguing cancellations.' ) );
ok( 5 === ( $m['not_american']['count'] ?? 0 ) && 'cancelled, catalogue, sombre, ageing, cataloguing' === $m['not_american']['detail'], 'four families the dictionary rates as equal variants are marked all the same, by the house list; "cancellations" is American and is not' );
ok( 2 === ( $marks( array( 'A grey flyer.' ) )['not_american']['count'] ?? 0 ), 'a lesser variant still is' );
ok( ! isset( $marks( array( "Un texto organis\u{e9} y colour\u{e1}, en https://example.com/." ) )['not_american'] ), 'a word with an accented letter is read whole, never as the British stem inside it' );
ok( 1 === ( $marks( array( "It\u{2019}s worth noting." ) )['banned_phrase']['count'] ?? 0 ), 'a banned phrase typed with a curly apostrophe is still found' );
ok( array() === snt_change_label_style_marks( array( new stdClass() ) ), 'a failure while reading returns no marks instead of throwing, so the hold that carries them survives' );

$list = file( SNT_PATH . 'data/spelling/not-american.txt', FILE_IGNORE_NEW_LINES );
$sorted = $list; sort( $sorted, SORT_STRING );
ok( count( $list ) > 2000 && $list === array_values( array_unique( $sorted ) ) && array() === preg_grep( '/^[a-z]{4,}$/', $list, PREG_GREP_INVERT ), 'the shipped list holds over two thousand words: lowercase, four letters or more, sorted, no duplicates' );
ok( array() === array_intersect( array( 'color', 'center', 'organize', 'while', 'among', 'towards', 'gray', 'program', 'analysis', 'practice' ), $list ), 'and none of ten common American words is in it' );
ok( false !== strpos( (string) file_get_contents( SNT_PATH . 'data/spelling/README.md' ), 'Copyright 2000-2026 by Kevin Atkinson' ), 'the dictionary source\'s copyright notice travels with the list, as its license asks' );

$m = $marks( array( 'We delve into the landscape. It is not just a test but a crucial one.' ) );
ok( 3 === ( $m['banned_phrase']['count'] ?? 0 ) && 'delve, landscape, crucial' === $m['banned_phrase']['detail'], 'the house banned phrases are counted and named from the existing lexicon' );
ok( 1 === ( $m['not_just']['count'] ?? 0 ) && false === strpos( $m['banned_phrase']['detail'], 'not just' ), '"not just X but Y" is reported once, by the tells counter, not twice' );
ok( isset( $marks( array( 'It could perhaps work, and might possibly hold.' ) )['hedge_cluster'] ), 'a hedge cluster is marked' );
ok( isset( $marks( array( 'The change landed quietly.' ) )['quietly'] ), '"quietly" is marked' );

foreach ( snt_change_label_style_marks( array( "A colour \u{2014} quietly." ) ) as $row ) {
	$shape = isset( $row['mark'], $row['label'], $row['count'], $row['detail'] ) && is_string( $row['label'] ) && '' !== $row['label'] && is_int( $row['count'] );
	if ( ! $shape ) { break; }
}
ok( ! empty( $shape ), 'every mark has a key, a reader-facing label, a count and a detail string' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
