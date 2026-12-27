<?php
/**
 * Plugin Name:       FunnelCAPI
 * Plugin URI:        https://repolit.com/products/funnel-capi
 * Description:       Lightweight BYOK Meta Pixel & Conversions API tracking for WordPress & WooCommerce with Lead form CAPI and deterministic deduplication.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * WC requires at least: 8.5
 * WC tested up to:   11.4
 * Author:            Rahul D Sarker
 * Author URI:        https://repolit.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       funnel-capi
 * Domain Path:       /languages
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

define( 'FCAPI_VERSION', '1.0.0' );
define( 'FCAPI_FILE', __FILE__ );
define( 'FCAPI_DIR', plugin_dir_path( __FILE__ ) );
define( 'FCAPI_URL', plugin_dir_url( __FILE__ ) );

require_once FCAPI_DIR . 'includes/class-fcapi-installer.php';
require_once FCAPI_DIR . 'includes/class-fcapi-settings.php';
require_once FCAPI_DIR . 'includes/class-fcapi-attribution.php';
require_once FCAPI_DIR . 'includes/class-fcapi-capi.php';
require_once FCAPI_DIR . 'includes/class-fcapi-orders.php';
require_once FCAPI_DIR . 'includes/class-fcapi-leads.php';
require_once FCAPI_DIR . 'includes/class-fcapi-frontend.php';
require_once FCAPI_DIR . 'includes/class-fcapi-rest.php';
require_once FCAPI_DIR . 'includes/class-fcapi-abilities.php';

register_activation_hook( __FILE__, array( 'FCAPI_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FCAPI_Installer', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		$has_woo = class_exists( 'WooCommerce' );

		FCAPI_Installer::maybe_upgrade();
		add_action( FCAPI_Installer::PRUNE_HOOK, array( 'FCAPI_Installer', 'prune_dispatch_logs' ) );
		add_action( FCAPI_CAPI::ASYNC_HOOK, array( 'FCAPI_CAPI', 'handle_async_dispatch' ), 10, 3 );
		add_action( 'init', array( 'FCAPI_Attribution', 'capture_landing_params' ), 5 );
		add_action( 'wp_enqueue_scripts', array( 'FCAPI_Frontend', 'enqueue_tracker' ) );
		add_action( 'rest_api_init', array( 'FCAPI_REST', 'register_routes' ) );
		FCAPI_Leads::init();
		FCAPI_Abilities::init();

		if ( $has_woo ) {
			add_action( 'woocommerce_thankyou', array( 'FCAPI_Orders', 'handle_order_hook' ), 10, 1 );
			add_action( 'woocommerce_payment_complete', array( 'FCAPI_Orders', 'handle_order_hook' ), 9, 1 );
			add_action( 'woocommerce_order_status_processing', array( 'FCAPI_Orders', 'handle_order_hook' ), 9, 1 );
			add_action( 'woocommerce_order_status_completed', array( 'FCAPI_Orders', 'handle_order_hook' ), 9, 1 );
		}

		add_action(
			'admin_menu',
			static function () use ( $has_woo ) {
				if ( $has_woo ) {
					add_submenu_page(
						'woocommerce',
						__( 'FunnelCAPI', 'funnel-capi' ),
						__( 'FunnelCAPI', 'funnel-capi' ),
						'manage_woocommerce',
						'funnel-capi',
						static function () {
							echo '<div class="wrap"><div id="fcapi-admin-root"></div></div>';
						}
					);
					return;
				}

				add_options_page(
					__( 'FunnelCAPI', 'funnel-capi' ),
					__( 'FunnelCAPI', 'funnel-capi' ),
					'manage_options',
					'funnel-capi',
					static function () {
						echo '<div class="wrap"><div id="fcapi-admin-root"></div></div>';
					}
				);
			}
		);

		add_action(
			'admin_enqueue_scripts',
			static function ( string $hook_suffix ) use ( $has_woo ) {
				$allowed_hooks = array( 'woocommerce_page_funnel-capi', 'settings_page_funnel-capi' );
				if ( ! in_array( $hook_suffix, $allowed_hooks, true ) ) {
					return;
				}

				$asset_file = FCAPI_DIR . 'build/index.asset.php';
				if ( ! file_exists( $asset_file ) ) {
					return;
				}

				$asset = require $asset_file;
				if ( file_exists( FCAPI_DIR . 'build/index.css' ) ) {
					wp_enqueue_style(
						'fcapi-admin',
						FCAPI_URL . 'build/index.css',
						array(),
						$asset['version']
					);
				}

				wp_enqueue_script(
					'fcapi-admin',
					FCAPI_URL . 'build/index.js',
					$asset['dependencies'],
					$asset['version'],
					true
				);

				if ( function_exists( 'wp_set_script_translations' ) ) {
					wp_set_script_translations( 'fcapi-admin', 'funnel-capi', FCAPI_DIR . 'languages' );
				}

				$default_tabs = array(
					array(
						'id'    => 'setup',
						'label' => __( 'Setup', 'funnel-capi' ),
					),
					array(
						'id'    => 'summary',
						'label' => __( '7-Day Summary', 'funnel-capi' ),
					),
					array(
						'id'    => 'logs',
						'label' => __( 'Dispatch Logs', 'funnel-capi' ),
					),
					array(
						'id'    => 'free-vs-pro',
						'label' => __( 'Free vs Pro', 'funnel-capi' ),
					),
				);

				wp_localize_script(
					'fcapi-admin',
					'fcapiAdmin',
					array(
						'restUrl'        => wp_make_link_relative( esc_url_raw( rest_url( FCAPI_REST::NAMESPACE ) ) ),
						'nonce'          => wp_create_nonce( 'wp_rest' ),
						'settings'       => FCAPI_Settings::get_public(),
						'tabs'           => apply_filters( 'fcapi_admin_tabs', $default_tabs ),
						'hasWooCommerce' => $has_woo,
					)
				);

				/**
				 * Fires after FunnelCAPI Core admin assets are enqueued.
				 *
				 * @param string $hook_suffix Current admin page hook suffix.
				 */
				do_action( 'fcapi_admin_enqueue_scripts', $hook_suffix );
			}
		);

		/**
		 * Fires once FunnelCAPI core is loaded and WooCommerce is active.
		 */
		do_action( 'fcapi_loaded' );
	}
);
