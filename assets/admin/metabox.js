/**
 * Aether SEO editor box: tabs, character counts, live analysis (debounced,
 * against the unsaved editor content), AI suggestions and the image picker.
 * Works in the block editor (reads wp.data) and the classic editor.
 */
( function () {
	'use strict';

	var box = document.querySelector( '[data-aether-box]' );
	if ( ! box || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var cfg = window.aetherSeoBox || {};
	var __ = window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };
	var $ = function ( sel ) { return box.querySelector( sel ); };
	var $$ = function ( sel ) { return Array.prototype.slice.call( box.querySelectorAll( sel ) ); };

	/* Tabs */
	$$( '.aether-tab' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			$$( '.aether-tab' ).forEach( function ( t ) {
				var on = t === tab;
				t.classList.toggle( 'is-active', on );
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			$$( '.aether-panel' ).forEach( function ( p ) {
				var on = p.getAttribute( 'data-panel' ) === tab.getAttribute( 'data-tab' );
				p.classList.toggle( 'is-active', on );
				p.hidden = ! on;
			} );
		} );
	} );

	/* Character counts */
	function counts() {
		$$( '[data-count]' ).forEach( function ( el ) {
			var field = document.getElementById( el.getAttribute( 'data-count' ) );
			var max = parseInt( el.getAttribute( 'data-max' ), 10 );
			var n = field.value.length;
			el.textContent = n ? n + ' / ' + max : '';
			el.classList.toggle( 'is-over', n > max );
		} );
	}

	/* Current editor values */
	function editor() {
		var data = window.wp.data && window.wp.data.select ? window.wp.data.select( 'core/editor' ) : null;
		if ( data && typeof data.getEditedPostContent === 'function' ) {
			return {
				content: data.getEditedPostContent() || '',
				post_title: data.getEditedPostAttribute( 'title' ) || '',
				excerpt: data.getEditedPostAttribute( 'excerpt' ) || '',
				slug: data.getEditedPostAttribute( 'slug' ) || '',
				featured: parseInt( data.getEditedPostAttribute( 'featured_media' ), 10 ) || 0
			};
		}
		var content = '';
		if ( window.tinymce && window.tinymce.get( 'content' ) && ! window.tinymce.get( 'content' ).isHidden() ) {
			content = window.tinymce.get( 'content' ).getContent();
		} else if ( document.getElementById( 'content' ) ) {
			content = document.getElementById( 'content' ).value;
		}
		var val = function ( id ) { var el = document.getElementById( id ); return el ? el.value : ''; };
		return {
			content: content,
			post_title: val( 'title' ),
			excerpt: val( 'excerpt' ),
			slug: val( 'post_name' ) || val( 'editable-post-name-full' )
		};
	}

	function payload() {
		var ed = editor();
		ed.post_id = cfg.postId;
		ed.title = $( '#aether-title' ).value;
		ed.desc = $( '#aether-desc' ).value;
		ed.focus = $( '#aether-focus' ).value;
		ed.related = $( '#aether-related' ).value;
		[ [ 'og_title', '#aether-og-title' ], [ 'og_desc', '#aether-og-desc' ], [ 'og_image', '#aether-og-image' ], [ 'tw_title', '#aether-tw-title' ], [ 'tw_desc', '#aether-tw-desc' ] ].forEach( function ( f ) {
			ed[ f[ 0 ] ] = $( f[ 1 ] ).value;
		} );
		return ed;
	}

	/* Analysis */
	function band( score ) {
		return score >= 75 ? 'good' : ( score >= 50 ? 'ok' : 'bad' );
	}

	function renderChecks( key, result ) {
		var wrap = $( '[data-checks="' + key + '"]' );
		var pill = $( '[data-score="' + key + '"]' );
		pill.textContent = result.score;
		pill.className = 'aether-pill is-' + band( result.score );
		wrap.innerHTML = '';
		var heading = document.createElement( 'p' );
		heading.className = 'aether-checks__score';
		var names = { seo: __( 'SEO score', 'aether-seo' ), geo: __( 'GEO score', 'aether-seo' ), read: __( 'Readability score', 'aether-seo' ) };
		heading.textContent = names[ key ] + ': ' + result.score + ' / 100';
		wrap.appendChild( heading );
		var list = document.createElement( 'ul' );
		result.checks.forEach( function ( check ) {
			var li = document.createElement( 'li' );
			li.className = 'aether-check is-' + check.status;
			var dot = document.createElement( 'span' );
			dot.className = 'aether-check__dot';
			dot.setAttribute( 'aria-label', check.status );
			var text = document.createElement( 'span' );
			text.className = 'aether-check__text';
			var label = document.createElement( 'strong' );
			label.textContent = check.label;
			text.appendChild( label );
			if ( check.tip && 'good' !== check.status ) {
				text.appendChild( document.createTextNode( ' ' + check.tip ) );
			}
			li.appendChild( dot );
			li.appendChild( text );
			list.appendChild( li );
		} );
		wrap.appendChild( list );
	}

	/* Share previews */
	function renderShare( social ) {
		if ( ! social ) {
			return;
		}
		$$( '[data-social]' ).forEach( function ( el ) {
			var key = el.getAttribute( 'data-social' );
			if ( 'image' === key ) {
				el.style.backgroundImage = social.image ? 'url("' + social.image.replace( /"/g, '%22' ) + '")' : '';
				el.classList.toggle( 'is-empty', ! social.image );
				el.textContent = social.image ? '' : __( 'No image: add a featured or social image', 'aether-seo' );
			} else {
				el.textContent = social[ key ] || '';
			}
		} );
	}

	var timer = null;
	var seq = 0;
	function analyze() {
		clearTimeout( timer );
		timer = setTimeout( function () {
			var mine = ++seq;
			window.wp.apiFetch( { path: '/aether-seo/v1/analyze', method: 'POST', data: payload() } ).then( function ( res ) {
				if ( mine !== seq ) {
					return;
				}
				$( '[data-preview="title"]' ).textContent = res.preview.title;
				$( '[data-preview="desc"]' ).textContent = res.preview.desc;
				$( '[data-preview="url"]' ).textContent = res.preview.url;
				renderShare( res.preview.social );
				if ( cfg.analysis ) {
					renderChecks( 'seo', res.seo );
					renderChecks( 'geo', res.geo );
					renderChecks( 'read', res.read );
				}
			} ).catch( function () {} );
		}, 700 );
	}

	[ '#aether-title', '#aether-desc', '#aether-focus', '#aether-related', '#aether-og-title', '#aether-og-desc', '#aether-og-image', '#aether-tw-title', '#aether-tw-desc' ].forEach( function ( sel ) {
		$( sel ).addEventListener( 'input', function () { counts(); analyze(); } );
	} );

	if ( window.wp.data && window.wp.data.subscribe && window.wp.data.select( 'core/editor' ) ) {
		var last = '';
		window.wp.data.subscribe( function () {
			var ed = editor();
			var sig = ed.post_title + '|' + ed.slug + '|' + ed.excerpt + '|' + ed.content.length + '|' + ( ed.featured || 0 );
			if ( sig !== last ) {
				last = sig;
				analyze();
			}
		} );
	} else {
		[ 'title', 'excerpt', 'content' ].forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el ) {
				el.addEventListener( 'input', analyze );
			}
		} );
		document.addEventListener( 'tinymce-editor-init', function ( e, ed ) {
			if ( ed && ed.on ) {
				ed.on( 'keyup change', analyze );
			}
		} );
		if ( window.jQuery ) {
			window.jQuery( document ).on( 'tinymce-editor-init', function ( e, ed ) {
				ed.on( 'keyup change', analyze );
			} );
		}
	}
	if ( ! cfg.analysis ) {
		$$( '.aether-tab[data-tab="geo"], .aether-tab[data-tab="read"], .aether-pill' ).forEach( function ( el ) { el.hidden = true; } );
	}

	/* AI suggestions */
	var ai = $( '[data-ai]' );
	if ( cfg.ai && ai ) {
		ai.hidden = false;
		var out = $( '[data-ai-out]' );
		$( '[data-ai-meta]' ).addEventListener( 'click', function ( e ) {
			var btn = e.currentTarget;
			btn.disabled = true;
			out.textContent = __( 'Thinking…', 'aether-seo' );
			window.wp.apiFetch( { path: '/aether-seo/v1/ai/meta', method: 'POST', data: payload() } ).then( function ( res ) {
				out.innerHTML = '';
				[ [ 'titles', '#aether-title', __( 'Titles', 'aether-seo' ) ], [ 'descriptions', '#aether-desc', __( 'Descriptions', 'aether-seo' ) ] ].forEach( function ( group ) {
					if ( ! res[ group[ 0 ] ] || ! res[ group[ 0 ] ].length ) {
						return;
					}
					var h = document.createElement( 'p' );
					h.className = 'aether-ai__head';
					h.textContent = group[ 2 ] + ' — ' + __( 'click one to use it', 'aether-seo' );
					out.appendChild( h );
					res[ group[ 0 ] ].forEach( function ( text ) {
						var b = document.createElement( 'button' );
						b.type = 'button';
						b.className = 'aether-ai__option';
						b.textContent = text;
						b.addEventListener( 'click', function () {
							$( group[ 1 ] ).value = text;
							counts();
							analyze();
						} );
						out.appendChild( b );
					} );
				} );
			} ).catch( function ( err ) {
				out.textContent = ( err && err.message ) ? err.message : __( 'The AI request failed.', 'aether-seo' );
			} ).finally( function () {
				btn.disabled = false;
			} );
		} );
	}

	/* AI answer preview (GEO tab) */
	var answer = $( '[data-answer]' );
	if ( cfg.ai && answer ) {
		answer.hidden = false;
		var aout = $( '[data-answer-out]' );
		$( '[data-answer-run]' ).addEventListener( 'click', function ( e ) {
			var btn = e.currentTarget;
			btn.disabled = true;
			aout.textContent = __( 'Reading the page like an AI engine…', 'aether-seo' );
			window.wp.apiFetch( { path: '/aether-seo/v1/ai/answer', method: 'POST', data: payload() } ).then( function ( res ) {
				aout.innerHTML = '';
				var add = function ( label, text, cls ) {
					var p = document.createElement( 'p' );
					p.className = cls || '';
					var b = document.createElement( 'strong' );
					b.textContent = label + ' ';
					p.appendChild( b );
					p.appendChild( document.createTextNode( text ) );
					aout.appendChild( p );
				};
				add( __( 'Question it answers:', 'aether-seo' ), res.question );
				add( __( 'AI answer:', 'aether-seo' ), res.answer );
				add( __( 'Passage it would quote:', 'aether-seo' ), '“' + res.quote + '”' + ( res.quote_found ? '' : ' ' + __( '(paraphrased: no single passage is quotable as is)', 'aether-seo' ) ), 'aether-answer__quote' );
				if ( res.improvements && res.improvements.length ) {
					var h = document.createElement( 'p' );
					h.innerHTML = '';
					var hb = document.createElement( 'strong' );
					hb.textContent = __( 'Make it easier to quote:', 'aether-seo' );
					h.appendChild( hb );
					aout.appendChild( h );
					var ul = document.createElement( 'ul' );
					res.improvements.forEach( function ( t ) {
						var li = document.createElement( 'li' );
						li.textContent = t;
						ul.appendChild( li );
					} );
					aout.appendChild( ul );
				}
			} ).catch( function ( err ) {
				aout.textContent = ( err && err.message ) ? err.message : __( 'The AI request failed.', 'aether-seo' );
			} ).finally( function () {
				btn.disabled = false;
			} );
		} );
	}

	/* Image picker */
	$$( '[data-media]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			if ( ! window.wp.media ) {
				return;
			}
			var field = document.getElementById( btn.getAttribute( 'data-media' ) );
			var frame = window.wp.media( { title: __( 'Social image', 'aether-seo' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				field.value = frame.state().get( 'selection' ).first().toJSON().url;
				analyze();
			} );
			frame.open();
		} );
	} );

	counts();
	analyze();
}() );
