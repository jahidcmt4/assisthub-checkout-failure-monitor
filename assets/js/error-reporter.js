/**
 * Reports JavaScript errors from the cart and checkout pages.
 *
 * Runs on customer pages, so it must never throw or slow the page down.
 */
( function () {
	'use strict';

	var config = window.cmfwcReporter;
	var MAX_REPORTS = 5;
	var sent = {};
	var count = 0;

	if ( ! config || ! window.navigator.sendBeacon || ! window.FormData ) {
		return;
	}

	function isIgnored( message, source ) {
		// Cross-origin scripts hide their details, so these reports are not actionable.
		if ( ! message || /^script error\.?$/i.test( message ) ) {
			return true;
		}
		// Browser extensions run on the page but are not the store's code.
		return /^(chrome|moz|safari|safari-web)-extension:/i.test( source || '' );
	}

	function report( message, source, line ) {
		var key = message + '|' + source + '|' + line;

		if ( count >= MAX_REPORTS || sent[ key ] || isIgnored( message, source ) ) {
			return;
		}

		sent[ key ] = true;
		count++;

		var data = new window.FormData();
		data.append( 'action', config.action );
		data.append( 'nonce', config.nonce );
		data.append( 'message', String( message ).slice( 0, 500 ) );
		data.append( 'source', source || '' );
		data.append( 'line', line || 0 );
		data.append( 'page', window.location.origin + window.location.pathname );

		window.navigator.sendBeacon( config.ajaxUrl, data );
	}

	window.addEventListener( 'error', function ( event ) {
		// Failed image and script loads also fire here, but without a message.
		if ( event.message ) {
			report( event.message, event.filename, event.lineno );
		}
	} );

	window.addEventListener( 'unhandledrejection', function ( event ) {
		var reason = event.reason;
		var message = reason && reason.message ? reason.message : String( reason );
		report( 'Unhandled promise rejection: ' + message, '', 0 );
	} );
} )();
