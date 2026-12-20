<?php
/**
 * Plugin Name: Doozy Order Protection
 * Plugin URI: https://doozyorderprotection.com
 * Description: Add order protection to your WooCommerce store with a simple checkbox at cart and checkout.
 * Version: 1.0.2
 * Author: Doozy
 * Author URI: https://doozyorderprotection.com
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: doozy-order-protection
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.4.1
 *
 * @package Doozy_Order_Protection
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Current plugin version.
 */
define( 'DOOZY_ORDER_PROTECTION_VERSION', '1.0.2' );
define( 'DOOZY_ORDER_PROTECTION_PLUGIN_FILE', __FILE__ );
define( 'DOOZY_ORDER_PROTECTION_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'DOOZY_ORDER_PROTECTION_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Resolve a Doozy backend service URL.
 *
 * Priority order:
 *   1. Constants defined in wp-config.php (developer overrides).
 *   2. URLs received from the Doozy backend and stored in wp_options.
 *   3. Hardcoded production defaults (bootstrap / fallback).
 *
 * @param string $key One of: storesApiUrl, usersApiUrl, webhookDeliveryUrl.
 * @return string The resolved URL.
 */
function doozy_get_service_url( $key ) {
	// 1. wp-config.php constant overrides (for local development).
	$constant_map = array(
		'storesApiUrl'       => 'DOOZY_STORES_API_URL',
		'usersApiUrl'        => 'DOOZY_USERS_API_URL',
		'webhookDeliveryUrl' => 'DOOZY_WEBHOOK_DELIVERY_URL',
	);

	if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
		return constant( $constant_map[ $key ] );
	}

	// 2. URLs stored in the database (pushed during registration / config refresh).
	$urls = get_option( 'doozy_order_protection_service_urls', array() );
	if ( ! empty( $urls[ $key ] ) ) {
		return $urls[ $key ];
	}

	// 3. Hardcoded production defaults (bootstrap only).
	$defaults = array(
		'storesApiUrl'       => 'https://dp-stores-prod.ashycoast-cf519e32.swedencentral.azurecontainerapps.io',
		'usersApiUrl'        => 'https://dp-users-prod.ashycoast-cf519e32.swedencentral.azurecontainerapps.io',
		'webhookDeliveryUrl' => 'https://dp-orders-prod.ashycoast-cf519e32.swedencentral.azurecontainerapps.io/api/webhooks',
	);

	return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
}

/**
 * Log a message to the PHP error log when WP_DEBUG is enabled.
 *
 * All plugin logging should use this function instead of error_log() directly.
 *
 * @param string $message The message to log.
 */
function doozy_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( 'Doozy Protection: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Check if WooCommerce is active
 */
function doozy_order_protection_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'doozy_order_protection_woocommerce_missing_notice' );
		return false;
	}
	return true;
}

/**
 * Display admin notice if WooCommerce is not active
 */
function doozy_order_protection_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'Doozy Order Protection requires WooCommerce to be installed and active.', 'doozy-order-protection' ); ?></p>
	</div>
	<?php
}

/**
 * The code that runs during plugin activation.
 */
function doozy_order_protection_activate() {
	if ( ! doozy_order_protection_check_woocommerce() ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Doozy Order Protection requires WooCommerce to be installed and active.', 'doozy-order-protection' ),
			esc_html__( 'Plugin Activation Error', 'doozy-order-protection' ),
			array( 'back_link' => true )
		);
	}

	// Set default options
	add_option( 'doozy_order_protection_enabled', 'yes' );
	add_option( 'doozy_order_protection_fee_name', 'Order Protection' );
	add_option( 'doozy_order_protection_default_checked', 'yes' );
	
	// Clear any rate-limiting transients from previous deactivation
	delete_transient( 'doozy_registration_attempt' );
	delete_transient( 'doozy_wc_key_check' );
	
	// No registration here: the store registers only when the merchant completes the
	// onboarding wizard (consent). For an already-registered store, schedule a re-sync.
	// Reactivation: if the store is already registered, re-sync credentials.
	if ( ! wp_next_scheduled( 'doozy_order_protection_complete_activation_event' ) ) {
		wp_schedule_single_event( time() + 10, 'doozy_order_protection_complete_activation_event' );
	}
	
	// Set flag for redirect
	add_option( 'doozy_order_protection_do_activation_redirect', true );
}

register_activation_hook( __FILE__, 'doozy_order_protection_activate' );

/**
 * Run version-based migrations.
 *
 * Only executes once per version upgrade. Add new migration cases
 * as needed when the plugin version changes.
 */
function doozy_order_protection_maybe_migrate() {
	$db_version = get_option( 'doozy_order_protection_db_version', '0' );

	// Already up to date.
	if ( version_compare( $db_version, DOOZY_ORDER_PROTECTION_VERSION, '>=' ) ) {
		return;
	}

	// Migration: pre-1.0.0 → 1.0.0
	// Clean up legacy per-URL options (now stored as a single serialized option).
	if ( version_compare( $db_version, '1.0.0', '<' ) ) {
		delete_option( 'doozy_order_protection_api_url' );
		delete_option( 'doozy_order_protection_stores_api_url' );
		delete_option( 'doozy_order_protection_users_api_url' );
		delete_option( 'doozy_order_protection_orders_api_url' );
		delete_option( 'doozy_order_protection_orders_webhook_url' );
		delete_option( 'doozy_order_protection_claims_api_url' );
	}

	// Mark migration complete.
	update_option( 'doozy_order_protection_db_version', DOOZY_ORDER_PROTECTION_VERSION );
}

add_action( 'admin_init', 'doozy_order_protection_maybe_migrate', 5 );

/**
 * Redirect to onboarding page after first activation.
 */
function doozy_order_protection_activation_redirect() {
	if ( get_option( 'doozy_order_protection_do_activation_redirect', false ) ) {
		delete_option( 'doozy_order_protection_do_activation_redirect' );
		
		// Don't redirect if multiple plugins activated at once
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}
		
		// Check if onboarding has been completed
		if ( get_option( 'doozy_order_protection_onboarding_completed', false ) ) {
			// Reactivation - go to settings
			wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-settings' ) );
		} else {
			// First-time activation - go to onboarding wizard
			wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-onboarding' ) );
		}
		exit;
	}
}

add_action( 'admin_init', 'doozy_order_protection_activation_redirect' );

/**
 * Register store with API (scheduled event)
 */
function doozy_order_protection_do_registration() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// Only re-register a store whose merchant already completed onboarding (consent given).
	if ( get_option( 'doozy_order_protection_onboarding_completed', false ) && ! Doozy_Order_Protection_API_Client::is_registered() ) {
		$result = Doozy_Order_Protection_API_Client::register_store();
		if ( ! is_wp_error( $result ) && isset( $result['success'] ) && $result['success'] ) {
			doozy_log( 'Store registered successfully' );
			doozy_order_protection_complete_activation();
		} else {
			doozy_log( 'Scheduled registration failed' );
		}
	}
}

add_action( 'doozy_order_protection_register_store', 'doozy_order_protection_do_registration' );

/**
 * Complete plugin activation after store registration.
 * Creates WC API key, registers webhook, and notifies the Doozy service.
 */
function doozy_order_protection_complete_activation() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// Check if store is registered
	if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
		doozy_log( 'Cannot complete activation - store not registered yet' );
		return false;
	}
	
	$existing_key_id  = get_option( 'doozy_order_protection_wc_api_key_id' );
	$activation_synced = get_option( 'doozy_order_protection_activation_synced', false );
	
	// Fully complete — nothing to do.
	if ( $existing_key_id && $activation_synced ) {
		return true;
	}
	
	// WC key exists but the backend was never notified — the consumer_key is
	// hashed in the WC table and cannot be recovered, so delete the old key
	// and create a fresh one.
	if ( $existing_key_id && ! $activation_synced ) {
		doozy_log( 'WC key exists but not synced — recreating credentials' );
		Doozy_Order_Protection_API_Client::delete_wc_api_key();
	}
	
	// 1. Create WooCommerce REST API Key
	$wc_credentials = Doozy_Order_Protection_API_Client::create_wc_api_key();
	if ( is_wp_error( $wc_credentials ) ) {
		doozy_log( 'Failed to create WC API key' );
		return false;
	}
	doozy_log( 'WC API key created' );
	
	// 2. Register webhook (if not exists)
	$webhook_id = get_option( 'doozy_order_protection_webhook_id' );
	if ( ! $webhook_id ) {
		$webhook_id = Doozy_Order_Protection_API_Client::register_order_webhook();
		if ( is_wp_error( $webhook_id ) ) {
			doozy_log( 'Failed to register webhook' );
			$webhook_id = 0;
		} else {
			doozy_log( 'Webhook registered' );
		}
	}
	
	// 3. Notify the Doozy service of activation
	$result = Doozy_Order_Protection_API_Client::activate_plugin( $wc_credentials, $webhook_id );
	if ( is_wp_error( $result ) ) {
		doozy_log( 'Failed to sync activation with service' );
		return false;
	}
	
	// Mark that the backend has been notified successfully.
	update_option( 'doozy_order_protection_activation_synced', true );
	doozy_log( 'Plugin activation completed successfully' );
	
	// 4. Sync locale settings (including timezone and address)
	$locale_result = Doozy_Order_Protection_API_Client::update_locale();
	if ( is_wp_error( $locale_result ) ) {
		doozy_log( 'Failed to sync locale settings' );
	} else {
		doozy_log( 'Locale synced successfully' );
	}
	
	return true;
}

/**
 * Scheduled event handler for activation completion.
 * Used for reactivation when store is already registered.
 */
function doozy_order_protection_complete_activation_event() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	if ( Doozy_Order_Protection_API_Client::is_registered() ) {
		$wc_key_id         = get_option( 'doozy_order_protection_wc_api_key_id' );
		$activation_synced = get_option( 'doozy_order_protection_activation_synced', false );
		if ( ! $wc_key_id || ! $activation_synced ) {
			doozy_log( 'Running scheduled activation completion' );
			doozy_order_protection_complete_activation();
		}
	}
}

add_action( 'doozy_order_protection_complete_activation_event', 'doozy_order_protection_complete_activation_event' );

/**
 * Keep an already-registered store in sync on admin init.
 *
 * Registration itself never happens here: it runs only when the merchant submits
 * the onboarding wizard, so no store data is sent to Doozy before they agree.
 */
function doozy_order_protection_maybe_register() {
	if ( ! is_admin() ) {
		return;
	}

	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';

	if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
		// Onboarding marked complete but the store is not registered: let the merchant redo it.
		if ( get_option( 'doozy_order_protection_onboarding_completed', false ) ) {
			doozy_log( 'Onboarding marked complete but store not registered — resetting onboarding flag' );
			delete_option( 'doozy_order_protection_onboarding_completed' );
		}
		return;
	}

	// Store is registered — ensure WC credentials are fully synced.
	$wc_key_id         = get_option( 'doozy_order_protection_wc_api_key_id' );
	$activation_synced = get_option( 'doozy_order_protection_activation_synced', false );
	if ( ! $wc_key_id || ! $activation_synced ) {
		doozy_order_protection_complete_activation();
	}
}

add_action( 'admin_init', 'doozy_order_protection_maybe_register' );

/**
 * Register WooCommerce webhook for order updates.
 */
function doozy_order_protection_register_webhook() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// Only register if we have a webhook secret
	$webhook_secret = get_option( 'doozy_order_protection_webhook_secret' );
	if ( empty( $webhook_secret ) ) {
		doozy_log( 'Cannot register webhook - no secret available' );
		return;
	}
	
	$result = Doozy_Order_Protection_API_Client::register_order_webhook();
	if ( is_wp_error( $result ) ) {
		doozy_log( 'Webhook registration failed' );
	} else {
		doozy_log( 'Webhook registered successfully' );
	}
}

/**
 * Ensure webhook is registered (run on admin init).
 */
function doozy_order_protection_ensure_webhook() {
	if ( ! is_admin() ) {
		return;
	}
	
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// Only check if store is registered
	if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
		return;
	}
	
	// Check if webhook exists
	$webhook_id = get_option( 'doozy_order_protection_webhook_id' );
	if ( ! $webhook_id ) {
		// Register webhook if missing
		doozy_order_protection_register_webhook();
	}
}

add_action( 'admin_init', 'doozy_order_protection_ensure_webhook', 20 );

/**
 * Sync locale when WooCommerce currency settings change.
 */
function doozy_order_protection_sync_locale_on_settings_change() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	Doozy_Order_Protection_API_Client::sync_locale();
}

add_action( 'woocommerce_settings_saved', 'doozy_order_protection_sync_locale_on_settings_change' );

/**
 * The code that runs during plugin deactivation.
 */
function doozy_order_protection_deactivate() {
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// 1. Notify the Doozy service of deactivation (before deleting credentials)
	if ( Doozy_Order_Protection_API_Client::is_registered() ) {
		$result = Doozy_Order_Protection_API_Client::deactivate_plugin();
		if ( is_wp_error( $result ) ) {
			doozy_log( 'Failed to sync deactivation with service' );
		} else {
			doozy_log( 'Deactivation synced with service' );
		}
	}
	
	// 2. Unregister webhook
	Doozy_Order_Protection_API_Client::unregister_order_webhook();
	doozy_log( 'Webhook unregistered' );
	
	// 3. Delete WooCommerce REST API Key
	$deleted = Doozy_Order_Protection_API_Client::delete_wc_api_key();
	if ( $deleted ) {
		doozy_log( 'WC API key deleted' );
	}
	
	// 4. Reset activation sync flag (WC credentials are now gone)
	delete_option( 'doozy_order_protection_activation_synced' );
	
	// 5. Clean up any transients or temporary data
	delete_transient( 'doozy_order_protection_cache' );
	delete_transient( 'doozy_registration_attempt' );
	delete_transient( 'doozy_wc_key_check' );
	
	// 6. Clear scheduled events
	wp_clear_scheduled_hook( 'doozy_order_protection_register_store' );
	wp_clear_scheduled_hook( 'doozy_order_protection_complete_activation_event' );
	
	doozy_log( 'Plugin deactivation completed' );
}

register_deactivation_hook( __FILE__, 'doozy_order_protection_deactivate' );

/**
 * Declare compatibility with WooCommerce features.
 */
function doozy_order_protection_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}

add_action( 'before_woocommerce_init', 'doozy_order_protection_declare_compatibility' );

/**
 * Begins execution of the plugin.
 */
function doozy_order_protection_run() {
	if ( ! doozy_order_protection_check_woocommerce() ) {
		return;
	}

	// Load API client
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';
	
	// Load main plugin class
	require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection.php';
	
	$plugin = new Doozy_Order_Protection();
	$plugin->run();
}

add_action( 'plugins_loaded', 'doozy_order_protection_run' );

/**
 * Register REST API endpoints for external sync.
 */
function doozy_order_protection_register_rest_routes() {
	register_rest_route(
		'doozy/v1',
		'/locale',
		array(
			'methods'             => 'GET',
			'callback'            => 'doozy_order_protection_get_locale',
			'permission_callback' => 'doozy_order_protection_verify_api_key',
		)
	);
}

add_action( 'rest_api_init', 'doozy_order_protection_register_rest_routes' );

/**
 * Verify API key for REST requests.
 *
 * @param WP_REST_Request $request The request object.
 * @return bool|WP_Error
 */
function doozy_order_protection_verify_api_key( $request ) {
	$api_key = $request->get_header( 'X-Doozy-Api-Key' );
	$stored_key = get_option( 'doozy_order_protection_api_key' );
	
	if ( empty( $api_key ) || empty( $stored_key ) ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'API key required.', 'doozy-order-protection' ),
			array( 'status' => 401 )
		);
	}
	
	if ( ! hash_equals( $stored_key, $api_key ) ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'Invalid API key.', 'doozy-order-protection' ),
			array( 'status' => 401 )
		);
	}
	
	return true;
}

/**
 * Get current locale settings from WordPress/WooCommerce.
 *
 * @param WP_REST_Request $request The request object.
 * @return WP_REST_Response
 */
function doozy_order_protection_get_locale( $request ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return new WP_Error(
			'woocommerce_not_active',
			__( 'WooCommerce is not active.', 'doozy-order-protection' ),
			array( 'status' => 500 )
		);
	}
	
	$locale = Doozy_Order_Protection_API_Client::get_wc_locale();
	
	return new WP_REST_Response(
		array(
			'success' => true,
			'data'    => array(
				'locale'  => $locale,
				'store'   => array(
					'name'       => get_bloginfo( 'name' ),
					'url'        => home_url(),
					'adminEmail' => get_option( 'admin_email' ),
				),
			),
		),
		200
	);
}
