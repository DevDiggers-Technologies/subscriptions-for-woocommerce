<?php
/**
 * Store adapter interface: everything the engine needs from the shop system. WooCommerce today; FluentCart or
 * SureCart adapters can implement the same contract later.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Store;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

interface DDWCSUB_Store_Adapter_Interface {
	/**
	 * Create an order from the subscription's recurring items.
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @param string               $type Order type (renewal).
	 * @param array                $args period_key, note.
	 * @return \WC_Order|\WP_Error
	 */
	public function create_order( DDWCSUB_Subscription $subscription, $type = 'renewal', $args = [] );

	/**
	 * Load an order.
	 *
	 * @param int $order_id Order ID.
	 * @return \WC_Order|false
	 */
	public function get_order( $order_id );

	/**
	 * Mark an order paid.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $transaction_id Gateway transaction ID.
	 * @return void
	 */
	public function payment_complete( $order, $transaction_id = '' );

	/**
	 * Mark an order failed.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $note Note.
	 * @return void
	 */
	public function payment_failed( $order, $note );

	/**
	 * Whether every product of the subscription can ship this cycle.
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return bool
	 */
	public function in_stock( DDWCSUB_Subscription $subscription );

	/**
	 * Pay link for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public function get_pay_url( $order );
}
