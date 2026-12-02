/**
 * "Write alt text with AI" in the media modal and on the attachment screen.
 * Saves the text and puts it in the alt field that is on screen.
 */
( function () {
	'use strict';
	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-aether-alt]' ) : null;
		if ( ! btn || ! window.wp || ! window.wp.apiFetch ) {
			return;
		}
		e.preventDefault();
		var id = parseInt( btn.getAttribute( 'data-aether-alt' ), 10 );
		var status = btn.parentNode.querySelector( '.aether-alt-status' );
		btn.disabled = true;
		status.textContent = __( 'Writing…', 'aether-seo' );
		window.wp.apiFetch( {
			path: '/aether-seo/v1/ai/alt',
			method: 'POST',
			data: { attachment_id: id, save: true }
		} ).then( function ( res ) {
			var fields = document.querySelectorAll( '#attachment-details-two-column-alt-text, #attachment-details-alt-text, #attachment_alt, [data-setting="alt"] textarea, [data-setting="alt"] input' );
			Array.prototype.forEach.call( fields, function ( field ) {
				field.value = res.alt;
				field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			status.textContent = __( 'Saved.', 'aether-seo' );
		} ).catch( function ( err ) {
			status.textContent = err && err.message ? err.message : __( 'The AI request failed.', 'aether-seo' );
		} ).finally( function () {
			btn.disabled = false;
		} );
	} );
}() );
