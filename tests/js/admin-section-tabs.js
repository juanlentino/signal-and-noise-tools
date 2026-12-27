// Runs assets/admin.js over a fake Settings > General: argv[2] is the address's
// fragment, argv[3] the section the server marked open. Prints, on load and
// after a click on SEO Copy, [ the section shown, the section the form names ].
// Used by tests/section-after-save.php.
'use strict';
const path = require( 'path' );
const [ , , hash, marked ] = process.argv;
const ids = [ 'identity', 'social', 'open-graph', 'seo-copy' ];
const fields = [];
const form = { appendChild: ( f ) => fields.push( f ), querySelector: ( s ) => ( 'input[name="sn_section"]' === s ? fields[ 0 ] || null : null ), querySelectorAll: () => [], addEventListener() {} };
const el = ( more ) => ( { attrs: {}, on: {}, hidden: false, setAttribute( k, v ) { this.attrs[ k ] = v; }, getAttribute( k ) { return this.attrs[ k ]; }, addEventListener( t, f ) { this.on[ t ] = f; }, focus() {}, ...more } );
const panels = ids.map( ( id ) => el( { id: 'sn-sec-' + id, closest: () => form } ) );
const tabs = ids.map( ( id ) => el( { attrs: { href: '#sn-sec-' + id }, classList: { on: id === marked, toggle( c, v ) { this.on = v; }, contains() { return this.on; } } } ) );
const nav = el( { querySelectorAll: () => tabs } );
let ready;
global.window = { location: { hash } };
global.document = {
	addEventListener: ( t, f ) => { ready = ready || ( 'DOMContentLoaded' === t ? f : null ); },
	querySelector: ( s ) => ( '.sn-section-tabs' === s ? nav : null ),
	getElementById: ( id ) => panels.find( ( p ) => p.id === id ) || null,
	createElement: () => ( {} ),
};
require( path.join( __dirname, '../../assets/admin.js' ) );
ready();
const now = () => [ panels.filter( ( p ) => ! p.hidden ).map( ( p ) => p.id.slice( 7 ) ).join(), fields.length ? fields[ 0 ].value : null ];
const opened = now();
tabs[ 3 ].on.click( { preventDefault() {} } );
process.stdout.write( JSON.stringify( { opened, picked: now(), fields: fields.length } ) );
