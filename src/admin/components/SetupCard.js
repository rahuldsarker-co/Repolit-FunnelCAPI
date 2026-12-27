import { useState } from '@wordpress/element';

export default function SetupCard( {
	initialSettings,
	restUrl,
	nonce,
	hasWooCommerce = true,
	onSaved,
} ) {
	const [ pixelId, setPixelId ] = useState( initialSettings.pixel_id || '' );
	const [ accessToken, setAccessToken ] = useState( '' );
	const [ hasSavedToken, setHasSavedToken ] = useState(
		Boolean( initialSettings.has_access_token )
	);
	const [ testEventCode, setTestEventCode ] = useState(
		initialSettings.test_event_code || ''
	);
	const [ consentRequired, setConsentRequired ] = useState(
		Boolean( initialSettings.consent_required )
	);
	const [ consentCookie, setConsentCookie ] = useState(
		initialSettings.consent_cookie || ''
	);
	const [ consentJsHook, setConsentJsHook ] = useState(
		initialSettings.consent_js_hook || ''
	);
	const [ trackLeads, setTrackLeads ] = useState(
		initialSettings.track_leads !== undefined
			? Boolean( initialSettings.track_leads )
			: true
	);
	const [ purchaseStatuses, setPurchaseStatuses ] = useState(
		Array.isArray( initialSettings.purchase_statuses ) &&
			initialSettings.purchase_statuses.length > 0
			? initialSettings.purchase_statuses
			: [ 'processing', 'completed' ]
	);
	const [ saving, setSaving ] = useState( false );
	const [ testing, setTesting ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ testResult, setTestResult ] = useState( null );

	const pixelLocked = Boolean( initialSettings.pixel_id_locked );
	const tokenLocked = Boolean( initialSettings.access_token_locked );

	async function handleSave( event ) {
		event.preventDefault();
		setSaving( true );
		setNotice( null );

		try {
			const payload = {
				test_event_code: testEventCode,
				consent_required: consentRequired,
				consent_cookie: consentCookie,
				consent_js_hook: consentJsHook,
				track_leads: trackLeads,
				purchase_statuses:
					purchaseStatuses.length > 0
						? purchaseStatuses
						: [ 'processing', 'completed' ],
			};
			if ( ! pixelLocked ) {
				payload.pixel_id = pixelId;
			}
			if ( ! tokenLocked && accessToken.trim() !== '' ) {
				payload.access_token = accessToken.trim();
			}

			const response = await window.fetch( `${ restUrl }/settings`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( payload ),
			} );

			const data = await response.json();
			if ( ! response.ok ) {
				throw new Error( data.message || 'Failed to save settings.' );
			}

			setPixelId( data.pixel_id || '' );
			setHasSavedToken( Boolean( data.has_access_token ) );
			setAccessToken( '' );
			if ( data.track_leads !== undefined ) {
				setTrackLeads( Boolean( data.track_leads ) );
			}
			if ( Array.isArray( data.purchase_statuses ) ) {
				setPurchaseStatuses( data.purchase_statuses );
			}
			if ( onSaved ) {
				onSaved( data );
			}
			setNotice( { type: 'ok', text: 'Settings saved.' } );
		} catch ( err ) {
			setNotice( { type: 'error', text: err.message } );
		} finally {
			setSaving( false );
		}
	}

	async function handleClearToken() {
		setSaving( true );
		setNotice( null );

		try {
			const response = await window.fetch( `${ restUrl }/settings`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( { clear_access_token: true } ),
			} );

			const data = await response.json();
			if ( ! response.ok ) {
				throw new Error( data.message || 'Failed to clear token.' );
			}

			setHasSavedToken( Boolean( data.has_access_token ) );
			setAccessToken( '' );
			if ( onSaved ) {
				onSaved( data );
			}
			setNotice( { type: 'ok', text: 'Stored access token cleared.' } );
		} catch ( err ) {
			setNotice( { type: 'error', text: err.message } );
		} finally {
			setSaving( false );
		}
	}

	async function handleTestEvent() {
		setTesting( true );
		setTestResult( null );

		try {
			const response = await window.fetch( `${ restUrl }/test-event`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
			} );

			const data = await response.json();
			setTestResult( data );
		} catch ( err ) {
			setTestResult( {
				status: 'failed',
				http_code: 0,
				fbtrace_id: '',
				error_message: err.message,
			} );
		} finally {
			setTesting( false );
		}
	}

	return (
		<form className="fcapi-panel" onSubmit={ handleSave }>
			<div className="fcapi-block">
				<div className="fcapi-block-head">
					<h2 className="fcapi-block-title">Meta BYOK Credentials</h2>
					<p className="fcapi-help">
						Tokens are encrypted at rest with WordPress salts or
						overridden via FCAPI_PIXEL_ID and FCAPI_META_TOKEN in
						wp-config.php.
					</p>
				</div>

				<div className="fcapi-grid">
					<div className="fcapi-field">
						<label className="fcapi-label" htmlFor="fcapi-pixel-id">
							<span>Meta Pixel ID</span>
							{ pixelLocked && (
								<span className="fcapi-badge">
									wp-config.php
								</span>
							) }
						</label>
						<input
							id="fcapi-pixel-id"
							className="fcapi-input"
							type="text"
							value={ pixelId }
							disabled={ pixelLocked }
							onChange={ ( e ) => setPixelId( e.target.value ) }
							placeholder="123456789012345"
						/>
						<p className="fcapi-help">
							15-16 digit dataset ID from Meta Events Manager.
						</p>
					</div>

					<div className="fcapi-field">
						<label
							className="fcapi-label"
							htmlFor="fcapi-test-code"
						>
							<span>Test Event Code (optional)</span>
						</label>
						<input
							id="fcapi-test-code"
							className="fcapi-input"
							type="text"
							value={ testEventCode }
							onChange={ ( e ) =>
								setTestEventCode( e.target.value )
							}
							placeholder="TEST12345"
						/>
						<p className="fcapi-help">
							Clear before going live so real shopper events
							record normally.
						</p>
					</div>

					<div className="fcapi-field fcapi-field--full">
						<label
							className="fcapi-label"
							htmlFor="fcapi-access-token"
						>
							<span>CAPI Access Token</span>
							{ tokenLocked ? (
								<span className="fcapi-badge">
									wp-config.php
								</span>
							) : (
								hasSavedToken && (
									<span className="fcapi-badge">
										encrypted
									</span>
								)
							) }
						</label>
						<input
							id="fcapi-access-token"
							className="fcapi-input"
							type="password"
							autoComplete="off"
							value={ accessToken }
							disabled={ tokenLocked }
							onChange={ ( e ) =>
								setAccessToken( e.target.value )
							}
							placeholder={
								hasSavedToken
									? 'Saved (enter a new token to replace)'
									: 'EAAG...'
							}
						/>
					</div>
				</div>
			</div>

			<div className="fcapi-block">
				<div className="fcapi-block-head">
					<h2 className="fcapi-block-title">Privacy &amp; Consent</h2>
					<p className="fcapi-help">
						Hold Meta Pixel initialization and CAPI dispatch until
						consent evaluates true.
					</p>
				</div>

				<div className="fcapi-grid">
					<div className="fcapi-field fcapi-field--full">
						<label
							className="fcapi-check-row"
							htmlFor="fcapi-consent-required"
						>
							<input
								id="fcapi-consent-required"
								type="checkbox"
								checked={ consentRequired }
								onChange={ ( e ) =>
									setConsentRequired( e.target.checked )
								}
							/>
							<span>
								Pause Meta Pixel and CAPI until consent
								evaluates true
							</span>
						</label>
					</div>

					{ consentRequired && (
						<>
							<div className="fcapi-field">
								<label
									className="fcapi-label"
									htmlFor="fcapi-consent-cookie"
								>
									<span>Consent Cookie Name</span>
								</label>
								<input
									id="fcapi-consent-cookie"
									className="fcapi-input"
									type="text"
									value={ consentCookie }
									onChange={ ( e ) =>
										setConsentCookie( e.target.value )
									}
									placeholder="cmplz_marketing"
								/>
							</div>

							<div className="fcapi-field">
								<label
									className="fcapi-label"
									htmlFor="fcapi-consent-js"
								>
									<span>JS Consent Hook (optional)</span>
								</label>
								<input
									id="fcapi-consent-js"
									className="fcapi-input"
									type="text"
									value={ consentJsHook }
									onChange={ ( e ) =>
										setConsentJsHook( e.target.value )
									}
									placeholder="window.myConsentGranted"
								/>
							</div>
						</>
					) }
				</div>
			</div>

			<div className="fcapi-block">
				<div className="fcapi-block-head">
					<h2 className="fcapi-block-title">
						Lead &amp; Form Tracking (All WordPress Sites)
					</h2>
					<p className="fcapi-help">
						Automatically sends deduplicated Meta Lead and
						CompleteRegistration CAPI events for Contact Form 7,
						WPForms, Gravity Forms, Fluent Forms, Elementor Forms,
						standard form submissions, and [data-fcapi-event]
						triggers.
					</p>
				</div>

				<div className="fcapi-grid">
					<div className="fcapi-field fcapi-field--full">
						<label
							className="fcapi-check-row"
							htmlFor="fcapi-track-leads"
						>
							<input
								id="fcapi-track-leads"
								type="checkbox"
								checked={ trackLeads }
								onChange={ ( e ) =>
									setTrackLeads( e.target.checked )
								}
							/>
							<span>
								Track form submissions, Lead clicks, and new
								account registrations automatically
							</span>
						</label>
					</div>
				</div>
			</div>

			{ hasWooCommerce && (
				<div className="fcapi-block">
					<div className="fcapi-block-head">
						<h2 className="fcapi-block-title">
							Purchase Status Gate &amp; Recovery
						</h2>
						<p className="fcapi-help">
							Choose which WooCommerce order statuses fire
							Purchase events. Unpaid, failed, or unverified
							orders wait until they transition to an enabled
							status.
						</p>
					</div>

					<div className="fcapi-grid">
						{ [
							{
								slug: 'processing',
								label: 'Processing (paid orders — recommended)',
							},
							{
								slug: 'completed',
								label: 'Completed (fulfilled & recovered off-site orders)',
							},
							{
								slug: 'on-hold',
								label: 'On-Hold (BACS or unverified Cash on Delivery)',
							},
						].map( ( item ) => {
							const checked = purchaseStatuses.includes(
								item.slug
							);
							const id = `fcapi-status-${ item.slug }`;
							return (
								<div
									key={ item.slug }
									className="fcapi-field fcapi-field--full"
								>
									<label
										className="fcapi-check-row"
										htmlFor={ id }
									>
										<input
											id={ id }
											type="checkbox"
											checked={ checked }
											onChange={ ( e ) => {
												const next = e.target.checked
													? [
															...purchaseStatuses,
															item.slug,
														]
													: purchaseStatuses.filter(
															( s ) =>
																s !== item.slug
														);
												setPurchaseStatuses(
													next.length > 0
														? next
														: [ 'processing' ]
												);
											} }
										/>
										<span>{ item.label }</span>
									</label>
								</div>
							);
						} ) }
					</div>
				</div>
			) }

			<div className="fcapi-actions">
				<button
					type="submit"
					className="fcapi-btn fcapi-btn--primary"
					disabled={ saving }
				>
					{ saving ? 'Saving...' : 'Save Settings' }
				</button>

				<button
					type="button"
					className="fcapi-btn"
					disabled={ testing }
					onClick={ handleTestEvent }
				>
					{ testing ? 'Sending...' : 'Send Test Event' }
				</button>

				{ ! tokenLocked && hasSavedToken && (
					<button
						type="button"
						className="fcapi-btn"
						disabled={ saving }
						onClick={ handleClearToken }
					>
						Clear Stored Token
					</button>
				) }
			</div>

			{ notice && (
				<div
					className={ `fcapi-status${
						notice.type === 'error' ? ' fcapi-status--error' : ''
					}` }
				>
					{ notice.text }
				</div>
			) }

			{ testResult && (
				<div
					className={ `fcapi-status${
						testResult.status !== 'sent'
							? ' fcapi-status--error'
							: ''
					}` }
				>
					<div>
						<strong>
							Test PageView:{ ' ' }
							{ testResult.status === 'sent' ? 'Sent' : 'Failed' }
						</strong>{ ' ' }
						<span className="fcapi-mono">
							HTTP { testResult.http_code }
							{ testResult.fbtrace_id
								? ` (fbtrace_id: ${ testResult.fbtrace_id })`
								: '' }
						</span>
					</div>
					{ testResult.error_message && (
						<div className="fcapi-mono">
							{ testResult.error_message }
						</div>
					) }
				</div>
			) }
		</form>
	);
}
