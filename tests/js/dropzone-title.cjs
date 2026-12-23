/**
 * Drops text files on assets/desktop-dropzone.js and reads what it posts and
 * says: the title is plain text, in the same form as the body, and the
 * notification names it as it was written. Run by tests/desktop-mode-dropzone.php.
 */
'use strict';
const assert = require( 'assert' );
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const source = fs.readFileSync( path.join( __dirname, '../../assets/desktop-dropzone.js' ), 'utf8' );

/** Drop one file; resolves with the REST request and the notification. */
async function drop( name, text ) {
	const seen = {};
	const filters = {};
	const window = {
		wp: {
			hooks: { addFilter: ( hook, ns, callback ) => { filters[ hook ] = callback; } },
			apiFetch: ( request ) => {
				seen.request = request;
				return Promise.resolve( { id: 5, title: { raw: request.data.title } } );
			},
			desktop: { notify: ( note ) => { seen.note = note; } },
		},
	};
	class FileReader {
		readAsText( file ) {
			this.result = file.text;
			this.onload();
		}
	}
	vm.runInNewContext( source, { window, FileReader, WeakSet, Promise } );
	const left = filters[ 'os.drop.files-detected' ]( [ { name, text, size: text.length, type: '' } ] );
	assert.strictEqual( left.length, 0, name + ' is claimed' );
	await new Promise( ( done ) => setImmediate( done ) );
	return { data: seen.request.data, note: seen.note };
}

( async () => {
	let got = await drop( 'a.md', '# Rock & <b>Roll</b>\n\nA <i>line</i>.' );
	assert.strictEqual( got.data.title, 'Rock &amp; &lt;b&gt;Roll&lt;/b&gt;', 'the heading is a plain-text title' );
	assert.ok( got.data.content.includes( '<p>A &lt;i&gt;line&lt;/i&gt;.</p>' ), 'the body is in the same form' );
	assert.strictEqual( got.data.status, 'draft', 'it is a draft' );
	assert.strictEqual( got.note.body, '"Rock & <b>Roll</b>" is in Notes as a draft.', 'the notification names the title as it was written' );

	got = await drop( 'my_first-note <2>.md', 'No heading here.' );
	assert.strictEqual( got.data.title, 'my first note &lt;2&gt;', 'a file with no heading is titled by its name, as plain text' );

	got = await drop( 'plain.txt', '# A plain heading\n\nText.' );
	assert.strictEqual( got.data.title, 'A plain heading', 'an ordinary heading is posted as it is' );

	console.log( 'PASS: dropzone title' );
} )().catch( ( error ) => {
	console.log( 'FAIL: ' + error.message );
	process.exit( 1 );
} );
