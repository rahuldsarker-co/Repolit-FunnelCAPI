( function () {
	'use strict';

	const cfg = window.fcapiConfig;
	if ( ! cfg || ! cfg.pixelId ) {
		return;
	}

	function getCookie( name ) {
		if ( ! name ) {
			return '';
		}
		const prefix = name + '=';
		const parts = document.cookie.split( '; ' );
		for ( let i = 0; i < parts.length; i++ ) {
			if ( parts[ i ].indexOf( prefix ) === 0 ) {
				return decodeURIComponent( parts[ i ].slice( prefix.length ) );
			}
		}
		return '';
	}

	function evalJsHook( path ) {
		if ( ! path ) {
			return false;
		}
		let cur = window;
		const keys = path.replace( /^window\./, '' ).split( '.' );
		for ( let i = 0; i < keys.length; i++ ) {
			if ( cur === null || cur === undefined ) {
				return false;
			}
			cur = cur[ keys[ i ] ];
		}
		return typeof cur === 'function' ? Boolean( cur() ) : Boolean( cur );
	}

	function hasConsent() {
		if ( cfg.blocked ) {
			return false;
		}
		if ( ! cfg.consentRequired ) {
			return cfg.serverConsent !== false;
		}
		if ( cfg.consentCookie ) {
			const val = getCookie( cfg.consentCookie ).toLowerCase();
			if ( val ) {
				if (
					[ '0', 'false', 'no', 'deny', 'denied', 'reject' ].includes(
						val
					) ||
					( cfg.consentDeny &&
						val.indexOf( cfg.consentDeny.toLowerCase() ) !== -1 )
				) {
					return false;
				}
				if ( cfg.consentMatch ) {
					const ok = String( cfg.consentMatch )
						.toLowerCase()
						.split( ',' )
						.some( ( tok ) => tok && val.indexOf( tok ) !== -1 );
					return ok;
				}
				return true;
			}
		}
		if ( cfg.consentJsHook && evalJsHook( cfg.consentJsHook ) ) {
			return true;
		}
		return Boolean( cfg.serverConsent );
	}

	function uuid() {
		if ( window.crypto && typeof window.crypto.randomUUID === 'function' ) {
			return window.crypto.randomUUID();
		}
		return (
			'fc_' +
			Date.now().toString( 36 ) +
			'_' +
			Math.random().toString( 36 ).slice( 2, 10 )
		);
	}

	let pixelLoaded = false;
	function ensurePixel() {
		if ( pixelLoaded ) {
			return;
		}
		pixelLoaded = true;
		if ( ! window.fbq ) {
			const n = function () {
				if ( n.callMethod ) {
					n.callMethod.apply( n, arguments );
				} else {
					n.queue.push( arguments );
				}
			};
			n.push = n;
			n.loaded = true;
			n.version = '2.0';
			n.queue = [];
			window.fbq = n;
			const s = document.createElement( 'script' );
			s.async = true;
			s.src = 'https://connect.facebook.net/en_US/fbevents.js';
			document.head.appendChild( s );
		}
		window.fbq( 'init', cfg.pixelId );
	}

	function sendServerEvent( eventName, eventId, customData ) {
		if ( ! cfg.endpoint ) {
			return;
		}
		const body = JSON.stringify( {
			event_name: eventName,
			event_id: eventId,
			event_source_url: window.location.href,
			custom_data: customData || {},
		} );
		if ( window.fetch ) {
			window
				.fetch( cfg.endpoint, {
					method: 'POST',
					credentials: 'same-origin',
					keepalive: true,
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce || '',
					},
					body,
				} )
				.catch( function () {} );
		}
	}

	function track( eventName, customData, fixedId ) {
		if ( ! hasConsent() ) {
			return;
		}
		ensurePixel();
		const eventId = fixedId || uuid();
		window.fbq( 'track', eventName, customData || {}, {
			eventID: eventId,
		} );
		if ( ! fixedId ) {
			sendServerEvent( eventName, eventId, customData );
		}
	}

	if ( ! hasConsent() ) {
		return;
	}

	track( 'PageView', {} );

	if ( cfg.pageEvent && cfg.pageEvent.event_name ) {
		track( cfg.pageEvent.event_name, cfg.pageEvent.data || {} );
	}

	if ( cfg.purchaseEvent && cfg.purchaseEvent.event_id ) {
		const key = 'fcapi_px_' + cfg.purchaseEvent.event_id;
		try {
			if ( ! window.sessionStorage.getItem( key ) ) {
				window.sessionStorage.setItem( key, '1' );
				track(
					'Purchase',
					cfg.purchaseEvent.data || {},
					cfg.purchaseEvent.event_id
				);
			}
		} catch {
			track(
				'Purchase',
				cfg.purchaseEvent.data || {},
				cfg.purchaseEvent.event_id
			);
		}
	}

	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target || ! e.target.closest ) {
			return;
		}
		const custom = e.target.closest( '[data-fcapi-event]' );
		if ( custom ) {
			const evName = custom.getAttribute( 'data-fcapi-event' );
			if ( evName ) {
				track( evName, {
					content_name: (
						custom.getAttribute( 'data-fcapi-label' ) ||
						custom.textContent ||
						''
					)
						.trim()
						.slice( 0, 64 ),
				} );
			}
			return;
		}
		const btn = e.target.closest(
			'.add_to_cart_button[data-product_id], button[name="add-to-cart"]'
		);
		if ( ! btn ) {
			return;
		}
		const pid = btn.getAttribute( 'data-product_id' ) || btn.value;
		if ( pid ) {
			track( 'AddToCart', {
				content_ids: [ String( pid ) ],
				content_type: 'product',
				currency: cfg.currency || 'USD',
			} );
		}
	} );

	if ( cfg.trackLeads ) {
		document.addEventListener(
			'submit',
			function ( e ) {
				const f = e.target;
				if ( ! f || f.tagName !== 'FORM' ) {
					return;
				}
				if (
					f.getAttribute( 'role' ) === 'search' ||
					/search|login|comment|checkout|cart/i.test(
						( f.id || '' ) + ' ' + ( f.className || '' )
					)
				) {
					return;
				}
				const label =
					f.getAttribute( 'aria-label' ) ||
					f.getAttribute( 'name' ) ||
					f.id ||
					'WordPress Form';
				const data = { content_name: String( label ).slice( 0, 64 ) };
				// These forms also send the Lead from PHP, so fire only the Pixel
				// here and hand its event ID to the server hook to deduplicate.
				if (
					f.matches(
						'.wpcf7-form,.wpforms-form,.frm-fluent-form,.elementor-form,[id^="gform_"]'
					)
				) {
					const eventId = uuid();
					document.cookie =
						'fcapi_lead_eid=' +
						eventId +
						';path=/;max-age=60;SameSite=Lax';
					track( 'Lead', data, eventId );
					return;
				}
				track( 'Lead', data );
			},
			true
		);
	}

	if ( window.fetch ) {
		const origFetch = window.fetch;
		window.fetch = function ( input, init ) {
			const url =
				typeof input === 'string'
					? input
					: ( input && input.url ) || '';
			const res = origFetch.apply( this, arguments );
			if ( url.indexOf( '/wc/store/v1/cart/add-item' ) !== -1 ) {
				res.then( function ( r ) {
					if ( r && r.ok ) {
						let pid = '';
						try {
							const parsed =
								init && init.body
									? JSON.parse( init.body )
									: {};
							pid = parsed.id ? String( parsed.id ) : '';
						} catch {}
						track( 'AddToCart', {
							content_ids: pid ? [ pid ] : [],
							content_type: 'product',
							currency: cfg.currency || 'USD',
						} );
					}
				} ).catch( function () {} );
			}
			return res;
		};
	}

	window.fcapiTrack = track;
	window.fcapiTracker = { version: '1.0.0', track };
} )();
