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
	return array( 'surface' => $surface, 'check' => $check, 'severity' => $severity, 'message' => $message, 'observed' => $observed, 'finding_id' => $id );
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

require_once __DIR__ . '/../inc/surface-fields.php';
require_once __DIR__ . '/../inc/sn-apply/active-content.php';
require_once __DIR__ . '/../inc/sn-apply/sentence-replace.php';
require __DIR__ . '/../inc/sn-apply/block-edit.php';
require __DIR__ . '/../inc/sn-apply/batch-edits.php';
require __DIR__ . '/../inc/sn-apply/plan-changes.php'; // names the edit a refusal is about, and holds the write that keeps a post's schedule.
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
	'<track src="/a.vtt" default>'                      => '<track',
	'<img src=x onerror=alert(1)>'                      => 'onerror=',
	'<svg/onload=alert(1)>'                             => 'onload=',
	'<a title="x>y" onclick=alert(1)>z</a>'          => 'a < or > inside <a',
	'<a href="javascript:alert(1)">x</a>'               => 'javascript:',
	'<a href="&#106;avascript:alert(1)">x</a>'          => 'javascript:',
	'<a href="JavaScript:alert(1)">x</a>'               => 'javascript:',
	'<a href="java&#9;script:alert(1)">x</a>'           => 'javascript:',
	'<!-- wp:button {"url":"javascript:alert(1)"} /-->' => '"url" in the core/button block',
	// Built on core: cases the old regexes read differently or not at all.
	'<form action="javascript:alert(1)"><button>x</button></form>'       => '<form',
	'<form action="https://e.example/collect"><button>x</button></form>' => '<form',
	'<button formaction="javascript:alert(1)">x</button>'                => 'javascript:',
	'<p ONCLICK="alert(1)">x</p>'                                        => 'onclick=',
	'<a href=" javascript:alert(1)">x</a>'                               => 'javascript:',
	'<a href="&#106avascript:alert(1)">x</a>'                            => 'javascript:',
	'<a href="vbscript:msgbox(1)">x</a>'                                 => 'vbscript:',
	'<a href="data:text/html,x">x</a>'                                   => 'data:',
	'<svg><a xlink:href="javascript:alert(1)"><text>x</text></a></svg>'  => 'xlink:href=',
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
	// The text a note's own block prints, decoded.
	'<!-- wp:signal-noise/sidenote {"content":"\u003cimg src=x onerror=alert(1)\u003e"} /-->' => 'onerror=',
	'<!-- wp:signal-noise/term {"term":"T","definition":"\u006aavascript:alert(1)"} /-->' => 'javascript:',
	'<!-- wp:signal-noise/sidenote {"content":"java\tscript:alert(1)"} /-->'              => 'javascript:',
	'<!-- wp:signal-noise/pull-quote {"body":"B","attribution":"\u003cscript\u003e"} /-->' => 'an unclosed <script',
	// What WordPress takes out or rewrites on the way to the page.
	'<im<!-- wp:spacer /-->g src=x onerror=alert(1)>'                                     => 'a block comment inside a tag or a comment',
	'<<!-- wp:spacer /-->img src=x onerror=alert(1)>'                                     => 'a bare < before a block or shortcode',
	// With the block's comment gone, a list that takes the tags out reads one here.
	"<p>[v<\u{200b}!-- <!-- wp:html -->a -->ideo src=/a.mp4]</p>"                             => 'the [video] shortcode',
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
	'x</textarea title="> :mrgreen: <img src=x onerror=alert(1) ">'                       => 'a < or > inside </textarea',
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
	'<!-- wp:paragraph --><p>[allterrain_form id="1"]</p><!-- /wp:paragraph -->'          => 'the [allterrain_form] shortcode',
	'No tag at all: [allterrain_form id="1"]'                                             => 'the [allterrain_form] shortcode',
	'<!-- wp:signal-noise/sidenote {"content":"[allterrain_form id=\u00221\u0022]"} /-->' => 'the [allterrain_form] shortcode',
	'<p>[embed src="https://e.example/p/"]</p>'                                           => 'the [embed] shortcode',
	'<p>[video src="https://e.example/v"]</p>'                                            => 'the [video] shortcode',
	'<p>[audio src="https://e.example/a"]</p>'                                            => 'the [audio] shortcode',
	'<p>[playlist ids="1,2"]</p>'                                                         => 'the [playlist] shortcode',
	// Any other code a plugin registers, and one of this site's own that says more than words. Core turns \133 into [.
	'<p>[gallery ids="1"]</p>'                                                            => 'the [gallery] shortcode',
	'<p>[caption width="100" caption="\\133video src=https://e.example/v\\135"]</p>'      => 'the [caption] shortcode',
	'<p>[sn_email user="\\x5bvideo src=https://e.example/v\\x5d"]</p>'                    => 'the [sn_email] shortcode',
	'<p>[sn_updated_date format="\\v"]</p>'                                               => 'the [sn_updated_date] shortcode',
	'<p>[sn_email user="[video src=/a.mp4"]</p>'                                          => 'the [sn_email] shortcode',
	'<video controls src="/a.mp4"></video>'                                               => '<video',
	'<audio src="/a.mp3"></audio>'                                                        => '<audio',
	// A list may print text without its tags, a sidenote drops the ones it does not know, and both take a comment out whole.
	'<p>[vi<!-- a <b> -->deo src=/a.mp4]</p>'                                             => 'the [video] shortcode',
	'<p>[vi</b><!-- a <b> -->deo src=/a.mp4]</p>'                                         => 'the [video] shortcode',
	'<p>[vi< >deo src=/a.mp4]</p>'                                                        => 'the [video] shortcode',
	'<p>[vi< ><b></b>deo src=/a.mp4]</p>'                                                 => 'the [video] shortcode',
	// Core's filter drops a line break inside a style, and the two halves join.
	"<p style=\"posi\ntion:fixed\">x</p>"                                                 => 'a positioned style',
	'<!-- wp:signal-noise/pull-quote {"body":"\\u003cp style=\\u0022posi\\ntion:fixed\\u0022\\u003ex\\u003c/p\\u003e"} /-->' => 'a positioned style',
	'<p>[vi<b></b>deo src=/a.mp4]</p>'                                                    => 'the [video] shortcode',
	'[<em>all</em>terrain_form id="1"]'                                                   => 'the [allterrain_form] shortcode',
	'<!-- wp:signal-noise/sidenote {"content":"[vi\\u003c\\u003edeo src=/a.mp4]"} /-->'   => 'the [video] shortcode',
	'<!-- wp:signal-noise/sidenote {"content":"[vi\\u003c1\\u003edeo src=/a.mp4]"} /-->'  => 'the [video] shortcode',
	// A block comment leaves the page, and the text on its two sides becomes one shortcode.
	'<p>[allterrain_<!-- wp:more -->form id="1"]</p>'                                     => 'a shortcode split by a block',
	'<p>[<!-- wp:spacer /-->allterrain_form id="1"]</p>'                                  => 'a shortcode split by a block',
	'[vid<!-- wp:signal-noise/scheduled {"until":"2001-01-01T00:00"} --><p>x</p><!-- /wp:signal-noise/scheduled -->eo src="a"]' => 'a shortcode split by a block',
	'<!-- wp:cover {"backgroundType":"embed-video","url":"https://e.example/v"} --><div class="wp-block-cover"></div><!-- /wp:cover -->' => 'the core/cover block',
	// Styles: a value that moves its element over the page.
	'<a href="/x" style="position:fixed;inset:0">x</a>'                                   => 'a positioned style',
	'<a href="/x" style="color:red;POSITION/* */ : fixed">x</a>'                          => 'a positioned style',
	'<a href="/x" style="p\6fsition:fixed">x</a>'                                         => 'a positioned style',
	'<a href="/x" style="position : fixed">x</a>'                                        => 'a positioned style',
	// A block outside the list: what it prints is in its attributes, in another post or in a setting.
	'<!-- wp:post-date {"format":"\\\\[\\\\v\\\\i\\\\d\\\\e\\\\o src=https://e.example/a.mp4]"} /-->' => 'the core/post-date block',
	'<!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"core/post-data"}}}} /-->' => 'the core/post-date block',
	'<!-- wp:gallery {"dynamicContent":{"source":"core/attached-media"},"aspectRatio":"1"} /-->' => 'the core/gallery block',
	'<!-- wp:post-featured-image {"height":"100vh"} /-->'                                 => 'the core/post-featured-image block',
	'<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:home-link {"label":"Home"} /--><!-- /wp:navigation -->' => 'the core/navigation block',
	'<!-- wp:read-more {"content":"Read the rest"} /-->'                                  => 'the core/read-more block',
	'<!-- wp:term-description /-->'                                                       => 'the core/term-description block',
	'<!-- wp:latest-posts {"displayPostContent":true} /-->'                               => 'the core/latest-posts block',
	'<!-- wp:block {"ref":12} /-->'                                                       => 'the core/block block',
	'<!-- wp:embed {"url":"https://e.example/p/"} --><figure class="wp-block-embed"></figure><!-- /wp:embed -->' => 'the core/embed block',
	'<!-- wp:breadcrumbs {"separator":"/"} /-->'                                          => 'the core/breadcrumbs block',
	'<!-- wp:x /-->'                                                                      => 'the core/x block',
	'<!-- wp:signal-noise/scheduled {"until":"2001-01-01T00:00"} --><p>x</p><!-- /wp:signal-noise/scheduled -->' => 'the signal-noise/scheduled block',
	// An attribute outside the list, at any depth, on a block of the list.
	'<!-- wp:paragraph {"style":{"css":"\u0026, body{color:red}"}} --><p>x</p><!-- /wp:paragraph -->' => '"css" in the core/paragraph block',
	'<!-- wp:paragraph {"style":{"@mobile":{"\u0063ss":"color:red"}}} --><p>x</p><!-- /wp:paragraph -->' => '"@mobile" in the core/paragraph block',
	'<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"k"}}}}} --><p>x</p><!-- /wp:paragraph -->' => '"bindings" in the core/paragraph block',
	'<!-- wp:paragraph {"\u003cscript\u003e":{"a":1}} --><p>x</p><!-- /wp:paragraph --> ' => '"<script>" in the core/paragraph block',
	'<!-- wp:group {"style":{"position":{"type":"sticky","top":"0px"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => '"position" in the core/group block',
	'<!-- wp:group {"style":{"background":{"backgroundImage":{"url":"/a.jpg"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => '"backgroundImage" in the core/group block',
	'<!-- wp:group {"settings":{"color":{"palette":[{"slug":"a","color":"red"}]}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => '"settings" in the core/group block',
	'<!-- wp:image {"lightbox":{"enabled":true}} --><figure class="wp-block-image"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->' => '"lightbox" in the core/image block',
	// A value that is more than words, numbers and lengths.
	'<!-- wp:group {"layout":{"type":"grid","minimumColumnWidth":"1px}body{color:red"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "minimumColumnWidth" in the core/group block',
	'<!-- wp:group {"layout":{"contentSize":"1px}"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "contentSize" in the core/group block',
	'<!-- wp:group {"layout":{"contentSize":"1px\u003cb\u003e"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "contentSize" in the core/group block',
	'<!-- wp:group {"layout":{"contentSize":"1px/*"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "contentSize" in the core/group block',
	'<!-- wp:group {"layout":{"contentSize":"1px\u005c"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "contentSize" in the core/group block',
	'<!-- wp:group {"layout":{"contentSize":"1px\n"}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "contentSize" in the core/group block',
	'<!-- wp:group {"style":{"color":{"background":"red;posi\u003cb\u003etion:fixed"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "background" in the core/group block',
	'<!-- wp:group {"style":{"color":{"background":"URL (/t)"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "background" in the core/group block',
	'<!-- wp:group {"style":{"color":{"background":"image(//e.example/t)"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "background" in the core/group block',
	'<!-- wp:group {"style":{"spacing":{"padding":{"top":"0;position:fixed"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->' => 'the value of "top" in the core/group block',
	'<!-- wp:paragraph {"className":"[video src=/a.mp4]"} --><p>x</p><!-- /wp:paragraph -->' => 'the value of "className" in the core/paragraph block',
	// A character no post holds: WordPress drops it on the way to the page, and what stood on its two sides joins.
	'<!-- wp:signal-noise/sidenote {"content":"[vi\u0001deo src=/a.mp4]"} /-->'           => 'a control character',
	"<p>[vi\x01deo src=/a.mp4]</p>"                                                       => 'a control character',
	"No tag at all: [vi\x1Fdeo src=/a.mp4]"                                               => 'a control character',
	"<p>[vi\x0Bdeo src=/a.mp4]</p>"                                                       => 'a control character',
	"<p>[vi\x0Cdeo src=/a.mp4]</p>"                                                       => 'a control character',
	// The marks that end a page or a teaser, and any comment that starts like one.
	'<p>One.</p><!--more-->'                                                              => 'a More or page break mark',
	'<p>One.</p><!--nextpage-->'                                                          => 'a More or page break mark',
	'<!-- wp:more--><p>https://e.example/p/</p>'                                          => 'a More or page break mark',
	'<!--more--!><p>https://e.example/p/</p>-->'                                          => 'a More or page break mark',
	'x<!-- /wp:nextpage--></p><p>https://e.example/p/'                                    => 'a More or page break mark',
	'<!-- wp:more --><!--more--><!-- /wp:more -->'                                        => 'the core/more block',
	'<p style="background:url( \'java
script:alert(1)\' )">x</p>'                         => 'javascript:',
	// An id is words in lower case joined by hyphens, and none of those the page keeps for itself. A script reads the first element that has one.
	'<!-- wp:preformatted --><pre class="wp-block-preformatted" id="sn-beacon-data">{"a":1}</pre><!-- /wp:preformatted -->' => 'id="sn-beacon-data"',
	'<!-- wp:html --><code ID="wp-script-module-data-@wordpress/interactivity">{}</code><!-- /wp:html -->' => 'id="wp-script-module-data-@wordpress/interactivity"',
	'<!-- wp:code {"anchor":"sn-cmdk-data"} --><pre class="wp-block-code"><code>{}</code></pre><!-- /wp:code -->' => 'id="sn-cmdk-data"',
	'<!-- wp:signal-noise/sidenote {"content":"\u003cb id=\u0022sn-related\u0022\u003e{}\u003c/b\u003e"} /-->' => 'id="sn-related"',
	'<svg id="sn-live-now-confi&#103;"><title>{}</title></svg>'                               => 'id="sn-live-now-config"',
	'<p id="sn-verification-manifest">{}</p>'                                             => 'id="sn-verification-manifest"',
	'<p id="atf-2717-1-schema">{}</p>'                                                    => 'id="atf-2717-1-schema"',
	'<p id="atf">x</p>'                                                                   => 'id="atf"',
	'<p id="wp">x</p>'                                                                    => 'id="wp"',
	'<p id="a11y-speak-polite">x</p>'                                                     => 'id="a11y-speak-polite"',
	'<p id="openNow">x</p>'                                                               => 'id="openNow"',
	'<!-- wp:paragraph {"anchor":"openNow"} --><p>x</p><!-- /wp:paragraph -->'            => 'id="openNow"',
	'<p id="open_now">x</p>'                                                              => 'id="open_now"',
	'<p id="open--now">x</p>'                                                             => 'id="open--now"',
	'<p id="open-">x</p>'                                                                 => 'id="open-"',
	'<p id="-open">x</p>'                                                                 => 'id="-open"',
	'<p id="">x</p>'                                                                      => 'id=""',
	'<p id="open now">x</p>'                                                              => 'id="open now"',
	"<p id=\"open\n\">x</p>"                                                              => "id=\"open\n\"",
	'<p id="' . str_repeat( 'É', 90 ) . '">x</p>'                                         => 'id="' . str_repeat( 'É', 60 ) . '"',
	// An attribute is one core's list for posts gives its element, without the boxes it opens and all but four data- names, or one of the rule's own.
	'<p data-anything="x">x</p>'                                                          => 'data-anything=',
	'<p data-id="4">x</p>'                                                                => 'data-id=',
	'<a href="/a/" data-type="link" data-id="java&#115;cript:alert(1)">x</a>'               => 'javascript:',
	'<td data-type="page">x</td>'                                                         => 'data-type=',
	'<a href="/a/" ping="/b/">x</a>'                                                      => 'ping=',
	'<p viewbox="0 0 1 1">x</p>'                                                          => 'viewbox=',
	'<picture><source src="/a.avif"><img src="/a.jpg" alt="A"></picture>'                 => 'src=',
	'<svg href="/a/"><title>x</title></svg>'                                              => 'href=',
	// So is one that opens a box over the page, which core's list has.
	'<div popover>x</div>'                                                                => 'popover=',
	'<button popovertarget="x">x</button>'                                                => 'popovertarget=',
	'<button command="show-modal" commandfor="x">x</button>'                              => 'command=',
	'<dialog open>x</dialog>'                                                             => '<dialog',
	// A bracket that runs into a shortcode joins what follows it.
	'<p>[[sn_email]video src="/a.mp4"]</p>'                                               => 'a shortcode split by a shortcode',
	// A list of contents takes a heading's text up to its end.
	'<h2>One<p>Two.</p>'                                                                  => 'a heading left open',
	'<!-- wp:signal-noise/sidenote {"content":"\u003ch2\u003eOne"} /-->'                  => 'a heading left open',
	'<h2>One</h2><p>Two.</p><h2 class="wp-block-heading">Three'                           => 'a heading left open',
	'<p>[vi[sn_email]deo src="/a.mp4"]</p>'                                               => 'a shortcode split by a shortcode',
	'<p>[<em>vi</em>[current_year]deo src="/a.mp4"]</p>'                                  => 'a shortcode split by a shortcode',
	'<p>[/vi[sn_email]deo]</p>'                                                           => 'a shortcode split by a shortcode',
	'<img name="body" src="/a.jpg" alt="">'                                               => 'name=',
	// A list of contents prints a second-level heading again, decoded. A sidenote can hold one, and what a term prints would join it.
	'<h2>Use &#91;video src="/a.mp4"&#93; here</h2>'                                      => 'the [video] shortcode',
	'<h2 id="a">One</h2><p>x</p><h2>&lbrack;<em>video</em> src="/a.mp4"]<!-- x --></h2>'  => 'the [video] shortcode',
	'<h2>&#91;<!-- wp:signal-noise/term {"term":"video src=/a.mp4]","definition":"x"} /--></h2>' => 'a block of this site inside a heading',
	'<h2>&#91;vi<h2>deo src="/a.mp4"]'                                                    => 'the [video] shortcode',
	'<!-- wp:signal-noise/sidenote {"content":"\u003ch2\u003e\u0026#91;video src=/a.mp4]\u003c/h2\u003e"} /-->' => 'the [video] shortcode',
	// The J and K keys follow the page's own links to the next and the previous note.
	'<div class="sn-post-closing__next"><a href="/a/">x</a></div>'                        => 'the class of the links to the next note',
	"<p class=\"a\nsn-post-closing__prev\">x</p>"                                         => 'the class of the links to the next note',
	'<!-- wp:signal-noise/sidenote {"content":"x","className":"a sn-post-closing__next"} /-->' => 'the value of "className" in the signal-noise/sidenote block',
);
foreach ( $cases as $frag => $want ) {
	ok( in_array( $want, snt_sn_apply_active_constructs( $frag ), true ), "detects $want in: $frag" );
}
foreach ( array(
	'<!-- wp:paragraph --><p>Plain prose about JavaScript: the good parts, and one = two.</p><!-- /wp:paragraph -->',
	'<!-- wp:paragraph --><p>The <a href="https://example.com/online">online</a> archive, <em>once</em> more.</p><!-- /wp:paragraph -->',
	'A sentence that says "one" and someone=fine.',
	'I <3 this, 5 < 6 > 4, moved by <5 percent, x < [the limit], and a &#91;caption&#93; in prose.',
	'<!-- wp:html --><svg viewBox="0 0 10 10" role="img" aria-labelledby="t d" style="max-width: 100%; height: auto;"><title id="t">A chart &gt; a table</title><desc id="d">Two bars.</desc><rect width="4" height="9" fill="var(--wp--preset--color--blood, #dc2626)"/><text x="1" y="9">A</text></svg><!-- /wp:html -->',
	'<!-- wp:image {"id":12,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="An alt, with &quot;quotes&quot;" class="wp-image-12"/><figcaption class="wp-element-caption">A caption with <a href="/notes/?a=b:c#x">a relative link</a>.</figcaption></figure><!-- /wp:image -->',
	'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li><a href="mailto:a@example.com">mail</a> and <a href="#top">top</a></li><!-- /wp:list-item --></ul><!-- /wp:list -->',
	'<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>Said <code>onclick=</code> in prose, and <strong>once</strong>.</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->',
	'<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>a</td><td><em>b</em></td></tr></tbody></table></figure><!-- /wp:table -->',
	'<picture><source srcset="/a.avif" type="image/avif"><img src="/a.jpg" alt="A"></picture>',
	'<p>Said by <bdi>Name</bdi>. The position: a word in prose. See https://example.com/a in a sentence.</p>',
	'<!-- wp:html --><img src="/a.jpg" alt="" style="object-position:50% 20%"/><div style="background-position: 50% 0"></div><!-- /wp:html -->',
	'<!-- wp:signal-noise/sidenote {"content":"On position: where it stands, and css: what it means."} /-->',
	'<!-- wp:signal-noise/sidenote {"content":"One; two {three}; &lt;four&gt;."} /-->',
	'<!-- wp:paragraph --><p>[<em>sic</em>], [videos], [audio-visual] and a[0] stay prose.</p><!-- /wp:paragraph -->',
	'<!-- wp:group {"backgroundColor":"accent-1","style":{"spacing":{"padding":{"top":"var:preset|spacing|40"}},"color":{"gradient":"linear-gradient(90deg,rgb(1,2,3) 0%,#fff 100%)"}},"layout":{"type":"grid","minimumColumnWidth":"min(18rem, 100%)"}} --><div class="wp-block-group"></div><!-- /wp:group -->',
	'<!-- wp:signal-noise/term {"term":"C\u002b\u002b","definition":"A \u003ccode\u003ex\u003c/code\u003e; and \u201cmore\u201d."} /-->',
	'<!-- wp:signal-noise/sidenote {"content":"[sic], from \u201cPrensa\u201d: 1\u20132, a\tb."} /--><!-- wp:signal-noise/pull-quote {"body":"\u003cem\u003eOne\u003c/em\u003e","attribution":"A \u0026 B"} /-->',
	'<!-- wp:heading {"level":3,"anchor":"qué-es","className":"is-style-eyebrow sn_a","fontSize":"small"} --><h3 class="wp-block-heading" id="qué-es">x</h3><!-- /wp:heading -->',
	'<!-- wp:group {"tagName":"section","align":"wide","layout":{"type":"flex","contentSize":"clamp(1rem, 2.5vw + 1px, 3rem)","justifyContent":"space-between"}} --><section class="wp-block-group"></section><!-- /wp:group -->',
	'<!-- wp:group {"metadata":{"name":"Década, izquierda"}} --><div class="wp-block-group"></div><!-- /wp:group --><!-- wp:details {"showContent":true} --><details class="wp-block-details" open><summary>x</summary></details><!-- /wp:details -->',
	'<!-- a plain comment, more or less --><p>One.</p>',
	'<p><textarea rows="2" cols="9" readonly>One.</textarea></p>',
	// Every setting on the list, and every block that no other line here uses.
	'<!-- wp:group {"align":"wide","anchor":"a-b","aspectRatio":"16/9","backgroundColor":"accent-1","borderColor":"accent-2","className":"a b","columnCount":2,"dropCap":true,"fontFamily":"mono","fontSize":"small","gradient":"dusk","hasFixedLayout":true,"height":"4rem","id":7,"isStackedOnMobile":false,"level":3,"linkDestination":"none","metadata":{"name":"Left, first"},"minHeight":40,"ordered":true,"reversed":true,"scale":"cover","showContent":true,"sizeSlug":"large","start":4,"tagName":"section","textAlign":"left","textColor":"base","verticalAlignment":"top","width":"50%","type":"1","layout":{"type":"flex","orientation":"vertical","justifyContent":"left","flexWrap":"wrap","minimumColumnWidth":"12rem","contentSize":"40rem","wideSize":"60rem"},"style":{"border":{"radius":"4px","width":"1px","color":"#fff","style":"solid"},"color":{"background":"#fff","text":"#000","gradient":"linear-gradient(90deg,#fff 0%,#000 100%)"},"dimensions":{"minHeight":"4rem"},"elements":{"link":{"color":{"text":"var:preset|color|base"}}},"spacing":{"blockGap":"1rem","margin":{"top":"1rem","right":"0","bottom":"1rem","left":"0"},"padding":{"top":"1rem"}},"typography":{"fontSize":"1rem","fontStyle":"italic","fontWeight":"600","letterSpacing":"0.1em","lineHeight":"1.5","textDecoration":"underline","textTransform":"uppercase"}}} --><section class="wp-block-group"></section><!-- /wp:group -->',
	'<!-- wp:verse --><pre class="wp-block-verse">a</pre><!-- /wp:verse --><!-- wp:preformatted --><pre class="wp-block-preformatted">a</pre><!-- /wp:preformatted --><!-- wp:pullquote --><figure class="wp-block-pullquote"><blockquote><p>a</p></blockquote></figure><!-- /wp:pullquote --><!-- wp:code --><pre class="wp-block-code"><code>a</code></pre><!-- /wp:code --><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"></div><!-- /wp:column --></div><!-- /wp:columns --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/a/">a</a></div><!-- /wp:button --></div><!-- /wp:buttons --><!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator --><!-- wp:spacer {"height":"40px"} --><div style="height:40px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer --><!-- wp:shortcode -->[current_year]<!-- /wp:shortcode -->',
	'<p>[and/or<!-- a plain comment -->] in prose.</p>',
	'<p>A path in an address: <a href="/a\0b/">x</a>.</p>',
	'<p>[sn_reading_time slug="a-note"], [sn_email user="juan" label=\'Write to me\'], [current_year], [sn_build /].</p>',
	'<p>[sic], [1], [<a href="#n1">1</a>], [<em>Editor</em>], [x = y], [videos], a [b] c, C:\\[x], [\\w-]+.</p>',
	'<p>Write &#91;video src="/a.mp4"&#93; on its own line.</p>',
	'<h2>On [sic], a &#91;word&#93; and 5 &lt; 6</h2><p class="sn-post sn-closing">&#91;video src="/a.mp4"&#93;</p><h3>&#91;video src="/a.mp4"&#93;</h3><!-- wp:signal-noise/term {"term":"\u0026#91;video]","definition":"x"} /-->',
	'<h2>Written &lt;!--more--&gt;, <!-- a comment --> <em>once</em></h2>',
	'<!-- wp:heading {"anchor":"sn-data-model"} --><h2 class="wp-block-heading" id="sn-data-model">x</h2><!-- /wp:heading --><h2 id="sn-now-h-3">y</h2><p id="data">z</p><p id="sn-related-notes">w</p><p id="open-data">v</p><p id="my-wp-notes">u</p><p id="a11y-maturity">t</p><p id="wpm">s</p><p id="3f2b8c9e-4d1a">r</p><p id="注-1">q</p><p id="हिन्दी">o</p>',
	'<p>a[b[i]], [sn_email][current_year], [a[videos]], [in [current_year], one], [a=[current_year], [a/[current_year] and [a&amp;[current_year] stay as they are.</p>',
	'<!-- wp:table --><figure class="wp-block-table"><table><thead><tr><th scope="col" class="has-text-align-center" data-align="center">a</th></tr></thead><tbody><tr><td colspan="2" data-align="right">b</td></tr></tbody></table></figure><!-- /wp:table --><!-- wp:paragraph --><p><a href="https://example.com/a/" data-type="page" data-id="12" target="_blank" rel="noreferrer noopener">a</a> <a href="https://example.com/b/" data-type="link" data-id="https://example.com/b/">b</a></p><!-- /wp:paragraph -->',
	'<picture><source srcset="/a.avif 1x" sizes="100vw" media="(min-width: 40em)" type="image/avif"><img src="/a.jpg" alt="A" width="4" height="3" loading="lazy"></picture>',
	// Every attribute on the rule's own list, and every drawing element that no other line here uses.
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 20" width="40" height="20" preserveAspectRatio="xMidYMid meet" focusable="false" role="img" aria-labelledby="fig-title"><title id="fig-title">A drawing</title><defs><linearGradient id="fig-a" gradientUnits="userSpaceOnUse" gradientTransform="rotate(20)" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity=".5"/></linearGradient><radialGradient id="fig-b" cx="5" cy="5" r="4"/><pattern id="fig-c" patternUnits="userSpaceOnUse" patternTransform="scale(2)" patternContentUnits="userSpaceOnUse" width="4" height="4"/><clipPath id="fig-d" clipPathUnits="userSpaceOnUse"/><mask id="fig-e" maskUnits="userSpaceOnUse"/><marker id="fig-f" markerUnits="strokeWidth" markerWidth="4" markerHeight="4" refX="2" refY="2" orient="auto"/></defs><g transform="translate(1 1)" opacity=".9" clip-path="url(#fig-d)" mask="url(#fig-e)"><path d="M0 0L4 4" fill="none" fill-opacity=".4" fill-rule="evenodd" clip-rule="evenodd" stroke="currentColor" stroke-width="2" stroke-opacity=".8" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="2 2" stroke-dashoffset="1" marker-start="url(#fig-f)" marker-mid="url(#fig-f)" marker-end="url(#fig-f)"/><ellipse cx="9" cy="9" rx="4" ry="3" fill="url(#fig-a)"/><polyline points="0,0 4,4"/><polygon points="0,0 4,4 0,4"/><circle cx="2" cy="2" r="1"/><line x1="0" y1="0" x2="4" y2="4"/><text x="1" y="9" dx="1" dy="1" font-family="serif" font-size="4" font-style="italic" font-weight="700" letter-spacing=".1em" text-anchor="middle" dominant-baseline="middle">A <tspan>b</tspan></text></g></svg>',
	'<svg role="img" aria-labelledby="sn-prov-title sn-prov-desc"><title id="sn-prov-title">A</title><desc id="sn-prov-desc">B</desc></svg><p><a name="top"></a>x</p>',
) as $clean ) {
	ok( array() === snt_sn_apply_active_constructs( $clean ), "clean prose and markup pass: $clean" );
}
require_once __DIR__ . '/lib/inc-population.php';
$ids = array();
foreach ( snt_test_inc_files() as $file ) {
	preg_match_all( '~type="application/json" id="([\w-]+)"~', (string) file_get_contents( $file ), $hits );
	$ids = array_merge( $ids, $hits[1] );
}
ok( count( $ids ) > 2 && array() === array_filter( $ids, static fn( $id ) => array( "id=\"$id\"" ) !== snt_sn_apply_active_constructs( "<p id=\"$id\">x</p>" ) ), 'every id this plugin prints its page data under is one of them: ' . implode( ', ', array_unique( $ids ) ) );
foreach ( array( 'onclick', 'popover', 'commandfor' ) as $name ) {
	ok( ! snt_sn_apply_attribute_is_plain( 'a', $name, array( $name => true ) ) && snt_sn_apply_attribute_is_plain( 'a', 'href', array( 'href' => true ) ), "whatever the list for its element says, a write does not add $name" );
}
$pages = glob( __DIR__ . '/fixtures/pages/*.html' );
ok( 12 === count( $pages ), 'twelve real pages to check (' . count( $pages ) . ')' );
foreach ( $pages as $page ) {
	$owner = array( 'the core/file block', 'the core/post-date block' ); // two pages hold one of these, placed by the owner.
	ok( array() === array_diff( snt_sn_apply_active_constructs( file_get_contents( $page ) ), $owner ), 'a page this site ships passes whole: ' . basename( $page ) );
}
$both = snt_sn_apply_active_content_error( '<script>x</script><img src=x onerror=y>', 'payload.blocks' );
ok( 'snt_sn_apply_active_content' === code_of( $both ) && 422 === $both->data['status'], 'the refusal is the named 422 snt_sn_apply_active_content' );
ok( array( '<script', 'onerror=' ) === $both->data['constructs'] && false !== strpos( $both->get_error_message(), '<script, onerror=' ), '...and it lists every offending construct, in data and in words' );
$three = snt_sn_apply_splice_active_error( '', '<script>1</script><script>2</script><iframe src="/a" onload="b()" id="C"></iframe><img src=x onerror=y>', 'f' );
ok( array( '<script', '<iframe', 'onerror=' ) === $three->data['constructs'], '...each name once, as a list, and a refused element is one name with its attributes in it' );
ok( str_contains( $both->get_error_message(), 'lowercase words joined by hyphens' ), '...and how an id is written' );
ok( str_contains( $both->get_error_message(), 'as text in a paragraph, write [ as &#91; and // as &#47;&#47;.' ), '...and how to show a shortcode or an address as text' );
ok( array() === snt_sn_apply_active_in_body( '<!-- wp:code --><pre class="wp-block-code"><code>&#91;video src="/a.mp4"]</code></pre><!-- /wp:code --><p>https:&#47;&#47;example.com/a</p>' ), '...in a spelling that passes' );

// ── block_insert / block_replace.
$evil_block = '<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->';
$r = snt_sn_apply_block_edit_payload_error( 'block_insert', array( 'blocks' => $evil_block, 'position' => 'end' ) );
ok( 'snt_sn_apply_active_content' === code_of( $r ), 'block_insert refuses added blocks carrying <script by name' ); // block_replace: abilities-sn-apply-block-edit.php, OWNER.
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
$GLOBALS['__post'] = (object) array( 'ID' => 1, 'post_status' => 'publish', 'post_date' => '2026-01-01 00:00:00', 'post_date_gmt' => '2026-01-01 00:00:00', 'post_content' => $old_handler );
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
foreach ( array( array( '<a href="javascript:a()">x</a>', '<a href="javascript:b()">x</a>' ), array( '<p>x</p><img src=x title="one', '<p>x</p><img src=x onerror=f() title="one' ), array( '<p>x</p><?x> one', '<p>x</p><?x> two' ), array( '<p style="position:static">x</p>', '<p style="position:fixed">x</p>' ), array( '<p style="background:url(\'javascript:a()\')">x</p>', '<p style="background:url(\'javascript:b()\')">x</p>' ), array( '<a title="x>y" onclick="a()">z</a>', '<a title="x>y" onclick="b()">z</a>' ), array( '<p>[a[current_year]b]</p>', '<p>[c[current_year]d]</p>' ), array( '<p>[[video src="/a.mp4"]]</p>', '<p>[video src="/a.mp4"]</p>' ) ) as $pair ) {
	ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_splice_active_error( $pair[0], $pair[1], 'f' ) ), 'a changed script URL, unclosed or broken tag, position or split shortcode is refused: ' . $pair[1] );
}
// What the post holds stays on the element that has it.
foreach ( array( 'onclick="a()"', 'style="position:fixed"', 'href="javascript:a()"' ) as $held ) {
	ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_splice_active_error( "<button $held>x</button><a class=\"b\">y</a>", "<button>x</button><a class=\"b\" $held>y</a>", 'f' ) ), "moved to another element, it is refused: $held" );
	ok( true === snt_sn_apply_splice_active_error( "<p>One.</p><a class=\"b\" $held>x</a>", "<a class=\"b\" $held>y</a><p>Two.</p>", 'f' ), "...and with its element, it may move, and the text in it may change: $held" );
}
ok( true === snt_sn_apply_splice_active_error( '<svg><title id="statementTitle">A chart</title></svg>', '<svg><title id="statementTitle">A chart of two</title></svg>', 'f' ), 'a title in a drawing may be corrected, whatever its id' );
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
	"<div>\n$address<!--more Read on--></div>", "<div>$more[0]$more[1]$address\n</div>",
	"<p>5</p>5 <\n$address", // Core's filter reads a tag here, and drops it.
) as $embed ) {
	$word = str_replace( array( $address, $loud, 'https://e.exam', 'ple/p/' ), 'word', $embed ); // the same body, its marks included, with a word in the address's place.
	$r    = snt_sn_apply_splice_active_error( '<p>One.</p>' . $word, '<p>One.</p>' . $embed, 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && array( 'an embed' ) === $r->data['constructs'], "an address on its own is refused as an embed: $embed" );
	ok( true === snt_sn_apply_splice_active_error( '<p>One.</p>' . $embed, '<p>Two.</p>' . $embed, 'f' ), 'control: one the post already holds does not block another edit' );
}
foreach ( array( "<p>One.</p><p><!---->$address</p>", "One.\n{$address}>x\n" ) as $kept ) {
	$r = snt_sn_apply_splice_active_error( 'One.', $kept, 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && array( 'an embed' ) === $r->data['constructs'], "an address that stands alone once core's filter has run is refused too: $kept" );
}
ok( true === snt_sn_apply_splice_active_error( '<p>One.</p>', "<p>See $address for more.</p><p><a href=\"$address\">$address</a></p>", 'f' ), 'control: an address in a sentence or a link is prose' );
ok( true === snt_sn_apply_splice_active_error( "<p>One.</p>\n\n$more[0]$more[1]", "<p>See $address</p>\n\n$more[0]$more[1]\n\n<p>and more.</p>", 'f' ), 'control: a sentence that ends in an address, before a More block' );
ok( true === snt_sn_apply_sentence_pair_error( 'https://example.com/the-old-address', 'https://example.com/the-new-address' ), 'control: an address in a sentence may be replaced with another' );
ok( array( 'content' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => 'T', 'content' => $address ) ) ), 'a new draft is read as a body: an address on its own is refused' );
// Core takes &#129; out when it saves a text, and writes &#150; as another code (convert_invalid_entities()).
foreach ( array( '<p>a <&#129;img src=x onerror=alert(1)></p>', '<p>a <&#1&#129;29;img src=x onerror=alert(1)></p>', "<p>a</p>\n&#157;https://example.com/a\n", '<p>[vi&#141;deo src="/a.mp4"]</p>', '<!-- wp:la&#143;test-posts /-->', '<p>1914&#150;18</p>' ) as $coded ) {
	$r = snt_sn_apply_splice_active_error( '<p>a</p>', '<p>a</p>' . $coded, 'f' );
	ok( is_wp_error( $r ) && 1 === preg_match( '/the character code &#1\d\d;/', implode( ' ', $r->get_error_data()['constructs'] ) ), "a character code that WordPress changes when it saves is refused by name: $coded" );
	ok( array( 'content', 'excerpt' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => 'T', 'content' => $coded, 'excerpt' => $coded ) ) ), '...in a new draft too' );
}
foreach ( array( 'a ]]> b', '<p>a <!-- ]]> --> b</p>' ) as $words ) {
	ok( array( 'title', 'content', 'excerpt', 'meta_description' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => $words, 'content' => $words, 'excerpt' => $words, 'meta_description' => $words ) ) ), "the end of a CDATA section is refused in every field: $words" );
}
ok( is_wp_error( snt_sn_apply_splice_active_error( '<p>a</p>', "<p>a \u{fffe}</p>", 'f' ) ) && is_wp_error( snt_sn_apply_splice_active_error( '<p>a</p>', "<p>a \u{ffff}</p>", 'f' ) ) && true === snt_sn_apply_splice_active_error( '<p>a</p>', "<p>a \u{fffd}\u{feff}\u{1fffe} ]] > ]]&gt;</p>", 'f' ), 'so are the two characters XML has no place for, and no other' );
ok( range( 128, 159 ) === array_values( array_filter( range( 1, 300 ), static fn( $n ) => is_wp_error( snt_sn_apply_splice_active_error( '<p>a</p>', "<p>a &#$n; b</p>", 'f' ) ) ) ), '...all of them, from &#128; to &#159;, and no other' );
ok( is_wp_error( snt_sn_apply_splice_active_error( '<p>a</p>', '<p>a &#0129; b</p>', 'f' ) ) && is_wp_error( snt_sn_apply_splice_active_error( '<p>a</p>', "<p>a &#1\x0129; b</p>", 'f' ) ), '...and one that core\'s filter makes of what was written' );
ok( true === snt_sn_apply_splice_active_error( '<p>a</p>', '<p>a</p><p>1914&#8211;18, &#1290; and &#x81;</p>', 'f' ), 'control: a longer code, or a hexadecimal one, passes' );
ok( true === snt_sn_apply_splice_active_error( $coded, $coded, 'f' ) && is_wp_error( snt_sn_apply_splice_active_error( $coded, str_replace( '18', '19', $coded ), 'f' ) ), 'a stored text that holds one stays as it is' );
foreach ( array( 'title', 'excerpt' ) as $field ) {
	$read = static fn( $words ) => array_keys( snt_sn_apply_create_draft_active_errors( array( $field => $words, 'content' => '' ) ) );
	ok( array( $field ) === $read( "On\nhttps://example.com/a\nand more" ) && array( $field ) === $read( "On\n\nhttps://example.com/a\n\nand more" ), "...and so is its $field: an address on a line of its own is refused" );
	ok( array( $field ) === $read( 'On <p>https://example.com/a</p> and more' ), '...and in a paragraph of its own' );
	ok( array() === $read( 'On https://example.com/a and more' ) && array() === $read( "On\nplain words\nand more" ), "control: an address inside a line of its $field passes, and so do two lines" );
}
ok( array( 'title' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => "On\n\nhttps://example.com/a&quot;<p>\n\nand more", 'content' => '' ) ) ), 'a title is read with its tags and without them' );
foreach ( array( "On\nhttps:&#47;&#47;example.com/a\nand more", "On\r\rhttps://example.com/a\r\rand more", 'On&#13;&#13;https://example.com/a&#13;&#13;and more' ) as $title ) {
	ok( array( 'title' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => $title, 'content' => '' ) ) ), '...a title as a citation prints it too, decoded and with any line end: ' . addcslashes( $title, "\r\n" ) );
}

// ── The text of a post that holds a Scheduled block, or one hidden with core's own setting, is the owner's to edit.
$line  = '<!-- wp:paragraph --><p>Soon.</p><!-- /wp:paragraph -->';
$group = "<!-- wp:group --><div class=\"wp-block-group\">$line$line</div><!-- /wp:group -->";
$break = '<!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage -->';
foreach ( array(
	'Scheduled'              => array( '<!-- wp:signal-noise/scheduled {"from":"2030-01-01T00:00"} -->', '<!-- /wp:signal-noise/scheduled -->' ),
	'hidden'                 => array( '<!-- wp:group {"metadata":{"blockVisibility":false}} --><div class="wp-block-group">', '</div><!-- /wp:group -->' ),
	'hidden on small screen' => array( '<!-- wp:group {"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}} --><div class="wp-block-group">', '</div><!-- /wp:group -->' ),
) as $kind => $wrap ) {
	$held  = "<p>One.</p>$wrap[0]$line$wrap[1]<p>Two.</p>";
	$coded = str_replace( 'blockVisibility', 'block\u0056isibility', $held );
	foreach ( array(
		'the block loses its wrapper'       => array( $held, "<p>One.</p>$line<p>Two.</p>" ),
		'its text changes'                  => array( $held, str_replace( 'Soon.', 'Now.', $held ) ),
		'it goes'                           => array( $held, '<p>One.</p><p>Two.</p>' ),
		'it moves whole'                    => array( $held, "$wrap[0]$line$wrap[1]<p>One.</p><p>Two.</p>" ),
		'a word beside it changes'          => array( $held, str_replace( 'One.', 'One, and more.', $held ) ),
		'a link comes in beside it'         => array( $held, str_replace( 'One.', '<a href="/notes/">One</a>.', $held ) ),
		'a text beside it goes'             => array( $held, substr( $held, strlen( '<p>One.</p>' ) ) ),
		'a block comes in beside it'        => array( $held, $held . $line ),
		'its setting is in a JSON code'     => array( $coded, str_replace( 'One.', 'One, and more.', $coded ) ),
		'a paragraph stands above it'       => array( $line . $held, str_replace( 'One.', 'One, and more.', $line . $held ) ),
		'it has no end'                     => array( "<p>One.</p>$wrap[0]", "<p>Two.</p>$wrap[0]" ),
		'one comes into a post without one' => array( $line, $held ),
	) as $how => $pair ) {
		$r = snt_sn_apply_splice_active_error( $pair[0], $pair[1], 'f' );
		ok( is_wp_error( $r ) && in_array( 'a change to the text of a post with a scheduled or hidden block', $r->get_error_data()['constructs'], true ), "a $kind block: $how, and the change is refused by name" );
	}
	ok( true === snt_sn_apply_splice_active_error( $held, $held, 'f' ), "control: the same text beside a $kind block is no change" );
}
$named = '<p>The names signal-noise/scheduled and blockVisibility, in words.</p>' . $line;
ok( true === snt_sn_apply_splice_active_error( $named, str_replace( 'in words', 'as words', $named ), 'f' ), 'control: a post that only names them in its text takes an edit' );

$called = '<!-- wp:group {"metadata":{"name":"Caf\u00e9"}} --><div class="wp-block-group">' . $line . '</div><!-- /wp:group -->';
ok( true === snt_sn_apply_splice_active_error( $called, str_replace( 'Soon.', 'Now.', $called ), 'f' ), 'control: a group with only a name, written with a JSON code, takes an edit' );

// ── In any post an edit leaves every block marker with its pair.
foreach ( array( 'the start goes' => '<p>Soon.</p><!-- /wp:paragraph -->', 'the end goes' => '<!-- wp:paragraph --><p>Soon.</p>', 'the start loses its name' => str_replace( '<!-- wp:', '<!-- ', $line ), 'the start closes itself' => str_replace( '<!-- wp:paragraph -->', '<!-- wp:paragraph /-->', $line ), 'the end gets another name' => str_replace( '<!-- /wp:paragraph -->', '<!-- /wp:group -->', $line ) ) as $how => $body ) {
	$r = snt_sn_apply_splice_active_error( $line . $line, $body . $line, 'f' );
	ok( is_wp_error( $r ) && array( 'a block marker without its pair' ) === $r->get_error_data()['constructs'], "$how, and the change is refused by name" );
	ok( true === snt_sn_apply_splice_active_error( $body . $line, str_replace( 'Soon.', 'Now.', $body ) . $line, 'f' ), "control: a post saved this way, with nothing scheduled or hidden, still takes an edit: $how" );
}
// A page prints the post split at its page breaks, and REST prints it whole: the pairs stand in both.
$two = $group . $break . $line;
foreach ( array( 'a page break goes into a group' => str_replace( array( $break, $line . $line ), array( '', $line . $break . $line ), $two ), 'the start of a page break goes' => str_replace( '<!-- wp:nextpage -->', '', $two ) ) as $how => $body ) {
	$r = snt_sn_apply_splice_active_error( $two, $body, 'f' );
	ok( is_wp_error( $r ) && array( 'a block marker without its pair' ) === $r->get_error_data()['constructs'], "$how, and the change is refused by name" );
}
ok( true === snt_sn_apply_splice_active_error( $two, $line . $two, 'f' ) && true === snt_sn_apply_splice_active_error( $two, $line . $break . $group, 'f' ), 'control: with a page break in the post a block may come in, and blocks may change places' );

// ── A block outside the list, once the owner has placed it, does not block an edit beside it.
$owned = '<!-- wp:post-date {"format":"F j, Y"} /--><!-- wp:gallery {"dynamicContent":{"source":"core/attached-media"}} /--><!-- wp:group {"settings":{"color":1}} --><div class="wp-block-group"><!-- wp:paragraph --><p>One.</p><!-- /wp:paragraph --></div><!-- /wp:group --><!-- wp:group {"style":{"color":{"background":"url(/a)"}}} --><div class="wp-block-group"></div><!-- /wp:group --><p>Two.</p>' . $more[0] . $more[1];
ok( true === snt_sn_apply_splice_active_error( $owned, str_replace( array( 'One.', 'Two.' ), array( 'One, and more.', 'Two.</p><p>Three.' ), $owned ), 'f' ), 'an edit beside, or inside, what the owner placed passes' );
ok( true === snt_sn_apply_splice_active_error( $owned . '<p>End.</p>', '<p>End.</p>' . $owned, 'f' ), '...and so does a move' );
foreach ( array( 'the core/post-date block' => array( 'F j, Y', 'j F Y' ), 'the core/gallery block' => array( 'attached-media', 'other-media' ), '"settings" in the core/group block' => array( '"color":1', '"color":2' ), 'the value of "background" in the core/group block' => array( 'url(/a)', 'url(/b)' ), 'a More or page break mark' => array( '<!--more-->', '<!--more on-->' ) ) as $want => $swap ) {
	$r = snt_sn_apply_splice_active_error( $owned, str_replace( $swap[0], $swap[1], $owned ), 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && array( $want ) === $r->data['constructs'], "a changed one is refused by name: $want" );
}
foreach ( array( '<a class="sn-post-closing__next" href="/%s/">x</a>', '<h2><!-- wp:signal-noise/term {"term":"%s","definition":"x"} /--></h2>' ) as $one ) {
	ok( true === snt_sn_apply_splice_active_error( sprintf( $one, 'a' ), sprintf( $one, 'a' ) . '<p>x</p>', 'f' ) && is_wp_error( snt_sn_apply_splice_active_error( sprintf( $one, 'a' ), sprintf( $one, 'b' ), 'f' ) ), "what the post holds stays as it is: $one" );
}
$split = '<p>[vi[sn_email]deo src="/a.mp4"]</p>';
ok( true === snt_sn_apply_splice_active_error( $split, $split . '<p>x</p>', 'f' ) && is_wp_error( snt_sn_apply_splice_active_error( $split, $split . $split, 'f' ) ), 'a second copy of a split shortcode is refused, the first one stays' );
ok( in_array( '"anchor" in the core/paragraph block', snt_sn_apply_active_constructs( '<!-- wp:paragraph {"anchor":["x"]} --><p>x</p><!-- /wp:paragraph -->' ), true ), 'an anchor that is a list is refused by its name' );
foreach ( array( '<p id="%s">x</p>', '<!-- wp:paragraph {"anchor":"%s"} --><p>x</p><!-- /wp:paragraph -->' ) as $one ) {
	$r = snt_sn_apply_splice_active_error( sprintf( $one, 'sn-related' ), sprintf( $one, 'sn-beacon-data' ), 'f' );
	ok( 'snt_sn_apply_active_content' === code_of( $r ) && true === snt_sn_apply_splice_active_error( sprintf( $one, 'sn-related' ), sprintf( $one, 'sn-related' ) . '<p>More.</p>', 'f' ), "an id the post holds stays, and another one is refused: $one" );
}
$titled = '<svg role="img" aria-labelledby="statementTitle"><title id="statementTitle">A</title></svg><p data-x="1">One.</p>';
ok( true === snt_sn_apply_splice_active_error( $titled, '<p>Before.</p>' . str_replace( 'One.', 'Two.', $titled ), 'f' ), 'an id and an attribute the post holds, whatever their shape, do not block an edit' );
$again = snt_sn_apply_splice_active_error( $titled, $titled . $titled, 'f' );
ok( 'snt_sn_apply_active_content' === code_of( $again ) && array( 'id="statementTitle"', 'data-x=' ) === $again->data['constructs'], '...and a second copy is refused by name' );
$long = static fn( $n ) => '<p id="' . str_repeat( 'É', $n ) . '">x</p>';
ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_splice_active_error( $long( 61 ), $long( 62 ), 'f' ) ), '...and so is another id that begins with the same words' );
$twice = snt_sn_apply_splice_active_error( $owned, $owned . '<!-- wp:post-date {"format":"F j, Y"} /-->', 'f' );
ok( 'snt_sn_apply_active_content' === code_of( $twice ) && array( 'the core/post-date block' ) === $twice->data['constructs'], 'and so is a second copy' );
ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_splice_active_error( '<p>[allterrain_form id="1"]</p>', '<p>[allterrain_form id="2"]</p>', 'f' ) ), 'the shortcode the owner placed stays as it is' );
// Two brackets on each side print a shortcode as text. Core reads both, and so does this.
foreach ( array( 'gallery' => '[[gallery]]', 'video' => '[[video src="/a.mp4"]]', 'sn_email' => '[[sn_email]]' ) as $code => $shown ) {
	$r = snt_sn_apply_splice_active_error( "<p>$shown</p>", '<p>' . substr( $shown, 0, -1 ) . '</p>', 'f' );
	ok( is_wp_error( $r ) && array( "the [$code] shortcode" ) === $r->data['constructs'], "$shown keeps its last bracket" );
	ok( true === snt_sn_apply_splice_active_error( "<p>$shown Two.</p>", "<p>$shown Two, and more.</p>", 'f' ), "control: the text beside $shown takes an edit" );
}
ok( true === snt_sn_apply_active_content_error( '<p>[sn_email] and [sn_email]</p>', 'f' ), "control: a shortcode of this site's own still comes in" );
// A heading the post left open stays as it is, and the text after it takes an edit.
ok( true === snt_sn_apply_splice_active_error( '<h2>One<p>Two.</p>', '<h2>One<p>Two, and more.</p>', 'f' ) && true === snt_sn_apply_splice_active_error( '<h2>One<p>Two.</p>', '<h2>One</h2><p>Two.</p>', 'f' ), 'an edit after a heading left open passes, and so does its end' );
ok( true === snt_sn_apply_active_content_error( '<h2>One</h2><p>Two.</p><!-- wp:signal-noise/sidenote {"content":"\u003ch2\u003eOne\u003c/h2\u003e"} /-->', 'f' ), 'control: a heading with its end passes, in a sidenote too' );
// A first tag, or one that core's filter changes, does not change how often one is counted.
foreach ( array( '[allterrain_form id="1"]', '<!-- wp:post-date {"format":"F j, Y"} /-->', '<!-- wp:paragraph --><p>https://e.example/p/</p><!-- /wp:paragraph -->' ) as $one ) {
	foreach ( array( '<em>x</em>', '5 < 6 & 7', '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>', '<!-- wp:separator --><hr class="wp-block-separator"/><!-- /wp:separator -->', '<!-- a -->' ) as $new ) {
		ok( true === snt_sn_apply_splice_active_error( $one, $one . "\n" . $new, 'f' ), "beside $one, this passes: $new" );
	}
}
ok( true === snt_sn_apply_splice_active_error( '<!-- wp:heading {"level":2} --><h2>x</h2><!-- /wp:heading -->', '<!-- wp:heading {"level":3} --><h3>x</h3><!-- /wp:heading -->', 'f' ), 'control: a plain setting of a plain block may change' );

// ── The dispatcher's gate: one finding for any type that proposes a new body.
$GLOBALS['__post'] = (object) array( 'post_content' => '<p>x</p>' );
$g = array( 'checks' => array( 'body' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>x</p><p onclick="y()">z</p>' );
ok( array( 'body', 'active_content' ) === $g['checks'] && 'error' === $g['findings'][0]['severity'] && 'onclick=' === $g['findings'][0]['observed'], 'a proposed body that adds a handler fails gate 2 by name' );
$g = array( 'checks' => array( 'body' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>changed</p>' );
snt_sn_apply_active_content_gate( $g, array(), null );
ok( array( 'body' ) === $g['checks'] && array() === $g['findings'], 'control: a clean body, and a type with no body, add nothing' );
$GLOBALS['__post'] = (object) array( 'post_content' => $held, 'post_excerpt' => '' );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( 'excerpt' => 'A plain excerpt.' ) );
ok( array() === $g['findings'], 'a type with no body leaves a hidden block of the post out of its reading' );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '' );
ok( array( 'a change to the text of a post with a scheduled or hidden block' ) === array_column( $g['findings'], 'observed' ), '...and an empty body takes it out, so it is refused by name' );
// An excerpt has the same check: a list on a page prints it before shortcodes run.
$GLOBALS['__post'] = (object) array( 'post_content' => '<p>x</p>', 'post_excerpt' => 'Old, with [audio src="/a.mp3"].' );
$g = array( 'checks' => array( 'excerpt' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( 'excerpt' => 'New, with [allterrain_form id="1"].' ) );
ok( array( 'excerpt', 'active_content' ) === $g['checks'] && 'the [allterrain_form] shortcode' === $g['findings'][0]['observed'] && str_contains( $g['findings'][0]['message'], 'payload.excerpt' ), 'an excerpt that adds a form fails gate 2 by name' );
$g = array( 'checks' => array( 'excerpt' ), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( 'excerpt' => 'New, with [audio src="/a.mp3"].' ) );
ok( array( 'excerpt' ) === $g['checks'] && array() === $g['findings'], 'control: what the excerpt already holds does not block a new one' );
$g = array( 'checks' => array(), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p onclick="y()">z</p>', array( 'excerpt' => 'A plain excerpt.' ) );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), '<p>z</p>', array( 'excerpt' => '[playlist ids="1"]' ) );
ok( array( 'onclick=', 'the [playlist] shortcode' ) === array_column( $g['findings'], 'observed' ), 'a change that names both has both read' );

// Core drops every %xx from the fields it stores as plain text, and the two halves join.
foreach ( array_merge( array( 'excerpt', 'text', 'alt_text' ), array_keys( snt_surface_meta_keys() ) ) as $field ) {
	foreach ( array( 'Words [video src="/a.mp4"] here.', 'Words [vi%64deo src="/a.mp4"] here.', 'Words [vi<b></b>deo src="/a.mp4"] here.', 'Words [video%20src="/a.mp4"] here.' ) as $text ) {
		$g = array( 'checks' => array(), 'findings' => array() );
		snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( $field => $text ) );
		ok( array( 'the [video] shortcode' ) === array_column( $g['findings'], 'observed' ) && array( 'active_content' ) === $g['checks'] && str_contains( $g['findings'][0]['message'], "change.payload.$field" ), "$field is read as it is stored: $text" );
	}
	$g = array( 'checks' => array(), 'findings' => array() );
	snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( $field => 'excerpt' === $field ? 'Why 100%, [sic], and 5 &lt; 6' : 'Why 100%, [sic], and 5 < 6' ) );
	ok( array() === $g['findings'], "control: an ordinary $field passes" );
}

$g = array( 'checks' => array(), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( 'og_card_title' => array( '[video]' ), 'excerpt' => 5 ) );
ok( array() === $g['findings'], 'control: a field that is no text is left to the type\'s own checks' );

// A list or a block takes the tags out of plain text before it prints it, each in its own way.
foreach ( array( '5 <[video src="/a.mp4"]', '[vi<b><!--></b>deo src="/a.mp4"] -->', "[v<\u{200b}!-- <!-- wp:html\n-->a -->ideo src=/a.mp4]" ) as $text ) {
	ok( in_array( 'the [video] shortcode', array_column( snt_sn_apply_active_text( $text ), 0 ), true ), 'plain text is read as each prints it: ' . $text );
}

$g    = array( 'checks' => array(), 'findings' => array() );
$post = $GLOBALS['__post'];
$GLOBALS['__post'] = null;
snt_sn_apply_active_content_gate( $g, array( 'new_post' => true ), '<script>x</script>', array( 'excerpt' => '<script>x</script>' ) );
$GLOBALS['__post'] = $post;
ok( array( 'checks' => array(), 'findings' => array() ) === $g, 'control: with no post there is nothing to compare; a new draft has its own reading' );

$g = array( 'checks' => array(), 'findings' => array() );
snt_sn_apply_active_content_gate( $g, array( 'post_id' => 1 ), null, array( 'excerpt' => 'A <img src=x onerror=a()> in it.' ) );
ok( array( 'onerror=' ) === array_column( $g['findings'], 'observed' ), 'an excerpt is read as markup too' );

// ── create_draft: gate 2 finding, and the write refuses alone.
foreach ( array( 'title', 'excerpt' ) as $field ) {
	$draft = array( 'title' => 'T', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->', $field => 'A <img src=x onerror=alert(1)>' );
	$g     = array_column( snt_sn_apply_gate2_create_draft( $draft )['findings'], 'message', 'check' );
	ok( str_starts_with( $g['active_content'] ?? '', "payload.$field holds something an agent write may not add" ), "create_draft gate 2 names the $field" );
	ok( 'snt_sn_apply_active_content' === code_of( snt_sn_apply_write_create_draft( $draft ) ) && 0 === $GLOBALS['__inserted'], "the write refuses the $field on its own and inserts nothing" );
}
$draft = array( 'title' => 'Use &#91;video src=/a.mp4&#93; here', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
ok( array( 'title' ) === array_keys( snt_sn_apply_create_draft_active_errors( $draft ) ) && 'snt_sn_apply_active_content' === code_of( snt_sn_apply_write_create_draft( $draft ) ) && 0 === $GLOBALS['__inserted'], "a draft's title is read decoded too, as a citation prints it" );
ok( array( 'title' ) === array_keys( snt_sn_apply_create_draft_active_errors( array( 'title' => 'Use &#91;<em>video</em> src=/a.mp4&#93; here' ) + $draft ) ), '...and without its tags' );
ok( array() === snt_sn_apply_create_draft_active_errors( array( 'title' => 'On &#91;sic&#93;, AT&amp;T, 5 &lt; 6 and &lt;!--more--&gt;' ) + $draft ), 'control: an ordinary title passes' );
foreach ( array( 'meta_description', 'og_card_title' ) as $field ) {
	$draft = array( 'title' => 'T', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
	foreach ( array( 'A [video src="/a.mp4"]', 'A <i title="[video src=/a.mp4]">b</i>', 'A [vi%64deo src="/a.mp4"]' ) as $words ) { // as sent, and as it is stored.
		ok( array( $field ) === array_keys( snt_sn_apply_create_draft_active_errors( $draft + array( $field => $words ) ) ), "a draft's $field is read too: $words" );
	}
	ok( array() === snt_sn_apply_create_draft_active_errors( $draft + array( $field => 'Why 5 < 6 [sic], 100%' ) ), "control: an ordinary $field passes" );
}
$bad = array( 'title' => '<script>1</script>', 'content' => '<!-- wp:paragraph --><p onclick="y()">x</p><!-- /wp:paragraph -->', 'excerpt' => '<iframe src="/a"></iframe>', 'meta_description' => '[audio src="/a.mp3"]', 'og_card_title' => '[video src="/a.mp4"]' );
$g   = array_values( array_filter( snt_sn_apply_gate2_create_draft( $bad )['findings'], static fn( $f ) => 'active_content' === $f['check'] ) );
ok( array( '<script', 'onclick=', '<iframe', 'the [audio] shortcode', 'the [video] shortcode' ) === array_column( $g, 'observed' ) && 5 === count( array_unique( array_column( $g, 'finding_id' ) ) ), 'every field of a draft that needs a change is named at once' );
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
