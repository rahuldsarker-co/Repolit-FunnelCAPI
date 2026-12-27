<?php
/**
 * REST API endpoints under the funnel-capi/v1 namespace.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles FunnelCAPI REST endpoints.
 */
class FCAPI_REST {

	public const NAMESPACE = 'funnel-capi/v1';

	private const ALLOWED_PUBLIC_EVENTS = array(
		'PageView',
		'ViewContent',
		'AddToCart',
		'InitiateCheckout',
		'Lead',
		'Contact',
		'CompleteRegistration',
		'SubmitApplication',
	);

	/**
	 * Registers admin and storefront REST routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage_woocommerce' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage_woocommerce' ),
					'args'                => array(
						'pixel_id'           => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'access_token'       => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'clear_access_token' => array(
							'type' => 'boolean',
						),
						'test_event_code'    => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'consent_required'   => array(
							'type' => 'boolean',
						),
						'consent_cookie'     => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'consent_js_hook'    => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'track_leads'        => array(
							'type' => 'boolean',
						),
						'purchase_statuses'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/test-event',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'send_test_event' ),
				'permission_callback' => array( __CLASS__, 'can_manage_woocommerce' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/event',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'ingest_event' ),
				'permission_callback' => array( __CLASS__, 'verify_public_origin' ),
				'args'                => array(
					'event_name'       => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'event_id'         => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'event_source_url' => array(
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					),
					'event_value'      => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'custom_data'      => array(
						'type' => 'object',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/summary',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_summary' ),
				'permission_callback' => array( __CLASS__, 'can_manage_woocommerce' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_logs' ),
				'permission_callback' => array( __CLASS__, 'can_manage_woocommerce' ),
			)
		);
	}

	/**
	 * Permission callback for admin endpoints (supports both WooCommerce stores and standalone WP sites).
	 */
	public static function can_manage_woocommerce(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Origin check for public storefront ingestion requests.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public static function verify_public_origin( WP_REST_Request $request ): bool {
		$site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$origin    = (string) ( $request->get_header( 'origin' ) ?? '' );
		$referer   = (string) ( $request->get_header( 'referer' ) ?? '' );

		if ( '' !== $origin ) {
			$origin_host = (string) wp_parse_url( $origin, PHP_URL_HOST );
			return self::hosts_match( $site_host, $origin_host );
		}

		if ( '' !== $referer ) {
			$ref_host = (string) wp_parse_url( $referer, PHP_URL_HOST );
			return self::hosts_match( $site_host, $ref_host );
		}

		$nonce = (string) ( $request->get_header( 'x-wp-nonce' ) ?? '' );
		return '' !== $nonce && false !== wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' );
	}

	/**
	 * Compares two hostnames, allowing localhost/127.0.0.1 loopback aliases.
	 */
	private static function hosts_match( string $site_host, string $client_host ): bool {
		$a = strtolower( $site_host );
		$b = strtolower( $client_host );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( hash_equals( $a, $b ) ) {
			return true;
		}
		$loopback = array( 'localhost', '127.0.0.1' );
		return in_array( $a, $loopback, true ) && in_array( $b, $loopback, true );
	}

	/**
	 * Returns public (token-masked) plugin settings.
	 */
	public static function get_settings(): WP_REST_Response {
		return new WP_REST_Response( FCAPI_Settings::get_public(), 200 );
	}

	/**
	 * Validates and persists plugin settings.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public static function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$current = FCAPI_Settings::get_public();
		$input   = array();

		if ( ! $current['pixel_id_locked'] && null !== $request->get_param( 'pixel_id' ) ) {
			$input['pixel_id'] = sanitize_text_field( (string) $request->get_param( 'pixel_id' ) );
		}

		if ( ! $current['access_token_locked'] ) {
			if ( true === (bool) $request->get_param( 'clear_access_token' ) ) {
				$input['clear_access_token'] = true;
			} elseif ( null !== $request->get_param( 'access_token' ) ) {
				$input['access_token'] = sanitize_text_field( (string) $request->get_param( 'access_token' ) );
			}
		}

		if ( null !== $request->get_param( 'test_event_code' ) ) {
			$input['test_event_code'] = sanitize_text_field( (string) $request->get_param( 'test_event_code' ) );
		}

		if ( null !== $request->get_param( 'consent_required' ) ) {
			$input['consent_required'] = rest_sanitize_boolean( $request->get_param( 'consent_required' ) );
		}

		if ( null !== $request->get_param( 'consent_cookie' ) ) {
			$input['consent_cookie'] = sanitize_text_field( (string) $request->get_param( 'consent_cookie' ) );
		}

		if ( null !== $request->get_param( 'consent_js_hook' ) ) {
			$input['consent_js_hook'] = sanitize_text_field( (string) $request->get_param( 'consent_js_hook' ) );
		}

		if ( null !== $request->get_param( 'track_leads' ) ) {
			$input['track_leads'] = rest_sanitize_boolean( $request->get_param( 'track_leads' ) );
		}

		if ( null !== $request->get_param( 'purchase_statuses' ) ) {
			$input['purchase_statuses'] = FCAPI_Settings::sanitize_purchase_statuses( $request->get_param( 'purchase_statuses' ) );
		}

		FCAPI_Settings::save( $input );

		return new WP_REST_Response( FCAPI_Settings::get_public(), 200 );
	}

	/**
	 * Dispatches a live PageView test event and returns HTTP status + fbtrace_id.
	 */
	public static function send_test_event(): WP_REST_Response {
		$result = FCAPI_CAPI::send_test_event();
		$status = ( 0 === (int) $result['http_code'] ) ? 400 : 200;

		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Ingests a browser event, records it in wp_fcapi_events, and queues CAPI.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public static function ingest_event( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		if ( self::is_rate_limited() ) {
			return new WP_REST_Response( array( 'message' => 'Rate limit exceeded.' ), 429 );
		}

		$event_name = sanitize_text_field( (string) $request->get_param( 'event_name' ) );
		$event_id   = substr( sanitize_text_field( (string) $request->get_param( 'event_id' ) ), 0, 64 );

		if ( ! in_array( $event_name, self::ALLOWED_PUBLIC_EVENTS, true ) || '' === $event_id ) {
			return new WP_REST_Response( array( 'message' => 'Invalid event payload.' ), 400 );
		}

		if ( ! FCAPI_Attribution::has_consent() ) {
			return new WP_REST_Response(
				array(
					'tracked' => false,
					'reason'  => 'consent_required',
				),
				202
			);
		}

		$raw_custom  = $request->get_param( 'custom_data' );
		$custom_data = self::sanitize_custom_data( is_array( $raw_custom ) ? $raw_custom : array() );
		$event_value = isset( $custom_data['value'] )
			? (float) $custom_data['value']
			: max( 0.0, (float) $request->get_param( 'event_value' ) );

		$source_url = substr( esc_url_raw( (string) $request->get_param( 'event_source_url' ) ), 0, 500 );
		$utms       = FCAPI_Attribution::get_utms();
		$table      = $wpdb->prefix . 'fcapi_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI events table.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE event_id = %s LIMIT 1',
				$table,
				$event_id
			)
		);

		if ( null !== $existing ) {
			return new WP_REST_Response(
				array(
					'tracked'      => true,
					'deduplicated' => true,
					'event_id'     => $event_id,
				),
				200
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom FunnelCAPI events table.
		$wpdb->insert(
			$table,
			array(
				'session_hash' => FCAPI_Attribution::get_session_hash(),
				'event_name'   => $event_name,
				'event_id'     => $event_id,
				'order_id'     => null,
				'utm_source'   => '' !== $utms['utm_source'] ? $utms['utm_source'] : null,
				'utm_campaign' => '' !== $utms['utm_campaign'] ? $utms['utm_campaign'] : null,
				'event_value'  => $event_value,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%f', '%s' )
		);

		$user_data = array(
			'client_ip_address' => FCAPI_Attribution::get_client_ip(),
			'client_user_agent' => FCAPI_Attribution::get_user_agent(),
			'fbc'               => FCAPI_Attribution::get_fbc(),
			'fbp'               => FCAPI_Attribution::get_fbp(),
		);

		if ( is_user_logged_in() && function_exists( 'wp_get_current_user' ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->ID > 0 ) {
				$user_data['em']          = (string) $user->user_email;
				$user_data['fn']          = (string) $user->first_name;
				$user_data['ln']          = (string) $user->last_name;
				$user_data['external_id'] = (string) $user->ID;
			}
		}

		FCAPI_CAPI::queue_event(
			array(
				'event_name'       => $event_name,
				'event_id'         => $event_id,
				'event_source_url' => '' !== $source_url ? $source_url : home_url( '/' ),
				'user_data'        => $user_data,
				'custom_data'      => $custom_data,
			)
		);

		return new WP_REST_Response(
			array(
				'tracked'  => true,
				'event_id' => $event_id,
			),
			200
		);
	}

	/**
	 * Returns raw 7-day funnel event counts from wp_fcapi_events.
	 */
	public static function get_summary(): WP_REST_Response {
		global $wpdb;

		$table = $wpdb->prefix . 'fcapi_events';
		$since = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI events table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT event_name, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY event_name',
				$table,
				$since
			),
			'ARRAY_A'
		);

		$counts = array(
			'PageView'             => 0,
			'ViewContent'          => 0,
			'AddToCart'            => 0,
			'InitiateCheckout'     => 0,
			'Purchase'             => 0,
			'Lead'                 => 0,
			'Contact'              => 0,
			'CompleteRegistration' => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$name = (string) ( $row['event_name'] ?? '' );
				if ( array_key_exists( $name, $counts ) ) {
					$counts[ $name ] = (int) $row['total'];
				}
			}
		}

		return new WP_REST_Response(
			array(
				'window_days' => 7,
				'counts'      => $counts,
			),
			200
		);
	}

	/**
	 * Returns the latest 50 dispatch log entries without payload_json.
	 */
	public static function get_logs(): WP_REST_Response {
		global $wpdb;

		$table = $wpdb->prefix . 'fcapi_dispatch_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI dispatch log table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, event_id, event_name, status, http_code, fbtrace_id, error_message, created_at FROM %i ORDER BY id DESC LIMIT 50',
				$table
			),
			'ARRAY_A'
		);

		$logs = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$logs[] = array(
					'id'            => (int) ( $row['id'] ?? 0 ),
					'event_id'      => (string) ( $row['event_id'] ?? '' ),
					'event_name'    => (string) ( $row['event_name'] ?? '' ),
					'status'        => (string) ( $row['status'] ?? '' ),
					'http_code'     => isset( $row['http_code'] ) ? (int) $row['http_code'] : null,
					'fbtrace_id'    => (string) ( $row['fbtrace_id'] ?? '' ),
					'error_message' => (string) ( $row['error_message'] ?? '' ),
					'created_at'    => (string) ( $row['created_at'] ?? '' ),
				);
			}
		}

		return new WP_REST_Response( array( 'logs' => $logs ), 200 );
	}

	/**
	 * Enforces a per-IP 60 requests / 60s rate limit via transients.
	 */
	private static function is_rate_limited(): bool {
		$ip = FCAPI_Attribution::get_client_ip();
		if ( '' === $ip ) {
			return false;
		}

		$key   = 'fcapi_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 16 );
		$count = (int) get_transient( $key );
		if ( $count >= 60 ) {
			return true;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Sanitizes allowlisted custom_data fields from public event payloads.
	 *
	 * @param array<string, mixed> $raw Raw custom_data input.
	 * @return array<string, mixed>
	 */
	private static function sanitize_custom_data( array $raw ): array {
		$clean = array();

		if ( isset( $raw['content_ids'] ) && is_array( $raw['content_ids'] ) ) {
			$clean['content_ids'] = array_values(
				array_slice(
					array_map( static fn( $v ) => sanitize_text_field( (string) $v ), $raw['content_ids'] ),
					0,
					50
				)
			);
		}
		if ( isset( $raw['content_type'] ) ) {
			$clean['content_type'] = sanitize_text_field( (string) $raw['content_type'] );
		}
		if ( isset( $raw['content_name'] ) ) {
			$clean['content_name'] = substr( sanitize_text_field( (string) $raw['content_name'] ), 0, 128 );
		}
		if ( isset( $raw['currency'] ) ) {
			$clean['currency'] = strtoupper( substr( sanitize_text_field( (string) $raw['currency'] ), 0, 8 ) );
		}
		if ( isset( $raw['value'] ) ) {
			$clean['value'] = max( 0.0, (float) $raw['value'] );
		}
		if ( isset( $raw['num_items'] ) ) {
			$clean['num_items'] = max( 0, (int) $raw['num_items'] );
		}

		return $clean;
	}
}
