/**
 * Runs the two Jev readers of assets/pre-publish-gate.js on stored readings
 * and prints the warnings each one gives, as JSON.
 *
 * Usage: node tests/js/pre-publish-readings.cjs
 */
const fs = require( 'fs' );
const path = require( 'path' );

global.window = {
	wp: {
		plugins: { registerPlugin() {} },
		editor: { PluginPrePublishPanel: () => null },
		element: { createElement: () => null },
		data: {},
	},
};
( 0, eval )( fs.readFileSync( path.join( __dirname, '../../assets/pre-publish-gate.js' ), 'utf8' ) );

const gate = global.window.sntPrePublishGate;
const readings = { none: '', clean: '{"rows":[],"error":""}', broken: '{"rows":[{"title":"The "master" copy"}]}' };
const read = ( fn ) => Object.fromEntries( Object.entries( readings ).map( ( [ k, raw ] ) => [ k, fn( raw ) ] ) );
process.stdout.write( JSON.stringify( { collision: read( gate.collisionWarnings ), tells: read( gate.tellWarnings ) } ) );
