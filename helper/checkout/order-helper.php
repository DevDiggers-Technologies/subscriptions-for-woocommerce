<?php
/**
 * Orders ↔ subscriptions: create subscriptions from a checkout order, start them when it is paid, and route
 * payments of renewal and plan-change orders back to the engine (pay links, webhooks, admin "mark paid").
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Checkout;

use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Order_Helper' ) ) {
	/**
	 * Order helper class
	 */
	class DDWCSUB_Order_Helper {
		/**
		 * Create one subscription per billing schedule in a checkout order. Safe to call more than once.
		 *
		 * @param \WC_Order $order Order.
		 * @return int[] Subscription IDs.
		 */
		public function create_from_order( $order ) {
			if ( ! $order instanceof \WC_Order || $order->get_meta( '_ddwcsub_order_type' ) ) {
				return [];
			}

			$existing = array_filter( array_map( 'absint', (array) $order->get_meta( '_ddwcsub_subscription_ids' ) ) );

			if ( $existing ) {
				return $existing;
			}

			$groups = [];

			foreach ( $order->get_items() as $item_id => $item ) {
				$plan = $item->get_meta( '_ddwcsub_plan' );

				if ( ! is_array( $plan ) || empty( $plan['period'] ) ) {
					continue;
				}

				$plan = DDWCSUB_Plan_Helper::normalize( $plan );
				$key  = implode( '|', [ $plan['period'], $plan['interval'], $plan['trial_length'], $plan['trial_period'], $plan['length'] ] );

				$groups[ $key ]['plan']    = $plan;
				$groups[ $key ]['items'][] = $item;
			}

			if ( ! $groups ) {
				return [];
			}

			$ids     = [];
			$carried = false;

			foreach ( $groups as $group ) {
				// The order's shipping repeats on one subscription only: the first one with a product that ships.
				$ships   = ! $carried && $this->group_ships( $group['items'] );
				$ids[]   = $this->create_subscription( $order, $group['plan'], $group['items'], $ships );
				$carried = $carried || $ships;
			}

			$ids = array_filter( $ids );

			$order->update_meta_data( '_ddwcsub_subscription_ids', $ids );
			$order->update_meta_data( '_ddwcsub_has_subscription', 'yes' );
			$order->save();

			return $ids;
		}

		/**
		 * Whether any of these order items is a product that ships.
		 *
		 * @param \WC_Order_Item_Product[] $items Order items.
		 * @return bool
		 */
		protected function group_ships( $items ) {
			foreach ( $items as $item ) {
				$product = $item->get_product();

				if ( $product && $product->needs_shipping() ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Create one subscription (pending until the order is paid).
		 *
		 * @param \WC_Order                $order Order.
		 * @param array                    $plan Plan.
		 * @param \WC_Order_Item_Product[] $items Order items on this plan.
		 * @param bool                     $with_shipping Carry the order's shipping as recurring shipping.
		 * @return int
		 */
		protected function create_subscription( $order, $plan, $items, $with_shipping ) {
			$lines = [];

			foreach ( $items as $item ) {
				$product = $item->get_product();
				$price   = $item->get_meta( '_ddwcsub_recurring_price' );
				$price   = '' !== $price ? (float) $price : ( $product ? DDWCSUB_Plan_Helper::get_price( $product, $plan ) : 0 );
				$meta    = [ 'plan' => $plan ];
				$qty     = max( 1, (float) $item->get_quantity() );

				foreach ( $item->get_formatted_meta_data( '_', true ) as $formatted ) {
					$meta[ $formatted->key ] = $formatted->value;
				}

				// Tax per unit at sign-up, for stores that keep the sign-up tax instead of today's rates.
				$taxes = $item->get_taxes();

				if ( ! empty( $taxes['total'] ) && (float) $item->get_total() > 0 ) {
					$unit = [];

					foreach ( $taxes['total'] as $rate_id => $amount ) {
						$unit[ $rate_id ] = (float) $amount / $qty;
					}

					$meta['unit_taxes'] = $unit;
				}

				$lines[] = [
					'type'         => 'line',
					'product_id'   => $item->get_product_id(),
					'variation_id' => $item->get_variation_id(),
					'name'         => $item->get_name(),
					'quantity'     => $qty,
					'price'        => $price,
					'tax_class'    => $item->get_tax_class(),
					'meta'         => $meta,
				];
			}

			// Shipping on renewals: charged each time, shipped free, or first order only (product setting or store default).
			// Only products that ship decide it: a digital plan never renews with shipping.
			$modes = [];

			foreach ( $items as $item ) {
				$product = $item->get_product();

				if ( $product && $product->needs_shipping() ) {
					$modes[] = DDWCSUB_Plan_Helper::get_shipping_mode( $product );
				}
			}

			$shipping_mode = in_array( 'every', $modes, true ) ? 'every' : ( in_array( 'free', $modes, true ) ? 'free' : 'once' );

			// A plan with free shipping keeps every renewal free too.
			if ( $plan['free_shipping'] && 'once' !== $shipping_mode ) {
				$shipping_mode = 'free';
			}

			if ( $with_shipping && 'once' !== $shipping_mode ) {
				foreach ( $order->get_shipping_methods() as $shipping ) {
					$taxes   = $shipping->get_taxes();
					$free    = 'free' === $shipping_mode;
					$lines[] = [
						'type'  => 'shipping',
						'name'  => $shipping->get_method_title(),
						'price' => $free ? 0 : (float) $shipping->get_total(),
						'meta'  => [
							'method_id'   => $shipping->get_method_id(),
							'instance_id' => $shipping->get_instance_id(),
							'taxes'       => $free || ! isset( $taxes['total'] ) ? [] : $taxes['total'],
							'free'        => $free,
						],
					];
				}
			}

			$automatic = ddwcsub_payments()->gateway_supports_automatic( $order->get_payment_method() );

			$subscription_id = ddwcsub_subscriptions()->create(
				[
					'status'               => 'pending',
					'customer_id'          => $order->get_customer_id(),
					'billing_email'        => $order->get_billing_email(),
					'parent_order_id'      => $order->get_id(),
					'currency'             => $order->get_currency(),
					'billing_period'       => $plan['period'],
					'billing_interval'     => $plan['interval'],
					'payment_method'       => $order->get_payment_method(),
					'payment_method_title' => $order->get_payment_method_title(),
					'requires_manual'      => $automatic ? 0 : 1,
					'max_renewals'         => $plan['length'],
					'billing_address'      => $order->get_address( 'billing' ),
					'shipping_address'     => $order->get_address( 'shipping' ),
					'source'               => 'checkout',
				],
				$lines
			);

			if ( ! $subscription_id ) {
				return 0;
			}

			$subscription = ddwcsub_get_subscription( $subscription_id );

			if ( 'every' !== $shipping_mode ) {
				$subscription->update_meta( '_shipping_mode', $shipping_mode );
			}

			// Coupons set to discount every renewal (-1).
			$coupons = [];

			foreach ( $order->get_coupon_codes() as $code ) {
				$coupon = new \WC_Coupon( $code );

				if ( $coupon->get_id() && (int) $coupon->get_meta( '_ddwcsub_renewals' ) < 0 ) {
					$coupons[ $code ] = -1;
				}
			}

			if ( $coupons ) {
				$subscription->update_meta( '_coupons', $coupons );
			}

			$consent = $order->get_meta( '_ddwcsub_consent' );

			if ( $consent ) {
				ddwcsub_log( $subscription_id, 'consent', __( 'Customer agreed to the automatic renewal terms at checkout.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'data' => (array) $consent ] );
			}

			$order->add_meta_data( '_ddwcsub_subscription_id', $subscription_id );

			return $subscription_id;
		}

		/**
		 * The checkout order is paid: start its subscriptions.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function activate_from_order( $order ) {
			foreach ( $this->create_from_order( $order ) as $subscription_id ) {
				$subscription = ddwcsub_get_subscription( $subscription_id );

				if ( ! $subscription || ! $subscription->has_status( 'pending' ) ) {
					continue;
				}

				$items = $subscription->get_items( 'line' );
				$plan  = isset( $items[0]['meta']['plan'] ) ? DDWCSUB_Plan_Helper::normalize( $items[0]['meta']['plan'] ) : DDWCSUB_Plan_Helper::normalize( [] );
				$now   = ddwcsub_gmt();
				$data  = [
					'start_gmt'        => $now,
					'last_payment_gmt' => $now,
				];

				if ( $plan['trial_length'] ) {
					$data['trial_end_gmt']    = DDWCSUB_Schedule_Helper::add( $now, $plan['trial_period'], $plan['trial_length'] );
					$data['next_payment_gmt'] = $data['trial_end_gmt'];
				} else {
					$data['next_payment_gmt'] = DDWCSUB_Schedule_Helper::add( $now, $plan['period'], $plan['interval'] );
				}

				// Renewals keep this day of the month (31st → last day of shorter months).
				$local = ( new \DateTimeImmutable( $data['next_payment_gmt'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
				$subscription->update_meta( '_anchor_day', (int) $local->format( 'j' ) );
				// What this period cost.
				$subscription->update_meta( '_paid_total', (float) $subscription->get( 'recurring_total' ) );

				ddwcsub_subscriptions()->update( $subscription_id, $data );

				// Invoice from the store: the customer chose how to pay only now.
				if ( $order->get_payment_method() && $order->get_payment_method() !== $subscription->get_payment_method() ) {
					ddwcsub_subscriptions()->update(
						$subscription_id,
						[
							'payment_method'       => $order->get_payment_method(),
							'payment_method_title' => $order->get_payment_method_title(),
							'requires_manual'      => ddwcsub_payments()->gateway_supports_automatic( $order->get_payment_method() ) ? 0 : 1,
						]
					);
					$subscription = ddwcsub_get_subscription( $subscription_id );
				}

				$adapter = ddwcsub_payments()->get_for_gateway( $order->get_payment_method() );

				if ( $adapter && ! $adapter->capture_payment_method( $order, $subscription ) ) {
					ddwcsub_subscriptions()->update( $subscription_id, [ 'requires_manual' => 1 ] );

					// Gateways that report the saved method a moment after the order is paid (PayPal) write their own note then.
					if ( ! ( method_exists( $adapter, 'reports_method_later' ) && $adapter->reports_method_later( $order ) ) ) {
						ddwcsub_log( $subscription_id, 'note', __( 'No reusable payment method was saved at checkout, so renewals use pay links. The customer can add a card in their account.', 'devdiggers-subscriptions-for-woocommerce' ) );
					}
				}

				ddwcsub_subscriptions()->transition( $subscription_id, 'active', __( 'First payment received. Subscription started.', 'devdiggers-subscriptions-for-woocommerce' ) );

				// Purchase limit, checked again now it is paid (two unpaid orders could both pass the cart check).
				$this->flag_over_limit( $subscription, $order );

				$subscription = ddwcsub_get_subscription( $subscription_id );

				ddwcsub_send_email( 'new_subscription', $subscription, [ 'order' => $order ] );
				ddwcsub_send_email( 'admin_new_subscription', $subscription, [ 'order' => $order ] );
			}
		}

		/**
		 * The customer now has more subscriptions than the purchase limit allows: keep the paid one running and tell
		 * the store (order note and subscription log) so it can refund or merge.
		 *
		 * @param \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription Just started.
		 * @param \WC_Order                                                   $order Paid order.
		 * @return void
		 */
		protected function flag_over_limit( $subscription, $order ) {
			if ( ! $subscription->get_customer_id() ) {
				return;
			}

			foreach ( $subscription->get_items( 'line' ) as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
				$limit   = $product ? DDWCSUB_Plan_Helper::get_purchase_limit( $product ) : 'none';

				if ( 'none' === $limit ) {
					continue;
				}

				$args = [
					'status'      => DDWCSUB_Cart_Helper::running_statuses(),
					'customer_id' => $subscription->get_customer_id(),
					'per_page'    => 10,
					'ids_only'    => true,
				];

				if ( 'product' === $limit ) {
					$args['product_id'] = (int) $item['product_id'];
				}

				$others = array_diff( ddwcsub_subscriptions()->query( $args ), [ $subscription->get_id() ] );

				if ( $others ) {
					/* translators: %s: subscription numbers */
					$note = sprintf( __( 'Purchase limit: this customer already had subscription %s when this one started. Refund or cancel one if needed.', 'devdiggers-subscriptions-for-woocommerce' ), implode( ', ', array_map( 'ddwcsub_number', $others ) ) );
					$order->add_order_note( $note );
					ddwcsub_log( $subscription->get_id(), 'note', $note );
					return;
				}
			}
		}

		/**
		 * An order was paid: start, renew or switch.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function on_order_paid( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order || ! $order->is_paid() ) {
				return;
			}

			$type = $order->get_meta( '_ddwcsub_order_type' );

			if ( '' === $type ) {
				$this->activate_from_order( $order );
				return;
			}

			if ( 'renewal' === $type ) {
				$engine  = new DDWCSUB_Renewal_Helper();
				$renewal = $engine->get_by_order( $order_id );

				if ( $renewal ) {
					$engine->complete( $renewal['id'], $order );
				}

				return;
			}
		}

		/**
		 * The first order was canceled or fully refunded: an unpaid subscription never starts, a running one ends now
		 * (the store took the sale back, so it must not be charged again). Renewal orders do not end a subscription.
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function on_order_cancelled( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order || $order->get_meta( '_ddwcsub_order_type' ) ) {
				return;
			}

			$refunded = $order->has_status( 'refunded' );

			foreach ( array_filter( array_map( 'absint', (array) $order->get_meta( '_ddwcsub_subscription_ids' ) ) ) as $subscription_id ) {
				$subscription = ddwcsub_get_subscription( $subscription_id );

				if ( ! $subscription ) {
					continue;
				}

				if ( $subscription->has_status( 'pending' ) ) {
					ddwcsub_subscriptions()->transition( $subscription, 'cancelled', __( 'The first order was canceled, so the subscription did not start.', 'devdiggers-subscriptions-for-woocommerce' ) );
				} elseif ( $subscription->has_status( [ 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ] ) ) {
					ddwcsub_subscriptions()->transition(
						$subscription,
						'cancelled',
						$refunded
							/* translators: %d: order number */
							? sprintf( __( 'The first order #%d was fully refunded, so the subscription was canceled.', 'devdiggers-subscriptions-for-woocommerce' ), $order->get_id() )
							/* translators: %d: order number */
							: sprintf( __( 'The first order #%d was canceled by the store, so the subscription was canceled.', 'devdiggers-subscriptions-for-woocommerce' ), $order->get_id() ),
						[ 'channel' => 'admin' ]
					);
				}
			}
		}
	}
}
