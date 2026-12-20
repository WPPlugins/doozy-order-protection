=== Doozy Order Protection ===
Contributors: doozy
Tags: shipping protection, order protection, woocommerce, package protection, checkout
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Optional shipping protection at WooCommerce checkout. Shoppers protect their orders; your store earns a share of the fees.

== Description ==

**Optional protection for orders in transit.**

Doozy Order Protection adds an optional protection checkbox to your WooCommerce cart and checkout. Shoppers who tick it pay a small fee to protect their order against loss, damage and theft during shipping. Doozy Order Protection manages the claims, which are reviewed under the Terms. Your store can earn a share of the fees, on terms agreed with Doozy Order Protection.

Free to install. No monthly fee.

= Why stores install it =

* **A share of the fees.** Stores can earn a share of protection fees, on terms agreed with Doozy Order Protection.
* **Claims are managed for you.** Doozy Order Protection manages the claims. A shopper with a missing or damaged order files a claim with their email and order number. No account needed.
* **Shoppers stay in control.** The fee is shown at checkout. Nobody pays unless the box is ticked, and it starts unticked unless you change the default on the Protection tab.
* **Looks like your store.** Set four colours to match your theme. Works with classic and block checkout.
* **Your currency.** The fee uses your store's own currency and format.
* **One dashboard.** Follow orders, claims, payouts and itemised billing in the Merchant Dashboard.

= Live in three steps =

1. Install and activate the plugin.
2. Confirm your store details and create your dashboard login. Setup takes two short pages.
3. The protection widget appears on your cart and checkout. You are done.

= What shoppers see =

A checkbox with the fee next to it: "Protect your order against loss, theft, or damage during shipping." If an order goes missing, arrives damaged or is stolen, the shopper files a claim with an email address and order number. Doozy Order Protection aims to review most claims within 24 to 48 hours.

= You stay in control =

* Turn protection off at any time from the Protection tab.
* If a store is suspended or deactivated, protection stays off and the widget is hidden from shoppers. The settings page tells you why.
* Nothing is sent to Doozy Order Protection until you finish setup and agree to share your store details.
* Deactivating the plugin removes the widget, tells Doozy Order Protection, and removes the WooCommerce API key it was given.

= Third-Party Service =

This plugin relies on the [Doozy Order Protection API](https://doozyorderprotection.com) to provide order protection functionality. The following data is transmitted to the Doozy Order Protection service:

* **Store registration:** Store URL, store name, and admin email address (during onboarding).
* **Onboarding data:** Billing address, and the email, phone number and password for your Merchant Dashboard login (when the administrator completes the setup wizard).
* **Order data:** Items, totals, customer contact details, shipping address and tracking numbers (when a customer opts in to protection), so claims can be verified.
* **WooCommerce API credentials:** A consumer key and secret, and a webhook created on your site, so orders can be sent and statuses kept in sync.

When the administrator ticks the consent box in the setup wizard, the plugin sends a health-check request (no store data) to the Doozy Order Protection service so it is ready. Store data is transmitted only after the administrator completes the first setup page and registers the store.

* [Terms of Service](https://doozyorderprotection.com/terms)
* [Privacy Policy](https://doozyorderprotection.com/privacy)

Store owners should mention this service in their own privacy policy.

= Requirements =

* WordPress 5.8 or higher
* WooCommerce 5.0 or higher
* PHP 7.4 or higher

== Installation ==

1. In WordPress, go to **Plugins > Add New**, search for "Doozy Order Protection" and click **Install Now**, then **Activate**. To install by hand, upload the `doozy-order-protection` folder to `/wp-content/plugins/` and activate it.
2. Make sure WooCommerce is active.
3. Follow the setup that opens after activation. Page 1 confirms your store, asks you to tick the consent box and connects it. Page 2 creates your dashboard login.
4. Open **Doozy Order Protection** in the admin menu to check the connection status and pick your widget colours and, on classic themes, where the widget appears.
5. Visit your checkout to see the protection checkbox.

Setup needs a store that can reach the internet, so a local site behind a firewall may not connect.

== Frequently Asked Questions ==

= Does it cost anything? =

The plugin is free and there is no monthly fee. Shoppers pay a protection fee only if they choose to add protection. Fees shown in the screenshots are examples.

= How does my store earn money? =

Stores can earn a share of protection fees, on terms agreed with Doozy Order Protection. Earnings are shown in the merchant dashboard.

= How do claims work? =

Doozy Order Protection manages claims. Shoppers file and track them with their email and order number, and Doozy Order Protection reviews them. You can follow claims and payouts in the Merchant Dashboard. Review times vary by case.

= How is the protection fee calculated? =

The Doozy Order Protection API calculates it from the order value and your store's pricing. Shoppers see the amount at checkout.

= Does it work with block checkout? =

Yes. It works with the classic shortcode checkout and the block-based cart and checkout.

= Does it work with my currency? =

Yes. The fee uses your store's currency and format.

= Can I match it to my theme? =

Yes. On the Widget tab you can change the background, text, price and checkbox colours, with a live preview.

= Can I turn it off? =

Yes. Use the toggle on the Protection tab.

= Why is protection switched off on my store? =

Protection stays off while a store is pending, suspended or deactivated. The settings page shows the current status and why. Other settings keep working. Contact support if you think the status is wrong.

= Does it require WooCommerce? =

Yes. Doozy Order Protection is a WooCommerce extension.

= Where do I get help? =

Open the **Support** tab in the plugin, or email support@doozyorderprotection.com. We aim to reply within 24 hours.

== Screenshots ==

1. Checkout: the protection checkbox and its fee in the order summary (example data).
2. Setup, page 1: confirm your store details and connect.
3. Connection tab: store status, keys shown by their last four characters, and pricing.
4. Protection tab: switch protection on or off and choose the default state.
5. Widget tab: choose where the widget appears and match its colours, with a live preview.
6. Support tab: how to reach the Doozy Order Protection team.

== Changelog ==

= 1.0.2 =
* New: two-page setup. Page 1 confirms your store and address and connects it; page 2 creates your dashboard login with one email, one phone number and one password.
* Changed: Placement and Appearance are now one Widget tab, so you can see your changes together.
* Changed: password rule now accepts any symbol.
* New: Support tab with how to reach the Doozy Order Protection team (support@doozyorderprotection.com, replies within 24 hours).
* Fixed: after saving from the Widget tab, the settings page returns to the Widget tab.
* Fixed: the settings page now shows protection as off if it has been switched off at Doozy Order Protection.
* Improved: setup wakes Doozy Order Protection's servers as soon as you accept the terms, waits for them, and retries safely if they are slow to start.
* Changed: refreshed settings look: yellow buttons, underline tabs, a status card with "Check again", dark toggles.
* New: protection stays off while a store is suspended, deactivated or not yet active; the settings page explains why and every other setting keeps working.
* Changed: API key, webhook secret and WooCommerce key now show only their last four characters.
* Fixed: the checkout price check now gives up after 4 seconds instead of holding the page.

= 1.0.1 =
* New: clearer connection status on the settings page, with a Fix button and a prompt to regenerate a specific key when one is missing.
* New: updated Doozy Order Protection branding, logo and icons.
* Changed: your store is registered with Doozy Order Protection only after you complete the setup wizard and agree to share your store details. Nothing is sent before that.
* Fixed: an order is marked as protected only when a protection fee was actually charged on it.
* Fixed: the protection fee now shows your store's currency symbol and format instead of a dollar sign.
* Improved: settings page makes fewer remote calls (results are cached).
* Tested up to WordPress 7.2 and WooCommerce 11.4.1.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Shorter two-page setup and a simpler settings layout (Connection, Protection, Widget, Support).

= 1.0.1 =
Registration now happens only after you finish setup, protected orders are only flagged when a fee was charged, and the fee shows your store currency. Recommended update.

= 1.0.0 =
Initial release of Doozy Order Protection for WooCommerce.
