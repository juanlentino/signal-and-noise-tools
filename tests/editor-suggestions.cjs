// "Suggest keywords" and "Suggest links" in the Signal & Noise panel of the block
// editor: the real panel (assets/post-settings-panel.js) and the real suggestions
// (assets/editor-suggestions.js) under a fake wp. Run through tests/node-suites.php.
'use strict';
const path = require( 'path' );
let pass = 0, fail = 0;
const ok = ( cond, label ) => { cond ? pass++ : fail++; console.log( ( cond ? '  ok  - ' : '  FAIL - ' ) + label ); };

const box = { calls: [], answer: null, meta: {}, saves: 0, status: 'publish', password: '', isNew: false, render: null, copied: null, type: 'post' };
const states = {}; let at = '', slot = 0;
const el = ( type, props, ...children ) => ( { type, props: props || {}, children } );
// Draws function components with their own state, keyed by their place in the tree.
const draw = ( n, key ) => {
	if ( Array.isArray( n ) ) { return n.map( ( c, i ) => draw( c, key + '/' + ( ( c && c.props && c.props.key ) || i ) ) ); }
	if ( ! n || ! n.type ) { return n; }
	if ( 'function' === typeof n.type ) {
		at = key; slot = 0;
		return draw( n.type( Object.assign( {}, n.props, { children: n.children } ) ), key + '>' );
	}
	return { type: n.type, props: n.props, children: draw( n.children, key ) };
};
const flat = ( n, out = [] ) => { if ( Array.isArray( n ) ) { n.forEach( ( c ) => flat( c, out ) ); } else if ( n && n.type ) { out.push( n ); flat( n.children, out ); } return out; };
const text = ( n ) => Array.isArray( n ) ? n.map( text ).join( '' ) : ( n && n.type ? text( n.children ) : ( null === n || undefined === n || false === n ? '' : String( n ) ) );
const editor = {
	getCurrentPostType: () => box.type, getCurrentPostId: () => 7, getEditedPostAttribute: () => 'T', getPermalink: () => '/t',
	isEditedPostNew: () => box.isNew, getCurrentPostAttribute: ( k ) => ( { status: box.status, password: box.password } )[ k ],
};
Object.defineProperty( globalThis, 'navigator', { configurable: true, value: { clipboard: { writeText: ( v ) => { box.copied = v; return box.refuse ? Promise.reject( new Error( 'no' ) ) : Promise.resolve(); } } } } );
global.window = {
	sntAbilityRun: ( slug, input ) => { box.calls.push( [ slug, input ] ); return box.answer(); },
	wp: {
		plugins: { registerPlugin: ( name, def ) => { box.render = def.render; } },
		editor: { PluginDocumentSettingPanel: 'Panel' },
		element: { createElement: el, useState: ( v ) => { const k = at + '#' + slot++; if ( ! ( k in states ) ) { states[ k ] = v; } return [ states[ k ], ( n ) => { states[ k ] = n; } ]; } },
		data: { useSelect: ( fn ) => fn( () => editor ), select: () => editor },
		coreData: { useEntityProp: () => [ box.meta, ( next ) => { box.saves++; box.meta = next; } ] },
		components: { Button: 'Button', CheckboxControl: 'Checkbox', SelectControl: 'Select', TextControl: 'Text', TextareaControl: 'Textarea', ExternalLink: 'ExternalLink' },
		htmlEntities: { decodeEntities: ( s ) => s.replace( /&amp;/g, '&' ) },
		i18n: { __: ( s ) => s, _n: ( a, b, n ) => ( 1 === n ? a : b ), sprintf: ( s, ...v ) => { let i = 0; return s.replace( /%(?:\d+\$)?[sd]/g, () => v[ i++ ] ); } },
	},
};
const load = ( f ) => { const p = path.join( __dirname, '../assets/', f ); delete require.cache[ p ]; require( p ); };
load( 'editor-suggestions.js' );
load( 'post-settings-panel.js' );

const tree = () => flat( draw( el( box.render ), 'root' ) );
const button = ( label ) => tree().find( ( n ) => 'Button' === n.type && label === text( n ) );
const status = ( about ) => { const s = tree().filter( ( n ) => 'status' === n.props.role ); return s.length ? text( s[ 'links' === about ? 1 : 0 ] ) : 'no live region'; };
const rest = () => new Promise( ( r ) => setTimeout( r, 0 ) );
const press = async ( label, answer ) => { box.answer = answer; button( label ).props.onClick(); await rest(); };
const give = ( candidates ) => () => Promise.resolve( { ok: true, candidates } );

( async () => {
	const first = tree();
	const field = first.find( ( n ) => 'snt-post-settings-field' === n.props.className && flat( n.children ).some( ( c ) => 'Focus keyword' === c.props.label ) );
	ok( field && text( field ).includes( 'Suggest keywords' ), '"Suggest keywords" stands under the focus keyword field' );
	ok( !! button( 'Suggest links' ), '"Suggest links" is in the panel' );
	ok( 2 === first.filter( ( n ) => 'status' === n.props.role ).length, 'each has a live region, there before the first press' );
	ok( 0 === box.calls.length, 'drawing the panel asks nothing: only a press runs an ability' );

	box.answer = () => new Promise( () => {} );
	button( 'Suggest keywords' ).props.onClick();
	const busy = button( 'Suggest keywords' ).props;
	ok( busy.isBusy && busy.disabled && busy.accessibleWhenDisabled, 'while it works the button is off and keeps the keyboard focus' );
	ok( /^Looking/.test( status() ), 'and the live region says so' );
	ok( 'keyword-candidates' === box.calls[ 0 ][ 0 ] && 7 === box.calls[ 0 ][ 1 ].post_id, 'it asks keyword-candidates for this post' );

	await press( 'Suggest keywords', give( [ { term: 'music provenance', weight: 1.2 }, { term: 'ledger', weight: 0.4 } ] ) );
	ok( !! button( 'music provenance' ) && !! button( 'ledger' ) && /^2 suggestions from the saved text/.test( status() ), 'the keywords are buttons, and the live region gives the count and the source' );
	ok( 0 === box.saves, 'nothing is written before one is chosen' );
	button( 'music provenance' ).props.onClick();
	ok( 'music provenance' === box.meta._sn_focus_keyword && 1 === box.saves, 'a chosen keyword goes into the focus keyword of the post being edited' );
	ok( /music provenance.*Save the post to keep it/.test( status() ), 'and the live region says it still has to be saved' );

	await press( 'Suggest keywords', () => Promise.reject( { code: 'x', message: 'You are offline.' } ) );
	ok( /^Could not get suggestions\. You are offline\./.test( status() ) && ! button( 'ledger' ), 'an error says what happened, and the old list is gone' );
	await press( 'Suggest keywords', give( [] ) );
	ok( /no words to suggest/.test( status() ), 'an empty answer is said in words' );
	await press( 'Suggest keywords', () => Promise.resolve( { ok: true } ) );
	ok( /^Could not get suggestions\.\s*$/.test( status() ), 'an answer without a list is an error, not an empty list' );

	const asked = box.calls.length;
	box.isNew = true;
	await press( 'Suggest links', give( [] ) );
	ok( asked === box.calls.length && /Save the post first/.test( status( 'links' ) ), 'a post that was never saved asks nothing and says to save first' );
	box.isNew = false;

	await press( 'Suggest links', give( [ { title: 'Bread &amp; salt', url: 'https://example.test/notes/bread/', score: 0.416, shared_tags: [ 'food', 'R&amp;D' ] }, { title: '', url: 'https://example.test/notes/x/', score: 0.2, shared_tags: [] } ] ) );
	const all = tree(); const links = all.filter( ( n ) => 'ExternalLink' === n.type );
	ok( 'link-candidates' === box.calls[ box.calls.length - 1 ][ 0 ] && 2 === links.length && 'Bread & salt' === text( links[ 0 ] ) && 'https://example.test/notes/bread/' === links[ 0 ].props.href, 'each link shows the note and opens its address' );
	ok( 'https://example.test/notes/x/' === text( links[ 1 ] ), 'a note without a title is named by its address' );
	const said = all.map( text ).join( '\n' );
	ok( said.includes( 'Shared tags: food, R&D. Score 0.42.' ) && said.includes( 'Similar in text or links. Score 0.20.' ), 'and says why it is suggested' );
	const copy = all.find( ( n ) => 'Button' === n.type && 'Copy link: Bread & salt' === n.props[ 'aria-label' ] );
	ok( copy && 'Copy link' === text( copy ), 'its copy button is named after the note' );
	copy.props.onClick(); await rest();
	ok( 'https://example.test/notes/bread/' === box.copied, 'and copies the address' );
	ok( /Copied the link to .*Bread & salt/.test( status( 'links' ) ) && 1 === box.saves, 'copying is announced and changes nothing in the post' );
	box.refuse = true; copy.props.onClick(); await rest();
	ok( /did not allow the copy/.test( status( 'links' ) ) && 2 === tree().filter( ( n ) => 'ExternalLink' === n.type ).length, 'a refused copy is said, and the links stay' );

	await press( 'Suggest links', give( [] ) );
	ok( /already linked/.test( status( 'links' ) ) && /no other note is close to this one/.test( status( 'links' ) ), 'published, nothing to add: said in words, a note without any related note too' );
	box.status = 'draft';
	await press( 'Suggest links', give( [] ) );
	ok( /only for published notes/.test( status( 'links' ) ), 'a draft is told links come after publishing, not that all are linked' );
	box.status = 'publish'; box.password = 'x';
	await press( 'Suggest links', give( [] ) );
	ok( /only for published notes without a password/.test( status( 'links' ) ), 'so is a note with a password' );
	await press( 'Suggest links', () => Promise.reject( { code: 'snt_ml_not_built', message: 'ML artifacts' } ) );
	ok( /not ready yet/.test( status( 'links' ) ) && ! /ML/.test( status( 'links' ) ), 'an index that is not built yet is its own answer' );

	console.log( '\nResult: ' + pass + ' passed, ' + fail + ' failed.' );
	process.exit( fail ? 1 : 0 );
} )().catch( ( e ) => { console.log( e ); process.exit( 1 ); } );
