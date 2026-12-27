<?php
/**
 * WordPress 6.9+ / 7.2 Abilities API registration for read-only diagnostics.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes read-only FunnelCAPI summary and dispatch health to the Abilities API.
 */
class FCAPI_Abilities {

	public const CATEGORY = 'funnel-capi';

	/**
	 * Hooks category and ability registration when WordPress initializes Abilities API.
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Registers the FunnelCAPI ability category.
	 */
	public static function register_categories(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'FunnelCAPI Tracking', 'funnel-capi' ),
				'description' => __( 'Read-only Meta Pixel and Conversions API diagnostics for WooCommerce.', 'funnel-capi' ),
			)
		);
	}

	/**
	 * Registers read-only Core diagnostic abilities (secrets are never exposed).
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			'funnel-capi/summary',
			array(
				'label'                 => __( 'Get 7-Day Funnel Summary', 'funnel-capi' ),
				'description'           => __( 'Returns aggregated 7-day WooCommerce event counts (PageView, ViewContent, AddToCart, InitiateCheckout, Purchase).', 'funnel-capi' ),
				'category'              => self::CATEGORY,
				'required_capabilities' => array( 'manage_woocommerce' ),
				'permission_callback'   => array( 'FCAPI_REST', 'can_manage_woocommerce' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'window_days' => array( 'type' => 'integer' ),
						'counts'      => array( 'type' => 'object' ),
					),
				),
				'execute_callback'      => static function () {
					return FCAPI_REST::get_summary()->get_data();
				},
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);

		wp_register_ability(
			'funnel-capi/dispatch-status',
			array(
				'label'                 => __( 'Get Recent Dispatch Health', 'funnel-capi' ),
				'description'           => __( 'Returns recent Conversions API dispatch log status without exposing raw access tokens.', 'funnel-capi' ),
				'category'              => self::CATEGORY,
				'required_capabilities' => array( 'manage_woocommerce' ),
				'permission_callback'   => array( 'FCAPI_REST', 'can_manage_woocommerce' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'logs' => array( 'type' => 'array' ),
					),
				),
				'execute_callback'      => static function () {
					return FCAPI_REST::get_logs()->get_data();
				},
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}
}
