<?php
/**
 * Payment adapter interface. Gateways only switch on their own renewal code when WooCommerce Subscriptions is
 * installed, so every gateway this plugin charges goes through an adapter written against the gateway's public API.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

interface DDWCSUB_Payment_Adapter_Interface {
	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Whether the adapter charges this gateway.
	 *
	 * @param string $gateway_id WooCommerce gateway ID.
	 * @return bool
	 */
	public function handles( $gateway_id );

	/**
	 * Whether the gateway plugin is active and configured.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Whether renewals can be charged without the customer (a saved method exists).
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return bool
	 */
	public function supports_automatic( DDWCSUB_Subscription $subscription );

	/**
	 * Make the gateway save the payment method when the cart or order needs it (runs on every request).
	 *
	 * @return void
	 */
	public function prepare_checkout();

	/**
	 * Copy the saved method from a paid order to the subscription (sign-up, card update, paid renewal).
	 *
	 * @param \WC_Order            $order Paid order.
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return bool True when a reusable method was found.
	 */
	public function capture_payment_method( $order, DDWCSUB_Subscription $subscription );

	/**
	 * Charge a renewal order off-session (merchant-initiated).
	 *
	 * @param \WC_Order            $order Renewal order.
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @param string               $idempotency_key Unique per subscription, period and attempt.
	 * @return DDWCSUB_Charge_Result
	 */
	public function charge( $order, DDWCSUB_Subscription $subscription, $idempotency_key );

	/**
	 * "Visa ending 4242".
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return string
	 */
	public function get_method_label( DDWCSUB_Subscription $subscription );

	/**
	 * Card expiry as a timestamp of the last valid day (0 when not a card).
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return int
	 */
	public function get_expiry( DDWCSUB_Subscription $subscription );

	/**
	 * Saved methods the customer can pick for this subscription: token ID => label.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public function get_saved_methods( $user_id );

	/**
	 * Use one of the customer's saved methods.
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @param int                  $token_id WooCommerce payment token ID.
	 * @return bool
	 */
	public function set_saved_method( DDWCSUB_Subscription $subscription, $token_id );
}
