<?php
/**
 * WooCommerce store adapter.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Store;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_WooCommerce_Store_Adapter' ) ) {
	/**
	 * WooCommerce store adapter class
	 */
	class DDWCSUB_WooCommerce_Store_Adapter implements DDWCSUB_Store_Adapter_Interface {
		/**
		 * Create an order from the subscription's recurring items.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $type Order type (renewal).
		 * @param array                $args period_key, note.
		 * @return \WC_Order|\WP_Error
		 */
		public function create_order( DDWCSUB_Subscription $subscription, $type = 'renewal', $args = [] ) {
			global $ddwcsub_configuration;

			$args = wp_parse_args(
				$args,
				[
					'period_key' => '',
					'note'       => '',
				]
			);

			$order = wc_create_order(
				[
					'customer_id' => $subscription->get_customer_id(),
					'created_via' => 'ddwcsub',
					'status'      => 'pending',
				]
			);

			if ( is_wp_error( $order ) ) {
				return $order;
			}

			$order->set_currency( $subscription->get_currency() );
			$order->set_prices_include_tax( 'yes' === get_option( 'woocommerce_prices_include_tax' ) );

			foreach ( [ 'billing', 'shipping' ] as $address_type ) {
				foreach ( $subscription->get_address( $address_type ) as $key => $value ) {
					$setter = "set_{$address_type}_{$key}";

					if ( is_callable( [ $order, $setter ] ) ) {
						$order->{$setter}( $value );
					}
				}
			}

			if ( ! $order->get_billing_email() ) {
				$order->set_billing_email( $subscription->get_email() );
			}

			$order->set_payment_method( $subscription->get_payment_method() );
			$order->set_payment_method_title( $subscription->get( 'payment_method_title' ) );

			$keep_taxes = 'yes' !== $ddwcsub_configuration['recalculate_taxes'];

			foreach ( $subscription->get_items( [ 'line', 'fee', 'shipping' ] ) as $item ) {
				$item = wp_parse_args(
					$item,
					[
						'type'         => 'line',
						'product_id'   => 0,
						'variation_id' => 0,
						'name'         => '',
						'quantity'     => 1,
						'price'        => 0,
						'tax_class'    => '',
						'meta'         => [],
					]
				);

				$this->add_item( $order, $item, $keep_taxes );
			}

			$order->update_meta_data( '_ddwcsub_subscription_id', $subscription->get_id() );
			$order->update_meta_data( '_ddwcsub_order_type', sanitize_key( $type ) );

			if ( $args['period_key'] ) {
				$order->update_meta_data( '_ddwcsub_period', $args['period_key'] );
			}

			if ( $keep_taxes ) {
				// Sums the stored sign-up taxes into the order's tax lines; calculate_totals( false ) alone leaves them at 0.
				$order->update_taxes();
			}

			$order->calculate_totals( ! $keep_taxes );

			/**
			 * Adjust a renewal order before it is saved and charged (coupons, fees, integrations).
			 *
			 * @param \WC_Order            $order Order.
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param string               $type Order type.
			 * @param array                $args Args.
			 */
			do_action( 'ddwcsub_before_order_saved', $order, $subscription, $type, $args );

			$order->save();

			if ( $args['note'] ) {
				$order->add_order_note( $args['note'] );
			}

			return $order;
		}

		/**
		 * Add one subscription item to an order.
		 *
		 * @param \WC_Order $order Order.
		 * @param array     $item Subscription item.
		 * @param bool      $keep_taxes Use the tax stored at sign-up instead of today's rates.
		 * @return void
		 */
		protected function add_item( $order, $item, $keep_taxes ) {
			$meta = isset( $item['meta'] ) ? (array) $item['meta'] : [];

			if ( 'shipping' === $item['type'] ) {
				$shipping = new \WC_Order_Item_Shipping();
				$shipping->set_method_title( $item['name'] );
				$shipping->set_method_id( isset( $meta['method_id'] ) ? $meta['method_id'] : '' );
				$shipping->set_instance_id( isset( $meta['instance_id'] ) ? $meta['instance_id'] : '' );
				$shipping->set_total( $item['price'] );

				if ( $keep_taxes && ! empty( $meta['taxes'] ) ) {
					$shipping->set_taxes( [ 'total' => (array) $meta['taxes'] ] );
				}

				$order->add_item( $shipping );
				return;
			}

			if ( 'fee' === $item['type'] ) {
				$fee = new \WC_Order_Item_Fee();
				$fee->set_name( $item['name'] );
				$fee->set_amount( $item['price'] );
				$fee->set_total( $item['price'] );
				$fee->set_tax_class( $item['tax_class'] );
				$fee->set_tax_status( isset( $meta['tax_status'] ) ? $meta['tax_status'] : 'taxable' );
				$order->add_item( $fee );
				return;
			}

			$product  = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			$quantity = max( 0, (float) $item['quantity'] );
			$line     = new \WC_Order_Item_Product();

			if ( $product ) {
				$line->set_product( $product );
			} else {
				// Product deleted from the store: the line keeps its name and price (WooCommerce refuses unknown IDs).
				$line->set_name( $item['name'] );

				if ( 'product' === get_post_type( $item['product_id'] ) ) {
					$line->set_product_id( $item['product_id'] );
				}
			}

			$line->set_quantity( $quantity );

			// Item prices follow the store's price setting; order lines are stored before tax.
			$net = $product && wc_prices_include_tax() ? wc_get_price_excluding_tax(
				$product,
				[
					'qty'   => $quantity,
					'price' => $item['price'],
				]
			) : $item['price'] * $quantity;

			$line->set_subtotal( $net );
			$line->set_total( $net );
			$line->set_tax_class( $product ? $product->get_tax_class() : $item['tax_class'] );

			if ( $keep_taxes && ! empty( $meta['unit_taxes'] ) ) {
				$taxes = [];

				foreach ( (array) $meta['unit_taxes'] as $rate_id => $amount ) {
					$taxes[ $rate_id ] = (float) $amount * $quantity;
				}

				$line->set_taxes(
					[
						'total'    => $taxes,
						'subtotal' => $taxes,
					]
				);
			}

			foreach ( $meta as $key => $value ) {
				if ( in_array( $key, [ 'unit_taxes', 'taxes', 'method_id', 'instance_id', 'tax_status', 'plan' ], true ) || ! is_scalar( $value ) ) {
					continue;
				}

				$line->add_meta_data( $key, $value, true );
			}

			$order->add_item( $line );
		}

		/**
		 * Load an order.
		 *
		 * @param int $order_id Order ID.
		 * @return \WC_Order|false
		 */
		public function get_order( $order_id ) {
			return wc_get_order( $order_id );
		}

		/**
		 * Mark an order paid.
		 *
		 * @param \WC_Order $order Order.
		 * @param string    $transaction_id Transaction ID.
		 * @return void
		 */
		public function payment_complete( $order, $transaction_id = '' ) {
			if ( ! $order->is_paid() ) {
				$order->payment_complete( $transaction_id );
			}
		}

		/**
		 * Mark an order failed.
		 *
		 * @param \WC_Order $order Order.
		 * @param string    $note Note.
		 * @return void
		 */
		public function payment_failed( $order, $note ) {
			if ( ! $order->is_paid() ) {
				$order->update_status( 'failed', $note );
			}
		}

		/**
		 * Whether every product of the subscription is in stock for this cycle.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function in_stock( DDWCSUB_Subscription $subscription ) {
			foreach ( $subscription->get_items( 'line' ) as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );

				if ( ! $product ) {
					continue;
				}

				if ( ! $product->is_in_stock() || ( $product->managing_stock() && ! $product->backorders_allowed() && $product->get_stock_quantity() < $item['quantity'] ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Pay link for an order.
		 *
		 * @param \WC_Order $order Order.
		 * @return string
		 */
		public function get_pay_url( $order ) {
			return $order->get_checkout_payment_url();
		}
	}
}
