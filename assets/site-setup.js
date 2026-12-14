/* global schemaEditorSetup */
/**
 * Site setup screen: add rows, switch value fields on and off, confirm deletions, and run the preview.
 * Everything from the server is written with textContent, never as HTML.
 */
( function () {
	'use strict';

	var settings = window.schemaEditorSetup || { text: {} };
	var counter = 0;

	function syncKind( select ) {
		var input = select.parentNode.querySelector( 'input[type="text"]' );
		if ( input ) {
			input.disabled = 'default' === select.value || 'off' === select.value;
		}
	}

	function addRow( button ) {
		var set = document.getElementById( button.getAttribute( 'data-se-add-row' ) );
		var rows = set ? set.querySelectorAll( '.se-row' ) : [];
		if ( ! rows.length ) {
			return;
		}
		var copy = rows[ rows.length - 1 ].cloneNode( true );
		counter += 1;
		copy.querySelectorAll( 'input, select' ).forEach( function ( field ) {
			var old = field.id;
			if ( 'SELECT' === field.tagName ) {
				field.selectedIndex = 0;
			} else {
				field.value = '';
			}
			if ( old ) {
				field.id = old + '_n' + counter;
				var label = copy.querySelector( 'label[for="' + old + '"]' );
				if ( label ) {
					label.setAttribute( 'for', field.id );
				}
			}
		} );
		set.insertBefore( copy, button );
		var first = copy.querySelector( 'select, input' );
		if ( first ) {
			first.focus();
		}
	}

	function list( title, items ) {
		var wrap = document.createElement( 'div' );
		var heading = document.createElement( 'h3' );
		heading.textContent = title;
		wrap.appendChild( heading );
		if ( ! items.length ) {
			var none = document.createElement( 'p' );
			none.textContent = settings.text.none;
			wrap.appendChild( none );
			return wrap;
		}
		var ul = document.createElement( 'ul' );
		ul.className = 'se-advice';
		items.forEach( function ( text ) {
			var li = document.createElement( 'li' );
			li.textContent = text;
			ul.appendChild( li );
		} );
		wrap.appendChild( ul );
		return wrap;
	}

	function preview( button ) {
		var output = document.getElementById( 'se_preview_output' );
		var target = document.getElementById( 'se_preview_target' );
		output.textContent = settings.text.working;
		var body = new FormData();
		body.append( 'action', 'schema_editor_setup_preview' );
		body.append( 'nonce', settings.nonce );
		body.append( 'page_type', button.getAttribute( 'data-page-type' ) );
		body.append( 'target', target.value );
		fetch( settings.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( response ) {
				output.textContent = '';
				if ( ! response || ! response.success ) {
					var message = response && response.data && response.data.message ? response.data.message : '';
					output.textContent = settings.text.failed + ' ' + message;
					return;
				}
				var data = response.data;
				var applies = document.createElement( 'p' );
				applies.textContent = settings.text.applies + ' ' + ( data.applies || settings.text.nothing );
				output.appendChild( applies );
				output.appendChild( list( settings.text.empty, data.empty.map( function ( row ) {
					return row.path + ': ' + row.reason;
				} ) ) );
				output.appendChild( list( settings.text.problems, data.problems ) );
				var heading = document.createElement( 'h3' );
				heading.textContent = settings.text.graph;
				var pre = document.createElement( 'pre' );
				pre.className = 'se-graph';
				pre.tabIndex = 0;
				pre.textContent = JSON.stringify( data.graph, null, 2 );
				output.appendChild( heading );
				output.appendChild( pre );
			} )
			.catch( function ( error ) {
				output.textContent = settings.text.failed + ' ' + error.message;
			} );
	}

	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( 'select[data-se-kind]' ) ) {
			syncKind( event.target );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '[data-se-add-row]' );
		if ( add ) {
			event.preventDefault();
			addRow( add );
			return;
		}
		if ( event.target.closest( '#se_preview_run' ) ) {
			event.preventDefault();
			preview( event.target.closest( '#se_preview_run' ) );
		}
	} );

	function problemIn( form ) {
		var found = null;
		form.querySelectorAll( 'select[data-se-kind], select[name="set_kind[]"]' ).forEach( function ( select ) {
			var input = select.parentNode.querySelector( 'input[type="text"]' );
			if ( found || ! input ) {
				return;
			}
			var value = input.value.trim();
			if ( 'json' === select.value && '' !== value ) {
				try {
					JSON.parse( value );
				} catch ( e ) {
					found = { field: input, text: settings.text.badJson };
				}
			} else if ( 'source' === select.value && '' === value && select.hasAttribute( 'data-se-kind' ) ) {
				found = { field: input, text: settings.text.noSource };
			}
		} );
		var add = form.querySelector( '#se_add' );
		if ( ! found && add && '' !== add.value.trim() ) {
			try {
				JSON.parse( add.value );
			} catch ( e ) {
				found = { field: add, text: settings.text.badJson };
			}
		}
		return found;
	}

	document.addEventListener( 'submit', function ( event ) {
		if ( event.target.classList.contains( 'se-form' ) ) {
			var problem = problemIn( event.target );
			var note = document.getElementById( 'se_form_problem' );
			if ( note ) {
				note.remove();
			}
			if ( problem ) {
				event.preventDefault();
				note = document.createElement( 'p' );
				note.id = 'se_form_problem';
				note.className = 'notice notice-error inline';
				note.setAttribute( 'role', 'alert' );
				note.textContent = problem.text;
				problem.field.insertAdjacentElement( 'afterend', note );
				problem.field.setAttribute( 'aria-invalid', 'true' );
				problem.field.focus();
				return;
			}
		}
		var key = event.target.getAttribute( 'data-se-confirm' );
		if ( key && ! window.confirm( settings.text[ key ] ) ) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key && 'se_preview_target' === event.target.id ) {
			event.preventDefault();
			preview( document.getElementById( 'se_preview_run' ) );
		}
	} );

	document.querySelectorAll( 'select[data-se-kind]' ).forEach( syncKind );
}() );
