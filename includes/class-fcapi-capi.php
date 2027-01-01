<?php
/**
 * Meta Conversions API PII normalizer, Action Scheduler worker, and HTTP client.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles async Meta CAPI dispatch, PII hashing, and test-event delivery.
 */
class FCAPI_CAPI {

	public const GRAPH_API_VERSION = 'v21.0';
	public const ASYNC_HOOK        = 'fcapi_dispatch_capi_event';

	/**
	 * Normalizes and SHA-256 hashes user_data fields per Meta CAPI specification.
	 *
	 * @param array<string, mixed> $raw Raw user attributes.
	 * @return array<string, mixed>
	 */
	public static function hash_user_data( array $raw ): array {
		$hashed     = array();
		$hash_rules = array(
			'em'          => static fn( string $v ): string => strtolower( trim( $v ) ),
			'ph'          => static fn( string $v ): string => (string) preg_replace( '/\D+/', '', $v ),
			'fn'          => static fn( string $v ): string => strtolower( trim( $v ) ),
			'ln'          => static fn( string $v ): string => strtolower( trim( $v ) ),
			'ct'          => static fn( string $v ): string => (string) preg_replace( '/[^a-z0-9]/', '', strtolower( trim( $v ) ) ),
			'st'          => static fn( string $v ): string => (string) preg_replace( '/[^a-z0-9]/', '', strtolower( trim( $v ) ) ),
			'zp'          => static fn( string $v ): string => (string) preg_replace( '/[^a-z0-9]/', '', strtolower( trim( $v ) ) ),
			'country'     => static fn( string $v ): string => strtolower( trim( $v ) ),
			'external_id' => static fn( string $v ): string => strtolower( trim( $v ) ),
		);

		foreach ( $hash_rules as $key => $normalizer ) {
			if ( empty( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) ) {
				continue;
			}
			$normalized = $normalizer( (string) $raw[ $key ] );
			if ( '' === $normalized ) {
				continue;
			}
			$hashed[ $key ] = array(
				preg_match( '/^[a-f0-9]{64}$/', $normalized ) ? $normalized : hash( 'sha256', $normalized ),
			);
		}

		foreach ( array( 'client_ip_address', 'client_user_agent', 'fbc', 'fbp' ) as $plain_key ) {
			if ( ! empty( $raw[ $plain_key ] ) && is_scalar( $raw[ $plain_key ] ) ) {
				$hashed[ $plain_key ] = (string) $raw[ $plain_key ];
			}
		}

		return $hashed;
	}

	/**
	 * Queues an async CAPI event via Action Scheduler for every configured destination.
	 *
	 * @param array<string, mixed> $event_data Event payload fields.
	 * @param mixed                $order      Optional WC_Order instance.
	 * @return bool True if at least one destination was queued.
	 */
	public static function queue_event( array $event_data, mixed $order = null ): bool {
		global $wpdb;

		$settings             = FCAPI_Settings::get_all();
		$default_destinations = array();

		if ( '' !== $settings['pixel_id'] && '' !== $settings['access_token'] ) {
			$default_destinations[] = array(
				'platform'        => 'meta',
				'pixel_id'        => $settings['pixel_id'],
				'access_token'    => $settings['access_token'],
				'test_event_code' => $settings['test_event_code'],
			);
		}

		/**
		 * Filters outbound CAPI destinations before queueing.
		 *
		 * @param array<int, array<string, mixed>> $destinations Destination configs.
		 * @param array<string, mixed>             $event_data   Event payload data.
		 * @param mixed                            $order        Optional WC_Order.
		 */
		$destinations = apply_filters( 'fcapi_event_destinations', $default_destinations, $event_data, $order );
		if ( ! is_array( $destinations ) || empty( $destinations ) ) {
			return false;
		}

		$event_name = sanitize_text_field( (string) ( $event_data['event_name'] ?? '' ) );
		$event_id   = sanitize_text_field( (string) ( $event_data['event_id'] ?? '' ) );
		if ( '' === $event_name || '' === $event_id ) {
			return false;
		}

		$event_payload = self::build_meta_event_payload( $event_data );
		$queued_any    = false;
		$table         = $wpdb->prefix . 'fcapi_dispatch_log';

		foreach ( $destinations as $destination ) {
			if ( ! is_array( $destination ) ) {
				continue;
			}
			if ( ( $destination['platform'] ?? 'meta' ) !== 'meta' ) {
				continue;
			}
			if ( empty( $destination['pixel_id'] ) || empty( $destination['access_token'] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom FunnelCAPI dispatch log table.
			$wpdb->insert(
				$table,
				array(
					'event_id'   => $event_id,
					'event_name' => $event_name,
					'status'     => 'queued',
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s', '%s', '%s' )
			);

			$log_id = (int) $wpdb->insert_id;
			// Queue arguments are stored in plain text, so the token stays out of
			// them and is read from settings when the job runs.
			$args = array(
				'log_id'      => $log_id,
				'destination' => array_diff_key( $destination, array( 'access_token' => '' ) ),
				'event'       => $event_payload,
			);

			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::ASYNC_HOOK, $args, 'funnel-capi' );
			} else {
				self::handle_async_dispatch( $log_id, $destination, $event_payload );
			}

			$queued_any = true;
		}

		return $queued_any;
	}

	/**
	 * Action Scheduler worker callback that dispatches one queued Meta CAPI event.
	 *
	 * @param int                  $log_id      Dispatch log row ID.
	 * @param array<string, mixed> $destination Destination credentials.
	 * @param array<string, mixed> $event       Single Meta CAPI event object.
	 */
	public static function handle_async_dispatch( int $log_id, array $destination, array $event ): void {
		global $wpdb;

		if ( empty( $destination['access_token'] ) ) {
			$destination['access_token'] = self::get_access_token( (string) ( $destination['pixel_id'] ?? '' ) );
		}

		$result   = self::send_to_meta( $destination, $event );
		$status   = ( $result['http_code'] >= 200 && $result['http_code'] < 300 ) ? 'sent' : 'failed';
		$table    = $wpdb->prefix . 'fcapi_dispatch_log';
		$event_id = (string) ( $event['event_id'] ?? '' );
		$name     = (string) ( $event['event_name'] ?? '' );

		if ( $log_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI dispatch log table.
			$wpdb->update(
				$table,
				array(
					'status'        => $status,
					'http_code'     => $result['http_code'],
					'fbtrace_id'    => substr( (string) $result['fbtrace_id'], 0, 64 ),
					'error_message' => '' !== $result['error_message'] ? substr( (string) $result['error_message'], 0, 500 ) : null,
				),
				array( 'id' => $log_id ),
				array( '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
		}

		/**
		 * Fires after a CAPI dispatch attempt completes.
		 *
		 * @param string               $event_id   Shared deduplication ID.
		 * @param string               $event_name Event name.
		 * @param array<string, mixed> $payload    Outbound Meta request payload.
		 * @param array<string, mixed> $response   Parsed HTTP response summary.
		 */
		do_action( 'fcapi_after_event_dispatched', $event_id, $name, $result['payload'], $result );
	}

	/**
	 * Returns the configured access token for a pixel, or an empty string.
	 *
	 * @param string $pixel_id Meta Pixel ID.
	 */
	private static function get_access_token( string $pixel_id ): string {
		$settings = FCAPI_Settings::get_all();
		$token    = $pixel_id === $settings['pixel_id'] ? $settings['access_token'] : '';

		/**
		 * Filters the access token used to dispatch a queued event. Anything that adds
		 * destinations through fcapi_event_destinations must supply their tokens here.
		 *
		 * @param string $token    Token from the core settings, or empty.
		 * @param string $pixel_id Destination Pixel ID.
		 */
		return (string) apply_filters( 'fcapi_destination_access_token', $token, $pixel_id );
	}

	/**
	 * Dispatches a live PageView test event synchronously for admin verification.
	 *
	 * @return array<string, mixed>
	 */
	public static function send_test_event(): array {
		global $wpdb;

		$settings = FCAPI_Settings::get_all();
		if ( '' === $settings['pixel_id'] || '' === $settings['access_token'] ) {
			return array(
				'status'        => 'failed',
				'http_code'     => 0,
				'fbtrace_id'    => '',
				'error_message' => __( 'Meta Pixel ID and CAPI Access Token are required.', 'funnelcapi' ),
			);
		}

		$event_id = 'fcapi_test_' . bin2hex( random_bytes( 8 ) );
		$event    = self::build_meta_event_payload(
			array(
				'event_name'       => 'PageView',
				'event_id'         => $event_id,
				'event_source_url' => home_url( '/' ),
				'user_data'        => array(
					'client_user_agent' => 'FunnelCAPI/TestEvent',
				),
			)
		);

		$destination = array(
			'pixel_id'        => $settings['pixel_id'],
			'access_token'    => $settings['access_token'],
			'test_event_code' => $settings['test_event_code'],
		);

		$result = self::send_to_meta( $destination, $event );
		$status = ( $result['http_code'] >= 200 && $result['http_code'] < 300 ) ? 'sent' : 'failed';

		if ( isset( $wpdb ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom FunnelCAPI dispatch log table.
			$wpdb->insert(
				$wpdb->prefix . 'fcapi_dispatch_log',
				array(
					'event_id'      => $event_id,
					'event_name'    => 'PageView',
					'status'        => $status,
					'http_code'     => $result['http_code'],
					'fbtrace_id'    => substr( (string) $result['fbtrace_id'], 0, 64 ),
					'error_message' => '' !== $result['error_message'] ? substr( (string) $result['error_message'], 0, 500 ) : null,
					'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}

		do_action( 'fcapi_after_event_dispatched', $event_id, 'PageView', $result['payload'], $result );

		return array(
			'status'        => $status,
			'event_id'      => $event_id,
			'http_code'     => $result['http_code'],
			'fbtrace_id'    => $result['fbtrace_id'],
			'error_message' => $result['error_message'],
		);
	}

	/**
	 * Sends a single event payload to Meta Graph API using the WordPress HTTP API.
	 *
	 * @param array<string, mixed> $destination Destination pixel config.
	 * @param array<string, mixed> $event       Event object.
	 * @return array<string, mixed>
	 */
	public static function send_to_meta( array $destination, array $event ): array {
		$pixel_id = rawurlencode( (string) ( $destination['pixel_id'] ?? '' ) );
		$url      = sprintf( 'https://graph.facebook.com/%s/%s/events', self::GRAPH_API_VERSION, $pixel_id );

		$payload = array(
			'data'         => array( $event ),
			'access_token' => (string) ( $destination['access_token'] ?? '' ),
		);

		if ( ! empty( $destination['test_event_code'] ) ) {
			$payload['test_event_code'] = sanitize_text_field( (string) $destination['test_event_code'] );
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);

		// Redact access_token before exposing payload to logs/hooks.
		$safe_payload                 = $payload;
		$safe_payload['access_token'] = '[REDACTED]';

		if ( is_wp_error( $response ) ) {
			return array(
				'http_code'     => 0,
				'fbtrace_id'    => '',
				'error_message' => $response->get_error_message(),
				'payload'       => $safe_payload,
				'pixel_id'      => (string) ( $destination['pixel_id'] ?? '' ),
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body_raw  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $body_raw, true );

		$fbtrace_id = '';
		$error_msg  = '';

		if ( is_array( $decoded ) ) {
			$fbtrace_id = sanitize_text_field( (string) ( $decoded['fbtrace_id'] ?? $decoded['error']['fbtrace_id'] ?? '' ) );
			$error_msg  = sanitize_text_field( (string) ( $decoded['error']['message'] ?? '' ) );
		}

		if ( '' === $error_msg && ( $http_code < 200 || $http_code >= 300 ) ) {
			$error_msg = '' !== $body_raw ? sanitize_text_field( substr( $body_raw, 0, 300 ) ) : 'HTTP ' . $http_code;
		}

		return array(
			'http_code'     => $http_code,
			'fbtrace_id'    => $fbtrace_id,
			'error_message' => $error_msg,
			'payload'       => $safe_payload,
			'pixel_id'      => (string) ( $destination['pixel_id'] ?? '' ),
		);
	}

	/**
	 * Formats an event array into a Meta Graph API event payload.
	 *
	 * @param array<string, mixed> $event_data Raw event fields.
	 * @return array<string, mixed>
	 */
	private static function build_meta_event_payload( array $event_data ): array {
		$payload = array(
			'event_name'       => sanitize_text_field( (string) $event_data['event_name'] ),
			'event_time'       => isset( $event_data['event_time'] ) ? (int) $event_data['event_time'] : time(),
			'event_id'         => sanitize_text_field( (string) $event_data['event_id'] ),
			'action_source'    => 'website',
			'event_source_url' => esc_url_raw( (string) ( $event_data['event_source_url'] ?? home_url( '/' ) ) ),
			'user_data'        => self::hash_user_data( (array) ( $event_data['user_data'] ?? array() ) ),
		);

		if ( ! empty( $event_data['custom_data'] ) && is_array( $event_data['custom_data'] ) ) {
			$payload['custom_data'] = $event_data['custom_data'];
		}

		return $payload;
	}
}
