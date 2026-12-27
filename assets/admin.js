/**
 * CarryTheOne Accounting Connector: the Copy buttons on the plug-in's page.
 *
 * @package CarryTheOne
 */

( function () {
	'use strict';

	var copyField = function ( event ) {
		var button = event.target.closest ? event.target.closest( '.carrytheone-copy' ) : null;
		var field;
		var copied;

		if ( ! button ) {
			return;
		}
		field = document.getElementById( button.getAttribute( 'data-target' ) );
		if ( ! field ) {
			return;
		}

		copied = function () {
			button.textContent = button.getAttribute( 'data-copied' );
		};

		field.focus();
		field.select();
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( field.value ).then( copied );
		} else if ( document.execCommand( 'copy' ) ) {
			copied();
		}
	};

	document.addEventListener( 'click', copyField );
}() );
