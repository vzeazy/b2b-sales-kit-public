=== B2B Sales Kit ===
Contributors: b2bsaleskit
Tags: b2b, wholesale, woocommerce, pricing, visibility
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.15.3
WC requires at least: 7.0
WC tested up to: 9.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Comprehensive B2B and wholesale tooling for WooCommerce stores, including customer groups, dynamic pricing, visibility controls, quote workflows, and ordering tools.

== Description ==

B2B Sales Kit helps WooCommerce stores run B2B and B2C sales from a single catalog.

Core capabilities include:

* Customer groups, approval workflows, and subaccounts
* Group pricing, tiered pricing, and cart rules
* Product, category, shipping, and payment visibility controls
* Quote requests, special offers, and customer conversations
* Quick order, bulk order, and reorder tools
* Purchase order, invoice, and approval-based payment methods

== Installation ==

1. Upload the plugin ZIP through **Plugins > Add New > Upload Plugin**.
2. Activate **B2B Sales Kit**.
3. Open **WooCommerce > B2B Sales Kit** to configure settings.
4. Create customer groups, pricing rules, and visibility policies for your B2B customers.

== Frequently Asked Questions ==

= Can I use this for both retail and business customers? =

Yes. The plugin is designed to support B2C and B2B customers in the same WooCommerce store.

= Does it support custom pricing by customer group? =

Yes. You can define group pricing, product-level custom pricing, and quantity-based pricing tiers.

= Can I restrict products or payment methods by customer type? =

Yes. Product visibility, category visibility, shipping methods, and payment methods can all be controlled by customer context.

== Changelog ==

= 1.15.3 =
* Fix: Purchase Order, Invoice and Company Approval payment methods now appear at checkout for B2B users (classic checkout).
* Fix: cart quote requests submit again.
* Fix: cart minimum/maximum order rules are enforced and group-targeted cart rules now apply.
* Fix: B2B registration works with Subaccounts enabled, shows errors, assigns the Customer role, rejects disabled roles, and honours the "Require Manual Approval" and "Registration Mode" settings.
* Fix: the My Account login form no longer gets blocked with "Please select an account type" where the registration role cards load.
* Fix: role registration pages show the custom fields mapped to the role instead of a placeholder.
* Fix: select, radio and checkbox custom fields show their options on registration forms, and custom fields on the WooCommerce registration form no longer cause a fatal error.
* Fix: pending B2B registrants get their customer group only once approved, see a pending notice, and cannot log in until approved (filter `b2bsk_block_unapproved_login` allows limited access instead).

= 1.15.2 =
* Enhanced Quick Order pad with matrix and flat variation ordering, segmented list/group views, smart pagination windowing, instant search shortcut (`/`), staging dock live preview drawer, and clean external theme event bridge.

= 1.15.1 =
* Resolved production debug logging, security audit findings, and AJAX nonce handling.

= 1.15.0 =
* Synced the release stack onto the WebMe standard contract and refreshed the current changelog.
