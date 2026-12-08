( function () {
	'use strict';
	var C = window.SBLM || {};
	var I = C.i18n || {};

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', C.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			var v = data[ k ];
			if ( Array.isArray( v ) ) { v.forEach( function ( x ) { body.append( k + '[]', x ); } ); } else { body.append( k, v ); }
		} );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				if ( ! j || ! j.success ) { throw new Error( 'fail' ); }
				return j.data;
			} );
	}
	window.SBLM_post = post;

	/* Scan */
	var btn = document.getElementById( 'sblm-scan' );
	var stop = document.getElementById( 'sblm-cancel' );
	var wrap = document.getElementById( 'sblm-progress' );
	var bar = document.getElementById( 'sblm-bar' );
	var status = document.getElementById( 'sblm-status' );
	var busy = false, cancelled = false;

	function paint( s ) {
		wrap.hidden = false;
		bar.style.width = ( s.pct || 0 ) + '%';
		if ( 'collect' === s.phase ) {
			status.textContent = I.collecting;
		} else {
			status.textContent = I.checking + ' ' + ( s.checked || 0 ) + '/' + ( s.total || 0 ) + ( s.current ? ' — ' + s.current.replace( /^https?:\/\/(www\.)?/, '' ).slice( 0, 70 ) : '' );
		}
	}
	function reload() {
		window.location.href = window.location.href.split( '&tab=' )[ 0 ].split( '&sblm_msg=' )[ 0 ].split( '#' )[ 0 ];
	}
	function loop() {
		if ( cancelled ) { return; }
		post( 'sblm_scan_step' ).then( function ( s ) {
			if ( cancelled ) { return; }
			if ( s.done || ! s.running ) {
				bar.style.width = '100%';
				status.textContent = I.done;
				reload();
				return;
			}
			paint( s );
			loop();
		} ).catch( function () {
			status.textContent = I.error;
			btn.disabled = false;
			busy = false;
		} );
	}
	function run( fresh ) {
		if ( busy ) { return; }
		busy = true;
		cancelled = false;
		btn.disabled = true;
		stop.hidden = false;
		wrap.hidden = false;
		status.textContent = I.working;
		( fresh ? post( 'sblm_scan_start' ) : Promise.resolve( {} ) ).then( function ( s ) {
			paint( s );
			loop();
		} ).catch( function () {
			status.textContent = I.error;
			btn.disabled = false;
			busy = false;
		} );
	}
	if ( btn ) {
		btn.addEventListener( 'click', function () { run( true ); } );
		if ( stop ) {
			stop.addEventListener( 'click', function () {
				cancelled = true;
				post( 'sblm_scan_cancel' ).then( reload );
			} );
		}
		if ( C.running ) { run( false ); }
	}

	/* Row actions */
	document.querySelectorAll( '.sblm-do' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var what = b.getAttribute( 'data-do' );
			b.disabled = true;
			b.textContent = I.working;
			var p = 'recheck' === what ? post( 'sblm_recheck', { ids: [ b.getAttribute( 'data-id' ) ] } ) : post( 'sblm_ignore', { ids: [ b.getAttribute( 'data-id' ) ], flag: what } );
			p.then( function () { window.location.reload(); } ).catch( function () { b.disabled = false; b.textContent = I.error; } );
		} );
	} );

	/* Bulk bar */
	var all = document.getElementById( 'sblm-all' );
	if ( all ) {
		all.addEventListener( 'change', function () {
			document.querySelectorAll( '#sblm-bulk-form input[name="ids[]"]' ).forEach( function ( c ) { c.checked = all.checked; } );
		} );
	}
	var form = document.getElementById( 'sblm-bulk-form' );
	if ( form ) {
		var sel = form.querySelector( 'select[name="bulk_action"]' );
		var extra = document.getElementById( 'sblm-newurl' );
		sel.addEventListener( 'change', function () { if ( extra ) { extra.hidden = 'replace' !== sel.value; } } );
		form.addEventListener( 'submit', function ( e ) {
			var n = form.querySelectorAll( 'input[name="ids[]"]:checked' ).length;
			if ( ! sel.value || ! n ) { e.preventDefault(); return; }
			if ( [ 'replace', 'redirects', 'unlink', 'remove_img' ].indexOf( sel.value ) > -1 && C.confirm ) {
				if ( ! window.confirm( C.confirm.replace( '%d', n ) ) ) { e.preventDefault(); }
			}
		} );
	}
}() );
