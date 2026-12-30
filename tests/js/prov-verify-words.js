'use strict';
// The verifier's own scripts on a page that gives them their sentences in
// another language. tests/prov-verify-words.php runs it:
//   node tests/js/prov-verify-words.js <words as JSON> <case>
// and reads what each element ends up saying. The page is a stand-in that makes
// an element the first time a script asks for it; the keys, the signatures and
// the hashes are real ones, made here.
const fs = require( 'node:fs' );
const vm = require( 'node:vm' );
const path = require( 'node:path' );
const nodeCrypto = require( 'node:crypto' );

const [ , , wordsJson = '{}', which = 'pass' ] = process.argv;
const src = ( f ) => fs.readFileSync( path.join( __dirname, '..', '..', 'assets', 'js', f ), 'utf8' );
const UID = '3fa85f64-5717-4562-b3fc-2c963f66afa6';
const ORIGIN = 'https://example.com';
const said = {}; // role => text, the last one written.
const attrs = {}; // role => { attribute: value }

class El {
	constructor( name ) { this.name = name; this.kids = []; this.own = {}; this.seen = {}; this.on = {}; this.value = ''; this.hidden = false; }
	querySelector( sel ) { return ( this.seen[ sel ] = this.seen[ sel ] || new El( this.name + ' ' + sel ) ); }
	querySelectorAll() { return []; }
	setAttribute( n, v ) { this.own[ n ] = String( v ); }
	getAttribute( n ) { return n in this.own ? this.own[ n ] : null; }
	addEventListener( type, fn ) { this.on[ type ] = fn; }
	appendChild( k ) { this.kids.push( k ); return k; }
	set textContent( s ) { this.kids = '' === String( s ) ? [] : [ String( s ) ]; }
	get textContent() { return this.kids.map( ( k ) => ( 'string' === typeof k ? k : k.textContent ) ).join( '' ); }
	/** The text with what is marked as English between { and }. */
	get read() {
		const text = this.kids.map( ( k ) => ( 'string' === typeof k ? k : ( k.read || k.textContent ) + ( k.block ? ' | ' : '' ) ) ).join( '' );
		return 'en' === this.own.lang ? '{' + text + '}' : text;
	}
}

const pair = nodeCrypto.generateKeyPairSync( 'ed25519' );
const pub = Buffer.from( pair.publicKey.export( { format: 'jwk' } ).x, 'base64url' );
const b64 = ( s ) => Buffer.from( s ).toString( 'base64' );
const sha = ( s ) => nodeCrypto.createHash( 'sha256' ).update( s ).digest( 'hex' );
const signed = ( o ) => { const text = JSON.stringify( o ); return { b64: b64( text ), hash: sha( text ), sig: nodeCrypto.sign( null, Buffer.from( text ), pair.privateKey ).toString( 'base64' ) }; };
const keys = { keys: [ { id: 'k1', status: 'active', public_key_base64: pub.toString( 'base64' ) } ] };
const note = signed( { content: 'The words of the note' } );
const txid = 'ab'.repeat( 32 );
const cred = ( more = {} ) => ( {
	issuer: 'did:web:example.com', validFrom: '2026-10-01T10:00:00Z', credentialSubject: { url: ORIGIN + '/notes/alpha/' },
	proof: { signedPayloadB64: note.b64, proofValue: note.sig },
	evidence: [ { version: 2, contentHash: 'sha256:' + note.hash, changeClass: 'correction', anchor: { status: 'confirmed', txid, block: 912345 } } ], ...more,
} );
const gone = signed( { kind: 'retraction', note_uid: UID, version: 2, retracted_at: '2026-10-05', what_was_wrong: 'the hash covered the wrong bytes', correct_value_at_retraction: { block: 912346 } } );

/** What each address answers, by the end of it; anything else is a 404. */
const answers = {
	'/did.json': { verificationMethod: [ { publicKeyJwk: { kty: 'OKP', crv: 'Ed25519', x: pub.toString( 'base64url' ) } } ] },
	'/keys.json': keys,
	'/keys/provenance-keys.json': keys,
	'/notes/alpha.json': { content_text: 'edited' === which ? 'Other words' : 'The words of the note' },
	[ '/notes/' + UID + '/v2.json' ]: { content_hash: note.hash, leaf_hash: 'cd'.repeat( 32 ), ots: { status: 'confirmed', bitcoin_txid: txid, bitcoin_block: 912345 } },
	[ '/tx/' + txid + '/status' ]: { confirmed: true, block_height: 912345 },
};
if ( 'none' !== which ) {
	answers[ '/credential/' + UID ] = cred();
	answers[ '/credential/' + UID + '?v=1' ] = cred( { evidence: [ { version: 1, anchor: { status: 'pending' } } ] } );
	answers[ '/credential/' + UID + '?v=2' ] = cred();
}
if ( 'forged' === which ) {
	answers[ '/credential/' + UID ] = cred( { proof: { signedPayloadB64: note.b64, proofValue: b64( 'x'.repeat( 64 ) ) } } );
}
if ( 'retracted' === which ) {
	answers[ '/retractions/' + UID + '/v2.json' ] = { signed_payload_b64: gone.b64, content_hash: gone.hash, signature: gone.sig, pubkey_id: 'k1' };
}
const fetch = ( url ) => {
	const hit = Object.keys( answers ).find( ( end ) => String( url ).endsWith( end ) );
	return Promise.resolve( { ok: !! hit, status: hit ? 200 : 404, json: () => Promise.resolve( answers[ hit ] ) } );
};

const root = new El( 'root' );
Object.entries( { 'data-credential-base': ORIGIN + '/credential/', 'data-did-url': ORIGIN + '/did.json', 'data-keys-url': ORIGIN + '/keys.json', 'data-ledger-base': 'https://ledger.example/', 'data-mempool-base': 'https://mempool.example/api/', 'data-note': UID } ).forEach( ( [ k, v ] ) => root.setAttribute( k, v ) );
const checks = [ 'signature', 'content-hash', 'live-match', 'anchor' ].map( ( k ) => root.querySelector( '.sn-verify-check[data-check="' + k + '"]' ) );
root.querySelectorAll = () => checks;
const ids = {};
const document = {
	body: new El( 'body' ), activeElement: null, readyState: 'interactive',
	querySelector: ( sel ) => ( '.sn-verify' === sel ? root : root.querySelector( sel ) ),
	getElementById: ( id ) => {
		if ( 'sn-verify-words-data' === id ) { return '{}' === wordsJson ? null : { textContent: wordsJson }; }
		return ( ids[ id ] = ids[ id ] || new El( id ) );
	},
	createElement: ( tag ) => { const e = new El( tag ); e.block = 'span' !== tag; return e; },
	createTextNode: ( s ) => ( { textContent: String( s ) } ),
	addEventListener() {},
};
const ctx = { console, URL, URLSearchParams, AbortController, TextDecoder, atob, fetch, document, setTimeout, clearTimeout, crypto: nodeCrypto.webcrypto, location: { href: ORIGIN + '/verificar/', origin: ORIGIN, search: '' }, addEventListener() {} };
ctx.window = ctx;
vm.createContext( ctx );
( 'nocore' === which ? [] : [ 'prov-verify-core.js' ] ).concat( 'prov-verify.js', 'prov-verify-diff.js' ).forEach( ( f ) => vm.runInContext( src( f ), ctx ) );

const settle = ( ms ) => new Promise( ( r ) => { setTimeout( r, ms ); } );
( async () => {
	await settle( 700 );
	const compare = root.querySelector( '[data-role="compare"]' );
	const form = compare.querySelector( '[data-role="compare-form"]' );
	if ( form.on.submit ) {
		ids[ 'sn-compare-uid' ].value = UID;
		ids[ 'sn-compare-a' ].value = '1';
		ids[ 'sn-compare-b' ].value = '2';
		form.on.submit( { preventDefault() {} } );
		await settle( 50 );
		said.compare = compare.querySelector( '[data-role="compare-out"]' ).read;
	}
	Object.entries( root.seen ).forEach( ( [ sel, el ] ) => {
		const name = ( sel.match( /data-(?:role|check)="([^"]+)"/ ) || [] )[ 1 ] || sel;
		if ( 'compare' !== name ) { said[ name ] = el.read; }
		attrs[ name ] = { ...el.own, hidden: el.hidden };
		Object.entries( el.seen ).forEach( ( [ sub, k ] ) => { if ( 'compare' !== name && k.read ) { said[ name + ' ' + ( sub.match( /data-role="([^"]+)"/ ) || [] )[ 1 ] ] = k.read; } } );
	} );
	attrs.other = { search: root.querySelector( '.sn-verify-foot .sn-lang-switch__seg' ).search };
	const walk = root.querySelector( '[data-role="walk-steps"]' ).kids.map( ( li ) => li.kids[ 3 ].own[ 'data-source' ] );
	console.log( JSON.stringify( { said, attrs, walk } ) );
} )();
