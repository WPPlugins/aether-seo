/**
 * Settings screens: image pickers, AI crawler presets, and the importer.
 */
( function () {
	'use strict';
	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };
	var sprintf = window.wp && window.wp.i18n ? window.wp.i18n.sprintf : function ( s ) { return s; };

	/* Image pickers */
	document.addEventListener( 'click', function ( e ) {
		var pick = e.target.closest( '[data-aether-media-pick]' );
		var clear = e.target.closest( '[data-aether-media-clear]' );
		var wrap = ( pick || clear ) ? ( pick || clear ).closest( '[data-aether-media]' ) : null;
		if ( ! wrap ) {
			return;
		}
		e.preventDefault();
		// The attachment ID field, or (data-url-only: values for several sites, whose libraries differ) the URL field.
		var urlOnly = wrap.hasAttribute( 'data-url-only' );
		var input = urlOnly ? wrap.querySelector( '[data-media-url]' ) : ( wrap.querySelector( '[data-media-id]' ) || wrap.querySelector( 'input' ) );
		var img = wrap.querySelector( 'img' );
		if ( clear ) {
			input.value = '';
			img.style.display = 'none';
			return;
		}
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var frame = window.wp.media( { title: __( 'Choose image', 'aether-seo' ), library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			input.value = urlOnly ? att.url : att.id;
			img.src = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
			img.style.display = '';
		} );
		frame.open();
	} );

	/* Color fields: the swatch and the text field (which may hold a shortcode) stay in step */
	document.addEventListener( 'input', function ( e ) {
		var wrap = e.target.closest ? e.target.closest( '[data-aether-color]' ) : null;
		if ( ! wrap ) {
			return;
		}
		var swatch = wrap.querySelector( 'input[type="color"]' );
		var text = wrap.querySelector( 'input[type="text"]' );
		if ( e.target === swatch ) {
			text.value = swatch.value;
		} else if ( /^#[0-9a-f]{6}$/i.test( text.value.trim() ) ) {
			swatch.value = text.value.trim();
		}
	} );

	/* Report screen: switch the preview between the email and the page it links to */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-aether-switch] [data-show]' ) : null;
		if ( ! btn ) {
			return;
		}
		var box = btn.closest( '[data-aether-switch]' );
		box.querySelectorAll( '[data-show]' ).forEach( function ( b ) {
			b.classList.toggle( 'is-active', b === btn );
			b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
		} );
		box.querySelectorAll( '[data-panel]' ).forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-panel' ) !== btn.getAttribute( 'data-show' );
		} );
	} );

	/* Dashboard: show one group of recommendations */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-aether-recs] [data-filter]' ) : null;
		if ( ! btn ) {
			return;
		}
		var box = btn.closest( '[data-aether-recs]' );
		var group = btn.getAttribute( 'data-filter' );
		box.querySelectorAll( '[data-filter]' ).forEach( function ( b ) {
			b.classList.toggle( 'is-active', b === btn );
			b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
		} );
		box.querySelectorAll( '.aether-rec' ).forEach( function ( li ) {
			li.hidden = '' !== group && li.getAttribute( 'data-group' ) !== group;
		} );
	} );

	/* AI crawler presets */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-aether-bots]' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var mode = btn.getAttribute( 'data-aether-bots' );
		document.querySelectorAll( 'input[data-purpose]' ).forEach( function ( box ) {
			box.checked = 'training' === mode && 'training' === box.getAttribute( 'data-purpose' );
		} );
	} );

	/* Ask before destructive actions: data-aether-confirm on a button or a form. */
	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( 'button[data-aether-confirm]' );
		if ( button && ! window.confirm( button.getAttribute( 'data-aether-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'submit', function ( e ) {
		if ( e.target.hasAttribute( 'data-aether-confirm' ) && ! window.confirm( e.target.getAttribute( 'data-aether-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* Select-all checkbox: data-aether-check-all holds the selector of the boxes it ticks. */
	document.addEventListener( 'change', function ( e ) {
		var all = e.target.closest( '[data-aether-check-all]' );
		if ( all ) {
			document.querySelectorAll( all.getAttribute( 'data-aether-check-all' ) ).forEach( function ( box ) {
				box.checked = all.checked;
			} );
		}
	} );

	/* Importer (the rest of this file: stops here on screens without it) */
	var form = document.querySelector( '[data-aether-import]' );
	if ( ! form || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var bar = form.querySelector( '.aether-progress span' );
	var log = form.querySelector( '.aether-log' );
	var btn = form.querySelector( '[data-aether-import-run]' );
	var done = form.querySelector( '[data-aether-import-done]' );

	function line( text ) {
		var p = document.createElement( 'div' );
		p.textContent = text;
		log.appendChild( p );
		log.scrollTop = log.scrollHeight;
	}

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var source = form.querySelector( 'input[name="source"]:checked' );
		if ( ! source ) {
			return;
		}
		var queue = Array.prototype.slice.call( form.querySelectorAll( 'input[name="steps"]:checked' ) ).map( function ( el ) { return el.value; } );
		if ( ! queue.length ) {
			return;
		}
		var overwrite = form.querySelector( 'input[name="overwrite"]' ).checked;
		btn.disabled = true;
		log.hidden = false;
		log.innerHTML = '';
		done.hidden = true;
		var total = queue.length;
		var finished = 0;

		function runStep( step, offset ) {
			var data = { source: source.value, step: step, offset: offset, overwrite: overwrite ? 1 : 0 };
			window.wp.apiFetch( { path: '/aether-seo/v1/import', method: 'POST', data: data } ).then( function ( res ) {
				if ( res.imported || res.skipped || 'settings' === step ) {
					/* translators: 1: step name, 2: items imported, 3: items skipped. */
					line( sprintf( __( '%1$s: %2$d imported, %3$d skipped', 'aether-seo' ), step, res.imported, res.skipped ) );
				}
				if ( ! res.done ) {
					var part = res.total ? Math.min( 1, res.next_offset / res.total ) : 1;
					bar.style.width = Math.round( ( finished + part ) / total * 100 ) + '%';
					runStep( step, res.next_offset );
					return;
				}
				finished++;
				bar.style.width = Math.round( finished / total * 100 ) + '%';
				if ( queue.length ) {
					runStep( queue.shift(), 0 );
					return;
				}
				line( __( 'Import finished.', 'aether-seo' ) );
				btn.disabled = false;
				done.hidden = false;
			} ).catch( function ( err ) {
				line( __( 'Error:', 'aether-seo' ) + ' ' + ( err && err.message ? err.message : err ) );
				btn.disabled = false;
			} );
		}
		runStep( queue.shift(), 0 );
	} );
}() );
