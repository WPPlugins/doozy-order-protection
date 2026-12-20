<?php
/**
 * WooCommerce Integration
 *
 * Handles all WooCommerce-specific functionality including
 * checkbox display, fee calculation, and order processing.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Integration Class
 */
class Doozy_Order_Protection_WooCommerce {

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
	 * Cached protection cost to avoid multiple API calls.
	 *
	 * @var float|null
	 */
	private static $cached_protection_cost = null;

	/**
	 * Cached subtotal for cache invalidation.
	 *
	 * @var float|null
	 */
	private static $cached_subtotal = null;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @param string $plugin_name The name of the plugin.
	 * @param string $version     The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Check if protection is enabled in settings.
	 *
	 * @return bool
	 */
	private function is_protection_enabled() {
		return get_option( 'doozy_order_protection_enabled', 'yes' ) === 'yes';
	}


	/**
	 * Get the protection fee name/label.
	 *
	 * @return string
	 */
	private function get_fee_name() {
		// Fee name is fixed for legal clarity and brand recognition
		return __( 'Doozy Order Protection', 'doozy-order-protection' );
	}

	/**
	 * Check if checkbox should be checked by default.
	 *
	 * @return bool
	 */
	private function is_default_checked() {
		return get_option( 'doozy_order_protection_default_checked', 'no' ) === 'yes';
	}

	/**
	 * Cached protection response from API
	 */
	private static $cached_protection_response = null;

	/**
	 * Calculate protection cost from API based on cart subtotal.
	 *
	 * @param float $subtotal The cart subtotal.
	 * @return array Protection data including cost and availability.
	 */
	private function calculate_protection_cost( $subtotal ) {
		// Check cache - if subtotal hasn't changed, use cached value
		// Use a small tolerance for float comparison
		if ( self::$cached_protection_cost !== null && abs( self::$cached_subtotal - $subtotal ) < 0.01 ) {
			return self::$cached_protection_response ?? array(
				'cost'      => self::$cached_protection_cost,
				'available' => true,
			);
		}
		
		// Clear cache since subtotal changed
		self::$cached_protection_cost = null;
		self::$cached_subtotal = null;
		self::$cached_protection_response = null;

		// Get currency
		$currency = get_woocommerce_currency();

		// Use API client
		$response = Doozy_Order_Protection_API_Client::calculate_protection( $subtotal, $currency );

		// Check for errors — mark protection as unavailable instead of guessing a fee.
		if ( is_wp_error( $response ) ) {
			doozy_log( 'Protection settings fetch failed' );
			self::$cached_protection_cost = 0;
			self::$cached_subtotal = $subtotal;
			self::$cached_protection_response = array(
				'cost'      => 0,
				'available' => false,
				'message'   => __( 'Protection is temporarily unavailable.', 'doozy-order-protection' ),
			);
			return self::$cached_protection_response;
		}

		if ( isset( $response['data'] ) ) {
			$data = $response['data'];
			$cost = floatval( $data['protectionCost'] ?? 0 );
			$available = isset( $data['available'] ) ? (bool) $data['available'] : true;
			$exceeds_maximum = isset( $data['exceedsMaximum'] ) ? (bool) $data['exceedsMaximum'] : false;
			$message = $data['message'] ?? '';
			// enabled:false = switched off or store not active: show no widget and charge no fee.
			$enabled = isset( $data['enabled'] ) ? (bool) $data['enabled'] : true;

			self::$cached_protection_cost = $cost;
			self::$cached_subtotal = $subtotal;
			self::$cached_protection_response = array(
				'cost'            => $cost,
				'available'       => $available,
				'exceedsMaximum'  => $exceeds_maximum,
				'enabled'         => $enabled,
				'message'         => $message,
			);
			return self::$cached_protection_response;
		}

		// Invalid response — mark protection as unavailable.
		doozy_log( 'Invalid response — protection marked unavailable' );
		self::$cached_protection_cost = 0;
		self::$cached_subtotal = $subtotal;
		self::$cached_protection_response = array(
			'cost'      => 0,
			'available' => false,
			'message'   => __( 'Protection is temporarily unavailable.', 'doozy-order-protection' ),
		);
		return self::$cached_protection_response;
	}

	/**
	 * Get the current protection state from session.
	 * Initializes session with default value if not set.
	 *
	 * @return bool
	 */
	private function get_protection_state() {
		// Ensure WC session exists
		if ( ! WC()->session ) {
			return $this->is_default_checked();
		}

		$session_value = WC()->session->get( 'doozy_order_protection_enabled' );
		
		// If session not set, initialize with default
		if ( null === $session_value ) {
			$default = $this->is_default_checked();
			WC()->session->set( 'doozy_order_protection_enabled', $default ? 'yes' : 'no' );
			return $default;
		}
		
		// Return boolean based on session value
		return $session_value === 'yes' || $session_value === true || $session_value === '1' || $session_value === 1;
	}

	/**
	 * Set the protection state in session.
	 *
	 * @param bool $enabled Whether protection is enabled.
	 */
	private function set_protection_state( $enabled ) {
		if ( WC()->session ) {
			WC()->session->set( 'doozy_order_protection_enabled', $enabled ? 'yes' : 'no' );
		}
	}

	/**
	 * Inject widget into checkout block (for block themes).
	 *
	 * @param string $block_content Block content.
	 * @param array  $block Block data.
	 * @return string Modified block content.
	 */
	public function inject_into_checkout_block( $block_content, $block ) {
		// Only inject into WooCommerce checkout order summary block
		if ( ! isset( $block['blockName'] ) ) {
			return $block_content;
		}

		// Target the order summary block
		if ( $block['blockName'] === 'woocommerce/checkout-order-summary-block' ) {
			$widget_html = $this->get_widget_html();
			if ( ! empty( $widget_html ) ) {
				// Inject at the beginning of the block
				$block_content = preg_replace(
					'/(<div[^>]*class="[^"]*wp-block-woocommerce-checkout-order-summary-block[^"]*"[^>]*>)/i',
					'$1' . $widget_html,
					$block_content,
					1
				);
			}
		}

		return $block_content;
	}

	/**
	 * Inject widget into cart block (for block themes).
	 *
	 * @param string $block_content Block content.
	 * @param array  $block Block data.
	 * @return string Modified block content.
	 */
	public function inject_into_cart_block( $block_content, $block ) {
		// Only inject into WooCommerce cart order summary block
		if ( ! isset( $block['blockName'] ) ) {
			return $block_content;
		}

		// Target the cart order summary block
		if ( $block['blockName'] === 'woocommerce/cart-order-summary-block' ) {
			$widget_html = $this->get_widget_html( 'cart' );
			if ( ! empty( $widget_html ) ) {
				// Inject at the beginning of the block
				$block_content = preg_replace(
					'/(<div[^>]*class="[^"]*wp-block-woocommerce-cart-order-summary-block[^"]*"[^>]*>)/i',
					'$1' . $widget_html,
					$block_content,
					1
				);
			}
		}

		return $block_content;
	}

	/**
	 * Get widget HTML for rendering.
	 *
	 * @param string $context The page context ('cart' or 'checkout').
	 * @return string Widget HTML.
	 */
	/**
	 * Get appearance settings with defaults.
	 *
	 * @return array
	 */
	private function get_appearance_settings() {
		$defaults = array(
			'background_color'   => '#f8f9fa',
			'text_color'         => '#1f2937',
			'accent_color'       => '#22c55e',
			'checkbox_color'     => '#6366f1',
		);
		
		$appearance = get_option( 'doozy_order_protection_appearance', array() );
		return wp_parse_args( $appearance, $defaults );
	}

	private function get_widget_html( $context = 'checkout' ) {
		if ( ! $this->is_protection_enabled() ) {
			return '';
		}

		// Prevent duplicate rendering within same request per context
		// But allow re-rendering on AJAX requests
		static $rendered = array();
		$is_ajax = defined( 'DOING_AJAX' ) && DOING_AJAX;
		if ( isset( $rendered[ $context ] ) && $rendered[ $context ] && ! $is_ajax ) {
			return '';
		}
		$rendered[ $context ] = true;

		// Get cart subtotal
		$subtotal = WC()->cart ? WC()->cart->get_subtotal() : 0;
		
		// Calculate protection cost from API
		$protection_data = $this->calculate_protection_cost( $subtotal );
		$fee_amount = $protection_data['cost'] ?? 0;
		$is_available = $protection_data['available'] ?? true;
		$exceeds_maximum = $protection_data['exceedsMaximum'] ?? false;

		if ( false === ( $protection_data['enabled'] ?? true ) ) {
			return '';
		}

		$fee_name   = $this->get_fee_name();
		$is_checked = $this->get_protection_state();
		
		$formatted_price = wc_price( $fee_amount );
		
		// Get appearance settings (colors only - text is fixed for legal clarity)
		$appearance = $this->get_appearance_settings();
		$widget_label = __( 'Doozy Order Protection', 'doozy-order-protection' );
		$widget_description = __( 'Protect your order against loss, theft, or damage during shipping.', 'doozy-order-protection' );
		$unavailable_message = __( 'Protection is not available for this order.', 'doozy-order-protection' );
		$bg_color = $appearance['background_color'];
		$text_color = $appearance['text_color'];
		$accent_color = $appearance['accent_color'];
		$checkbox_color = $appearance['checkbox_color'];
		
		// Muted text color (70% opacity simulation)
		$muted_text_color = $text_color;
		
		ob_start();
		
		// Show disabled widget if protection is unavailable for this order
		if ( ! $is_available || $exceeds_maximum ) {
			// Ensure protection is disabled in session when unavailable
			$this->set_protection_state( false );
			?>
			<div class="doozy-order-protection-wrapper doozy-protection-unavailable" style="margin: 16px 0; padding: 16px; background: <?php echo esc_attr( $bg_color ); ?>; border: 1px solid #e0e0e0; border-radius: 4px; opacity: 0.7;" data-protection-available="false">
				<div style="display: flex; align-items: flex-start; gap: 12px;">
					<input type="checkbox" 
					       id="doozy_order_protection" 
					       name="doozy_order_protection" 
					       value="0"
					       disabled
					       style="margin-top: 3px; width: 18px; height: 18px; cursor: not-allowed; flex-shrink: 0; accent-color: <?php echo esc_attr( $checkbox_color ); ?>;">
					<div style="flex: 1; display: flex; justify-content: space-between; align-items: flex-start;">
						<div>
							<span style="font-weight: 500; display: block; color: <?php echo esc_attr( $text_color ); ?>;">
								<?php echo esc_html( $widget_label ); ?>
							</span>
							<span class="doozy-protection-description" style="font-size: 13px; color: <?php echo esc_attr( $muted_text_color ); ?>; opacity: 0.7; display: block; margin-top: 4px; line-height: 1.4;">
								<?php echo esc_html( $widget_description ); ?>
							</span>
							<span class="doozy-protection-unavailable-message" style="font-size: 13px; color: #dc3545; display: block; margin-top: 4px; line-height: 1.4;">
								<?php echo esc_html( $unavailable_message ); ?>
							</span>
						</div>
						<button type="button" class="doozy-info-btn" data-modal="doozy-info-modal-unavail" style="background: none; border: none; padding: 4px; cursor: pointer; flex-shrink: 0; margin-left: 8px;">
							<svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">
								<circle cx="9" cy="9" r="8" stroke="<?php echo esc_attr( $text_color ); ?>" stroke-width="1.5" fill="none" opacity="0.5"/>
								<path d="M9 8V13" stroke="<?php echo esc_attr( $text_color ); ?>" stroke-width="1.5" stroke-linecap="round" opacity="0.5"/>
								<circle cx="9" cy="5.5" r="1" fill="<?php echo esc_attr( $text_color ); ?>" opacity="0.5"/>
							</svg>
						</button>
					</div>
				</div>
			</div>

				<?php echo $this->get_info_modal_html( 'doozy-info-modal-unavail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_info_modal_html(). ?>

				<?php
			return ob_get_clean();
		}
		?>
		<div class="doozy-order-protection-wrapper" style="margin: 16px 0; padding: 16px; background: <?php echo esc_attr( $bg_color ); ?>; border: 1px solid #e2e4e7; border-radius: 4px;" data-protection-available="true">
			<div style="display: flex; align-items: flex-start; gap: 12px;">
				<input type="checkbox" 
				       id="doozy_order_protection" 
				       name="doozy_order_protection" 
				       value="1"
				       style="margin-top: 3px; width: 18px; height: 18px; cursor: pointer; flex-shrink: 0; accent-color: <?php echo esc_attr( $checkbox_color ); ?>;"
				       <?php checked( $is_checked, true ); ?>>
				<div style="flex: 1; display: flex; justify-content: space-between; align-items: flex-start;">
					<div>
						<span style="font-weight: 500; display: block; color: <?php echo esc_attr( $text_color ); ?>;">
							<?php echo esc_html( $widget_label ); ?>
							<span class="doozy-protection-price" style="color: <?php echo esc_attr( $accent_color ); ?>; font-weight: 600;" data-fee-amount="<?php echo esc_attr( $fee_amount ); ?>">
								<?php echo wp_kses_post( sprintf( '(+%s)', $formatted_price ) ); ?>
							</span>
						</span>
						<span style="font-size: 13px; color: <?php echo esc_attr( $muted_text_color ); ?>; opacity: 0.7; display: block; margin-top: 4px; line-height: 1.4;">
							<?php echo esc_html( $widget_description ); ?>
						</span>
					</div>
					<button type="button" class="doozy-info-btn" data-modal="doozy-info-modal" style="background: none; border: none; padding: 4px; cursor: pointer; flex-shrink: 0; margin-left: 8px;">
						<svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">
							<circle cx="9" cy="9" r="8" stroke="<?php echo esc_attr( $text_color ); ?>" stroke-width="1.5" fill="none" opacity="0.5"/>
							<path d="M9 8V13" stroke="<?php echo esc_attr( $text_color ); ?>" stroke-width="1.5" stroke-linecap="round" opacity="0.5"/>
							<circle cx="9" cy="5.5" r="1" fill="<?php echo esc_attr( $text_color ); ?>" opacity="0.5"/>
						</svg>
					</button>
				</div>
			</div>
		</div>

		<?php echo $this->get_info_modal_html( 'doozy-info-modal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_info_modal_html(). ?>

		<?php
		return ob_get_clean();
	}

	/**
	 * Render the info modal markup used in the widget.
	 *
	 * All values are escaped inline. The caller uses phpcs:ignore because the
	 * return value is safe HTML that cannot be blanket-escaped with wp_kses_post()
	 * due to inline styles.
	 *
	 * @param string $modal_id Unique ID for this modal instance.
	 * @return string Modal HTML.
	 */
	private function get_info_modal_html( $modal_id ) {
		ob_start();
		?>
		<div id="<?php echo esc_attr( $modal_id ); ?>" class="doozy-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999999; align-items: center; justify-content: center;">
			<div style="background: #fff; border-radius: 12px; max-width: 400px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
				<div style="padding: 15px 24px 10px; border-bottom: 1px solid #e5e7eb;">
					<div style="display: flex; align-items: center; justify-content: space-between;">
						<img src="<?php echo esc_url( DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" alt="" style="height: 40px; width: auto;">
						<button type="button" class="doozy-modal-close" data-modal="<?php echo esc_attr( $modal_id ); ?>" style="background: none; border: none; cursor: pointer; padding: 4px; color: #6b7280;">
							<svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor">
								<path d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"/>
							</svg>
						</button>
					</div>
				</div>
				<div style="padding: 24px;">
					<div style="margin-bottom: 20px;">
						<div style="display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px;">
							<div style="width: 32px; height: 32px; background: #ecfdf5; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
									<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
								</svg>
							</div>
							<div>
								<h4 style="margin: 0 0 4px 0; font-size: 14px; font-weight: 600; color: #1f2937;"><?php esc_html_e( 'What\'s Covered', 'doozy-order-protection' ); ?></h4>
								<p style="margin: 0; font-size: 13px; color: #6b7280; line-height: 1.5;"><?php esc_html_e( 'Protection against loss, theft, and damage during shipping.', 'doozy-order-protection' ); ?></p>
							</div>
						</div>
						<div style="display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px;">
							<div style="width: 32px; height: 32px; background: #eff6ff; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="2">
									<circle cx="12" cy="12" r="10"/>
									<polyline points="12,6 12,12 16,14"/>
								</svg>
							</div>
							<div>
								<h4 style="margin: 0 0 4px 0; font-size: 14px; font-weight: 600; color: #1f2937;"><?php esc_html_e( 'Fast Resolution', 'doozy-order-protection' ); ?></h4>
								<p style="margin: 0; font-size: 13px; color: #6b7280; line-height: 1.5;"><?php esc_html_e( 'File a claim easily and get a quick refund or replacement.', 'doozy-order-protection' ); ?></p>
							</div>
						</div>
						<div style="display: flex; align-items: flex-start; gap: 12px;">
							<div style="width: 32px; height: 32px; background: #fef3c7; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2">
									<path d="M9 12l2 2 4-4"/>
									<path d="M21 12c0 4.97-4.03 9-9 9s-9-4.03-9-9 4.03-9 9-9c1.73 0 3.35.49 4.72 1.33"/>
								</svg>
							</div>
							<div>
								<h4 style="margin: 0 0 4px 0; font-size: 14px; font-weight: 600; color: #1f2937;"><?php esc_html_e( 'Peace of Mind', 'doozy-order-protection' ); ?></h4>
								<p style="margin: 0; font-size: 13px; color: #6b7280; line-height: 1.5;"><?php esc_html_e( 'Shop with confidence knowing your order is protected.', 'doozy-order-protection' ); ?></p>
							</div>
						</div>
					</div>
					<p style="margin: 0; padding-top: 16px; font-size: 13px; color: #9ca3af; text-align: center;">
						<?php esc_html_e( 'Learn more at', 'doozy-order-protection' ); ?> <a href="https://doozyorderprotection.com" target="_blank" style="color: #15171c; text-decoration: underline;">doozyorderprotection.com</a>
					</p>
				</div>
				<div style="padding: 16px 24px; background: #f9fafb; border-top: 1px solid #e5e7eb; border-radius: 0 0 12px 12px;">
					<button type="button" class="doozy-modal-close" data-modal="<?php echo esc_attr( $modal_id ); ?>" style="width: 100%; padding: 12px; background: #f2c14e; color: #15171c; border: none; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer;">
						<?php esc_html_e( 'Got it', 'doozy-order-protection' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Display protection checkbox on cart and checkout pages (classic themes).
	 */
	public function display_protection_checkbox() {
		// All dynamic values within get_widget_html() are individually escaped
		// (esc_attr, esc_html, wp_kses_post). The widget HTML is safe but contains
		// inline styles that prevent a blanket wp_kses_post() call.
		echo $this->get_widget_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Add protection fee to cart.
	 *
	 * @param WC_Cart $cart Cart object.
	 */
	public function add_protection_fee( $cart ) {
		// Skip in admin except during AJAX
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		// Check if protection is enabled in plugin settings
		if ( ! $this->is_protection_enabled() ) {
			return;
		}

		// Ensure session exists
		if ( ! WC()->session ) {
			return;
		}

		// Get protection state (this also initializes session if needed)
		$protection_enabled = $this->get_protection_state();
		
		$fee_name = $this->get_fee_name();

		// Add fee if protection is enabled
		if ( $protection_enabled ) {
			// Get cart subtotal
			$subtotal = $cart->get_subtotal();
			
			// Calculate protection cost from API (this will bust cache if subtotal changed)
			$protection_data = $this->calculate_protection_cost( $subtotal );
			$fee_amount = $protection_data['cost'] ?? 0;
			$is_available = $protection_data['available'] ?? true;

			// Switched off at Doozy (or store not active): never charge.
			if ( false === ( $protection_data['enabled'] ?? true ) ) {
				return;
			}
			
			// Don't add fee if protection is unavailable for this order (exceeds maximum)
			if ( ! $is_available || $fee_amount <= 0 ) {
				return;
			}
			
			// Remove existing fee if amount has changed (for quantity updates)
			$fees = $cart->get_fees();
			foreach ( $fees as $key => $fee ) {
				if ( $fee->name === $fee_name ) {
					// Check if amount changed
					if ( abs( $fee->amount - $fee_amount ) < 0.01 ) {
						return; // Same amount, no need to update
					}
					// Amount changed, need to remove and re-add
					// Note: WC doesn't have remove_fee, so we skip adding if exists
					// The fee will be recalculated on next cart update
				}
			}
			
			$cart->add_fee( $fee_name, $fee_amount, true );
		}
	}

	/**
	 * Handle AJAX request to update protection status.
	 */
	public function ajax_update_protection() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'doozy_protection_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'doozy-order-protection' ) ) );
			return;
		}

		// Get protection status from request
		$protection_enabled = isset( $_POST['protection_enabled'] ) && sanitize_text_field( wp_unslash( $_POST['protection_enabled'] ) ) === '1';

		// Update session
		$this->set_protection_state( $protection_enabled );

		// Clear cached cost so it recalculates
		self::$cached_protection_cost = null;
		self::$cached_subtotal = null;

		// Return success
		wp_send_json_success(
			array(
				'message'            => __( 'Protection status updated.', 'doozy-order-protection' ),
				'protection_enabled' => $protection_enabled,
			)
		);
	}

	/**
	 * Handle AJAX request to get protection cost for a given subtotal.
	 */
	public function ajax_get_protection_cost() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'doozy_protection_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'doozy-order-protection' ) ) );
			return;
		}

		// Get subtotal from request
		$subtotal = isset( $_POST['subtotal'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['subtotal'] ) ) : 0;

		// Clear cache to get fresh calculation
		self::$cached_protection_cost = null;
		self::$cached_subtotal = null;
		self::$cached_protection_response = null;

		// Calculate protection cost
		$protection_data = $this->calculate_protection_cost( $subtotal );

		// Return the cost and availability
		wp_send_json_success(
			array(
				'cost'           => $protection_data['cost'] ?? 0,
				'available'      => $protection_data['available'] ?? true,
				'exceedsMaximum' => $protection_data['exceedsMaximum'] ?? false,
				'enabled'        => $protection_data['enabled'] ?? true,
				'message'        => $protection_data['message'] ?? '',
				'subtotal'       => $subtotal,
			)
		);
	}

	/**
	 * Save protection data to order.
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $data  Posted data.
	 */
	public function save_protection_to_order( $order, $data = array() ) {
		// Replacement orders created via claim approval are never eligible for protection.
		if ( 'yes' === $order->get_meta( '_doozy_replacement_order' ) ) {
			$order->update_meta_data( '_doozy_protection_enabled', 'no' );
			return;
		}

		$protection_enabled = $this->get_protection_state();
		
		if ( $protection_enabled ) {
			// Get the actual fee amount from order fees
			$fees = $order->get_fees();
			$fee_amount = 0;
			$fee_found  = false;
			$fee_name = $this->get_fee_name();
			
			foreach ( $fees as $fee ) {
				if ( $fee->get_name() === $fee_name ) {
					$fee_amount = $fee->get_total();
					$fee_found  = true;
					
					// Add meta to identify this as a Doozy protection fee
					// This meta is included in WooCommerce webhooks and allows detection
					// regardless of what the merchant names the fee
					$fee->add_meta_data( '_doozy_fee', 'yes', true );
					$fee->save();
					break;
				}
			}
			
			// Protected only if a protection fee was actually charged on this order.
			if ( $fee_found && (float) $fee_amount > 0 ) {
				$order->update_meta_data( '_doozy_protection_enabled', 'yes' );
				$order->update_meta_data( '_doozy_protection_cost', $fee_amount );
				$order->update_meta_data( '_doozy_protection_fee_name', $fee_name );
			} else {
				$order->update_meta_data( '_doozy_protection_enabled', 'no' );
			}
		} else {
			$order->update_meta_data( '_doozy_protection_enabled', 'no' );
		}

		// Clear session after order is created
		if ( WC()->session ) {
			WC()->session->set( 'doozy_order_protection_enabled', null );
		}
		
		// Clear cache
		self::$cached_protection_cost = null;
		self::$cached_subtotal = null;
	}

	/**
	 * Add an admin order note when protection is applied.
	 * Hooked to woocommerce_checkout_order_processed (after order is saved with meta).
	 *
	 * @param int $order_id Order ID.
	 */
	public function add_protection_order_note( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( 'yes' === $order->get_meta( '_doozy_protection_enabled' ) ) {
			$fee_amount = $order->get_meta( '_doozy_protection_cost' );
			$formatted  = wc_price( $fee_amount, array( 'currency' => $order->get_currency() ) );
			/* translators: %s: formatted protection fee amount */
			$order->add_order_note(
				sprintf(
					__( 'This order is protected by Doozy Order Protection (%s).', 'doozy-order-protection' ),
					wp_strip_all_tags( $formatted )
				)
			);
		}
	}

	/**
	 * Send order data to the Doozy webhook endpoint.
	 * Sends synchronously via wp_remote_post (non-blocking).
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_order_to_dp_orders( $order_id ) {
		// Send immediately (non-blocking HTTP request)
		$this->do_send_order_to_dp_orders( $order_id );
	}

	/**
	 * Actually send order data to the Doozy webhook endpoint.
	 * This runs async via Action Scheduler or WP Cron.
	 * 
	 * Idempotency is handled server-side using wcDateModified comparison.
	 * All order updates (status, payment, refunds, etc.) should be sent.
	 *
	 * @param int $order_id Order ID.
	 */
	public function do_send_order_to_dp_orders( $order_id ) {
		$webhook_secret      = get_option( 'doozy_order_protection_webhook_secret' );
		$webhook_delivery_url = Doozy_Order_Protection_API_Client::get_webhook_delivery_url();

		if ( empty( $webhook_secret ) || empty( $webhook_delivery_url ) ) {
			doozy_log( 'Missing webhook configuration' );
			return;
		}

		// Get order object
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			doozy_log( 'Order not found - ' . $order_id );
			return;
		}

		// Build order data manually (avoid REST API conflicts)
		$order_data = $this->build_order_data( $order );

		// Build webhook payload
		$body      = wp_json_encode( $order_data );
		$signature = base64_encode( hash_hmac( 'sha256', $body, $webhook_secret, true ) );

		// Send to Doozy webhook endpoint (non-blocking to avoid slowing down WooCommerce)
		$response = wp_remote_post(
			$webhook_delivery_url,
			array(
				'headers'  => array(
					'Content-Type'           => 'application/json',
					'X-WC-Webhook-Topic'     => 'order.updated',
					'X-WC-Webhook-Source'    => site_url(),
					'X-WC-Webhook-Signature' => $signature,
				),
				'body'     => $body,
				'timeout'  => 5,
				'blocking' => false, // Non-blocking - fire and forget
			)
		);

		if ( is_wp_error( $response ) ) {
			doozy_log( 'Failed to send order ' . $order_id );
		}
	}

	/**
	 * Build order data array from WC_Order object.
	 *
	 * @param WC_Order $order Order object.
	 * @return array Order data.
	 */
	private function build_order_data( $order ) {
		$data = array(
			'id'                => $order->get_id(),
			'number'            => $order->get_order_number(),
			'status'            => $order->get_status(),
			'currency'          => $order->get_currency(),
			'total'             => $order->get_total(),
			'subtotal'          => $order->get_subtotal(),
			'customer_id'       => $order->get_customer_id(),
			'date_created'      => $order->get_date_created() ? $order->get_date_created()->format( 'Y-m-d\TH:i:s' ) : null,
			'date_modified'     => $order->get_date_modified() ? $order->get_date_modified()->format( 'Y-m-d\TH:i:s' ) : null,
			'billing'           => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'state'      => $order->get_billing_state(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
			),
			'shipping'          => array(
				'first_name' => $order->get_shipping_first_name(),
				'last_name'  => $order->get_shipping_last_name(),
				'company'    => $order->get_shipping_company(),
				'address_1'  => $order->get_shipping_address_1(),
				'address_2'  => $order->get_shipping_address_2(),
				'city'       => $order->get_shipping_city(),
				'state'      => $order->get_shipping_state(),
				'postcode'   => $order->get_shipping_postcode(),
				'country'    => $order->get_shipping_country(),
			),
			'line_items'        => array(),
			'fee_lines'         => array(),
			'meta_data'         => array(),
		);

		// Add line items
		foreach ( $order->get_items() as $item ) {
			$data['line_items'][] = array(
				'id'         => $item->get_id(),
				'name'       => $item->get_name(),
				'product_id' => $item->get_product_id(),
				'quantity'   => $item->get_quantity(),
				'total'      => $item->get_total(),
			);
		}

		// Add fee lines
		foreach ( $order->get_fees() as $fee ) {
			$data['fee_lines'][] = array(
				'id'     => $fee->get_id(),
				'name'   => $fee->get_name(),
				'total'  => $fee->get_total(),
				'amount' => $fee->get_amount(),
			);
		}

		// Add relevant meta data
		$protection_enabled = $order->get_meta( '_doozy_protection_enabled' );
		$protection_cost    = $order->get_meta( '_doozy_protection_cost' );
		
		if ( $protection_enabled ) {
			$data['meta_data'][] = array(
				'key'   => '_doozy_protection_enabled',
				'value' => $protection_enabled,
			);
		}
		if ( $protection_cost ) {
			$data['meta_data'][] = array(
				'key'   => '_doozy_protection_cost',
				'value' => $protection_cost,
			);
		}

		return $data;
	}

	/**
	 * Display protection info in admin order details.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function display_protection_in_admin_order( $order ) {
		$protection_enabled = $order->get_meta( '_doozy_protection_enabled' );
		
		if ( 'yes' === $protection_enabled ) {
			$fee_amount = $order->get_meta( '_doozy_protection_cost' );
			?>
			<div class="doozy-order-protection-admin-info" style="margin-top: 12px; padding: 12px; background: #f0f7ff; border-left: 4px solid #2271b1;">
				<h4 style="margin: 0 0 8px 0;"><?php esc_html_e( 'Order Protection', 'doozy-order-protection' ); ?></h4>
				<p style="margin: 0;">
					<strong><?php esc_html_e( 'Status:', 'doozy-order-protection' ); ?></strong> 
					<?php esc_html_e( 'Protected', 'doozy-order-protection' ); ?>
					&nbsp;|&nbsp;
					<strong><?php esc_html_e( 'Fee:', 'doozy-order-protection' ); ?></strong> 
					<?php echo wp_kses_post( wc_price( $fee_amount ) ); ?>
				</p>
			</div>
			<?php
		}
	}
}
