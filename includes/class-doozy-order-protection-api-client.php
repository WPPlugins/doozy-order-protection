<?php
/**
 * API Client
 *
 * Handles all communication with the Doozy Protection APIs.
 * Stores service: Store management, protection calculation
 * Users service: User profile management
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API Client Class
 */
class Doozy_Order_Protection_API_Client {

	/**
	 * Get the Stores API URL.
	 *
	 * @return string
	 */
	private static function get_stores_api_url() {
		return doozy_get_service_url( 'storesApiUrl' );
	}

	/**
	 * Get the Users API URL.
	 *
	 * @return string
	 */
	private static function get_users_api_url() {
		return doozy_get_service_url( 'usersApiUrl' );
	}

	/**
	 * Get the webhook delivery URL (where WooCommerce sends order events).
	 *
	 * @return string
	 */
	public static function get_webhook_delivery_url() {
		return doozy_get_service_url( 'webhookDeliveryUrl' );
	}

	/**
	 * Get the API key.
	 *
	 * @return string|null
	 */
	private static function get_api_key() {
		return get_option( 'doozy_order_protection_api_key', null );
	}

	/**
	 * Get the Store ID.
	 *
	 * @return string|null
	 */
	private static function get_store_id() {
		return get_option( 'doozy_order_protection_store_id', null );
	}

	/**
	 * Make an API request to the Stores service.
	 *
	 * @param string $endpoint The API endpoint.
	 * @param string $method   HTTP method (GET, POST, PUT).
	 * @param array  $data     Request data.
	 * @return array|WP_Error Response data or error.
	 */
	public static function stores_request( $endpoint, $method = 'GET', $data = array(), $fast = false ) {
		return self::request( self::get_stores_api_url(), $endpoint, $method, $data, $fast );
	}

	/**
	 * Make an API request to the Users service.
	 *
	 * @param string $endpoint The API endpoint.
	 * @param string $method   HTTP method (GET, POST, PUT).
	 * @param array  $data     Request data.
	 * @return array|WP_Error Response data or error.
	 */
	public static function users_request( $endpoint, $method = 'GET', $data = array() ) {
		return self::request( self::get_users_api_url(), $endpoint, $method, $data );
	}

	/**
	 * Make an API request.
	 *
	 * @param string $base_url The base API URL.
	 * @param string $endpoint The API endpoint.
	 * @param string $method   HTTP method (GET, POST, PUT).
	 * @param array  $data     Request data.
	 * @return array|WP_Error Response data or error.
	 */
	private static function request( $base_url, $endpoint, $method = 'GET', $data = array(), $fast = false ) {
		$api_key  = self::get_api_key();
		$store_id = self::get_store_id();
		$url      = trailingslashit( $base_url ) . ltrim( $endpoint, '/' );

		$args = array(
			'method'  => $method,
			// Shopper-facing calls ($fast) must never hold a checkout page for long.
			'timeout' => $fast ? 4 : 15,
			'headers' => array(
				'Content-Type' => 'application/json',
			),
		);

		if ( $api_key ) {
			$args['headers']['X-API-Key'] = $api_key;
		}

		if ( $store_id ) {
			$args['headers']['X-Store-ID'] = $store_id;
		}

		if ( in_array( $method, array( 'POST', 'PUT' ), true ) && ! empty( $data ) ) {
			$args['body'] = wp_json_encode( $data );
		}

		if ( $method === 'GET' && ! empty( $data ) ) {
			$url = add_query_arg( $data, $url );
		}

		$max_attempts = $fast ? 1 : 3;
		// Stop retrying once this much time has gone, so a request never outlives the PHP time limit.
		$deadline     = self::deadline( $fast ? 5 : 40 );
		$last_error   = null;
		$failed       = false;

		for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
			$args['timeout'] = max( 2, min( $args['timeout'], (int) floor( $deadline - microtime( true ) ) ) );
			$response    = wp_remote_request( $url, $args );
			$is_wp_error = is_wp_error( $response );
			$status_code = $is_wp_error ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$failed      = $is_wp_error || $status_code >= 500;

			if ( ! $failed ) {
				break;
			}

			if ( $is_wp_error ) {
				$last_error = $response;
			} else {
				$body       = json_decode( wp_remote_retrieve_body( $response ), true );
				$last_error = new WP_Error(
					'api_error',
					isset( $body['error'] ) ? $body['error'] : 'API request failed',
					array( 'status' => $status_code )
				);
			}

			if ( ! self::is_retryable( $method, $is_wp_error ? $response : null, $status_code ) ) {
				break;
			}

			if ( $attempt < $max_attempts ) {
				if ( $deadline - microtime( true ) < 6 ) {
					break;
				}
				self::backoff( $attempt );
			}
		}

		if ( $failed ) {
			doozy_log( 'Request failed: ' . $method . ' ' . $endpoint );
			return $last_error;
		}

		$body        = wp_remote_retrieve_body( $response );
		$parsed_data = json_decode( $body, true );

		if ( $status_code >= 400 ) {
			return new WP_Error(
				'api_error',
				isset( $parsed_data['error'] ) ? $parsed_data['error'] : 'API request failed',
				array( 'status' => $status_code )
			);
		}

		return $parsed_data;
	}

	/**
	 * Latest moment a retry may still start: at most $seconds from now, and never past the
	 * PHP time limit (measured from the start of the page request, minus a safety margin).
	 *
	 * @param int $seconds Wanted budget in seconds.
	 * @return float
	 */
	private static function deadline( $seconds ) {
		$deadline = microtime( true ) + $seconds;
		$limit    = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 && ! empty( $_SERVER['REQUEST_TIME_FLOAT'] ) ) {
			$deadline = min( $deadline, (float) $_SERVER['REQUEST_TIME_FLOAT'] + $limit - 8 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		return $deadline;
	}

	/**
	 * Whether a failed request is safe to send again.
	 *
	 * Reads are always safe. A write is repeated only when the service certainly did not
	 * process it: the connection never opened, or the gateway answered 502/503 because no
	 * replica was ready. A write that timed out or got a 500/504 may have been processed,
	 * so it is not repeated (that could send a second verification email, for example).
	 *
	 * @param string        $method      HTTP method.
	 * @param WP_Error|null $error       Transport error, if any.
	 * @param int           $status_code HTTP status, 0 on transport error.
	 * @return bool
	 */
	private static function is_retryable( $method, $error, $status_code ) {
		if ( 'GET' === $method ) {
			return true;
		}
		if ( $error ) {
			return (bool) preg_match( '/cURL error (6|7)\b|Could not resolve host|Failed to connect|Connection refused/i', $error->get_error_message() );
		}
		return in_array( $status_code, array( 502, 503 ), true );
	}

	/**
	 * Wait before the next attempt: 1s, 2s, 4s... plus up to 0.5s of jitter.
	 *
	 * @param int $attempt The attempt that just failed (1-based).
	 */
	private static function backoff( $attempt ) {
		$seconds = min( 8, pow( 2, $attempt - 1 ) ) + wp_rand( 0, 500 ) / 1000;
		usleep( (int) ( $seconds * 1000000 ) );
	}

	/**
	 * Service base URLs used during setup.
	 *
	 * @return string[]
	 */
	private static function get_setup_service_urls() {
		return array( self::get_stores_api_url(), self::get_users_api_url() );
	}

	/**
	 * Ask the services to start, without waiting for an answer. Idle containers can take
	 * a while to start, so this runs as soon as the merchant agrees to connect.
	 */
	public static function warm_up() {
		foreach ( self::get_setup_service_urls() as $base_url ) {
			wp_remote_get(
				trailingslashit( $base_url ) . 'health',
				array(
					'timeout'  => 1,
					'blocking' => false,
				)
			);
		}
	}

	/**
	 * Wait until the services answer their health check, so the setup calls that change
	 * data reach a running service and need no risky retries.
	 *
	 * Polls with a growing delay and stays inside the PHP time limit.
	 *
	 * @param int $budget Seconds to wait at most.
	 * @return bool True when every service answered.
	 */
	public static function wait_until_ready( $budget = 15 ) {
		$deadline = self::deadline( $budget );
		$pending  = self::get_setup_service_urls();
		$round    = 0;

		while ( $pending && microtime( true ) < $deadline ) {
			foreach ( $pending as $i => $base_url ) {
				$response = wp_remote_get(
					trailingslashit( $base_url ) . 'health',
					array( 'timeout' => max( 1, min( 5, $deadline - microtime( true ) ) ) )
				);
				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					unset( $pending[ $i ] );
				}
			}
			if ( ! $pending ) {
				break;
			}
			$round++;
			$wait = min( 4, $round ) + wp_rand( 0, 400 ) / 1000;
			if ( microtime( true ) + $wait >= $deadline ) {
				break;
			}
			usleep( (int) ( $wait * 1000000 ) );
		}

		if ( $pending ) {
			doozy_log( 'Setup: services not ready after ' . $round . ' checks' );
		}
		return empty( $pending );
	}

	/**
	 * Get WooCommerce locale settings.
	 *
	 * @return array
	 */
	public static function get_wc_locale() {
		return array(
			'currency'          => get_woocommerce_currency(),
			'currencySymbol'    => get_woocommerce_currency_symbol(),
			'currencyPosition'  => get_option( 'woocommerce_currency_pos', 'left' ),
			'decimalSeparator'  => wc_get_price_decimal_separator(),
			'thousandSeparator' => wc_get_price_thousand_separator(),
			'decimals'          => wc_get_price_decimals(),
			'timezone'          => wp_timezone_string(),
			'address'           => self::get_store_address(),
		);
	}

	/**
	 * Get WooCommerce store address.
	 *
	 * @return array
	 */
	public static function get_store_address() {
		return array(
			'line1'    => get_option( 'woocommerce_store_address', '' ),
			'line2'    => get_option( 'woocommerce_store_address_2', '' ),
			'city'     => get_option( 'woocommerce_store_city', '' ),
			'state'    => get_option( 'woocommerce_store_state', '' ),
			'postcode' => get_option( 'woocommerce_store_postcode', '' ),
			'country'  => get_option( 'woocommerce_default_country', '' ),
		);
	}

	/**
	 * Register store with the API.
	 * The stores service will internally create the user in the users service.
	 *
	 * @return array|WP_Error
	 */
	public static function register_store() {
		$site_url = get_site_url();
		$site_name = get_bloginfo( 'name' );
		$admin_email = get_option( 'admin_email' );

		// Register store with the Doozy service
		$response = self::stores_request( 'api/stores/register', 'POST', array(
			'url'        => $site_url,
			'name'       => $site_name,
			'adminEmail' => $admin_email,
			'locale'     => self::get_wc_locale(),
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( isset( $response['success'] ) && $response['success'] && isset( $response['data'] ) ) {
			// Save credentials
			update_option( 'doozy_order_protection_api_key', $response['data']['apiKey'] );
			update_option( 'doozy_order_protection_webhook_secret', $response['data']['webhookSecret'] );
			update_option( 'doozy_order_protection_store_id', $response['data']['storeId'] );
			
			// Save settings from API
			if ( isset( $response['data']['settings'] ) ) {
				$settings = $response['data']['settings'];
				update_option( 'doozy_order_protection_enabled', $settings['isEnabled'] ? 'yes' : 'no' );
				update_option( 'doozy_order_protection_fee_name', $settings['feeName'] );
				update_option( 'doozy_order_protection_default_checked', $settings['defaultChecked'] ? 'yes' : 'no' );
			}

			// Save service URLs for dynamic URL management.
			if ( ! empty( $response['data']['serviceUrls'] ) ) {
				update_option( 'doozy_order_protection_service_urls', $response['data']['serviceUrls'] );
			}
		}

		return $response;
	}

	/**
	 * Get store settings from API.
	 *
	 * @return array|WP_Error
	 */
	public static function get_settings() {
		return self::stores_request( 'api/stores/settings', 'GET' );
	}

	/**
	 * Update store settings.
	 *
	 * @param array $settings Settings to update.
	 * @return array|WP_Error
	 */
	public static function update_settings( $settings ) {
		return self::stores_request( 'api/stores/settings', 'PUT', $settings );
	}

	/**
	 * Refresh service URLs from the Doozy backend.
	 *
	 * Calls GET /api/stores/config and persists the returned URLs
	 * to wp_options so they take effect on the next request.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function refresh_config() {
		$response = self::stores_request( 'api/stores/config', 'GET' );

		if ( is_wp_error( $response ) ) {
			doozy_log( 'Config refresh failed' );
			return false;
		}

		if ( isset( $response['success'] ) && $response['success'] && ! empty( $response['data']['serviceUrls'] ) ) {
			$current  = get_option( 'doozy_order_protection_service_urls', array() );
			$incoming = $response['data']['serviceUrls'];

			if ( $current !== $incoming ) {
				update_option( 'doozy_order_protection_service_urls', $incoming );
				doozy_log( 'Service URLs updated' );
			}

			return true;
		}

		return false;
	}

	/**
	 * Get user profile from Users service.
	 *
	 * @return array|WP_Error
	 */
	public static function get_profile() {
		return self::users_request( 'api/users/profile', 'GET' );
	}

	/**
	 * Update user profile via Users service.
	 *
	 * @param array $profile Profile data.
	 * @return array|WP_Error
	 */
	public static function update_profile( $profile ) {
		return self::users_request( 'api/users/profile', 'PUT', $profile );
	}

	/**
	 * Complete onboarding - save store info, billing info, and user profile.
	 * Verification email is sent AFTER onboarding is complete.
	 *
	 * @param array $data Onboarding data containing storeEmail, billingInfo, and profile.
	 * @return array|WP_Error
	 */
	public static function complete_onboarding( $data ) {
		$errors = array();

		// 1. Update store email and billing info
		$store_data = array(
			'emailAddress' => $data['storeEmail'],
			'billingInfo'  => $data['billingInfo'],
		);
		
		$store_response = self::stores_request( 'api/stores/onboarding', 'PUT', $store_data );
		if ( is_wp_error( $store_response ) ) {
			doozy_log( 'Onboarding: store update failed' );
			$errors[] = __( 'Could not update store information. Please try again.', 'doozy-order-protection' );
		}

		// 2. Complete user onboarding (this sends verification email)
		$profile_data = array(
			'firstName' => $data['profile']['firstName'],
			'lastName'  => $data['profile']['lastName'],
			'phone'     => $data['profile']['phone'] ?? '',
			'email'     => $data['profile']['email'] ?? '',
			'password'  => $data['profile']['password'],
			'storeInfo' => array(
				'storeName' => get_bloginfo( 'name' ),
				'storeUrl'  => home_url(),
				'storeId'   => self::get_store_id(),
			),
		);
		
		$profile_response = self::users_request( 'api/users/complete-onboarding', 'PUT', $profile_data );
		if ( is_wp_error( $profile_response ) ) {
			doozy_log( 'Onboarding: profile update failed' );
			$errors[] = __( 'Could not update profile information. Please try again.', 'doozy-order-protection' );
		}

		// Return errors if any
		if ( ! empty( $errors ) ) {
			return new WP_Error( 'onboarding_failed', implode( '; ', $errors ) );
		}

		return array(
			'success' => true,
			'message' => 'Onboarding completed successfully',
		);
	}

	/**
	 * Calculate protection cost.
	 *
	 * @param float  $subtotal Order subtotal.
	 * @param string $currency Currency code.
	 * @return array|WP_Error
	 */
	public static function calculate_protection( $subtotal, $currency = 'USD' ) {
		return self::stores_request( 'api/protection/calculate', 'POST', array(
			'subtotal' => $subtotal,
			'currency' => $currency,
		), true );
	}

	/**
	 * Check if store is registered.
	 *
	 * @return bool
	 */
	public static function is_registered() {
		return ! empty( get_option( 'doozy_order_protection_api_key' ) );
	}

	/**
	 * Regenerate API key.
	 *
	 * @return array|WP_Error
	 */
	public static function regenerate_api_key() {
		$response = self::stores_request( 'api/stores/regenerate-api-key', 'POST' );

		if ( ! is_wp_error( $response ) && isset( $response['success'] ) && $response['success'] ) {
			update_option( 'doozy_order_protection_api_key', $response['data']['apiKey'] );
		}

		return $response;
	}

	/**
	 * Regenerate webhook secret.
	 *
	 * @return array|WP_Error
	 */
	public static function regenerate_webhook_secret() {
		$response = self::stores_request( 'api/stores/regenerate-webhook-secret', 'POST' );

		if ( ! is_wp_error( $response ) && isset( $response['success'] ) && $response['success'] ) {
			update_option( 'doozy_order_protection_webhook_secret', $response['data']['webhookSecret'] );
		}

		return $response;
	}

	/**
	 * Update store locale settings.
	 *
	 * @return array|WP_Error
	 */
	public static function update_locale() {
		return self::stores_request( 'api/stores/locale', 'PUT', self::get_wc_locale() );
	}

	/**
	 * Sync locale settings with API.
	 * Called when WooCommerce settings change.
	 *
	 * @return void
	 */
	public static function sync_locale() {
		if ( self::is_registered() ) {
			self::update_locale();
		}
	}

	/**
	 * Register WooCommerce webhook for order updates.
	 *
	 * @return int|WP_Error Webhook ID or error.
	 */
	public static function register_order_webhook() {
		$webhook_secret = get_option( 'doozy_order_protection_webhook_secret' );
		$webhook_url = self::get_webhook_delivery_url();
		
		if ( empty( $webhook_secret ) ) {
			return new WP_Error( 'no_secret', 'Webhook secret not available' );
		}

		// Check if webhook already exists
		$existing_webhook_id = get_option( 'doozy_order_protection_webhook_id' );
		if ( $existing_webhook_id ) {
			$existing = wc_get_webhook( $existing_webhook_id );
			if ( $existing && $existing->get_status() === 'active' ) {
				return $existing_webhook_id; // Already registered
			}
		}

		// Create new webhook
		$webhook = new WC_Webhook();
		$webhook->set_name( 'Doozy Order Protection' );
		$webhook->set_topic( 'order.updated' );
		$webhook->set_delivery_url( $webhook_url );
		$webhook->set_secret( $webhook_secret );
		$webhook->set_status( 'active' );
		$webhook->set_api_version( 'wp_api_v3' );
		$webhook->save();

		$webhook_id = $webhook->get_id();
		
		if ( $webhook_id ) {
			update_option( 'doozy_order_protection_webhook_id', $webhook_id );
			doozy_log( 'Webhook registered' );
		}

		return $webhook_id;
	}

	/**
	 * Unregister WooCommerce webhook.
	 *
	 * @return bool
	 */
	public static function unregister_order_webhook() {
		$webhook_id = get_option( 'doozy_order_protection_webhook_id' );
		
		if ( $webhook_id ) {
			$webhook = wc_get_webhook( $webhook_id );
			if ( $webhook ) {
				$webhook->delete( true );
			}
			delete_option( 'doozy_order_protection_webhook_id' );
			return true;
		}
		
		return false;
	}

	/**
	 * Create WooCommerce REST API Key.
	 * Used for future claims requiring refunds or reshipments.
	 *
	 * @return array|WP_Error Array with consumer_key, consumer_secret, key_id or error.
	 */
	public static function create_wc_api_key() {
		global $wpdb;

		// Get admin user
		$user = get_user_by( 'email', get_option( 'admin_email' ) );
		if ( ! $user ) {
			$user = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
			$user = $user ? $user[0] : null;
		}

		if ( ! $user ) {
			return new WP_Error( 'no_admin', 'No admin user found' );
		}

		// Generate keys
		$consumer_key    = 'ck_' . wc_rand_hash();
		$consumer_secret = 'cs_' . wc_rand_hash();

		// Insert into database
		$result = $wpdb->insert(
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'user_id'         => $user->ID,
				'description'     => 'Doozy Order Protection - API Key',
				'permissions'     => 'read_write',
				'consumer_key'    => wc_api_hash( $consumer_key ),
				'consumer_secret' => $consumer_secret,
				'truncated_key'   => substr( $consumer_key, -7 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $result ) {
			return new WP_Error( 'db_error', 'Failed to create API key' );
		}

		$key_id = $wpdb->insert_id;

		// Store key ID locally for cleanup
		update_option( 'doozy_order_protection_wc_api_key_id', $key_id );

		return array(
			'key_id'          => $key_id,
			'consumer_key'    => $consumer_key,
			'consumer_secret' => $consumer_secret,
		);
	}

	/**
	 * Delete WooCommerce REST API Key.
	 *
	 * @return bool
	 */
	public static function delete_wc_api_key() {
		global $wpdb;

		$key_id = get_option( 'doozy_order_protection_wc_api_key_id' );
		
		if ( ! $key_id ) {
			return false;
		}

		$wpdb->delete(
			$wpdb->prefix . 'woocommerce_api_keys',
			array( 'key_id' => $key_id ),
			array( '%d' )
		);

		delete_option( 'doozy_order_protection_wc_api_key_id' );

		return true;
	}

	/**
	 * Activate plugin - notify the Doozy service and store WC credentials.
	 *
	 * @param array $wc_credentials Array with consumer_key, consumer_secret, key_id.
	 * @param int   $webhook_id     WooCommerce webhook ID.
	 * @return array|WP_Error
	 */
	public static function activate_plugin( $wc_credentials, $webhook_id ) {
		return self::stores_request( 'api/stores/activate', 'PUT', array(
			'wcConsumerKey'    => $wc_credentials['consumer_key'],
			'wcConsumerSecret' => $wc_credentials['consumer_secret'],
			'wcApiKeyId'       => $wc_credentials['key_id'],
			'webhookId'        => $webhook_id,
		) );
	}

	/**
	 * Deactivate plugin - notify the Doozy service.
	 *
	 * @return array|WP_Error
	 */
	public static function deactivate_plugin() {
		return self::stores_request( 'api/stores/deactivate', 'PUT' );
	}

	/**
	 * Get plugin status from the Doozy service.
	 *
	 * @return array|WP_Error
	 */
	public static function get_plugin_status() {
		return self::stores_request( 'api/stores/plugin-status', 'GET' );
	}

}

