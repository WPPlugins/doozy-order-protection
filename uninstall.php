<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package    Doozy_Order_Protection
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all plugin data from the database.
 */

// Read these first: they are needed for the WooCommerce cleanup below.
$wc_key_id   = get_option( 'doozy_order_protection_wc_api_key_id' );
$webhook_id  = get_option( 'doozy_order_protection_webhook_id' );

// Plugin settings.
delete_option( 'doozy_order_protection_enabled' );
delete_option( 'doozy_order_protection_fee_name' );
delete_option( 'doozy_order_protection_default_checked' );
delete_option( 'doozy_order_protection_cart_placement' );
delete_option( 'doozy_order_protection_checkout_placement' );
delete_option( 'doozy_order_protection_appearance' );

// Credentials & identifiers.
delete_option( 'doozy_order_protection_api_key' );
delete_option( 'doozy_order_protection_webhook_secret' );
delete_option( 'doozy_order_protection_store_id' );
delete_option( 'doozy_order_protection_webhook_id' );
delete_option( 'doozy_order_protection_wc_api_key_id' );

// Internal state.
delete_option( 'doozy_order_protection_onboarding_completed' );
delete_option( 'doozy_order_protection_onboarding_address' );
delete_option( 'doozy_order_protection_do_activation_redirect' );
delete_option( 'doozy_order_protection_db_version' );
delete_option( 'doozy_order_protection_locale_synced' );
delete_option( 'doozy_order_protection_activation_synced' );
delete_option( 'doozy_order_protection_service_urls' );

// Legacy options (may already have been removed by migration).
delete_option( 'doozy_order_protection_api_url' );
delete_option( 'doozy_order_protection_stores_api_url' );
delete_option( 'doozy_order_protection_users_api_url' );
delete_option( 'doozy_order_protection_orders_api_url' );
delete_option( 'doozy_order_protection_orders_webhook_url' );
delete_option( 'doozy_order_protection_claims_api_url' );
delete_option( 'doozy_order_protection_fee_amount' );

// Transients.
delete_transient( 'doozy_order_protection_cache' );
delete_transient( 'doozy_registration_attempt' );
delete_transient( 'doozy_wc_key_check' );
delete_transient( 'doozy_order_protection_health' );
delete_transient( 'doozy_order_protection_config_refreshed' );
delete_transient( 'doozy_order_protection_api_settings' );

// WooCommerce API key (may still exist if plugin was deleted without deactivating).
if ( $wc_key_id ) {
	global $wpdb;
	$wpdb->delete(
		$wpdb->prefix . 'woocommerce_api_keys',
		array( 'key_id' => $wc_key_id ),
		array( '%d' )
	);
}

// WooCommerce webhook.
if ( $webhook_id && function_exists( 'wc_get_webhook' ) ) {
	$webhook = wc_get_webhook( $webhook_id );
	if ( $webhook ) {
		$webhook->delete( true );
	}
}

// Scheduled events.
wp_clear_scheduled_hook( 'doozy_order_protection_register_store' );
wp_clear_scheduled_hook( 'doozy_order_protection_complete_activation_event' );
