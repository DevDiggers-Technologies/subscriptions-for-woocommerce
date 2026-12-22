<?php
/**
 * Dashboard helper: subscription analytics (MRR, churn, new, status mix, upcoming renewals, revenue charts).
 *
 * Every method takes plain arguments (UTC "Y-m-d H:i:s" strings, day counts, subscription IDs) and never reads the
 * request, so the same numbers feed the screen and the tests. "Now" is always ddwcsub_now().
 * Paying subscriptions are those in active, past_due or pending_cancel, past any free trial.
 *
 * Built for stores with millions of subscriptions and orders: every figure is an indexed SQL aggregate (or a stream
 * of the rows in the date range), so memory never grows with the store. Revenue comes from the revenue ledger,
 * MRR at past moments from the MRR event log, time series are summed per UTC slot in SQL and put into store-local
 * days in PHP (exact in every time zone, daylight saving included).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.2
 */

namespace DDWCSubscriptions\Helper\Dashboard;

use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;
use DevDiggers\Framework\Includes\DDFW_Dashboard_Data;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Dashboard_Helper' ) ) {
	/**
	 * Dashboard helper class
	 */
	class DDWCSUB_Dashboard_Helper {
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
		 * Rows read per query when a result is streamed.
		 *
		 * @var int
		 */
		const CHUNK = 5000;

		/**
		 * Per-request cache.
		 *
		 * @var array
		 */
		protected $cache = [];

		/**
		 * Segment every query is narrowed to: one currency and/or one product (the dashboard filters).
		 *
		 * @var array
		 */
		protected $segment = [
			'currency' => '',
			'product'  => 0,
		];

		// -------------------------------------------------------------------------------------------------------------
		// SQL plumbing.

		/**
		 * Run a prepared query (values may be empty).
		 *
		 * @param string $sql SQL with placeholders.
		 * @param array  $values Values.
		 * @return array Rows.
		 */
		protected function results( $sql, $values = [] ) {
			global $wpdb;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Report queries on our tables: identifiers are fixed, values prepared.
			return (array) ( $values ? $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ) );
			// phpcs:enable
		}

		/**
		 * One value of a prepared query.
		 *
		 * @param string $sql SQL with placeholders.
		 * @param array  $values Values.
		 * @return string|null
		 */
		protected function value( $sql, $values = [] ) {
			global $wpdb;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Report queries on our tables: identifiers are fixed, values prepared.
			return $values ? $wpdb->get_var( $wpdb->prepare( $sql, $values ) ) : $wpdb->get_var( $sql );
			// phpcs:enable
		}

		/**
		 * Stream a query in chunks ordered by ( $column, id ), so the rows of a busy range never sit in memory at once.
		 * The index on $column keeps every chunk a range scan.
		 *
		 * @param string $sql "SELECT … FROM table WHERE …" selecting `id` and $column (no ORDER BY / LIMIT).
		 * @param array  $values Values.
		 * @param string $column Ordered column ('id' for ID order).
		 * @return \Generator Chunks of rows.
		 */
		protected function chunks( $sql, $values, $column = 'id' ) {
			$last = null;
			$id   = 0;

			do {
				if ( 'id' === $column ) {
					$rows = $this->results( "{$sql} AND id > %d ORDER BY id LIMIT " . self::CHUNK, array_merge( $values, [ $id ] ) );
				} elseif ( null === $last ) {
					$rows = $this->results( "{$sql} ORDER BY {$column}, id LIMIT " . self::CHUNK, $values );
				} else {
					$rows = $this->results( "{$sql} AND ( {$column} > %s OR ( {$column} = %s AND id > %d ) ) ORDER BY {$column}, id LIMIT " . self::CHUNK, array_merge( $values, [ $last, $last, $id ] ) );
				}

				$full = count( $rows ) === self::CHUNK;

				if ( $rows ) {
					$tail = end( $rows );
					$last = 'id' === $column ? null : $tail[ $column ];
					$id   = (int) $tail['id'];

					yield $rows;
				}
			} while ( $full );
		}

		/**
		 * SQL "AND column IN (…)" for an ID filter (tests and small lists only).
		 *
		 * @param array  $ids Subscription IDs (empty = all).
		 * @param string $column Trusted column name.
		 * @return array [ sql, values ]
		 */
		protected function ids_where( $ids, $column ) {
			$ids = array_filter( array_map( 'absint', (array) $ids ) );

			if ( ! $ids ) {
				return [ '', [] ];
			}

			return [ " AND {$column} IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_values( $ids ) ];
		}

		/**
		 * SQL that narrows a subscription ID column to the ID filter and the segment (currency, product).
		 *
		 * @param string $column Trusted column holding a subscription ID ("s.id", "subscription_id" …).
		 * @param array  $ids Subscription IDs (empty = all).
		 * @param string $currency_column Trusted currency column on the same row, '' to look it up.
		 * @param string $product_column Trusted product column on the same row (the revenue ledger's per-product split),
		 *                               '' to match subscriptions that hold the product.
		 * @return array [ sql starting with " AND", values ]
		 */
		protected function scope( $column, $ids = [], $currency_column = '', $product_column = '' ) {
			global $wpdb;

			list( $sql, $values ) = $this->ids_where( $ids, $column );

			if ( $this->segment['currency'] ) {
				$sql     .= $currency_column ? " AND {$currency_column} = %s" : " AND EXISTS ( SELECT 1 FROM {$wpdb->prefix}ddwcsub_subscriptions sc WHERE sc.id = {$column} AND sc.currency = %s )";
				$values[] = $this->segment['currency'];
			}

			if ( $this->segment['product'] && $product_column ) {
				$sql     .= " AND {$product_column} = %d";
				$values[] = $this->segment['product'];
			} elseif ( $this->segment['product'] ) {
				$sql     .= " AND EXISTS ( SELECT 1 FROM {$wpdb->prefix}ddwcsub_subscription_items si WHERE si.subscription_id = {$column} AND si.type = 'line' AND ( si.product_id = %d OR si.variation_id = %d ) )";
				$values[] = $this->segment['product'];
				$values[] = $this->segment['product'];
			}

			return [ $sql, $values ];
		}

		/**
		 * SQL for the monthly amount of a subscription row (monthly_amount()), unrounded.
		 *
		 * @param string $alias Subscriptions table alias.
		 * @return string
		 */
		protected function monthly_sql( $alias = 's' ) {
			return "( {$alias}.recurring_total * 30.4375 / ( CASE {$alias}.billing_period WHEN 'day' THEN 1 WHEN 'week' THEN 7 WHEN 'year' THEN 365.25 ELSE 30.4375 END * GREATEST( 1, {$alias}.billing_interval ) ) )";
		}

		/**
		 * SQL for "paying now": a paying status and past any free trial. One %s: now (UTC).
		 *
		 * @param string $alias Subscriptions table alias.
		 * @return string
		 */
		protected function paying_sql( $alias = 's' ) {
			return "{$alias}.status IN ('active','past_due','pending_cancel') AND ( {$alias}.trial_end_gmt IS NULL OR {$alias}.trial_end_gmt <= %s )";
		}

		/**
		 * Approximate "paying at a moment" from a subscription's dates: started, not ended yet, past any trial. Four %s
		 * placeholders, all the moment (UTC). Used only while the MRR event log is being filled in.
		 *
		 * @param string $alias Subscriptions table alias.
		 * @return string
		 */
		protected function paying_at_sql( $alias = 's' ) {
			return "COALESCE( {$alias}.start_gmt, {$alias}.created_gmt ) <= %s AND ( {$alias}.cancelled_gmt IS NULL OR {$alias}.cancelled_gmt > %s ) AND ( {$alias}.trial_end_gmt IS NULL OR {$alias}.trial_end_gmt <= %s ) AND ( {$alias}.status IN ('active','past_due','pending_cancel') OR ( {$alias}.status IN ('cancelled','expired') AND COALESCE( {$alias}.cancelled_gmt, {$alias}.end_gmt ) > %s ) )";
		}

		/**
		 * Size of the UTC slots time series are summed in: an hour, or 15 minutes in zones with a :30 or :45 offset, so
		 * every store-local midnight falls on a slot edge.
		 *
		 * @return int Seconds.
		 */
		protected function slot_size() {
			$offset = wp_timezone()->getOffset( new \DateTime( '@' . ddwcsub_now() ) );

			return $offset % HOUR_IN_SECONDS ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS;
		}

		/**
		 * SQL for the UTC slot number of a datetime column (slot × slot_size() = timestamp of the slot start).
		 *
		 * @param string $column Trusted column.
		 * @return string
		 */
		protected function slot_sql( $column ) {
			// SQLite (WordPress Playground, the wordpress.org Live Preview) has no TIMESTAMPDIFF; its UNIX_TIMESTAMP reads UTC.
			if ( defined( 'SQLITE_DB_DROPIN_VERSION' ) ) {
				return "FLOOR( UNIX_TIMESTAMP( {$column} ) / " . $this->slot_size() . ' )';
			}

			return "FLOOR( TIMESTAMPDIFF( SECOND, '1970-01-01 00:00:00', {$column} ) / " . $this->slot_size() . ' )';
		}

		/**
		 * The store's UTC offset now, in seconds (upcoming renewals group by store-local day with it).
		 *
		 * @return int
		 */
		protected function offset() {
			return wp_timezone()->getOffset( new \DateTime( '@' . ddwcsub_now() ) );
		}

		/**
		 * LIKE pattern for a JSON key/value pair in a log's data column.
		 *
		 * @param string $key Key.
		 * @param string $value Value ('' = the value starts with nothing in particular).
		 * @return string
		 */
		protected function json_like( $key, $value ) {
			global $wpdb;

			return '%' . $wpdb->esc_like( '"' . $key . '":"' . $value ) . '%';
		}

		// -------------------------------------------------------------------------------------------------------------
		// Building blocks.

		/**
		 * A value from a 10 minute cache, computed by $callback when missing. Only values that took more than a second
		 * are cached, so a small store always sees fresh numbers and a big one does not run heavy queries on every view.
		 *
		 * @param string   $key Transient key.
		 * @param callable $callback Computes the value.
		 * @return mixed
		 */
		public function remember( $key, $callback ) {
			$cached = get_transient( $key );

			if ( false !== $cached ) {
				return $cached;
			}

			$start = microtime( true );
			$value = $callback();

			if ( microtime( true ) - $start > 1 ) {
				set_transient( $key, $value, 10 * MINUTE_IN_SECONDS );
			}

			return $value;
		}

		/**
		 * Whether the store has any subscription.
		 *
		 * @return bool
		 */
		public function has_subscriptions() {
			global $wpdb;

			return (bool) $this->value( "SELECT 1 FROM {$wpdb->prefix}ddwcsub_subscriptions LIMIT 1" );
		}

		/**
		 * Net revenue of an order: total minus tax, minus what was refunded of it (without tax).
		 *
		 * @param \WC_Order $order Order.
		 * @return float
		 */
		public static function order_net( $order ) {
			$refunded = (float) $order->get_total_refunded() - (float) $order->get_total_tax_refunded();

			return (float) $order->get_total() - (float) $order->get_total_tax() - $refunded;
		}

		/**
		 * MRR = Σ monthly_amount( recurring_total, period, interval ) of paying subscriptions (active, past_due,
		 * pending_cancel, past any trial). Weekly $10 counts 10 × 30.4375 / 7, yearly $120 counts 120 × 30.4375 / 365.25.
		 *
		 * With $at, MRR comes from the MRR event log (exact since the log started: price changes and switches
		 * included): the sum of every change up to $at. Until the log is filled in, it is approximated from the dates.
		 *
		 * @param string|null $at UTC datetime; null = now.
		 * @param array       $ids Limit to these subscription IDs (tests, segments).
		 * @return float
		 */
		public function get_mrr( $at = null, $ids = [] ) {
			global $wpdb;

			if ( null !== $at && DDWCSUB_MRR_Helper::is_ready() ) {
				list( $where, $values ) = $this->scope( 'e.subscription_id', $ids, 'e.currency' );

				return (float) $this->value( 'SELECT SUM( e.mrr_after - e.mrr_before ) FROM ' . DDWCSUB_MRR_Helper::table() . " e WHERE e.created_gmt <= %s{$where}", array_merge( [ $at ], $values ) );
			}

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			if ( null === $at ) {
				return (float) $this->value( 'SELECT SUM( ' . $this->monthly_sql() . " ) FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE " . $this->paying_sql() . $where, array_merge( [ ddwcsub_gmt() ], $values ) );
			}

			return (float) $this->value( 'SELECT SUM( ' . $this->monthly_sql() . " ) FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE " . $this->paying_at_sql() . $where, array_merge( [ $at, $at, $at, $at ], $values ) );
		}

		/**
		 * Active subscribers = number of paying subscriptions, now or at $at (from the MRR event log: every change from
		 * 0 adds one, every change to 0 takes one away).
		 *
		 * @param string|null $at UTC datetime; null = now.
		 * @param array       $ids Limit to these subscription IDs (tests, segments).
		 * @return int
		 */
		public function get_paying_count( $at = null, $ids = [] ) {
			global $wpdb;

			if ( null !== $at && DDWCSUB_MRR_Helper::is_ready() ) {
				list( $where, $values ) = $this->scope( 'e.subscription_id', $ids, 'e.currency' );

				return (int) $this->value( 'SELECT SUM( ( e.mrr_after > 0 ) - ( e.mrr_before > 0 ) ) FROM ' . DDWCSUB_MRR_Helper::table() . " e WHERE e.created_gmt <= %s{$where}", array_merge( [ $at ], $values ) );
			}

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			if ( null === $at ) {
				return (int) $this->value( "SELECT COUNT(*) FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE " . $this->paying_sql() . $where, array_merge( [ ddwcsub_gmt() ], $values ) );
			}

			return (int) $this->value( "SELECT COUNT(*) FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE " . $this->paying_at_sql() . $where, array_merge( [ $at, $at, $at, $at ], $values ) );
		}

		/**
		 * Subscriptions per status now.
		 *
		 * @param array $ids Limit to these subscription IDs (tests, segments).
		 * @return array Status => count.
		 */
		protected function status_counts( $ids = [] ) {
			global $wpdb;

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			return array_map( 'intval', array_column( $this->results( "SELECT s.status, COUNT(*) AS n FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE 1=1{$where} GROUP BY s.status", $values ), 'n', 'status' ) );
		}

		/**
		 * New = subscriptions whose start_gmt is in [from, to].
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return int
		 */
		public function get_new_count( $from, $to, $ids = [] ) {
			global $wpdb;

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			return (int) $this->value( "SELECT COUNT(*) FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE s.start_gmt BETWEEN %s AND %s{$where}", array_merge( [ $from, $to ], $values ) );
		}

		/**
		 * Churned subscriptions: status log rows with data.to in (cancelled, expired) created in [from, to], each
		 * subscription counted once. Returns subscription ID => timestamp of its first such row in the range.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return array
		 */
		protected function churn_events( $from, $to, $ids = [] ) {
			global $wpdb;

			$key = 'churn' . $from . $to . implode( ',', (array) $ids ) . wp_json_encode( $this->segment );

			if ( isset( $this->cache[ $key ] ) ) {
				return $this->cache[ $key ];
			}

			list( $where, $values ) = $this->scope( 'subscription_id', $ids );

			$events = [];
			$sql    = "SELECT id, subscription_id, data, created_gmt FROM {$wpdb->prefix}ddwcsub_log WHERE type = 'status' AND created_gmt BETWEEN %s AND %s AND ( data LIKE %s OR data LIKE %s ){$where}";

			foreach ( $this->chunks( $sql, array_merge( [ $from, $to, $this->json_like( 'to', 'cancelled' ), $this->json_like( 'to', 'expired' ) ], $values ), 'created_gmt' ) as $rows ) {
				foreach ( $rows as $row ) {
					$data = ddwcsub_decode( $row['data'] );
					$id   = (int) $row['subscription_id'];

					if ( ! isset( $events[ $id ] ) && isset( $data['to'] ) && in_array( $data['to'], self::ENDED, true ) ) {
						$events[ $id ] = ddwcsub_ts( $row['created_gmt'] );
					}
				}
			}

			$this->cache[ $key ] = $events;

			return $events;
		}

		/**
		 * Churned = status log rows with data.to in (cancelled, expired) created in [from, to], each subscription once.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return int
		 */
		public function get_churned_count( $from, $to, $ids = [] ) {
			return count( $this->churn_events( $from, $to, $ids ) );
		}

		/**
		 * Churn rate (%) = churned in [from, to] / (subscriptions paying at `from` + subscriptions started in the range)
		 * × 100: the share of everyone who could have churned in the range, so it stays at or below 100% on long ranges
		 * of a growing store. Null when nobody could have churned.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return float|null
		 */
		public function get_churn_rate( $from, $to, $ids = [] ) {
			$base = $this->get_paying_count( $from, $ids ) + $this->get_new_count( $from, $to, $ids );

			return $base ? min( 100, 100 * $this->get_churned_count( $from, $to, $ids ) / $base ) : null;
		}

		/**
		 * Charge dates of a schedule in [from_ts, until_ts], stepping it from its next payment and stopping at the end
		 * date and the renewals left. Bounded: a daily plan charges at most once a day, so 400 steps cover a year.
		 *
		 * @param string $next Next payment (UTC).
		 * @param string $period Billing period.
		 * @param int    $interval Billing interval.
		 * @param int    $anchor Anchor day.
		 * @param int    $left Renewals left (PHP_INT_MAX = no limit).
		 * @param int    $end End timestamp (0 = none).
		 * @param int    $from_ts From.
		 * @param int    $until_ts Until.
		 * @return int[] Timestamps.
		 */
		protected function schedule_dates( $next, $period, $interval, $anchor, $left, $end, $from_ts, $until_ts ) {
			$dates   = [];
			$charged = 0;
			$guard   = 0;
			$date    = $next;

			while ( $date && ddwcsub_ts( $date ) <= $until_ts && $charged < $left && ( ! $end || ddwcsub_ts( $date ) < $end ) && $guard++ < 1000 ) {
				++$charged;

				if ( ddwcsub_ts( $date ) >= $from_ts ) {
					$dates[] = ddwcsub_ts( $date );
				}

				$date = DDWCSUB_Schedule_Helper::add( $date, $period, $interval, $anchor );
			}

			return $dates;
		}

		/**
		 * Scheduled charges of every subscription in some statuses whose next payment is before $until_ts, as groups that
		 * share a schedule: same period, interval, anchor day, store-local day of the next payment, end day and renewals
		 * left. A group's charges fall on the same days, so the upcoming total steps a few thousand schedules at most,
		 * however many subscriptions the store has. Within a group times of day can differ by hours, never by days.
		 *
		 * @param array $statuses Statuses.
		 * @param int   $from_ts Count charges from.
		 * @param int   $until_ts Count charges until.
		 * @param array $ids Limit to these subscription IDs (tests, segments).
		 * @return array List of [ dates, count, amount ].
		 */
		protected function schedule_groups( $statuses, $from_ts, $until_ts, $ids = [] ) {
			global $wpdb;

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			$offset = $this->offset();
			$sql    = "SELECT s.billing_period AS period, s.billing_interval AS interval_n, IFNULL( a.meta_value, 0 ) AS anchor,
					DATE( DATE_ADD( s.next_payment_gmt, INTERVAL {$offset} SECOND ) ) AS pay_day, MIN( s.next_payment_gmt ) AS first_next,
					IF( s.max_renewals > 0, GREATEST( 0, CAST( s.max_renewals AS SIGNED ) - CAST( s.renewal_count AS SIGNED ) ), -1 ) AS lft,
					MIN( s.end_gmt ) AS end_gmt, COUNT(*) AS n, SUM( s.recurring_total ) AS amount
				FROM {$wpdb->prefix}ddwcsub_subscriptions s
				LEFT JOIN {$wpdb->prefix}ddwcsub_subscriptionmeta a ON a.ddwcsub_subscription_id = s.id AND a.meta_key = '_anchor_day'
				WHERE s.status IN (" . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ") AND s.next_payment_gmt IS NOT NULL AND s.next_payment_gmt <= %s{$where}
				GROUP BY period, interval_n, anchor, pay_day, lft, DATE( DATE_ADD( s.end_gmt, INTERVAL {$offset} SECOND ) )";

			$groups = [];

			foreach ( $this->results( $sql, array_merge( $statuses, [ ddwcsub_gmt( $until_ts ) ], $values ) ) as $row ) {
				$dates = $this->schedule_dates( $row['first_next'], $row['period'], $row['interval_n'], absint( $row['anchor'] ), (int) $row['lft'] < 0 ? PHP_INT_MAX : (int) $row['lft'], ddwcsub_ts( $row['end_gmt'] ), $from_ts, $until_ts );

				if ( $dates ) {
					$groups[] = [
						'dates'  => $dates,
						'count'  => (int) $row['n'],
						'amount' => (float) $row['amount'],
					];
				}
			}

			return $groups;
		}

		/**
		 * Upcoming renewals in the next $days days: every scheduled charge of active and past-due subscriptions, found by
		 * stepping each schedule with DDWCSUB_Schedule_Helper::add() from next_payment_gmt (a weekly plan renews about 4
		 * times in 30 days), stopping at end_gmt and at max_renewals. Forecast = Σ recurring_total of those charges
		 * (before tax, today's price). Rows list the 50 soonest subscriptions.
		 *
		 * @param int   $days Days ahead.
		 * @param array $ids Limit to these subscription IDs (tests, segments).
		 * @return array count, revenue, subscriptions, rows (id, next, charges, amount; soonest first).
		 */
		public function get_upcoming( $days = 30, $ids = [] ) {
			global $wpdb;

			$now           = ddwcsub_now();
			$until         = $now + absint( $days ) * DAY_IN_SECONDS;
			$count         = 0;
			$revenue       = 0.0;
			$subscriptions = 0;

			foreach ( $this->schedule_groups( [ 'active', 'past_due' ], $now, $until, $ids ) as $group ) {
				$charges        = count( $group['dates'] );
				$count         += $charges * $group['count'];
				$revenue       += $charges * $group['amount'];
				$subscriptions += $group['count'];
			}

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			$list = [];

			foreach ( $this->results( "SELECT s.id, s.next_payment_gmt, s.billing_period, s.billing_interval, s.recurring_total, s.max_renewals, s.renewal_count, s.end_gmt, IFNULL( a.meta_value, 0 ) AS anchor FROM {$wpdb->prefix}ddwcsub_subscriptions s LEFT JOIN {$wpdb->prefix}ddwcsub_subscriptionmeta a ON a.ddwcsub_subscription_id = s.id AND a.meta_key = '_anchor_day' WHERE s.status IN ('active','past_due') AND s.next_payment_gmt IS NOT NULL AND s.next_payment_gmt <= %s{$where} ORDER BY s.next_payment_gmt ASC, s.id ASC LIMIT 50", array_merge( [ ddwcsub_gmt( $until ) ], $values ) ) as $row ) {
				$left    = (int) $row['max_renewals'] > 0 ? (int) $row['max_renewals'] - (int) $row['renewal_count'] : PHP_INT_MAX;
				$charges = count( $this->schedule_dates( $row['next_payment_gmt'], $row['billing_period'], $row['billing_interval'], absint( $row['anchor'] ), $left, ddwcsub_ts( $row['end_gmt'] ), $now, $until ) );

				if ( $charges ) {
					$list[] = [
						'id'      => (int) $row['id'],
						'next'    => max( $row['next_payment_gmt'], ddwcsub_gmt( $now ) ),
						'charges' => $charges,
						'amount'  => $charges * (float) $row['recurring_total'],
					];
				}
			}

			return [
				'count'         => $count,
				'revenue'       => $revenue,
				'subscriptions' => $subscriptions,
				'rows'          => $list,
			];
		}

		/**
		 * UTC range as the store-local Y-m-d dates the framework charts bucket by.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @return array [ from, to ]
		 */
		protected function local_days( $from, $to ) {
			return [ wp_date( 'Y-m-d', ddwcsub_ts( $from ) ), wp_date( 'Y-m-d', ddwcsub_ts( $to ) ) ];
		}

		/**
		 * Subscription revenue per interval: paid parent, renewal (prepaid included) and switch orders, tax excluded,
		 * bucketed by paid date in the store time zone.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return array Rows: date, parent, renewal.
		 */
		public function get_revenue_series( $from, $to, $ids = [] ) {
			// One product: only its share of each order (orders are split over their products by line total).
			list( $where, $values ) = $this->scope( 'v.subscription_id', $ids, 'v.currency', 'v.product_id' );

			$series = [
				'parent'  => [],
				'renewal' => [],
			];
			$size   = $this->slot_size();

			foreach ( $this->results( 'SELECT ' . $this->slot_sql( 'v.paid_gmt' ) . ' AS slot, v.type, SUM( v.net ) AS net FROM ' . DDWCSUB_Revenue_Helper::table() . " v WHERE v.paid_gmt BETWEEN %s AND %s{$where} GROUP BY slot, v.type", array_merge( [ $from, $to ], $values ) ) as $row ) {
				$key  = 'parent' === $row['type'] ? 'parent' : 'renewal'; // Plan change and prepaid orders count as renewals.
				$date = wp_date( 'Y-m-d H:i:s', (int) $row['slot'] * $size );

				$series[ $key ][ $date ] = ( isset( $series[ $key ][ $date ] ) ? $series[ $key ][ $date ] : 0 ) + (float) $row['net'];
			}

			list( $start, $end ) = $this->local_days( $from, $to );

			return DDFW_Dashboard_Data::build_time_series( $start, $end, $series );
		}

		/**
		 * New (start_gmt) and churned (first status row to cancelled/expired) subscriptions per interval.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return array Rows: date, new, churned.
		 */
		public function get_new_vs_churned_series( $from, $to, $ids = [] ) {
			global $wpdb;

			$series = [
				'new'     => [],
				'churned' => [],
			];
			$add    = function ( $key, $ts, $count = 1 ) use ( &$series ) {
				$date                    = wp_date( 'Y-m-d H:i:s', $ts );
				$series[ $key ][ $date ] = ( isset( $series[ $key ][ $date ] ) ? $series[ $key ][ $date ] : 0 ) + $count;
			};

			list( $where, $values ) = $this->scope( 's.id', $ids, 's.currency' );

			foreach ( $this->results( 'SELECT ' . $this->slot_sql( 's.start_gmt' ) . " AS slot, COUNT(*) AS n FROM {$wpdb->prefix}ddwcsub_subscriptions s WHERE s.start_gmt BETWEEN %s AND %s{$where} GROUP BY slot", array_merge( [ $from, $to ], $values ) ) as $row ) {
				$add( 'new', (int) $row['slot'] * $this->slot_size(), (int) $row['n'] );
			}

			foreach ( $this->churn_events( $from, $to, $ids ) as $ts ) {
				$add( 'churned', $ts );
			}

			list( $start, $end ) = $this->local_days( $from, $to );

			return DDFW_Dashboard_Data::build_time_series( $start, $end, $series );
		}

		/**
		 * Status mix now: one row per status that has subscriptions.
		 *
		 * @param array $ids Limit to these subscription IDs (tests, segments).
		 * @return array List of [ status, label, value ].
		 */
		public function get_status_mix( $ids = [] ) {
			$counts = $this->status_counts( $ids );
			$list   = [];

			foreach ( array_keys( ddwcsub_get_statuses() ) as $status ) {
				if ( ! empty( $counts[ $status ] ) ) {
					$list[] = [
						'status' => $status,
						'label'  => ddwcsub_get_status_label( $status ),
						'value'  => $counts[ $status ],
					];
				}
			}

			return $list;
		}

		/**
		 * Every summary metric for a range.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @param array  $ids Limit to these subscription IDs (tests, segments).
		 * @return array
		 */
		public function get_metrics( $from, $to, $ids = [] ) {
			return [
				'mrr'        => $this->get_mrr( null, $ids ),
				'mrr_start'  => $this->get_mrr( $from, $ids ),
				'active'     => $this->get_paying_count( null, $ids ),
				'new'        => $this->get_new_count( $from, $to, $ids ),
				'churned'    => $this->get_churned_count( $from, $to, $ids ),
				'churn_rate' => $this->get_churn_rate( $from, $to, $ids ),
				'upcoming'   => $this->get_upcoming( 30, $ids ),
			];
		}

		/**
		 * MRR movement in a range: change of monthly recurring revenue per type (new, expansion, contraction, churn,
		 * reactivation), from the MRR event log.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @return array type => change (churn and contraction negative).
		 */
		public function get_mrr_movement( $from, $to ) {
			list( $where, $values ) = $this->scope( 'e.subscription_id', [], 'e.currency' );

			$movement = array_fill_keys( [ 'new', 'expansion', 'reactivation', 'contraction', 'churn' ], 0.0 );

			foreach ( $this->results( 'SELECT e.type, SUM( e.mrr_after - e.mrr_before ) AS amount FROM ' . DDWCSUB_MRR_Helper::table() . " e WHERE e.created_gmt BETWEEN %s AND %s{$where} GROUP BY e.type", array_merge( [ $from, $to ], $values ) ) as $row ) {
				if ( isset( $movement[ $row['type'] ] ) ) {
					$movement[ $row['type'] ] = (float) $row['amount'];
				}
			}

			return $movement;
		}

		/**
		 * Why subscriptions ended in a range: the customer's cancel reason, failed payment or end of term, most common
		 * first.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @return array reason => count.
		 */
		public function get_churn_reasons( $from, $to ) {
			list( $where, $values ) = $this->scope( 'e.subscription_id', [], 'e.currency' );

			$reasons = [];

			foreach ( $this->results( 'SELECT e.reason, COUNT(*) AS n FROM ' . DDWCSUB_MRR_Helper::table() . " e WHERE e.type = 'churn' AND e.created_gmt BETWEEN %s AND %s{$where} GROUP BY e.reason ORDER BY n DESC", array_merge( [ $from, $to ], $values ) ) as $row ) {
				$reasons[ (string) $row['reason'] ] = (int) $row['n'];
			}

			return $reasons;
		}

		/**
		 * Renewals paid in a range after a failed attempt: how many and how much.
		 *
		 * @param string $from From (UTC).
		 * @param string $to To (UTC).
		 * @return array count, amount.
		 */
		public function get_recovered( $from, $to ) {
			global $wpdb;

			list( $where, $values ) = $this->scope( 'r.subscription_id' );

			$row = $this->results( "SELECT COUNT(*) AS n, SUM( r.amount ) AS amount FROM {$wpdb->prefix}ddwcsub_renewals r WHERE r.recovered = 1 AND r.status = 'succeeded' AND r.updated_gmt BETWEEN %s AND %s{$where}", array_merge( [ $from, $to ], $values ) );

			return [
				'count'  => isset( $row[0] ) ? (int) $row[0]['n'] : 0,
				'amount' => isset( $row[0] ) ? (float) $row[0]['amount'] : 0.0,
			];
		}

		/**
		 * Narrow every following query to one currency and/or one product ('' / 0 = all).
		 *
		 * @param string $currency Currency code.
		 * @param int    $product Product or variation ID.
		 * @return void
		 */
		public function set_segment( $currency = '', $product = 0 ) {
			$this->segment = [
				'currency' => (string) $currency,
				'product'  => absint( $product ),
			];
		}

		/**
		 * Currencies the store has subscriptions in, for the currency filter.
		 *
		 * @return string[]
		 */
		public function get_currency_options() {
			global $wpdb;

			return wp_list_pluck( $this->results( "SELECT DISTINCT currency FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE currency <> '' ORDER BY currency ASC", [] ), 'currency' );
		}

		/**
		 * Products that have subscriptions, for the product filter: the 200 with the most subscriptions.
		 *
		 * @return array List of [ id, name ].
		 */
		public function get_product_options() {
			global $wpdb;

			$rows = $this->remember(
				'ddwcsub_report_products',
				function () use ( $wpdb ) {
					return $this->results( "SELECT product_id, MAX( name ) AS name FROM {$wpdb->prefix}ddwcsub_subscription_items WHERE type = 'line' AND product_id > 0 GROUP BY product_id ORDER BY COUNT(*) DESC LIMIT 200", [] );
				}
			);

			_prime_post_caches( array_map( 'absint', wp_list_pluck( $rows, 'product_id' ) ), false, false );

			$list = [];

			foreach ( $rows as $row ) {
				$title  = get_post_field( 'post_title', (int) $row['product_id'], 'raw' );
				$list[] = [
					'id'   => (int) $row['product_id'],
					'name' => $title ? $title : $row['name'],
				];
			}

			usort(
				$list,
				function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);

			return $list;
		}
	}
}
