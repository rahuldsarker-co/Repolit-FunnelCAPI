import { useEffect, useState, useCallback } from '@wordpress/element';

const WOO_STEPS = [
	{ key: 'ViewContent', label: 'ViewContent' },
	{ key: 'AddToCart', label: 'AddToCart' },
	{ key: 'InitiateCheckout', label: 'InitiateCheckout' },
	{ key: 'Purchase', label: 'Purchase' },
];

const LEAD_STEPS = [
	{ key: 'PageView', label: 'PageView' },
	{ key: 'Lead', label: 'Lead' },
	{ key: 'Contact', label: 'Contact' },
	{ key: 'CompleteRegistration', label: 'CompleteRegistration' },
];

export default function SummaryCard( {
	restUrl,
	nonce,
	hasWooCommerce = true,
} ) {
	const [ counts, setCounts ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const steps = hasWooCommerce ? WOO_STEPS : LEAD_STEPS;

	const loadSummary = useCallback( async () => {
		setLoading( true );
		setError( '' );
		try {
			const res = await window.fetch( `${ restUrl }/summary`, {
				headers: { 'X-WP-Nonce': nonce },
			} );
			const data = await res.json();
			if ( ! res.ok ) {
				throw new Error( data.message || 'Failed to load summary.' );
			}
			setCounts( data.counts || {} );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
	}, [ restUrl, nonce ] );

	useEffect( () => {
		loadSummary();
	}, [ loadSummary ] );

	const totalTracked = counts
		? steps.reduce( ( sum, s ) => sum + ( counts[ s.key ] || 0 ), 0 )
		: 0;

	return (
		<section className="fcapi-panel">
			<div className="fcapi-panel-head">
				<div>
					<h2 className="fcapi-section-title">
						7-Day Funnel Summary
					</h2>
					<p className="fcapi-subtitle">
						Raw event counts recorded over the last 7 days.
					</p>
				</div>
				<button
					type="button"
					className="fcapi-btn"
					disabled={ loading }
					onClick={ loadSummary }
				>
					{ loading ? 'Refreshing...' : 'Refresh' }
				</button>
			</div>

			{ error && (
				<div className="fcapi-status fcapi-status--error">
					{ error }
				</div>
			) }

			{ ! error && loading && ! counts && (
				<div className="fcapi-empty">Loading 7-day counts...</div>
			) }

			{ ! error && counts && (
				<>
					<div className="fcapi-stats">
						{ steps.map( ( step ) => (
							<div key={ step.key } className="fcapi-stat">
								<div className="fcapi-stat-label">
									{ step.label }
								</div>
								<div className="fcapi-stat-value">
									{ counts[ step.key ] || 0 }
								</div>
							</div>
						) ) }
					</div>
					<p className="fcapi-footnote">
						{ hasWooCommerce ? (
							<>
								PageView (7d):{ ' ' }
								<strong>{ counts.PageView || 0 }</strong>{ ' ' }
								&middot; Lead (7d):{ ' ' }
								<strong>{ counts.Lead || 0 }</strong>
							</>
						) : (
							<>
								Tracked Lead &amp; PageView total:{ ' ' }
								<strong>{ totalTracked }</strong>
							</>
						) }
						{ totalTracked === 0
							? ' — No conversion events recorded yet.'
							: '' }
					</p>
				</>
			) }
		</section>
	);
}
