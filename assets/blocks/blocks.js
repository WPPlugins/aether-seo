/**
 * Aether SEO blocks: FAQ, How-to and Table of contents. No build step:
 * plain wp.element calls. FAQ and How-to save static HTML; the table of
 * contents is rendered by the server (the editor shows a live preview).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var RichText = be.RichText;
	var useBlockProps = be.useBlockProps;
	var InspectorControls = be.InspectorControls;
	var c = wp.components;

	function update( list, i, key, value ) {
		var next = list.slice();
		next[ i ] = Object.assign( {}, next[ i ], {} );
		next[ i ][ key ] = value;
		return next;
	}

	function move( list, i, dir ) {
		var j = i + dir;
		if ( j < 0 || j >= list.length ) {
			return list;
		}
		var next = list.slice();
		var tmp = next[ i ];
		next[ i ] = next[ j ];
		next[ j ] = tmp;
		return next;
	}

	function rowTools( list, i, set, label ) {
		return el( 'div', { className: 'aether-block__tools' },
			el( c.Button, { size: 'small', variant: 'tertiary', onClick: function () { set( move( list, i, -1 ) ); }, disabled: 0 === i, label: __( 'Move up', 'aether-seo' ), icon: 'arrow-up-alt2' } ),
			el( c.Button, { size: 'small', variant: 'tertiary', onClick: function () { set( move( list, i, 1 ) ); }, disabled: i === list.length - 1, label: __( 'Move down', 'aether-seo' ), icon: 'arrow-down-alt2' } ),
			el( c.Button, { size: 'small', variant: 'tertiary', isDestructive: true, onClick: function () { set( list.filter( function ( x, n ) { return n !== i; } ) ); }, label: label, icon: 'trash' } )
		);
	}

	/* FAQ */
	wp.blocks.registerBlockType( 'aether-seo/faq', {
		apiVersion: 2,
		title: __( 'FAQ (Aether SEO)', 'aether-seo' ),
		description: __( 'Questions and answers, with FAQ schema for search and AI engines.', 'aether-seo' ),
		category: 'text',
		icon: 'editor-help',
		keywords: [ 'faq', 'questions', 'schema' ],
		attributes: {
			items: { type: 'array', default: [] },
			level: { type: 'number', default: 3 }
		},
		example: { attributes: { items: [ { question: __( 'How long does it take?', 'aether-seo' ), answer: __( 'About two weeks.', 'aether-seo' ) } ] } },
		edit: function ( props ) {
			var items = props.attributes.items.length ? props.attributes.items : [ { question: '', answer: '' } ];
			var set = function ( next ) { props.setAttributes( { items: next } ); };
			var tag = 'h' + props.attributes.level;
			return el( Fragment, null,
				el( InspectorControls, null,
					el( c.PanelBody, { title: __( 'Settings', 'aether-seo' ) },
						el( c.SelectControl, {
							label: __( 'Question heading level', 'aether-seo' ),
							value: String( props.attributes.level ),
							options: [ 2, 3, 4 ].map( function ( n ) { return { label: 'H' + n, value: String( n ) }; } ),
							onChange: function ( v ) { props.setAttributes( { level: parseInt( v, 10 ) } ); }
						} )
					)
				),
				el( 'div', useBlockProps( { className: 'aether-faq' } ),
					items.map( function ( item, i ) {
						return el( 'div', { className: 'aether-faq__item', key: i },
							el( RichText, { tagName: tag, className: 'aether-faq__q', value: item.question, allowedFormats: [], placeholder: __( 'Question', 'aether-seo' ), onChange: function ( v ) { set( update( items, i, 'question', v ) ); } } ),
							el( RichText, { tagName: 'div', className: 'aether-faq__a', value: item.answer, placeholder: __( 'Answer: lead with the direct answer in one or two sentences.', 'aether-seo' ), onChange: function ( v ) { set( update( items, i, 'answer', v ) ); } } ),
							rowTools( items, i, set, __( 'Remove question', 'aether-seo' ) )
						);
					} ),
					el( c.Button, { variant: 'secondary', onClick: function () { set( items.concat( [ { question: '', answer: '' } ] ) ); } }, __( 'Add question', 'aether-seo' ) )
				)
			);
		},
		save: function ( props ) {
			var tag = 'h' + props.attributes.level;
			return el( 'div', useBlockProps.save( { className: 'aether-faq' } ),
				props.attributes.items.map( function ( item, i ) {
					return el( 'div', { className: 'aether-faq__item', key: i },
						el( RichText.Content, { tagName: tag, className: 'aether-faq__q', value: item.question } ),
						el( RichText.Content, { tagName: 'div', className: 'aether-faq__a', value: item.answer } )
					);
				} )
			);
		}
	} );

	/* How-to */
	wp.blocks.registerBlockType( 'aether-seo/howto', {
		apiVersion: 2,
		title: __( 'How-to (Aether SEO)', 'aether-seo' ),
		description: __( 'Numbered steps with HowTo schema.', 'aether-seo' ),
		category: 'text',
		icon: 'editor-ol',
		keywords: [ 'how to', 'steps', 'schema' ],
		attributes: {
			name: { type: 'string', default: '' },
			totalTime: { type: 'number', default: 0 },
			steps: { type: 'array', default: [] }
		},
		edit: function ( props ) {
			var steps = props.attributes.steps.length ? props.attributes.steps : [ { name: '', text: '' } ];
			var set = function ( next ) { props.setAttributes( { steps: next } ); };
			return el( Fragment, null,
				el( InspectorControls, null,
					el( c.PanelBody, { title: __( 'How-to schema', 'aether-seo' ) },
						el( c.TextControl, { label: __( 'Name (empty uses the post title)', 'aether-seo' ), value: props.attributes.name, onChange: function ( v ) { props.setAttributes( { name: v } ); } } ),
						el( c.TextControl, { type: 'number', min: 0, label: __( 'Total time in minutes', 'aether-seo' ), value: props.attributes.totalTime || '', onChange: function ( v ) { props.setAttributes( { totalTime: parseInt( v, 10 ) || 0 } ); } } )
					)
				),
				el( 'div', useBlockProps( { className: 'aether-howto' } ),
					el( 'ol', { className: 'aether-howto__steps' },
						steps.map( function ( step, i ) {
							return el( 'li', { key: i, className: 'aether-howto__step' },
								el( RichText, { tagName: 'strong', className: 'aether-howto__name', value: step.name, allowedFormats: [], placeholder: __( 'Step name', 'aether-seo' ), onChange: function ( v ) { set( update( steps, i, 'name', v ) ); } } ),
								el( RichText, { tagName: 'div', className: 'aether-howto__text', value: step.text, placeholder: __( 'What to do in this step', 'aether-seo' ), onChange: function ( v ) { set( update( steps, i, 'text', v ) ); } } ),
								rowTools( steps, i, set, __( 'Remove step', 'aether-seo' ) )
							);
						} )
					),
					el( c.Button, { variant: 'secondary', onClick: function () { set( steps.concat( [ { name: '', text: '' } ] ) ); } }, __( 'Add step', 'aether-seo' ) )
				)
			);
		},
		save: function ( props ) {
			return el( 'div', useBlockProps.save( { className: 'aether-howto' } ),
				el( 'ol', { className: 'aether-howto__steps' },
					props.attributes.steps.map( function ( step, i ) {
						return el( 'li', { key: i, className: 'aether-howto__step', id: 'aether-step-' + ( i + 1 ) },
							el( RichText.Content, { tagName: 'strong', className: 'aether-howto__name', value: step.name } ),
							el( RichText.Content, { tagName: 'div', className: 'aether-howto__text', value: step.text } )
						);
					} )
				)
			);
		}
	} );

	/* Table of contents */
	wp.blocks.registerBlockType( 'aether-seo/toc', {
		apiVersion: 2,
		title: __( 'Table of contents (Aether SEO)', 'aether-seo' ),
		description: __( 'Links to the headings on this page, updated as they change.', 'aether-seo' ),
		category: 'text',
		icon: 'list-view',
		keywords: [ 'toc', 'contents', 'headings' ],
		attributes: {
			title: { type: 'string', default: '' },
			levels: { type: 'array', default: [ 2, 3 ] }
		},
		edit: function ( props ) {
			var levels = props.attributes.levels;
			var headings = wp.data.useSelect( function ( select ) {
				var out = [];
				var walk = function ( blocks ) {
					blocks.forEach( function ( b ) {
						if ( 'core/heading' === b.name ) {
							var text = ( b.attributes.content && b.attributes.content.text !== undefined ? b.attributes.content.text : String( b.attributes.content || '' ) ).replace( /<[^>]+>/g, '' );
							out.push( { level: b.attributes.level || 2, text: text } );
						}
						if ( b.innerBlocks && b.innerBlocks.length ) {
							walk( b.innerBlocks );
						}
					} );
				};
				walk( select( 'core/block-editor' ).getBlocks() );
				return out;
			}, [] ).filter( function ( h ) { return levels.indexOf( h.level ) !== -1 && h.text; } );
			var top = headings.length ? Math.min.apply( null, headings.map( function ( h ) { return h.level; } ) ) : 2;
			return el( Fragment, null,
				el( InspectorControls, null,
					el( c.PanelBody, { title: __( 'Settings', 'aether-seo' ) },
						el( c.TextControl, { label: __( 'Title', 'aether-seo' ), value: props.attributes.title, onChange: function ( v ) { props.setAttributes( { title: v } ); } } ),
						[ 2, 3, 4, 5, 6 ].map( function ( n ) {
							return el( c.CheckboxControl, {
								key: n,
								label: 'H' + n,
								checked: levels.indexOf( n ) !== -1,
								onChange: function ( on ) {
									var next = levels.filter( function ( l ) { return l !== n; } );
									if ( on ) {
										next.push( n );
									}
									props.setAttributes( { levels: next.sort() } );
								}
							} );
						} )
					)
				),
				el( 'div', useBlockProps(),
					el( 'nav', { className: 'aether-toc' },
						props.attributes.title ? el( 'p', { className: 'aether-toc__title' }, props.attributes.title ) : null,
						headings.length
							? el( 'ul', null, headings.map( function ( h, i ) { return el( 'li', { key: i, className: 'aether-toc__l' + ( h.level - top ) }, h.text ); } ) )
							: el( 'p', { className: 'aether-toc__empty' }, __( 'Add headings to the page: they appear here.', 'aether-seo' ) )
					)
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
