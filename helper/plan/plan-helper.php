<?php
/**
 * The subscription plan of a product or variation: one plan, stored as one array in `_ddwcsub_default_plan`.
 *
 * A plan: interval, period, discount_type (percent|fixed|price), discount, trial_length, trial_period, signup_fee,
 * length (renewals after the first payment, 0 = until canceled).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Plan;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Plan_Helper' ) ) {
	/**
	 * Plan helper class
	 */
	class DDWCSUB_Plan_Helper {
		/**
		 * Normalize a plan array.
		 *
		 * @param array $plan Plan.
		 * @return array
		 */
		public static function normalize( $plan ) {
			$plan = wp_parse_args(
				(array) $plan,
				[
					'interval'      => 1,
					'period'        => 'month',
					'discount_type' => 'percent',
					'discount'      => 0,
					'trial_length'  => 0,
					'trial_period'  => 'day',
					'signup_fee'    => 0,
					'length'        => 0,
					'min_qty'       => 0,
					'free_shipping' => 0,
				]
			);

			$periods = array_keys( ddwcsub_get_periods() );

			return [
				'interval'      => max( 1, min( 365, absint( $plan['interval'] ) ) ),
				'period'        => in_array( $plan['period'], $periods, true ) ? $plan['period'] : 'month',
				'discount_type' => in_array( $plan['discount_type'], [ 'percent', 'fixed', 'price' ], true ) ? $plan['discount_type'] : 'percent',
				'discount'      => max( 0, (float) wc_format_decimal( $plan['discount'] ) ),
				'trial_length'  => absint( $plan['trial_length'] ),
				'trial_period'  => in_array( $plan['trial_period'], $periods, true ) ? $plan['trial_period'] : 'day',
				'signup_fee'    => max( 0, (float) wc_format_decimal( $plan['signup_fee'] ) ),
				'length'        => absint( $plan['length'] ),
				'min_qty'       => absint( $plan['min_qty'] ) > 1 ? min( 999, absint( $plan['min_qty'] ) ) : 0,
				'free_shipping' => wc_string_to_bool( $plan['free_shipping'] ) ? 1 : 0,
			];
		}

		/**
		 * Items on plans with the same key become one subscription (and share the plan's minimum quantity).
		 *
		 * @param array $plan Plan.
		 * @return string
		 */
		public static function group_key( $plan ) {
			$plan = self::normalize( $plan );

			return implode( '|', [ $plan['period'], $plan['interval'], $plan['trial_length'], $plan['trial_period'], $plan['length'] ] );
		}

		/**
		 * Product and variation meta holding the plan.
		 *
		 * @var string
		 */
		const META_KEY = '_ddwcsub_default_plan';

		/**
		 * Whether a product can be bought as a subscription.
		 *
		 * @param \WC_Product|int $product Product.
		 * @return bool
		 */
		public static function is_subscribable( $product ) {
			return null !== self::get_plan( $product );
		}

		/**
		 * The plan a product or variation is sold on: the variation's own plan when it has one, else the product's.
		 *
		 * @param \WC_Product|int $product Product.
		 * @return array|null Normalized plan, or null when it is not sold as a subscription.
		 */
		public static function get_plan( $product ) {
			$product = $product instanceof \WC_Product ? $product : wc_get_product( $product );

			if ( ! $product || ! in_array( $product->get_type(), apply_filters( 'ddwcsub_supported_product_types', [ 'simple', 'variable', 'variation' ] ), true ) ) {
				return null;
			}

			$plan = null;

			if ( $product->is_type( 'variation' ) && 'yes' === $product->get_meta( '_ddwcsub_override' ) ) {
				$plan = $product->get_meta( self::META_KEY );
			} else {
				$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;

				if ( $parent && 'yes' === $parent->get_meta( '_ddwcsub_enabled' ) ) {
					$plan = $parent->get_meta( self::META_KEY );
				}
			}

			$plan = is_array( $plan ) && $plan ? self::normalize( $plan ) : null;

			/**
			 * Filter a product's subscription plan.
			 *
			 * @param array|null  $plan Plan, null when the product is not sold as a subscription.
			 * @param \WC_Product $product Product.
			 */
			return apply_filters( 'ddwcsub_product_plan', $plan, $product );
		}

		/**
		 * Shipping on renewals for a product: every (charged each time), free (shipped at no charge) or once (first
		 * order only).
		 *
		 * @param \WC_Product $product Product or variation.
		 * @return string every|free|once
		 */
		public static function get_shipping_mode( $product ) {
			global $ddwcsub_configuration;

			$parent = $product && $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
			$mode   = $parent ? (string) $parent->get_meta( '_ddwcsub_shipping' ) : '';

			if ( ! in_array( $mode, [ 'every', 'free', 'once' ], true ) ) {
				$mode = isset( $ddwcsub_configuration['renewal_shipping'] ) ? (string) $ddwcsub_configuration['renewal_shipping'] : 'every';
			}

			return in_array( $mode, [ 'every', 'free', 'once' ], true ) ? $mode : 'every';
		}

		/**
		 * How many subscriptions of this product a customer may have: store (one in total), product (one of this
		 * product) or none.
		 *
		 * @param \WC_Product $product Product or variation.
		 * @return string none|product|store
		 */
		public static function get_purchase_limit( $product ) {
			global $ddwcsub_configuration;

			$store = isset( $ddwcsub_configuration['purchase_limit'] ) ? (string) $ddwcsub_configuration['purchase_limit'] : 'none';

			if ( 'store' === $store ) {
				return 'store';
			}

			$parent = $product && $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;

			return 'product' === $store || ( $parent && 'yes' === $parent->get_meta( '_ddwcsub_limit_one' ) ) ? 'product' : 'none';
		}

		/**
		 * Subscription only, or optional (subscribe-and-save next to one-time purchase).
		 *
		 * @param \WC_Product $product Product.
		 * @return string subscription|optional
		 */
		public static function get_mode( $product ) {
			$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;

			if ( $parent && 'yes' === $parent->get_meta( '_ddwcsub_enabled' ) ) {
				return 'subscription' === $parent->get_meta( '_ddwcsub_mode' ) ? 'subscription' : 'optional';
			}

			return 'optional';
		}

		/**
		 * Recurring unit price of a product on a plan (store price convention, discount applied).
		 *
		 * @param \WC_Product $product Product.
		 * @param array       $plan Plan.
		 * @param float|null  $base Base price (default: the product's current price).
		 * @return float
		 */
		public static function get_price( $product, $plan, $base = null ) {
			$plan  = self::normalize( $plan );
			$base  = null === $base ? (float) $product->get_price( 'edit' ) : (float) $base;
			$price = $base;

			switch ( $plan['discount_type'] ) {
				case 'fixed':
					$price = $base - $plan['discount'];
					break;
				case 'price':
					$price = $plan['discount'] > 0 ? $plan['discount'] : $base;
					break;
				default:
					$price = $base * ( 1 - min( 100, $plan['discount'] ) / 100 );
			}

			return (float) wc_format_decimal( max( 0, $price ), wc_get_price_decimals() );
		}

		/**
		 * What the customer pays today for one unit on a plan (trial, sign-up fee).
		 *
		 * @param \WC_Product $product Product.
		 * @param array       $plan Plan.
		 * @return float
		 */
		public static function get_first_payment( $product, $plan ) {
			$plan  = self::normalize( $plan );
			$price = self::get_price( $product, $plan );

			if ( $plan['trial_length'] ) {
				$price = 0;
			}

			return (float) $price + $plan['signup_fee'];
		}

		/**
		 * Whole percent a plan saves against the one-time price; 0 when it saves nothing.
		 *
		 * @param \WC_Product $product Product.
		 * @param array       $plan Plan.
		 * @return int
		 */
		public static function get_savings_percent( $product, $plan ) {
			$base = (float) $product->get_price( 'edit' );

			return $base > 0 ? max( 0, (int) round( ( 1 - self::get_price( $product, self::normalize( $plan ) ) / $base ) * 100 ) ) : 0;
		}

		/**
		 * Savings text, e.g. "Save 10%".
		 *
		 * @param \WC_Product $product Product.
		 * @param array       $plan Plan.
		 * @return string
		 */
		public static function get_savings_label( $product, $plan ) {
			$saving = self::get_savings_percent( $product, $plan );

			/* translators: %d: percent saved */
			return $saving ? sprintf( __( 'Save %d%%', 'devdiggers-subscriptions-for-woocommerce' ), $saving ) : '';
		}

		/**
		 * Human plan description: "Delivered every month · 7-day free trial · $5 sign-up fee · 12 payments".
		 *
		 * @param array  $plan Plan.
		 * @param string $currency Currency.
		 * @return string Plain text.
		 */
		public static function describe( $plan, $currency = '' ) {
			$plan  = self::normalize( $plan );
			$parts = [ ucfirst( ddwcsub_period_label( $plan['period'], $plan['interval'] ) ) ];

			if ( $plan['trial_length'] ) {
				$parts[] = sprintf(
					/* translators: 1: number, 2: period */
					__( '%1$d-%2$s free trial', 'devdiggers-subscriptions-for-woocommerce' ),
					$plan['trial_length'],
					strtolower( ddwcsub_get_periods()[ $plan['trial_period'] ] )
				);
			}

			if ( $plan['signup_fee'] > 0 ) {
				/* translators: %s: fee */
				$parts[] = sprintf( __( '%s sign-up fee', 'devdiggers-subscriptions-for-woocommerce' ), wp_strip_all_tags( wc_price( $plan['signup_fee'], $currency ? [ 'currency' => $currency ] : [] ) ) );
			}

			if ( $plan['length'] ) {
				/* translators: %d: number of payments */
				$parts[] = sprintf( _n( 'ends after %d payment', 'ends after %d payments', $plan['length'] + 1, 'devdiggers-subscriptions-for-woocommerce' ), $plan['length'] + 1 );
			}

			if ( $plan['free_shipping'] ) {
				$parts[] = __( 'free shipping', 'devdiggers-subscriptions-for-woocommerce' );
			}

			return implode( ' · ', $parts );
		}

		/**
		 * A stable key for a plan (cart items with the same product and plan merge).
		 *
		 * @param array $plan Plan.
		 * @return string
		 */
		public static function key( $plan ) {
			return md5( wp_json_encode( self::normalize( $plan ) ) );
		}

		/**
		 * The product's plan when it bills at this period/interval (adding an item to a subscription, resubscribing).
		 *
		 * @param \WC_Product $product Product.
		 * @param string      $period Period.
		 * @param int         $interval Interval.
		 * @return array|null
		 */
		public static function find( $product, $period, $interval ) {
			$plan = self::get_plan( $product );

			return $plan && $plan['period'] === $period && (int) $plan['interval'] === (int) $interval ? $plan : null;
		}
	}
}
