# DevDiggers Subscriptions for WooCommerce

Sell WooCommerce subscriptions and subscribe & save products with Stripe and PayPal recurring payments, free trials, failed payment emails and customer self-service in My Account.

**Source:** [github.com/DevDiggers-Technologies/subscriptions-for-woocommerce](https://github.com/DevDiggers-Technologies/subscriptions-for-woocommerce)

**Live Demo:** [Pro](https://demo.devdiggers.com/woocommerce-subscriptions/)

| | |
|---|---|
| Plugin slug | `devdiggers-subscriptions-for-woocommerce` |
| Text domain | `devdiggers-subscriptions-for-woocommerce` |
| Prefix | `ddwcsub` |
| Version | 1.0.0 |
| Requires WordPress | 6.9+ (tested up to 7.2) |
| Requires WooCommerce | 9.0+ (tested up to 11.3) |
| Requires PHP | 7.4+ |
| HPOS | Compatible |
| License | GPLv3 or later |

## What it does

Any simple product or variation can be sold as a subscription, or as subscribe & save next to the one-time price. The customer pays at checkout, the card or PayPal account is saved, and on every renewal date the plugin charges it and creates a normal WooCommerce renewal order. Customers change their address or payment method and cancel from My Account. The store owner follows MRR, churn and upcoming renewals on the dashboard.

## Features

- **Plans:** one plan per product, and an own plan per variation if needed. Any interval, percent or fixed discount, free trial, sign-up fee, fixed length, renewal shipping mode, purchase limits. Coupons on the first payment or every renewal.
- **Payments:** Stripe (WooCommerce Stripe Gateway) and PayPal (PayPal Payments) automatic renewals, manual renewals with a pay link. Classic and block checkout. Consent checkbox.
- **Failed payments:** email with update-card and pay-now links, grace period, then on hold or cancel. No automatic re-charge.
- **My Account:** shipping address, payment method, resubscribe, cancel with a reasons survey.
- **Legal:** German cancellation page and footer link, EU withdrawal button, cancellation notices list, terms reminder and price change emails.
- **Emails:** 19 WooCommerce emails for customers and admins.
- **Dashboard:** MRR, ARR, active, new, churn, revenue and new vs churned charts, status mix, upcoming renewals, for the current month.
- **Admin:** subscriptions list with filters and CSV export, change price and next date, charge now, reactivate on hold, refunds, notes.
- **Other:** setup wizard, out of stock handling, downloadable products, privacy export and erase.

## Free vs Pro

| Feature | Free | Pro |
|---|:-:|:-:|
| Subscription and subscribe & save products | Yes | Yes |
| Plans per product | 1 (plus one per variation) | Up to 12, customer picks |
| Dashboard date range | Any range | Any range |
| Dashboard filter by product and currency | Yes | Yes |
| Compare any two periods, CSV export | No | Yes |
| Plan library and store-wide subscribe & save | No | Yes |
| Prepaid plans, renewal date sync | No | Yes |
| Gift and build-a-box subscriptions | No | Yes |
| Coupons for a set number of renewals | No | Yes |
| Stripe, PayPal and manual renewals | Yes | Yes |
| Square, Mollie, Razorpay and Wallet gateways | No | Yes |
| Address, payment method, cancel | Yes | Yes |
| Pause and resume | No | Yes |
| Admin: edit a subscription's products and quantities | No | Yes |
| Skip, reschedule, frequency, quantity, swap | No | Yes |
| Upgrade or downgrade with proration, one-time add-ons | No | Yes |
| Passwordless portal and one-click email buttons | No | Yes |
| Failed payment retry | Customer updates card or pays (charged right away) | Automatic retry schedules |
| Card expiring emails | No | Yes |
| Save offers, retention rules, A/B tests, win-back | No | Yes |
| German cancellation page, EU withdrawal | Yes | Yes |
| Dashboard (MRR, churn, new, revenue chart) | Yes | Yes |
| MRR movement, why subscriptions ended, recovered revenue | Yes | Yes |
| LTV, ARPS, multi-month forecast, renewal health, dashboard CSV | No | Yes |
| Cohorts, NRR, saves reports | No | Yes |
| Manual add and bulk actions | No | Yes |
| Migration from other subscription plugins | No | Yes |
| REST API, webhooks, MCP tools for subscriptions | No | Yes |
| Wallet, LoyaltyX and Returns integrations | No | Yes |

Pro is an add-on that requires this plugin. It uses the same tables and options, so upgrading keeps every subscription.

## Setup

1. Activate WooCommerce, then this plugin. The setup wizard opens the first time you open DevDiggers Plugins > Subscriptions.
2. Edit a product, tick **Subscription** and set the plan.
3. For automatic renewals, activate WooCommerce Stripe Gateway or WooCommerce PayPal Payments with saved payment methods on.

Settings live under **DevDiggers Plugins > Subscriptions > Configuration**: General, Subscribe & Save, Checkout, Renewals, Customer Actions, Cancellation, Failed Payments, Reminders & Legal, Emails, Shortcodes and Advanced.

## Shortcodes

| Shortcode | Use |
|---|---|
| `[ddwcsub_subscribe]` | Subscription options for a product outside the product page |
| `[ddwcsub_cancel_contract]` | German cancellation page (created on install) |

## Technical notes

- Custom tables hold subscriptions, items, the MRR event log and the revenue ledger. Created on activation with `dbDelta`.
- Renewals are scheduled with Action Scheduler (`ddwcsub_sweep`, `ddwcsub_process_renewal`).
- Payment adapters live in `includes/payments/adapters/` (Stripe, PayPal, manual).
- Templates in `templates/front/` can be overridden by copying them to `yourtheme/devdiggers-subscriptions/`.
- No REST routes, no licence or update checks, no telemetry.

## Build

```bash
npm install
npm run build
```

Sources are in `src/admin/` and `src/front/` (JS and LESS). Built files go to `assets/`.

## Support

- [Documentation](https://docs.devdiggers.com/woocommerce-subscriptions/)
- [Support forum](https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/)
- [Upgrade to Pro](https://devdiggers.com/product/woocommerce-subscriptions-plugin/)

## Changelog

### 1.0.0
- Initial free release.
