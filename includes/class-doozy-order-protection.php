<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 */
class Doozy_Order_Protection {

	/**
	 * The loader that's responsible for maintaining and registering all hooks.
	 *
	 * @var Doozy_Order_Protection_Loader
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 */
	public function __construct() {
		$this->version     = DOOZY_ORDER_PROTECTION_VERSION;
		$this->plugin_name = 'doozy-order-protection';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
		$this->define_woocommerce_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-loader.php';
		require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'admin/class-doozy-order-protection-admin.php';
		require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'public/class-doozy-order-protection-public.php';
		require_once DOOZY_ORDER_PROTECTION_PLUGIN_PATH . 'includes/class-doozy-order-protection-woocommerce.php';

		$this->loader = new Doozy_Order_Protection_Loader();
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 */
	private function set_locale() {
		$this->loader->add_action( 'init', $this, 'load_plugin_textdomain' );
	}

	/**
	 * Load the plugin text domain for translation.
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'doozy-order-protection',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages'
		);
	}

	/**
	 * Register all of the hooks related to the admin area functionality.
	 */
	private function define_admin_hooks() {
		$plugin_admin = new Doozy_Order_Protection_Admin( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_admin_menu' );
		
		// AJAX handlers for regenerating keys and repairing connection
		$this->loader->add_action( 'wp_ajax_doozy_regenerate_api_key', $plugin_admin, 'ajax_regenerate_api_key' );
		$this->loader->add_action( 'wp_ajax_doozy_regenerate_webhook_secret', $plugin_admin, 'ajax_regenerate_webhook_secret' );
		$this->loader->add_action( 'wp_ajax_doozy_repair_connection', $plugin_admin, 'ajax_repair_connection' );
		$this->loader->add_action( 'wp_ajax_doozy_warmup', $plugin_admin, 'ajax_warmup' );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality.
	 */
	private function define_public_hooks() {
		$plugin_public = new Doozy_Order_Protection_Public( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );
	}

	/**
	 * Register all WooCommerce-specific hooks.
	 */
	private function define_woocommerce_hooks() {
		$woocommerce_integration = new Doozy_Order_Protection_WooCommerce( $this->get_plugin_name(), $this->get_version() );

		// Display checkbox - works with both classic and block themes
		// Block themes: inject into cart and checkout blocks
		$this->loader->add_filter( 'render_block', $woocommerce_integration, 'inject_into_checkout_block', 10, 2 );
		$this->loader->add_filter( 'render_block', $woocommerce_integration, 'inject_into_cart_block', 10, 2 );
		
		// Classic themes: use configurable placement hooks
		$cart_placement = get_option( 'doozy_order_protection_cart_placement', 'woocommerce_before_cart_totals' );
		$checkout_placement = get_option( 'doozy_order_protection_checkout_placement', 'woocommerce_checkout_before_order_review' );
		
		$this->loader->add_action( $checkout_placement, $woocommerce_integration, 'display_protection_checkbox', 10 );
		$this->loader->add_action( $cart_placement, $woocommerce_integration, 'display_protection_checkbox', 10 );
		
		// Handle fee addition
		$this->loader->add_action( 'woocommerce_cart_calculate_fees', $woocommerce_integration, 'add_protection_fee' );
		
		// Save protection data to order
		$this->loader->add_action( 'woocommerce_checkout_create_order', $woocommerce_integration, 'save_protection_to_order', 10, 2 );
		
		// Add admin order note when protection is applied
		$this->loader->add_action( 'woocommerce_checkout_order_processed', $woocommerce_integration, 'add_protection_order_note', 30, 1 );

		// Send order data to Doozy webhook endpoint on order events (non-blocking HTTP)
		$this->loader->add_action( 'woocommerce_thankyou', $woocommerce_integration, 'send_order_to_dp_orders', 20, 1 );
		$this->loader->add_action( 'woocommerce_order_status_changed', $woocommerce_integration, 'send_order_to_dp_orders', 20, 1 );
		
		// Display in order details
		$this->loader->add_action( 'woocommerce_admin_order_data_after_order_details', $woocommerce_integration, 'display_protection_in_admin_order' );
		
		// AJAX handler for updating cart
		$this->loader->add_action( 'wp_ajax_doozy_update_protection', $woocommerce_integration, 'ajax_update_protection' );
		$this->loader->add_action( 'wp_ajax_nopriv_doozy_update_protection', $woocommerce_integration, 'ajax_update_protection' );
		
		// AJAX handler for getting protection cost (for cart page price updates)
		$this->loader->add_action( 'wp_ajax_doozy_get_protection_cost', $woocommerce_integration, 'ajax_get_protection_cost' );
		$this->loader->add_action( 'wp_ajax_nopriv_doozy_get_protection_cost', $woocommerce_integration, 'ajax_get_protection_cost' );
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin.
	 *
	 * @return string The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks.
	 *
	 * @return Doozy_Order_Protection_Loader Orchestrates the hooks.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return $this->version;
	}
}

