<?php
/**
 * Cart side of selling subscriptions: reading the plan from the add-to-cart form, first-payment prices, recurring
 * totals and the consent text. Used by the classic templates and the block checkout (Store API).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Checkout;

use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;
use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Cart_Helper' ) ) {
	/**
	 * Cart helper class
	 */
	class DDWCSUB_Cart_Helper {
		/**
		 * Selling new subscriptions is on.
		 *
		 * @return bool
		 */
		public static function selling_enabled() {
			global $ddwcsub_configuration;

			return 'yes' === $ddwcsub_configuration['enabled'];
		}

		/**
		 * Build the cart item data for a posted plan choice.
		 *
		 * @param \WC_Product $product Product or variation.
		 * @param string      $choice "one_time", or anything else for the subscription.
		 * @return array|null Null for a one-time purchase.
		 */
		public static function build_item_data( $product, $choice ) {
			$plan = DDWCSUB_Plan_Helper::get_plan( $product );

			// Subscription-only products ignore a posted "one_time": the plan is the only way to buy them.
			if ( ! $plan || ( 'one_time' === $choice && 'subscription' !== DDWCSUB_Plan_Helper::get_mode( $product ) ) ) {
				return null;
			}

			$data = [
				'plan' => $plan,
				'key'  => DDWCSUB_Plan_Helper::key( $plan ),
			];

			return $data;
		}

		/**
		 * Whether this customer already had a free trial (one trial per customer, setting).
		 *
		 * @param int    $user_id User ID (0 for a guest).
		 * @param string $email Billing email.
		 * @return bool
		 */
		public static function had_trial( $user_id, $email ) {
			global $wpdb, $ddwcsub_configuration;

			if ( 'yes' !== $ddwcsub_configuration['one_trial_per_customer'] || ( ! $user_id && ! is_email( $email ) ) ) {
				return false;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed lookup on our table.
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE trial_end_gmt IS NOT NULL AND ( ( customer_id > 0 AND customer_id = %d ) OR ( billing_email <> '' AND billing_email = %s ) ) LIMIT 1", absint( $user_id ), (string) $email ) );
		}

		/**
		 * Statuses that count as "has a subscription" for the purchase limit (ended and unpaid ones do not).
		 *
		 * @return array
		 */
		public static function running_statuses() {
			return [ 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ];
		}

		/**
		 * Purchase limit: why this customer cannot add a subscription to this product, or '' when they can.
		 *
		 * @param \WC_Product $product Product or variation chosen as a subscription.
		 * @param int         $user_id Customer (0 = guest: only the cart is checked).
		 * @param string      $ignore_key Cart item key to leave out (the item being checked).
		 * @return string Error message.
		 */
		public static function limit_error( $product, $user_id, $ignore_key = '' ) {
			$limit = DDWCSUB_Plan_Helper::get_purchase_limit( $product );

			if ( 'none' === $limit ) {
				return '';
			}

			$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			$manage    = __( 'You can manage the one you have in your account.', 'devdiggers-subscriptions-for-woocommerce' );

			if ( $user_id ) {
				$args = [
					'status'      => self::running_statuses(),
					'customer_id' => absint( $user_id ),
					'per_page'    => 1,
					'ids_only'    => true,
				];

				if ( 'product' === $limit ) {
					$args['product_id'] = $parent_id;
				}

				if ( ddwcsub_subscriptions()->query( $args ) ) {
					return ( 'store' === $limit
						? __( 'You already have a subscription with us, and each customer can have one.', 'devdiggers-subscriptions-for-woocommerce' )
						/* translators: %s: product name */
						: sprintf( __( 'You already subscribe to %s.', 'devdiggers-subscriptions-for-woocommerce' ), wp_strip_all_tags( get_the_title( $parent_id ) ) ) ) . ' ' . $manage;
				}
			}

			if ( function_exists( 'WC' ) && WC()->cart ) {
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					if ( $key === $ignore_key || empty( $item['ddwcsub']['plan'] ) ) {
						continue;
					}

					if ( 'store' === $limit || (int) $item['product_id'] === (int) $parent_id ) {
						return 'store' === $limit
							? __( 'Each customer can have one subscription, and one is already in your cart.', 'devdiggers-subscriptions-for-woocommerce' )
							: __( 'This subscription is already in your cart. Change its quantity in the cart instead.', 'devdiggers-subscriptions-for-woocommerce' );
					}
				}
			}

			return '';
		}

		/**
		 * Validate the plan choice.
		 *
		 * @param \WC_Product $product Product.
		 * @param array|null  $data Item data.
		 * @return true|string Error message.
		 */
		public static function validate_item_data( $product, $data ) {
			if ( null === $data && 'subscription' === DDWCSUB_Plan_Helper::get_mode( $product ) && DDWCSUB_Plan_Helper::is_subscribable( $product ) ) {
				return __( 'Choose a subscription plan.', 'devdiggers-subscriptions-for-woocommerce' );
			}

			return true;
		}

		/**
		 * The unit price to charge today (first payment) for a cart item.
		 *
		 * @param \WC_Product $product Product.
		 * @param array       $plan Plan.
		 * @param float|null  $base Catalog price (the cart changes the product's price, so pass the original).
		 * @return float
		 */
		public static function first_payment_price( $product, $plan, $base = null ) {
			$plan  = DDWCSUB_Plan_Helper::normalize( $plan );
			$price = DDWCSUB_Plan_Helper::get_price( $product, $plan, $base );

			if ( $plan['trial_length'] ) {
				return $plan['signup_fee'];
			}

			return $price + $plan['signup_fee'];
		}

		/**
		 * The first renewal date of a plan bought now (UTC).
		 *
		 * @param array $plan Plan.
		 * @return string
		 */
		public static function first_renewal_date( $plan ) {
			$plan = DDWCSUB_Plan_Helper::normalize( $plan );
			$now  = ddwcsub_gmt();

			if ( $plan['trial_length'] ) {
				return DDWCSUB_Schedule_Helper::add( $now, $plan['trial_period'], $plan['trial_length'] );
			}

			return DDWCSUB_Schedule_Helper::add( $now, $plan['period'], $plan['interval'] );
		}

		/**
		 * The first plan in the cart whose minimum quantity is not met. Items on plans with the same schedule become one
		 * subscription, so any mix of products on that schedule counts toward the minimum.
		 *
		 * @return string Error message, or '' when every minimum is met.
		 */
		public static function min_qty_error() {
			$groups = [];

			foreach ( WC()->cart->get_cart() as $item ) {
				if ( empty( $item['ddwcsub']['plan'] ) ) {
					continue;
				}

				$plan = DDWCSUB_Plan_Helper::normalize( $item['ddwcsub']['plan'] );
				$key  = DDWCSUB_Plan_Helper::group_key( $plan );

				if ( ! isset( $groups[ $key ] ) ) {
					$groups[ $key ] = [
						'plan' => $plan,
						'qty'  => 0,
					];
				}

				$groups[ $key ]['qty'] += (float) $item['quantity'];

				if ( $plan['min_qty'] > $groups[ $key ]['plan']['min_qty'] ) {
					$groups[ $key ]['plan'] = $plan;
				}
			}

			foreach ( $groups as $group ) {
				$missing = (int) ceil( $group['plan']['min_qty'] - $group['qty'] );

				if ( $missing > 0 ) {
					return sprintf(
						/* translators: 1: billing schedule, e.g. "every 2 months", 2: minimum quantity, 3: items still needed */
						_n( 'Subscriptions delivered %1$s need at least %2$d items. Add %3$d more item to continue.', 'Subscriptions delivered %1$s need at least %2$d items. Add %3$d more items to continue.', $missing, 'devdiggers-subscriptions-for-woocommerce' ),
						ddwcsub_period_label( $group['plan']['period'], $group['plan']['interval'] ),
						$group['plan']['min_qty'],
						$missing
					);
				}
			}

			return '';
		}

		/**
		 * Recurring totals of the cart, one row per billing schedule.
		 *
		 * @return array [ [ label, amount (store price convention), period, interval, first_renewal (UTC), plan_text ] ]
		 */
		public static function get_recurring_totals() {
			$groups = [];

			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return [];
			}

			foreach ( WC()->cart->get_cart() as $item ) {
				if ( empty( $item['ddwcsub']['plan'] ) || empty( $item['data'] ) ) {
					continue;
				}

				$plan = DDWCSUB_Plan_Helper::normalize( $item['ddwcsub']['plan'] );
				$key  = implode( '|', [ $plan['period'], $plan['interval'], $plan['trial_length'], $plan['trial_period'], $plan['length'] ] );
				$base = $item['data']->get_meta( '_ddwcsub_base_price' );
				$unit = DDWCSUB_Plan_Helper::get_price( $item['data'], $plan, '' !== $base ? (float) $base : null );

				if ( ! isset( $groups[ $key ] ) ) {
					$groups[ $key ] = [
						'amount'        => 0,
						'period'        => $plan['period'],
						'interval'      => $plan['interval'],
						'first_renewal' => self::first_renewal_date( $plan ),
						// Trial is part of the group key, so the whole group either starts with a trial or not.
						'trial'         => ! empty( $plan['trial_length'] ),
						'plan_text'     => DDWCSUB_Plan_Helper::describe( $plan ),
						'length'        => $plan['length'],
					];
				}

				$groups[ $key ]['amount'] += $unit * $item['quantity'];

				// A coupon that keeps discounting renewals: the amount stays the full price, the row says it is lower.
				if ( isset( $item['line_subtotal'], $item['line_total'] ) && (float) $item['line_total'] < (float) $item['line_subtotal'] ) {
					$groups[ $key ]['coupon_notes'] = array_unique( array_merge( isset( $groups[ $key ]['coupon_notes'] ) ? $groups[ $key ]['coupon_notes'] : [], self::renewal_coupon_notes() ) );
				}

				if ( $item['data']->needs_shipping() ) {
					$groups[ $key ]['shipping'][] = DDWCSUB_Plan_Helper::get_shipping_mode( $item['data'] );
				}
			}

			// Renewals repeat the order's shipping on the first plan that ships (order helper), so the amount the
			// customer agrees to includes it. Free renewal shipping or first-order-only shipping adds nothing.
			$shipping = (float) WC()->cart->get_shipping_total();

			foreach ( $groups as &$group ) {
				$group['shipping_amount'] = 0;

				if ( ! empty( $group['shipping'] ) ) {
					if ( $shipping > 0 && in_array( 'every', $group['shipping'], true ) ) {
						$group['shipping_amount'] = $shipping;
						$group['amount']         += $shipping;
					}

					$shipping = 0;
				}
			}
			unset( $group );

			foreach ( $groups as &$group ) {
				$group['amount'] = (float) wc_format_decimal( $group['amount'], wc_get_price_decimals() );
				$group['label']  = ddwcsub_price_string( $group['amount'], $group['period'], $group['interval'] );

				// Say how shipping works on renewals when it is not the usual "charged each time".
				$modes = isset( $group['shipping'] ) ? $group['shipping'] : [];

				if ( $modes && ! in_array( 'every', $modes, true ) ) {
					$group['plan_text'] .= ' · ' . ( in_array( 'free', $modes, true ) ? __( 'free shipping on renewals', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'shipped with the first order only', 'devdiggers-subscriptions-for-woocommerce' ) );
				}

				unset( $group['shipping'] );

				$group['coupon_note'] = empty( $group['coupon_notes'] ) ? '' : implode( ' ', $group['coupon_notes'] );
				unset( $group['coupon_notes'] );
			}

			return array_values( $groups );
		}

		/**
		 * One sentence per coupon in the cart that also discounts renewals, e.g. "Coupon SAVE10 also lowers every renewal."
		 *
		 * @return string[]
		 */
		public static function renewal_coupon_notes() {
			$notes = [];

			foreach ( WC()->cart->get_applied_coupons() as $code ) {
				$coupon = new \WC_Coupon( $code );

				// The free version has one renewal mode: every renewal (-1).
				if ( $coupon->get_id() && (int) $coupon->get_meta( '_ddwcsub_renewals' ) < 0 ) {
					/* translators: %s: coupon code */
					$notes[] = sprintf( __( 'Coupon %s also lowers every renewal.', 'devdiggers-subscriptions-for-woocommerce' ), wc_strtoupper( $code ) );
				}
			}

			return $notes;
		}

		/**
		 * The consent text shown at checkout (the store's own text, or the default with the actual terms).
		 *
		 * @return string Plain text.
		 */
		public static function get_consent_text() {
			global $ddwcsub_configuration;

			$text = trim( (string) $ddwcsub_configuration['consent_text'] );

			if ( '' !== $text ) {
				return $text;
			}

			$terms = [];
			$notes = [];

			foreach ( self::get_recurring_totals() as $group ) {
				if ( ! empty( $group['coupon_note'] ) ) {
					$notes[] = $group['coupon_note'];
				}

				// Plain text everywhere (block checkout prints it as text, and it is kept as proof): decode &#36; etc.
				$term = html_entity_decode( wp_strip_all_tags( $group['label'] ), ENT_QUOTES, get_bloginfo( 'charset' ) );

				if ( ! empty( $group['shipping_amount'] ) ) {
					/* translators: %s: amount and frequency, e.g. "$18.75 every 3 months" */
					$term = sprintf( __( '%s including shipping', 'devdiggers-subscriptions-for-woocommerce' ), $term );
				}

				$terms[] = $term;
			}

			// The amount agreed to must not look lower than what is charged: say that tax comes on top.
			$plus_tax = wc_tax_enabled() && ! wc_prices_include_tax() ? ' ' . __( 'plus tax', 'devdiggers-subscriptions-for-woocommerce' ) : '';

			$text = sprintf(
				/* translators: 1: amounts and frequencies, 2: store name */
				__( 'I agree that my subscription renews automatically and I will be charged %1$s until I cancel. I can cancel online at any time in my account or on the cancellation page of %2$s.', 'devdiggers-subscriptions-for-woocommerce' ),
				$terms ? wp_sprintf( '%l', $terms ) . $plus_tax : __( 'the subscription price', 'devdiggers-subscriptions-for-woocommerce' ),
				get_bloginfo( 'name' )
			);

			// Renewal discounts are named after the full price, never folded into it: the agreed amount is the most charged.
			return $notes ? $text . ' ' . implode( ' ', array_unique( $notes ) ) : $text;
		}

		/**
		 * Consent record saved on the order (California: kept as proof).
		 *
		 * @return array
		 */
		public static function build_consent_record() {
			return [
				'text'       => self::get_consent_text(),
				'time'       => ddwcsub_gmt(),
				'ip'         => \WC_Geolocation::get_ip_address(),
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
			];
		}
	}
}
