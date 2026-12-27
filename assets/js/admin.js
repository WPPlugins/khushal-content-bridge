( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-khushal-content-bridge-copy]' );
		if ( button ) {
			var source = document.querySelector( button.getAttribute( 'data-khushal-content-bridge-copy' ) );
			if ( source && navigator.clipboard ) {
				var label = button.getAttribute( 'data-khushal-content-bridge-label' ) || button.textContent;
				button.setAttribute( 'data-khushal-content-bridge-label', label );
				navigator.clipboard.writeText( source.textContent ).then( function () {
					button.textContent = 'Copied';
					window.setTimeout( function () {
						button.textContent = label;
					}, 2000 );
				} );
			}
		}
		var confirmation = event.target.closest( '[data-khushal-content-bridge-confirm]' );
		if ( confirmation && ! window.confirm( confirmation.getAttribute( 'data-khushal-content-bridge-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
