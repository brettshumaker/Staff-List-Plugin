/**
 * Options page: show WordPress's toggle control for the "Use the updated design" checkbox.
 *
 * The checkbox stays in the form (hidden) and is what gets saved, so the setting works the same
 * without JavaScript. The toggle takes its label and help text from the checkbox's markup.
 *
 * @since 3.0
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.element || ! wp.components || ! wp.components.ToggleControl ) {
		return;
	}

	var el = wp.element.createElement;

	function mount( field ) {
		var input = field.querySelector( 'input[type="checkbox"]' );
		var label = input ? field.querySelector( 'label[for="' + input.id + '"]' ) : null;
		var help  = input ? field.querySelector( '#' + input.getAttribute( 'aria-describedby' ) ) : null;

		if ( ! input || ! label ) {
			return;
		}

		var labelText = label.textContent.trim();
		var helpText  = help ? help.textContent.trim() : undefined;

		function Toggle() {
			var state = wp.element.useState( input.checked );

			return el( wp.components.ToggleControl, {
				label: labelText,
				help: helpText,
				checked: state[ 0 ],
				onChange: function ( checked ) {
					input.checked = checked;
					state[ 1 ]( checked );
				},
				__nextHasNoMarginBottom: true
			} );
		}

		var container = document.createElement( 'div' );
		container.className = 'sslp-output-toggle';
		label.parentNode.insertBefore( container, label );

		// The toggle has its own label and help text, so hide the originals.
		label.hidden = true;
		if ( help ) {
			help.hidden = true;
		}

		if ( wp.element.createRoot ) {
			wp.element.createRoot( container ).render( el( Toggle ) );
		} else {
			wp.element.render( el( Toggle ), container );
		}
	}

	document.querySelectorAll( '.sslp-output-field' ).forEach( mount );
}( window.wp ) );
