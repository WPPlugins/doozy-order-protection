<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 */
class Doozy_Order_Protection_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @param string $plugin_name The name of this plugin.
	 * @param string $version     The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 */
	public function enqueue_styles() {
		if ( ! $this->is_plugin_page() ) {
			return;
		}

		wp_enqueue_style(
			$this->plugin_name,
			DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'admin/css/doozy-order-protection-admin.css',
			array(),
			$this->version,
			'all'
		);

		// Enqueue WordPress color picker styles
		wp_enqueue_style( 'wp-color-picker' );

		// Onboarding page gets its own stylesheet.
		if ( $this->is_onboarding_page() ) {
			wp_enqueue_style(
				$this->plugin_name . '-onboarding',
				DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'admin/css/doozy-onboarding.css',
				array(),
				$this->version,
				'all'
			);
		}
	}

	/**
	 * Register the JavaScript for the admin area.
	 */
	public function enqueue_scripts() {
		if ( ! $this->is_plugin_page() ) {
			return;
		}

		// Enqueue WordPress color picker
		wp_enqueue_script( 'wp-color-picker' );

		wp_enqueue_script(
			$this->plugin_name,
			DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'admin/js/doozy-order-protection-admin.js',
			array( 'jquery', 'wp-color-picker' ),
			$this->version,
			true
		);

		$defaults   = $this->get_default_appearance_settings();
		$admin_data = array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'doozy_admin_nonce' ),
			'defaults' => $defaults,
			'i18n'     => array(
				'confirmRegenerateKey'    => __( 'Are you sure you want to regenerate the API key? The old key will stop working immediately.', 'doozy-order-protection' ),
				'confirmRegenerateSecret' => __( 'Are you sure you want to regenerate the webhook secret? You will need to update any integrations using the old secret.', 'doozy-order-protection' ),
				'confirmResetAppearance'  => __( 'Reset all appearance settings to defaults?', 'doozy-order-protection' ),
				'regenerating'            => __( 'Regenerating...', 'doozy-order-protection' ),
				'createNewKey'            => __( 'Create New Key', 'doozy-order-protection' ),
				'createNewSecret'         => __( 'Create New Secret', 'doozy-order-protection' ),
				'regenerateKeyFailed'     => __( 'Failed to regenerate API key. Please try again.', 'doozy-order-protection' ),
				'regenerateSecretFailed'  => __( 'Failed to regenerate webhook secret. Please try again.', 'doozy-order-protection' ),
				'confirmRepair'           => __( 'This will recreate WooCommerce API credentials and sync them with the Doozy service. The old credentials will be invalidated. Continue?', 'doozy-order-protection' ),
				'repairing'               => __( 'Repairing...', 'doozy-order-protection' ),
				'repairFailed'            => __( 'Failed to repair connection. Please try again.', 'doozy-order-protection' ),
				'repairConnection'        => __( 'Repair Connection', 'doozy-order-protection' ),
				'error'                   => __( 'Error: ', 'doozy-order-protection' ),
			),
		);
		wp_localize_script( $this->plugin_name, 'doozyAdmin', $admin_data );

		// Onboarding page gets its own script.
		if ( $this->is_onboarding_page() ) {
			wp_enqueue_script(
				$this->plugin_name . '-onboarding',
				DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'admin/js/doozy-onboarding.js',
				array(),
				$this->version,
				true
			);
			wp_localize_script(
				$this->plugin_name . '-onboarding',
				'doozyOnboarding',
				array(
					'ajax_url'   => admin_url( 'admin-ajax.php' ),
					'nonce'      => wp_create_nonce( 'doozy_warmup' ),
					'connecting' => __( 'Connecting to Doozy. This can take up to 30 seconds.', 'doozy-order-protection' ),
				)
			);
		}
	}

	/**
	 * Wake the Doozy services while the merchant finishes the form (fire and forget).
	 */
	public function ajax_warmup() {
		check_ajax_referer( 'doozy_warmup', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}

		Doozy_Order_Protection_API_Client::warm_up();
		wp_send_json_success();
	}

	/**
	 * Handle regenerate API key AJAX request.
	 */
	public function ajax_regenerate_api_key() {
		check_ajax_referer( 'doozy_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'doozy-order-protection' ) ) );
		}

		$result = Doozy_Order_Protection_API_Client::regenerate_api_key();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to regenerate API key. Please try again.', 'doozy-order-protection' ) ) );
		}

		$new_key = get_option( 'doozy_order_protection_api_key' );
		$masked_key = $this->ends_in( $new_key );

		wp_send_json_success( array(
			'message'    => __( 'API key regenerated successfully.', 'doozy-order-protection' ),
			'masked_key' => $masked_key,
		) );
	}

	/**
	 * Handle regenerate webhook secret AJAX request.
	 */
	public function ajax_regenerate_webhook_secret() {
		check_ajax_referer( 'doozy_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'doozy-order-protection' ) ) );
		}

		$result = Doozy_Order_Protection_API_Client::regenerate_webhook_secret();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to regenerate webhook secret. Please try again.', 'doozy-order-protection' ) ) );
		}

		$new_secret = get_option( 'doozy_order_protection_webhook_secret' );
		$masked_secret = $this->ends_in( $new_secret );

		wp_send_json_success( array(
			'message'       => __( 'Webhook secret regenerated successfully.', 'doozy-order-protection' ),
			'masked_secret' => $masked_secret,
		) );
	}

	/**
	 * Handle repair connection AJAX request.
	 *
	 * Deletes existing WC credentials and re-runs the full activation flow,
	 * sending fresh WC API key and webhook info to the Doozy service.
	 */
	public function ajax_repair_connection() {
		check_ajax_referer( 'doozy_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'doozy-order-protection' ) ) );
		}

		require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-api-client.php';

		if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
			wp_send_json_error( array( 'message' => __( 'Store is not registered.', 'doozy-order-protection' ) ) );
		}

		// Clear existing WC credentials so complete_activation() recreates them.
		Doozy_Order_Protection_API_Client::delete_wc_api_key();
		delete_option( 'doozy_order_protection_activation_synced' );

		$success = doozy_order_protection_complete_activation();

		if ( $success ) {
			wp_send_json_success( array(
				'message' => __( 'Connection repaired. WooCommerce credentials have been synced.', 'doozy-order-protection' ),
			) );
		} else {
			wp_send_json_error( array(
				'message' => __( 'Repair failed. The backend service may be temporarily unavailable — please try again.', 'doozy-order-protection' ),
			) );
		}
	}

	/**
	 * Show a secret as dots plus its last four characters only.
	 *
	 * @param string $value Secret value.
	 * @return string
	 */
	private function ends_in( $value ) {
		if ( '' === (string) $value ) {
			return '';
		}
		/* translators: %s: last four characters of a key. */
		return sprintf( __( '•••••••• Ends in %s', 'doozy-order-protection' ), substr( $value, -4 ) );
	}

	/**
	 * Get the truncated WooCommerce consumer key from the API keys table.
	 *
	 * @param int|false $key_id WooCommerce API key ID.
	 * @return string Masked key or empty string.
	 */
	private function get_wc_truncated_key( $key_id ) {
		if ( ! $key_id ) {
			return '';
		}

		global $wpdb;
		$truncated = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT truncated_key FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d",
				$key_id
			)
		);

		return $truncated ? $this->ends_in( $truncated ) : '';
	}

	/**
	 * Check if we're on a plugin admin page.
	 *
	 * @return bool
	 */
	private function is_plugin_page() {
		$screen = get_current_screen();
		return $screen && strpos( $screen->id, 'doozy-protection' ) !== false;
	}

	/**
	 * Check if we're on the onboarding page.
	 *
	 * @return bool
	 */
	private function is_onboarding_page() {
		$screen = get_current_screen();
		return $screen && strpos( $screen->id, 'doozy-protection-onboarding' ) !== false;
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		// Main menu - Settings only
		add_menu_page(
			__( 'Doozy Order Protection', 'doozy-order-protection' ),
			__( 'Doozy Order Protection', 'doozy-order-protection' ),
			'manage_options',
			'doozy-protection-settings',
			array( $this, 'display_settings_page' ),
			'dashicons-shield-alt',
			56
		);

		// Hidden onboarding page (not in menu)
		add_submenu_page(
			null, // No parent - hidden from menu
			__( 'Welcome to Doozy', 'doozy-order-protection' ),
			__( 'Onboarding', 'doozy-order-protection' ),
			'manage_options',
			'doozy-protection-onboarding',
			array( $this, 'display_onboarding_page' )
		);
	}

	/**
	 * Display the settings page.
	 */
	public function display_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'doozy-order-protection' ) );
		}

		// Handle form submission
		if ( isset( $_POST['doozy_settings_nonce'] ) && 
		     wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['doozy_settings_nonce'] ) ), 'doozy_settings' ) ) {
			$this->save_settings();
		}

		$this->render_settings_page();
	}

	/**
	 * Display the profile page.
	 */
	public function display_profile_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'doozy-order-protection' ) );
		}

		// Handle form submission
		if ( isset( $_POST['doozy_profile_nonce'] ) && 
		     wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['doozy_profile_nonce'] ) ), 'doozy_profile' ) ) {
			$this->save_profile();
		}

		$this->render_profile_page();
	}

	/**
	 * Display the onboarding page.
	 */
	public function display_onboarding_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'doozy-order-protection' ) );
		}

		// If onboarding is already completed, redirect to settings
		if ( get_option( 'doozy_order_protection_onboarding_completed', false ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-settings' ) );
			exit;
		}

		// Handle form submission
		$onboarding_error = '';
		if ( isset( $_POST['doozy_onboarding_nonce'] ) && 
		     wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['doozy_onboarding_nonce'] ) ), 'doozy_onboarding' ) ) {
			$on_page_two = ( 2 === $this->get_onboarding_step() );
			$result      = $on_page_two ? $this->save_onboarding() : $this->save_onboarding_store();
			if ( true === $result ) {
				if ( $on_page_two ) {
					update_option( 'doozy_order_protection_onboarding_completed', true );
					wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-settings&onboarding=complete' ) );
				} else {
					wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-onboarding' ) );
				}
				exit;
			}
			$onboarding_error = is_string( $result ) ? $result : __( 'An unexpected error occurred. Please try again.', 'doozy-order-protection' );
		}

		$this->render_onboarding_page( $onboarding_error );
	}

	/**
	 * Get API status for both services.
	 *
	 * @return array
	 */
	private function get_api_status() {
		// The "Fix" button sends the user here to force a fresh check.
		if ( isset( $_GET['doozy_recheck'] ) && check_admin_referer( 'doozy_recheck' ) ) {
			delete_transient( 'doozy_order_protection_health' );
		}

		// Credential problems come first: the user can fix those by regenerating the named item.
		$missing = array();
		if ( ! get_option( 'doozy_order_protection_api_key' ) ) {
			$missing[] = __( 'API key', 'doozy-order-protection' );
		}
		if ( ! get_option( 'doozy_order_protection_webhook_secret' ) ) {
			$missing[] = __( 'Webhook secret', 'doozy-order-protection' );
		}
		if ( ! get_option( 'doozy_order_protection_activation_synced', false ) || ! get_option( 'doozy_order_protection_wc_api_key_id' ) ) {
			$missing[] = __( 'WooCommerce key', 'doozy-order-protection' );
		}

		if ( $missing ) {
			return array(
				'status'  => 'partial',
				/* translators: %s: comma-separated list, e.g. "API key, Webhook secret". */
				'message' => sprintf( __( 'Action needed: regenerate your %s below.', 'doozy-order-protection' ), implode( ', ', $missing ) ),
				'fixable' => false,
			);
		}

		// Only a successful check is cached, so a failure is re-tested on the next load.
		if ( false === get_transient( 'doozy_order_protection_health' ) ) {
			$reachable = $this->is_service_healthy( doozy_get_service_url( 'storesApiUrl' ) )
				&& $this->is_service_healthy( doozy_get_service_url( 'usersApiUrl' ) );
			if ( $reachable ) {
				set_transient( 'doozy_order_protection_health', 1, 5 * MINUTE_IN_SECONDS );
			} else {
				return array(
					'status'  => 'error',
					'message' => __( 'Connection issue. We could not reach Doozy.', 'doozy-order-protection' ),
					'fixable' => true,
				);
			}
		}

		return array( 'status' => 'connected', 'message' => __( 'Connected', 'doozy-order-protection' ), 'fixable' => false );
	}

	/**
	 * Whether a Doozy service answers its /health endpoint with status "ok".
	 *
	 * @param string $base_url Service base URL.
	 * @return bool
	 */
	private function is_service_healthy( $base_url ) {
		$response = wp_remote_get( trailingslashit( $base_url ) . 'health', array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return isset( $body['status'] ) && 'ok' === $body['status'];
	}

	/**
	 * Get widget placement options for cart page.
	 */
	private function get_cart_placement_options() {
		return array(
			'woocommerce_before_cart_totals'          => __( 'Before Cart Totals (default)', 'doozy-order-protection' ),
			'woocommerce_cart_totals_before_shipping' => __( 'Before Shipping', 'doozy-order-protection' ),
			'woocommerce_cart_totals_after_shipping'  => __( 'After Shipping', 'doozy-order-protection' ),
			'woocommerce_cart_totals_before_order_total' => __( 'Before Order Total', 'doozy-order-protection' ),
			'woocommerce_proceed_to_checkout'         => __( 'Before Checkout Button', 'doozy-order-protection' ),
		);
	}

	/**
	 * Get widget placement options for checkout page.
	 */
	private function get_checkout_placement_options() {
		return array(
			'woocommerce_checkout_before_order_review' => __( 'Before Order Review (default)', 'doozy-order-protection' ),
			'woocommerce_review_order_before_cart_contents' => __( 'Before Cart Contents', 'doozy-order-protection' ),
			'woocommerce_review_order_after_cart_contents'  => __( 'After Cart Contents', 'doozy-order-protection' ),
			'woocommerce_review_order_before_shipping' => __( 'Before Shipping', 'doozy-order-protection' ),
			'woocommerce_review_order_after_shipping'  => __( 'After Shipping', 'doozy-order-protection' ),
			'woocommerce_review_order_before_order_total' => __( 'Before Order Total', 'doozy-order-protection' ),
			'woocommerce_review_order_before_submit'   => __( 'Before Place Order Button', 'doozy-order-protection' ),
		);
	}

	/**
	 * Get default appearance settings.
	 */
	private function get_default_appearance_settings() {
		return array(
			'background_color'   => '#f8f9fa',
			'text_color'         => '#1f2937',
			'accent_color'       => '#22c55e',
			'checkbox_color'     => '#6366f1',
		);
	}

	/**
	 * Render the settings page.
	 */
	private function render_settings_page() {
		$enabled         = get_option( 'doozy_order_protection_enabled', 'yes' );
		$fee_name        = get_option( 'doozy_order_protection_fee_name', 'Order Protection' );
		$default_checked = get_option( 'doozy_order_protection_default_checked', 'yes' );
		$cart_placement  = get_option( 'doozy_order_protection_cart_placement', 'woocommerce_before_cart_totals' );
		$checkout_placement = get_option( 'doozy_order_protection_checkout_placement', 'woocommerce_checkout_before_order_review' );
		$api_key         = get_option( 'doozy_order_protection_api_key', '' );
		$webhook_secret  = get_option( 'doozy_order_protection_webhook_secret', '' );
		$api_status      = $this->get_api_status();
		$wc_synced       = get_option( 'doozy_order_protection_activation_synced', false );
		$wc_key_id       = get_option( 'doozy_order_protection_wc_api_key_id' );
		$wc_truncated    = $this->get_wc_truncated_key( $wc_key_id );
		
		// Appearance settings
		$defaults = $this->get_default_appearance_settings();
		$appearance = get_option( 'doozy_order_protection_appearance', array() );
		$appearance = wp_parse_args( $appearance, $defaults );
		
		// Get settings from API if registered
		$protection_settings = array(
			'percentage' => 5,
			'minimum'    => 0.99,
			'maximum'    => 50.00,
		);
		
		$store_status = 'active';
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			// Refresh service URLs from the Doozy backend (best-effort).
			if ( false === get_transient( 'doozy_order_protection_config_refreshed' ) ) {
				Doozy_Order_Protection_API_Client::refresh_config();
				set_transient( 'doozy_order_protection_config_refreshed', 1, HOUR_IN_SECONDS );
			}

			// Sync locale if not done yet (one-time sync for existing stores)
			$locale_synced = get_option( 'doozy_order_protection_locale_synced', false );
			if ( ! $locale_synced ) {
				Doozy_Order_Protection_API_Client::sync_locale();
				update_option( 'doozy_order_protection_locale_synced', true );
			}
			
			$api_settings = get_transient( 'doozy_order_protection_api_settings' );
			$fresh_fetch  = false === $api_settings;
			if ( false === $api_settings ) {
				$api_settings = Doozy_Order_Protection_API_Client::get_settings();
				if ( ! is_wp_error( $api_settings ) ) {
					set_transient( 'doozy_order_protection_api_settings', $api_settings, 5 * MINUTE_IN_SECONDS );
				}
			}
			if ( ! is_wp_error( $api_settings ) && isset( $api_settings['data']['store']['settings'] ) ) {
				$s = $api_settings['data']['store']['settings'];
				$protection_settings['percentage'] = $s['protectionPercentage'];
				$protection_settings['minimum']    = $s['minimumFee'];
				$protection_settings['maximum']    = $s['maximumFee'];

				if ( ! empty( $api_settings['data']['store']['status'] ) ) {
					$store_status = sanitize_key( $api_settings['data']['store']['status'] );
				}

				// Mirror the backend on/off state so a store switched off at Doozy is not shown as enabled here.
				// Saving settings pushes the local choice to the backend, so the two stay in step.
				if ( isset( $s['isEnabled'] ) ) {
					$enabled = $s['isEnabled'] ? 'yes' : 'no';
					// Only a fresh answer may change the stored choice; a cached one can be stale.
					if ( $fresh_fetch && get_option( 'doozy_order_protection_enabled', 'yes' ) !== $enabled ) {
						update_option( 'doozy_order_protection_enabled', $enabled );
					}
				}
			}
		}

		// Protection can only be on while the store is active; everything else stays editable.
		$status_locked = 'active' !== $store_status;
		if ( $status_locked ) {
			$enabled = 'no'; // display only; the stored choice is left alone.
		}

		$is_registered = ! empty( $api_key );
		$masked_key = $is_registered ? $this->ends_in( $api_key ) : '';
		$masked_secret = ! empty( $webhook_secret ) ? $this->ends_in( $webhook_secret ) : '';
		
		$cart_placements = $this->get_cart_placement_options();
		$checkout_placements = $this->get_checkout_placement_options();
		$merchant_dashboard_url = 'https://merchants.doozyorderprotection.com';
		$logo_url = DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'assets/images/logo.svg';
		?>
		<div class="wrap doozy-settings-wrap">
			<div class="doozy-settings-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="Doozy Order Protection" class="doozy-settings-logo">
				<a href="<?php echo esc_url( $merchant_dashboard_url ); ?>" target="_blank" class="doozy-dashboard-btn">
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
						<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
					</svg>
					<?php esc_html_e( 'Merchant Dashboard', 'doozy-order-protection' ); ?>
				</a>
			</div>
			
		<?php if ( isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="doozy-notice doozy-notice-success">
				<span class="dashicons dashicons-yes-alt"></span>
				<?php esc_html_e( 'Settings saved successfully.', 'doozy-order-protection' ); ?>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['status-blocked'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="doozy-notice doozy-notice-warning">
				<span class="dashicons dashicons-warning"></span>
				<?php echo esc_html( $this->status_message( sanitize_key( wp_unslash( $_GET['status-blocked'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['onboarding'] ) && 'complete' === sanitize_text_field( wp_unslash( $_GET['onboarding'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="doozy-notice doozy-notice-success">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php esc_html_e( 'Welcome! Your store is now set up with Doozy Order Protection.', 'doozy-order-protection' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['reactivated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['reactivated'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="doozy-notice doozy-notice-success">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php esc_html_e( 'Welcome back! Your store has been reconnected.', 'doozy-order-protection' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_registered ) : ?>
				<div class="doozy-notice doozy-notice-warning">
					<span class="dashicons dashicons-warning"></span>
					<?php esc_html_e( 'Your store is not connected to Doozy yet.', 'doozy-order-protection' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=doozy-protection-onboarding' ) ); ?>"><?php esc_html_e( 'Finish setup', 'doozy-order-protection' ); ?></a>
				</div>
			<?php elseif ( ! get_option( 'doozy_order_protection_onboarding_completed', false ) && get_option( 'doozy_order_protection_onboarding_address' ) ) : ?>
				<div class="doozy-notice doozy-notice-warning">
					<span class="dashicons dashicons-warning"></span>
					<?php esc_html_e( 'Your store is connected. Create your dashboard login to finish setup.', 'doozy-order-protection' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=doozy-protection-onboarding' ) ); ?>"><?php esc_html_e( 'Finish setup', 'doozy-order-protection' ); ?></a>
				</div>
			<?php endif; ?>

			<!-- Tabs Navigation -->
			<div class="doozy-tabs">
				<a href="#" class="doozy-tab active" data-tab="connection"><?php esc_html_e( 'Connection', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="protection"><?php esc_html_e( 'Protection', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="widget"><?php esc_html_e( 'Widget', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="support"><?php esc_html_e( 'Support', 'doozy-order-protection' ); ?></a>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'doozy_settings', 'doozy_settings_nonce' ); ?>
				<input type="hidden" name="active_tab" id="active_tab" value="connection">
				
				<!-- Connection Tab -->
				<div class="doozy-tab-content active" data-tab="connection">
					<div class="doozy-card">
						<div class="doozy-card-body">
							<div class="doozy-status-card <?php echo esc_attr( 'connected' === $api_status['status'] ? 'is-ok' : 'is-error' ); ?>">
								<span class="doozy-status-badge">
									<span class="dashicons <?php echo esc_attr( 'connected' === $api_status['status'] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>"></span>
									<?php echo esc_html( $api_status['message'] ); ?>
								</span>
								<?php if ( ! empty( $api_status['fixable'] ) || 'connected' === $api_status['status'] ) : ?>
									<a class="doozy-btn-secondary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'doozy_recheck', 1 ), 'doozy_recheck' ) ); ?>">
										<?php echo esc_html( 'connected' === $api_status['status'] ? __( 'Check again', 'doozy-order-protection' ) : __( 'Fix', 'doozy-order-protection' ) ); ?>
									</a>
								<?php endif; ?>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'API Key', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<div class="doozy-credentials-row">
										<input type="text" id="doozy-api-key" value="<?php echo esc_attr( $masked_key ); ?>" readonly>
										<button type="button" id="doozy-regenerate-api-key" class="doozy-btn-secondary" <?php echo esc_attr( ! $is_registered ? 'disabled' : '' ); ?>>
											<?php esc_html_e( 'Regenerate', 'doozy-order-protection' ); ?>
										</button>
									</div>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Webhook Secret', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<div class="doozy-credentials-row">
										<input type="text" id="doozy-webhook-secret" value="<?php echo esc_attr( $masked_secret ); ?>" readonly>
										<button type="button" id="doozy-regenerate-webhook-secret" class="doozy-btn-secondary" <?php echo esc_attr( ! $is_registered ? 'disabled' : '' ); ?>>
											<?php esc_html_e( 'Regenerate', 'doozy-order-protection' ); ?>
										</button>
									</div>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'WooCommerce Key', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
								<?php if ( $wc_synced && $wc_truncated ) : ?>
									<div class="doozy-credentials-row">
										<input type="text" id="doozy-wc-key" value="<?php echo esc_attr( $wc_truncated ); ?>" readonly>
									<button type="button" id="doozy-repair-connection" class="doozy-btn-secondary" <?php echo esc_attr( ! $is_registered ? 'disabled' : '' ); ?>>
										<?php esc_html_e( 'Regenerate', 'doozy-order-protection' ); ?>
										</button>
									</div>
								<?php else : ?>
									<div class="doozy-notice doozy-notice-warning" style="margin:0;">
										<span class="dashicons dashicons-warning"></span>
										<?php esc_html_e( 'WooCommerce credentials are not configured. Click Repair to sync them with the Doozy service.', 'doozy-order-protection' ); ?>
									</div>
									<div class="doozy-credentials-row" style="margin-top:8px;">
									<button type="button" id="doozy-repair-connection" class="doozy-btn-secondary" <?php echo esc_attr( ! $is_registered ? 'disabled' : '' ); ?>>
										<span class="dashicons dashicons-update" style="margin-right:4px;vertical-align:middle;"></span>
											<?php esc_html_e( 'Repair Connection', 'doozy-order-protection' ); ?>
										</button>
									</div>
								<?php endif; ?>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Pricing', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<p class="doozy-form-hint" style="margin: 0 0 12px 0;"><?php esc_html_e( 'Managed in the Merchant Dashboard.', 'doozy-order-protection' ); ?></p>
									<div class="doozy-pricing-grid">
										<div class="doozy-pricing-item">
											<div class="doozy-pricing-label"><?php esc_html_e( 'Rate', 'doozy-order-protection' ); ?></div>
											<div class="doozy-pricing-value"><?php echo esc_html( $protection_settings['percentage'] ); ?>%</div>
										</div>
										<div class="doozy-pricing-item">
											<div class="doozy-pricing-label"><?php esc_html_e( 'Minimum', 'doozy-order-protection' ); ?></div>
											<div class="doozy-pricing-value"><?php echo wp_kses_post( wc_price( $protection_settings['minimum'] ) ); ?></div>
										</div>
										<div class="doozy-pricing-item">
											<div class="doozy-pricing-label"><?php esc_html_e( 'Maximum', 'doozy-order-protection' ); ?></div>
											<div class="doozy-pricing-value"><?php echo wp_kses_post( wc_price( $protection_settings['maximum'] ) ); ?></div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Protection Tab -->
				<div class="doozy-tab-content" data-tab="protection">
					<div class="doozy-card">
						<div class="doozy-card-body">
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Enable Protection', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<div class="doozy-toggle-row">
										<label class="doozy-toggle">
											<input type="checkbox" name="enabled" value="yes" <?php checked( $enabled, 'yes' ); ?> <?php disabled( $status_locked ); ?>>
											<span class="doozy-toggle-slider"></span>
										</label>
										<span class="doozy-toggle-label"><?php esc_html_e( 'Show protection option on cart and checkout', 'doozy-order-protection' ); ?></span>
									</div>
									<?php if ( $status_locked ) : ?>
										<p class="doozy-form-hint"><?php echo esc_html( $this->status_message( $store_status ) ); ?> <a href="#" class="doozy-tab-link" data-tab="support"><?php esc_html_e( 'Contact support', 'doozy-order-protection' ); ?></a></p>
									<?php endif; ?>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Default State', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<div class="doozy-toggle-row">
										<label class="doozy-toggle">
											<input type="checkbox" name="default_checked" value="yes" <?php checked( $default_checked, 'yes' ); ?>>
											<span class="doozy-toggle-slider"></span>
										</label>
										<span class="doozy-toggle-label"><?php esc_html_e( 'Protection enabled by default', 'doozy-order-protection' ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Placement Tab -->
				<div class="doozy-tab-content" data-tab="widget">
					<div class="doozy-card">
						<div class="doozy-card-body">
							<p class="doozy-form-hint" style="margin: 0 0 16px 0;"><?php esc_html_e( 'Choose where the protection widget appears on classic (non-block) themes. Block themes use automatic placement.', 'doozy-order-protection' ); ?></p>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Cart Page', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<select name="cart_placement">
										<?php foreach ( $cart_placements as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $cart_placement, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Checkout Page', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<select name="checkout_placement">
										<?php foreach ( $checkout_placements as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $checkout_placement, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
						</div>
					</div>

				<!-- Appearance (same Widget tab) -->
					<div class="doozy-card">
						<div class="doozy-card-header" style="justify-content: flex-end;">
							<button type="button" id="doozy-reset-appearance" class="doozy-btn-reset"><?php esc_html_e( 'Reset to Defaults', 'doozy-order-protection' ); ?></button>
						</div>
						<div class="doozy-card-body">
							<!-- Live Preview inline -->
							<div class="doozy-form-row" style="border-bottom: 1px solid #dcdcde; padding-bottom: 20px; margin-bottom: 6px;">
								<div class="doozy-form-label"><?php esc_html_e( 'Preview', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<div class="doozy-widget-preview" id="doozy-widget-preview">
										<div id="preview-widget" style="margin: 0; padding: 16px; background: <?php echo esc_attr( $appearance['background_color'] ); ?>; border: 1px solid #e2e4e7; border-radius: 4px; max-width: 500px;">
											<div style="display: flex; align-items: flex-start; gap: 12px;">
												<input type="checkbox" id="preview-checkbox" checked style="margin-top: 3px; width: 18px; height: 18px; accent-color: <?php echo esc_attr( $appearance['checkbox_color'] ); ?>; flex-shrink: 0; cursor: pointer;">
												<div style="flex: 1; display: flex; justify-content: space-between; align-items: flex-start;">
													<div>
														<span style="font-weight: 500; display: block; color: <?php echo esc_attr( $appearance['text_color'] ); ?>;">
															<span id="preview-label"><?php esc_html_e( 'Doozy Order Protection', 'doozy-order-protection' ); ?></span>
															<span id="preview-price" style="color: <?php echo esc_attr( $appearance['accent_color'] ); ?>; font-weight: 600;">(+$2.99)</span>
														</span>
														<span id="preview-description" style="font-size: 13px; color: <?php echo esc_attr( $appearance['text_color'] ); ?>; opacity: 0.7; display: block; margin-top: 4px; line-height: 1.4;">
															<?php esc_html_e( 'Protect your order against loss, theft, or damage during shipping.', 'doozy-order-protection' ); ?>
														</span>
													</div>
													<span id="preview-info-icon" style="padding: 4px; flex-shrink: 0; margin-left: 8px;">
														<svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">
															<circle cx="9" cy="9" r="8" stroke="<?php echo esc_attr( $appearance['text_color'] ); ?>" stroke-width="1.5" fill="none" opacity="0.5"/>
															<path d="M9 8V13" stroke="<?php echo esc_attr( $appearance['text_color'] ); ?>" stroke-width="1.5" stroke-linecap="round" opacity="0.5"/>
															<circle cx="9" cy="5.5" r="1" fill="<?php echo esc_attr( $appearance['text_color'] ); ?>" opacity="0.5"/>
														</svg>
													</span>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Background Color', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<input type="text" name="appearance[background_color]" id="background_color" value="<?php echo esc_attr( $appearance['background_color'] ); ?>" class="doozy-color-picker" data-default-color="<?php echo esc_attr( $defaults['background_color'] ); ?>">
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Text Color', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<input type="text" name="appearance[text_color]" id="text_color" value="<?php echo esc_attr( $appearance['text_color'] ); ?>" class="doozy-color-picker" data-default-color="<?php echo esc_attr( $defaults['text_color'] ); ?>">
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Price Color', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<input type="text" name="appearance[accent_color]" id="accent_color" value="<?php echo esc_attr( $appearance['accent_color'] ); ?>" class="doozy-color-picker" data-default-color="<?php echo esc_attr( $defaults['accent_color'] ); ?>">
									<p class="doozy-form-hint"><?php esc_html_e( 'Color of the price text (e.g., +$2.99).', 'doozy-order-protection' ); ?></p>
								</div>
							</div>
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Checkbox Color', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<input type="text" name="appearance[checkbox_color]" id="checkbox_color" value="<?php echo esc_attr( $appearance['checkbox_color'] ); ?>" class="doozy-color-picker" data-default-color="<?php echo esc_attr( $defaults['checkbox_color'] ); ?>">
								</div>
							</div>
						</div>
					</div>
				</div>

				<div class="doozy-submit-row">
					<button type="submit" class="doozy-submit-btn"><?php esc_html_e( 'Save Changes', 'doozy-order-protection' ); ?></button>
				</div>
			</form>

			<!-- Support tab: information only, kept outside the settings form. -->
			<div class="doozy-tab-content" data-tab="support">
				<div class="doozy-card">
					<div class="doozy-card-body doozy-support">
						<h2><?php esc_html_e( 'We are here to help', 'doozy-order-protection' ); ?></h2>
						<p><?php esc_html_e( 'Our team can help you set up the plugin, answer questions about how Doozy works, and look into anything that is not working as expected.', 'doozy-order-protection' ); ?></p>

						<div class="doozy-support-contact">
							<div>
								<span class="doozy-support-label"><?php esc_html_e( 'Email us at', 'doozy-order-protection' ); ?></span>
								<a class="doozy-support-email" href="mailto:support@doozyorderprotection.com">support@doozyorderprotection.com</a>
							</div>
							<strong><?php esc_html_e( 'We reply within 24 hours.', 'doozy-order-protection' ); ?></strong>
						</div>

						<h3><?php esc_html_e( 'What we can help with', 'doozy-order-protection' ); ?></h3>
						<ul class="doozy-support-list">
							<li><?php esc_html_e( 'Setting up the plugin and connecting your store', 'doozy-order-protection' ); ?></li>
							<li><?php esc_html_e( 'Questions about protection, fees and claims', 'doozy-order-protection' ); ?></li>
							<li><?php esc_html_e( 'Problems at checkout or with your connection', 'doozy-order-protection' ); ?></li>
							<li><?php esc_html_e( 'Billing and invoices', 'doozy-order-protection' ); ?></li>
						</ul>

						<h3><?php esc_html_e( 'To help us answer faster', 'doozy-order-protection' ); ?></h3>
						<p><?php esc_html_e( 'Include what you were doing when the problem happened, and these details:', 'doozy-order-protection' ); ?></p>
						<dl class="doozy-support-details">
							<dt><?php esc_html_e( 'Store', 'doozy-order-protection' ); ?></dt>
							<dd><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></dd>
							<dt><?php esc_html_e( 'Plugin', 'doozy-order-protection' ); ?></dt>
							<dd><?php echo esc_html( DOOZY_ORDER_PROTECTION_VERSION ); ?></dd>
							<?php if ( defined( 'WC_VERSION' ) ) : ?>
								<dt><?php esc_html_e( 'WooCommerce', 'doozy-order-protection' ); ?></dt>
								<dd><?php echo esc_html( WC_VERSION ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
			</div>
		</div>

		<?php
	}

	/**
	 * Render the profile page.
	 */
	private function render_profile_page() {
		$profile = array(
			'firstName' => '',
			'lastName'  => '',
			'email'     => get_option( 'admin_email' ),
			'phone'     => '',
			'address'   => '',
			'city'      => '',
			'state'     => '',
			'country'   => '',
			'postcode'  => '',
		);
		$has_password = false;
		$profile_completed = false;

		// Get profile from API if registered
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			$api_profile = Doozy_Order_Protection_API_Client::get_profile();
			if ( ! is_wp_error( $api_profile ) && isset( $api_profile['data'] ) ) {
				$data = $api_profile['data'];
				$profile['email'] = $data['email'];
				$has_password = $data['hasPassword'];
				$profile_completed = $data['profileCompleted'];
				if ( isset( $data['profile'] ) ) {
					$profile = array_merge( $profile, array_filter( $data['profile'] ) );
				}
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Doozy Protection Profile', 'doozy-order-protection' ); ?></h1>
			
		<?php if ( isset( $_GET['profile-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['profile-updated'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Profile saved successfully.', 'doozy-order-protection' ); ?></p>
			</div>
		<?php endif; ?>

			<?php if ( ! $profile_completed ) : ?>
				<div class="notice notice-info">
					<p><?php esc_html_e( 'Please complete your profile to activate your store.', 'doozy-order-protection' ); ?></p>
				</div>
			<?php else : ?>
				<div class="notice notice-success">
					<p><?php esc_html_e( 'Your profile is complete and your store is active!', 'doozy-order-protection' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'doozy_profile', 'doozy_profile_nonce' ); ?>
				
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'doozy-order-protection' ); ?></th>
						<td>
							<input type="email" value="<?php echo esc_attr( $profile['email'] ); ?>" class="regular-text" disabled>
							<p class="description"><?php esc_html_e( 'Email is set from your WordPress admin email.', 'doozy-order-protection' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="first_name"><?php esc_html_e( 'First Name', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="first_name" name="first_name" value="<?php echo esc_attr( $profile['firstName'] ); ?>" class="regular-text" required>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="last_name"><?php esc_html_e( 'Last Name', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="last_name" name="last_name" value="<?php echo esc_attr( $profile['lastName'] ); ?>" class="regular-text" required>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="phone"><?php esc_html_e( 'Phone', 'doozy-order-protection' ); ?></label></th>
						<td>
							<input type="tel" id="phone" name="phone" value="<?php echo esc_attr( $profile['phone'] ); ?>" class="regular-text">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="address"><?php esc_html_e( 'Address', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="address" name="address" value="<?php echo esc_attr( $profile['address'] ); ?>" class="regular-text" required>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="city"><?php esc_html_e( 'City', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="city" name="city" value="<?php echo esc_attr( $profile['city'] ); ?>" class="regular-text" required>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="state"><?php esc_html_e( 'State / Province', 'doozy-order-protection' ); ?></label></th>
						<td>
							<input type="text" id="state" name="state" value="<?php echo esc_attr( $profile['state'] ); ?>" class="regular-text">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="country"><?php esc_html_e( 'Country', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="country" name="country" value="<?php echo esc_attr( $profile['country'] ); ?>" class="regular-text" required>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="postcode"><?php esc_html_e( 'Postcode', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="text" id="postcode" name="postcode" value="<?php echo esc_attr( $profile['postcode'] ); ?>" class="regular-text" required>
						</td>
					</tr>
				</table>

				<hr>
				<h2><?php esc_html_e( 'Password', 'doozy-order-protection' ); ?></h2>
				<p class="description"><?php esc_html_e( 'This password will be used to login to the Doozy Merchant Portal (coming soon).', 'doozy-order-protection' ); ?></p>
				
				<table class="form-table">
					<tr>
						<th scope="row"><label for="password"><?php echo $has_password ? esc_html__( 'New Password', 'doozy-order-protection' ) : esc_html__( 'Password', 'doozy-order-protection' ); ?> *</label></th>
						<td>
							<input type="password" id="password" name="password" class="regular-text" minlength="8" <?php echo esc_attr( ! $has_password ? 'required' : '' ); ?>>
							<p class="description">
								<?php if ( $has_password ) : ?>
									<?php esc_html_e( 'Leave blank to keep current password.', 'doozy-order-protection' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Minimum 8 characters.', 'doozy-order-protection' ); ?>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="password_confirm"><?php esc_html_e( 'Confirm Password', 'doozy-order-protection' ); ?></label></th>
						<td>
							<input type="password" id="password_confirm" name="password_confirm" class="regular-text">
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save Profile', 'doozy-order-protection' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Current onboarding page: 1 (store) until the store is registered and synced, then 2 (person).
	 *
	 * @return int
	 */
	private function get_onboarding_step() {
		return ( Doozy_Order_Protection_API_Client::is_registered() && get_option( 'doozy_order_protection_activation_synced', false ) ) ? 2 : 1;
	}

	/**
	 * Store details read from WordPress / WooCommerce. Country and state are never taken from the form.
	 *
	 * @return array
	 */
	private function get_onboarding_store_defaults() {
		$country_raw = get_option( 'woocommerce_default_country', '' );
		$country     = $country_raw;
		$state       = get_option( 'woocommerce_store_state', '' );

		if ( false !== strpos( $country_raw, ':' ) ) {
			list( $country, $parsed_state ) = explode( ':', $country_raw, 2 );
			if ( '' === $state ) {
				$state = $parsed_state;
			}
		}
		$country = $country ? $country : 'US';

		$country_name = $country;
		if ( function_exists( 'WC' ) && WC()->countries && isset( WC()->countries->countries[ $country ] ) ) {
			$country_name = WC()->countries->countries[ $country ];
		}

		return array(
			'name'         => get_bloginfo( 'name' ),
			'url'          => home_url(),
			'street'       => get_option( 'woocommerce_store_address', '' ),
			'city'         => get_option( 'woocommerce_store_city', '' ),
			'postcode'     => get_option( 'woocommerce_store_postcode', '' ),
			'state'        => $state,
			'country'      => $country,
			'country_name' => $country_name,
		);
	}

	private function render_onboarding_page( $error = '' ) {
		$step     = $this->get_onboarding_step();
		$store    = $this->get_onboarding_store_defaults();
		$user     = wp_get_current_user();
		$logo_url = DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'assets/images/logo.svg';

		// Keep what the person typed if the last attempt failed.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- values only re-display the failed submission; the nonce is checked before saving.
		$posted = function ( $key, $fallback ) {
			return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $fallback;
		};
		// phpcs:enable
		$street   = $posted( 'billing_address', $store['street'] );
		$city     = $posted( 'billing_city', $store['city'] );
		$postcode = $posted( 'billing_postcode', $store['postcode'] );
		$first    = $posted( 'first_name', $user->first_name );
		$last     = $posted( 'last_name', $user->last_name );
		$email    = $posted( 'user_email', get_option( 'admin_email' ) );
		$phone    = $posted( 'user_phone', '' );
		?>
		<div class="wrap">
			<div class="doozy-onboarding-wrapper">
				<div class="doozy-onboarding-card">
					<div class="doozy-onboarding-header">
						<img src="<?php echo esc_url( $logo_url ); ?>" alt="Doozy Order Protection" class="doozy-logo-img">
					</div>

					<div class="doozy-progress">
						<div class="doozy-progress-step <?php echo 1 === $step ? 'active' : 'completed'; ?>">
							<div class="doozy-step-number">1</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Your store', 'doozy-order-protection' ); ?></div>
						</div>
						<div class="doozy-progress-line"></div>
						<div class="doozy-progress-step <?php echo 2 === $step ? 'active' : ''; ?>">
							<div class="doozy-step-number">2</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Your login', 'doozy-order-protection' ); ?></div>
						</div>
					</div>

					<?php if ( $error ) : ?>
						<div class="doozy-error-message"><?php echo esc_html( $error ); ?></div>
					<?php endif; ?>

					<form method="post" action="" id="doozy-onboarding-form" data-step="<?php echo esc_attr( $step ); ?>">
						<?php wp_nonce_field( 'doozy_onboarding', 'doozy_onboarding_nonce' ); ?>

						<?php if ( 1 === $step ) : ?>
						<div class="doozy-step">
							<div class="doozy-step-content">
								<h1><?php esc_html_e( 'Connect your store to Doozy', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( 'We filled in your store and address from WooCommerce. Check them, then connect.', 'doozy-order-protection' ); ?></p>

								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="store_name"><?php esc_html_e( 'Store name', 'doozy-order-protection' ); ?></label>
										<input type="text" id="store_name" value="<?php echo esc_attr( $store['name'] ); ?>" disabled class="doozy-input-disabled">
									</div>
									<div class="doozy-form-group">
										<label for="store_url"><?php esc_html_e( 'Store URL', 'doozy-order-protection' ); ?></label>
										<input type="text" id="store_url" value="<?php echo esc_attr( $store['url'] ); ?>" disabled class="doozy-input-disabled">
									</div>
								</div>

								<div class="doozy-form-group">
									<label for="billing_address"><?php esc_html_e( 'Street address', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="text" id="billing_address" name="billing_address" value="<?php echo esc_attr( $street ); ?>" required>
								</div>

								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="billing_city"><?php esc_html_e( 'City', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="billing_city" name="billing_city" value="<?php echo esc_attr( $city ); ?>" required>
									</div>
									<div class="doozy-form-group">
										<label for="billing_postcode"><?php esc_html_e( 'Postal code', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="billing_postcode" name="billing_postcode" value="<?php echo esc_attr( $postcode ); ?>" required>
									</div>
								</div>

								<div class="doozy-form-group">
									<label for="store_country"><?php esc_html_e( 'Country', 'doozy-order-protection' ); ?></label>
									<input type="text" id="store_country" value="<?php echo esc_attr( $store['country_name'] ); ?>" disabled class="doozy-input-disabled">
									<p class="doozy-field-hint"><?php esc_html_e( 'Set in WooCommerce. Change it there if it is wrong.', 'doozy-order-protection' ); ?></p>
								</div>

								<div class="doozy-info-box">
									<p><strong><?php esc_html_e( 'What Doozy receives', 'doozy-order-protection' ); ?></strong></p>
									<p><?php esc_html_e( 'Your store details: name, URL and address. Your orders: items, totals, customer contact, shipping address and tracking numbers, so Doozy can verify claims. Access: a WooCommerce API key and a webhook, created on your site, so orders can be sent.', 'doozy-order-protection' ); ?></p>
								</div>

								<label class="doozy-consent-check">
									<input type="checkbox" name="doozy_consent" value="1" required>
									<span>
										<?php
										printf(
											/* translators: 1: link to Terms, 2: link to Privacy Policy */
											esc_html__( 'I agree to share this with Doozy and accept the %1$s and %2$s.', 'doozy-order-protection' ),
											'<a href="https://doozyorderprotection.com/terms" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'doozy-order-protection' ) . '</a>',
											'<a href="https://doozyorderprotection.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'Privacy Policy', 'doozy-order-protection' ) . '</a>'
										);
										?>
									</span>
								</label>
							</div>

							<p class="doozy-connecting" id="doozy-connecting" role="status" aria-live="polite" hidden></p>
							<div class="doozy-step-actions">
								<div></div>
								<button type="submit" class="doozy-btn doozy-btn-primary" id="doozy-submit-btn"><?php esc_html_e( 'Connect store', 'doozy-order-protection' ); ?> →</button>
							</div>
						</div>

						<?php else : ?>
						<div class="doozy-step">
							<div class="doozy-step-content">
								<p class="doozy-connected-pill">✓ <?php echo esc_html( sprintf( /* translators: %s: store URL */ __( 'Store connected: %s', 'doozy-order-protection' ), $store['url'] ) ); ?></p>
								<h1><?php esc_html_e( 'Create your dashboard login', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( 'Use it to sign in to the Merchant Dashboard, where you review claims and payouts.', 'doozy-order-protection' ); ?></p>

								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="first_name"><?php esc_html_e( 'First name', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="first_name" name="first_name" value="<?php echo esc_attr( $first ); ?>" required>
									</div>
									<div class="doozy-form-group">
										<label for="last_name"><?php esc_html_e( 'Last name', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="last_name" name="last_name" value="<?php echo esc_attr( $last ); ?>" required>
									</div>
								</div>

								<div class="doozy-form-group">
									<label for="user_email"><?php esc_html_e( 'Your email', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="email" id="user_email" name="user_email" value="<?php echo esc_attr( $email ); ?>" required>
									<p class="doozy-field-hint"><?php esc_html_e( 'One email for everything: dashboard sign-in, invoices, and claim and store notifications.', 'doozy-order-protection' ); ?></p>
								</div>

								<div class="doozy-form-group">
									<label for="user_phone"><?php esc_html_e( 'Phone', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="tel" id="user_phone" name="user_phone" value="<?php echo esc_attr( $phone ); ?>" placeholder="+1 555 123 4567" required>
									<p class="doozy-field-hint"><?php esc_html_e( 'Used for your profile and invoice contact, so support can reach you about claims.', 'doozy-order-protection' ); ?></p>
								</div>

								<div class="doozy-form-group">
									<label for="password"><?php esc_html_e( 'Password', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<div class="doozy-password-wrap">
										<input type="password" id="password" name="password" autocomplete="new-password" required>
										<button type="button" class="doozy-password-toggle" aria-controls="password"><?php esc_html_e( 'Show', 'doozy-order-protection' ); ?></button>
									</div>
									<div class="doozy-password-requirements">
										<ul>
											<li id="req-length" class="invalid"><?php esc_html_e( 'At least 8 characters', 'doozy-order-protection' ); ?></li>
											<li id="req-upper" class="invalid"><?php esc_html_e( 'One uppercase letter', 'doozy-order-protection' ); ?></li>
											<li id="req-number" class="invalid"><?php esc_html_e( 'One number', 'doozy-order-protection' ); ?></li>
											<li id="req-special" class="invalid"><?php esc_html_e( 'One symbol (for example ! or -)', 'doozy-order-protection' ); ?></li>
										</ul>
									</div>
								</div>

								<p class="doozy-field-hint"><?php esc_html_e( 'Your invoice address is the one you confirmed in step 1. If you already have a dashboard login, this password replaces it.', 'doozy-order-protection' ); ?></p>
							</div>

							<p class="doozy-connecting" id="doozy-connecting" role="status" aria-live="polite" hidden></p>
							<div class="doozy-step-actions">
								<div></div>
								<button type="submit" class="doozy-btn doozy-btn-primary" id="doozy-submit-btn"><?php esc_html_e( 'Finish setup', 'doozy-order-protection' ); ?> ✓</button>
							</div>
						</div>
						<?php endif; ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Page 1: register the store, sync credentials and remember the confirmed address.
	 *
	 * @return bool|string True on success, error message on failure.
	 */
	private function save_onboarding_store() {
		if ( empty( $_POST['doozy_consent'] ) ) {
			return __( 'Please accept the Terms and Privacy Policy to connect your store.', 'doozy-order-protection' );
		}

		$store   = $this->get_onboarding_store_defaults();
		$address = array(
			'street'     => isset( $_POST['billing_address'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_address'] ) ) : '',
			'city'       => isset( $_POST['billing_city'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) ) : '',
			'state'      => $store['state'],
			'country'    => $store['country'],
			'postalCode' => isset( $_POST['billing_postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) ) : '',
		);
		if ( '' === $address['street'] || '' === $address['city'] || '' === $address['postalCode'] ) {
			return __( 'Please fill in street address, city and postal code.', 'doozy-order-protection' );
		}

		// A cold service can take a while to start; wait for it before the calls that change data.
		Doozy_Order_Protection_API_Client::wait_until_ready();

		if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
			$reg_result = Doozy_Order_Protection_API_Client::register_store();
			if ( is_wp_error( $reg_result ) ) {
				doozy_log( 'Onboarding: registration failed' );
				return __( 'Doozy is starting up and did not answer in time. Please try again in a minute.', 'doozy-order-protection' );
			}
			if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
				doozy_log( 'Onboarding: registration returned success but API key not stored' );
				return __( 'Store registration did not complete. Please try again.', 'doozy-order-protection' );
			}
		}

		if ( ! get_option( 'doozy_order_protection_activation_synced', false ) ) {
			if ( ! doozy_order_protection_complete_activation() ) {
				doozy_log( 'Onboarding: activation sync failed' );
				return __( 'Could not sync credentials with the Doozy service. Please try again.', 'doozy-order-protection' );
			}
		}

		// Held until page 2 so nothing about the address is sent before the login step is finished.
		update_option( 'doozy_order_protection_onboarding_address', $address, false );
		return true;
	}

	/**
	 * Page 2: send billing, profile and password in the same onboarding call as before.
	 *
	 * @return bool|string True on success, error message on failure.
	 */
	private function save_onboarding() {
		// Passwords must be wp_unslash()-ed but NOT sanitized, to preserve the value.
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( strlen( $password ) < 8 ) {
			return __( 'Password must be at least 8 characters.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[A-Z]/', $password ) ) {
			return __( 'Password must contain at least one uppercase letter.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[0-9]/', $password ) ) {
			return __( 'Password must contain at least one number.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[^A-Za-z0-9]/', $password ) ) {
			return __( 'Password must contain at least one special character.', 'doozy-order-protection' );
		}

		$first = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$phone = isset( $_POST['user_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['user_phone'] ) ) : '';
		if ( '' === $first || '' === $last || ! is_email( $email ) || '' === $phone ) {
			return __( 'Please fill in your name, a valid email and your phone number.', 'doozy-order-protection' );
		}

		$address = get_option( 'doozy_order_protection_onboarding_address', array() );
		if ( ! is_array( $address ) || empty( $address['street'] ) ) {
			$store   = $this->get_onboarding_store_defaults();
			$address = array(
				'street'     => $store['street'],
				'city'       => $store['city'],
				'state'      => $store['state'],
				'country'    => $store['country'],
				'postalCode' => $store['postcode'],
			);
		}

		// One email and one phone fill every email and phone field the backend already reads.
		$onboarding_data = array(
			'storeEmail'  => $email,
			'billingInfo' => array(
				'email'   => $email,
				'phone'   => $phone,
				'address' => $address,
			),
			'profile'     => array(
				'firstName' => $first,
				'lastName'  => $last,
				'email'     => $email,
				'phone'     => $phone,
				'password'  => $password,
			),
		);

		Doozy_Order_Protection_API_Client::wait_until_ready();
		$result = Doozy_Order_Protection_API_Client::complete_onboarding( $onboarding_data );
		if ( is_wp_error( $result ) ) {
			return __( 'Doozy is starting up and did not answer in time. Please try again in a minute.', 'doozy-order-protection' );
		}

		delete_option( 'doozy_order_protection_onboarding_address' );
		return true;
	}

	/**
	 * Save settings.
	 */
	private function save_settings() {
		$enabled = isset( $_POST['enabled'] ) ? 'yes' : 'no';

		// Only an active store may switch protection on (checked live, not from cache).
		$blocked    = '';
		$unverified = false;
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			$live        = Doozy_Order_Protection_API_Client::get_settings();
			$live_status = is_wp_error( $live ) ? '' : sanitize_key( $live['data']['store']['status'] ?? '' );
			if ( '' === $live_status || 'pending' === $live_status ) {
				// Could not verify, or setup is not finished: keep the previous choice.
				$unverified = true;
				$enabled    = get_option( 'doozy_order_protection_enabled', 'yes' );
			} elseif ( 'active' !== $live_status ) {
				$blocked = $live_status;
				$enabled = 'no';
			}
		}
		$default_checked = isset( $_POST['default_checked'] ) ? 'yes' : 'no';
		$cart_placement = isset( $_POST['cart_placement'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_placement'] ) ) : 'woocommerce_before_cart_totals';
		$checkout_placement = isset( $_POST['checkout_placement'] ) ? sanitize_text_field( wp_unslash( $_POST['checkout_placement'] ) ) : 'woocommerce_checkout_before_order_review';

		// Validate placement options
		$valid_cart_placements = array_keys( $this->get_cart_placement_options() );
		$valid_checkout_placements = array_keys( $this->get_checkout_placement_options() );
		
		if ( ! in_array( $cart_placement, $valid_cart_placements, true ) ) {
			$cart_placement = 'woocommerce_before_cart_totals';
		}
		if ( ! in_array( $checkout_placement, $valid_checkout_placements, true ) ) {
			$checkout_placement = 'woocommerce_checkout_before_order_review';
		}

		if ( ! $unverified ) {
			update_option( 'doozy_order_protection_enabled', $enabled );
		}
		update_option( 'doozy_order_protection_default_checked', $default_checked );
		update_option( 'doozy_order_protection_cart_placement', $cart_placement );
		update_option( 'doozy_order_protection_checkout_placement', $checkout_placement );

		// Save appearance settings (colors only)
		if ( isset( $_POST['appearance'] ) ) {
			$appearance_input = wp_unslash( $_POST['appearance'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- individual fields sanitized below.
			if ( is_array( $appearance_input ) ) {
				$appearance = array();
				$defaults = $this->get_default_appearance_settings();

				if ( isset( $appearance_input['background_color'] ) ) {
					$appearance['background_color'] = sanitize_hex_color( $appearance_input['background_color'] ) ?: $defaults['background_color'];
				}
				if ( isset( $appearance_input['text_color'] ) ) {
					$appearance['text_color'] = sanitize_hex_color( $appearance_input['text_color'] ) ?: $defaults['text_color'];
				}
				if ( isset( $appearance_input['accent_color'] ) ) {
					$appearance['accent_color'] = sanitize_hex_color( $appearance_input['accent_color'] ) ?: $defaults['accent_color'];
				}
				if ( isset( $appearance_input['checkbox_color'] ) ) {
					$appearance['checkbox_color'] = sanitize_hex_color( $appearance_input['checkbox_color'] ) ?: $defaults['checkbox_color'];
				}

				update_option( 'doozy_order_protection_appearance', $appearance );
			}
		}

		// Sync with API
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			delete_transient( 'doozy_order_protection_api_settings' );
			$push = array( 'defaultChecked' => $default_checked === 'yes' );
			if ( ! $blocked && ! $unverified ) {
				$push['isEnabled'] = 'yes' === $enabled;
			}
			Doozy_Order_Protection_API_Client::update_settings( $push );
		}

		// Get active tab to redirect back to
		$active_tab = isset( $_POST['active_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['active_tab'] ) ) : 'connection';
		$valid_tabs = array( 'connection', 'protection', 'widget' );
		if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
			$active_tab = 'connection';
		}

		$args = array( 'settings-updated' => 'true', 'tab' => $active_tab );
		if ( $blocked && 'yes' === get_option( 'doozy_order_protection_enabled', 'yes' ) ) {
			$args['status-blocked'] = $blocked;
		}
		if ( $blocked ) {
			update_option( 'doozy_order_protection_enabled', 'no' );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=doozy-protection-settings' ) ) );
		exit;
	}

	/**
	 * Merchant-facing explanation of a store status that blocks protection.
	 *
	 * @param string $status Store status.
	 * @return string
	 */
	private function status_message( $status ) {
		switch ( $status ) {
			case 'suspended':
				return __( 'Your store is suspended, so protection stays off. Your other settings still work.', 'doozy-order-protection' );
			case 'deactivated':
				return __( 'Your store is deactivated, so protection stays off. Your other settings still work.', 'doozy-order-protection' );
			default:
				return __( 'Your store is not active yet, so protection stays off. Your other settings still work.', 'doozy-order-protection' );
		}
	}

	/**
	 * Save profile.
	 */
	private function save_profile() {
		// Passwords must be wp_unslash()-ed (WordPress adds magic quotes) but NOT sanitized to preserve value.
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password_confirm = isset( $_POST['password_confirm'] ) ? wp_unslash( $_POST['password_confirm'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Validate password match
		if ( ! empty( $password ) && $password !== $password_confirm ) {
			add_settings_error( 'doozy_profile', 'password_mismatch', __( 'Passwords do not match.', 'doozy-order-protection' ) );
			return;
		}

		$profile_data = array(
			'firstName' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
			'lastName'  => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
			'phone'     => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'address'   => isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '',
			'city'      => isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '',
			'state'     => isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '',
			'country'   => isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '',
			'postcode'  => isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '',
		);

		if ( ! empty( $password ) ) {
			$profile_data['password'] = $password;
		}

		// Send to API
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			$result = Doozy_Order_Protection_API_Client::update_profile( $profile_data );
			if ( is_wp_error( $result ) ) {
				add_settings_error( 'doozy_profile', 'api_error', __( 'Could not update profile. The Doozy service may be temporarily unavailable — please try again.', 'doozy-order-protection' ) );
				return;
			}
		}

		wp_safe_redirect( add_query_arg( 'profile-updated', 'true', admin_url( 'admin.php?page=doozy-protection-profile' ) ) );
		exit;
	}

}
