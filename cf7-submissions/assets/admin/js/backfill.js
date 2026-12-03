/**
 * "Build now": keeps asking the server to link submissions to leads until it is done.
 *
 * The page renders the notice with the first progress; each request below does a few
 * seconds of work and returns the new text and percentage. When the build is finished the
 * page reloads to show the leads. If JavaScript is off the page reloads itself instead.
 */
( function () {
	'use strict';

	var box = document.getElementById( 'cf7s-backfill' );

	if ( ! box || ! window.fetch || ! window.URLSearchParams ) {
		return;
	}

	var text = document.getElementById( 'cf7s-backfill-text' );
	var bar = document.getElementById( 'cf7s-backfill-bar' );
	var error = document.getElementById( 'cf7s-backfill-error' );
	var failures = 0;

	function fail() {
		failures++;

		// A dropped request is retried a few times before giving up.
		if ( failures < 4 ) {
			window.setTimeout( step, 2000 * failures );
			return;
		}

		box.className = 'notice notice-error';
		error.style.display = 'block';
	}

	function step() {
		var body = new URLSearchParams();
		body.set( 'action', 'cf7sub_backfill_step' );
		body.set( 'cf7sub_nonce', box.getAttribute( 'data-nonce' ) );

		window
			.fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					fail();
					return;
				}

				failures = 0;
				text.textContent = result.data.text;
				bar.value = result.data.percent;

				if ( 'running' === result.data.state || 'finalising' === result.data.state ) {
					window.setTimeout( step, 250 );
				} else {
					window.location.reload();
				}
			} )
			.catch( fail );
	}

	step();
}() );
