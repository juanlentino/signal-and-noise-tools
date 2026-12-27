// Runs assets/os-host.js over a small fake of a window: two tabs, a leaf, the
// kit's strips, one scroller. morph() models what the runtime does to a live
// node on a repaint (attributes the server did not paint are removed) and the
// kit strips stamp themselves only when `value` is assigned, as the components
// do. Prints one JSON object of readings for tests/os-host-screen.php.
'use strict';
const path = require( 'path' );
const SEL = /^([a-z-]+)?((?:\.[\w-]+)*)((?:\[[^\]]+\])*)(?::not\(\[([\w-]+)\]\))?$/i;
class El {
	constructor( tag, attrs = {}, kids = [] ) {
		this.nodeName = tag.toUpperCase(); this.nodeType = 1; this.attrs = {}; this.kids = []; this.parentElement = null; this.scrollTop = 0;
		Object.entries( attrs ).forEach( ( [ k, v ] ) => this.setAttribute( k, v ) );
		kids.forEach( ( k ) => { this.kids.push( k ); k.parentElement = this; } );
	}
	get id() { return this.attrs.id || ''; }
	get hidden() { return 'hidden' in this.attrs; }
	set hidden( on ) { this.toggleAttribute( 'hidden', on ); }
	get textContent() { return this.attrs.text || this.kids.map( ( k ) => k.textContent ).join( '' ); }
	getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; }
	hasAttribute( k ) { return k in this.attrs; }
	setAttribute( k, v ) { this.attrs[ k ] = String( v ); }
	removeAttribute( k ) { delete this.attrs[ k ]; }
	toggleAttribute( k, on ) { if ( on ) { this.attrs[ k ] = ''; } else { delete this.attrs[ k ]; } }
	all() { return this.kids.flatMap( ( k ) => [ k, ...k.all() ] ); }
	one( sel ) {
		const [ , tag, cls, attrs, not ] = SEL.exec( sel );
		return ( ! tag || tag.toUpperCase() === this.nodeName )
			&& cls.split( '.' ).filter( Boolean ).every( ( c ) => ( this.attrs.class || '' ).split( ' ' ).includes( c ) )
			&& ( attrs.match( /[\w-]+(?:="[^"]*")?(?=\])/g ) || [] ).every( ( a ) => { const [ k, v ] = a.split( '=' ); return this.hasAttribute( k ) && ( undefined === v || this.attrs[ k ] === v.slice( 1, -1 ) ); } )
			&& ( ! not || ! this.hasAttribute( not ) );
	}
	matches( list ) {
		return list.split( ',' ).some( ( s ) => {
			const parts = s.trim().split( /\s+(?![^[]*\])/ );
			if ( ! this.one( parts.pop() ) ) { return false; }
			if ( ! parts.length ) { return true; }
			if ( '>' === parts[ parts.length - 1 ] ) { parts.pop(); return !! this.parentElement && this.parentElement.matches( parts.join( ' ' ) ); }
			for ( let p = this.parentElement; p; p = p.parentElement ) { if ( p.matches( parts.join( ' ' ) ) ) { return true; } }
			return false;
		} );
	}
	closest( s ) { for ( let p = this; p; p = p.parentElement ) { if ( p.matches( s ) ) { return p; } } return null; }
	querySelectorAll( s ) { return this.all().filter( ( k ) => k.matches( s ) ); }
	querySelector( s ) { return this.querySelectorAll( s )[ 0 ] || null; }
	scrollIntoView() { landed.push( this.id ); }
}
/** A kit strip: assigning `value` marks the open entry, and says nothing. */
class Strip extends El {
	get value() { return this.getAttribute( 'value' ); }
	set value( v ) {
		this.setAttribute( 'value', v );
		this.setAttribute( 'data-stamped', '' );
		this.kids.forEach( ( k ) => { k.setAttribute( 'aria-checked', String( k.attrs.value === v ) ); k.setAttribute( 'tabindex', k.attrs.value === v ? '0' : '-1' ); } );
	}
}
class Entry extends El {
	get value() { return this.getAttribute( 'value' ); }
	set value( v ) { this.setAttribute( 'value', v ); this.setAttribute( 'role', 'radio' ); }
}
const landed = [];
const listeners = {};
global.document = { activeElement: null, addEventListener( t, f ) { ( listeners[ t ] = listeners[ t ] || [] ).push( f ); }, dispatchEvent() {}, createElement: ( t ) => new El( t ) };
global.window = { setTimeout: ( f ) => f(), requestAnimationFrame: ( f ) => f() };
global.CustomEvent = class {};
require( path.join( __dirname, '../../assets/os-host.js' ) );
const fire = ( type, target, detail ) => ( listeners[ type ] || [] ).forEach( ( f ) => f( { type, target, detail } ) );

const entry = ( v ) => new Entry( 'os-segment', { value: v } );
const bar = new Strip( 'os-segmented', { value: 'general', 'os-bind': 'sub' }, [ entry( 'general' ), entry( 'analytics' ) ] );
const strip = new Strip( 'os-tabs', { value: 'identity', class: 'snt-subtabs' }, [ entry( 'identity' ), entry( 'social' ) ] );
const early = new El( 'os-segmented', { value: 'a' } ); // painted, its component not loaded yet
const saved = new El( 'os-notice', { tone: 'success', text: 'Identity settings saved.' } );
const own = new El( 'os-notice', { tone: 'warning', text: 'A line the leaf paints.', 'not-dismissible': '' } );
const leaf = new El( 'div', { class: 'snt-leaf', 'data-snt-leaf': 'general' }, [ strip, early, own, new El( 'section', { id: 'sn-sec-social' } ) ] );
const settings = new El( 'div', { class: 'snt-app', 'data-os-app': 'sn-dashboard', 'data-snt-tab': 'settings' }, [ new El( 'os-app-frame', {}, [ bar, saved, leaf ] ) ] );
const ai = new El( 'div', { class: 'snt-app', 'data-os-app': 'sn-dashboard', 'data-snt-tab': 'ai' }, [ new El( 'os-app-frame', {}, [ new El( 'div', { class: 'snt-leaf', 'data-snt-leaf': 'models-budget' } ) ] ) ] );
const panes = { settings: new El( 'div', {}, [ settings ] ), ai: new El( 'div', { hidden: '' }, [ ai ] ) };
const body = new El( 'div', { class: 'os-window__body' }, Object.values( panes ) );
const win = new El( 'div', { class: 'os-window' }, [ body ] );
const desk = new El( 'div', { class: 'desk' }, [ win ] );

const PAINTED = { 'OS-SEGMENTED': [ 'value', 'os-bind' ], 'OS-TABS': [ 'value', 'class' ], 'OS-SEGMENT': [ 'value' ], 'OS-NOTICE': [ 'tone', 'text', 'not-dismissible' ] };
/** Repaint Settings: `sub` and `section` as the server paints them, then the runtime's word for it. */
function paint( sub, effect = {}, section = 'identity' ) {
	settings.all().forEach( ( el ) => PAINTED[ el.nodeName ] && Object.keys( el.attrs ).forEach( ( k ) => PAINTED[ el.nodeName ].includes( k ) || el.removeAttribute( k ) ) );
	bar.setAttribute( 'value', sub );
	strip.setAttribute( 'value', section );
	leaf.setAttribute( 'data-snt-leaf', sub );
	fire( 'os-app-effect', settings, { effect: { type: 'snt-paint', anchor: '', refused: false, saved: false, answered: '', ...effect } } );
}
/** The shell shows one pane, then says so on the window. */
function openTab( value ) {
	Object.keys( panes ).forEach( ( k ) => { panes[ k ].hidden = k !== value; } );
	fire( 'os-window-tab-change', win, { value } );
}
const open = ( s ) => s.kids.filter( ( k ) => 'true' === k.attrs[ 'aria-checked' ] && '0' === k.attrs.tabindex ).map( ( k ) => k.attrs.value ).join();
const out = {};

// ── The open entry of a strip, after a repaint that keeps it.
paint( 'general' );
out.bar = open( bar );
out.barRoles = bar.kids.every( ( k ) => 'radio' === k.attrs.role );
out.earlyUntouched = ! ( 'value' in early );
strip.value = 'social'; fire( 'os-tab-change', strip, { value: 'social' } );
paint( 'general', { saved: true, answered: 'sn_save_identity' } );
out.sectionAfterSave = open( strip );
paint( 'general', { refused: true, answered: 'sn_save_identity' } );
out.sectionAfterRefusal = open( strip );
paint( 'general', { anchor: 'sn-sec-identity' } );
out.sectionAfterLink = open( strip );
paint( 'general', { anchor: 'sn-sec-social' }, 'social' );
paint( 'general', { saved: true, answered: 'sn_save_identity' } );
out.linkedSectionAfterSave = open( strip );
paint( 'general' );
out.linkedSectionAfterRefresh = open( strip );
strip.value = 'social'; fire( 'os-tab-change', strip, { value: 'social' } );
paint( 'analytics' ); paint( 'general' );
out.sectionAfterVisit = open( strip );

// ── The answer to a write, when the reader opens another tab and comes back.
paint( 'general', { saved: true, answered: 'sn_save_identity' } );
out.answerShown = ! saved.hidden;
openTab( 'settings' );
out.answerStays = ! saved.hidden;
openTab( 'ai' );
out.answerLeft = saved.hidden;
out.leafNoticeStays = ! own.hidden;
openTab( 'settings' );
paint( 'general' );
out.answerStaysGone = saved.hidden;
paint( 'general', { saved: true, answered: 'sn_save_identity' } );
out.nextAnswerShown = ! saved.hidden;

// ── Where a screen starts. The window's body is the one scroller.
const from = ( y, act ) => { body.scrollTop = y; landed.length = 0; act(); return body.scrollTop; };
out.repaint = from( 900, () => paint( 'general' ) );
out.saveInPlace = from( 900, () => paint( 'general', { saved: true, answered: 'sn_save_identity' } ) );
out.newSubTab = from( 900, () => paint( 'analytics' ) );
out.linkedSubTab = from( 900, () => paint( 'general', { anchor: 'sn-sec-social' } ) );
out.linkLands = out.linkedSubTab + ' ' + landed.join();
out.newTab = from( 900, () => openTab( 'ai' ) );
out.sameTab = from( 900, () => openTab( 'ai' ) );
out.outside = from( 0, () => { desk.scrollTop = 40; openTab( 'settings' ); } ) + desk.scrollTop;

process.stdout.write( JSON.stringify( out ) );
