<?php
/**
 * Billing engine: claims a period exactly once, creates the renewal order, records the attempt, charges through
 * the payment adapter and runs dunning.
 *
 * Exactly-once rests on two database guarantees, not on timing:
 * 1. `UNIQUE (subscription_id, period_key)` on ddwcsub_renewals: a period can be claimed by one worker only.
 * 2. Compare-and-swap updates (`… WHERE status = 'claimed'` / `'failed'`): one worker moves a renewal to "charging".
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Renewal;

use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Charge_Result;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Renewal_Helper' ) ) {
	/**
	 * Renewal helper class
	 */
	class DDWCSUB_Renewal_Helper {
		/**
		 * Renewals table.
		 *
		 * @return string
		 */
		protected function table() {
			global $wpdb;

			return $wpdb->prefix . 'ddwcsub_renewals';
		}

		/**
		 * One renewal row.
		 *
		 * @param int $renewal_id Renewal ID.
		 * @return array|null
		 */
		public function get( $renewal_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state, never cached.
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_renewals WHERE id = %d", absint( $renewal_id ) ), ARRAY_A );
		}

		/**
		 * Renewal for an order.
		 *
		 * @param int $order_id Order ID.
		 * @return array|null
		 */
		public function get_by_order( $order_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state, never cached.
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_renewals WHERE order_id = %d ORDER BY id DESC LIMIT 1", absint( $order_id ) ), ARRAY_A );
		}

		/**
		 * Renewals of a subscription, newest first.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return array
		 */
		public function get_for_subscription( $subscription_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state, never cached.
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_renewals WHERE subscription_id = %d ORDER BY id DESC", absint( $subscription_id ) ), ARRAY_A );
		}

		/**
		 * Unpaid renewals (failed, waiting for authentication or for a manual payment).
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return array
		 */
		public function get_open( $subscription_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state, never cached.
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_renewals WHERE subscription_id = %d AND status IN ('failed','requires_action','manual','pending') ORDER BY id DESC", absint( $subscription_id ) ), ARRAY_A );
		}

		/**
		 * Update a renewal row.
		 *
		 * @param int   $renewal_id Renewal ID.
		 * @param array $data Columns.
		 * @param array $where_extra Extra WHERE (compare-and-swap).
		 * @return int Rows changed.
		 */
		protected function update( $renewal_id, $data, $where_extra = [] ) {
			global $wpdb;

			$data['updated_gmt'] = ddwcsub_gmt();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state write.
			return (int) $wpdb->update( $this->table(), $data, array_merge( [ 'id' => absint( $renewal_id ) ], $where_extra ) );
		}

		/**
		 * Process the due period of one subscription (Action Scheduler job `ddwcsub_process_renewal`).
		 *
		 * Safe to run twice, in parallel or days late: the period is claimed with a unique key before anything else.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return int Renewal ID handled (0 when nothing was due or another worker owns it).
		 */
		public function process( $subscription_id ) {
			$subscription = ddwcsub_get_subscription( $subscription_id );

			if ( ! $subscription || ! $subscription->has_status( 'active' ) ) {
				return 0;
			}

			$next = $subscription->get( 'next_payment_gmt' );

			if ( ! $next || ddwcsub_ts( $next ) > ddwcsub_now() ) {
				return 0;
			}

			// A scheduled end (minimum term served, fixed length) comes before any renewal on or after it.
			if ( $subscription->get( 'end_gmt' ) && ddwcsub_ts( $subscription->get( 'end_gmt' ) ) <= ddwcsub_ts( $next ) ) {
				return 0;
			}

			// Fixed-length plan already fully billed: it ends instead of renewing.
			if ( $subscription->get( 'max_renewals' ) > 0 && (int) $subscription->get( 'renewal_count' ) >= (int) $subscription->get( 'max_renewals' ) ) {
				ddwcsub_subscriptions()->transition( $subscription, 'expired', __( 'All payments of the plan are made. The subscription ended.', 'devdiggers-subscriptions-for-woocommerce' ) );
				return 0;
			}

			$renewal_id = $this->claim( $subscription );

			if ( ! $renewal_id ) {
				return 0;
			}

			$this->charge( $renewal_id );

			return $renewal_id;
		}

		/**
		 * Claim the due period: unique row first, then move the next date with compare-and-swap.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return int Renewal ID, 0 when already claimed.
		 */
		public function claim( DDWCSUB_Subscription $subscription ) {
			global $wpdb, $ddwcsub_configuration;

			$next   = $subscription->get( 'next_payment_gmt' );
			$anchor = absint( $subscription->get_meta( '_anchor_day' ) );

			if ( 'all' === $ddwcsub_configuration['catch_up'] ) {
				$due       = $next;
				$following = DDWCSUB_Schedule_Helper::add( $due, $subscription->get_period(), $subscription->get_interval(), $anchor );
				$missed    = 0;
			} else {
				list( $due, $following, $missed ) = DDWCSUB_Schedule_Helper::latest_due( $next, $subscription->get_period(), $subscription->get_interval(), $anchor, ddwcsub_now() );
			}

			$now = ddwcsub_gmt();

			/**
			 * Fires right before a period is claimed (the claim itself is atomic).
			 *
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param string               $due Period being claimed (UTC).
			 */
			do_action( 'ddwcsub_before_claim', $subscription, $due );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The unique key is the lock.
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}ddwcsub_renewals (subscription_id, period_key, status, created_gmt, updated_gmt) VALUES (%d, %s, 'claimed', %s, %s)", $subscription->get_id(), $due, $now, $now ) );

			if ( 1 !== (int) $inserted ) {
				return 0;
			}

			$renewal_id = (int) $wpdb->insert_id;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap on the next date.
			$moved = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}ddwcsub_subscriptions SET next_payment_gmt = %s, updated_gmt = %s WHERE id = %d AND next_payment_gmt = %s", $following, $now, $subscription->get_id(), $next ) );

			if ( 1 !== (int) $moved ) {
				// The date changed under us (admin or customer edit at the same moment): give the period back.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo our own claim.
				$wpdb->delete( $this->table(), [ 'id' => $renewal_id ], [ '%d' ] );
				return 0;
			}

			if ( $missed ) {
				ddwcsub_log(
					$subscription->get_id(),
					'charge',
					sprintf(
						/* translators: %d: number of missed periods */
						_n( 'The renewal ran late (site down or cron not running): %d missed period was not charged; only the latest period is charged.', 'The renewal ran late (site down or cron not running): %d missed periods were not charged; only the latest period is charged.', $missed, 'devdiggers-subscriptions-for-woocommerce' ),
						$missed
					),
					[ 'renewal_id' => $renewal_id ]
				);
			}

			return $renewal_id;
		}

		/**
		 * Create the order (once) and charge it. Used for the first attempt and for retries.
		 *
		 * @param int  $renewal_id Renewal ID.
		 * @param bool $is_retry Retry attempt.
		 * @return string Renewal status after the attempt.
		 */
		public function charge( $renewal_id, $is_retry = false ) {
			global $ddwcsub_configuration;

			$renewal = $this->get( $renewal_id );

			if ( ! $renewal ) {
				return '';
			}

			// Atomic move to "charging": the only worker that changes the row continues.
			$from = $is_retry ? 'failed' : 'claimed';

			if ( 1 !== $this->update(
				$renewal_id,
				[
					'status'   => 'charging',
					'attempts' => (int) $renewal['attempts'] + 1,
				],
				[ 'status' => $from ]
			) ) {
				return $renewal['status'];
			}

			$attempt      = (int) $renewal['attempts'] + 1;
			$subscription = ddwcsub_get_subscription( $renewal['subscription_id'] );

			if ( ! $subscription ) {
				$this->update( $renewal_id, [ 'status' => 'cancelled' ] );
				return 'cancelled';
			}

			$order = $renewal['order_id'] ? ddwcsub_store()->get_order( $renewal['order_id'] ) : false;

			if ( ! $order ) {
				$order = $this->create_order( $subscription, $renewal );

				if ( is_string( $order ) ) {
					return $order;
				}
			}

			if ( $order->is_paid() ) {
				$this->complete( $renewal_id, $order );
				return 'succeeded';
			}

			if ( in_array( $order->get_status(), [ 'failed', 'cancelled' ], true ) ) {
				$order->set_status( 'pending' );
				$order->save();
			}

			$amount = (float) $order->get_total();

			$this->update(
				$renewal_id,
				[
					'order_id' => $order->get_id(),
					'amount'   => wc_format_decimal( $amount ),
				]
			);

			// 100% coupons cost nothing to charge.
			if ( $amount <= 0 ) {
				ddwcsub_store()->payment_complete( $order );
				$this->complete( $renewal_id, $order );
				return 'succeeded';
			}

			// A copy of the store (staging, backup): never charge saved cards or email pay links from here.
			if ( ddwcsub_is_staging() ) {
				return $this->handle_result( $renewal_id, $subscription, $order, new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::PENDING, __( 'Not charged: this site is a staging copy of the store (Subscriptions > Dashboard explains how to turn charging on).', 'devdiggers-subscriptions-for-woocommerce' ), 'staging' ) );
			}

			$adapter = ddwcsub_payments()->get_for_subscription( $subscription );

			// India (RBI e-mandates): above the limit the customer must authenticate, so send a pay link instead.
			$india_limit = (float) $ddwcsub_configuration['india_mandate_limit'];

			if ( 'manual' !== $adapter->get_id() && 'INR' === $order->get_currency() && $india_limit > 0 && $amount > $india_limit ) {
				$result = new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::REQUIRES_ACTION, __( 'Above the RBI e-mandate limit: the customer pays and authenticates through the pay link.', 'devdiggers-subscriptions-for-woocommerce' ), 'mandate_limit_exceeded' );
			} else {
				ddwcsub_log(
					$subscription->get_id(),
					'charge',
					sprintf(
						/* translators: 1: attempt number, 2: amount, 3: payment method */
						__( 'Charge attempt %1$d: %2$s via %3$s.', 'devdiggers-subscriptions-for-woocommerce' ),
						$attempt,
						wp_strip_all_tags( wc_price( $amount, [ 'currency' => $order->get_currency() ] ) ),
						$adapter->get_id()
					),
					[
						'renewal_id' => $renewal_id,
						'amount'     => $amount,
						'data'       => [
							'attempt' => $attempt,
							'order'   => $order->get_id(),
							'adapter' => $adapter->get_id(),
						],
					]
				);

				/**
				 * Fires right before a renewal is charged.
				 *
				 * @param \WC_Order            $order Order.
				 * @param DDWCSUB_Subscription $subscription Subscription.
				 * @param int                  $attempt Attempt number.
				 */
				do_action( 'ddwcsub_before_charge', $order, $subscription, $attempt );

				$result = $adapter->charge( $order, $subscription, sprintf( 'ddwcsub-%d-%s-%d', $subscription->get_id(), gmdate( 'YmdHis', ddwcsub_ts( $renewal['period_key'] ) ), $attempt ) );

				/**
				 * Fires after a charge attempt.
				 *
				 * @param DDWCSUB_Charge_Result $result Result.
				 * @param \WC_Order             $order Order.
				 * @param DDWCSUB_Subscription  $subscription Subscription.
				 */
				do_action( 'ddwcsub_after_charge', $result, $order, $subscription );
			}

			return $this->handle_result( $renewal_id, $subscription, $order, $result );
		}

		/**
		 * Build the renewal order for a claimed period. Handles out-of-stock products.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $renewal Renewal row.
		 * @return \WC_Order|string Order, or the final renewal status when no order is made.
		 */
		protected function create_order( DDWCSUB_Subscription $subscription, $renewal ) {
			global $ddwcsub_configuration;

			if ( ! ddwcsub_store()->in_stock( $subscription ) && 'backorder' !== $ddwcsub_configuration['out_of_stock_action'] ) {
				$this->update( $renewal['id'], [ 'status' => 'skipped' ] );

				if ( 'pause' === $ddwcsub_configuration['out_of_stock_action'] ) {
					ddwcsub_subscriptions()->transition( $subscription, 'paused', __( 'Paused: a product is out of stock.', 'devdiggers-subscriptions-for-woocommerce' ) );
				} else {
					ddwcsub_log( $subscription->get_id(), 'charge', __( 'Renewal skipped: a product is out of stock. Nothing was charged.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'renewal_id' => $renewal['id'] ] );
				}

				ddwcsub_send_email( 'out_of_stock', $subscription );
				return 'skipped';
			}

			$order = ddwcsub_store()->create_order( $subscription, 'renewal', [ 'period_key' => $renewal['period_key'] ] );

			if ( is_wp_error( $order ) ) {
				$this->update( $renewal['id'], [ 'status' => 'review' ] );
				ddwcsub_log( $subscription->get_id(), 'charge', $order->get_error_message(), [ 'renewal_id' => $renewal['id'] ] );
				return 'review';
			}

			$this->apply_adjustments( $order, $subscription );

			$this->update( $renewal['id'], [ 'order_id' => $order->get_id() ] );

			ddwcsub_log(
				$subscription->get_id(),
				'charge',
				sprintf(
					/* translators: %s: order number */
					__( 'Renewal order #%s created.', 'devdiggers-subscriptions-for-woocommerce' ),
					$order->get_order_number()
				),
				[
					'renewal_id' => $renewal['id'],
					'data'       => [ 'order' => $order->get_id() ],
				]
			);

			/**
			 * Fires after a renewal order is created, before it is charged.
			 *
			 * @param \WC_Order            $order Order.
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 */
			do_action( 'ddwcsub_renewal_order_created', $order, $subscription );

			return $order;
		}

		/**
		 * Coupons that discount every renewal. Entries with a count of renewals left were set by Pro: kept as they
		 * are, not applied here.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return void
		 */
		protected function apply_adjustments( $order, DDWCSUB_Subscription $subscription ) {
			global $ddwcsub_configuration;

			$changed = false;

			foreach ( (array) $subscription->get_meta( '_coupons' ) as $code => $remaining ) {
				if ( (int) $remaining >= 0 ) {
					continue;
				}

				$applied = $order->apply_coupon( wc_format_coupon_code( $code ) );

				if ( is_wp_error( $applied ) ) {
					/* translators: 1: coupon code, 2: reason */
					ddwcsub_log( $subscription->get_id(), 'charge', sprintf( __( 'Coupon %1$s was not applied: %2$s', 'devdiggers-subscriptions-for-woocommerce' ), $code, $applied->get_error_message() ) );
				} else {
					$order->update_meta_data( '_ddwcsub_coupons_used', array_merge( (array) $order->get_meta( '_ddwcsub_coupons_used' ), [ $code ] ) );
					$changed = true;
				}
			}

			if ( $changed ) {
				$order->calculate_totals( 'yes' === $ddwcsub_configuration['recalculate_taxes'] );
			}

			$order->save();
		}

		/**
		 * Settle a renewal whose charge was pending (delayed debits such as Razorpay's RBI mandates): the adapter
		 * reports the final result once the gateway has one.
		 *
		 * @param int                   $renewal_id Renewal ID.
		 * @param DDWCSUB_Charge_Result $result Final result.
		 * @return string|false Renewal status, or false when it was not waiting.
		 */
		public function settle( $renewal_id, DDWCSUB_Charge_Result $result ) {
			$renewal = $this->get( $renewal_id );

			if ( ! $renewal || 'pending' !== $renewal['status'] ) {
				return false;
			}

			$order        = wc_get_order( $renewal['order_id'] );
			$subscription = ddwcsub_get_subscription( $renewal['subscription_id'] );

			if ( ! $order || ! $subscription ) {
				return false;
			}

			return $this->handle_result( $renewal_id, $subscription, $order, $result );
		}

		/**
		 * Act on a charge result.
		 *
		 * @param int                   $renewal_id Renewal ID.
		 * @param DDWCSUB_Subscription  $subscription Subscription.
		 * @param \WC_Order             $order Order.
		 * @param DDWCSUB_Charge_Result $result Result.
		 * @return string Renewal status.
		 */
		protected function handle_result( $renewal_id, DDWCSUB_Subscription $subscription, $order, DDWCSUB_Charge_Result $result ) {
			if ( $result->is_success() ) {
				ddwcsub_store()->payment_complete( $order, $result->transaction_id );
				$this->complete( $renewal_id, $order );
				return 'succeeded';
			}

			if ( DDWCSUB_Charge_Result::PENDING === $result->status ) {
				// Processing (webhook will finish it) or no answer at all (a person checks: never guess with money).
				$status = 'processing' === $result->decline_code ? 'pending' : 'review';

				$this->update(
					$renewal_id,
					[
						'status'       => $status,
						'decline_code' => sanitize_key( $result->decline_code ),
					]
				);
				ddwcsub_log( $subscription->get_id(), 'charge', $result->message, [ 'renewal_id' => $renewal_id ] );

				return $status;
			}

			$renewal = $this->get( $renewal_id );
			$type    = 'soft';
			$status  = 'failed';
			$retry   = null;

			switch ( $result->status ) {
				case DDWCSUB_Charge_Result::MANUAL:
					$type   = 'manual';
					$status = 'manual';
					break;
				case DDWCSUB_Charge_Result::REQUIRES_ACTION:
					$type   = 'auth';
					$status = 'requires_action';
					break;
				case DDWCSUB_Charge_Result::HARD_DECLINE:
					$type = 'hard';
					break;
				default:
					$retry = $this->next_retry( $renewal );
			}

			$this->update(
				$renewal_id,
				[
					'status'         => $status,
					'decline_code'   => sanitize_key( $result->decline_code ),
					'decline_type'   => $type,
					'next_retry_gmt' => $retry,
				]
			);

			if ( 'manual' !== $type ) {
				$order->update_status( 'failed', $result->message ? $result->message : __( 'Renewal payment failed.', 'devdiggers-subscriptions-for-woocommerce' ) );

				ddwcsub_log(
					$subscription->get_id(),
					'charge',
					sprintf(
						/* translators: 1: decline code, 2: gateway message */
						__( 'Payment failed (%1$s). %2$s', 'devdiggers-subscriptions-for-woocommerce' ),
						$result->decline_code ? $result->decline_code : $type,
						$result->message
					),
					[
						'renewal_id' => $renewal_id,
						'amount'     => (float) $order->get_total(),
						'data'       => [
							'decline_code' => $result->decline_code,
							'decline_type' => $type,
							'next_retry'   => $retry,
						],
					]
				);
			}

			ddwcsub_subscriptions()->transition( $subscription, 'past_due', 'manual' === $type ? __( 'Renewal invoice sent. Waiting for the customer to pay.', 'devdiggers-subscriptions-for-woocommerce' ) : '' );

			$email = [
				'manual' => 'renewal_invoice',
				'auth'   => 'payment_action_required',
			];

			ddwcsub_send_email(
				isset( $email[ $type ] ) ? $email[ $type ] : 'payment_failed',
				$subscription,
				[
					'order'      => $order,
					'next_retry' => $retry,
					'hard'       => 'hard' === $type,
				]
			);

			if ( 'manual' !== $type && 1 === (int) $renewal['attempts'] ) {
				ddwcsub_send_email( 'admin_payment_failed', $subscription, [ 'order' => $order ] );
			}

			// A soft decline on the last retry ends dunning now; others wait out the grace period.
			if ( 'soft' === $type && null === $retry ) {
				$this->exhaust( $renewal_id );
			}

			/**
			 * Fires after a renewal payment did not go through.
			 *
			 * @param DDWCSUB_Subscription  $subscription Subscription.
			 * @param \WC_Order             $order Order.
			 * @param DDWCSUB_Charge_Result $result Result.
			 */
			do_action( 'ddwcsub_renewal_payment_failed', $subscription, $order, $result );

			return $status;
		}

		/**
		 * Next retry time: one retry, three days after the first failure, or null when it was used.
		 *
		 * @param array $renewal Renewal row (attempts already counted).
		 * @return string|null
		 */
		public function next_retry( $renewal ) {
			if ( (int) $renewal['attempts'] > 1 ) {
				return null;
			}

			return ddwcsub_gmt( ddwcsub_ts( $renewal['created_gmt'] ) + 3 * DAY_IN_SECONDS );
		}

		/**
		 * Retry a failed renewal (Action Scheduler job `ddwcsub_retry_renewal`). Only one worker wins the row.
		 *
		 * @param int $renewal_id Renewal ID.
		 * @return string Status.
		 */
		public function retry( $renewal_id ) {
			$renewal = $this->get( $renewal_id );

			if ( ! $renewal || 'failed' !== $renewal['status'] || empty( $renewal['next_retry_gmt'] ) || ddwcsub_ts( $renewal['next_retry_gmt'] ) > ddwcsub_now() ) {
				return $renewal ? $renewal['status'] : '';
			}

			return $this->charge( $renewal_id, true );
		}

		/**
		 * A renewal was paid: by our charge, by the customer on the pay link, or by a gateway webhook.
		 * Idempotent: only the first call does the work.
		 *
		 * @param int       $renewal_id Renewal ID.
		 * @param \WC_Order $order Paid order.
		 * @return bool
		 */
		public function complete( $renewal_id, $order ) {
			$renewal = $this->get( $renewal_id );

			if ( ! $renewal || 'succeeded' === $renewal['status'] ) {
				return false;
			}

			$recovered = in_array( $renewal['status'], [ 'failed', 'requires_action', 'review', 'unpaid' ], true ) || (int) $renewal['attempts'] > 1 ? 1 : 0;
			$extra     = [];

			// A hold on a staging copy was never a decline: not a recovery, and no reason left on the row.
			if ( isset( $renewal['decline_code'] ) && 'staging' === $renewal['decline_code'] ) {
				$recovered             = 0;
				$extra['decline_code'] = '';
			}

			if ( 1 !== $this->update(
				$renewal_id,
				array_merge(
					[
						'status'         => 'succeeded',
						'recovered'      => $recovered,
						'next_retry_gmt' => null,
						'order_id'       => $order->get_id(),
						'amount'         => wc_format_decimal( $order->get_total() ),
					],
					$extra
				),
				[ 'status' => $renewal['status'] ]
			) ) {
				return false;
			}

			$subscription = ddwcsub_get_subscription( $renewal['subscription_id'] );

			if ( ! $subscription ) {
				return false;
			}

			$data = [
				'renewal_count'    => (int) $subscription->get( 'renewal_count' ) + 1,
				'last_payment_gmt' => ddwcsub_gmt(),
			];

			// Fixed length: the last payment is made, the subscription ends when this paid period runs out.
			if ( $subscription->get( 'max_renewals' ) > 0 && $data['renewal_count'] >= (int) $subscription->get( 'max_renewals' ) ) {
				$data['end_gmt']          = $subscription->get( 'next_payment_gmt' );
				$data['next_payment_gmt'] = null;
			}

			ddwcsub_subscriptions()->update( $subscription->get_id(), $data );
			$subscription->update_meta( '_paid_total', (float) $order->get_total() );


			// The customer paid with a new card on the pay link: renew with it from now on.
			$adapter = ddwcsub_payments()->get_for_gateway( $order->get_payment_method() );

			if ( $adapter && ( $order->get_payment_method() !== $subscription->get_payment_method() || $order->get_meta( '_stripe_source_id' ) !== $subscription->get_meta( '_payment_method_id' ) ) && $order->get_customer_id() ) {
				if ( $adapter->capture_payment_method( $order, $subscription ) ) {
					ddwcsub_log( $subscription->get_id(), 'note', __( 'Payment method updated from the paid renewal.', 'devdiggers-subscriptions-for-woocommerce' ) );
				}
			}

			if ( $subscription->has_status( [ 'past_due', 'on_hold' ] ) ) {
				ddwcsub_subscriptions()->transition( $subscription, 'active', $recovered ? __( 'Payment recovered. Subscription active again.', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'Renewal paid. Subscription active again.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_log(
				$subscription->get_id(),
				'charge',
				sprintf(
					/* translators: 1: amount, 2: order number */
					__( 'Renewal paid: %1$s (order #%2$s).', 'devdiggers-subscriptions-for-woocommerce' ),
					wp_strip_all_tags( wc_price( $order->get_total(), [ 'currency' => $order->get_currency() ] ) ),
					$order->get_order_number()
				),
				[
					'renewal_id' => $renewal_id,
					'amount'     => (float) $order->get_total(),
					'data'       => [
						'order'     => $order->get_id(),
						'recovered' => $recovered,
						'paid'      => true,
					],
				]
			);

			$subscription = ddwcsub_get_subscription( $subscription->get_id() );

			/**
			 * Fires after a renewal is paid, before the receipt is sent (so what integrations update, such as a
			 * license's new expiry date, is in the receipt).
			 *
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param \WC_Order            $order Order.
			 * @param bool                 $recovered Paid after a failure.
			 */
			do_action( 'ddwcsub_renewal_paid', $subscription, $order, (bool) $recovered );

			if ( (float) $order->get_total() > 0 ) {
				ddwcsub_send_email( 'renewal_receipt', ddwcsub_get_subscription( $subscription->get_id() ), [ 'order' => $order ] );
			}

			return true;
		}

		/**
		 * Dunning is over and the renewal is unpaid: on hold or cancel (setting).
		 *
		 * @param int $renewal_id Renewal ID.
		 * @return void
		 */
		public function exhaust( $renewal_id ) {
			global $ddwcsub_configuration;

			$renewal = $this->get( $renewal_id );

			if ( ! $renewal || ! in_array( $renewal['status'], [ 'failed', 'requires_action', 'manual' ], true ) ) {
				return;
			}

			if ( 1 !== $this->update(
				$renewal_id,
				[
					'status'         => 'unpaid',
					'next_retry_gmt' => null,
				],
				[ 'status' => $renewal['status'] ]
			) ) {
				return;
			}

			$subscription = ddwcsub_get_subscription( $renewal['subscription_id'] );

			if ( ! $subscription ) {
				return;
			}

			if ( 'cancel' === $ddwcsub_configuration['after_dunning'] ) {
				$order = $renewal['order_id'] ? wc_get_order( $renewal['order_id'] ) : false;

				if ( $order && ! $order->is_paid() ) {
					$order->update_status( 'cancelled', __( 'Subscription canceled after unpaid renewal.', 'devdiggers-subscriptions-for-woocommerce' ) );
				}

				ddwcsub_subscriptions()->transition( $subscription, 'cancelled', __( 'Canceled: the renewal stayed unpaid after every retry and the grace period.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'reason' => 'payment_failed' ] );
			} else {
				ddwcsub_subscriptions()->transition( $subscription, 'on_hold', __( 'On hold: the renewal stayed unpaid after every retry and the grace period. Paying the renewal order reactivates it.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}
		}

		/**
		 * New payment method during dunning: retry the open renewal on the next sweep.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function retry_after_method_change( $subscription_id ) {
			foreach ( $this->get_open( $subscription_id ) as $renewal ) {
				if ( in_array( $renewal['status'], [ 'failed', 'requires_action', 'manual' ], true ) ) {
					$this->update(
						$renewal['id'],
						[
							'status'         => 'failed',
							'next_retry_gmt' => ddwcsub_gmt(),
						],
						[ 'status' => $renewal['status'] ]
					);
				}
			}
		}

		/**
		 * Renew now (customer or admin): bring the next payment forward to now and process it.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return int Renewal ID.
		 */
		public function renew_now( DDWCSUB_Subscription $subscription ) {
			if ( ! $subscription->has_status( 'active' ) || ! $subscription->get( 'next_payment_gmt' ) ) {
				return 0;
			}

			// A double submit must not charge twice: one renew now per 10 minutes, and the date is claimed atomically.
			if ( (int) $subscription->get_meta( '_renew_now_at' ) > ddwcsub_now() - 10 * MINUTE_IN_SECONDS ) {
				return 0;
			}
			$subscription->update_meta( '_renew_now_at', ddwcsub_now() );

			// The schedule restarts from today: the next date after this payment is one period from now.
			if ( ! ddwcsub_subscriptions()->update_if( $subscription->get_id(), [ 'next_payment_gmt' => ddwcsub_gmt() ], [ 'next_payment_gmt' => $subscription->get( 'next_payment_gmt' ) ] ) ) {
				return 0;
			}

			return $this->process( $subscription->get_id() );
		}
	}
}
