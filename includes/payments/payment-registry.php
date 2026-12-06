<?php
/**
 * Payment adapter registry.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Payment_Registry' ) ) {
	/**
	 * Payment registry class
	 */
	class DDWCSUB_Payment_Registry {
		/**
		 * Adapters.
		 *
		 * @var DDWCSUB_Payment_Adapter_Interface[]|null
		 */
		protected $adapters = null;

		/**
		 * All adapters, keyed by ID.
		 *
		 * @return DDWCSUB_Payment_Adapter_Interface[]
		 */
		public function get_adapters() {
			if ( null === $this->adapters ) {
				$adapters = [
					new Adapters\DDWCSUB_Stripe_Adapter(),
					new Adapters\DDWCSUB_PayPal_Adapter(),
					new Adapters\DDWCSUB_Manual_Adapter(),
				];

				/**
				 * Add payment adapters (implement DDWCSUB_Payment_Adapter_Interface).
				 *
				 * @param DDWCSUB_Payment_Adapter_Interface[] $adapters Adapters.
				 */
				$adapters = apply_filters( 'ddwcsub_payment_adapters', $adapters );

				$this->adapters = [];

				foreach ( $adapters as $adapter ) {
					if ( $adapter instanceof DDWCSUB_Payment_Adapter_Interface ) {
						$this->adapters[ $adapter->get_id() ] = $adapter;
					}
				}
			}

			return $this->adapters;
		}

		/**
		 * The adapter that can charge a gateway automatically, or null.
		 *
		 * @param string $gateway_id Gateway ID.
		 * @return DDWCSUB_Payment_Adapter_Interface|null
		 */
		public function get_for_gateway( $gateway_id ) {
			foreach ( $this->get_adapters() as $adapter ) {
				if ( 'manual' !== $adapter->get_id() && $adapter->handles( $gateway_id ) && $adapter->is_available() ) {
					return $adapter;
				}
			}

			return null;
		}

		/**
		 * The adapter for a subscription: its gateway's when it can charge automatically, else manual (pay link).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return DDWCSUB_Payment_Adapter_Interface
		 */
		public function get_for_subscription( DDWCSUB_Subscription $subscription ) {
			$adapters = $this->get_adapters();

			if ( ! $subscription->is_manual() ) {
				$adapter = $this->get_for_gateway( $subscription->get_payment_method() );

				if ( $adapter && $adapter->supports_automatic( $subscription ) ) {
					return $adapter;
				}
			}

			return $adapters['manual'];
		}

		/**
		 * Whether a gateway can renew automatically (shown at checkout and in the admin).
		 *
		 * @param string $gateway_id Gateway ID.
		 * @return bool
		 */
		public function gateway_supports_automatic( $gateway_id ) {
			return null !== $this->get_for_gateway( $gateway_id );
		}

		/**
		 * Let adapters hook into checkout (force saving methods).
		 *
		 * @return void
		 */
		public function prepare_checkout() {
			foreach ( $this->get_adapters() as $adapter ) {
				if ( $adapter->is_available() ) {
					$adapter->prepare_checkout();
				}
			}
		}
	}
}
