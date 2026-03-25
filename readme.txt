=== Doozy Order Protection ===
Contributors: doozyorderprotection
Tags: order protection, woocommerce, shipping protection, loss protection, damage protection
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Add order protection to your WooCommerce store. Customers can protect their orders against loss, theft, and damage during shipping with a single checkbox.

== Description ==

Doozy Order Protection lets WooCommerce store owners offer shipping protection to their customers at checkout and on the cart page.

When enabled, a protection checkbox appears on the cart and checkout pages. Customers can opt in to protect their order for a small fee calculated by the Doozy Protection API.

= Key Features =

* **One-click protection** — Customers add protection with a single checkbox.
* **Dynamic pricing** — Protection fees are calculated automatically via the Doozy Protection API based on the order subtotal.
* **Works with Classic and Block themes** — Full compatibility with WooCommerce's classic shortcode-based pages and the newer block-based cart and checkout.
* **Customisable appearance** — Adjust the widget colours from the settings page to match your store's branding.
* **Configurable placement** — Choose where the widget appears on cart and checkout pages.
* **Merchant dashboard** — Access the full Doozy Merchant Dashboard for analytics, claims, and order management.

= How It Works =

1. Install and activate the plugin.
2. Complete the onboarding wizard to register your store.
3. The protection widget automatically appears on your cart and checkout pages.
4. Customers opt in, and a protection fee is added to their order.
5. If a shipment is lost, stolen, or damaged, customers file a claim for a quick refund or replacement.

= External Services =

This plugin relies on external services to provide order protection functionality. No data is transmitted until the store administrator explicitly completes the setup wizard. Below is a description of each service, what data is sent, when, and links to the relevant terms and privacy policies.

**Doozy Order Protection API**

This plugin connects to the Doozy Order Protection API ([doozyorderprotection.com](https://doozyorderprotection.com)) to register your store, calculate protection fees, synchronise order data, and manage claims.

* **Store registration (on setup wizard completion):** Store URL, store name, admin email address, and WooCommerce locale settings (currency, timezone, store address) are sent when the administrator completes the onboarding wizard.
* **WooCommerce API credentials (on setup wizard completion):** A WooCommerce REST API consumer key and secret are created and shared with the Doozy service to enable order status synchronisation.
* **Onboarding data (on setup wizard completion):** Billing address, email, phone number, and merchant profile information are sent when the administrator completes the onboarding wizard.
* **Protection fee calculation (on cart/checkout page load):** The order subtotal and currency code are sent to calculate the protection fee when a customer views the cart or checkout page with protection enabled.
* **Order data (on protected orders):** Order totals, line items, customer shipping/billing addresses, and order status are transmitted via WooCommerce webhook when an order is placed or updated. Only orders where the customer opted in to protection are processed by the Doozy service.
* **Settings changes:** Protection settings (enabled/disabled, default state) are synced when the store administrator saves settings in the WordPress admin.
* **Locale changes:** Currency and timezone settings are synced when WooCommerce settings are updated.

[Terms of Service](https://doozyorderprotection.com/terms) | [Privacy Policy](https://doozyorderprotection.com/privacy)

**Stripe (Payment Processing)**

The Doozy service uses [Stripe](https://stripe.com) to process merchant billing payments (protection fee invoices). When the store is activated through the setup wizard, a Stripe customer record is created on the Doozy backend using the merchant's store ID, email address, and store name. All payment processing occurs server-side within the Doozy service — this plugin does not communicate directly with Stripe.

[Stripe Terms of Service](https://stripe.com/legal) | [Stripe Privacy Policy](https://stripe.com/privacy)

**SendGrid (Transactional Email)**

The Doozy service uses [SendGrid](https://sendgrid.com) (a Twilio company) to deliver transactional emails such as order protection confirmations, claim status updates, account verification, and merchant notifications. Emails are sent server-side by the Doozy service — this plugin does not communicate directly with SendGrid. Recipient email addresses and relevant order or claim details are included in each email.

[SendGrid Terms of Service](https://www.twilio.com/en-us/legal/tos) | [SendGrid Privacy Policy](https://www.twilio.com/en-us/legal/privacy)

= Requirements =

* WordPress 5.8 or higher
* WooCommerce 5.0 or higher
* PHP 7.4 or higher

== Installation ==

= Automatic Installation (Recommended) =

1. Go to **Plugins > Add New** in your WordPress dashboard.
2. Search for **Doozy Order Protection**.
3. Click **Install Now**, then **Activate**.

= Manual Installation =

1. Download the plugin from [wordpress.org/plugins/doozy-order-protection](https://wordpress.org/plugins/doozy-order-protection/).
2. Upload the `doozy-order-protection` folder to the `/wp-content/plugins/` directory.
3. Activate the plugin through the **Plugins** screen in WordPress.

= Setup =

After activation, the setup wizard will guide you through connecting your store:

1. Review the service and data disclosure, then click **Get Started**.
2. Enter your billing details and merchant profile information.
3. Connect your WooCommerce store — API credentials are created automatically.
4. Customise the widget appearance (background colour, text colour, checkbox colour) to match your store's branding.
5. Choose the default widget state (checked or unchecked) for your cart and checkout pages.

Once setup is complete, the protection widget appears automatically on your cart and checkout pages. You can adjust all settings at any time under **Doozy Order Protection** in the WordPress admin menu.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

Yes. Doozy Order Protection is a WooCommerce extension and requires WooCommerce to be installed and active.

= How is the protection fee calculated? =

The fee is calculated dynamically by the Doozy Protection API based on the order subtotal and your store's configured pricing tier.

= Does it work with block-based checkout? =

Yes. The plugin is fully compatible with both WooCommerce's classic shortcode-based pages and the newer block-based cart and checkout.

= What happens when a customer files a claim? =

Claims are managed through the Doozy Merchant Dashboard. Customers can file a claim and receive a quick refund or replacement.

= Can I customise the widget appearance? =

Yes. The settings page includes an Appearance tab where you can change the background colour, text colour, price colour, and checkbox colour to match your store's branding.

== Screenshots ==

1. The checkout widget integrates directly into WooCommerce — customers add protection with a single checkbox.
2. Merchant dashboard — real-time analytics, order tracking, claims overview, and protection rate at a glance.
3. Simple claims process — customers file a claim in minutes with just an email and order number.
4. Built for merchants — zero cost, full support, and revenue share on every protected order.
5. Comprehensive coverage — protection against lost packages, shipping damage, and porch piracy.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release of Doozy Order Protection for WooCommerce.
