/**
 * Candar Toolkit: Görünüm > Candar Demo Import. İçe aktarma ve kaldırma adım adım (admin-ajax), hareketli ilerleme çubuğu.
 */
( function () {
	'use strict';

	var cfg = window.candarToolkitDemo;
	if ( ! cfg ) {
		return;
	}
	var t = cfg.i18n;
	var root = document.querySelector( '.ctk-demo' );
	if ( ! root ) {
		return;
	}
	var box = root.querySelector( '[data-ctk-demo-progress]' );
	var label = root.querySelector( '[data-ctk-demo-label]' );
	var bar = root.querySelector( '[data-ctk-demo-bar]' );
	var track = root.querySelector( '[data-ctk-demo-track]' );
	var err = root.querySelector( '[data-ctk-demo-error]' );
	var cont = root.querySelector( '[data-ctk-demo-continue]' );
	var reload = root.querySelector( '[data-ctk-demo-reload]' );
	var busy = false;
	var last = null;

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json().catch( function () {
				throw new Error( t.network );
			} );
		} );
	}

	function show( text, percent ) {
		root.querySelectorAll( '[data-ctk-demo-panel]' ).forEach( function ( p ) {
			p.hidden = true;
		} );
		box.hidden = false;
		err.hidden = true;
		cont.hidden = true;
		reload.hidden = true;
		label.textContent = text;
		moving( true );
		if ( 'number' === typeof percent ) {
			bar.value = percent;
		}
	}

	// Moving stripes while a step runs; still when the job stops.
	function moving( on ) {
		if ( track ) {
			track.classList.toggle( 'is-busy', on );
		}
	}

	function fail( message, retry ) {
		busy = false;
		moving( false );
		err.hidden = false;
		err.textContent = t.failed + ' ' + message;
		last = retry || null;
		cont.hidden = ! retry;
		reload.hidden = false;
	}

	function finished( text ) {
		busy = false;
		moving( false );
		label.textContent = text;
		bar.value = 100;
		reload.hidden = false;
		window.location.assign( cfg.url );
	}

	function step() {
		post( 'candar_toolkit_demo_step' ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				fail( r && r.data ? r.data : t.network, step );
				return;
			}
			label.textContent = r.data.label;
			bar.value = r.data.percent;
			if ( r.data.done ) {
				finished( t.done );
				return;
			}
			step();
		} ).catch( function () {
			fail( t.network, step );
		} );
	}

	function start() {
		var confirmBox = root.querySelector( '[data-ctk-demo-confirm]' );
		var data = { confirm: confirmBox && confirmBox.checked ? '1' : '0' };
		show( t.starting, 0 );
		post( 'candar_toolkit_demo_start', data ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				fail( r && r.data ? r.data : t.network, null );
				return;
			}
			label.textContent = r.data.label;
			step();
		} ).catch( function () {
			fail( t.network, null );
		} );
	}

	function remove( then ) {
		show( t.removing, 0 );
		var n = 0;
		function next() {
			post( 'candar_toolkit_demo_remove' ).then( function ( r ) {
				if ( ! r || ! r.success ) {
					fail( r && r.data ? r.data : t.network, next );
					return;
				}
				n += r.data.removed;
				label.textContent = t.removing + ' ' + n;
				bar.value = Math.min( 95, bar.value + 10 );
				if ( r.data.done ) {
					if ( then ) {
						then();
					} else {
						finished( t.removed );
					}
					return;
				}
				next();
			} ).catch( function () {
				fail( t.network, next );
			} );
		}
		next();
	}

	root.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( 'button' );
		if ( ! el || busy ) {
			return;
		}
		if ( el.hasAttribute( 'data-ctk-demo-import' ) ) {
			var confirmBox = root.querySelector( '[data-ctk-demo-confirm]' );
			if ( '1' === el.getAttribute( 'data-ctk-demo-needs-confirm' ) && ( ! confirmBox || ! confirmBox.checked ) ) {
				if ( confirmBox ) {
					confirmBox.focus();
				}
				window.alert( t.confirmSite );
				return;
			}
			busy = true;
			start();
		} else if ( el.hasAttribute( 'data-ctk-demo-resume' ) ) {
			busy = true;
			show( t.starting );
			step();
		} else if ( el.hasAttribute( 'data-ctk-demo-cancel' ) ) {
			busy = true;
			post( 'candar_toolkit_demo_cancel' ).then( function () {
				window.location.assign( cfg.url );
			} );
		} else if ( el.hasAttribute( 'data-ctk-demo-remove' ) ) {
			e.preventDefault();
			if ( ! window.confirm( t.confirmRemove ) ) {
				return;
			}
			busy = true;
			remove( null );
		} else if ( el.hasAttribute( 'data-ctk-demo-reimport' ) ) {
			if ( ! window.confirm( t.confirmRemove ) ) {
				return;
			}
			busy = true;
			remove( function () {
				post( 'candar_toolkit_demo_start', { confirm: '1' } ).then( function ( r ) {
					if ( ! r || ! r.success ) {
						fail( r && r.data ? r.data : t.network, null );
						return;
					}
					label.textContent = r.data.label;
					bar.value = 0;
					step();
				} ).catch( function () {
					fail( t.network, null );
				} );
			} );
		} else if ( el.hasAttribute( 'data-ctk-demo-continue' ) && last ) {
			busy = true;
			err.hidden = true;
			cont.hidden = true;
			moving( true );
			last();
		}
	} );
}() );
