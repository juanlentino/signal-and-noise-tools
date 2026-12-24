// Runs the classic Provenance poller (assets/provenance-admin.js) once
// against a fake DOM and prints the Commits rows it paints as JSON:
// [{ text, cls }]. argv[2] is {attrs, payload}: the tbody's data-* attributes
// and the /status answer. Used by tests/os-leaf-tools-provenance.php.
'use strict';
const path = require( 'path' );
const input = JSON.parse( process.argv[ 2 ] );
function node( tag ) {
	return {
		tag, children: [], attrs: {}, className: '', _text: '', isConnected: true,
		get firstChild() { return this.children[ 0 ] || null; },
		setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
		getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
		hasAttribute( k ) { return k in this.attrs; },
		appendChild( c ) { this.children.push( c ); return c; },
		removeChild( c ) { this.children = this.children.filter( ( x ) => x !== c ); },
		set textContent( v ) { this._text = String( v ); this.children = []; },
		get textContent() { return this._text + this.children.map( ( c ) => c.textContent ).join( '' ); },
	};
}
const live = node( 'tbody' );
Object.keys( input.attrs ).forEach( ( k ) => live.setAttribute( k, input.attrs[ k ] ) );
global.document = { createElement: node, querySelector: () => live, addEventListener() {} };
// A page older than its nonce: a bare fetch is refused, core's apiFetch renews
// the nonce and answers (or rejects with input.error, the shape core throws).
global.window = { wp: { apiFetch: () => ( input.error ? Promise.reject( input.error ) : Promise.resolve( input.payload ) ) } };
global.fetch = () => Promise.resolve( { ok: false, status: 403 } );
global.setInterval = () => 0; // the poll at load only; no 30 s timer.
require( path.join( __dirname, '../../assets/provenance-admin.js' ) );
setImmediate( () => {
	process.stdout.write( JSON.stringify( live.children.map( ( tr ) => ( { text: tr.textContent, cls: ( tr.children[ 0 ] || {} ).className || '' } ) ) ) );
} );
