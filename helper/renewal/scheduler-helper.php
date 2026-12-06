<?php
/**
 * The sweeper: one recurring Action Scheduler job finds everything that is due. A lost or failed action is simply
 * found again on the next sweep, so renewals cannot silently stop.
 *
 * Built for stores with millions of subscriptions: each kind of work pages through everything due in (date, ID)
 * order on an index, until nothing is left or the sweep's time budget (20 seconds) is spent. The renewal and retry
 * queues remember where they stopped, so a backlog (the first of the month) is worked through across sweeps instead of
 * re-reading the same rows, and a row that stays due (a failed step) never blocks the ones behind it.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.2
 */

namespace DDWCSubscriptions\Helper\Renewal;

use DDWCSubscriptions\Helper\Checkout\DDWCSUB_Cart_Helper;
use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Scheduler_Helper' ) ) {
	/**
	 * Scheduler helper class
	 */
	class DDWCSUB_Scheduler_Helper {
		/**
		 * Rows handled per kind per sweep.
		 *
		 * @var int
		 */
		protected $batch = 100;

		/**
		 * When this sweep stops starting new pages (microtime), 0 = no limit.
		 *
		 * @var float
		 */
		protected $deadline = 0;

		/**
		 * Engine.
		 *
		 * @var DDWCSUB_Renewal_Helper
		 */
		protected $renewals;

		/**
		 * Construct
		 */
		public function __construct() {
			$this->renewals = new DDWCSUB_Renewal_Helper();
			$this->batch    = (int) apply_filters( 'ddwcsub_sweep_batch_size', 100 );
		}

		/**
		 * Make sure the recurring sweep exists (every 5 minutes).
		 *
		 * @return void
		 */
		public static function ensure_schedule() {
			if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( 'ddwcsub_sweep', [], 'ddwcsub' ) ) {
				as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, 'ddwcsub_sweep', [], 'ddwcsub', true );
			}
		}

		/**
		 * One sweep.
		 *
		 * @param bool $sync Process in this request (CLI, tests) instead of queueing one job per subscription.
		 * @return array Counts per kind.
		 */
		public function sweep( $sync = false ) {
			/**
			 * Seconds one sweep may spend before it leaves the rest for the next one (every 5 minutes).
			 *
			 * @param int $seconds Seconds.
			 */
			$this->deadline = microtime( true ) + max( 1, (int) apply_filters( 'ddwcsub_sweep_time_limit', 20 ) );

			// A cron request has not loaded WC_Email yet; the reminder emails extend it.
			WC()->mailer();

			// State changes that affect what is charged run before the charges.
			$counts = [
				'prices'    => $this->apply_price_changes(),
				'ended'     => $this->end_periods(),
				'resumed'   => $this->resume_paused(),
				'renewals'  => $this->queue_due_renewals( $sync ),
				'retries'   => $this->queue_retries( $sync ),
				'exhausted' => $this->expire_grace_periods(),
				'review'    => $this->flag_stale_charges(),
				'reminders' => $this->send_reminders(),
			];

			/**
			 * Fires after each sweep.
			 *
			 * @param array $counts Counts.
			 */
			do_action( 'ddwcsub_after_sweep', $counts );

			return $counts;
		}

		/**
		 * Whether the sweep's time budget is spent.
		 *
		 * @return bool
		 */
		protected function out_of_time() {
			return $this->deadline && microtime( true ) >= $this->deadline;
		}

		/**
		 * Page through due rows in ( sort column, ID ) order, handing each page to $handle, until none are left or the
		 * time budget is spent. Each page starts after the last row of the one before, so rows a handler leaves due are
		 * passed once per sweep, not looped on. With $cursor the position is kept between sweeps (and cleared at the
		 * end, so the next sweep starts over and finds rows still due, like a renewal still waiting in the queue).
		 *
		 * @param string   $sql "SELECT … AS sort_key, … AS id FROM … WHERE …" (no ORDER BY / LIMIT; values prepared).
		 * @param array    $values Values.
		 * @param string   $column Sort column as written in the WHERE clause (trusted).
		 * @param string   $id_column ID column as written in the WHERE clause (trusted).
		 * @param callable $handle Receives a page of rows, returns how many it handled.
		 * @param string   $cursor Option keeping the position between sweeps ('' = start over every sweep).
		 * @return int Rows handled.
		 */
		protected function drain( $sql, $values, $column, $id_column, $handle, $cursor = '' ) {
			global $wpdb;

			$saved = $cursor ? get_option( $cursor ) : '';
			$last  = is_array( $saved ) ? $saved[0] : null;
			$id    = is_array( $saved ) ? (int) $saved[1] : 0;
			$count = 0;

			do {
				$keyset = null === $last ? '' : " AND ( {$column} > %s OR ( {$column} = %s AND {$id_column} > %d ) )";
				$args   = array_merge( $values, null === $last ? [] : [ $last, $last, $id ], [ $this->batch ] );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed SQL and column names from this class, values prepared.
				$page = $wpdb->get_results( $wpdb->prepare( "{$sql}{$keyset} ORDER BY {$column} ASC, {$id_column} ASC LIMIT %d", $args ), ARRAY_A );

				if ( $page ) {
					$count += (int) $handle( $page );
					$tail   = end( $page );
					$last   = $tail['sort_key'];
					$id     = (int) $tail['id'];
				}

				$more = count( $page ) === $this->batch;
			} while ( $more && ! $this->out_of_time() );

			if ( $cursor ) {
				update_option( $cursor, $more ? [ $last, $id ] : '', false );
			}

			return $count;
		}

		/**
		 * Active subscriptions whose next payment is due.
		 *
		 * @param bool $sync Process now.
		 * @return int
		 */
		protected function queue_due_renewals( $sync ) {
			global $wpdb;

			return $this->drain(
				"SELECT id, next_payment_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE status = 'active' AND next_payment_gmt IS NOT NULL AND next_payment_gmt <= %s",
				[ ddwcsub_gmt() ],
				'next_payment_gmt',
				'id',
				function ( $rows ) use ( $sync ) {
					/**
					 * Subscriptions this sweep renews (e.g. limit to a segment, or to test data in a test run).
					 *
					 * @param int[] $ids Subscription IDs due now (one page).
					 */
					$ids = (array) apply_filters( 'ddwcsub_due_renewal_ids', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );

					foreach ( $ids as $id ) {
						if ( $sync ) {
							$this->renewals->process( $id );
						} else {
							as_enqueue_async_action( 'ddwcsub_process_renewal', [ (int) $id ], 'ddwcsub', true );
						}
					}

					return count( $ids );
				},
				'ddwcsub_sweep_cursor_renewals'
			);
		}

		/**
		 * Failed renewals whose retry time came.
		 *
		 * @param bool $sync Process now.
		 * @return int
		 */
		protected function queue_retries( $sync ) {
			global $wpdb;

			return $this->drain(
				"SELECT id, next_retry_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_renewals WHERE status = 'failed' AND next_retry_gmt IS NOT NULL AND next_retry_gmt <= %s",
				[ ddwcsub_gmt() ],
				'next_retry_gmt',
				'id',
				function ( $rows ) use ( $sync ) {
					/**
					 * Failed renewals this sweep retries.
					 *
					 * @param int[] $ids Renewal IDs whose retry time came (one page).
					 */
					$ids = (array) apply_filters( 'ddwcsub_due_retry_ids', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );

					foreach ( $ids as $id ) {
						if ( $sync ) {
							$this->renewals->retry( $id );
						} else {
							as_enqueue_async_action( 'ddwcsub_retry_renewal', [ (int) $id ], 'ddwcsub', true );
						}
					}

					return count( $ids );
				},
				'ddwcsub_sweep_cursor_retries'
			);
		}

		/**
		 * Unpaid renewals with no retry left, past the grace period.
		 *
		 * @return int
		 */
		protected function expire_grace_periods() {
			global $wpdb, $ddwcsub_configuration;

			$cutoff = ddwcsub_gmt( ddwcsub_now() - max( 0, (int) $ddwcsub_configuration['grace_days'] ) * DAY_IN_SECONDS );

			return $this->drain(
				"SELECT id, created_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_renewals WHERE status IN ('failed','requires_action','manual') AND next_retry_gmt IS NULL AND created_gmt <= %s",
				[ $cutoff ],
				'created_gmt',
				'id',
				function ( $rows ) {
					foreach ( $rows as $row ) {
						$this->renewals->exhaust( $row['id'] );
					}

					return count( $rows );
				}
			);
		}

		/**
		 * A worker died while charging: never retry blindly. A person checks the gateway first.
		 *
		 * @return int
		 */
		protected function flag_stale_charges() {
			global $wpdb;

			$charging = ddwcsub_gmt( ddwcsub_now() - HOUR_IN_SECONDS );
			$pending  = ddwcsub_gmt( ddwcsub_now() - 7 * DAY_IN_SECONDS );

			return $this->drain(
				"SELECT id, subscription_id, status, updated_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_renewals WHERE ( ( status = 'charging' AND updated_gmt <= %s ) OR ( status IN ('pending','claimed') AND updated_gmt <= %s ) )",
				[ $charging, $pending ],
				'updated_gmt',
				'id',
				[ $this, 'flag_for_review' ]
			);
		}

		/**
		 * Hold a page of stale charges for review.
		 *
		 * @param array $rows Rows: id, subscription_id, status.
		 * @return int
		 */
		protected function flag_for_review( $rows ) {
			global $wpdb;

			foreach ( $rows as $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap.
				if ( 1 === (int) $wpdb->update(
					$wpdb->prefix . 'ddwcsub_renewals',
					[ 'status' => 'review' ],
					[
						'id'     => $row['id'],
						'status' => $row['status'],
					]
				) ) {
					ddwcsub_log( $row['subscription_id'], 'charge', __( 'A charge did not finish. It is held for review: check the gateway dashboard, then mark it paid or retry it from the subscription screen.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'renewal_id' => $row['id'] ] );
					ddwcsub_send_email( 'admin_review', ddwcsub_get_subscription( $row['subscription_id'] ) );
				}
			}

			return count( $rows );
		}

		/**
		 * Pending cancellations reach the end of the paid period; fixed-length plans run out.
		 *
		 * @return int
		 */
		protected function end_periods() {
			global $wpdb;

			return $this->drain(
				"SELECT id, status, end_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE status IN ('pending_cancel','active') AND end_gmt IS NOT NULL AND end_gmt <= %s",
				[ ddwcsub_gmt() ],
				'end_gmt',
				'id',
				function ( $rows ) {
					foreach ( $rows as $row ) {
						if ( 'pending_cancel' === $row['status'] || ddwcsub_get_subscription( $row['id'] )->get_meta( '_cancel_requested' ) ) {
							ddwcsub_subscriptions()->transition( $row['id'], 'cancelled', __( 'The paid period ended. Subscription canceled as requested.', 'devdiggers-subscriptions-for-woocommerce' ) );
						} else {
							ddwcsub_subscriptions()->transition( $row['id'], 'expired', __( 'All payments of the plan are made and the last period ended.', 'devdiggers-subscriptions-for-woocommerce' ) );
						}
					}

					return count( $rows );
				}
			);
		}

		/**
		 * Paused subscriptions whose resume date came.
		 *
		 * @return int
		 */
		protected function resume_paused() {
			global $wpdb;

			return $this->drain(
				"SELECT id, paused_until_gmt AS sort_key FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE status = 'paused' AND paused_until_gmt IS NOT NULL AND paused_until_gmt <= %s",
				[ ddwcsub_gmt() ],
				'paused_until_gmt',
				'id',
				function ( $rows ) {
					foreach ( $rows as $row ) {
						ddwcsub_actions()->resume( ddwcsub_get_subscription( $row['id'] ), [ 'channel' => 'system' ] );
					}

					return count( $rows );
				}
			);
		}

		/**
		 * Price changes announced earlier take effect.
		 *
		 * @return int
		 */
		protected function apply_price_changes() {
			global $wpdb;

			return $this->drain(
				"SELECT meta_id AS id, ddwcsub_subscription_id, meta_value AS sort_key FROM {$wpdb->prefix}ddwcsub_subscriptionmeta WHERE meta_key = '_price_change_from' AND meta_value <= %s",
				[ ddwcsub_gmt() ],
				'meta_value',
				'meta_id',
				function ( $rows ) {
					foreach ( $rows as $row ) {
						ddwcsub_actions()->apply_price_change( (int) $row['ddwcsub_subscription_id'] );
					}

					return count( $rows );
				}
			);
		}

		/**
		 * Renewal, trial and contract reminders. Each is sent once per date it is about.
		 *
		 * @return int Emails sent.
		 */
		protected function send_reminders() {
			global $ddwcsub_configuration;

			$sent  = 0;
			$now   = ddwcsub_now();
			$trial = 's.trial_end_gmt IS NOT NULL AND s.trial_end_gmt = s.next_payment_gmt AND s.renewal_count = 0';
			$year  = "( s.billing_period = 'year' OR ( s.billing_period = 'month' AND s.billing_interval >= 12 ) OR ( s.billing_period = 'week' AND s.billing_interval >= 52 ) OR ( s.billing_period = 'day' AND s.billing_interval >= 365 ) )";

			/*
			 * Each reminder has its own window and its own "done for this renewal date" mark, so a store with thousands
			 * of renewals a day still reaches every one on time: handled rows drop out of the next query.
			 */
			$days = absint( $ddwcsub_configuration['trial_reminder_days'] );

			// Trial ending (Visa: at least 7 days before the first paid charge, with an online cancel link).
			foreach ( $days ? $this->due_unmarked( $days, '_trial_reminded', $trial ) : [] as $subscription ) {
				if ( $this->out_of_time() ) {
					break;
				}

				$subscription->update_meta( '_trial_reminded', $subscription->get( 'next_payment_gmt' ) );
				ddwcsub_send_email( 'trial_ending', $subscription );
				++$sent;
			}

			// Renewal reminder: yearly plans get the longer notice; plans shorter than the minimum get none.
			$min = absint( $ddwcsub_configuration['renewal_reminder_min_days'] );

			foreach ( [
				absint( $ddwcsub_configuration['renewal_reminder_days'] ) => "NOT {$year}",
				absint( $ddwcsub_configuration['yearly_reminder_days'] )  => $year,
			] as $notice => $kind ) {
				foreach ( $notice ? $this->due_unmarked( $notice, '_renewal_reminded', "NOT ( {$trial} ) AND {$kind}" ) : [] as $subscription ) {
					if ( $this->out_of_time() ) {
						break;
					}

					$subscription->update_meta( '_renewal_reminded', $subscription->get( 'next_payment_gmt' ) );

					if ( DDWCSUB_Schedule_Helper::period_days( $subscription->get_period(), $subscription->get_interval() ) >= $min ) {
						ddwcsub_send_email( 'renewal_reminder', $subscription );
						++$sent;
					}
				}
			}

			$this->send_contract_reminders( $sent );

			return $sent;
		}

		/**
		 * Active subscriptions renewing within $days that do not yet carry $mark for their next payment date.
		 *
		 * @param int    $days Window in days.
		 * @param string $mark Meta key holding the renewal date already handled.
		 * @param string $where Extra condition on `s` (fixed SQL, no input).
		 * @return \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription[]
		 */
		protected function due_unmarked( $days, $mark, $where = '1=1' ) {
			global $wpdb;

			$now = ddwcsub_now();

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is fixed SQL from this class; values prepared.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT s.id FROM {$wpdb->prefix}ddwcsub_subscriptions s LEFT JOIN {$wpdb->prefix}ddwcsub_subscriptionmeta m ON m.ddwcsub_subscription_id = s.id AND m.meta_key = %s WHERE s.status = 'active' AND s.next_payment_gmt > %s AND s.next_payment_gmt <= %s AND ( m.meta_value IS NULL OR m.meta_value <> s.next_payment_gmt ) AND {$where} ORDER BY s.next_payment_gmt ASC LIMIT %d",
					$mark,
					ddwcsub_gmt( $now ),
					ddwcsub_gmt( $now + $days * DAY_IN_SECONDS ),
					$this->batch * 5
				)
			);
			// phpcs:enable

			return array_filter( array_map( 'ddwcsub_get_subscription', $ids ) );
		}

		/**
		 * Contract reminder (California annual notice, UK 6-monthly notice): frequency, amount, how to cancel.
		 *
		 * @param int $sent Emails sent so far (by reference).
		 * @return void
		 */
		protected function send_contract_reminders( &$sent ) {
			global $wpdb, $ddwcsub_configuration;

			$now = ddwcsub_now();

			// Contract reminder (California annual notice, UK 6-monthly notice): frequency, amount, how to cancel.
			$months = absint( $ddwcsub_configuration['contract_reminder_months'] );

			if ( 'yes' === $ddwcsub_configuration['annual_reminder'] && $months ) {
				$before = ddwcsub_gmt( $now - $months * 30 * DAY_IN_SECONDS );

				$every = $months * 30 * DAY_IN_SECONDS;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded scan.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.id, s.start_gmt, m.meta_value AS reminded FROM {$wpdb->prefix}ddwcsub_subscriptions s LEFT JOIN {$wpdb->prefix}ddwcsub_subscriptionmeta m ON m.ddwcsub_subscription_id = s.id AND m.meta_key = '_contract_reminded' WHERE s.status IN ('active','paused') AND s.start_gmt <= %s AND ( m.meta_value IS NULL OR m.meta_value <= %s ) LIMIT %d", $before, $before, 200 ), ARRAY_A );

				foreach ( $rows as $row ) {
					$subscription = ddwcsub_get_subscription( $row['id'] );

					if ( ! $subscription ) {
						continue;
					}

					// Never reminded and long past a reminder date (imported from another plugin, or the reminder was
					// switched on later): record the last reminder date as done instead of emailing everyone at once.
					// Each customer then gets the next one on their own date, so the emails spread out.
					if ( null === $row['reminded'] ) {
						$start = ddwcsub_ts( $row['start_gmt'] );
						$due   = $start + (int) floor( ( $now - $start ) / $every ) * $every;

						if ( $now - $due > 7 * DAY_IN_SECONDS ) {
							$subscription->update_meta( '_contract_reminded', ddwcsub_gmt( $due ) );
							continue;
						}
					}

					$subscription->update_meta( '_contract_reminded', ddwcsub_gmt( $now ) );
					ddwcsub_send_email( 'contract_reminder', $subscription );
					++$sent;
				}
			}
		}
	}
}
