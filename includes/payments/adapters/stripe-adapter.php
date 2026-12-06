<?php
/**
 * Stripe (official WooCommerce Stripe Gateway): merchant-initiated off-session PaymentIntents on the customer and
 * payment method the gateway saved at checkout, through the gateway's public API client.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments\Adapters;

use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Payment_Adapter;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Charge_Result;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Stripe_Adapter' ) ) {
	/**
	 * Stripe adapter class
	 */
	class DDWCSUB_Stripe_Adapter extends DDWCSUB_Payment_Adapter {
		/**
		 * Gateway IDs: the card gateway plus every Stripe method that saves a reusable payment method. Stripe names
		 * an order after the method used (stripe_sepa_debit, stripe_us_bank_account, ...), but all of them are charged
		 * through the main gateway, like Stripe's own subscription code does.
		 *
		 * @var array
		 */
		protected $gateway_ids = [
			'stripe',
			'stripe_sepa_debit',
			'stripe_ideal',
			'stripe_bancontact',
			'stripe_us_bank_account',
			'stripe_bacs_debit',
			'stripe_acss_debit',
			'stripe_au_becs_debit',
			'stripe_cashapp',
			'stripe_link',
			'stripe_amazon_pay',
			'stripe_klarna',
		];

		/**
		 * Idempotency key for the request in flight.
		 *
		 * @var string
		 */
		protected $idempotency_key = '';

		/**
		 * Adapter ID.
		 *
		 * @return string
		 */
		public function get_id() {
			return 'stripe';
		}

		/**
		 * Stripe gateway active and enabled.
		 *
		 * @return bool
		 */
		public function is_available() {
			return class_exists( '\WC_Stripe_API' ) && null !== $this->get_gateway();
		}

		/**
		 * Whether we renew this Stripe method. iDEAL and Bancontact pay once; they renew only when Stripe turns them
		 * into SEPA Direct Debit (the "SEPA tokens for iDEAL / Bancontact" setting).
		 *
		 * @param string $gateway_id Gateway ID.
		 * @return bool
		 */
		public function handles( $gateway_id ) {
			if ( in_array( $gateway_id, [ 'stripe_ideal', 'stripe_bancontact' ], true ) ) {
				$settings = get_option( 'woocommerce_stripe_settings', [] );

				// ponytail: judged from today's setting, so turning it off later makes these subscriptions manual.
				return is_array( $settings ) && isset( $settings[ 'sepa_tokens_for_' . substr( $gateway_id, 7 ) ] ) && 'yes' === $settings[ 'sepa_tokens_for_' . substr( $gateway_id, 7 ) ];
			}

			return parent::handles( $gateway_id );
		}

		/**
		 * The main Stripe gateway (the per-method entries cannot charge off-session).
		 *
		 * @return \WC_Payment_Gateway|null
		 */
		protected function get_gateway() {
			if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
				return null;
			}

			$gateways = WC()->payment_gateways()->payment_gateways();
			$gateway  = isset( $gateways['stripe'] ) ? $gateways['stripe'] : null;

			return $gateway && 'yes' === $gateway->enabled ? $gateway : null;
		}

		/**
		 * Force Stripe to save the card when the cart or order pays for a subscription (needs a logged-in customer and
		 * "Saved cards" on in Stripe's settings; our checkout requires an account).
		 *
		 * @return void
		 */
		public function prepare_checkout() {
			$force = function ( $force, $order_id = null ) {
				return $force || ddwcsub_needs_saved_method( $order_id );
			};

			add_filter( 'wc_stripe_force_save_payment_method', $force, 20, 2 );
			add_action( 'woocommerce_order_status_failed', [ $this, 'debit_failed' ], 20, 2 );

			// Express buttons (Apple Pay, Google Pay, Link) skip the plan picker and the saved-card step: hide them
			// on subscription products and whenever the cart holds a subscription.
			add_filter(
				'wc_stripe_hide_payment_request_on_product_page',
				function ( $hide, $post = null ) {
					$product = $post ? wc_get_product( $post->ID ) : null;

					return $hide || ( $product && \DDWCSubscriptions\Helper\Checkout\DDWCSUB_Cart_Helper::selling_enabled() && \DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper::is_subscribable( $product ) );
				},
				20,
				2
			);
			add_filter(
				'wc_stripe_payment_request_supported_types',
				function ( $types ) {
					return ddwcsub_cart_has_subscription() ? [] : $types;
				},
				20
			);
			add_filter(
				'wc_stripe_display_save_payment_method_checkbox',
				function ( $display ) {
					return ddwcsub_needs_saved_method() ? false : $display;
				},
				20
			);
		}

		/**
		 * Stripe customer + payment method present.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function supports_automatic( DDWCSUB_Subscription $subscription ) {
			return $subscription->get_meta( '_stripe_customer_id' ) && $subscription->get_meta( '_payment_method_id' );
		}

		/**
		 * Copy Stripe's saved customer and payment method from a paid order.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function capture_payment_method( $order, DDWCSUB_Subscription $subscription ) {
			$customer = (string) $order->get_meta( '_stripe_customer_id' );
			$method   = (string) $order->get_meta( '_stripe_source_id' );

			if ( ! $customer || ! $method ) {
				return false;
			}

			$subscription->update_meta( '_stripe_customer_id', $customer );
			$subscription->update_meta( '_payment_method_id', $method );
			$subscription->delete_meta( '_card_expiry_warned' );

			if ( $order->get_meta( '_stripe_mandate_id' ) ) {
				$subscription->update_meta( '_stripe_mandate_id', $order->get_meta( '_stripe_mandate_id' ) );
			}

			$token = $this->find_token( $subscription->get_customer_id(), $method );

			if ( $token ) {
				$subscription->update_meta( '_payment_token_id', $token->get_id() );
			}

			ddwcsub_subscriptions()->update(
				$subscription->get_id(),
				[
					'payment_method'       => $order->get_payment_method(),
					'payment_method_title' => $order->get_payment_method_title(),
					'requires_manual'      => 0,
				]
			);

			return true;
		}

		/**
		 * Use a saved Stripe card: also points the subscription at the user's Stripe customer.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param \WC_Payment_Token    $token Token.
		 * @return void
		 */
		protected function store_token( DDWCSUB_Subscription $subscription, $token ) {
			parent::store_token( $subscription, $token );

			$customer = get_user_option( '_stripe_customer_id', $subscription->get_customer_id() );

			if ( $customer ) {
				$subscription->update_meta( '_stripe_customer_id', $customer );
			}
		}

		/**
		 * Charge off-session. The same idempotency key is reused if the network fails mid-call, so Stripe never
		 * charges twice for one attempt.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $idempotency_key Key.
		 * @return DDWCSUB_Charge_Result
		 */
		public function charge( $order, DDWCSUB_Subscription $subscription, $idempotency_key ) {
			$gateway = $this->get_gateway();

			if ( ! $gateway || ! method_exists( $gateway, 'create_and_confirm_intent_for_off_session' ) ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SOFT_DECLINE, __( 'The Stripe gateway is not available.', 'devdiggers-subscriptions-for-woocommerce' ), 'gateway_unavailable' );
			}

			$order->update_meta_data( '_stripe_customer_id', $subscription->get_meta( '_stripe_customer_id' ) );
			$order->update_meta_data( '_stripe_source_id', $subscription->get_meta( '_payment_method_id' ) );

			if ( $subscription->get_meta( '_stripe_mandate_id' ) ) {
				$order->update_meta_data( '_stripe_mandate_id', $subscription->get_meta( '_stripe_mandate_id' ) );
			}

			$order->save();

			$this->idempotency_key = $idempotency_key;

			add_filter( 'wc_stripe_idempotency_key', [ $this, 'filter_idempotency_key' ], 99, 2 );
			add_filter( 'wc_stripe_generate_create_intent_request', [ $this, 'filter_intent_request' ], 99, 2 );

			$intent = null;
			$error  = '';

			try {
				$prepared = $gateway->prepare_order_source( $order );

				for ( $try = 0; $try < 2 && null === $intent; $try++ ) {
					try {
						$intent = $gateway->create_and_confirm_intent_for_off_session( $order, $prepared, $order->get_total() );
					} catch ( \Exception $e ) {
						$error = $e->getMessage();
					}
				}
			} catch ( \Exception $e ) {
				$error = $e->getMessage();
			}

			remove_filter( 'wc_stripe_idempotency_key', [ $this, 'filter_idempotency_key' ], 99 );
			remove_filter( 'wc_stripe_generate_create_intent_request', [ $this, 'filter_intent_request' ], 99 );

			if ( null === $intent ) {
				// Outcome unknown (network): never guess. The engine holds the renewal for review.
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::PENDING, $error ? $error : __( 'No answer from Stripe.', 'devdiggers-subscriptions-for-woocommerce' ), 'no_response' );
			}

			if ( ! empty( $intent->error ) ) {
				$code = ! empty( $intent->error->decline_code ) ? $intent->error->decline_code : ( ! empty( $intent->error->code ) ? $intent->error->code : 'card_declined' );

				if ( ! empty( $intent->error->code ) && 'authentication_required' === $intent->error->code ) {
					$code = 'authentication_required';
				}

				return DDWCSUB_Charge_Result::from_decline( $code, ! empty( $intent->error->message ) ? $intent->error->message : '' );
			}

			$status = isset( $intent->status ) ? $intent->status : '';

			if ( 'succeeded' === $status ) {
				$charge = method_exists( $gateway, 'get_latest_charge_from_intent' ) ? $gateway->get_latest_charge_from_intent( $intent ) : null;

				if ( $charge && method_exists( $gateway, 'process_response' ) ) {
					// Lets Stripe store its fee/net/charge data so its refund button works on renewal orders.
					$gateway->process_response( $charge, $order );
				}

				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SUCCESS, '', '', $charge && ! empty( $charge->id ) ? $charge->id : $intent->id );
			}

			if ( 'processing' === $status ) {
				// SEPA and other delayed methods: Stripe's webhook completes the order, and our order hook follows.
				$order->update_status( 'on-hold', __( 'Stripe is processing the renewal payment.', 'devdiggers-subscriptions-for-woocommerce' ) );
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::PENDING, __( 'Payment is processing.', 'devdiggers-subscriptions-for-woocommerce' ), 'processing', $intent->id );
			}

			if ( 'requires_action' === $status || 'requires_confirmation' === $status ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::REQUIRES_ACTION, __( 'The bank asked the customer to authenticate.', 'devdiggers-subscriptions-for-woocommerce' ), 'authentication_required', $intent->id );
			}

			$code = ! empty( $intent->last_payment_error->decline_code ) ? $intent->last_payment_error->decline_code : ( ! empty( $intent->last_payment_error->code ) ? $intent->last_payment_error->code : 'card_declined' );

			return DDWCSUB_Charge_Result::from_decline( $code, ! empty( $intent->last_payment_error->message ) ? $intent->last_payment_error->message : '' );
		}

		/**
		 * A bank debit that was still processing failed days later (Stripe's payment_intent.payment_failed webhook
		 * fails the order): settle the waiting renewal so dunning takes over.
		 *
		 * @param int            $order_id Order ID.
		 * @param \WC_Order|null $order Order.
		 * @return void
		 */
		public function debit_failed( $order_id, $order = null ) {
			$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );

			if ( ! $order || ! in_array( $order->get_payment_method(), $this->gateway_ids, true ) ) {
				return;
			}

			$engine  = new DDWCSUB_Renewal_Helper();
			$renewal = $engine->get_by_order( $order->get_id() );

			if ( ! $renewal || 'pending' !== $renewal['status'] ) {
				return;
			}

			$intent_id = (string) $order->get_meta( '_stripe_intent_id' );
			$intent    = $intent_id ? \WC_Stripe_API::retrieve( 'payment_intents/' . $intent_id ) : null;
			$error     = $intent && ! empty( $intent->last_payment_error ) ? $intent->last_payment_error : null;
			$code      = $error && ! empty( $error->decline_code ) ? $error->decline_code : ( $error && ! empty( $error->code ) ? $error->code : 'declined' );

			// Bank return reasons Stripe reports for SEPA, ACH, Bacs, ACSS and BECS debits.
			$map = [
				'debit_not_authorized'    => 'revocation_of_authorization',
				'no_account'              => 'account_closed',
				'bank_account_restricted' => 'restricted_card',
				'invalid_account_number'  => 'incorrect_number',
			];

			$engine->settle( $renewal['id'], DDWCSUB_Charge_Result::from_decline( isset( $map[ $code ] ) ? $map[ $code ] : $code, $error && ! empty( $error->message ) ? $error->message : __( 'The bank returned the debit.', 'devdiggers-subscriptions-for-woocommerce' ) ) );
		}

		/**
		 * Our idempotency key on PaymentIntent creation.
		 *
		 * @param string|null $key Key.
		 * @param array       $request Request.
		 * @return string|null
		 */
		public function filter_idempotency_key( $key, $request = [] ) {
			if ( ! $this->idempotency_key ) {
				return $key;
			}

			// One key per request body: a network retry of the same request reuses it, while Stripe's own retry
			// with a changed body (it drops Level 3 data after a 400) gets a fresh key instead of a key mismatch.
			return $this->idempotency_key . '-' . substr( md5( (string) wp_json_encode( $request ) ), 0, 10 );
		}

		/**
		 * Tag the intent as a recurring, merchant-initiated payment for this subscription.
		 *
		 * @param array     $request Request.
		 * @param \WC_Order $order Order.
		 * @return array
		 */
		public function filter_intent_request( $request, $order ) {
			$request['metadata']['ddwcsub_subscription_id'] = (string) $order->get_meta( '_ddwcsub_subscription_id' );
			$request['metadata']['payment_type']            = 'recurring';

			// Stripe rejects off_session together with setup_future_usage. Another subscription plugin still
			// active after a migration (WP Swings) adds it to orders of its products, so drop it here.
			if ( ! empty( $request['off_session'] ) ) {
				unset( $request['setup_future_usage'] );

				foreach ( isset( $request['payment_method_options'] ) ? (array) $request['payment_method_options'] : [] as $type => $options ) {
					if ( is_array( $options ) ) {
						unset( $request['payment_method_options'][ $type ]['setup_future_usage'] );
					}
				}
			}

			return $request;
		}
	}
}
