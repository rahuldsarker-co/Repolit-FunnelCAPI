const FEATURES = [
	{
		name: 'WordPress Lead & Form CAPI',
		detail: 'Contact Form 7, WPForms, Fluent, Gravity, Elementor & [data-fcapi-event]',
		free: 'Included',
		pro: 'Included',
	},
	{
		name: 'Meta Pixel & CAPI Events',
		detail: 'PageView, ViewContent, AddToCart, InitiateCheckout, Purchase',
		free: 'Included',
		pro: 'Included',
	},
	{
		name: 'Deterministic Deduplication',
		detail: 'Shared event_id + HPOS-safe order_{id}_{hash} key',
		free: 'Included',
		pro: 'Included',
	},
	{
		name: 'Order-Status Gate & Recovery',
		detail: 'Filter unpaid/failed/COD orders and recover delayed gateway payments',
		free: 'Included',
		pro: 'Included',
	},
	{
		name: 'Async Queue & Encrypted BYOK',
		detail: 'Action Scheduler dispatch, salted storage & wp-config overrides',
		free: 'Included',
		pro: 'Included',
	},
	{
		name: 'Consent Gate',
		detail: 'Pause tracking by cookie or JS check',
		free: 'Cookie or JS hook',
		pro: 'CMP presets + role & IP exclusions',
	},
	{
		name: 'Analytics & Funnel View',
		detail: 'Storefront drop-off and revenue attribution',
		free: '7-day event counts',
		pro: 'Interactive funnel, drop-off loss & UTM filters',
	},
	{
		name: 'Dispatch Logs & Debugging',
		detail: 'Meta Graph API status and trace visibility',
		free: 'Last 50 entries',
		pro: '90-day payload JSON inspector & resend',
	},
	{
		name: 'Multi-Pixel Routing',
		detail: 'Route events to different Meta Pixels',
		free: 'Single global pixel',
		pro: 'Category & tag-based routing rules',
	},
	{
		name: 'EMQ Health & Order UTMs',
		detail: 'Match parameter coverage and order attribution',
		free: '-',
		pro: 'Live EMQ scorecard, order UTMs & offline CSV',
	},
	{
		name: 'Auto-Retries & Failure Alerts',
		detail: 'Recovery and alerts on 4xx/5xx API failures',
		free: '-',
		pro: 'Exponential retries + Slack & email alerts',
	},
	{
		name: 'Multi-Platform Adapters',
		detail: 'Server-side event forwarding beyond Meta',
		free: '-',
		pro: 'GA4, Google Ads & TikTok Events API',
	},
	{
		name: 'White-Label & Audit Export',
		detail: 'Client reporting and branding controls',
		free: '-',
		pro: 'White-label UI + HTML/PDF & CSV audit export',
	},
];

export default function CompareCard() {
	return (
		<section className="fcapi-panel">
			<div className="fcapi-panel-head">
				<div>
					<h2 className="fcapi-section-title">
						FunnelCAPI Free &amp; Pro
					</h2>
					<p className="fcapi-subtitle">
						The free plugin includes complete standalone Meta Pixel
						and CAPI tracking. The separate FunnelCAPI Pro add-on
						attaches to core WordPress hooks to add the capabilities
						below.
					</p>
				</div>
			</div>

			<div className="fcapi-table-wrap">
				<table className="fcapi-table">
					<thead>
						<tr>
							<th>Capability</th>
							<th>Free Core</th>
							<th>Pro Add-On</th>
						</tr>
					</thead>
					<tbody>
						{ FEATURES.map( ( row ) => (
							<tr key={ row.name }>
								<td>
									<div className="fcapi-compare-name">
										{ row.name }
									</div>
									<div className="fcapi-help">
										{ row.detail }
									</div>
								</td>
								<td>
									{ row.free === 'Included' ? (
										<span className="fcapi-badge">
											{ row.free }
										</span>
									) : (
										row.free
									) }
								</td>
								<td>
									{ row.pro === 'Included' ? (
										<span className="fcapi-badge">
											{ row.pro }
										</span>
									) : (
										row.pro
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>

			<p className="fcapi-footnote">
				All tracking features in FunnelCAPI Free run without limits or
				locked options. Activate the FunnelCAPI Pro add-on plugin when
				you need multi-pixel routing, funnel analytics, or platform
				adapters.
			</p>
		</section>
	);
}
