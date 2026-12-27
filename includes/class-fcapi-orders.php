<?php
/**
 * HPOS-safe WooCommerce Purchase event tracking with deterministic deduplication.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracks WooCommerce purchases without duplicate counting on Thank You reloads.
 */
class FCAPI_Orders {

	public const META_TRACKED = '_fcapi_purchase_tracked';

	/**
	 * Builds the deterministic Purchase deduplication event_id.
	 *
	 * @param mixed $order WC_Order-compatible object.
	 */
	public static function build_purchase_event_id( mixed $order ): string {
		$order_id  = (int) $order->get_id();
		$order_key = (string) $order->get_order_key();
		$key_hash  = substr( hash_hmac( 'sha256', $order_key, wp_salt( 'auth' ) ), 0, 12 );

		return sprintf( 'order_%d_%s', $order_id, $key_hash );
	}

	/**
	 * Returns WooCommerce order statuses allowed to trigger Purchase tracking.
	 *
	 * @param mixed $order Optional WC_Order instance.
	 * @return array<int, string>
	 */
	public static function get_allowed_purchase_statuses( mixed $order = null ): array {
		$settings = FCAPI_Settings::get_all();
		$statuses = is_array( $settings['purchase_statuses'] ?? null )
			? $settings['purchase_statuses']
			: array( 'processing', 'completed' );

		/**
		 * Filters the WooCommerce order statuses that trigger Purchase tracking.
		 *
		 * @param array<int, string> $statuses Allowed status slugs (without wc- prefix).
		 * @param mixed              $order    Optional WC_Order instance.
		 */
		$filtered = apply_filters( 'fcapi_order_purchase_statuses', $statuses, $order );
		if ( ! is_array( $filtered ) || empty( $filtered ) ) {
			return array( 'processing', 'completed' );
		}

		$clean = array();
		foreach ( $filtered as $status ) {
			if ( is_scalar( $status ) ) {
				$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', str_replace( 'wc-', '', strtolower( trim( (string) $status ) ) ) );
				if ( '' !== $slug && ! in_array( $slug, $clean, true ) ) {
					$clean[] = $slug;
				}
			}
		}

		return ! empty( $clean ) ? $clean : array( 'processing', 'completed' );
	}

	/**
	 * Checks whether an order matches configured Purchase trigger statuses.
	 *
	 * @param mixed $order WC_Order-compatible object.
	 */
	public static function is_order_eligible_for_purchase( mixed $order ): bool {
		if ( ! $order || ! is_object( $order ) ) {
			return false;
		}

		if ( method_exists( $order, 'has_status' ) ) {
			if ( $order->has_status( array( 'failed', 'cancelled', 'refunded', 'trash' ) ) ) {
				return false;
			}
			return (bool) $order->has_status( self::get_allowed_purchase_statuses( $order ) );
		}

		return true;
	}

	/**
	 * WooCommerce hook callback receiving an order ID.
	 */
	public static function handle_order_hook( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::is_order_eligible_for_purchase( $order ) ) {
			return;
		}

		self::track_order_purchase( $order );
	}

	/**
	 * Tracks a Purchase event once per order (HPOS-safe + DB-deduplicated).
	 *
	 * @param mixed $order WC_Order-compatible object.
	 * @return bool True if newly tracked, false if skipped or already deduplicated.
	 */
	public static function track_order_purchase( mixed $order ): bool {
		global $wpdb;

		if ( ! $order || ! is_object( $order ) ) {
			return false;
		}

		if ( method_exists( $order, 'has_status' ) && $order->has_status( array( 'failed', 'cancelled', 'refunded', 'trash' ) ) ) {
			return false;
		}

		if ( ! FCAPI_Attribution::has_consent() ) {
			return false;
		}

		if ( ! empty( $order->get_meta( self::META_TRACKED, true ) ) ) {
			return false;
		}

		$order_id = (int) $order->get_id();
		$event_id = self::build_purchase_event_id( $order );
		$table    = $wpdb->prefix . 'fcapi_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI events table.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE event_id = %s LIMIT 1',
				$table,
				$event_id
			)
		);

		if ( null !== $existing ) {
			$order->update_meta_data( self::META_TRACKED, 1 );
			self::persist_order_meta( $order );
			return false;
		}

		$utms  = FCAPI_Attribution::get_utms();
		$total = (float) $order->get_total();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom FunnelCAPI events table.
		$wpdb->insert(
			$table,
			array(
				'session_hash' => FCAPI_Attribution::get_session_hash(),
				'event_name'   => 'Purchase',
				'event_id'     => $event_id,
				'order_id'     => $order_id,
				'utm_source'   => '' !== $utms['utm_source'] ? $utms['utm_source'] : null,
				'utm_campaign' => '' !== $utms['utm_campaign'] ? $utms['utm_campaign'] : null,
				'event_value'  => $total,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%f', '%s' )
		);

		$order->update_meta_data( self::META_TRACKED, 1 );
		self::persist_order_meta( $order );

		$content_ids = array();
		foreach ( $order->get_items() as $item ) {
			if ( is_object( $item ) && method_exists( $item, 'get_product_id' ) ) {
				$content_ids[] = (string) $item->get_product_id();
			}
		}

		$customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;

		$event_data = array(
			'event_name'       => 'Purchase',
			'event_id'         => $event_id,
			'event_source_url' => method_exists( $order, 'get_checkout_order_received_url' ) ? $order->get_checkout_order_received_url() : home_url( '/' ),
			'user_data'        => array(
				'em'                => (string) $order->get_billing_email(),
				'ph'                => (string) $order->get_billing_phone(),
				'fn'                => (string) $order->get_billing_first_name(),
				'ln'                => (string) $order->get_billing_last_name(),
				'ct'                => (string) $order->get_billing_city(),
				'st'                => (string) $order->get_billing_state(),
				'zp'                => (string) $order->get_billing_postcode(),
				'country'           => (string) $order->get_billing_country(),
				'external_id'       => $customer_id > 0 ? (string) $customer_id : '',
				'client_ip_address' => FCAPI_Attribution::get_client_ip(),
				'client_user_agent' => FCAPI_Attribution::get_user_agent(),
				'fbc'               => FCAPI_Attribution::get_fbc(),
				'fbp'               => FCAPI_Attribution::get_fbp(),
			),
			'custom_data'      => array(
				'value'        => $total,
				'currency'     => (string) $order->get_currency(),
				'content_type' => 'product',
				'content_ids'  => $content_ids,
				'order_id'     => (string) $order_id,
			),
		);

		FCAPI_CAPI::queue_event( $event_data, $order );

		return true;
	}

	/**
	 * Returns Thank You page Purchase payload for browser Pixel deduplication.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_thankyou_pixel_payload( int $order_id ): ?array {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::is_order_eligible_for_purchase( $order ) ) {
			return null;
		}

		if ( ! empty( $order->get_meta( '_fcapi_pixel_sent', true ) ) ) {
			return null;
		}

		$content_ids = array();
		foreach ( $order->get_items() as $item ) {
			if ( is_object( $item ) && method_exists( $item, 'get_product_id' ) ) {
				$content_ids[] = (string) $item->get_product_id();
			}
		}

		$order->update_meta_data( '_fcapi_pixel_sent', 1 );
		self::persist_order_meta( $order );

		return array(
			'event_name' => 'Purchase',
			'event_id'   => self::build_purchase_event_id( $order ),
			'data'       => array(
				'value'        => (float) $order->get_total(),
				'currency'     => (string) $order->get_currency(),
				'content_type' => 'product',
				'content_ids'  => $content_ids,
			),
		);
	}

	/**
	 * Saves updated order metadata without re-running full order save during status transitions.
	 *
	 * @param mixed $order WC_Order-compatible object.
	 */
	private static function persist_order_meta( mixed $order ): void {
		if ( method_exists( $order, 'save_meta_data' ) ) {
			$order->save_meta_data();
		} elseif ( method_exists( $order, 'save' ) ) {
			$order->save();
		}
	}
}
