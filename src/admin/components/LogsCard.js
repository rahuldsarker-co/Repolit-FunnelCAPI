import { useEffect, useState, useCallback } from '@wordpress/element';

export default function LogsCard( { restUrl, nonce } ) {
	const [ logs, setLogs ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );

	const loadLogs = useCallback( async () => {
		setLoading( true );
		setError( '' );
		try {
			const res = await window.fetch( `${ restUrl }/logs`, {
				headers: { 'X-WP-Nonce': nonce },
			} );
			const data = await res.json();
			if ( ! res.ok ) {
				throw new Error( data.message || 'Failed to load logs.' );
			}
			setLogs( Array.isArray( data.logs ) ? data.logs : [] );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
	}, [ restUrl, nonce ] );

	useEffect( () => {
		loadLogs();
	}, [ loadLogs ] );

	return (
		<section className="fcapi-panel">
			<div className="fcapi-panel-head">
				<div>
					<h2 className="fcapi-section-title">
						Recent Dispatch Logs
					</h2>
					<p className="fcapi-subtitle">
						Latest 50 asynchronous Meta CAPI dispatch entries.
					</p>
				</div>
				<button
					type="button"
					className="fcapi-btn"
					disabled={ loading }
					onClick={ loadLogs }
				>
					{ loading ? 'Loading...' : 'Refresh' }
				</button>
			</div>

			{ error && (
				<div className="fcapi-status fcapi-status--error">
					{ error }
				</div>
			) }

			{ ! error && loading && ! logs && (
				<div className="fcapi-empty">Loading dispatch logs...</div>
			) }

			{ ! error && logs && logs.length === 0 && (
				<div className="fcapi-empty">
					No dispatch entries yet. Use &ldquo;Send Test Event&rdquo;
					on Setup or visit the store.
				</div>
			) }

			{ ! error && logs && logs.length > 0 && (
				<div className="fcapi-table-wrap">
					<table className="fcapi-table">
						<thead>
							<tr>
								<th>Event</th>
								<th>Status</th>
								<th>HTTP</th>
								<th>Trace ID</th>
								<th>Timestamp (UTC)</th>
							</tr>
						</thead>
						<tbody>
							{ logs.map( ( row ) => (
								<tr key={ row.id }>
									<td>{ row.event_name }</td>
									<td>
										<span className="fcapi-badge">
											{ row.status }
										</span>
									</td>
									<td className="fcapi-mono">
										{ row.http_code !== null
											? row.http_code
											: '-' }
									</td>
									<td className="fcapi-mono">
										{ row.fbtrace_id ||
											row.error_message ||
											'-' }
									</td>
									<td className="fcapi-mono">
										{ row.created_at }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
		</section>
	);
}
