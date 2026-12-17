/**
 * Signal & Noise Tools: the block editor's change-label panel (2026-12-17).
 *
 * A save that changes the signed words of a published note or page is held by
 * the server (inc/editor-change-label.php) until the author picks a label.
 * This file asks for that check on every editor save, shows the panel when
 * the server holds one, and saves again with the choice. Decisions live in
 * assets/editor-change-label-logic.js.
 *
 * Built on core only: the `editor.preSavePost` filter (@wordpress/editor
 * savePost), an api-fetch middleware, and core's Modal and RadioControl, which
 * bring the focus trap, Escape to close and labeled radios.
 *
 * Fails open: if anything here is missing or throws, the save carries no
 * request and is written exactly as before.
 *
 * No JSX (classic script, as assets/pre-publish-gate.js).
 */
( function ( wp, logic ) {
	'use strict';
	if ( ! wp || ! logic || ! wp.hooks || ! wp.apiFetch || ! wp.plugins || ! wp.components || ! wp.components.Modal || ! wp.data || ! wp.element || ! wp.i18n ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c  = wp.components;

	// One hold at a time: what the server said, and what the author has picked.
	var state     = { hold: null, pick: logic.NONE, choice: '', quiet: false };
	var listeners = [];
	function update( next ) {
		Object.keys( next ).forEach( function ( k ) { state[ k ] = next[ k ]; } );
		listeners.slice().forEach( function ( fn ) { fn(); } );
	}

	// Every editor save asks to be checked, or carries the choice just made.
	wp.hooks.addFilter( 'editor.preSavePost', 'signal-noise/change-label', logic.failOpen( function ( edits, options ) {
		var out = logic.tagEdits( edits, options, state.choice );
		if ( out !== edits ) {
			state.choice = ''; // used once, and only by a save that carried it.
		}
		return out;
	} ) );

	// The server's hold arrives as a failed request; any other failure is not ours.
	wp.apiFetch.use( function ( options, next ) {
		return next( options ).catch( function ( err ) {
			var hold = logic.holdFrom( err );
			if ( hold ) {
				update( { hold: hold, pick: logic.NONE, quiet: true } );
			}
			throw err;
		} );
	} );

	// Core reports the held save as "Updating failed". It did not fail: the dialog
	// says what happened, so that one notice is taken down once, when it appears.
	if ( wp.data.subscribe && wp.data.select ) {
		wp.data.subscribe( function () {
			var notices = state.quiet ? wp.data.select( 'core/notices' ).getNotices() : [];
			if ( notices.some( function ( n ) { return 'editor-save' === n.id && 'error' === n.status; } ) ) {
				state.quiet = false;
				wp.data.dispatch( 'core/notices' ).removeNotice( 'editor-save' );
			}
		} );
	}

	function saveWithChoice() {
		update( { hold: null, choice: state.pick, quiet: false } );
		wp.data.dispatch( 'core/notices' ).removeNotice( 'editor-save' );
		wp.data.dispatch( 'core/editor' ).savePost();
	}
	function cancel() {
		update( { hold: null, quiet: false } ); // the hold is over: a later failure is not ours to hide.
	}

	function lines( heading, items ) {
		if ( ! items.length ) {
			return null;
		}
		return el( 'div', null,
			el( 'h3', null, heading ),
			el( 'ul', null, items.map( function ( text, i ) { return el( 'li', { key: i }, text ); } ) )
		);
	}

	function Panel() {
		var tick = wp.element.useState( 0 )[ 1 ];
		wp.element.useEffect( function () {
			var fn = function () { tick( function ( n ) { return n + 1; } ); };
			listeners.push( fn );
			return function () { listeners.splice( listeners.indexOf( fn ), 1 ); };
		}, [] );
		var hold = state.hold;
		if ( ! hold ) {
			return null;
		}
		return el( c.Modal, { title: __( 'Label this change', 'signal-and-noise-tools' ), onRequestClose: cancel },
			el( 'p', null, __( 'This save changes signed text that is already published. Nothing has been saved yet. Say what kind of change it is, then save.', 'signal-and-noise-tools' ) ),
			hold.titleChanged ? el( 'p', null, __( 'The title changes.', 'signal-and-noise-tools' ) ) : null,
			lines( __( 'Removed', 'signal-and-noise-tools' ), hold.removed ),
			lines( __( 'Added', 'signal-and-noise-tools' ), hold.added ),
			! hold.titleChanged && ! hold.removed.length && ! hold.added.length ? el( 'p', null, __( 'The same lines are kept, in a different order or number.', 'signal-and-noise-tools' ) ) : null,
			lines( __( 'Style marks in the added lines', 'signal-and-noise-tools' ), hold.style ),
			el( c.RadioControl, {
				label:    __( 'Kind of change', 'signal-and-noise-tools' ),
				help:     __( 'The label is shown beside this version. It is your description of the edit, not something the signature proves.', 'signal-and-noise-tools' ),
				selected: state.pick,
				options:  logic.choices( hold, __( 'No label', 'signal-and-noise-tools' ) ),
				onChange: function ( value ) { update( { pick: value } ); },
			} ),
			hold.blocked.length ? el( 'p', null, __( 'This save adds a correction notice, so it cannot be labeled a reading aid or a copy edit.', 'signal-and-noise-tools' ) ) : null,
			el( c.Flex, { justify: 'flex-end' },
				el( c.Button, { variant: 'tertiary', onClick: cancel }, __( 'Cancel', 'signal-and-noise-tools' ) ),
				el( c.Button, { variant: 'primary', onClick: saveWithChoice }, __( 'Save', 'signal-and-noise-tools' ) )
			)
		);
	}

	wp.plugins.registerPlugin( 'snt-change-label', { render: Panel } );
} )( window.wp, window.sntChangeLabelLogic );
