<?php
/**
 * sn_apply refuses agent writes that ADD active content: <script, <iframe,
 * <object, <embed, inline on*= handlers and javascript: URLs. Each write
 * path is exercised through its own validator, so the old code (which had
 * no such check on blocks or draft content) fails here.
 *
 * The detector stands on core (WP_HTML_Tag_Processor, wp_kses_allowed_html,
 * wp_kses_bad_protocol), loaded from the SNT_WP_HTML_API seam CI fetches. A
 * machine without it FAILS rather than skips: the suite would otherwise
 * assert nothing about the code that runs.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-active-content.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function snt_sn_validate_finding( $surface, $check, $severity, $message, $observed, $expected, array $evidence, $id ) {
	return array( 'surface' => $surface, 'check' => $check, 'severity' => $severity, 'message' => $message, 'observed' => $observed );
}
// Only reached if the active-content check let a payload through.
function parse_blocks( $s ) { return array( array( 'blockName' => 'core/paragraph', 'innerHTML' => $s, 'innerBlocks' => array() ) ); }
function serialize_blocks( $b ) { return $b[0]['innerHTML']; }
$GLOBALS['__inserted'] = 0;
function wp_insert_post( $a, $e = false ) { $GLOBALS['__inserted']++; return 501; }
function wp_slash( $v ) { return $v; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_current_user_id() { return 1; }
function get_edit_post_link( $id, $c = '' ) { return 'edit'; }
// The drift family's helpers, reached only if the refusal let a member through.
function snt_ai_drift_normalize_replacement( $r, $p = false ) { return (string) $r; }
function snt_ai_drift_replacement_error( $r, $p = false ) { return true; }
function snt_ai_drift_locate_in_raw( $c, $p, $x = '' ) { $i = strpos( $c, $p ); return false === $i ? -1 : $i; }
function snt_ai_drift_fingerprint( $c, $p, $i ) { return 'not-f'; }
// The single sentence_replace path's reads.
function current_user_can( $cap, $id = 0 ) { return true; }
function get_post( $id ) { return $GLOBALS['__post'] ?? null; }
function snt_corpus_content_hash( $c ) { return md5( (string) $c ); }

function add_action( $h, $c, $p = 10, $a = 1 ) { return true; }
function add_filter( $h, $c, $p = 10, $a = 1 ) { return true; }
require_once __DIR__ . '/lib/wp-core-kses.php'; // Core's HTML API and kses, off SNT_WP_HTML_API.
require_once __DIR__ . '/lib/wp-core-blocks.php'; // Block delimiters are read with core's WP_Block_Processor.
require __DIR__ . '/../inc/sn-apply/block-delimiters.php';
if ( ! SNT_KSES_IS_CORE ) {
	echo "FAIL: core's HTML API and kses.php are not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n";
	echo "\nResult: 0 passed, 1 failed.\n";
	exit( 1 );
}

require_once __DIR__ . '/../inc/sn-apply/active-content.php';
require_once __DIR__ . '/../inc/sn-apply/sentence-replace.php';
require __DIR__ . '/../inc/sn-apply/block-edit.php';
require __DIR__ . '/../inc/sn-apply/batch-edits.php';
require __DIR__ . '/../inc/sn-apply/create-draft.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function code_of( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : ''; }

echo "sn_apply active-content refusal\n\n";

// ── The detector, construct by construct.
$cases = array(
	'<p>x</p><script>alert(1)</script>'                => '<script',
	'<p>x</p><SCRIPT src=//e.example/a.js></SCRIPT>'    => '<script',
	'<iframe src="https://e.example"></iframe>'         => '<iframe',
	'<object data="x.swf"></object>'                    => '<object',
	'<embed src="x.swf">'                               => '<embed',
	'<img src=x onerror=alert(1)>'                      => 'onerror=',
	'<svg/onload=alert(1)>'                             => 'onload=',
	'<a title="x>y" onclick=alert(1)>z</a>'          => 'onclick=',
	'<a href="javascript:alert(1)">x</a>'               => 'javascript:',
	'<a href="&#106;avascript:alert(1)">x</a>'          => 'javascript:',
	'<a href="java&#9;script:alert(1)">x</a>'           => 'javascript:',
	'<!-- wp:button {"url":"javascript:alert(1)"} /-->' => 'javascript:',
	// Built on core: cases the old regexes read differently or not at all.
	'<form action="javascript:alert(1)"><button>x</button></form>'       => 'javascript:',
	'<form action="https://e.example/collect"><button>x</button></form>' => '<form',
	'<button formaction="javascript:alert(1)">x</button>'                => 'javascript:',
	'<p ONCLICK="alert(1)">x</p>'                                        => 'onclick=',
	'<a href=" javascript:alert(1)">x</a>'                               => 'javascript:',
	'<a href="&#106avascript:alert(1)">x</a>'                            => 'javascript:',
	'<a href="vbscript:msgbox(1)">x</a>'                                 => 'vbscript:',
	'<a href="data:text/html,x">x</a>'                                   => 'data:',
	'<svg><a xlink:href="javascript:alert(1)"><text>x</text></a></svg>'  => 'javascript:',
	'<img src=x"y onerror=alert(1)>'                                     => 'onerror=',
	'<style>body{background:url(//e.example/t)}</style>'                 => '<style',
	'<link rel="stylesheet" href="https://e.example/x.css">'             => '<link',
	'<meta http-equiv="refresh" content="0;url=https://e.example">'      => '<meta',
	'<base href="https://e.example/">'                                   => '<base',
	'<noscript><p title="</noscript><img src=x onerror=alert(1)>"></p></noscript>' => '<noscript',
	'<math><title><img src=x onerror=alert(1)></title></math>'           => 'a < or > inside <title',
	'<math><xmp><img src=x onerror=alert(1)></xmp></math>'               => '<xmp',
	'<p>Fine.</p><img src=x onerror=alert(1)'                            => 'an unclosed <img',
	// SVG and MathML: only the still drawing elements, no animation, no foreign markup, no CDATA.
	'<svg><![CDATA[><a title="]]><img src=x onerror=alert(1)>"></a></svg>'              => 'a broken tag <![CDATA[>',
	'<svg><a><animate attributeName="href" values="javascript:alert(1)"/></a></svg>'      => '<animate',
	'<svg><a><set attributeName="href" to="javascript:alert(1)"/></a></svg>'              => '<set',
	'<svg><foreignObject><p>x</p></foreignObject></svg>'                                  => '<foreignobject',
	'<svg><use href="#x"></use></svg>'                                                    => '<use',
	'<svg><title><a title="</title><b title=\'"><img src=x onerror=alert(1)>\'></b></svg>' => 'a < or > inside <title',
	'<math><textarea><a title="</textarea><b title=\'"><img src=x onerror=alert(1)>\'></b></math>' => 'a < or > inside <textarea',
	// Block attributes, decoded, at any depth, keys included.
	'<!-- wp:x {"a":"\u003cimg src=x onerror=alert(1)\u003e"} /-->'                       => 'onerror=',
	'<!-- wp:x {"a":{"b":[{"c":"\u006aavascript:alert(1)"}]}} /-->'                       => 'javascript:',
	'<!-- wp:x {"\u003cscript\u003e":1} /-->'                                             => 'an unclosed <script',
	'<!-- wp:x {"\u003cscript\u003e":{"a":1}} /-->'                                       => 'an unclosed <script',
	'<!-- wp:x {"a":"java\tscript:alert(1)"} /-->'                                        => 'javascript:',
	// What WordPress takes out or rewrites on the way to the page.
	'<im<!-- wp:spacer /-->g src=x onerror=alert(1)>'                                     => 'a block comment inside a tag or a comment',
	'<<!-- wp:spacer /-->img src=x onerror=alert(1)>'                                     => 'a bare < before a block or shortcode',
	'<[gallery]img src=x onerror=alert(1)>'                                               => 'a bare < before a block or shortcode',
	'<a title="<!--more-->" data-x="<img src=x onerror=alert(1)>">x</a>'                  => 'a < or > inside <a',
	'<a title="> :mrgreen: <img src=x onerror=alert(1)>">x</a>'                           => 'a < or > inside <a',
	'<p title="[caption]">x</p>'                                                          => 'a shortcode in or around a tag',
	"[gallery]<img src=x o\nnerror=alert(1)>[/gallery]"                                   => 'a shortcode in or around a tag',
	// Elements and attributes a post has no use for.
	'<button formaction="https://e.example/">x</button>'                                  => 'formaction=',
	'<div data-wp-bind--href="context.u">x</div>'                                         => 'data-wp-bind--href=',
	'<template shadowrootmode="open"><p>x</p></template>'                                 => '<template',
	'<my-element>x</my-element>'                                                          => '<my-element',
	"<!-- wp:html --><a title='<!-- /wp:html -->"                                         => 'an unclosed <a',
	'<a title="> :mrgreen: <img src=x onerror=alert(1) ">x</a>'                           => 'a < or > inside <a',
	'<b>x</b title="> :mrgreen: <img src=x onerror=alert(1) ">'                           => 'a < or > inside </b',
	'<a title="x>y">z</a>'                                                                => 'a < or > inside <a',
	'<b>x</b title="<x">'                                                                 => 'a < or > inside </b',
	'<p>Click "javascript:alert(1)" here.</p>'                                            => 'javascript:',
	// Names WordPress prints as a form, a widget or a player.
	'<!-- wp:loginout {"displayLoginAsForm":true} /-->'                                   => 'the core/loginout block',
	'<!-- wp:group --><div class="wp-block-group"><!-- wp:core/legacy-widget {"idBase":"x"} /--></div><!-- /wp:group -->' => 'the core/legacy-widget block',
	'<!-- wp:search {"label":"Search"} /-->'                                              => 'the core/search block',
	'<!-- wp:allterrain-forms/form {"formId":1} /-->'                                     => 'the allterrain-forms/form block',
	'<!-- wp:comments --><div class="wp-block-comments"></div><!-- /wp:comments -->'       => 'the core/comments block',
	'<!-- wp:post-comments /-->'                                                          => 'the core/post-comments block',
	'<!-- wp:post-comments-form /-->'                                                     => 'the core/post-comments-form block',
	'<!-- wp:paragraph --><p>[allterrain_form id="1"]</p><!-- /wp:paragraph -->'          => 'a form shortcode',
	'No tag at all: [allterrain_form id="1"]'                                             => 'a form shortcode',
	'<!-- wp:x {"content":"[allterrain_form id=\u00221\u0022]"} /-->'                     => 'a form shortcode',
	'<p>[embed src="https://e.example/p/"]</p>'                                           => 'a media shortcode',
	'<p>[video src="https://e.example/v"]</p>'                                            => 'a media shortcode',
	'<p>[audio src="https://e.example/a"]</p>'                                            => 'a media shortcode',
	'<p>[playlist ids="1,2"]</p>'                                                         => 'a media shortcode',
	// A block comment leaves the page, and the text on its two sides becomes one shortcode.
	'<p>[allterrain_<!-- wp:more -->form id="1"]</p>'                                     => 'a shortcode split by a block',
	'<p>[<!-- wp:spacer /-->allterrain_form id="1"]</p>'                                  => 'a shortcode split by a block',
	'[vid<!-- wp:signal-noise/scheduled {"until":"2001-01-01T00:00"} --><p>x</p><!-- /wp:signal-noise/scheduled -->eo src="a"]' => 'a shortcode split by a block',
	'<!-- wp:cover {"backgroundType":"embed-video","url":"https://e.example/v"} --><div class="wp-block-cover"></div><!-- /wp:cover -->' => 'an embed',
	// Styles: a block's own CSS, and a value that moves its element over the page.
	'<!-- wp:paragraph {"style":{"css":"\u0026, body{color:red}"}} --><p>x</p><!-- /wp:paragraph -->' => 'custom CSS in a block',
	'<!-- wp:paragraph {"style":{"@mobile":{"\u0063ss":"color:red"}}} --><p>x</p><!-- /wp:paragraph -->' => 'custom CSS in a block',
	'<a href="/x" style="position:fixed;inset:0">x</a>'                                   => 'a positioned style',
	'<a href="/x" style="color:red;POSITION/* */ : fixed">x</a>'                          => 'a positioned style',
	'<a href="/x" style="p\6fsition:fixed">x</a>'                                         => 'a positioned style',
	'<a href="/x" style="position : fixed">x</a>'                                        => 'a positioned style',
	'<!-- wp:group {"style":{"position":{"type":"sticky","top":"0px"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'a positioned style',
	// A value core prints as CSS that ends its own declaration, whatever the attribute.
	'<!-- wp:group {"layout":{"type":"grid","minimumColumnWidth":"1px}body{color:red"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'custom CSS in a block',
	'<!-- wp:group {"style":{"color":{"background":"red;posi\u003cb\u003etion:fixed"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'custom CSS in a block',
	'<!-- wp:navigation {"customBackgroundColor":"red;inset:0"} /-->'                    => 'custom CSS in a block',
	'<!-- wp:x {"layout":{"contentSize":"1px}"}} /-->'                                   => 'custom CSS in a block',
	'<!-- wp:x {"layout":{"contentSize":"1px{"}} /-->'                                   => 'custom CSS in a block',
	'<!-- wp:x {"customGradient":"red;inset:0"} /-->'                                    => 'custom CSS in a block',
	'<!-- wp:breadcrumbs {"separator":"/;inset:0"} /-->'                                 => 'custom CSS in a block',
	'<!-- wp:social-links {"iconColorValue":"red;inset:0"} --><ul class="wp-block-social-links"></ul><!-- /wp:social-links -->' => 'custom CSS in a block',
	'<p style="background:url( \'java
script:alert(1)\' )">x</p>'                         => 'javascript:',
	'<!-- wp:group {"style":{"spacing":{"padding":{"top":"0;position:fixed"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'a positioned style',
);
foreach ( $cases as $frag => $want ) {
	ok( in_array( $want, snt_sn_apply_active_constructs( $frag ), true ), "detects $want in: $frag" );
}
foreach ( array(
	'<!-- wp:paragraph --><p>Plain prose about JavaScript: the good parts, and one = two.</p><!-- /wp:paragraph -->',
	'<!-- wp:paragraph --><p>The <a href="https://example.com/online">online</a> archive, <em>once</em> more.</p><!-- /wp:paragraph -->',
	'A sentence that says "one" and someone=fine.',
	'I <3 this, 5 < 6, and a [caption] in prose.',
	'<!-- wp:html --><svg viewBox="0 0 10 10" role="img" aria-labelledby="t d" style="max-width: 100%; height: auto;"><title id="t">A chart &gt; a table</title><desc id="d">Two bars.</desc><rect width="4" height="9" fill="var(--wp--preset--color--blood, #dc2626)"/><text x="1" y="9">A</text></svg><!-- /wp:html -->',
	'<!-- wp:image {"id":12,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="An alt, with &quot;quotes&quot;" class="wp-image-12"/><figcaption class="wp-element-caption">A caption with <a href="/notes/?a=b:c#x">a relative link</a>.</figcaption></figure><!-- /wp:image -->',
	'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li><a href="mailto:a@example.com">mail</a> and <a href="#top">top</a></li><!-- /wp:list-item --></ul><!-- /wp:list -->',
	'<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>Said <code>onclick=</code> in prose, and <strong>once</strong>.</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->',
	'<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>a</td><td><em>b</em></td></tr></tbody></table></figure><!-- /wp:table -->',
	'<picture><source srcset="/a.avif" type="image/avif"><img src="/a.jpg" alt="A"></picture>',
	'<video controls><source src="/a.webm" type="video/webm"><source src="/a.mp4" type="video/mp4"></video>',
	'<p>Said by <bdi>Name</bdi>. The position: a word in prose. See https://example.com/a in a sentence.</p>',
	'<!-- wp:cover {"url":"/a.jpg","focalPoint":{"x":0.5,"y":0.2},"style":{"background":{"backgroundPosition":"50% 0"}}} --><img src="/a.jpg" alt="" style="object-position:50% 20%"/><div style="background-position: 50% 0"></div><!-- /wp:cover -->',
	'<!-- wp:signal-noise/sidenote {"content":"On position: where it stands, and css: what it means."} /-->',
	'<!-- wp:signal-noise/sidenote {"content":"One; two {three}; &lt;four&gt;."} /-->',
	'<!-- wp:paragraph --><p>[<em>sic</em>], [videos], [audio-visual] and a[0] stay prose.</p><!-- /wp:paragraph -->',
	'<!-- wp:group {"backgroundColor":"accent-1","style":{"css":" ","spacing":{"padding":{"top":"var:preset|spacing|40"}},"color":{"gradient":"linear-gradient(90deg,rgb(1,2,3) 0%,#fff 100%)"}},"layout":{"type":"grid","minimumColumnWidth":"min(18rem, 100%)"}} --><div class="wp-block-group"></div><!-- /wp:group -->',
	"<!-- wp:paragraph --><p>One.</p><!-- /wp:paragraph -->\n\n<!-- wp:more -->\n<!--more-->\n<!-- /wp:more -->\n\n<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->",
) as $clean ) {
	ok( array() === snt_sn_apply_active_constructs( $clean ), "clean prose and markup pass: $clean" );
}
foreach ( glob( __DIR__ . '/../inc/seed-content/*.html' ) as $page ) {
	ok( array() === snt_sn_apply_active_constructs( file_get_contents( $page ) ), 'a page this site ships passes whole: ' . basename( $page ) );
}
$both = snt_sn_apply_active_content_error( '<script>x</script><img src=x onerror=y>', 'payload.blocks' );
ok( 'snt_sn_apply_active_content' === code_of( $both ) && 422 === $both->data['status'], 'the refusal is the named 422 snt_sn_apply_active_content' );
ok( array( '<script', 'onerror=' ) === $both->data['constructs'] && false !== strpos( $both->get_error_message(), '<script, onerror=' ), '...and it lists every offending construct, in data and in words' );
ok( str_contains( $both->get_error_message(), '&#91;' ) && str_contains( $both->get_error_message(), '&#47;&#47;' ), '...and how to show a shortcode or an address as text' );
ok( array() === snt_sn_apply_active_in_body( '<!-- wp:code --><pre class="wp-block-code"><code>&#91;video src="/a.mp4"]</code></pre><!-- /wp:code --><p>https:&#47;&#47;example.com/a</p>' ), '...in a spelling that passes' );

// ── block_insert / block_replace.
$evil_block = '<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->';
foreach ( array( 'block_insert', 'block_replace' ) as $t ) {
	$r = snt_sn_apply_block_edit_payload_error( $t, array( 'blocks' => $evil_block, 'block_path' => '0/0' ) );
	ok( 'snt_sn_apply_active_content' === code_of( $r ), "$t refuses added blocks carrying <script by name" );
}
$r = snt_sn_apply_block_edit_payload_error( 'block_insert', array( 'blocks' => '<!-- wp:image --><img src="a.jpg" onerror="x()"/><!-- /wp:image -->', 'position' => 'end' ) );
ok( 'snt_sn_apply_active_content' === code_of( $r ) && in_array( 'onerror=', $r->data['constructs'], true ), 'block_insert at end refuses an inline handler' );
$r = snt_sn_apply_block_edit_payload_error( 'block_insert', array( 'blocks' => '<!-- wp:paragraph --><p>Fine.</p><!-- /wp:paragraph -->', 'position' => 'end' ) );
ok( 'snt_sn_apply_active_content' !== code_of( $r ), 'control: clean blocks are not refused for active content' );

// ── sentence_replace (the single path and the batch path share this validator).
$phrase = 'This is a phrase of twenty or more chars.';
ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_sentence_pair_error( $phrase, 'See <script>alert(1)</script> now.' ) ), 'sentence_replace refuses <script by name, not only as generic HTML' );
ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_sentence_pair_error( $phrase, 'Click "javascript:alert(1)" here.' ) ), 'sentence_replace refuses a quoted javascript: URL' );
ok( 'snt_sn_apply_invalid_replacement' === code_of( snt_sn_apply_sentence_pair_error( $phrase, 'A <b>bold</b> claim.' ) ), 'control: harmless HTML keeps its existing plain-prose refusal' );
ok( true === snt_sn_apply_sentence_pair_error( $phrase, 'JavaScript: the good parts, read once more.' ), 'control: prose naming JavaScript passes' );

// ── payload.edits batch members.
$content = 'Alpha beta gamma delta epsilon zeta eta theta iota kappa.';
$r = snt_sn_apply_plan_batch_edits( $content, 'sentence_replace', array( array( 'phrase' => 'Alpha beta gamma delta epsilon', 'replacement' => '<iframe src=x></iframe>' ) ) );
ok( 'snt_sn_apply_active_content' === code_of( $r ) && false !== strpos( $r->get_error_message(), 'edit 1' ), 'a sentence_replace batch member is refused by name, naming the edit' );
$r = snt_sn_apply_plan_batch_edits( $content, 'drift_replace', array( array( 'phrase' => 'beta', 'replacement' => '<embed src=x>', 'fingerprint' => 'f' ) ) );
ok( 'snt_sn_apply_active_content' === code_of( $r ), 'a drift_replace batch member is refused by name' );

// ── A plain-prose splice inside an attribute value cannot break out of it.
// No `<` in the replacement, so the fragment check passes it; the splice check
// reads the post before and after and refuses what the splice added.
$alt_post = '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.jpg" alt="A long alt text phrase that is twenty plus chars" title="Another long title phrase of twenty plus chars"/></figure><!-- /wp:image -->';
$GLOBALS['__post'] = (object) array( 'post_content' => $alt_post );
$GLOBALS['__written'] = null;
$capture = static function ( $id, $c ) { $GLOBALS['__written'] = $c; return $id; };
foreach ( array(
	array( 'A long alt text phrase that is twenty plus chars', '" onmouseover="alert(1)', 'onmouseover=' ),
	array( 'Another long title phrase of twenty plus chars', 'x" autofocus onfocus="a', 'onfocus=' ),
) as $breakout ) {
	list( $in, $with, $want ) = $breakout;
	$r = snt_sn_apply_sentence_replace_impl( 1, $in, $with, md5( $alt_post ), '', $capture );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && in_array( $want, $r->data['constructs'], true ) && null === $GLOBALS['__written'], "sentence_replace refuses a breakout spliced into an attribute ($with), writing nothing" );
	$r = snt_sn_apply_plan_batch_edits( $alt_post, 'sentence_replace', array( array( 'phrase' => $in, 'replacement' => $with ) ) );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && in_array( $want, $r->data['constructs'], true ), "a payload.edits sentence_replace member refuses the same breakout ($with)" );
	$r = snt_sn_apply_plan_batch_edits( $alt_post, 'drift_replace', array( array( 'phrase' => $in, 'replacement' => $with, 'fingerprint' => 'not-f' ) ) );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && in_array( $want, $r->data['constructs'], true ), "a drift_replace batch member refuses the same breakout ($with)" );
}
// Control: a handler the post ALREADY carries is not the agent's doing, so an
// unrelated sentence edit elsewhere in the same post still goes through.
$old_handler = '<!-- wp:html --><button onclick="toggle()">Menu</button><!-- /wp:html --><!-- wp:paragraph --><p>This sentence is long enough to be replaced safely.</p><!-- /wp:paragraph -->';
$GLOBALS['__post'] = (object) array( 'post_content' => $old_handler );
$r = snt_sn_apply_sentence_replace_impl( 1, 'This sentence is long enough to be replaced safely.', 'This sentence was replaced, and nothing else moved.', md5( $old_handler ), '', $capture );
ok( is_array( $r ) && false !== strpos( (string) $GLOBALS['__written'], 'nothing else moved' ), 'control: an onclick already in the post does not block an unrelated sentence edit' );
$r = snt_sn_apply_plan_batch_edits( $old_handler, 'sentence_replace', array( array( 'phrase' => 'This sentence is long enough to be replaced safely.', 'replacement' => 'Changed " onclick="x()' ) ) );
ok( 'snt_sn_apply_active_content' !== code_of( $r ), 'control: a quote in prose (outside any tag) adds no construct, even beside an existing onclick' );

// The compare reads what a construct says, not only how many there are.
$active_post = '<!-- wp:html --><script>var greeting = "hello there, my good friend";</script><button onclick="track(\'a long enough event name\')">b</button><iframe src="https://player.example/embed/a-long-enough-id"></iframe><!-- /wp:html -->';
foreach ( array( '<script' => array( 'hello there, my good friend', 'x";alert(1);//' ), 'onclick=' => array( 'a long enough event name', "');alert(1);('" ), '<iframe' => array( 'player.example/embed/a-long-enough-id', 'other.example/embed/a-different-id' ) ) as $want => $swap ) {
	$r = snt_sn_apply_splice_active_error( $active_post, str_replace( $swap[0], $swap[1], $active_post ), 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && array( $want ) === $r->data['constructs'], "an edit inside an existing $want is refused by name" );
}
ok( true === snt_sn_apply_splice_active_error( $active_post . '<p>Before.</p>', '<p>After, and moved.</p>' . $active_post, 'f' ), 'control: the same constructs, word for word, survive an edit and a move around them' );
ok( true === snt_sn_apply_splice_active_error( $active_post, '<p>x</p>', 'f' ), 'control: an edit may remove them' );
$twice = snt_sn_apply_splice_active_error( $active_post, $active_post . '<iframe src="https://player.example/embed/a-long-enough-id"></iframe>', 'f' );
ok( 'snt_sn_apply_active_content' === code_of( $twice ) && array( '<iframe' ) === $twice->data['constructs'], 'a second copy of one the post holds is one more, and is refused' );
foreach ( array( array( '<a href="javascript:a()">x</a>', '<a href="javascript:b()">x</a>' ), array( '<p>x</p><img src=x title="one', '<p>x</p><img src=x onerror=f() title="one' ), array( '<p>x</p><?x> one', '<p>x</p><?x> two' ) ) as $pair ) {
	ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_splice_active_error( $pair[0], $pair[1], 'f' ) ), 'a changed script URL, unclosed tag or broken tag is refused: ' . $pair[1] );
}
$broken = str_repeat( '<?x>', 4000 );
ok( strlen( implode( array_column( snt_sn_apply_active_found( $broken ), 1 ) ) ) <= strlen( $broken ), 'however many tags are broken, their text is kept once' );

// A web address alone on its line, or in its paragraph, is what core turns into an embed.
$address = 'https://e.example/p/';
$loud    = strtoupper( $address );
$more    = array( '<!-- wp:more -->', "\n<!--more-->\n<!-- /wp:more -->" );
foreach ( array(
	"<p>$address</p>", "<p class=\"x\"> $address\n</p>", "<P>$loud</P>", "<div>\n$loud\n</div>", "<div>\n \t$address \t\n</div>",
	"<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\n$address\n</div></figure>",
	// Core takes these comments out, or ends a page at them, before it looks for an address.
	"<div>\n$address$more[0]$more[1]</div>", "<p>$address$more[0]</p>$more[1]", "<p>https://e.exam$more[0]ple/p/</p>$more[1]",
	"<div>\n$address<!-- wp:more {\"customText\":\"x\"} -->\n<!--more x-->\n<!-- /wp:more --></div>", "<div>\n$address<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage --></div>",
	"<div>\n$address<!--nextpage-->two</div>", "<div><!--nextpage-->$address\ntwo</div>", "<div>\n$address<!--more--></div>",
) as $embed ) {
	$r = snt_sn_apply_splice_active_error( '<p>One.</p>', '<p>One.</p>' . $embed, 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && array( 'an embed' ) === $r->data['constructs'], "an address on its own is refused as an embed: $embed" );
	ok( true === snt_sn_apply_splice_active_error( '<p>One.</p>' . $embed, '<p>Two.</p>' . $embed, 'f' ), 'control: one the post already holds never blocks another edit' );
}
ok( true === snt_sn_apply_splice_active_error( '<p>One.</p>', "<p>See $address for more.</p><p><a href=\"$address\">$address</a></p>", 'f' ), 'control: an address in a sentence or a link is prose' );
ok( true === snt_sn_apply_splice_active_error( '<p>One.</p>', "<p>See $address</p>\n\n$more[0]$more[1]\n\n<p>and more.</p>", 'f' ), 'control: a sentence that ends in an address, before a More block' );
ok( true === snt_sn_apply_sentence_pair_error( 'https://example.com/the-old-address', 'https://example.com/the-new-address' ), 'control: an address in a sentence may be replaced with another' );
ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_create_draft_active_error( array( 'title' => 'T', 'content' => $address ) ) ), 'a new draft is read as a body: an address on its own is refused' );

// ── The dispatcher's gate: one finding for any type that proposes a new body.
$GLOBALS['__post'] = (object) array( 'post_content' => '<p>x</p>' );
$g = array( 'checks' => array( 'body' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>x</p><p onclick="y()">z</p>' );
ok( array( 'body', 'active_content' ) === $g['checks'] && 'error' === $g['findings'][0]['severity'] && 'onclick=' === $g['findings'][0]['observed'], 'a proposed body that adds a handler fails gate 2 by name' );
$g = array( 'checks' => array( 'body' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>changed</p>' );
snt_sn_apply_active_content_gate( $g, array(), null );
ok( array( 'body' ) === $g['checks'] && array() === $g['findings'], 'control: a clean body, and a type with no body, add nothing' );
// An excerpt has the same check: a list on a page prints it before shortcodes run.
$GLOBALS['__post'] = (object) array( 'post_content' => '<p>x</p>', 'post_excerpt' => 'Old, with [audio src="/a.mp3"].' );
$g = array( 'checks' => array( 'excerpt' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, 'New, with [allterrain_form id="1"].' );
ok( array( 'excerpt', 'active_content' ) === $g['checks'] && 'a form shortcode' === $g['findings'][0]['observed'] && str_contains( $g['findings'][0]['message'], 'payload.excerpt' ), 'an excerpt that adds a form fails gate 2 by name' );
$g = array( 'checks' => array( 'excerpt' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, 'New, with [audio src="/a.mp3"].' );
ok( array( 'excerpt' ) === $g['checks'] && array() === $g['findings'], 'control: what the excerpt already holds never blocks a new one' );
$g = array( 'checks' => array(), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p onclick="y()">z</p>', 'A plain excerpt.' );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>z</p>', '[playlist ids="1"]' );
ok( array( 'onclick=', 'a media shortcode' ) === array_column( $g['findings'], 'observed' ), 'a change that names both has both read' );

// ── create_draft: gate 2 finding, and the write refuses alone.
foreach ( array( 'title', 'excerpt' ) as $field ) {
	$draft = array( 'title' => 'T', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->', $field => 'A <img src=x onerror=alert(1)>' );
	$g     = array_column( snt_sn_apply_gate2_create_draft( $draft )['findings'], 'message', 'check' );
	ok( false !== strpos( $g['active_content'] ?? '', "payload.$field holds something an agent write may not add" ), "create_draft gate 2 names the $field" );
	ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_write_create_draft( $draft ) ) && 0 === $GLOBALS['__inserted'], "the write refuses the $field on its own and inserts nothing" );
}
$g = snt_sn_apply_gate2_create_draft( array( 'title' => 'T', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph --><script>1</script>' ) );
$hit = array_values( array_filter( $g['findings'], static function ( $f ) { return 'active_content' === $f['check']; } ) );
ok( 1 === count( $hit ) && 'error' === $hit[0]['severity'] && '<script' === $hit[0]['observed'], 'create_draft gate 2 records an error finding naming <script' );
$w = snt_sn_apply_write_create_draft( array( 'title' => 'T', 'content' => '<p onclick="x()">x</p>' ) );
ok( 'snt_sn_apply_active_content' === code_of( $w ) && 0 === $GLOBALS['__inserted'], 'the create_draft write refuses on its own and inserts nothing' );
$w = snt_sn_apply_write_create_draft( array( 'title' => 'T', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ) );
ok( 1 === $GLOBALS['__inserted'], 'control: clean draft content is written' );

// A site that lets its posts hold these three still takes none from an agent.
$GLOBALS['allowedposttags'] += array( 'script' => array( 'src' => true ), 'iframe' => array( 'src' => true ), 'embed' => array( 'src' => true ) );
foreach ( array( 'script', 'iframe', 'embed' ) as $name ) {
	ok( isset( wp_kses_allowed_html( 'post' )[ $name ] ) && in_array( "<$name", snt_sn_apply_active_constructs( "<$name src=\"/a\"></$name>" ), true ), "refuses <$name even where posts may hold it" );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
