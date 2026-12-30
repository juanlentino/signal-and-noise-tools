<?php
/**
 * Standalone test: every visible text of a note is found, numbered and put
 * back in its place, and nothing else moves (inc/note-es-translate-segments.php).
 * On core's own parser, serializer and HTML splitter.
 *
 * Run: php tests/note-es-segments.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/../inc/note-es-translate-segments.php';

$note = (string) file_get_contents( __DIR__ . '/fixtures/note-es/note.html' );
$seen = sn_note_es_values( $note );
ok( is_array( $seen ), 'the note is read' );
$text = array_column( $seen, 'text' );
$kind = array_combine( $text, array_column( $seen, 'kind' ) );
ok( $text === array(
	'A label keeps a <strong>ledger</strong>, and the ledger keeps the <a href="https://example.test/notes/first-stone/">first stone</a> &amp; the <em>second</em>.',
	'Where the river bends', 'Before', 'Loose paper', 'Count the boats', 'Red ones first',
	'Tide table', 'A list of hours &amp; heights. &lt;Not&gt; a forecast.',
	'The harbor closed in <em>1987</em>, says the sign.',
	'Port', 'Share', 'North', '3.3 percent', 'South<br>pier', 'Ports, by share.',
	'Two lines that meet', 'One line climbs and the other falls.', 'BOATS &amp; TIDES', 'Chart', 'Drawn by hand',
), 'every visible value once, in reading order: paragraphs, headings, nested list items, the site\'s own blocks, table cells with their caption, and the words of a drawing' );
ok( 'plain' === $kind['BOATS &amp; TIDES'] && 'plain' === $kind['Tide table'] && 'rich' === $kind['North'], 'the words of a drawing and a term carry no tags; the rest may' );
ok( ! preg_grep( '/font-size|let boats|the labels|^·$/', $text ), 'styles, comments, code and lone signs are not asked about' );

$same = sn_note_es_put( $note, $text );
ok( $same === $note, 'putting the same values back gives the same note, byte for byte' );

$es   = array_map( static fn( $t ) => str_replace( array( 'ledger', 'boats', 'BOATS', 'hours', 'harbor', 'North', 'meet' ), array( 'libro', 'barcos', 'BARCOS', 'horas', 'puerto', 'Norte', 'se cruzan' ), $t ), $text );
$back = sn_note_es_put( $note, $es );
ok( array_column( sn_note_es_values( $back ), 'text' ) === $es, 'other values land in the same places' );
ok( str_contains( $back, 'BARCOS &amp; TIDES' ) && str_contains( $back, '<style>.st-h > .x { font-size: 13px; }</style>' ) && str_contains( $back, '<!-- the labels -->' ), 'inside a drawing only the words change' );
ok( str_contains( $back, '"definition":"A list of horas \u0026 heights. \u003cNot\u003e a forecast."' ), 'a term\'s definition is stored as plain text, escaped the way core stores it' );
ok( str_contains( $back, '<li>Count the barcos<!-- wp:list -->' ), 'a list inside a list item stays inside it' );
ok( is_wp_error( sn_note_es_put( $note, array_slice( $es, 1 ) ) ), 'one value short: nothing is put back' );

// Text in an attribute, of an image.
$img = "<!-- wp:image {\"id\":7} -->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.png\" alt=\"A red &amp; white boat\" class=\"wp-image-7\"/><figcaption class=\"wp-element-caption\">The <em>boat</em></figcaption></figure>\n<!-- /wp:image -->";
$got = sn_note_es_values( $img );
ok( is_array( $got ) && array( 'A red &amp; white boat', 'The <em>boat</em>' ) === array_column( $got, 'text' ), 'an image: its description and its caption' );
$put = sn_note_es_put( $img, array( 'Un barco rojo y "blanco"', 'El <em>barco</em>' ) );
ok( str_contains( $put, 'alt="Un barco rojo y &quot;blanco&quot;"' ) && str_contains( $put, 'src="https://example.test/a.png"' ) && str_contains( $put, 'El <em>barco</em></figcaption>' ), 'an image: both land in their places' );
ok( sn_note_es_put( $img, array_column( $got, 'text' ) ) === $img, 'an image: the same values give the same bytes' );

// What neither route can read is refused by name.
$refused = array(
	'signal-noise/mystery'  => '<!-- wp:signal-noise/mystery {"n":1} /-->',
	'vendor/box'            => '<!-- wp:vendor/box --><div class="b">Some words here</div><!-- /wp:vendor/box -->',
	'vendor/card'           => '<!-- wp:vendor/card {"label":"Some words here"} --><div></div><!-- /wp:vendor/card -->',
	'core/shortcode'        => '<!-- wp:shortcode -->[tides port="north"]<!-- /wp:shortcode -->',
	'core/block'            => '<!-- wp:block {"ref":12} /-->',
	'core/paragraph'        => '<!-- wp:paragraph --><p>See <a href="https://x.test/" title="The old harbor">it</a></p><!-- /wp:paragraph -->',
	'text outside a block'  => 'Just words',
);
foreach ( $refused as $name => $html ) {
	$r = sn_note_es_values( $html );
	ok( is_wp_error( $r ) && 'sn_note_es_unreadable' === $r->get_error_code() && str_contains( $r->get_error_message(), $name ), "refused by name: $name" );
}
$embed = "<!-- wp:embed {\"url\":\"https://video.test/watch\",\"type\":\"video\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://video.test/watch\n</div></figure>\n<!-- /wp:embed -->";
ok( array() === sn_note_es_values( $embed ), 'an embed holds an address, not text' );
ok( array() === sn_note_es_values( '' ), 'an empty note holds nothing' );
done();
