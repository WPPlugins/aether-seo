/**
 * Speed report: runs a PageSpeed Insights test through the plugin's REST
 * route and shows the score, lab metrics, real-user Core Web Vitals and the
 * fixes, each labelled with the Aether SEO fix that answers it.
 * Used on the Speed screen and in the editor box's Speed tab.
 */
( function () {
	'use strict';
	if ( ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var __ = window.wp.i18n.__;
	var sprintf = window.wp.i18n.sprintf;
	var cfg = window.aetherSeoSpeed || {};

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			n.textContent = text;
		}
		return n;
	}

	function band( score ) {
		if ( score === null || score === undefined ) {
			return 'none';
		}
		return score >= 90 ? 'good' : ( score >= 50 ? 'ok' : 'bad' );
	}

	function fieldBand( category ) {
		return { FAST: 'good', AVERAGE: 'ok', SLOW: 'bad' }[ category ] || 'none';
	}

	function metricBand( score ) {
		if ( score === null || score === undefined ) {
			return 'none';
		}
		return score >= 0.9 ? 'good' : ( score >= 0.5 ? 'ok' : 'bad' );
	}

	function render( out, r ) {
		out.innerHTML = '';
		if ( ! r ) {
			out.appendChild( el( 'p', 'description', __( 'No test yet. Run one to see how this page loads.', 'aether-seo' ) ) );
			return;
		}
		var head = el( 'div', 'aether-speed__head' );
		var ring = el( 'div', 'aether-speed__score is-' + band( r.score ) );
		ring.appendChild( el( 'span', '', r.score === null ? '–' : String( r.score ) ) );
		ring.appendChild( el( 'small', '', __( 'Performance', 'aether-seo' ) ) );
		head.appendChild( ring );

		var metrics = el( 'dl', 'aether-speed__metrics' );
		Object.keys( r.metrics || {} ).forEach( function ( k ) {
			var m = r.metrics[ k ];
			var row = el( 'div', 'is-' + metricBand( m.score ) );
			row.appendChild( el( 'dt', '', k ) );
			row.appendChild( el( 'dd', '', m.value ) );
			metrics.appendChild( row );
		} );
		head.appendChild( metrics );
		out.appendChild( head );

		var when = new Date( r.tested * 1000 );
		var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
		out.appendChild( el( 'p', 'aether-speed__meta', sprintf(
			/* translators: 1: device, 2: date MM-DD-YYYY, 3: tested URL. */
			__( '%1$s test, %2$s · %3$s', 'aether-seo' ),
			r.strategy === 'desktop' ? __( 'Desktop', 'aether-seo' ) : __( 'Mobile', 'aether-seo' ),
			pad( when.getMonth() + 1 ) + '-' + pad( when.getDate() ) + '-' + when.getFullYear(),
			r.url
		) ) );

		var field = el( 'div', 'aether-speed__field' );
		field.appendChild( el( 'h3', '', __( 'Core Web Vitals (real Chrome users, last 28 days)', 'aether-seo' ) ) );
		if ( r.field && r.field.metrics && Object.keys( r.field.metrics ).length ) {
			var list = el( 'div', 'aether-speed__vitals' );
			Object.keys( r.field.metrics ).forEach( function ( k ) {
				var m = r.field.metrics[ k ];
				var v = el( 'div', 'aether-speed__vital is-' + fieldBand( m.category ) );
				v.appendChild( el( 'b', '', k ) );
				v.appendChild( el( 'span', '', m.value ) );
				list.appendChild( v );
			} );
			field.appendChild( list );
			var verdict = r.field.overall === 'FAST' ? __( 'Passes Core Web Vitals.', 'aether-seo' ) : ( r.field.overall ? __( 'Does not pass Core Web Vitals yet.', 'aether-seo' ) : '' );
			if ( r.field.source === 'origin' ) {
				verdict += ' ' + __( 'This page has too few visits of its own, so these are the numbers for the whole site.', 'aether-seo' );
			}
			field.appendChild( el( 'p', 'description', verdict ) );
		} else {
			field.appendChild( el( 'p', 'description', __( 'Google does not have enough real-user data for this site yet. The lab score above is a simulated load.', 'aether-seo' ) ) );
		}
		out.appendChild( field );

		var ops = r.opportunities || [];
		var fixes = el( 'div', 'aether-speed__fixes' );
		fixes.appendChild( el( 'h3', '', ops.length ? __( 'What to fix first', 'aether-seo' ) : __( 'Nothing big to fix. Nice.', 'aether-seo' ) ) );
		var ul = el( 'ul' );
		ops.forEach( function ( o ) {
			var li = el( 'li', 'aether-speed__op' );
			var top = el( 'div', 'aether-speed__op-top' );
			top.appendChild( el( 'strong', '', o.title ) );
			if ( o.savings ) {
				/* translators: %s: seconds saved. */
				top.appendChild( el( 'span', 'aether-badge', sprintf( __( 'up to %s s faster', 'aether-seo' ), ( o.savings / 1000 ).toFixed( 1 ) ) ) );
			} else if ( o.value ) {
				top.appendChild( el( 'span', 'aether-badge', o.value ) );
			}
			if ( o.fix && r.fixes && r.fixes[ o.fix ] ) {
				var f = r.fixes[ o.fix ];
				var tag = el( 'a', 'aether-badge aether-badge--pro', ( f.on ? __( 'Fix is on', 'aether-seo' ) : __( 'Turn on', 'aether-seo' ) ) + ': ' + f.label );
				tag.href = cfg.settings;
				top.appendChild( tag );
			}
			li.appendChild( top );
			if ( o.detail ) {
				li.appendChild( el( 'p', 'description', o.detail ) );
			}
			ul.appendChild( li );
		} );
		fixes.appendChild( ul );
		out.appendChild( fixes );
	}

	var DEVICES = [
		[ 'mobile', __( 'Mobile', 'aether-seo' ) ],
		[ 'desktop', __( 'Desktop', 'aether-seo' ) ]
	];

	document.querySelectorAll( '[data-aether-speed]' ).forEach( function ( box ) {
		var out = box.querySelector( '[data-speed-out]' );
		var btn = box.querySelector( '[data-speed-run]' );
		var urlField = box.querySelector( '[data-speed-url]' );
		var last = {};
		try {
			last = JSON.parse( box.getAttribute( 'data-last' ) || '{}' ) || {};
		} catch ( e ) {
			last = {};
		}
		if ( Array.isArray( last ) ) {
			last = {};
		}
		// Mobile and desktop side by side: one column each, filled as its test returns.
		out.innerHTML = '';
		out.classList.add( 'aether-speed__pair' );
		var cols = {};
		DEVICES.forEach( function ( d ) {
			var col = el( 'section', 'aether-speed__col' );
			col.appendChild( el( 'h3', 'aether-speed__device', d[ 1 ] ) );
			var body = el( 'div', 'aether-speed__body' );
			col.appendChild( body );
			out.appendChild( col );
			cols[ d[ 0 ] ] = body;
			render( body, last[ d[ 0 ] ] );
		} );
		btn.addEventListener( 'click', function () {
			var base = {};
			if ( box.getAttribute( 'data-post' ) ) {
				base.post_id = parseInt( box.getAttribute( 'data-post' ), 10 );
			} else if ( urlField ) {
				base.url = urlField.value;
			}
			btn.disabled = true;
			var runs = DEVICES.map( function ( d ) {
				var body = cols[ d[ 0 ] ];
				body.innerHTML = '';
				body.appendChild( el( 'p', 'aether-speed__wait', __( 'Testing with PageSpeed Insights. This takes 20 to 60 seconds…', 'aether-seo' ) ) );
				var data = Object.assign( { strategy: d[ 0 ] }, base );
				return window.wp.apiFetch( { path: '/aether-seo/v1/speed/test', method: 'POST', data: data } ).then( function ( res ) {
					last[ res.strategy ] = res;
					render( body, res );
				} ).catch( function ( err ) {
					body.innerHTML = '';
					body.appendChild( el( 'p', 'notice notice-error inline aether-speed__error', err && err.message ? err.message : __( 'The test failed.', 'aether-seo' ) ) );
				} );
			} );
			Promise.all( runs ).then( function () {
				btn.disabled = false;
			} );
		} );
	} );
}() );
