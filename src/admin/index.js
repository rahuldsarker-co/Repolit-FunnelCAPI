import { createRoot, useState } from '@wordpress/element';
import './admin.css';
import SetupCard from './components/SetupCard';
import SummaryCard from './components/SummaryCard';
import LogsCard from './components/LogsCard';
import CompareCard from './components/CompareCard';

function App() {
	const config = window.fcapiAdmin || {};
	const initialSettings = config.settings || {};
	const tabs =
		Array.isArray( config.tabs ) && config.tabs.length > 0
			? config.tabs
			: [ { id: 'setup', label: 'Setup' } ];
	const [ activeTab, setActiveTab ] = useState( tabs[ 0 ].id );
	const [ settingsState, setSettingsState ] = useState( initialSettings );

	const isConfigured =
		Boolean( settingsState.pixel_id ) &&
		Boolean( settingsState.has_access_token );

	return (
		<div className="fcapi-shell">
			<header className="fcapi-header">
				<div className="fcapi-header-top">
					<div>
						<h1 className="fcapi-title">FunnelCAPI</h1>
						<p className="fcapi-subtitle">
							{ config.hasWooCommerce
								? 'Meta Pixel & Conversions API for WordPress & WooCommerce'
								: 'Meta Pixel & Conversions API for WordPress' }
						</p>
					</div>
					<div className="fcapi-meta-pills">
						<span
							className={ `fcapi-pill${
								isConfigured ? '' : ' fcapi-pill--muted'
							}` }
						>
							{ isConfigured
								? `Pixel ${ settingsState.pixel_id }`
								: 'Setup incomplete' }
						</span>
						{ settingsState.consent_required && (
							<span className="fcapi-pill fcapi-pill--muted">
								Consent gate active
							</span>
						) }
					</div>
				</div>

				<div
					className="fcapi-tabs"
					role="tablist"
					aria-label="FunnelCAPI sections"
				>
					{ tabs.map( ( tab ) => (
						<button
							key={ tab.id }
							type="button"
							role="tab"
							className="fcapi-tab"
							aria-selected={ activeTab === tab.id }
							onClick={ () => setActiveTab( tab.id ) }
						>
							{ tab.label }
						</button>
					) ) }
				</div>
			</header>

			{ activeTab === 'setup' && (
				<SetupCard
					initialSettings={ settingsState }
					restUrl={ config.restUrl || '' }
					nonce={ config.nonce || '' }
					hasWooCommerce={ Boolean( config.hasWooCommerce ) }
					onSaved={ setSettingsState }
				/>
			) }

			{ activeTab === 'summary' && (
				<SummaryCard
					restUrl={ config.restUrl || '' }
					nonce={ config.nonce || '' }
					hasWooCommerce={ Boolean( config.hasWooCommerce ) }
				/>
			) }

			{ activeTab === 'logs' && (
				<LogsCard
					restUrl={ config.restUrl || '' }
					nonce={ config.nonce || '' }
				/>
			) }

			{ activeTab === 'free-vs-pro' && <CompareCard /> }

			{ ! [ 'setup', 'summary', 'logs', 'free-vs-pro' ].includes(
				activeTab
			) && (
				<div
					key={ activeTab }
					id={ `fcapi-tab-panel-${ activeTab }` }
					className="fcapi-panel"
				/>
			) }
		</div>
	);
}

const rootEl = document.getElementById( 'fcapi-admin-root' );
if ( rootEl ) {
	createRoot( rootEl ).render( <App /> );
}
