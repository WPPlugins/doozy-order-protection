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
		}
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
		$masked_key = substr( $new_key, 0, 7 ) . '...' . substr( $new_key, -4 );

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
		$masked_secret = substr( $new_secret, 0, 9 ) . '...' . substr( $new_secret, -4 );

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

		return $truncated ? 'ck_...' . $truncated : '';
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
			$result = $this->save_onboarding();
			if ( $result === true ) {
				// Mark onboarding as completed
				update_option( 'doozy_order_protection_onboarding_completed', true );
				wp_safe_redirect( admin_url( 'admin.php?page=doozy-protection-settings&onboarding=complete' ) );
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
		$stores_url = doozy_get_service_url( 'storesApiUrl' );
		$users_url = doozy_get_service_url( 'usersApiUrl' );
		$request_args = array( 'timeout' => 15 );

		// Check stores service
		$stores_response = wp_remote_get( trailingslashit( $stores_url ) . 'health', $request_args );
		$stores_ok = false;

		if ( ! is_wp_error( $stores_response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $stores_response ), true );
			$stores_ok = isset( $body['status'] ) && $body['status'] === 'ok';
		}

		// Check users service
		$users_response = wp_remote_get( trailingslashit( $users_url ) . 'health', $request_args );
		$users_ok = false;

		if ( ! is_wp_error( $users_response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $users_response ), true );
			$users_ok = isset( $body['status'] ) && $body['status'] === 'ok';
		}

		if ( $stores_ok && $users_ok ) {
			return array( 'status' => 'connected', 'message' => __( 'Connected', 'doozy-order-protection' ) );
		} elseif ( $stores_ok ) {
			return array( 'status' => 'partial', 'message' => __( 'Partially connected — some services unavailable', 'doozy-order-protection' ) );
		} elseif ( $users_ok ) {
			return array( 'status' => 'partial', 'message' => __( 'Partially connected — some services unavailable', 'doozy-order-protection' ) );
		}

		return array( 'status' => 'error', 'message' => __( 'Services not responding', 'doozy-order-protection' ) );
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
		
		if ( Doozy_Order_Protection_API_Client::is_registered() ) {
			// Refresh service URLs from the Doozy backend (best-effort).
			Doozy_Order_Protection_API_Client::refresh_config();

			// Sync locale if not done yet (one-time sync for existing stores)
			$locale_synced = get_option( 'doozy_order_protection_locale_synced', false );
			if ( ! $locale_synced ) {
				Doozy_Order_Protection_API_Client::sync_locale();
				update_option( 'doozy_order_protection_locale_synced', true );
			}
			
			$api_settings = Doozy_Order_Protection_API_Client::get_settings();
			if ( ! is_wp_error( $api_settings ) && isset( $api_settings['data']['store']['settings'] ) ) {
				$s = $api_settings['data']['store']['settings'];
				$protection_settings['percentage'] = $s['protectionPercentage'];
				$protection_settings['minimum']    = $s['minimumFee'];
				$protection_settings['maximum']    = $s['maximumFee'];
			}
		}

		$is_registered = ! empty( $api_key );
		$masked_key = $is_registered ? substr( $api_key, 0, 7 ) . '...' . substr( $api_key, -4 ) : '';
		$masked_secret = ! empty( $webhook_secret ) ? substr( $webhook_secret, 0, 9 ) . '...' . substr( $webhook_secret, -4 ) : '';
		
		$cart_placements = $this->get_cart_placement_options();
		$checkout_placements = $this->get_checkout_placement_options();
		$merchant_dashboard_url = 'https://merchants.doozyorderprotection.com';
		$logo_url = DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'assets/images/logo-light.svg';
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
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: onboarding page URL */
							__( 'Your store is not registered yet. Please <a href="%s">complete the setup wizard</a> to get started.', 'doozy-order-protection' ),
							esc_url( admin_url( 'admin.php?page=doozy-protection-onboarding' ) )
						)
					);
					?>
				</div>
			<?php elseif ( $is_registered && ! $wc_synced ) : ?>
				<div class="doozy-notice doozy-notice-warning">
					<span class="dashicons dashicons-info"></span>
					<?php esc_html_e( 'Welcome back! Your store needs to reconnect with the Doozy service. Open the Connection tab below and click "Reconnect Store" to create new credentials and resume order protection.', 'doozy-order-protection' ); ?>
				</div>
			<?php endif; ?>

			<!-- Tabs Navigation -->
			<div class="doozy-tabs">
				<a href="#" class="doozy-tab active" data-tab="connection"><?php esc_html_e( 'Connection', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="protection"><?php esc_html_e( 'Protection', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="placement"><?php esc_html_e( 'Placement', 'doozy-order-protection' ); ?></a>
				<a href="#" class="doozy-tab" data-tab="appearance"><?php esc_html_e( 'Appearance', 'doozy-order-protection' ); ?></a>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'doozy_settings', 'doozy_settings_nonce' ); ?>
				<input type="hidden" name="active_tab" id="active_tab" value="connection">
				
				<!-- Connection Tab -->
				<div class="doozy-tab-content active" data-tab="connection">
					<div class="doozy-card">
						<div class="doozy-card-body">
							<div class="doozy-form-row">
								<div class="doozy-form-label"><?php esc_html_e( 'Status', 'doozy-order-protection' ); ?></div>
								<div class="doozy-form-field">
									<?php if ( $api_status['status'] === 'connected' ) : ?>
										<span class="doozy-status-badge doozy-status-connected">
											<span class="dashicons dashicons-yes-alt"></span>
											<?php echo esc_html( $api_status['message'] ); ?>
										</span>
									<?php else : ?>
										<span class="doozy-status-badge doozy-status-error">
											<span class="dashicons dashicons-warning"></span>
											<?php echo esc_html( $api_status['message'] ); ?>
										</span>
									<?php endif; ?>
								</div>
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
									<?php esc_html_e( 'WooCommerce credentials are not configured. This will create new API credentials and sync them with the Doozy service.', 'doozy-order-protection' ); ?>
								</div>
								<div class="doozy-credentials-row" style="margin-top:8px;">
								<button type="button" id="doozy-repair-connection" class="doozy-btn-secondary" <?php echo esc_attr( ! $is_registered ? 'disabled' : '' ); ?>>
									<span class="dashicons dashicons-update" style="margin-right:4px;vertical-align:middle;"></span>
										<?php esc_html_e( 'Reconnect Store', 'doozy-order-protection' ); ?>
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
											<input type="checkbox" name="enabled" value="yes" <?php checked( $enabled, 'yes' ); ?>>
											<span class="doozy-toggle-slider"></span>
										</label>
										<span class="doozy-toggle-label"><?php esc_html_e( 'Show protection option on cart and checkout', 'doozy-order-protection' ); ?></span>
									</div>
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
				<div class="doozy-tab-content" data-tab="placement">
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
				</div>

				<!-- Appearance Tab -->
				<div class="doozy-tab-content" data-tab="appearance">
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
	 * Get countries list matching merchant dashboard (sorted alphabetically).
	 */
	private function get_countries() {
		$countries = array(
			'SE' => 'Sweden',
			'US' => 'United States',
			'GB' => 'United Kingdom',
			'DE' => 'Germany',
			'FR' => 'France',
			'NL' => 'Netherlands',
			'BE' => 'Belgium',
			'AT' => 'Austria',
			'CH' => 'Switzerland',
			'NO' => 'Norway',
			'DK' => 'Denmark',
			'FI' => 'Finland',
			'ES' => 'Spain',
			'IT' => 'Italy',
			'PT' => 'Portugal',
			'IE' => 'Ireland',
			'PL' => 'Poland',
			'CZ' => 'Czech Republic',
			'AU' => 'Australia',
			'NZ' => 'New Zealand',
			'CA' => 'Canada',
			'JP' => 'Japan',
			'CN' => 'China',
			'IN' => 'India',
			'SG' => 'Singapore',
			'HK' => 'Hong Kong',
			'AE' => 'United Arab Emirates',
		);
		asort( $countries );
		return $countries;
	}

	/**
	 * Get US states list matching merchant dashboard.
	 */
	private function get_us_states() {
		return array(
			'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas',
			'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware',
			'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho',
			'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
			'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
			'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi',
			'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
			'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
			'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
			'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
			'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah',
			'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia',
			'WI' => 'Wisconsin', 'WY' => 'Wyoming', 'DC' => 'District of Columbia',
		);
	}

	/**
	 * Render the onboarding wizard page.
	 */
	private function render_onboarding_page( $error = '' ) {
		// Get current WordPress user
		$current_user = wp_get_current_user();
		
		// Pre-populate from WooCommerce/WordPress
		$admin_email = get_option( 'admin_email' );
		$store_name = get_bloginfo( 'name' );
		$first_name = $current_user->first_name ?: '';
		$last_name = $current_user->last_name ?: '';
		
		// Parse WooCommerce country (may be "US:CA" format)
		$wc_country_raw = get_option( 'woocommerce_default_country', '' );
		$wc_country = $wc_country_raw;
		$wc_state = get_option( 'woocommerce_store_state', '' );
		
		if ( strpos( $wc_country_raw, ':' ) !== false ) {
			list( $wc_country, $parsed_state ) = explode( ':', $wc_country_raw );
			if ( empty( $wc_state ) ) {
				$wc_state = $parsed_state;
			}
		}
		
		$defaults = array(
			// Store info (read-only)
			'storeEmail'    => $admin_email,
			'storeName'     => $store_name,
			// Billing info (editable, pre-filled from WooCommerce)
			'billingEmail'  => $admin_email,
			'billingPhone'  => '',
			'billingAddress'=> get_option( 'woocommerce_store_address', '' ),
			'billingCity'   => get_option( 'woocommerce_store_city', '' ),
			'billingState'  => $wc_state,
			'billingCountry'=> $wc_country ?: 'US',
			'billingPostcode' => get_option( 'woocommerce_store_postcode', '' ),
			// User profile info
			'firstName'     => $first_name,
			'lastName'      => $last_name,
			'userEmail'     => $admin_email,
			'userPhone'     => '',
		);
		
		$countries = $this->get_countries();
		$us_states = $this->get_us_states();
		if ( empty( $error ) && isset( $_GET['error'] ) ) {
			$error = sanitize_text_field( wp_unslash( $_GET['error'] ) );
		}
		$logo_url = DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'assets/images/logo-light.svg';
		?>
		<div class="wrap">
			<div class="doozy-onboarding-wrapper">
				<div class="doozy-onboarding-card">
					<!-- Header with logo -->
					<div class="doozy-onboarding-header">
						<img src="<?php echo esc_url( $logo_url ); ?>" alt="Doozy Order Protection" class="doozy-logo-img">
					</div>

					<!-- Progress indicator -->
					<div class="doozy-progress">
						<div class="doozy-progress-step active" data-step="1">
							<div class="doozy-step-number">1</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Welcome', 'doozy-order-protection' ); ?></div>
						</div>
						<div class="doozy-progress-line"></div>
						<div class="doozy-progress-step" data-step="2">
							<div class="doozy-step-number">2</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Billing', 'doozy-order-protection' ); ?></div>
						</div>
						<div class="doozy-progress-line"></div>
						<div class="doozy-progress-step" data-step="3">
							<div class="doozy-step-number">3</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Profile', 'doozy-order-protection' ); ?></div>
						</div>
						<div class="doozy-progress-line"></div>
						<div class="doozy-progress-step" data-step="4">
							<div class="doozy-step-number">4</div>
							<div class="doozy-step-label"><?php esc_html_e( 'Password', 'doozy-order-protection' ); ?></div>
						</div>
					</div>

					<?php if ( $error ) : ?>
						<div class="doozy-error-message">
							<?php echo esc_html( $error ); ?>
						</div>
					<?php endif; ?>

					<form method="post" action="" id="doozy-onboarding-form">
						<?php wp_nonce_field( 'doozy_onboarding', 'doozy_onboarding_nonce' ); ?>
						<!-- Hidden field for store email -->
						<input type="hidden" name="store_email" value="<?php echo esc_attr( $defaults['storeEmail'] ); ?>">

						<!-- Step 1: Welcome -->
						<div class="doozy-step" data-step="1">
							<div class="doozy-step-content">
								<h1><?php esc_html_e( 'Welcome to Doozy!', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( "Let's get your store set up with order protection in just a few steps.", 'doozy-order-protection' ); ?></p>
								
								<div class="doozy-info-box">
									<p><?php esc_html_e( 'We\'ve pre-filled some information from your WordPress settings. You can review and update your details in the next steps.', 'doozy-order-protection' ); ?></p>
								</div>
								
								<div class="doozy-form-group">
									<label><?php esc_html_e( 'Store Name', 'doozy-order-protection' ); ?></label>
									<input type="text" value="<?php echo esc_attr( $defaults['storeName'] ); ?>" disabled class="doozy-input-disabled">
									<p class="doozy-field-hint"><?php esc_html_e( 'From your WordPress settings', 'doozy-order-protection' ); ?></p>
								</div>
								
								<div class="doozy-form-group">
									<label><?php esc_html_e( 'Store Email Address', 'doozy-order-protection' ); ?></label>
									<input type="email" value="<?php echo esc_attr( $defaults['storeEmail'] ); ?>" disabled class="doozy-input-disabled">
									<p class="doozy-field-hint"><?php esc_html_e( 'From your WordPress admin email', 'doozy-order-protection' ); ?></p>
								</div>

								<div class="doozy-consent-notice">
									<p class="doozy-consent-title"><?php esc_html_e( 'Service &amp; Data Disclosure', 'doozy-order-protection' ); ?></p>
									<p><?php esc_html_e( 'This plugin connects to the Doozy Order Protection service. By completing the setup wizard, you consent to the following data being transmitted:', 'doozy-order-protection' ); ?></p>
									<ul>
										<li><?php esc_html_e( 'Store URL, name, and admin email for store registration.', 'doozy-order-protection' ); ?></li>
										<li><?php esc_html_e( 'Billing and profile information you provide during setup.', 'doozy-order-protection' ); ?></li>
										<li><?php esc_html_e( 'WooCommerce API credentials for order synchronisation.', 'doozy-order-protection' ); ?></li>
										<li><?php esc_html_e( 'Order data when customers opt in to protection at checkout.', 'doozy-order-protection' ); ?></li>
									</ul>
									<p>
										<?php
										echo wp_kses_post(
											sprintf(
												/* translators: 1: Terms of Service URL, 2: Privacy Policy URL */
												__( 'By clicking "Get Started", you agree to the <a href="%1$s" target="_blank" rel="noopener noreferrer">Terms of Service</a> and <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.', 'doozy-order-protection' ),
												'https://doozyorderprotection.com/terms',
												'https://doozyorderprotection.com/privacy'
											)
										);
										?>
									</p>
								</div>
							</div>
							
							<div class="doozy-step-actions">
								<div></div>
								<button type="button" class="doozy-btn doozy-btn-primary doozy-next-step"><?php esc_html_e( 'Get Started', 'doozy-order-protection' ); ?> →</button>
							</div>
						</div>

						<!-- Step 2: Billing Information -->
						<div class="doozy-step" data-step="2" style="display: none;">
							<div class="doozy-step-content">
								<h1><?php esc_html_e( 'Billing Information', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( 'This information will be used for invoicing.', 'doozy-order-protection' ); ?></p>
								
								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="billing_email"><?php esc_html_e( 'Billing Email', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="email" id="billing_email" name="billing_email" value="<?php echo esc_attr( $defaults['billingEmail'] ); ?>" required>
									</div>
									<div class="doozy-form-group">
										<label for="billing_phone"><?php esc_html_e( 'Phone Number', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="tel" id="billing_phone" name="billing_phone" value="<?php echo esc_attr( $defaults['billingPhone'] ); ?>" placeholder="+1 (555) 123-4567" required>
									</div>
								</div>
								
								<div class="doozy-form-group">
									<label for="billing_address"><?php esc_html_e( 'Street Address', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="text" id="billing_address" name="billing_address" value="<?php echo esc_attr( $defaults['billingAddress'] ); ?>" required>
								</div>
								
								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="billing_city"><?php esc_html_e( 'City', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="billing_city" name="billing_city" value="<?php echo esc_attr( $defaults['billingCity'] ); ?>" required>
									</div>
									<div class="doozy-form-group" id="billing-state-group">
										<label for="billing_state"><?php esc_html_e( 'State / Province', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<!-- US States dropdown (shown when country is US) -->
										<select id="billing_state_select" name="billing_state_select" style="display: none;">
											<option value=""><?php esc_html_e( 'Select a state', 'doozy-order-protection' ); ?></option>
											<?php foreach ( $us_states as $code => $name ) : ?>
												<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $defaults['billingState'], $code ); ?>><?php echo esc_html( $name ); ?></option>
											<?php endforeach; ?>
										</select>
										<!-- Text input for other countries -->
										<input type="text" id="billing_state_text" name="billing_state_text" value="<?php echo esc_attr( $defaults['billingState'] ); ?>">
										<input type="hidden" id="billing_state" name="billing_state" value="<?php echo esc_attr( $defaults['billingState'] ); ?>">
									</div>
								</div>
								
								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="billing_postcode"><?php esc_html_e( 'Postal Code', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="billing_postcode" name="billing_postcode" value="<?php echo esc_attr( $defaults['billingPostcode'] ); ?>" required>
									</div>
									<div class="doozy-form-group">
										<label for="billing_country"><?php esc_html_e( 'Country', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<select id="billing_country" name="billing_country" required>
											<?php foreach ( $countries as $code => $name ) : ?>
												<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $defaults['billingCountry'], $code ); ?>><?php echo esc_html( $name ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>
							</div>
							
							<div class="doozy-step-actions">
								<button type="button" class="doozy-btn doozy-btn-secondary doozy-prev-step">← <?php esc_html_e( 'Back', 'doozy-order-protection' ); ?></button>
								<button type="button" class="doozy-btn doozy-btn-primary doozy-next-step"><?php esc_html_e( 'Continue', 'doozy-order-protection' ); ?> →</button>
							</div>
						</div>

						<!-- Step 3: Your Profile -->
						<div class="doozy-step" data-step="3" style="display: none;">
							<div class="doozy-step-content">
								<h1><?php esc_html_e( 'Your Profile', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( 'Create your account to access the Doozy Merchant Dashboard.', 'doozy-order-protection' ); ?></p>
								
								<div class="doozy-form-row">
									<div class="doozy-form-group">
										<label for="first_name"><?php esc_html_e( 'First Name', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="first_name" name="first_name" value="<?php echo esc_attr( $defaults['firstName'] ); ?>" required>
									</div>
									<div class="doozy-form-group">
										<label for="last_name"><?php esc_html_e( 'Last Name', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
										<input type="text" id="last_name" name="last_name" value="<?php echo esc_attr( $defaults['lastName'] ); ?>" required>
									</div>
								</div>
								
								<div class="doozy-form-group">
									<label for="user_email"><?php esc_html_e( 'Email Address', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="email" id="user_email" name="user_email" value="<?php echo esc_attr( $defaults['userEmail'] ); ?>" required>
									<p class="doozy-field-hint"><?php esc_html_e( 'This will be your login email for the Merchant Dashboard', 'doozy-order-protection' ); ?></p>
								</div>
								
								<div class="doozy-form-group">
									<label for="user_phone"><?php esc_html_e( 'Phone Number', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="tel" id="user_phone" name="user_phone" value="<?php echo esc_attr( $defaults['userPhone'] ); ?>" placeholder="+1 (555) 123-4567" required>
								</div>
							</div>
							
							<div class="doozy-step-actions">
								<button type="button" class="doozy-btn doozy-btn-secondary doozy-prev-step">← <?php esc_html_e( 'Back', 'doozy-order-protection' ); ?></button>
								<button type="button" class="doozy-btn doozy-btn-primary doozy-next-step"><?php esc_html_e( 'Continue', 'doozy-order-protection' ); ?> →</button>
							</div>
						</div>

						<!-- Step 4: Password -->
						<div class="doozy-step" data-step="4" style="display: none;">
							<div class="doozy-step-content">
								<h1><?php esc_html_e( 'Create Your Password', 'doozy-order-protection' ); ?></h1>
								<p class="doozy-step-subtitle"><?php esc_html_e( 'This password will be used to access the Doozy Merchant Portal.', 'doozy-order-protection' ); ?></p>
								
								<div class="doozy-form-group">
									<label for="password"><?php esc_html_e( 'Password', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="password" id="password" name="password" required>
									<div class="doozy-password-requirements">
										<p class="doozy-req-title"><?php esc_html_e( 'Password must contain:', 'doozy-order-protection' ); ?></p>
										<ul>
											<li id="req-length" class="invalid"><?php esc_html_e( 'At least 8 characters', 'doozy-order-protection' ); ?></li>
											<li id="req-upper" class="invalid"><?php esc_html_e( 'One uppercase letter', 'doozy-order-protection' ); ?></li>
											<li id="req-number" class="invalid"><?php esc_html_e( 'One number', 'doozy-order-protection' ); ?></li>
											<li id="req-special" class="invalid"><?php esc_html_e( 'One special character (!@#$%^&*)', 'doozy-order-protection' ); ?></li>
										</ul>
									</div>
								</div>
								
								<div class="doozy-form-group">
									<label for="password_confirm"><?php esc_html_e( 'Confirm Password', 'doozy-order-protection' ); ?> <span class="required">*</span></label>
									<input type="password" id="password_confirm" name="password_confirm" required>
									<p id="password-match-error" class="doozy-field-error" style="display: none;"><?php esc_html_e( 'Passwords do not match', 'doozy-order-protection' ); ?></p>
								</div>
							</div>
							
							<div class="doozy-step-actions">
								<button type="button" class="doozy-btn doozy-btn-secondary doozy-prev-step">← <?php esc_html_e( 'Back', 'doozy-order-protection' ); ?></button>
								<button type="submit" class="doozy-btn doozy-btn-primary" id="doozy-submit-btn"><?php esc_html_e( 'Complete Setup', 'doozy-order-protection' ); ?> ✓</button>
							</div>
						</div>
					</form>
				</div>
			</div>
		</div>

		<?php
	}

	/**
	 * Save onboarding data.
	 * 
	 * @return bool|string True on success, error message on failure.
	 */
	private function save_onboarding() {
		// Passwords must be wp_unslash()-ed (WordPress adds magic quotes) but NOT sanitized to preserve value.
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password_confirm = isset( $_POST['password_confirm'] ) ? wp_unslash( $_POST['password_confirm'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Validate password match
		if ( $password !== $password_confirm ) {
			return __( 'Passwords do not match.', 'doozy-order-protection' );
		}

		// Validate password requirements
		if ( strlen( $password ) < 8 ) {
			return __( 'Password must be at least 8 characters.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[A-Z]/', $password ) ) {
			return __( 'Password must contain at least one uppercase letter.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[0-9]/', $password ) ) {
			return __( 'Password must contain at least one number.', 'doozy-order-protection' );
		}
		if ( ! preg_match( '/[!@#$%^&*(),.?":{}|<>]/', $password ) ) {
			return __( 'Password must contain at least one special character.', 'doozy-order-protection' );
		}

		// Store email (from WordPress admin email)
		$store_email = isset( $_POST['store_email'] ) ? sanitize_email( wp_unslash( $_POST['store_email'] ) ) : get_option( 'admin_email' );

		// Billing information (for invoicing)
		$billing_info = array(
			'email'     => isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '',
			'phone'     => isset( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '',
			'address'   => array(
				'street'     => isset( $_POST['billing_address'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_address'] ) ) : '',
				'city'       => isset( $_POST['billing_city'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) ) : '',
				'state'      => isset( $_POST['billing_state'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_state'] ) ) : '',
				'country'    => isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '',
				'postalCode' => isset( $_POST['billing_postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) ) : '',
			),
		);

		// User profile (for merchant dashboard login)
		$profile_data = array(
			'firstName' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
			'lastName'  => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
			'email'     => isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '',
			'phone'     => isset( $_POST['user_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['user_phone'] ) ) : '',
			'password'  => $password,
		);

		// Combined data to send to API
		$onboarding_data = array(
			'storeEmail'  => $store_email,
			'billingInfo' => $billing_info,
			'profile'     => $profile_data,
		);

		// Ensure store is registered before sending onboarding data.
		if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
			$reg_result = Doozy_Order_Protection_API_Client::register_store();
			if ( is_wp_error( $reg_result ) ) {
				doozy_log( 'Onboarding: registration failed' );
				return __( 'Could not connect to the Doozy service. Please try again in a moment.', 'doozy-order-protection' );
			}

			if ( ! Doozy_Order_Protection_API_Client::is_registered() ) {
				doozy_log( 'Onboarding: registration returned success but API key not stored' );
				return __( 'Store registration did not complete. Please try again.', 'doozy-order-protection' );
			}
		}

		// Ensure WC credentials are created and synced to the Doozy service.
		if ( ! get_option( 'doozy_order_protection_activation_synced', false ) ) {
			$activated = doozy_order_protection_complete_activation();
			if ( ! $activated ) {
				doozy_log( 'Onboarding: activation sync failed' );
				return __( 'Could not sync credentials with the Doozy service. Please try again.', 'doozy-order-protection' );
			}
		}

		// Send onboarding data to API.
		$result = Doozy_Order_Protection_API_Client::complete_onboarding( $onboarding_data );
		if ( is_wp_error( $result ) ) {
			return __( 'Could not complete onboarding. The Doozy service may be temporarily unavailable — please try again.', 'doozy-order-protection' );
		}

		return true;
	}

	/**
	 * Save settings.
	 */
	private function save_settings() {
		$enabled = isset( $_POST['enabled'] ) ? 'yes' : 'no';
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

		update_option( 'doozy_order_protection_enabled', $enabled );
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
			Doozy_Order_Protection_API_Client::update_settings( array(
				'isEnabled'      => $enabled === 'yes',
				'defaultChecked' => $default_checked === 'yes',
			) );
		}

		// Get active tab to redirect back to
		$active_tab = isset( $_POST['active_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['active_tab'] ) ) : 'connection';
		$valid_tabs = array( 'connection', 'protection', 'placement', 'appearance' );
		if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
			$active_tab = 'connection';
		}

		wp_safe_redirect( add_query_arg( array( 'settings-updated' => 'true', 'tab' => $active_tab ), admin_url( 'admin.php?page=doozy-protection-settings' ) ) );
		exit;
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
