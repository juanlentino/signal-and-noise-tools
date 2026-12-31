<?php
/**
 * The contact form in Spanish (inc/bilingual-form.php): the visitor's words
 * change, and nothing that is stored, checked or mailed does.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

const ALLTFO_REST_NAMESPACE = 'allterrain-forms/v1';
$GLOBALS['hooks'] = array(); $GLOBALS['lang'] = 'es'; $GLOBALS['inline'] = '';
function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = array( $c, $p ); }
function add_action( $h, $c, $p = 10, $a = 1 ) { add_filter( $h, $c, $p, $a ); }
function sn_lang_current() { return $GLOBALS['lang']; }
function sn_lang_link_target( $u ) { return 'https://x.test/contact/personal/' === $u ? array( 'lang' => 'es', 'url' => 'https://x.test/contacto/personal/' ) : ( 0 === strpos( $u, 'https://x.test' ) ? array( 'lang' => 'en', 'url' => $u ) : null ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_add_inline_script( $h, $js ) { $GLOBALS['inline'] = "$h|$js"; }
function alltfo_client_strings() { return array( 'required' => sn_lang_form_gettext( 'This is required.', 'This is required.' ), 'yes' => 'Yes', 'submitted' => sn_lang_form_gettext( 'Sent.', 'Sent.' ) ); }
class Req { function __construct( public $route, public $p ) {} function get_route() { return $this->route; } function get_param( $k ) { return $this->p[ $k ] ?? null; } }
require __DIR__ . '/../inc/bilingual-form.php';
$hooked = static fn( $h ) => array_column( $GLOBALS['hooks'][ $h ] ?? array(), 1, 0 );

echo "Group: the form's own words\n";
$form = array(
	'fields'        => array(
		array( 'id' => 'intent', 'type' => 'select', 'label' => 'What is this about?', 'placeholder' => 'Choose one', 'required' => true, 'prefill' => 'query:topic', 'choices' => array( array( 'label' => 'Business consulting', 'value' => 'Consulting' ), array( 'label' => 'Panacea Studio', 'value' => 'Panacea' ) ) ),
		array( 'id' => 'music_stage', 'label' => "Stage it's at", 'logic' => array( 'rules' => array( array( 'field' => 'intent', 'value' => 'Music' ) ) ) ),
		array( 'id' => 'new', 'label' => 'A label added later' ),
	),
	'settings'      => array( 'submitLabel' => 'Send', 'spam' => array( 'honeypot' => true ) ),
	'notifications' => array( array( 'subject' => 'Send', 'name' => 'Message' ) ),
);
$es = sn_lang_form_schema( $form );
ok( '¿De qué se trata?' === $es['fields'][0]['label'] && 'Elegí una opción' === $es['fields'][0]['placeholder'] && 'Consultoría de negocios' === $es['fields'][0]['choices'][0]['label'] && 'Enviar' === $es['settings']['submitLabel'], 'labels, placeholder, choices and button are in Spanish' );
ok( 'Panacea Studio' === $es['fields'][0]['choices'][1]['label'] && 'A label added later' === $es['fields'][2]['label'], 'a text without a translation shows as it is' );
$strip = static function ( $f ) { foreach ( $f['fields'] as &$x ) { unset( $x['label'], $x['placeholder'] ); foreach ( $x['choices'] ?? array() as $i => $c ) { unset( $x['choices'][ $i ]['label'] ); } } unset( $f['settings']['submitLabel'] ); return $f; };
ok( $strip( $form ) === $strip( $es ), 'ids, values, rules, prefill, spam settings and mail are the same' );

echo "\nGroup: when it speaks\n";
ok( ! $hooked( 'gettext_allterrain-forms' ) && ! $hooked( 'alltfo_normalize_schema' ), 'nothing on load' );
ok( 5 === $hooked( 'wp' )['sn_lang_form_page'], 'the page: before the forms plugin handles a form on wp at 10' );
$GLOBALS['lang'] = 'en'; sn_lang_form_page(); sn_lang_form_draw();
ok( ! $hooked( 'gettext_allterrain-forms' ) && ! $hooked( 'alltfo_normalize_schema' ) && '' === $GLOBALS['inline'], 'an English page: nothing' );
sn_lang_form_rest( null, array(), new Req( '/allterrain-forms/v1/submit', array() ) );
sn_lang_form_rest( null, array(), new Req( '/allterrain-forms/v1/submit', array( SN_LANG_FORM_FIELD => array( 'es' ) ) ) );
sn_lang_form_rest( null, array(), new Req( '/wp/v2/posts', array( SN_LANG_FORM_FIELD => 'es' ) ) );
ok( ! $hooked( 'gettext_allterrain-forms' ), 'a form from an English page, an odd value and another route: English' );
ok( 'kept' === sn_lang_form_rest( 'kept', array(), new Req( '/allterrain-forms/v1/submit', array( SN_LANG_FORM_FIELD => 'es' ) ) ) && $hooked( 'gettext_allterrain-forms' ), 'a form from a Spanish page: Spanish, and the request goes on as it came' );
ok( ! $hooked( 'alltfo_normalize_schema' ), 'the form is still checked, stored and mailed in its own words' );
$GLOBALS['lang'] = 'es'; $GLOBALS['hooks'] = array(); sn_lang_form_page();
ok( $hooked( 'gettext_allterrain-forms' ) && ! $hooked( 'alltfo_normalize_schema' ), 'a Spanish page handling a form without JavaScript: the same' );
sn_lang_form_draw();
ok( $hooked( 'alltfo_normalize_schema' ) && $hooked( 'alltfo_rendered_form' ), 'and in Spanish as it is drawn' );
ok( 'allterrain-forms-config|Object.assign( window.allTerrainForms.i18n, {"required":"Completá este campo.","submitted":"Enviado."} );' === $GLOBALS['inline'], 'the browser gets the words that have a translation' );
ok( '<form><input type="hidden" name="sn_form_lang" value="es"></form>' === sn_lang_form_mark( '<form></form>' ), 'the form carries its language' );

echo "\nGroup: after sending\n";
$sent = '<p>Sent. I read everything that lands in these inboxes; replies come from the same address.</p>';
ok( 0 === strpos( sn_lang_form_confirmation( array( 'message' => $sent, 'url' => '' ) )['message'], '<p>Enviado.' ), 'the message' );
ok( 'https://x.test/contacto/personal/' === sn_lang_form_confirmation( array( 'message' => '', 'url' => 'https://x.test/contact/personal/' ) )['url'], 'a page: the Spanish one' );
ok( 'https://other.test/' === sn_lang_form_confirmation( array( 'url' => 'https://other.test/' ) )['url'], 'another site: as set' );
ok( 'My own words' === sn_lang_form_confirmation( array( 'message' => 'My own words' ) )['message'], 'a message without a translation: as set' );

echo "\nGroup: the words\n";
$words = array_merge( sn_lang_form_owner_strings(), sn_lang_form_plugin_strings() );
ok( 'Paper o argumento al que te referís' === $words["Paper or argument you're engaging"] && 'Citar o usar como base la investigación sobre la Firma de Origen' === $words['Citing or building on the provenance research'] && 1 === count( preg_grep( '~^<p>Si buscás un consejo, mentoría, una colaboración, una charla para sacarte dudas, un café, que te presente a alguien o una devolución sobre un proyecto, leé <a href="/contact/personal/">la página siguiente</a> antes de escribir\.</p>$~u', $words ) ), 'the three texts the owner read and approved' );
ok( ! preg_grep( '~—|\b(?:tú|puedes|debes|introduce|selecciona|vosotros)\b~iu', $words ), 'voseo, no em dash' );
ok( ! array_filter( $words, static fn( $es, $en ) => array_diff( array_unique( ( preg_match_all( '~%(?:\d\$)?[ds]~', $es, $m ) ? $m[0] : array() ) ), ( preg_match_all( '~%(?:\d\$)?[ds]~', $en, $n ) ? $n[0] : array() ) ), ARRAY_FILTER_USE_BOTH ), 'no placeholder the English lacks' );
ok( 'Hay %d dato para corregir:' === sn_lang_form_ngettext( 'x', 'There is %d thing to fix:', 'There are %d things to fix:', 1 ) && 'Hay %d datos para corregir:' === sn_lang_form_ngettext( 'x', 'There is %d thing to fix:', 'There are %d things to fix:', 3 ), 'one and many' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
