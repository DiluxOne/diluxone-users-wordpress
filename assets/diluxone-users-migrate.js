/**
 * "Move from Nextend Social Login": one request per batch, with the progress
 * on screen, and the page loaded again at the end, where the server draws the
 * report.
 *
 * Without JavaScript the form posts to admin-post.php, which runs every batch
 * in one request and comes back with the totals.
 */
( function () {
	'use strict';

	var box = document.querySelector( '[data-diluxone-users-nextend]' );
	var form = box && box.querySelector( 'form' );

	if ( ! form ) {
		return;
	}

	var buttons = form.querySelector( '.du-nextend__buttons' );
	var progress = form.querySelector( '.du-nextend__progress' );
	var bar = progress.querySelector( 'progress' );
	var report = form.querySelector( '.du-nextend__report' );
	var ajax = buttons.getAttribute( 'data-ajax' );

	function controls( disabled ) {
		form.querySelectorAll( 'button, input[type="checkbox"]' ).forEach( function ( control ) {
			control.disabled = disabled;
		} );
	}

	function failed( message ) {
		controls( false );
		progress.hidden = true;
		report.textContent = '';

		var notice = document.createElement( 'div' );
		notice.className = 'du-notice du-notice--warning';
		notice.appendChild( document.createElement( 'p' ) ).textContent = message;
		report.appendChild( notice );
	}

	function step( fields ) {
		fetch( ajax, { method: 'POST', credentials: 'same-origin', body: fields } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( answer ) {
				if ( ! answer || ! answer.success ) {
					failed( ( answer && answer.data && answer.data.message ) || '' );
					return;
				}

				bar.value = answer.data.percent;

				if ( ! answer.data.done ) {
					var next = new FormData();
					next.append( 'action', 'diluxone_users_nextend_step' );
					next.append( 'step', 'next' );
					next.append( '_wpnonce', fields.get( '_wpnonce' ) );
					step( next );
					return;
				}

				// The server keeps the finished run and draws its report in the
				// box (diluxone_users_nextend_box()): the page is loaded again.
				window.location.reload();
			} )
			.catch( function ( error ) {
				failed( String( error ) );
			} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();

		var fields = new FormData( form );
		var pressed = event.submitter;

		fields.set( 'action', 'diluxone_users_nextend_step' );
		fields.set( 'step', 'start' );
		fields.set( 'dry', pressed && '1' === pressed.value ? '1' : '' );

		report.textContent = '';
		bar.value = 0;
		progress.hidden = false;
		controls( true );
		step( fields );
	} );

	box.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest && event.target.closest( '[data-diluxone-users-copy]' );
		var field = copy && box.querySelector( copy.getAttribute( 'data-diluxone-users-copy' ) );

		if ( ! field ) {
			return;
		}

		field.select();

		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( field.value );
		}
	} );
}() );
