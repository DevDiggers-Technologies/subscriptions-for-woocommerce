=== DevDiggers Subscriptions for WooCommerce ===
Contributors: devdiggers
Plugin URI: https://devdiggers.com/product/woocommerce-subscriptions-plugin/
Author: DevDiggers
Author URI: https://devdiggers.com/
Tags: subscriptions, recurring payments, subscribe and save, woocommerce subscriptions, recurring billing
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 9.0
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Sell WooCommerce subscriptions & subscribe & save products. Stripe and PayPal recurring payments, free trials, dunning emails and self-service cancel.

== Description ==

Recurring revenue is the most predictable money a store can make, but only when renewals happen on time and customers can manage their own plan without emailing you. A missed charge, a confusing cancel process or a box that keeps shipping after someone moved house all turn into refunds and support tickets.

DevDiggers Subscriptions for WooCommerce is a free **[WooCommerce subscriptions plugin](https://devdiggers.com/product/woocommerce-subscriptions-plugin/)** that lets you sell any simple or variable product as a subscription or as subscribe & save. Customers pay at checkout, and the plugin charges their saved card or PayPal account on every renewal date, creates a normal WooCommerce renewal order and emails a receipt. Coffee, pet food, supplements, meal kits, software licences, memberships and digital downloads all work.

Customers manage their subscriptions in My Account. They can change the shipping address, update the payment method, resubscribe and cancel, so you do not have to. You see MRR, churn, new subscriptions and upcoming renewals on one dashboard.

The free version has no limits on products, subscribers or renewals, and it takes no fee per transaction. Payments go straight through the Stripe or PayPal gateway you already use.

= Quick Links =

* [View Pro Demo](https://demo.devdiggers.com/woocommerce-subscriptions/)
* [Full Documentation](https://docs.devdiggers.com/woocommerce-subscriptions/)
* [Support](https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/)
* [Free vs Pro Comparison](https://devdiggers.com/product/woocommerce-subscriptions-plugin/#free-vs-pro)
* [Upgrade to Pro](https://devdiggers.com/product/woocommerce-subscriptions-plugin/)

= How it works =

1. Run the setup wizard and pick your defaults: subscription only or subscribe & save, what customers can change, the consent checkbox and what happens after a failed payment.
2. Open a product, tick Subscription and set the billing period, price or discount, free trial, sign-up fee and length.
3. The customer chooses the subscription on the product page and pays at checkout with Stripe, PayPal or a manual method.
4. On each renewal date the plugin charges the saved payment method and creates a WooCommerce renewal order.
5. The customer manages the subscription from My Account, and you follow every renewal from the dashboard.

= Subscription products and subscribe & save =

Turn any simple product or product variation into a subscription. Set its plan once: how often it renews, the subscriber discount, a free trial, a sign-up fee and a fixed length. A variation can use the product's plan or its own, so Small can renew monthly and Large every two weeks.

* Billing every day, week, month or year, or any interval such as every 2 weeks or every 3 months
* Subscription only, or subscribe & save next to the one-time price
* Subscription discount as a percentage or fixed amount
* Free trials of any number of days, weeks or months
* One-time sign-up fee
* Fixed length, for example 12 payments, or until cancelled
* Renewal shipping charged every time, shipped free, or on the first order only
* Purchase limits: one subscription per product, or one per customer across the store
* Coupons on the first payment only or on every renewal
* Works with simple, variable and downloadable products
* `[ddwcsub_subscribe]` shortcode to show the subscription options anywhere

= Recurring payments with Stripe and PayPal =

Renewals are charged automatically through the official WooCommerce Stripe gateway and PayPal Payments. The card or PayPal account is saved at checkout, and the customer is not asked to log in for each renewal.

* Automatic Stripe recurring payments, including 3D Secure when the bank asks for it
* Automatic PayPal recurring payments through PayPal vaulting
* Manual renewals: the customer gets an invoice email with a pay link, useful for bank transfer or cash
* Works with the classic checkout and the block checkout
* Consent checkbox at checkout so customers agree to recurring charges
* Every renewal is a normal WooCommerce order, so stock, tax, coupons and reports keep working

= Failed payment recovery =

Cards expire and banks decline. When a renewal fails, the plugin tells the customer, and keeps the subscription in a grace period while they fix it.

* Payment failed email with a link to update the card or pay now
* A new card is charged right away, no waiting
* Payment needs authentication email when the bank asks the customer to confirm
* After the grace period, put the subscription on hold or cancel it

= Customer self-service in My Account =

A Subscriptions tab in My Account lists every subscription with its status, next payment date and orders.

* Change the shipping address for future renewals
* Update the saved card or PayPal account
* Resubscribe after a subscription ended
* Cancel with a short reasons survey, so you learn why people leave
* Download links stay valid while the subscription is active

= Cancellation rules, German cancellation button and EU withdrawal =

Laws in Germany and the EU now require an easy way to cancel. The plugin ships the pieces you need.

* German cancellation page (Kündigungsbutton) with the `[ddwcsub_cancel_contract]` shortcode and an optional footer link
* EU withdrawal button for the 14 day right of withdrawal
* Cancellation notices list in the admin, so nothing is missed
* Subscription terms reminder and price change notice emails

= Subscription reminder emails =

All emails are WooCommerce emails, so they use your email template and can be edited under WooCommerce > Settings > Emails.

* Subscription started, renewal receipt and renewal invoice
* Renewal reminder before each charge, and a reminder before yearly renewals
* Trial ending reminder
* Cancellation confirmed and subscription ended emails
* Renewal skipped because a product is out of stock
* Admin emails for new subscriptions, cancellations, failed renewals and charges that need review

= Subscription dashboard and analytics =

The dashboard shows how your subscription business is doing without exporting anything.

* MRR, ARR, active subscriptions, new subscriptions and churn for the last 30 days
* Revenue chart and new vs churned chart
* Status mix and upcoming renewals

= Subscription management for store admins =

* Subscriptions list with search, status, product and date filters, plus CSV export
* Change the price (with notice to the customer) and the next payment date
* Charge a renewal now, reactivate an on hold subscription, refund a payment and add notes
* Out of stock renewals are skipped instead of creating orders you cannot fill
* Personal data export and erase through the WordPress privacy tools
* HPOS compatible

= Free vs Pro =

The free version covers everything a store needs to sell subscriptions and keep them renewing: a subscription plan on every product and variation, Stripe and PayPal recurring payments, failed payment emails, address, card and cancel in My Account, legal cancellation tools and a 30-day dashboard. **[DevDiggers Subscriptions for WooCommerce Pro](https://devdiggers.com/product/woocommerce-subscriptions-plugin/)** is for stores that want customers to stay longer and spend more per subscription.

=== More plan options (Pro) ===

* Up to 12 plans per product, so customers choose weekly, monthly or yearly
* Coupons for a set number of renewals, for example 50% off the first 3 months
* A plan library you reuse across products, and store-wide subscribe & save
* Prepaid plans, for example pay for 6 months up front
* Renewal date sync, for example every renewal on the 1st of the month
* Gift subscriptions and build-a-box subscriptions

=== Customer portal (Pro) ===

* Pause and resume, skip a delivery, reschedule, change frequency or quantity
* Swap products, upgrade or downgrade with proration
* One-time add-ons on the next order, and order now
* Auto-renew on or off
* Passwordless portal and one-click buttons in emails

=== Retention and recovery (Pro) ===

* Save offers in the cancel flow: discount, pause or skip instead of cancelling
* Retention rules and A/B tests
* Win-back emails after a cancellation
* Automatic payment retry schedules and card expiring emails

=== Reports and tools (Pro) ===

* MRR movement, cohort retention, net revenue retention and saved cancellations
* Lifetime value, revenue per subscriber, recovered revenue and a revenue forecast
* Renewal health and top cancellation reasons
* Any date range, period comparison and CSV export (the free dashboard shows the last 30 days)
* Add subscriptions manually, edit a subscription's products and quantities, and bulk actions on the subscriptions list
* Migration from other subscription plugins
* REST API, webhooks and AI assistant (MCP) access
* Square, Mollie, Razorpay and Wallet gateways
* Wallet, LoyaltyX points and Returns integrations, plus a weekly summary email

Your subscriptions, customers and settings stay in place when you upgrade. Pro runs on top of this plugin, so nothing needs to be imported.

== External services ==

This plugin connects to the services below.

**1. PayPal REST API**

* What it is: The PayPal API, used for PayPal recurring payments.
* What it is used for: Saving the customer's PayPal account at checkout and charging it on renewal dates.
* When data is sent: Only when PayPal Payments is active and a customer subscribes with PayPal, and on each renewal of such a subscription. The plugin uses the credentials you connected in the PayPal Payments plugin.
* What data is sent: The order amount, currency, order number and the saved PayPal payment token.
* Endpoints: https://api-m.paypal.com and, in sandbox mode, https://api-m.sandbox.paypal.com
* Terms: https://www.paypal.com/us/legalhub/paypal/useragreement-full
* Privacy Policy: https://www.paypal.com/us/legalhub/paypal/privacy-full

**2. Stripe API**

* What it is: The Stripe API, used for card recurring payments.
* What it is used for: Charging the saved card on renewal dates.
* When data is sent: Only when the WooCommerce Stripe gateway is active and a renewal is due on a subscription paid by card. The request goes through the Stripe gateway plugin's own API client with your Stripe keys.
* What data is sent: The renewal amount, currency, order number, Stripe customer ID and saved payment method ID.
* Endpoint: https://api.stripe.com
* Terms: https://stripe.com/legal/ssa
* Privacy Policy: https://stripe.com/privacy

**3. DevDiggers extensions directory**

* What it is: A read only API on devdiggers.com that returns the public list of DevDiggers extensions.
* What it is used for: Showing available DevDiggers extensions on the Extensions admin page.
* When data is sent: Only when a logged in administrator opens the Extensions admin page. The response is cached for 24 hours.
* What data is sent: A standard outbound HTTP request only, meaning your server's IP address and a plugin user agent string. The page also loads each listed extension's image from devdiggers.com in the administrator's browser.
* Endpoint: https://devdiggers.com/wp-json/ddwcs/v1/plugins

**4. Newsletter subscription (optional)**

* What it is: A contact and newsletter endpoint on devdiggers.com.
* What it is used for: Adding your email address to the DevDiggers newsletter, only if you choose to subscribe.
* When data is sent: Only when an administrator submits the optional newsletter form in the plugin dashboard.
* What data is sent: The email address you enter and your site URL.
* Endpoint: https://devdiggers.com/?fluentcrm=1&route=contact

Services 3 and 4 are provided by DevDiggers. By using them you agree to the DevDiggers Terms and Conditions (https://devdiggers.com/terms-and-conditions/) and Privacy Policy (https://devdiggers.com/privacy-policy/).

**5. Gravatar (avatar images)**

* What it is: Gravatar, the avatar service operated by Automattic.
* What it is used for: WordPress core's `get_avatar_url()` shows the logged in administrator's avatar in the plugin dashboard header.
* When data is sent: Only when a logged in administrator opens the plugin dashboard and avatars are enabled under Settings > Discussion.
* What data is sent: A hash of the administrator's email address inside the image URL, plus the usual request data such as IP address and user agent.
* Endpoint: https://secure.gravatar.com/avatar/
* Terms of Service: https://automattic.com/tos/
* Privacy Policy: https://automattic.com/privacy/

This plugin contains no licence checks, no update checks and no telemetry.

== Source code and build tools ==

The compiled JavaScript and CSS ship together with their human readable source inside the plugin zip. The complete source code, including all build configuration, is also published in our public GitHub repository:

https://github.com/DevDiggers-Technologies/subscriptions-for-woocommerce

What is where:

* `src/` holds the plugin's own admin, frontend and block source. Its build files are `package.json`, `webpack.config.js` and `babel.config.js` in the plugin folder.
* `devdiggers-framework/src/` holds the source of the shared admin framework (`devdiggers-framework/assets/js` and `assets/css`). Its build files are `package.json`, `webpack.config.js` and `babel.config.js` in the `devdiggers-framework` folder.

To build the assets from source, run these in the plugin folder, then again in `devdiggers-framework`:

1. `npm install` to install the build dependencies listed in `package.json`.
2. `npm run build` to compile the production assets into `assets/js` and `assets/css`.

Two third party libraries used by the admin screens ship unmodified under the MIT licence inside `devdiggers-framework/assets/js/`: Chart.js (https://www.chartjs.org) and Select2 (https://select2.org).

== Installation ==

1. In your WordPress admin go to Plugins > Add New and search for "DevDiggers Subscriptions for WooCommerce".
2. Click Install Now, then Activate. WooCommerce must be active.
3. The setup wizard opens. Choose your defaults, or skip it and come back later from DevDiggers Plugins > Subscriptions.
4. Edit a product, tick Subscription in the Product data box and set the billing period and price.
5. For automatic renewals, activate WooCommerce Stripe Payment Gateway or WooCommerce PayPal Payments and allow saved payment methods.

== Frequently Asked Questions ==

= Is this free plugin limited in products, subscribers or renewals? =

No. You can sell as many subscription products to as many customers as you like, and there is no fee per transaction.

= Do I need a Stripe or PayPal account? =

For automatic renewals, yes. Use the official WooCommerce Stripe Payment Gateway or WooCommerce PayPal Payments plugin. Without them you can still sell subscriptions with manual renewals, where the customer pays an invoice link each period.

= How do I offer subscribe and save on a product? =

Edit the product, tick Subscription, choose "Subscribe & save" as the purchase option and set a discount. Customers then pick between a one-time purchase and the subscription on the product page.

= Can customers cancel their subscription themselves? =

Yes. Customers can cancel from My Account at any time, at the end of the paid period or right away, as you choose. Pausing subscriptions is part of the separate Pro plugin.

= What happens when a renewal payment fails? =

The customer gets an email with a link to update their card or pay the renewal now. The free version does not charge the card again on its own: a new card is charged as soon as the customer adds it. If the renewal is still unpaid when the grace period ends, the subscription goes on hold or is cancelled, whichever you chose. Automatic retries come with Pro.

= Does it work with the WooCommerce block checkout? =

Yes. Subscription products work with both the block checkout and the classic checkout.

= Does it work with variable products? =

Yes. Variations use the product's plan, or tick "Own subscription plan" on a variation to give it a different one.

= Does it support the German cancellation button (Kündigungsbutton)? =

Yes. The plugin creates a cancellation page with the `[ddwcsub_cancel_contract]` shortcode and can add a link to it in your footer.

= Can I offer a free trial? =

Yes. Set the trial length on the plan. With Stripe or PayPal the payment method is saved at checkout and the first charge happens when the trial ends.

= Can customers choose between monthly and yearly plans? =

Each product or variation sells on one plan, next to the one-time price if you like. To offer monthly and yearly on the same product, give each variation its own plan. Letting the customer pick from several plans on one product (up to 12) comes with Pro, and your plans carry over when you upgrade.

= Is it compatible with HPOS? =

Yes. The plugin supports WooCommerce High-Performance Order Storage.

= Will my subscriptions stay if I upgrade to Pro? =

Yes. Pro runs on top of the free plugin and uses the same data, so every subscription, customer and setting stays.

== Screenshots ==

1. Subscription dashboard with MRR, ARR, churn and the revenue chart.
2. Subscriptions list with filters and CSV export.
3. Subscription details screen with items, next payment date and notes.
4. Subscription plan settings on the product edit screen.
5. Subscribe & save options on the product page.
6. Subscriptions tab in My Account with address, payment method and cancel.
7. Configuration screen.
8. Setup wizard.

== Changelog ==

= 1.0.0 =
* Initial free release.

== Upgrade Notice ==

= 1.0.0 =
First release. After activating, run the setup wizard, then add a subscription plan to a product.
