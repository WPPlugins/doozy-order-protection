<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/public
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 */
class Doozy_Order_Protection_Public {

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
	 * @param string $plugin_name The name of the plugin.
	 * @param string $version     The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Check if current page is cart or checkout (works with both classic and block themes).
	 *
	 * @return bool
	 */
	private function is_cart_or_checkout() {
		// Check classic WooCommerce functions
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		
		// Check for block-based cart/checkout pages by content
		global $post;
		if ( $post && is_a( $post, 'WP_Post' ) ) {
			if ( has_block( 'woocommerce/checkout', $post ) || has_block( 'woocommerce/cart', $post ) ) {
				return true;
			}
		}
		
		return false;
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 */
	public function enqueue_styles() {
		if ( $this->is_cart_or_checkout() ) {
			wp_enqueue_style(
				$this->plugin_name,
				DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'public/css/doozy-order-protection-public.css',
				array(),
				$this->version,
				'all'
			);
		}
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 */
	public function enqueue_scripts() {
		if ( $this->is_cart_or_checkout() ) {
			wp_enqueue_script(
				$this->plugin_name,
				DOOZY_ORDER_PROTECTION_PLUGIN_URL . 'public/js/doozy-order-protection-public.js',
				array( 'jquery' ),
				$this->version,
				true // Load in footer
			);

			// Localize script with AJAX URL, nonce, and translatable strings.
			wp_localize_script(
				$this->plugin_name,
				'doozyProtection',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'doozy_protection_nonce' ),
					'i18n'     => array(
						'protectionDescription' => __( 'Protect your order against loss, theft, or damage during shipping.', 'doozy-order-protection' ),
						'protectionUnavailable' => __( 'Protection is unavailable for this order.', 'doozy-order-protection' ),
					),
				)
			);
		}
	}
}

