// The change-label step in Node: the pure decisions (assets/editor-change-label-logic.js)
// and the real panel script (assets/editor-change-label.js) wired to a fake wp.
// Run through tests/editor-change-label-logic.php.
'use strict';
const path = require( 'path' );
let pass = 0, fail = 0;
const ok = ( cond, label ) => { cond ? pass++ : fail++; console.log( ( cond ? '  ok  - ' : '  FAIL - ' ) + label ); };
const logic = require( path.join( __dirname, '../assets/editor-change-label-logic.js' ) );

const edits = { id: 7, content: 'x' };
ok( 'ask' === logic.tagEdits( edits, {}, '' ).sn_change_label && ! ( 'sn_change_label' in edits ), 'a save asks to be checked, and the edits object is not mutated' );
ok( 'copy' === logic.tagEdits( edits, {}, 'copy' ).sn_change_label, 'a waiting choice rides the save in place of the request' );
ok( edits === logic.tagEdits( edits, { isAutosave: true }, '' ) && edits === logic.tagEdits( edits, { isPreview: true }, 'copy' ), 'autosaves and previews are left alone' );
ok( edits === logic.failOpen( () => { throw new Error( 'bug' ); } )( edits, {} ), 'a throwing filter fails open: the edits pass untouched, so the save is never blocked' );
ok( edits === logic.failOpen( () => undefined )( edits, {} ), 'a filter that returns nothing fails open too' );
ok( null === logic.holdFrom( { code: 'rest_forbidden', data: { status: 403 } } ) && null === logic.holdFrom( null ), 'any other failed request is not a hold' );
const hold = logic.holdFrom( { code: 'sn_change_label_needed', data: { removed: [ 'a' ], added: [ 'b' ], blocked: [ 'copy' ], title_changed: false, labels: { reading_aid: 'reading aid', correction: 'correction', copy: 'copy edit', claim: 'claim changed' } } } );
ok( hold && 'a' === hold.removed[ 0 ] && 'b' === hold.added[ 0 ] && false === hold.titleChanged, 'the server\'s hold is read into the panel\'s shape' );
const offered = logic.choices( hold, 'No label' ).map( ( o ) => o.value );
ok( 'unclassified,reading_aid,correction,claim' === offered.join( ',' ), 'the panel offers "No label" first and leaves out a label the save cannot carry' );
ok( 'Reading aid' === logic.choices( hold, 'No label' )[ 1 ].label, 'labels read with a capital' );

// The real panel script against a fake wp.
const seen = { filter: null, middleware: null, render: null, saved: 0, removed: [], notices: [], tick: null };
const flat = ( n, out = [] ) => { if ( Array.isArray( n ) ) { n.forEach( ( c ) => flat( c, out ) ); } else if ( n && n.type ) { out.push( n ); flat( n.children, out ); } return out; };
global.window = {
	sntChangeLabelLogic: logic,
	wp: {
		hooks: { addFilter: ( name, ns, fn ) => { if ( 'editor.preSavePost' === name ) { seen.filter = fn; } } },
		apiFetch: { use: ( fn ) => { seen.middleware = fn; } },
		plugins: { registerPlugin: ( name, def ) => { seen.render = def.render; } },
		components: { Modal: 'Modal', RadioControl: 'RadioControl', Button: 'Button', Flex: 'Flex' },
		i18n: { __: ( s ) => s },
		element: { createElement: ( type, props, ...children ) => ( { type, props: props || {}, children } ), useState: ( v ) => [ v, () => {} ], useEffect: () => {} },
		data: { subscribe: ( fn ) => { seen.tick = fn; }, select: () => ( { getNotices: () => seen.notices } ), dispatch: ( store ) => ( 'core/notices' === store ? { removeNotice: ( id ) => seen.removed.push( id ) } : { savePost: () => { seen.saved++; } } ) },
	},
};
require( path.join( __dirname, '../assets/editor-change-label.js' ) );
ok( seen.filter && seen.middleware && seen.render, 'the panel hooks core\'s pre-save filter, adds one api-fetch middleware and registers one editor plugin' );
ok( 'ask' === seen.filter( edits, {} ).sn_change_label, 'the first save asks' );
ok( null === seen.render(), 'no panel shows while nothing is held' );
const heldError = { code: 'sn_change_label_needed', data: { removed: [ 'old line' ], added: [ 'new line' ], blocked: [], title_changed: false, labels: { copy: 'copy edit' } } };
( async () => {
	let rethrown = null;
	await seen.middleware( {}, () => Promise.reject( heldError ) ).catch( ( e ) => { rethrown = e; } );
	ok( heldError === rethrown, 'the held request still fails for core, so core does not report a save that did not happen' );
	let other = null;
	await seen.middleware( {}, () => Promise.reject( { code: 'x' } ) ).catch( ( e ) => { other = e; } );
	seen.notices = [ { id: 'other', status: 'error' }, { id: 'editor-save', status: 'success' } ]; seen.tick();
	ok( 0 === seen.removed.length, 'another notice, or a save notice that is not an error, is left alone' );
	seen.notices = [ { id: 'editor-save', status: 'error' } ]; seen.tick(); seen.tick();
	ok( 1 === seen.removed.length && 'editor-save' === seen.removed[ 0 ], 'core\'s "Updating failed" notice for the held save is taken down, once' );
	seen.removed.length = 0; seen.tick();
	ok( 0 === seen.removed.length, 'and a later save failure that is not a hold keeps its notice' );
	seen.notices = [];
	const tree = flat( seen.render() );
	const modal = tree.find( ( n ) => 'Modal' === n.type );
	const radio = tree.find( ( n ) => 'RadioControl' === n.type );
	const save = tree.find( ( n ) => 'Button' === n.type && 'primary' === n.props.variant );
	ok( modal && 'Label this change' === modal.props.title && tree.some( ( n ) => 'li' === n.type && 'new line' === n.children[ 0 ] ), 'the hold opens a titled dialog that lists the changed lines' );
	ok( radio && 'Kind of change' === radio.props.label && 'unclassified' === radio.props.selected, 'with a labeled radio group that starts on "No label"' );
	radio.props.onChange( 'copy' );
	save.props.onClick();
	ok( 1 === seen.saved && 'editor-save' === seen.removed[ 0 ] && null === seen.render(), 'Save closes the dialog, clears the "not saved" notice and saves again' );
	ok( 'copy' === seen.filter( edits, {} ).sn_change_label, 'that save carries the chosen label' );
	ok( 'ask' === seen.filter( edits, {} ).sn_change_label, 'and the save after it asks again: a choice is used once' );
	await seen.middleware( {}, () => Promise.reject( heldError ) ).catch( () => {} );
	flat( seen.render() ).find( ( n ) => 'Modal' === n.type ).props.onRequestClose();
	ok( 1 === seen.saved && null === seen.render() && 'ask' === seen.filter( edits, {} ).sn_change_label, 'Cancel (or Escape) closes the dialog and saves nothing' );
	seen.removed.length = 0; seen.notices = [ { id: 'editor-save', status: 'error' } ]; seen.tick(); seen.notices = [];
	ok( 0 === seen.removed.length, 'after Cancel the hold is over: a save failure that follows keeps its notice' );
	seen.filter( edits, {} );
	await seen.middleware( {}, () => Promise.reject( heldError ) ).catch( () => {} );
	const t2 = flat( seen.render() );
	t2.find( ( n ) => 'RadioControl' === n.type ).props.onChange( 'claim' );
	t2.find( ( n ) => 'Button' === n.type && 'primary' === n.props.variant ).props.onClick();
	ok( undefined === seen.filter( edits, { isAutosave: true } ).sn_change_label && 'claim' === seen.filter( edits, {} ).sn_change_label, 'an autosave that fires first does not use up the choice' );
	await seen.middleware( {}, () => Promise.reject( { code: 'sn_change_label_needed', data: { removed: [], added: [], blocked: [], title_changed: false, labels: {} } } ) ).catch( () => {} );
	ok( flat( seen.render() ).some( ( n ) => 'p' === n.type && /different order or number/.test( String( n.children[ 0 ] ) ) ), 'a hold with no lines to list says the order or number of lines changes' );
	await seen.middleware( {}, () => Promise.reject( { code: 'sn_change_label_needed', data: { removed: [], added: [ 'x' ], blocked: [], title_changed: false, labels: {}, style: [ { mark: 'em_dash', label: 'Em dash', count: 2, detail: '' }, { mark: 'not_american', label: 'Spelling that is not American', count: 1, detail: 'colour' }, { label: '', count: 3 }, { label: 'Hedge cluster', count: 0 }, null ] } } ) ).catch( () => {} );
	const t3 = flat( seen.render() );
	const items = t3.filter( ( n ) => 'li' === n.type ).map( ( n ) => n.children[ 0 ] );
	ok( t3.some( ( n ) => 'h3' === n.type && 'Style marks in the added lines' === n.children[ 0 ] ) && items.includes( 'Em dash: 2' ) && items.includes( 'Spelling that is not American: 1 (colour)' ) && 3 === items.length, 'style marks are listed under their own heading as plain text, and a mark with no label or a zero count is dropped' );
	ok( 0 === logic.holdFrom( heldError ).style.length, 'a hold with no style marks shows no such section' );
	console.log( `\nResult: ${ pass } passed, ${ fail } failed.` );
	process.exit( fail ? 1 : 0 );
} )();
