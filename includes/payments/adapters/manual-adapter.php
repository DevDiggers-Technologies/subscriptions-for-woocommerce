<?php
/**
 * Manual renewals: works with every WooCommerce gateway. The renewal order is created and the customer gets a
 * secure pay link, then the same reminders and dunning as automatic renewals.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments\Adapters;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Payment_Adapter;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Charge_Result;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Manual_Adapter' ) ) {
	/**
	 * Manual adapter class
	 */
	class DDWCSUB_Manual_Adapter extends DDWCSUB_Payment_Adapter {
		/**
		 * Adapter ID.
		 *
		 * @return string
		 */
		public function get_id() {
			return 'manual';
		}

		/**
		 * Handles any gateway.
		 *
		 * @param string $gateway_id Gateway ID.
		 * @return bool
		 */
		public function handles( $gateway_id ) {
			return true;
		}

		/**
		 * Always available.
		 *
		 * @return bool
		 */
		public function is_available() {
			return true;
		}

		/**
		 * Never automatic.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function supports_automatic( DDWCSUB_Subscription $subscription ) {
			return false;
		}

		/**
		 * Nothing reusable to capture.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function capture_payment_method( $order, DDWCSUB_Subscription $subscription ) {
			return false;
		}

		/**
		 * No charge: the engine emails a pay link.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $idempotency_key Key.
		 * @return DDWCSUB_Charge_Result
		 */
		public function charge( $order, DDWCSUB_Subscription $subscription, $idempotency_key ) {
			return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::MANUAL, __( 'Manual renewal: pay link sent to the customer.', 'devdiggers-subscriptions-for-woocommerce' ) );
		}

		/**
		 * No saved methods.
		 *
		 * @param int $user_id User ID.
		 * @return array
		 */
		public function get_saved_methods( $user_id ) {
			return [];
		}

		/**
		 * Not applicable.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param int                  $token_id Token ID.
		 * @return bool
		 */
		public function set_saved_method( DDWCSUB_Subscription $subscription, $token_id ) {
			return false;
		}
	}
}
