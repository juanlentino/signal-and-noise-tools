<?php
/**
 * Standalone test: code in a note (inc/note-es-translate-pieces.php, -active.php).
 * A script, a quoted value and a frame's own page go to the Spanish side as they
 * are; the words around them are read, and what runs is compared word for word.
 *
 * Run: php tests/note-es-code.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-edited.php';
$html = static fn( $x ) => "<!-- wp:html -->\n$x\n<!-- /wp:html -->\n\n";
$read = static fn( $c ) => ( $v = sn_note_es_values( $c ) ) instanceof WP_Error ? $v->get_error_message() : array_column( $v, 'text' );

echo "Group: which words are read\n";
foreach ( array(
	'a tag in a script'            => array( '<script>const a = `<img alt="Three boats">`;</script><p>Out at sea</p>', array( 'Out at sea' ) ),
	'a style'                      => array( '<style title="Night">a::after{content:"<b title=\'Boats\'>"}</style><p>Out at sea</p>', array( 'Out at sea' ) ),
	'the page of a frame'          => array( '<iframe title="A map" srcdoc="<p>Hello there</p>"></iframe>', array( 'A map' ) ),
	'a handler with a >'           => array( '<button onclick="say(\'1 > Hello there\')">Go on</button>', array( 'Go on' ) ),
	'a > in a name that is spoken' => array( '<img src="a.png" alt="Boats > cars">', array( 'Boats &gt; cars' ) ),
	'the name of a drawing'        => array( '<svg viewBox="0 0 9 9"><title id="a>b">Three boats</title><text>Out at <tspan>sea</tspan></text></svg>', array( 'Three boats', 'Out at', 'sea' ) ),
	'a field with a tag in it'     => array( '<textarea>Three <b>old</b> boats</textarea>', array( 'Three', 'old', 'boats' ) ),
	'a text field'                 => array( '<textarea placeholder="Your words">Hello there</textarea>', array( 'Your words', 'Hello there' ) ),
	'a comment and a loose <'      => array( '<p>Ten < twelve</p><!-- <b>not this</b> --><p>Out at sea</p>', array( 'Ten < twelve', 'Out at sea' ) ),
) as $what => list( $x, $want ) ) {
	$got = $read( $html( $x ) );
	ok( $want === $got && $html( $x ) === sn_note_es_put( $html( $x ), $got ), "$what: " . implode( ' | ', $want ) );
}

echo "\nGroup: a whole pass leaves the code as it is\n";
foreach ( array(
	'a tag in a script'   => '<script>const a = `<img alt="Three boats">`;</script>',
	'the page of a frame' => '<iframe title="A map" srcdoc="<p>Hello there</p>"></iframe>',
	'a handler with a >'  => '<button onclick="say(\'1 > Hello there\')">Go on</button>',
) as $what => $x ) {
	$w['answer'] = static fn( $c ) => preg_replace( '~(<p data-n="\d+"[^>]*>).*?</p>~s', '$1Botes \${go()}</p>', $c );
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => "Note $what", 'post_name' => 'c' . md5( $what ), 'post_content' => $p( $A ) . $html( $x ), 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
	sn_note_es_queue_note( $id ); $tick(); $es = sn_note_es_for( $id );
	$code = preg_match( '~<script.*</script>|srcdoc="[^"]*"|onclick="[^"]*"~s', $x, $m ) ? $m[0] : '';
	ok( 'done' === $state( $id ) && $es && $code && str_contains( $body( $es ), $code ), "$what: done, and word for word" );
}

echo "\nGroup: where it is not certain what is code, nothing is sent and the reason names the element\n";
$para = "<!-- wp:paragraph -->\n<p>Hello there</p>\n<!-- /wp:paragraph -->";
foreach ( array(
	'a block inside a script'          => array( $html( "<script>const a = `$para`;</script>" ), 'script' ),
	'a script left open before one'    => array( $html( '<script>const a = `' ) . $p( $A ) . $html( '`;</script>' ), 'script' ),
	'a handler left open before one'   => array( $html( '<button onclick="' ) . $p( $A ) . $html( '">Go on</button>' ), 'button' ),
	'a block inside a spoken name'     => array( $html( "<b title=\"$para\">Go on</b>" ), 'b' ),
	'a comment around a block'         => array( $html( '<!-- old' ) . $p( $A ) . $html( '-->' ), 'comment' ),
	'a script in the name of a drawing' => array( $html( '<svg><title>Boats <script>a=`</title><g>Hello there</g>`</script></svg>' ), 'title' ),
	'a name in the style of a drawing' => array( $html( '<svg><style><title><script>a=`</style><g>Hello there</g>`</script></svg>' ), 'style' ),
	'a tag in the script of a drawing' => array( $html( '<svg><script>"<b onclick=\'"</script><b>Hello there</b>\'></svg>' ), 'script' ),
	'a name with no text'              => array( $html( '<svg viewBox="0 0 9 9"><title/><text>Boats</text></svg>' ), 'title' ),
	'a name in a list of options'      => array( $html( '<select><title><script>a=`</title><b>Hello there</b>`</script></select>' ), 'title' ),
	'a drawing that ends too early'    => array( $html( '<svg><desc><p></svg></p></desc><title><script>a=`</title><g>Hello there</g>`</script>' ), 'title' ),
	'a formula with the end of a drawing' => array( $html( '<math></svg><style><g</style>Hello there' ), 'style' ),
	'a comment in the style of a drawing'  => array( $html( '<svg><style><!--><title><script>a=`--></style><g>Hello there</g>`</script></svg>' ), 'style' ),
	'a comment in the name of a drawing'   => array( $html( '<svg><title><!-->&lt;<style><!--></title>Hello there' ), 'title' ),
	'marked text that goes past its style' => array( $html( '<svg><style><![CDATA[.a{}</style><b title="]]><script>a=`">Hello there</b>`</script></svg>' ), 'style' ),
	'a form in a described drawing'        => array( $html( '<svg><g><desc><form><select><form></form></select></form></desc></svg><form></form></g><title><script>a=`</title><b>Hello there</b>`</script>' ), 'title' ),
	'an object in a table in a drawing'    => array( $html( '<svg><g><desc><table><tr><td><b><table><object><tr></tr></object></table></b></td></tr></table>x</desc></svg></b></g><title><script>a=`</title><b>Hello there</b>`</script>' ), 'title' ),
	'HTML in a drawing before a script'    => array( $html( '<svg><foreignObject><p>Hello there</p></foreignObject></svg><script>t.innerHTML = "<b>" + v + "</b>";</script>' ), 'script' ),
	'a table in a described drawing'       => array( $html( '<svg><desc><table><tr><td>x</td></tr></table></desc></svg><title><script>a=`</title><b>Hello there</b>`</script>' ), 'title' ),
	'a column in a template'               => array( $html( '<template><col><title></template><script>a=`</title><b>Hello there</b>`</script>' ), 'title' ),
	'a template in a list of options'      => array( $html( '<select><template></select></template><title><script>a=`</title><b>Hello there</b>`</script>' ), 'title' ),
	'an open element in a described drawing' => array( $html( '<svg><foreignObject><div></foreignObject></svg><title><script>a=`</title><g>Hello there</g>`</script>' ), 'title' ),
	'a drawing that only looks empty'      => array( $html( '<svg data-a=b/><title><script>a=`</title><g>Hello there</g>`</script>' ), 'title' ),
	'a drawing left open before one'   => array( $html( '<svg><g>' ) . $html( '<title><script>a=`</title><g>Hello there</g>`</script>' ), 'title' ),
	'marked text of a drawing'         => array( $html( '<svg><![CDATA[ > <b title="]]><script>a=`">Hello there</b>`</script></svg>' ), 'comment' ),
	'the end of a noscript in a value' => array( $html( '<noscript><img data-a="</noscript><script>a=`"><b>Hello there</b>`</script></noscript>' ), 'img' ),
	'a link left open'                 => array( $p( 'Out at <a href="https://x.test/>sea</a>' ), 'a' ),
) as $what => list( $x, $name ) ) {
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => "Note $what", 'post_name' => 'd' . md5( $what ), 'post_content' => $p( $A ) . $x, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
	$n = count( $w['asked'] ); sn_note_es_queue_note( $id ); $tick(); $why = sn_note_es_state( $id )['reason'];
	ok( 'failed' === $state( $id ) && ! sn_note_es_for( $id ) && count( $w['asked'] ) === $n && str_contains( $why, "ends: $name." ), "$what: $why" );
	ok( is_wp_error( sn_note_es_brings( array( $p( $a ) . $x ), array( $p( $A ) ) ) ) && is_wp_error( sn_note_es_brings( array( str_replace( array( 'Hello', 'sea' ), array( 'Hola', 'mar' ), $p( $a ) . $x ) ), array( $p( $A ) . $x ) ) ), 'and a body with one is not saved' );
}
foreach ( array(
	'a drawing with a name, a text and a style' => '<svg viewBox="0 0 9 9"><title>Boats</title><desc>Three of them</desc><style>.a>.b{fill:red}</style><style><![CDATA[.a{fill:red}]]></style><text>Out at sea</text></svg><script>const a = "b";</script>',
	'a script beside a drawing'                 => '<svg><g></g></svg><script>x.innerHTML = "<b>Boats</b>";</script><p>Out at sea</p>',
	'a described drawing before a script'       => '<svg viewBox="0 0 9 9"><title>Boats</title><desc>Three of them</desc><text>Out at sea</text></svg><p>Hello there</p><script>for(var i=0;i<n;i++){x(i)}</script>',
	'a described drawing and a formula before a script' => '<svg><title>Boats</title><desc>At sea</desc><g/></svg><math><mi>x</mi><mo>=</mo><mn>1</mn></math><script>t.innerHTML = "<b>" + v + "</b>";</script>',
	'a drawing with HTML in it, and no code with markup after it' => '<svg><foreignObject><div><p>Boats<br>at <b>sea</b></p></div></foreignObject></svg><script>x( 1 );</script>',
	'an empty drawing before a field'           => '<svg/><desc/><textarea readonly><iframe src="x"></iframe></textarea>',
	'a template before a script'                => '<template><table><tr><td>Boats</td></tr></table></template><script>t.innerHTML = "<b>" + v + "</b>";</script>',
	'a list of options'                         => '<select><option>Boats</option></select><textarea>Out at sea</textarea>',
	'a comment and a noscript'                  => '<!-- <b>old</b> --><noscript><p>Boats</p></noscript>',
) as $what => $x ) {
	ok( is_array( sn_note_es_values( $p( $A ) . $html( $x ) ) ), "$what: read" );
}

echo "\nGroup: what may change beside code\n";
list( $en, $es ) = $make( 'across', $p( $A ) . $p( $B ), $p( $a ) . $p( $b ) ); $n = count( $w['checked'] ) + count( $w['asked'] ); $was = $body( $es );
$set( $en, $p( $A ) . $html( '<template><col>' ) . $p( str_replace( 'ten', 'twelve', $B ) ) . $html( '<title><script>a=`</title><b>x</b>`</script>' ) ); $tick();
ok( 'failed' === $state( $en ) && $body( $es ) === $was && count( $w['checked'] ) + count( $w['asked'] ) === $n && str_contains( sn_note_es_state( $en )['reason'], 'ends: title.' ), 'one that a person edited: the same, where only the whole body tells' );
$en = $html( '<iframe title="A map" srcdoc="<p>Hello</p>"></iframe><svg data-a="1"><title>Boats</title></svg>' );
ok( null === sn_note_es_brings( array( str_replace( array( 'A map', 'Boats' ), array( 'Un mapa', 'Botes' ), $en ) ), array( $en ) ), 'the spoken name of a frame and of a drawing may change' );
foreach ( array(
	'sample text with a setting'      => array( $html( '<pre data-l="en" aria-label="A sample">a &lt; b</pre><p>Out at sea</p>' ), 'Out at sea', 'En el mar' ),
	'a > in a picture with a setting' => array( $html( '<img src="a.png" data-a="1" alt="Boats > cars">' ), 'Boats > cars', 'Botes &gt; autos' ),
	'a Key term about a tag'          => array( '<!-- wp:signal-noise/term {"term":"Title","definition":"The \u003ctitle\u003e of a page."} /-->' . "\n\n", 'of a page', 'de una página' ),
	'a drawing with its first line'   => array( $html( '<?xml version="1.0"?><svg viewBox="0 0 9 9"><text>Boats</text></svg>' ) . '<!-- wp:signal-noise/term {"term":"Net","definition":"It holds."} /-->' . "\n\n", 'It holds', 'Sostiene' ),
) as $what => list( $x, $was, $now ) ) {
	ok( null === sn_note_es_brings( array( str_replace( $was, $now, $x ) ), array( $x ) ), "$what: its words may" );
}
$GLOBALS['shortcode_tags'] = array( 'gallery' => 'strlen', 'sn_email' => 'strlen' );
$two = $html( '<h2>He said [<em>sic</em>] today</h2>' );
ok( is_wp_error( sn_note_es_brings( array( str_replace( 'sic', 'gallery', $two ) ), array( $two ) ) ), 'nor a shortcode that two texts make together' );
$two = $p( 'The <em>small</em> [sn_email]boats of the sea[/sn_email] leave.' );
ok( null === sn_note_es_brings( array( $p( 'Salen los <em>pequeños</em> [sn_email]botes del mar[/sn_email].' ) ), array( $two ) ), 'the words between the two halves of a shortcode may' );
ok( is_wp_error( sn_note_es_brings( array( str_replace( 'Hello', 'Hola', $en ) ), array( $en ) ) ), 'the page inside a frame may not' );
done();
