/**
 * Runs assets/command-palette.js against stand-ins for core's packages, then
 * runs every command it registered. Prints JSON: the commands (name, label),
 * the requests made while loading, and the abilities the commands asked for.
 *
 * Usage: node tests/js/command-palette-commands.js
 */
const fs = require( 'fs' );
const path = require( 'path' );

const commands = [];
const requests = [];
const runs = [];
const element = () => ( { style: {}, classList: {}, setAttribute() {}, appendChild() {}, addEventListener() {}, insertBefore() {} } );

global.document = { createElement: element, querySelector: () => null, getElementById: element };
global.window = {
	document: global.document,
	location: { assign() {} },
	setTimeout() {},
	sntAbilityRun: ( name, input ) => {
		runs.push( [ name, input ] );
		return Promise.resolve( {} );
	},
	wp: {
		commands: {},
		data: { dispatch: () => ( { registerCommand: ( c ) => commands.push( c ) } ) },
		i18n: { __: ( s ) => s },
		element: { createElement: () => ( {} ) },
		apiFetch: ( o ) => {
			requests.push( o.path );
			return Promise.resolve( [] );
		},
	},
};

( 0, eval )( fs.readFileSync( path.join( __dirname, '../../assets/command-palette.js' ), 'utf8' ) );

let closed = 0;
commands.forEach( ( c ) => c.callback( { close: () => closed++ } ) );
process.stdout.write( JSON.stringify( { commands: commands.map( ( c ) => [ c.name, c.label ] ), requests, runs, closed } ) );
