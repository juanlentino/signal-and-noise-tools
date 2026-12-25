// Runs the classic Provenance poller (assets/provenance-admin.js) once
// against a fake DOM and prints JSON: rows, the Commits rows it paints
// ([{ text, cls }]), and timers, each interval it sets with the number of
// checks one tick sends ([[ ms, checks ]]). argv[2] is {attrs, payload,
// error}: the tbody's data-* attributes and the /status answer or refusal.
// Used by tests/os-leaf-tools-provenance.php.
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
let checks = 0;
global.window = { wp: { apiFetch: () => { checks++; return input.error ? Promise.reject( input.error ) : Promise.resolve( input.payload ); } } };
global.fetch = () => Promise.resolve( { ok: false, status: 403 } );
const timers = [];
global.setInterval = ( tick, ms ) => timers.push( { tick, ms } ); // recorded, never run by a clock.
require( path.join( __dirname, '../../assets/provenance-admin.js' ) );
setImmediate( () => {
	const rows = live.children.map( ( tr ) => ( { text: tr.textContent, cls: ( tr.children[ 0 ] || {} ).className || '' } ) );
	const ticks = timers.map( ( t ) => {
		const before = checks;
		t.tick();
		return [ t.ms, checks - before ];
	} );
	process.stdout.write( JSON.stringify( { rows, timers: ticks } ) );
} );
