=== Aiolos Checkout for WooCommerce ===
Contributors: aiolosweb
Tags: checkout, side cart, woocommerce checkout, cart drawer, multi-step checkout
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A fast, distraction-free checkout (three steps or one page) and a slide-out side cart that work with every WooCommerce payment gateway.

== Description ==

Aiolos Checkout replaces the WooCommerce checkout page with a clean, conversion-focused checkout in three steps (or on one page), and adds a side cart that opens the moment a product is added. It is light, accessible, and built so that the payment gateways you already use keep working exactly as before.

https://www.youtube.com/watch?v=MwENRrlLu0E

= Checkout =

* **Three steps: Details, Shipping, Payment, or one page.** A recap of what was entered, with "Change" links, and the order summary always in view.
* **Change the order without leaving.** Plus, minus and remove buttons on the products of the order summary.
* **Typos caught.** "gmial.com" gets a "Did you mean gmail.com?", so order confirmations reach the customer.
* **Returning customers.** When the email entered belongs to an account, a "Log in" link appears under it.
* **Every payment gateway.** The payment section is WooCommerce's own, untouched, and WooCommerce's checkout script still places the order. Stripe, WooPayments, PayPal Payments, Mollie, Revolut, Viva, Klarna Payments, bank transfer and cash on delivery work as on the classic checkout.
* **Express checkout area.** Apple Pay, Google Pay and PayPal buttons from your gateways show at the top, and only when a gateway actually shows one.
* **The address is asked once.** Billing is "same as shipping" unless the customer says otherwise; one phone number fills both.
* **Errors where they belong.** Inline validation on each step; an error from WooCommerce or a gateway takes the customer to the field to fix, even on an earlier step.
* **Addresses of every country.** Field order and labels follow WooCommerce's address format per country (ZIP and State in the US, Postcode and County in the UK, Eircode in Ireland), with a separate house number where the number follows the street (Netherlands, Germany and others). Postcodes and phone numbers are checked as they are typed, for the EU, UK, US, Canada, Australia and New Zealand.
* **Nothing typed is lost.** Fields are kept when the page is reloaded or the customer comes back from another tab.
* **Simple extra fields.** Up to 10 text, checkbox or dropdown fields, saved with the order and shown in the admin, emails and My Account.
* **Pickup points.** Lockers and pickup points of courier plugins (BOX NOW, ACS, DPD and others) show under their shipping rate and are checked before the payment step.
* **Fields from other plugins** (VAT number, invoice type, gift message, consent boxes) appear in the right step and keep their values.
* **Back from a payment page** (a cancelled card or bank payment): the customer returns to the step they were on, with everything filled in.
* **Your brand.** Your logo (left or centered) and every color: buttons and their text, text, page, header, order summary, fields and borders, plus corner radius and font, with a live preview as you choose. Every template can be overridden from your theme (yourtheme/aiolos-checkout/).
* **Field editor.** Show or hide, make required or optional, rename, give a placeholder and reorder WooCommerce's checkout fields. Works on WooCommerce's own checkout too.
* **Discount links.** A link ending in ?coupon=CODE applies the code (it waits for the first product when the cart is empty), also on pages served from a cache.
* **Free shipping, simply.** Optionally hide the paid shipping rates once free shipping is offered.
* **Analytics events.** GA4's begin_checkout, add_shipping_info, add_payment_info and purchase (with products, value and coupon) for Google Tag Manager, Google Analytics and the Meta Pixel your site already loads.
* **Light.** No frameworks; about 15 KB (gzipped) of CSS and JavaScript on the checkout, and the theme's assets are left off the page.

= Thank-you page =

* A confirmation with the order's progress (placed, paid, preparing, on its way; "awaiting payment" for bank transfers, "payment on delivery" for cash on delivery) and the order's key details.
* Guests can turn their order into an account with one password: addresses and earlier guest orders included, logged in at once.
* Payment instructions, order details and conversion tracking that hook into WooCommerce's thank-you page keep working.

= Side cart =

* Slides in when a product is added, also on product pages (simple, variable and grouped products, without a reload; product add-on fields are sent along).
* Quantity changes and removal with Undo; sale and low-stock badges.
* A discount code field, and applied codes can be removed.
* Free shipping progress bar computed exactly like WooCommerce's free shipping method (minimum amount, before or after coupons, coupon requirements).
* Opens from your theme's cart icon: the cart links of popular themes and page builders are recognized, and you can add your own (CSS selectors).
* Safe with page caches: the cart is always fetched fresh, never from a cached page.
* Express payment buttons (Apple Pay, Google Pay, PayPal) inside the side cart.
* A floating cart button you can style: icon, colors, size, position and devices; a [aiolos_cart] shortcode and block for your header.

= Setup and tools =

* A "Start here" guide, a test mode for admins only, and an admin bar link to view the shop without the plugin.
* Export, import and reset of the settings, a Health check that names known theme and plugin issues, and copyable system info for support.

= Works with =

* **Caching and optimization:** the checkout is never cached or optimized, and the side cart's script is kept out of "delay JavaScript". WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Speed Optimizer, Autoptimize, Perfmatters, FlyingPress and Hummingbird are handled.
* **Multicurrency:** Price Based on Country, WPML / WooCommerce Multilingual, Aelia Currency Switcher, CURCY and WOOCS / FOX, without converting twice.
* **Languages:** translation ready, Greek included, right-to-left languages, WPML and Polylang for the texts you type in the settings.
* **WooCommerce:** High-Performance Order Storage (HPOS), product bundles, composite products and product add-ons.
* **Accessibility:** checked against WCAG 2.1 AA (axe); keyboard and screen reader friendly steps and side cart.

= Pro =

[Aiolos Checkout Pro](https://aiolosweb.com/aiolos-checkout-pro/) adds:

* Design: ready-made styles (Minimal, Soft, Bold, Elegant, Dark), nine fonts with Greek letters served from your own site (no Google requests), and custom CSS.
* Payment and shipping rules: a fee or discount per payment method (cash on delivery +2€), payment or shipping methods hidden by cart value, country, shipping method or category.
* Delivery date and time slots with preparation days, cut-off time, closed dates and a limit of orders per day or slot.
* Your own checkout fields (text, choices, a date, a checkbox…) shown only for some countries, shipping methods, categories or cart values, saved on the order and shown in the emails.
* Bot protection with Cloudflare Turnstile, so bots cannot test stolen cards through your checkout.
* Invoices: an "I need an invoice" choice with the tax number named and checked for every country (ΑΦΜ, USt-IdNr., Partita IVA…), confirmed by VIES and, for Greece, AADE (tax office and profession filled in), with the EU reverse charge if you want it.
* Order bumps: one-click offers before payment, at a special price and with conditions.
* Cart recovery: up to three reminder emails with a link back to the cart and an optional single-use code, with consent and privacy tools.
* Address suggestions as the customer types (Google Places).
* Checkout analytics in your own database: the funnel, revenue, and what bumps and reminders brought in.
* Spend-to-unlock rewards (free shipping, amount or percent off, a free gift), "Complete your order" suggestions in the side cart, a code for the next order and suggestions on the thank-you page, and premium trust badges.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Aiolos Checkout (Plugins > Add New > search for "Aiolos Checkout").
3. Go to **Aiolos Checkout** in the admin menu. Turn on **Test mode** to try the checkout as a shop manager before customers see it, then switch it off.

If your checkout page is built with the Checkout block, it is switched to the classic checkout shortcode by itself while Aiolos Checkout is on (so every payment gateway works), and the block comes back by itself if you turn Aiolos Checkout off.

== Frequently Asked Questions ==

= Does it work with my payment gateway? =

Yes, for gateways that support the classic WooCommerce checkout, which is nearly all of them. The plugin does not change the payment section; it only moves it to the last step. Gateways that replace the whole checkout with their own (Klarna Checkout, Nets Easy embedded) take over the page when they are chosen.

= Does it work with the Checkout block? =

Yes, both ways. Aiolos Checkout itself runs on the classic checkout, which every gateway supports: a checkout page built with the block is switched to the shortcode by itself while it is on, and gets its block back when it is off. If you keep WooCommerce's Checkout block (Aiolos Checkout off), the field editor and the analytics events still work there, and Pro's invoices, fields, delivery date, payment fees, order bumps, bot protection and cart recovery too.

= Will my caching plugin break it? =

No. The checkout page tells caching and optimization plugins to leave it alone, and the side cart never shows a cart from a cached page.

= Can I change the design? =

Logo, every color, corner radius and font are in Aiolos Checkout > Design, with a live preview. The fields themselves are in Aiolos Checkout > Fields. For more, copy a template from the plugin's templates folder to yourtheme/aiolos-checkout/ and edit it.

= Can I try it without customers seeing it? =

Yes: Aiolos Checkout > General > Test mode shows the new checkout only to logged-in shop managers.

= Is it translated? =

Greek is included. Other languages can be added through translate.wordpress.org. Texts you type in the settings can be translated with WPML or Polylang.

== Screenshots ==

1. The Details step with the order summary: contact, shipping address, and the express checkout area.
2. The Shipping step: what was entered, with "Change" links, and the shipping rates as cards.
3. The Payment step: WooCommerce's own payment section, so every gateway works as before.
4. The checkout on a phone.
5. The side cart with the free shipping progress bar, quantities and badges.
6. Settings: brand colors, logo and the options of each module.

== External services ==

This plugin connects to aiolosweb.com, the site of its author, to show news about the plugin (new features, offers) to shop managers in the WordPress admin.

* What is sent: once a day, a request to https://aiolosweb.com/wp-json/aiolos-license/v1/notices with the plugin's edition (free or pro) and version, the site's language, and the WordPress and WooCommerce versions. The site's address, its users, orders and customers are never sent.
* When: daily, in the background (WP-Cron), only while "Show news and offers" is on (Aiolos Checkout > General). Switching it off stops the requests and removes the stored news.
* The answers are signed by aiolosweb.com and shown as plain text; links only lead to aiolosweb.com.
* Terms of use: https://aiolosweb.com/license-terms/ — Privacy policy: https://aiolosweb.com/privacy-policy/

== Changelog ==

= 1.6.3 =
* Tested with WordPress 7.2 and WooCommerce 11.3.
* Fixed: with WooCommerce 11.3 the checkout page started with the notices box before <!DOCTYPE html>, so browsers drew it in quirks mode; the notices are now printed inside the page, where they belong.
* Fixed: a request that changed nothing no longer saves the visitor's session. Some plugins (payment plugins, for example) mark the session as changed on every totals calculation without changing it; such a request, when it ended after another one, wrote back the older session: an item removed from the cart came back, or a notice was lost. The filter aiolos_session_guard turns this off.
* Ready for jQuery 4: no more deprecated jQuery calls ($.isArray, boolean attributes set with .attr()).

= 1.6.2 =
* Fixed: opening the checkout no longer saves the visitor's session (and with it the whole cart) when nothing changed, so a slow page can no longer put back an item removed from the cart meanwhile.
* Improved: a clearer settings screen: the plugin's own icon in the admin menu and the header, a calmer header with the checkout's state, tidier notices, the health summary above the settings and a narrower navigation on phones.

= 1.6.1 =
* Fixed: with two or more extra fields whose labels are not in Latin letters (Greek, Cyrillic…), the order emails showed only one answer.
* Fixed: an address saved in My Account with the separate house number field now has the number in its address line, as at checkout.
* Fixed: an order placed while the totals are still refreshing (Enter in a field, the keyboard on the button) waits for the refresh, so a slow refresh can no longer put the bought products back in the cart.
* Fixed: adding to the cart from the product page with the side cart keeps the page's address parameters, so switching a WooCommerce Subscriptions subscription works instead of adding a new one.
* Fixed: wide tables in the settings scroll inside themselves on phones instead of moving the whole page sideways.

= 1.6.0 =
* New: addresses follow each country's format (field order, ZIP/State, County, Eircode), with a separate house number field where the number follows the street.
* New: postcode and phone checks for the EU, UK, US, Canada, Australia and New Zealand, shown as the customer types.
* New: typed fields survive a reload; a failed connection while placing the order says so and asks the customer to check for a charge before trying again.
* New: the shipping step is skipped when there is a single shipping rate; free shipping is chosen by itself when it becomes available.
* New: options for order notes, sticky summary, label position, highlighted countries, store policies (opened in a window) and footer text; header and footer scripts for analytics.
* New: simple extra checkout fields, content slots for developers, and the "order pay" page in the checkout's design.
* New: side cart express payment buttons, a configurable floating cart button, a [aiolos_cart] shortcode and block, swipe to close on phones, and quantity rules (minimum, maximum, step) from the product.
* New: Start here guide, view-without-the-plugin link in the admin bar, settings export/import/reset, Health check, system info and settings search.
* Improved: compatibility with themes and plugins by keeping WooCommerce's own markup and hooks: other plugins' pickup point and delivery date fields move to the shipping step, duplicate payment sections are prevented, and lazy loading, page builder CSS and optimizers are handled.
* Fixed: on sites whose own CSS resets every button (transparent background, no padding), the checkout and side cart buttons lost their look; the plugin's styles now win over such resets.
* Fixed: where a site does not load select2.css, the country and state fields showed twice; the dropdown now works with the plugin's own styles.
* Fixed: when another plugin swaps WooCommerce's order summary template, the summary showed WooCommerce's table with a second set of shipping choices; the checkout's own summary is always used.
* Fixed: payment methods without a description no longer show an empty box.
* Changed: the floating cart button is a white card with the bag and the item count; it shows while the cart has items.
* Changed: the order summary starts collapsed on phones, with its total in the bar.
* Changed: the side cart's tax note sits right under the total.
* Changed: without a logo in the settings, the checkout uses the site's logo (theme, block theme or Elementor), and otherwise the shop's name alone.

= 1.5.3 =
* Changed: the one-time move of settings from versions before 1.5.0 touches only this plugin's own options.
* Changed: quantities sent by the checkout and the side cart are sanitized before WooCommerce reads them.
* Changed: cart item names, images, prices and the logo are escaped where they are printed; what other plugins print under a shipping rate (pickup points, notes) is printed by WooCommerce's own hook, as in WooCommerce's checkout.

= 1.5.2 =
* Fixed: requests with a list where text belongs (an email, a password, a payment method, an address or note field) no longer end in an error 500. A visitor whose session already held such a value gets a working checkout again.
* Fixed: a damaged setting (a list where text belongs) falls back to its default instead of causing warnings.
* Fixed: when adding to the side cart gets an unexpected answer, the cart is shown as it is instead of the product being added a second time.
* Improved: the checkout page check runs only on admin screens for people who may edit pages, not on every background request.
* Improved: removing the plugin on a multisite network with more than 100 sites cleans up every site.

= 1.5.1 =
* Improved: a checkout or side cart left open for hours (or shown from a page cache) no longer says "Your session expired" when the customer changes a quantity: it gets a new security token and sends the change again. If WooCommerce's own totals refresh is refused for the same reason, the page reloads once.
* Improved: an email address typed into a first or last name box is pointed out before the next step (some payment gateways refuse such orders).

= 1.5.0 =
* Changed: every name the plugin uses (options, hooks, scripts, AJAX actions, constants) now starts with "aiolos". Saved settings are moved over by themselves on the first load. Developers: the acw_* hooks and filters are now aiolos_*.
* Changed: "Show news and offers" is off until you turn it on; nothing is fetched from aiolosweb.com before that, and the news appear on the plugin's settings screen only.
* Changed: translations come from translate.wordpress.org.
* Needs Aiolos Checkout Pro 1.5.0 or newer, if you use Pro.

= 1.4.0 =
* New: a checkout page built with the Checkout block is switched to the shortcode by itself while Aiolos Checkout is on, and back when it is off.
* New: the field editor (show, required) and the analytics events also work on WooCommerce's Checkout block.
* New: a redesigned settings screen, with grouped navigation, cards and a save bar that tells you about unsaved changes.
* New: a notice when another checkout plugin (CheckoutWC, Fluid Checkout, FunnelKit, CartFlows…) is active too.
* Improved: the checkout keeps its own layout with any theme. The theme's code on WooCommerce's checkout hooks and its copies of the checkout templates are left out on this page (tested with Blocksy, Hello Elementor, Astra, Kadence, OceanWP, GeneratePress, Storefront and Twenty Twenty-Five).
* Fixed: with Blocksy the checkout fields could be hidden.
* Fixed: saving one settings tab could put the other tabs back to their defaults on sites with an object cache.
* Fixed: a box ticked next to "Place order" while the totals were refreshing could be unticked.

= 1.3.0 =
* New: discount codes from links (?coupon=CODE), kept for the first product when the cart is empty and applied on cached pages too.
* New: guests can create an account from the thank-you page with one password.
* New: "Hide paid shipping when shipping is free".
* New: a hook under the shipping methods (aiolos_after_shipping_methods).

= 1.2.0 =
* New: every color of the checkout and side cart can be set (buttons and their text, page, header, summary, fields, borders, secondary text), the logo can be centered, and a live preview shows the result while you choose.
* New: field editor for WooCommerce's checkout fields (show, required, label, placeholder, order).
* New: GA4 / Tag Manager / Meta Pixel checkout events, the purchase sent once per order.
* Improved: header text turns light on a dark header.

= 1.1.0 =
* New: one-page layout, as an alternative to the three steps.
* New: plus, minus and remove buttons in the checkout's order summary.
* New: "Did you mean…?" for mistyped email addresses.
* New: "Log in" offer for returning customers (limited lookups per visitor).
* New: discount code field in the side cart.
* New: redesigned thank-you page with the order's progress.
* Improved: changes made at checkout wait for the totals refresh in flight, so they are never overwritten.

= 1.0.0 =
* New: three-step checkout that keeps WooCommerce's payment section.
* New: side cart with undo, badges and a free shipping progress bar.
* New: compatibility with caching, optimization and multicurrency plugins.
* New: Greek translation.

== Upgrade Notice ==

= 1.6.3 =
WordPress 7.2 and WooCommerce 11.3: the checkout is no longer drawn in quirks mode, and requests that change nothing no longer save the session.

= 1.6.2 =
No more needless session saves on the checkout page (an item removed from the cart could come back), and a clearer settings screen.

= 1.6.1 =
Fixes for extra fields in order emails, the house number in My Account, orders placed during a totals refresh and subscription switching with the side cart.

= 1.6.0 =
Checkout for every country (address formats, postcode and phone checks), many new options and tools, and wider theme and plugin compatibility. If you use Aiolos Checkout Pro, update it to 1.6.0 too.

= 1.5.0 =
Internal names renamed to the "aiolos" prefix (settings are kept). If you use Aiolos Checkout Pro, update it to 1.5.0 too.

= 1.4.0 =
Works with the Checkout block and with any theme by itself, a new settings screen, and a fix for settings that went back to their defaults on sites with an object cache.

= 1.3.0 =
Discount links, an account from the thank-you page and hiding paid shipping when shipping is free.

= 1.2.0 =
All colors with a live preview, a centered logo, a field editor and analytics events for GA4, Tag Manager and the Meta Pixel.

= 1.1.0 =
One-page layout, quantities in the summary, email typo check, returning-customer login, side cart discount codes and a new thank-you page.

= 1.0.0 =
First release.
