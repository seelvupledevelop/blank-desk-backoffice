/**
 * The screen under Articles: one button copies one shortcode.
 *
 * Plain JavaScript, no build step. With no clipboard right, the button
 * selects the text, so a person can copy it with the keyboard.
 */
( function () {
	'use strict';

	function copyText( button, text ) {
		var done = function () {
			button.classList.add( 'is-done' );
			window.setTimeout( function () {
				button.classList.remove( 'is-done' );
			}, 1200 );
		};

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done, function () {
				select( button );
			} );
			return;
		}

		select( button );
	}

	function select( button ) {
		var row = button.parentNode;
		var field = row ? row.querySelector( '.cb-code' ) : null;

		if ( field ) {
			field.focus();
			field.select();
		}

		button.classList.add( 'is-done' );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.cb-copy' ) : null;

		if ( ! button ) {
			return;
		}

		copyText( button, button.getAttribute( 'data-copy' ) || '' );
	} );
}() );
