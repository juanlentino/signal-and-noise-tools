<?php
/**
 * Standalone test: what the model answers is checked, not trusted
 * (inc/note-es-translate-checks.php, inc/note-es-translate-call.php). Every
 * number once and in order, the same tags and addresses in each value, one
 * more try alone for a value that fails, then the whole answer is refused.
 *
 * Run: php tests/note-es-checks.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
foreach ( array( 'segments', 'checks', 'active', 'voice', 'call', 'texts' ) as $f ) { require __DIR__ . "/../inc/note-es-translate-$f.php"; }
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );

// ── One value.
$src  = 'See <a href="https://x.test/a/">one <em>thing</em></a> &amp; <a href="https://x.test/b/">two</a>.';
$ok   = static fn( $es, $kind = 'rich', $en = null ) => ! is_wp_error( sn_note_es_accept( $en ?? $src, $es, $kind ) );
ok( $ok( 'Mirá <a href="https://x.test/a/">una <em>cosa</em></a> &amp; <a href="https://x.test/b/">dos</a>.' ), 'the same tags and addresses pass' );
ok( $ok( 'Mirá <a href="https://x.test/b/">dos</a> y <a href="https://x.test/a/">una <em>cosa</em></a>.' ), 'Spanish may put them in another order' );
ok( ! $ok( 'Mirá <a href="https://evil.test/">una <em>cosa</em></a> y <a href="https://x.test/b/">dos</a>.' ), 'a changed address is refused' );
ok( ! $ok( 'Mirá <a href="https://x.test/a/">una <strong>cosa</strong></a> y <a href="https://x.test/b/">dos</a>.' ), 'another tag is refused' );
ok( ! $ok( 'Mirá <a href="https://x.test/a/">una cosa</a> y <a href="https://x.test/b/">dos</a>.' ), 'a lost tag is refused' );
ok( ! $ok( 'Mirá <a href="https://x.test/a/" onclick="x()">una <em>cosa</em></a> y <a href="https://x.test/b/">dos</a>.' ), 'an added attribute is refused' );
ok( ! $ok( 'Mirá <a href="https://x.test/a/">una <em>cosa</a></em> y <a href="https://x.test/b/">dos</a>.' ), 'tags that cross are refused' );
ok( ! $ok( '', 'rich', 'Before' ) && ! $ok( ' ', 'rich', 'Before' ), 'an empty answer is refused' );
ok( ! $ok( 'Antes<!-- wp:html --><!-- /wp:html -->', 'rich', 'Before' ), 'a comment, which could open a block, is refused' );
ok( ! $ok( 'Antes [gallery]', 'rich', 'Before' ), 'an added shortcode is refused' );
ok( ! $ok( 'Un [gallery ids="1"] c.', 'rich', 'A [b] c.' ) && ! $ok( 'Un &#91;gallery ids="1"] c.', 'plain', 'A [b] c.' ), 'nor one in the place of other brackets, also written as a sign in a plain value' );
foreach ( array( '&#91;gallery&#93;', '&amp;#91;gallery&amp;#93;', '&#38;lbrack;gallery]', '&amp;amp;amp;#x5b;gallery]', '&amp;#91;otra&amp;#93;' ) as $sign ) {
	ok( ! $ok( "Un texto $sign.", 'plain', 'A text.' ) && ! $ok( "Un texto $sign.", 'rich', 'A text.' ) && $ok( "Un texto $sign.", 'rich', "A text $sign." ), "however it is written, a bracket that the original has not is refused: $sign" );
}
ok( ! $ok( 'Un texto [gallery].', 'rich', 'A text &#91;gallery&#93;.' ) && ! $ok( 'Un texto &#91;gallery&#93;.', 'plain', 'A text &amp;#91;gallery&amp;#93;.' ) && $ok( 'Un texto &#91;gallery&#93;.', 'rich', 'A text &#91;gallery&#93;.' ), 'nor may one that the original shows as a sign come as a bracket' );
ok( ! $ok( 'Un texto [gallery].', 'rich', 'A text [[gallery]].' ) && ! $ok( 'Un texto [gallery] &#91;1&#93;.', 'rich', 'A text &#91;gallery&#93; [1].' ) && ! $ok( 'Son &#91;sn_build] en total.', 'rich', 'They are [sn_build] in all.' ), 'a shortcode that the original shows does not run, and one that runs is not shown' );
foreach ( array( 1, 8, 11, 12, 14, 31 ) as $sign ) {
	ok( ! $ok( 'Un texto [gal' . chr( $sign ) . 'lery].', 'rich', 'A text [my note].' ) && ! $ok( 'Un texto [gal' . chr( $sign ) . 'lery].', 'plain', 'A text [my note].' ), "nor is a sign that core's filter takes out: $sign" );
}
$t = microtime( true ); $ok( 'Un ' . str_repeat( '&amp;', 8000 ) . '&' . str_repeat( 'amp;', 8000 ), 'rich', 'A text.' );
ok( microtime( true ) - $t < 0.5, 'a long run of signs of signs is read in no time' );
ok( ! $ok( 'Un </ x>texto.', 'rich', 'A text.' ) && ! $ok( "Un \0texto.", 'rich', 'A text.' ) && ! $ok( "Un \0texto.", 'plain', 'A text.' ), 'an end tag with no name, or a sign that no text has, is refused too' );
ok( ! $ok( 'Hecho con [sn_build v="2"].', 'rich', 'Made with [sn_build].' ) && ! $ok( 'Hecho con esto.', 'rich', 'Made with [sn_build].' ), 'a shortcode of the original may not change or go' );
ok( $ok( 'Hecho con [sn_build] [mi nota].', 'rich', 'Made with [sn_build] [my note].' ), 'as it was it passes, and other brackets are words' );
ok( ! $ok( 'Un <em>barco</em>', 'plain', 'A boat' ), 'a value without tags takes none' );
ok( 'Barcos &amp; &lt;mareas&gt;' === sn_note_es_accept( 'Boats &amp; tides', 'Barcos &amp; &lt;mareas&gt;', 'plain' ), 'signs in a plain value stay signs' );
// Core's filter closes a tag that has no end, and mends one that is broken into another.
$seen = 'See <a href="https://x.test/a/">this</a> now';
foreach ( array( '<a href="https://evil.test/x"', '<a href="https://evil.test/x" ', '<a href=https://evil.test/x ', "<a href='https://evil.test/x", '<img src=x onerror=alert(1) ', '<em' ) as $cut ) {
	ok( ! $ok( 'Mirá <a href="https://x.test/a/">esto</a> ahora ' . $cut, 'rich', $seen ), "a tag without its end is refused: $cut" );
}
// The older reader leaves this tag without its address, the one of WordPress 7.2 with the first of the two.
$two = sn_note_es_accept( $seen, 'Mirá <a href="https://x.test/a/"href="https>://evil.test/">esto</a> ahora', 'rich' );
ok( is_wp_error( $two ) || 'Mirá <a href="https://x.test/a/">esto</a> ahora' === $two, 'a tag with two addresses is refused, or has the one of the original and no other' );
ok( array( 1 => 'Uno', 2 => 'Dos', 3 => 'Tres' ) === sn_note_es_numbered( '<p data-is="search title" data-n="1">Uno</p> <p data-n="2" data-is="search description">Dos</p> <p data-n="3">Tres</p>' ), 'a numbered text is found with its mark before the number, after it or without one' );
ok( array() === sn_note_es_numbered( '<p class="x" data-n="1">Uno</p><p data-n="2" onclick="x">Dos</p>' ), 'and not with anything else in its tag' );
ok( ! $ok( 'Mirá <a href="https://x.test/a/">esto</a>, 3 < 4 ahora', 'rich', $seen ) && $ok( 'Mirá <a href="https://x.test/a/">esto</a>, 3 &lt; 4 ahora', 'rich', $seen ), 'a bare <, where the filter would cut the text, is refused; written as a sign it passes' );
ok( 'Mirá <a href="https://x.test/a/">esto</a> ahora' === sn_note_es_accept( $seen, "Mirá <a\n href='https://x.test/a/'>esto</a> ahora", 'rich' ), 'and what is stored is what the filter leaves' );
$long = str_repeat( 'The harbor closes at night and opens in the morning. ', 4 );
ok( ! $ok( 'El puerto cierra.', 'rich', $long ), 'a cut value is refused' );
ok( ! $ok( str_repeat( 'El puerto cierra de noche y abre a la mañana. ', 16 ), 'rich', $long ), 'a value with additions is refused' );

// ── A list of values through the ability.
$values = array(
	array( 'text' => $src, 'kind' => 'rich' ),
	array( 'text' => 'Boats &amp; tides', 'kind' => 'plain' ),
	array( 'text' => 'A short line', 'kind' => 'rich' ),
);
$got = sn_note_es_texts( $values );
ok( is_array( $got ) && 3 === count( $got ) && str_contains( $got[0], 'href="https://x.test/a/"' ) && 'Boatso &amp; tideso' === $got[1], 'three values, one request, three answers in their places' );
ok( 1 === count( $w['asked'] ), 'the note goes in one request' );
$ask = $w['asked'][0];
ok( array( 'content', 'target_language' ) === array_keys( $ask['input'] ) && 'es-es' === $ask['input']['target_language'], 'the ability gets the content and the language, and no post' );
ok( str_contains( $ask['input']['content'], '<p data-n="2">Boats &amp; tides</p>' ), 'each value is numbered' );
ok( 0 === strpos( $ask['instruction'], 'KEEP THE TAGS.' ) && str_contains( $ask['instruction'], 'voseo' ), 'the plugin\'s own instruction stays; the site\'s voice is added' );
ok( str_contains( $ask['instruction'], 'from the start' ) && str_contains( $ask['instruction'], 'clause by clause' ) && ! str_contains( $ask['instruction'], 'leave nothing out' ), 'it asks for Spanish written as Spanish, not for the English order' );
ok( str_contains( $ask['instruction'], 'Take the way it is written, not its words:' . "\nENGLISH: " ) && 6 === substr_count( $ask['instruction'], "\nSPANISH: " ), 'with a text of the site beside its English as the model for the tone' );
ok( str_contains( $ask['instruction'], 'Signs of a translation' ) && str_contains( $ask['instruction'], 'keeps one Spanish form' ), 'it names the signs of a translation, and one word for one thing' );
ok( str_contains( $ask['instruction'], 'Every fact, figure, name, date, condition and limit stays' ), 'and for the same facts' );
$told = array( 'the translation' => $ask['instruction'], 'the reading of the Spanish alone' => sn_note_es_reads_well(), 'the reading beside the English' => sn_note_es_says_the_same() );
foreach ( $told as $who => $text ) {
	ok( str_contains( $text, 'Firma de Origen' ) && str_contains( $text, '"procedencia" only where' ) && str_contains( $text, 'never "firma digital"' ), "provenance is \"Firma de Origen\", for $who" );
	ok( ! preg_match( '~"Provenance" is "procedencia"|"procedencia" for provenance~i', $text ), "and not by its old name, for $who" );
}
foreach ( $told as $who => $text ) {
	ok( 1 === substr_count( $text, SN_NOTE_ES_FIRMA ), "$who is told how the name is used in a sentence" );
}
ok( array() === array_filter( array( '"la firma firma"', '"la Firma de Origen firma"', '"respalda"', '"al firmar, afirmás"', 'drop one', 'nationality', '"las FdO"' ), static fn( $part ) => ! str_contains( SN_NOTE_ES_FIRMA, $part ) ), 'it never signs: another verb or another subject; one "firma" of two, no nationality, and its plural' );
ok( str_word_count( SN_NOTE_ES_FIRMA ) < 60, 'in few words, because they go with every request' );
ok( str_contains( $ask['instruction'], '"la Firma de Origen (FdO)"' ) && str_contains( $ask['instruction'], '"de dónde viene"' ) && str_contains( $ask['instruction'], 'no more of it than the English' ), 'with its initials the first time, the general idea in plain words, and no claim the English does not make' );
ok( 'medium' === $ask['effort'] && 'low' === apply_filters( 'snt_insights_anthropic_effort', 'low' ), 'the translation gets more room to think than the other features, in its own calls only' );
$b = $ask['builder']->got;
ok( array( 'default-model', 'fallback-model' ) === $b['using_model_preference'] && 16000 === $b['using_max_tokens'][0] && array( 'effort' => 'medium' ) === $b['using_model_config'][0]->o, 'the owner\'s model, with room to think' );
ok( 180.0 === (float) $ask['timeout'] && 1 === $ask['depth'], 'a wait fit for cron, and the site\'s other spend recorder stands down' );
ok( array( array( 'note_es_translate', 'default-model' ) ) === $w['usage'], 'the spend is written once, under its own name' );
ok( 0 === snt_ai_own_call_depth() && 30 === apply_filters( 'wp_ai_client_default_request_timeout', 30 ) && 'I' === apply_filters( 'wpai_content_translation_system_instruction', 'I', array() ) && 250 === apply_filters( 'wpai_min_content_length', 250, '' ) && ! has_action( 'wp_ai_client_after_generate_result' ), 'after the call nothing of it is left in the plugin\'s filters' );

// The answer comes through core's filter, which rewrites some styles; so does the original it is compared with.
foreach ( array( 'a highlighted word' => 'A <mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color">word</mark> here.', 'an image in the line' => 'A <img class="wp-image-12" style="width: 20px;" src="https://x.test/a.png" alt="flag"> here.' ) as $name => $en ) {
	$w['asked'] = array(); $r = sn_note_es_texts( array( array( 'text' => $en, 'kind' => 'rich' ) ) );
	ok( is_array( $r ) && 1 === count( $w['asked'] ) && str_contains( $r[0], 'hereo.' ), "$name passes the first time" );
}

$run = static function ( $answer ) use ( &$w, $values ) { $w['asked'] = array(); $w['answer'] = $answer; return sn_note_es_texts( $values ); };
$es  = static fn( $c ) => snt_test_spanish( $c );
$why = static fn( $r ) => is_wp_error( $r ) ? $r->get_error_code() : 'no error';

$r = $run( static fn( $c, $n ) => 1 === $n ? preg_replace( '~<p data-n="2">.*?</p>~s', '', $es( $c ) ) : $es( $c ) );
ok( is_array( $r ) && 2 === count( $w['asked'] ) && '<p data-n="2">Boats &amp; tides</p>' === $w['asked'][1]['input']['content'], 'a missing number is asked again, once and alone' );
$r = $run( static fn( $c, $n ) => 1 === $n ? $es( $c ) . '<p data-n="2">otra cosa</p>' : $es( $c ) );
ok( is_array( $r ) && 'Boatso &amp; tideso' === $r[1] && 2 === count( $w['asked'] ), 'a doubled number is asked again, neither answer is guessed' );
$r = $run( static fn( $c, $n ) => 1 === $n ? preg_replace( '~(<p data-n="1">.*?</p>)\s*(<p data-n="2">.*?</p>)~s', '$2$1', $es( $c ) ) : $es( $c ) );
ok( is_array( $r ) && 2 === count( $w['asked'] ) && str_contains( $r[0], 'x.test/a/' ), 'a number out of order is asked again' );
$r = $run( static fn( $c ) => str_replace( 'https://x.test/a/', 'https://evil.test/', $es( $c ) ) );
ok( 'sn_note_es_shape' === $why( $r ) && 2 === count( $w['asked'] ), 'a changed address twice: the whole answer is refused' );
ok( str_contains( $r->get_error_message(), 'See one thing' ), 'and the reason names the text' );
$r = $run( static fn( $c ) => substr( $es( $c ), 0, 60 ) );
ok( 'sn_note_es_shape' === $why( $r ), 'a cut answer is refused' );
$r = $run( static fn( $c ) => 'I cannot help with that.' );
ok( 'sn_note_es_shape' === $why( $r ), 'a refusal in words is refused' );
$many = array_fill( 0, 20, $values[2] );
$w['asked'] = array(); $r = sn_note_es_texts( $many );
ok( 'sn_note_es_shape' === $why( $r ) && 1 === count( $w['asked'] ), 'most of a long answer missing: refused at once, with no more requests' );
$r = $run( static fn( $c ) => new WP_Error( 'prompt_client_error', 'Too many requests', array( 'status' => 429 ) ) );
ok( 'prompt_client_error' === $why( $r ) && 1 === count( $w['asked'] ), 'a provider error comes back as it is, after one request' );
$r = $run( static function () { throw new RuntimeException( 'boom' ); } );
ok( 'sn_note_es_crash' === $why( $r ) && 0 === snt_ai_own_call_depth() && ! has_action( 'wp_ai_client_after_generate_result' ), 'an exception becomes a reason, and the filters are taken off' );
$eng = array_fill( 0, 3, array( 'text' => trim( $long ), 'kind' => 'rich' ) );
$w['answer'] = static fn( $c ) => $c; $w['asked'] = array();
ok( 'sn_note_es_english' === $why( sn_note_es_texts( $eng ) ) && 1 === count( $w['asked'] ), 'an answer that is still in English is refused at once' );
foreach ( array( 1, 2 ) as $many ) {
	ok( 'sn_note_es_english' === $why( sn_note_es_texts( array_merge( array_slice( $eng, 0, $many ), array( $values[2] ) ) ) ), "the same for a short note, with $many long" );
}
// One long text of three left as it was sent.
$left = static fn( $c ) => preg_replace_callback( '~<p data-n="(\d+)">.*?</p>~s', static fn( $m ) => '2' === $m[1] ? $m[0] : $es( $m[0] ), $c );
$three = static function ( $answer ) use ( &$w, $eng ) { $w['asked'] = array(); $w['answer'] = $answer; return sn_note_es_texts( $eng ); };
$r = $three( static fn( $c, $n ) => 1 === $n ? $left( $c ) : $es( $c ) );
ok( is_array( $r ) && $r[0] === $r[1] && 2 === count( $w['asked'] ) && 0 === strpos( $w['asked'][1]['input']['content'], '<p data-n="2">' ), 'a long text that came back as it was sent is asked again, once and alone' );
$r = $three( $left );
ok( is_array( $r ) && trim( $long ) === $r[1] && 2 === count( $w['asked'] ), 'the same again: it may be names, so it goes on to the second reading' );
$r = $three( static fn( $c, $n ) => 1 === $n ? $left( $c ) : 'No.' );
ok( is_array( $r ) && trim( $long ) === $r[1], 'an answer without shape there changes nothing' );
$r = $three( static fn( $c, $n ) => 1 === $n ? $left( $c ) : new WP_Error( 'prompt_client_error', 'Too many requests' ) );
ok( 'prompt_client_error' === $why( $r ), 'and a provider error comes back as it is' );
$w['answer'] = $es; $w['asked'] = array();
$big = array_fill( 0, 90, array( 'text' => trim( $long ), 'kind' => 'rich' ) );
$r   = sn_note_es_texts( $big );
ok( is_array( $r ) && 90 === count( $r ) && 2 === count( $w['asked'] ) && max( array_map( static fn( $a ) => strlen( $a['input']['content'] ), $w['asked'] ) ) <= SN_NOTE_ES_CHUNK, 'a very long note goes in two requests, and no value is cut' );
$miss = static fn( $times ) => static fn( $c, $n ) => substr_count( $c, '<p data-n' ) > 1 ? preg_replace( '~<p data-n="\d+">.*?</p>~s', '', $es( $c ), $times ) : $es( $c );
$w['asked'] = array(); $w['answer'] = $miss( 4 );
ok( is_array( sn_note_es_texts( $big ) ) && 2 + SN_NOTE_ES_RETRIES === count( $w['asked'] ), 'eight texts of the whole note may be asked again' );
$w['asked'] = array(); $w['answer'] = $miss( 5 );
ok( 'sn_note_es_shape' === $why( sn_note_es_texts( $big ) ) && 2 + 5 === count( $w['asked'] ), 'more than that, counted over its requests: refused' );
$w['answer'] = $es;
$w['asked'] = array(); $w['ability'] = false;
ok( 'sn_note_es_off' === $why( sn_note_es_texts( $values ) ) && ! $w['asked'], 'the feature switched off: it says so' );
$w['ability'] = true; $w['budget'] = 10; $w['month'] = 10.0;
ok( 'snt_ai_over_budget' === $why( sn_note_es_texts( $values ) ) && ! $w['asked'], 'the month\'s budget is spent: nothing is asked' );
done();
