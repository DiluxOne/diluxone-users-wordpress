/**
 * The setup assistant, in the browser: only what makes it easier to use.
 *
 * The cards are labels, so a click anywhere on one picks it; this marks the
 * card picked, shows only the questions the answers so far ask, and keeps Next disabled while a step that needs an answer has
 * none (a page to use that was not chosen counts as none). Without the script
 * the server refuses the same step, and says why.
 */
( function () {
	'use strict';

	var form = document.querySelector( '.du-assistant__form' );

	if ( ! form ) {
		return;
	}

	var next = form.querySelector( 'button[value="next"]' );

	function answered( group ) {
		var picked = group.querySelector( 'input[type="radio"]:checked' );

		if ( ! picked ) {
			return false;
		}

		if ( 'choose' === picked.value ) {
			var select = group.querySelector( '[data-diluxone-users-page-select]' );

			return !! select && '0' !== select.value;
		}

		return true;
	}

	// What an answer holds now: the radio picked, the box ticked, or what a
	// hidden field carries for an answer this step does not ask.
	function valueOf( name ) {
		var value = '';

		form.querySelectorAll( '[name="' + name + '"]' ).forEach( function ( input ) {
			if ( ( 'radio' !== input.type && 'checkbox' !== input.type ) || input.checked ) {
				value = input.value;
			}
		} );

		return value;
	}

	// A block asked only with some answers is hidden while it is not one of
	// them. Without the script every block stays on screen, and what a block
	// holds while it would be hidden is never required nor saved.
	function reveal() {
		form.querySelectorAll( '[data-diluxone-users-when]' ).forEach( function ( block ) {
			var wanted = ( block.getAttribute( 'data-diluxone-users-when-is' ) || '' ).split( ' ' );

			block.hidden = -1 === wanted.indexOf( valueOf( block.getAttribute( 'data-diluxone-users-when' ) ) );
		} );
	}

	function refresh() {
		reveal();

		form.querySelectorAll( '.du-choice, .du-swatch' ).forEach( function ( card ) {
			var input = card.querySelector( 'input' );

			card.classList.toggle( 'is-on', !! input && input.checked );
		} );

		if ( ! next ) {
			return;
		}

		var ready = true;

		form.querySelectorAll( '[data-diluxone-users-needs-answer]' ).forEach( function ( group ) {
			ready = ready && answered( group );
		} );

		next.disabled = ! ready;
	}

	form.addEventListener( 'change', refresh );
	refresh();
} )();
