<?php
/**
 * Storefront tracker script enqueue and WooCommerce page context bootstrap.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the <3 KB vanilla JS storefront tracker with defer.
 */
class FCAPI_Frontend {

	/**
	 * Enqueues tracker.js and inline config on WooCommerce storefront pages.
	 */
	public static function enqueue_tracker(): void {
		if ( is_admin() ) {
			return;
		}

		$settings = FCAPI_Settings::get_all();
		if ( '' === $settings['pixel_id'] ) {
			return;
		}

		wp_enqueue_script(
			'fcapi-tracker',
			FCAPI_URL . 'assets/js/tracker.js',
			array(),
			FCAPI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$consent_cfg = apply_filters(
			'fcapi_frontend_consent_config',
			array(
				'consentRequired' => (bool) $settings['consent_required'],
				'consentCookie'   => (string) $settings['consent_cookie'],
				'consentJsHook'   => (string) $settings['consent_js_hook'],
				'blocked'         => false,
			)
		);

		$config = array(
			'pixelId'         => $settings['pixel_id'],
			'endpoint'        => wp_make_link_relative( esc_url_raw( rest_url( FCAPI_REST::NAMESPACE . '/event' ) ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'currency'        => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'trackLeads'      => ! empty( $settings['track_leads'] ),
			'consentRequired' => (bool) ( $consent_cfg['consentRequired'] ?? false ),
			'consentCookie'   => (string) ( $consent_cfg['consentCookie'] ?? '' ),
			'consentJsHook'   => (string) ( $consent_cfg['consentJsHook'] ?? '' ),
			'blocked'         => (bool) ( $consent_cfg['blocked'] ?? false ),
			'serverConsent'   => FCAPI_Attribution::has_consent(),
			'pageEvent'       => self::get_page_event(),
			'purchaseEvent'   => class_exists( 'WooCommerce' ) ? self::get_purchase_event() : null,
		);

		wp_add_inline_script(
			'fcapi-tracker',
			'window.fcapiConfig=' . wp_json_encode( $config ) . ';',
			'before'
		);
	}

	/**
	 * Detects ViewContent or InitiateCheckout context for the current page.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function get_page_event(): ?array {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
			if ( $product instanceof WC_Product ) {
				return array(
					'event_name' => 'ViewContent',
					'data'       => array(
						'content_ids'  => array( (string) $product->get_id() ),
						'content_type' => 'product',
						'content_name' => $product->get_name(),
						'value'        => (float) $product->get_price(),
						'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
					),
				);
			}
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() && ! ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) {
			$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart : null;
			if ( $cart ) {
				return array(
					'event_name' => 'InitiateCheckout',
					'data'       => array(
						'value'        => (float) $cart->get_total( 'edit' ),
						'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
						'num_items'    => (int) $cart->get_cart_contents_count(),
						'content_type' => 'product',
					),
				);
			}
		}

		return null;
	}

	/**
	 * Returns one-shot Thank You Purchase event payload when on order-received page.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function get_purchase_event(): ?array {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return null;
		}

		$order_id = absint( get_query_var( 'order-received' ) );
		if ( $order_id <= 0 ) {
			return null;
		}

		return FCAPI_Orders::get_thankyou_pixel_payload( $order_id );
	}
}
