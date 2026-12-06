<?php
/**
 * Billing dates and money math: next dates (month ends, leap years, DST), periods, proration, sync.
 *
 * Dates are stored in UTC and calculated in the store time zone, so a renewal set for 09:00 stays at 09:00
 * local time across daylight saving changes.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Schedule;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Schedule_Helper' ) ) {
	/**
	 * Schedule helper class
	 */
	class DDWCSUB_Schedule_Helper {
		/**
		 * Add billing periods to a UTC datetime.
		 *
		 * Months and years keep the anchor day: 31 Jan + 1 month = 28/29 Feb, + 2 months = 31 Mar.
		 *
		 * @param string $gmt Start, UTC "Y-m-d H:i:s".
		 * @param string $period day|week|month|year.
		 * @param int    $interval Interval.
		 * @param int    $anchor_day Day of month to keep (0 = the start's own day).
		 * @param int    $times How many periods to add.
		 * @return string UTC datetime.
		 */
		public static function add( $gmt, $period, $interval = 1, $anchor_day = 0, $times = 1 ) {
			$zone  = wp_timezone();
			$date  = new \DateTimeImmutable( $gmt, new \DateTimeZone( 'UTC' ) );
			$local = $date->setTimezone( $zone );
			$steps = max( 1, absint( $interval ) ) * max( 1, absint( $times ) );

			switch ( $period ) {
				case 'day':
					$local = $local->modify( "+{$steps} days" );
					break;
				case 'week':
					$local = $local->modify( '+' . ( 7 * $steps ) . ' days' );
					break;
				case 'year':
				case 'month':
					$months = 'year' === $period ? 12 * $steps : $steps;
					$anchor = $anchor_day ? min( 31, absint( $anchor_day ) ) : (int) $local->format( 'j' );
					$year   = (int) $local->format( 'Y' );
					$month  = (int) $local->format( 'n' ) + $months;
					$year  += intdiv( $month - 1, 12 );
					$month  = ( ( $month + 11 ) % 12 ) + 1;
					$last   = (int) ( new \DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), $zone ) )->format( 't' );
					$local  = $local->setDate( $year, $month, min( $anchor, $last ) );
					break;
			}

			return $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}

		/**
		 * Approximate days per period (for MRR and comparisons).
		 *
		 * @param string $period Period.
		 * @param int    $interval Interval.
		 * @return float
		 */
		public static function period_days( $period, $interval = 1 ) {
			$days = [
				'day'   => 1,
				'week'  => 7,
				'month' => 30.4375,
				'year'  => 365.25,
			];

			return ( isset( $days[ $period ] ) ? $days[ $period ] : 30.4375 ) * max( 1, absint( $interval ) );
		}

		/**
		 * Monthly equivalent of a recurring amount (MRR contribution).
		 *
		 * @param float  $amount Amount per period.
		 * @param string $period Period.
		 * @param int    $interval Interval.
		 * @return float
		 */
		public static function monthly_amount( $amount, $period, $interval = 1 ) {
			return (float) $amount * 30.4375 / self::period_days( $period, $interval );
		}

		/**
		 * The latest scheduled date that is due, starting from the stored next date. Used for catch-up after downtime:
		 * the engine charges this period only, never one charge per missed period (unless the store chose "all").
		 *
		 * @param string $next_gmt Stored next payment (UTC).
		 * @param string $period Period.
		 * @param int    $interval Interval.
		 * @param int    $anchor_day Anchor day.
		 * @param int    $now Timestamp.
		 * @return array [ due period start (UTC), following next date (UTC), periods missed ]
		 */
		public static function latest_due( $next_gmt, $period, $interval, $anchor_day, $now ) {
			$due    = $next_gmt;
			$missed = 0;
			$next   = self::add( $due, $period, $interval, $anchor_day );

			// Bounded loop: daily plans over a long outage would otherwise walk thousands of steps for nothing.
			while ( ddwcsub_ts( $next ) <= $now && $missed < 1000 ) {
				$due  = $next;
				$next = self::add( $due, $period, $interval, $anchor_day );
				++$missed;
			}

			return [ $due, $next, $missed ];
		}

	}
}
