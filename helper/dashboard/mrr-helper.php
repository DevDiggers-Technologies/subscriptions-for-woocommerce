<?php
/**
 * MRR event log: one row each time a subscription's monthly recurring revenue changes, so MRR at any past moment and
 * its movements (new, expansion, contraction, churn, reactivation) can be reported exactly.
 *
 * A subscription adds MRR while it is in a paying status (active, past_due, pending_cancel) and past any free trial.
 * Live changes are recorded from the subscription hooks (created, columns updated, status changed). Subscriptions
 * that existed before the log (or were imported) are rebuilt from their status log with today's price.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.1
 */

namespace DDWCSubscriptions\Helper\Dashboard;

use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_MRR_Helper' ) ) {
	/**
	 * MRR helper class
	 */
	class DDWCSUB_MRR_Helper {
		/**
		 * Statuses that pay.
		 *
		 * @var array
		 */
		const PAYING = [ 'active', 'past_due', 'pending_cancel' ];

		/**
		 * Statuses that end a subscription.
		 *
		 * @var array
		 */
		const ENDED = [ 'cancelled', 'expired' ];

		/**
		 * Option holding the last subscription ID rebuilt by the backfill (-1 when finished).
		 *
		 * @var string
		 */
		const BACKFILL_OPTION = 'ddwcsub_mrr_backfill';

		/**
		 * Columns record() and rebuild() read.
		 *
		 * @var string
		 */
		const COLUMNS = 'id, status, currency, billing_period, billing_interval, recurring_total, trial_end_gmt, start_gmt, created_gmt, cancelled_gmt, end_gmt';

		/**
		 * Event table.
		 *
		 * @return string
		 */
		public static function table() {
			global $wpdb;

			return $wpdb->prefix . 'ddwcsub_mrr_events';
		}

		/**
		 * Whether a subscription is still in its free trial at a moment.
		 *
		 * @param array $row Subscription row (trial_end_gmt).
		 * @param int   $ts Timestamp.
		 * @return bool
		 */
		public static function in_trial( $row, $ts ) {
			$trial_end = empty( $row['trial_end_gmt'] ) ? 0 : ddwcsub_ts( $row['trial_end_gmt'] );

			return $trial_end > $ts;
		}

		/**
		 * Monthly amount of a subscription's price (today's price and schedule), rounded to 4 decimals.
		 *
		 * @param array $row Subscription row.
		 * @return float
		 */
		public static function monthly( $row ) {
			return round( DDWCSUB_Schedule_Helper::monthly_amount( $row['recurring_total'], $row['billing_period'], $row['billing_interval'] ), 4 );
		}

		/**
		 * MRR a subscription adds now: its monthly amount when paying and past any trial, else 0.
		 *
		 * @param array    $row Subscription row.
		 * @param int|null $ts Timestamp (default now).
		 * @return float
		 */
		public static function row_mrr( $row, $ts = null ) {
			$ts = null === $ts ? ddwcsub_now() : $ts;

			if ( ! in_array( $row['status'], self::PAYING, true ) || self::in_trial( $row, $ts ) ) {
				return 0.0;
			}

			return self::monthly( $row );
		}

		/**
		 * Movement type of a change: new or reactivation from 0, churn to 0, expansion or contraction otherwise.
		 *
		 * @param float $before MRR before.
		 * @param float $after MRR after.
		 * @param bool  $paid_before Whether the subscription added MRR at some earlier point.
		 * @return string
		 */
		public static function classify( $before, $after, $paid_before ) {
			if ( $before <= 0 ) {
				return $paid_before ? 'reactivation' : 'new';
			}

			if ( $after <= 0 ) {
				return 'churn';
			}

			return $after > $before ? 'expansion' : 'contraction';
		}

		/**
		 * Why MRR went to 0 after a status change: the customer's cancel reason, or payment_failed, paused, expired.
		 *
		 * @param string $from Old status.
		 * @param string $to New status.
		 * @param string $reason Reason from the status change.
		 * @return string
		 */
		public static function churn_reason( $from, $to, $reason ) {
			if ( 'paused' === $to ) {
				return 'paused';
			}

			if ( 'payment_failed' === $reason || ( 'past_due' === $from && ! in_array( $to, self::PAYING, true ) ) || 'on_hold' === $to ) {
				return 'payment_failed';
			}

			if ( 'expired' === $to ) {
				return 'expired';
			}

			return (string) $reason;
		}

		/**
		 * Insert one event.
		 *
		 * @param int    $subscription_id Subscription ID.
		 * @param string $type Movement type.
		 * @param float  $before MRR before.
		 * @param float  $after MRR after.
		 * @param string $currency Currency.
		 * @param string $at UTC datetime.
		 * @param string $reason Churn reason.
		 * @return void
		 */
		protected function insert( $subscription_id, $type, $before, $after, $currency, $at, $reason = '' ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin table write.
			$wpdb->insert(
				self::table(),
				[
					'subscription_id' => absint( $subscription_id ),
					'type'            => $type,
					'mrr_before'      => $before,
					'mrr_after'       => $after,
					'currency'        => (string) $currency,
					'reason'          => substr( (string) $reason, 0, 40 ),
					'created_gmt'     => $at,
				],
				[ '%d', '%s', '%f', '%f', '%s', '%s', '%s' ]
			);
		}

		/**
		 * One subscription row.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return array|null
		 */
		protected function get_row( $subscription_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table, fixed columns.
			return $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::COLUMNS . " FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE id = %d", absint( $subscription_id ) ), ARRAY_A );
		}

		/**
		 * Record a change of one subscription's MRR now (no row when it did not change).
		 *
		 * @param int    $subscription_id Subscription ID.
		 * @param string $reason Churn reason, when it ends.
		 * @return void
		 */
		public function record( $subscription_id, $reason = '' ) {
			global $wpdb;

			$row = $this->get_row( $subscription_id );

			if ( ! $row ) {
				return;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table read, fixed table name.
			$last   = $wpdb->get_var( $wpdb->prepare( 'SELECT mrr_after FROM ' . self::table() . ' WHERE subscription_id = %d ORDER BY created_gmt DESC, id DESC LIMIT 1', $row['id'] ) );
			$before = null === $last ? 0.0 : (float) $last;
			$after  = self::row_mrr( $row );

			if ( abs( $after - $before ) < 0.005 ) {
				return;
			}

			$type = self::classify( $before, $after, null !== $last );

			$this->insert( $row['id'], $type, $before, $after, $row['currency'], ddwcsub_gmt(), 'churn' === $type ? $reason : '' );
		}

		/**
		 * Rebuild one subscription's events from its status log, start date and trial end, at today's price.
		 *
		 * A subscription created already ended (an import) counts as active from its start until it ended.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function rebuild( $subscription_id ) {
			global $wpdb;

			$subscription_id = absint( $subscription_id );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
			$wpdb->delete( self::table(), [ 'subscription_id' => $subscription_id ], [ '%d' ] );

			$row = $this->get_row( $subscription_id );

			if ( ! $row ) {
				return;
			}

			$statuses = ddwcsub_get_statuses();
			$start    = ddwcsub_ts( $row['start_gmt'] ? $row['start_gmt'] : $row['created_gmt'] );
			$ended    = max( ddwcsub_ts( $row['cancelled_gmt'] ), ddwcsub_ts( $row['end_gmt'] ) );
			$initial  = null;
			$points   = [];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table read.
			$logs = $wpdb->get_results( $wpdb->prepare( "SELECT data, created_gmt FROM {$wpdb->prefix}ddwcsub_log WHERE subscription_id = %d AND type = 'status' ORDER BY id ASC", $subscription_id ), ARRAY_A );

			foreach ( $logs as $log ) {
				$data = ddwcsub_decode( $log['data'] );
				$from = isset( $data['from'] ) ? (string) $data['from'] : '';
				$to   = isset( $data['to'] ) ? (string) $data['to'] : '';

				// Rows like "cancel_scheduled" note a request, not a status.
				if ( ! isset( $statuses[ $to ] ) ) {
					continue;
				}

				// The creation row: it sets the starting status. Created already ended means it ended later than it started.
				if ( '' === $from ) {
					if ( null === $initial ) {
						$initial = in_array( $to, self::ENDED, true ) ? 'active' : $to;
					}

					if ( in_array( $to, self::ENDED, true ) ) {
						$points[] = [ $ended ? $ended : ddwcsub_ts( $log['created_gmt'] ), $to, $from, '' ];
					}

					continue;
				}

				if ( null === $initial ) {
					$initial = $from;
				}

				$points[] = [ max( $start, ddwcsub_ts( $log['created_gmt'] ) ), $to, $from, isset( $data['reason'] ) ? (string) $data['reason'] : '' ];
			}

			if ( null === $initial ) {
				$initial = in_array( $row['status'], self::ENDED, true ) ? 'active' : $row['status'];

				if ( in_array( $row['status'], self::ENDED, true ) ) {
					$points[] = [ $ended ? $ended : ddwcsub_now(), $row['status'], 'active', '' ];
				}
			}

			$trial_end = empty( $row['trial_end_gmt'] ) ? 0 : ddwcsub_ts( $row['trial_end_gmt'] );

			// The end of a trial is a moment MRR can start, without a status change.
			if ( $trial_end > $start && $trial_end <= ddwcsub_now() ) {
				$points[] = [ $trial_end, null, null, '' ];
			}

			usort(
				$points,
				function ( $a, $b ) {
					return $a[0] <=> $b[0];
				}
			);

			$monthly = self::monthly( $row );
			$status  = $initial;
			$value   = function ( $status, $ts ) use ( $row, $monthly ) {
				return in_array( $status, self::PAYING, true ) && ! self::in_trial( $row, $ts ) ? $monthly : 0.0;
			};
			$current = $value( $status, $start );
			$paid    = $current > 0;

			if ( $paid ) {
				$this->insert( $subscription_id, 'new', 0.0, $current, $row['currency'], ddwcsub_gmt( $start ) );
			}

			foreach ( $points as $point ) {
				list( $ts, $to, $from, $reason ) = $point;

				if ( null !== $to ) {
					$status = $to;
				}

				$next = $value( $status, $ts );

				if ( abs( $next - $current ) < 0.005 ) {
					continue;
				}

				$type = self::classify( $current, $next, $paid );

				$this->insert( $subscription_id, $type, $current, $next, $row['currency'], ddwcsub_gmt( $ts ), 'churn' === $type ? self::churn_reason( (string) $from, (string) $to, $reason ) : '' );

				$current = $next;
				$paid    = $paid || $next > 0;
			}
		}

		/**
		 * Rebuild the next batch of subscriptions (oldest ID first). Returns true once every subscription is done.
		 *
		 * @param int $limit Subscriptions per batch.
		 * @return bool
		 */
		public function backfill( $limit = 200 ) {
			global $wpdb;

			$last = (int) get_option( self::BACKFILL_OPTION, 0 );

			if ( $last < 0 ) {
				return true;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table read.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE id > %d ORDER BY id ASC LIMIT %d", $last, absint( $limit ) ) );

			foreach ( $ids as $id ) {
				$this->rebuild( $id );
			}

			$done = count( $ids ) < $limit;

			update_option( self::BACKFILL_OPTION, $done ? -1 : (int) end( $ids ), false );

			return $done;
		}

		/**
		 * Whether every subscription that existed before the log has been rebuilt.
		 *
		 * @return bool
		 */
		public static function is_ready() {
			return (int) get_option( self::BACKFILL_OPTION, 0 ) < 0;
		}
	}
}
