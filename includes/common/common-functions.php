<?php
/**
 * Common callbacks: billing jobs, order routing, emails, payment tokens.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Common;

use DDWCSubscriptions\Helper\Checkout\DDWCSUB_Order_Helper;
use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_MRR_Helper;
use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_Revenue_Helper;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Scheduler_Helper;
use DDWCSubscriptions\Includes\Emails\DDWCSUB_Email;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Common_Functions' ) ) {
	/**
	 * Common functions class
	 */
	class DDWCSUB_Common_Functions {
		/**
		 * Configuration.
		 *
		 * @var array
		 */
		protected $ddwcsub_configuration;

		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			$this->ddwcsub_configuration = $ddwcsub_configuration;
		}

		/**
		 * Keep the recurring sweep scheduled (checked at most hourly).
		 *
		 * @return void
		 */
		public function ddwcsub_ensure_schedule() {
			if ( ! get_transient( 'ddwcsub_schedule_checked' ) ) {
				DDWCSUB_Scheduler_Helper::ensure_schedule();
				set_transient( 'ddwcsub_schedule_checked', 1, HOUR_IN_SECONDS );
			}
		}

		/**
		 * Sweep job.
		 *
		 * @return void
		 */
		public function ddwcsub_run_sweep() {
			( new DDWCSUB_Scheduler_Helper() )->sweep();
		}

		/**
		 * Renewal job.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function ddwcsub_run_renewal( $subscription_id ) {
			( new DDWCSUB_Renewal_Helper() )->process( absint( $subscription_id ) );
		}

		/**
		 * Retry job.
		 *
		 * @param int $renewal_id Renewal ID.
		 * @return void
		 */
		public function ddwcsub_run_retry( $renewal_id ) {
			( new DDWCSUB_Renewal_Helper() )->retry( absint( $renewal_id ) );
		}

		/**
		 * Classic checkout created the order.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_order_processed( $order_id ) {
			( new DDWCSUB_Order_Helper() )->create_from_order( wc_get_order( $order_id ) );
		}

		/**
		 * Block checkout created the order.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_store_api_order_processed( $order ) {
			( new DDWCSUB_Order_Helper() )->create_from_order( $order );
		}

		/**
		 * Any order paid.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_order_paid( $order_id ) {
			( new DDWCSUB_Order_Helper() )->on_order_paid( $order_id );
		}

		/**
		 * Any order canceled.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_order_cancelled( $order_id ) {
			( new DDWCSUB_Order_Helper() )->on_order_cancelled( $order_id );
		}

		/**
		 * Register every email type.
		 *
		 * @param array $emails Emails.
		 * @return array
		 */
		public function ddwcsub_register_emails( $emails ) {
			foreach ( array_keys( DDWCSUB_Email::get_types() ) as $type ) {
				$class = 'DDWCSubscriptions\\Includes\\Emails\\DDWCSUB_Email_' . $type;

				$emails[ 'DDWCSUB_Email_' . $type ] = class_exists( $class, false ) ? new $class( $type ) : new DDWCSUB_Email( $type );
			}

			return $emails;
		}

		/**
		 * A customer account is being deleted: its open subscriptions end now (no account, no cards, nobody to bill).
		 * The records stay for the store's books.
		 *
		 * @param int $user_id User ID.
		 * @return void
		 */
		public function ddwcsub_user_deleted( $user_id ) {
			$ids = ddwcsub_subscriptions()->query(
				[
					'customer_id' => $user_id,
					'status'      => [ 'pending', 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ],
					'per_page'    => 0,
					'ids_only'    => true,
				]
			);

			foreach ( $ids as $id ) {
				ddwcsub_subscriptions()->transition( $id, 'cancelled', __( 'The customer\'s account was deleted, so the subscription was canceled.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'channel' => 'admin' ] );
			}
		}

		/**
		 * A saved card was deleted: subscriptions using it fall back to pay links until a new method is chosen.
		 *
		 * @param int $token_id Token ID.
		 * @return void
		 */
		public function ddwcsub_token_deleted( $token_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our meta table.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ddwcsub_subscription_id FROM {$wpdb->prefix}ddwcsub_subscriptionmeta WHERE meta_key = '_payment_token_id' AND meta_value = %s", (string) absint( $token_id ) ) );

			foreach ( $ids as $id ) {
				ddwcsub_subscriptions()->update( $id, [ 'requires_manual' => 1 ] );
				delete_metadata( 'ddwcsub_subscription', $id, '_payment_token_id' );
				ddwcsub_log( $id, 'note', __( 'The saved card used by this subscription was deleted. Renewals use pay links until a new payment method is chosen.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}
		}

		/**
		 * Status emails that follow from transitions.
		 *
		 * @param \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription Subscription.
		 * @return void
		 */
		public function ddwcsub_expired_email( $subscription ) {
			ddwcsub_send_email( 'expired', $subscription );
		}

		/**
		 * Show linked subscriptions on the order screen and the customer's order view.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_order_subscriptions_notice( $order ) {
			$ids = ddwcsub_get_order_subscription_ids( $order );

			if ( ! $ids ) {
				return;
			}

			$links = [];

			foreach ( $ids as $id ) {
				$url     = is_admin() ? admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . $id ) : ddwcsub_account_url( $id );
				$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( ddwcsub_number( $id ) ) . '</a>';
			}

			echo '<p class="ddwcsub-order-subscriptions"><strong>' . esc_html( _n( 'Subscription:', 'Subscriptions:', count( $links ), 'devdiggers-subscriptions-for-woocommerce' ) ) . '</strong> ' . wp_kses_post( wp_sprintf( '%l', $links ) ) . '</p>';
		}

		/**
		 * Is a downloadable product in this order closed because its subscription ended?
		 *
		 * Only subscription items are checked (every item of a renewal or switch order, items with a plan in a first
		 * order); one-time purchases in the same order keep their downloads. A file stays open while a subscription
		 * of the order that contains the product is active, past due (payment being retried) or canceled but paid
		 * until its end date.
		 *
		 * @param int $order_id   Order ID.
		 * @param int $product_id Product or variation ID of the download.
		 * @return bool
		 */
		public function ddwcsub_download_locked( $order_id, $product_id ) {
			$order = wc_get_order( $order_id );
			$ids   = $order ? ddwcsub_get_order_subscription_ids( $order ) : [];

			if ( ! $ids ) {
				return false;
			}

			$governed = in_array( $order->get_meta( '_ddwcsub_order_type' ), [ 'renewal', 'prepaid', 'switch' ], true );

			foreach ( $order->get_items() as $item ) {
				if ( in_array( (int) $product_id, [ (int) $item->get_product_id(), (int) $item->get_variation_id() ], true ) && $item->get_meta( '_ddwcsub_plan' ) ) {
					$governed = true;
				}
			}

			if ( ! $governed ) {
				return false;
			}

			$open = (array) apply_filters( 'ddwcsub_download_access_statuses', [ 'active', 'past_due', 'pending_cancel' ] );

			foreach ( $ids as $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription || ! in_array( $subscription->get_status(), $open, true ) ) {
					continue;
				}

				foreach ( $subscription->get_items( 'line' ) as $line ) {
					if ( in_array( (int) $product_id, [ (int) $line['product_id'], (int) $line['variation_id'] ], true ) ) {
						return false;
					}
				}
			}

			return true;
		}

		/**
		 * My Account > Downloads: hide files of ended subscriptions, and show each file once (every renewal order
		 * grants it again). The copy that lasts longest wins.
		 *
		 * @param array $downloads Downloads.
		 * @return array
		 */
		public function ddwcsub_filter_customer_downloads( $downloads ) {
			$kept = [];

			foreach ( $downloads as $download ) {
				if ( $this->ddwcsub_download_locked( $download['order_id'], $download['product_id'] ) ) {
					continue;
				}

				$key = $download['product_id'] . '|' . $download['download_id'];

				if ( ! isset( $kept[ $key ] ) ) {
					$kept[ $key ] = $download;
					continue;
				}

				$expires = $download['access_expires'] ? strtotime( $download['access_expires'] ) : PHP_INT_MAX;
				$current = $kept[ $key ]['access_expires'] ? strtotime( $kept[ $key ]['access_expires'] ) : PHP_INT_MAX;

				if ( $expires > $current ) {
					$kept[ $key ] = $download;
				}
			}

			return array_values( $kept );
		}

		/**
		 * Stop the file itself (a saved link or an old email) once the subscription has ended.
		 *
		 * @param string $email       Email.
		 * @param string $order_key   Order key.
		 * @param int    $product_id  Product ID.
		 * @param int    $user_id     User ID.
		 * @param string $download_id Download ID.
		 * @param int    $order_id    Order ID.
		 * @return void
		 */
		public function ddwcsub_guard_download( $email, $order_key, $product_id, $user_id, $download_id, $order_id ) {
			if ( $this->ddwcsub_download_locked( $order_id, $product_id ) ) {
				wp_die(
					esc_html__( 'This download was part of a subscription that has ended. Renew or resubscribe to download it again.', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Download unavailable', 'devdiggers-subscriptions-for-woocommerce' ),
					[ 'response' => 403 ]
				);
			}
		}

		/**
		 * WooCommerce's generic customer order emails stay off for renewal orders that get one of ours instead, so
		 * customers get one clear email per renewal, as with WooCommerce Subscriptions: "processing" and "completed"
		 * become the renewal receipt (with the same order details), "unsuccessful" becomes the payment failed or
		 * confirm payment email. WooCommerce's email still goes out when ours is switched off.
		 *
		 * @param bool           $enabled Enabled.
		 * @param \WC_Order|null $order Order.
		 * @param \WC_Email|null $email WooCommerce email.
		 * @return bool
		 */
		public function ddwcsub_skip_order_email( $enabled, $order = null, $email = null ) {
			if ( ! $enabled || ! $order instanceof \WC_Order || ! in_array( $order->get_meta( '_ddwcsub_order_type' ), [ 'renewal', 'prepaid' ], true ) ) {
				return $enabled;
			}

			$emails = WC()->mailer()->get_emails();
			$on     = function ( $type ) use ( $emails ) {
				return isset( $emails[ 'DDWCSUB_Email_' . $type ] ) && $emails[ 'DDWCSUB_Email_' . $type ]->is_enabled();
			};

			if ( $email instanceof \WC_Email && 'customer_failed_order' === $email->id ) {
				return $on( 'payment_failed' ) || $on( 'payment_action_required' ) ? false : $enabled;
			}

			// Same rule as the receipt itself: paid renewals and prepaid shipments.
			$gets_receipt = (float) $order->get_total() > 0 || 'prepaid' === $order->get_meta( '_ddwcsub_order_type' );

			return $on( 'renewal_receipt' ) && $gets_receipt ? false : $enabled;
		}

		/**
		 * MRR log: rebuild a new subscription's events (imports start in the past, possibly already ended).
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function ddwcsub_mrr_rebuild( $subscription_id ) {
			( new DDWCSUB_MRR_Helper() )->rebuild( $subscription_id );
		}

		/**
		 * MRR log: record a change of price, schedule or trial.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function ddwcsub_mrr_record( $subscription_id ) {
			( new DDWCSUB_MRR_Helper() )->record( $subscription_id );
		}

		/**
		 * MRR log: record a status change, with why the subscription stopped paying.
		 *
		 * @param object $subscription Subscription (new state).
		 * @param string $from Old status.
		 * @param string $to New status.
		 * @param array  $context Context.
		 * @return void
		 */
		public function ddwcsub_mrr_status_changed( $subscription, $from, $to, $context = [] ) {
			$reason = isset( $context['reason'] ) ? (string) $context['reason'] : '';

			( new DDWCSUB_MRR_Helper() )->record( $subscription->get_id(), DDWCSUB_MRR_Helper::churn_reason( $from, $to, $reason ) );
		}

		/**
		 * MRR log: a deleted subscription leaves every report.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function ddwcsub_mrr_delete( $subscription_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
			$wpdb->delete( DDWCSUB_MRR_Helper::table(), [ 'subscription_id' => absint( $subscription_id ) ], [ '%d' ] );
		}

		/**
		 * MRR log: rebuild the next batch of existing subscriptions, then queue the next one.
		 *
		 * @return void
		 */
		public function ddwcsub_mrr_backfill() {
			if ( ! ( new DDWCSUB_MRR_Helper() )->backfill() && function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( 'ddwcsub_mrr_backfill', [], 'ddwcsub' );
			}
		}

		/**
		 * Revenue ledger: an order or one of its refunds was saved.
		 *
		 * @param \WC_Abstract_Order $order Order or refund.
		 * @return void
		 */
		public function ddwcsub_revenue_sync( $order ) {
			if ( $order instanceof \WC_Order_Refund ) {
				$order = wc_get_order( $order->get_parent_id() );
			}

			if ( DDWCSUB_Revenue_Helper::is_subscription_order( $order ) ) {
				( new DDWCSUB_Revenue_Helper() )->sync( $order );
			}
		}

		/**
		 * Revenue ledger: a refund was deleted.
		 *
		 * @param int $refund_id Refund ID.
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_revenue_refund_deleted( $refund_id, $order_id ) {
			$this->ddwcsub_revenue_sync( wc_get_order( $order_id ) );
		}

		/**
		 * Revenue ledger: an order was deleted or trashed.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_revenue_forget( $order_id ) {
			( new DDWCSUB_Revenue_Helper() )->forget( $order_id );
		}

		/**
		 * Revenue ledger: an order came back from the trash.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function ddwcsub_revenue_untrash( $order_id ) {
			$this->ddwcsub_revenue_sync( wc_get_order( $order_id ) );
		}

		/**
		 * Revenue ledger: sync the next batch of existing subscription orders, then queue the next one.
		 *
		 * @return void
		 */
		public function ddwcsub_revenue_backfill() {
			if ( ! ( new DDWCSUB_Revenue_Helper() )->backfill() && function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( 'ddwcsub_revenue_backfill', [], 'ddwcsub' );
			}
		}
	}
}
