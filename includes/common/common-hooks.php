<?php
/**
 * Common hooks: the billing engine, order routing, emails and privacy.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Common;

use DDWCSubscriptions\Includes\Integrations\DDWCSUB_Privacy;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Common_Hooks' ) ) {
	/**
	 * Common hooks class
	 */
	class DDWCSUB_Common_Hooks extends DDWCSUB_Common_Functions {
		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			parent::__construct( $ddwcsub_configuration );

			// Billing engine.
			add_action( 'init', [ $this, 'ddwcsub_ensure_schedule' ], 20 );
			add_action( 'ddwcsub_sweep', [ $this, 'ddwcsub_run_sweep' ] );
			add_action( 'ddwcsub_process_renewal', [ $this, 'ddwcsub_run_renewal' ] );
			add_action( 'ddwcsub_retry_renewal', [ $this, 'ddwcsub_run_retry' ] );

			// Orders: create on checkout, start/renew on payment, stop on cancel.
			add_action( 'woocommerce_checkout_order_processed', [ $this, 'ddwcsub_order_processed' ] );
			add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'ddwcsub_store_api_order_processed' ] );
			add_action( 'woocommerce_payment_complete', [ $this, 'ddwcsub_order_paid' ] );
			add_action( 'woocommerce_order_status_processing', [ $this, 'ddwcsub_order_paid' ] );
			add_action( 'woocommerce_order_status_completed', [ $this, 'ddwcsub_order_paid' ] );
			add_action( 'woocommerce_order_status_cancelled', [ $this, 'ddwcsub_order_cancelled' ] );
			add_action( 'woocommerce_order_status_refunded', [ $this, 'ddwcsub_order_cancelled' ] );
			add_action( 'woocommerce_payment_token_deleted', [ $this, 'ddwcsub_token_deleted' ] );
			add_action( 'delete_user', [ $this, 'ddwcsub_user_deleted' ] );
			add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'ddwcsub_order_subscriptions_notice' ] );
			add_action( 'woocommerce_order_details_before_order_table', [ $this, 'ddwcsub_order_subscriptions_notice' ] );

			// Subscription events.
			add_action( 'ddwcsub_status_expired', [ $this, 'ddwcsub_expired_email' ] );

			// MRR event log for reports.
			add_action( 'ddwcsub_subscription_created', [ $this, 'ddwcsub_mrr_rebuild' ] );
			add_action( 'ddwcsub_subscription_updated', [ $this, 'ddwcsub_mrr_record' ] );
			add_action( 'ddwcsub_status_changed', [ $this, 'ddwcsub_mrr_status_changed' ], 10, 4 );
			add_action( 'ddwcsub_subscription_deleted', [ $this, 'ddwcsub_mrr_delete' ] );
			add_action( 'ddwcsub_mrr_backfill', [ $this, 'ddwcsub_mrr_backfill' ] );

			// Revenue ledger for reports: kept in step with every save of a subscription order or its refunds.
			add_action( 'woocommerce_after_order_object_save', [ $this, 'ddwcsub_revenue_sync' ] );
			add_action( 'woocommerce_after_order_refund_object_save', [ $this, 'ddwcsub_revenue_sync' ] );
			add_action( 'woocommerce_refund_deleted', [ $this, 'ddwcsub_revenue_refund_deleted' ], 10, 2 );
			add_action( 'woocommerce_delete_order', [ $this, 'ddwcsub_revenue_forget' ] );
			add_action( 'woocommerce_trash_order', [ $this, 'ddwcsub_revenue_forget' ] );
			add_action( 'woocommerce_untrash_order', [ $this, 'ddwcsub_revenue_untrash' ] );
			add_action( 'ddwcsub_revenue_backfill', [ $this, 'ddwcsub_revenue_backfill' ] );

			// Downloadable products: access lasts as long as the subscription, one row per file in My Account.
			add_filter( 'woocommerce_customer_available_downloads', [ $this, 'ddwcsub_filter_customer_downloads' ] );
			add_action( 'woocommerce_download_product', [ $this, 'ddwcsub_guard_download' ], 10, 6 );

			// Emails. Renewal orders get our receipt instead of WooCommerce's generic order emails.
			add_filter( 'woocommerce_email_classes', [ $this, 'ddwcsub_register_emails' ] );
			add_filter( 'woocommerce_email_enabled_customer_processing_order', [ $this, 'ddwcsub_skip_order_email' ], 10, 3 );
			add_filter( 'woocommerce_email_enabled_customer_completed_order', [ $this, 'ddwcsub_skip_order_email' ], 10, 3 );
			add_filter( 'woocommerce_email_enabled_customer_failed_order', [ $this, 'ddwcsub_skip_order_email' ], 10, 3 );

			// Gateways save cards for subscription checkouts and renewal payments.
			ddwcsub_payments()->prepare_checkout();

			// Privacy: personal data export and erase.
			DDWCSUB_Privacy::init();
		}
	}
}
