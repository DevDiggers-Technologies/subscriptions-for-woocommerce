<?php
/**
 * PayPal (official WooCommerce PayPal Payments): merchant-initiated renewals on the PayPal wallet or card PayPal saved
 * in its vault at checkout, through PayPal's Orders API with the store's PayPal Payments connection.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments\Adapters;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Payment_Adapter;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Charge_Result;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_PayPal_Adapter' ) ) {
	/**
	 * PayPal adapter class
	 */
	class DDWCSUB_PayPal_Adapter extends DDWCSUB_Payment_Adapter {
		const GATEWAY      = 'ppcp-gateway';
		const CARD_GATEWAY = 'ppcp-credit-card-gateway';

		/**
		 * Gateway IDs.
		 *
		 * @var array
		 */
		protected $gateway_ids = [ self::GATEWAY, self::CARD_GATEWAY ];

		/**
		 * Adapter ID.
		 *
		 * @return string
		 */
		public function get_id() {
			return 'paypal';
		}

		/**
		 * PayPal Payments connected (client ID and secret saved) and one of its gateways enabled.
		 *
		 * @return bool
		 */
		public function is_available() {
			$settings = $this->settings();

			if ( ! $settings['client_id'] || ! $settings['client_secret'] || ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
				return false;
			}

			$gateways = WC()->payment_gateways()->payment_gateways();

			foreach ( $this->gateway_ids as $id ) {
				if ( isset( $gateways[ $id ] ) && 'yes' === $gateways[ $id ]->enabled ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * The PayPal Payments connection.
		 *
		 * @return array client_id, client_secret, sandbox
		 */
		protected function settings() {
			$common = (array) get_option( 'woocommerce-ppcp-data-common', [] );

			return [
				'client_id'     => isset( $common['client_id'] ) ? (string) $common['client_id'] : '',
				'client_secret' => isset( $common['client_secret'] ) ? (string) $common['client_secret'] : '',
				'sandbox'       => ! empty( $common['use_sandbox'] ) || ! empty( $common['sandbox_merchant'] ),
			];
		}

		/**
		 * API host for the connected environment.
		 *
		 * @return string
		 */
		protected function host() {
			return $this->settings()['sandbox'] ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
		}

		/**
		 * OAuth access token, cached until shortly before PayPal expires it.
		 *
		 * @return string|\WP_Error
		 */
		protected function access_token() {
			$settings = $this->settings();
			$cache    = 'ddwcsub_ppcp_token_' . md5( $settings['client_id'] . ( $settings['sandbox'] ? 's' : 'l' ) );
			$token    = get_transient( $cache );

			if ( $token ) {
				return $token;
			}

			$response = wp_remote_post(
				$this->host() . '/v1/oauth2/token',
				[
					'timeout' => 30,
					'headers' => [
						'Authorization' => 'Basic ' . base64_encode( $settings['client_id'] . ':' . $settings['client_secret'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
						'Content-Type'  => 'application/x-www-form-urlencoded',
					],
					'body'    => 'grant_type=client_credentials',
				]
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$data = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( empty( $data['access_token'] ) ) {
				return new \WP_Error( 'ddwcsub_paypal_auth', __( 'PayPal did not accept the PayPal Payments connection. Reconnect it in PayPal Payments.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'status' => (int) wp_remote_retrieve_response_code( $response ) ] );
			}

			set_transient( $cache, $data['access_token'], max( 60, (int) ( isset( $data['expires_in'] ) ? $data['expires_in'] : 3600 ) - 300 ) );

			return $data['access_token'];
		}

		/**
		 * Call the PayPal REST API.
		 *
		 * @param string     $method HTTP method.
		 * @param string     $path Path, e.g. /v2/checkout/orders.
		 * @param array|null $body JSON body.
		 * @param array      $headers Extra headers.
		 * @return array|\WP_Error Decoded body, or an error (network, or PayPal's error object as data with its status).
		 */
		public function request( $method, $path, $body = null, $headers = [] ) {
			$token = $this->access_token();

			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$args = [
				'method'  => $method,
				'timeout' => 45,
				'headers' => array_merge(
					[
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					],
					$headers
				),
			];

			if ( null !== $body ) {
				$args['body'] = wp_json_encode( $body );
			}

			$response = wp_remote_request( $this->host() . $path, $args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			$data = is_array( $data ) ? $data : [];

			if ( 401 === $code ) {
				// Revoked or rotated credentials: fetch a new token next time.
				$settings = $this->settings();
				delete_transient( 'ddwcsub_ppcp_token_' . md5( $settings['client_id'] . ( $settings['sandbox'] ? 's' : 'l' ) ) );
			}

			if ( $code >= 400 ) {
				return new \WP_Error( 'ddwcsub_paypal_api', isset( $data['message'] ) ? (string) $data['message'] : __( 'PayPal refused the request.', 'devdiggers-subscriptions-for-woocommerce' ), $data + [ 'status' => $code ] );
			}

			return $data;
		}

		/**
		 * Ask PayPal to vault the wallet or card on subscription orders (PayPal Payments only does it when its "save"
		 * settings are on), then save the vault ID on the subscriptions once the order is paid.
		 *
		 * @return void
		 */
		public function prepare_checkout() {
			add_filter( 'ppcp_create_order_request_body_data', [ $this, 'add_vault_request' ], 25, 3 );
			add_action( 'woocommerce_paypal_payments_after_order_processor', [ $this, 'after_order_paid' ], 20, 2 );
		}

		/**
		 * Vault attributes on a PayPal order that pays for a subscription.
		 *
		 * @param array  $data Order body.
		 * @param string $payment_method WC gateway ID.
		 * @param array  $request_data Checkout request data.
		 * @return array
		 */
		public function add_vault_request( $data, $payment_method = '', $request_data = [] ) {
			$order_id = isset( $request_data['order_id'] ) ? absint( $request_data['order_id'] ) : 0;
			$funding  = isset( $request_data['funding_source'] ) ? (string) $request_data['funding_source'] : '';

			if ( ! is_array( $data ) || ! $this->handles( $payment_method ) || ! ddwcsub_needs_saved_method( $order_id ? $order_id : null ) ) {
				return $data;
			}

			$source = isset( $data['payment_source'] ) ? (array) $data['payment_source'] : [];
			$key    = array_key_first( $source );

			if ( ! is_string( $key ) || '' === $key ) {
				$key = self::CARD_GATEWAY === $payment_method ? 'card' : ( $funding ? $funding : 'paypal' );
			}

			// Wallet and cards only: Venmo, Apple Pay and the rest are not set up for renewals here.
			if ( ! in_array( $key, [ 'paypal', 'card' ], true ) ) {
				return $data;
			}

			$entry = isset( $source[ $key ] ) ? (array) $source[ $key ] : [];
			$attr  = isset( $entry['attributes'] ) ? (array) $entry['attributes'] : [];

			if ( empty( $attr['vault'] ) ) {
				$attr['vault'] = [ 'store_in_vault' => 'ON_SUCCESS' ];

				if ( 'paypal' === $key ) {
					$attr['vault']['usage_type'] = 'MERCHANT';
				}

				$customer = get_current_user_id() ? get_user_meta( get_current_user_id(), '_ppcp_target_customer_id', true ) : '';

				if ( $customer && empty( $attr['customer'] ) ) {
					$attr['customer'] = [ 'id' => $customer ];
				}
			}

			$entry['attributes']    = $attr;
			$source[ $key ]         = $entry;
			$data['payment_source'] = $source;

			return $data;
		}

		/**
		 * PayPal Payments finished a paid order: keep its vault ID and save it on the order's subscriptions (they were
		 * started a moment earlier, before PayPal returned the vault).
		 *
		 * @param \WC_Order $order Order.
		 * @param object    $paypal_order PayPal Payments order object.
		 * @return void
		 */
		public function after_order_paid( $order, $paypal_order ) {
			if ( ! $order instanceof \WC_Order || ! is_object( $paypal_order ) || ! method_exists( $paypal_order, 'payment_source' ) ) {
				return;
			}

			$source = $paypal_order->payment_source();

			if ( ! $source || ! method_exists( $source, 'properties' ) ) {
				return;
			}

			$props = $source->properties();
			$vault = isset( $props->attributes->vault->id ) ? (string) $props->attributes->vault->id : '';
			$ids   = array_map( 'absint', (array) $order->get_meta( '_ddwcsub_subscription_ids' ) );

			foreach ( $order->get_meta( '_ddwcsub_subscription_id', false ) as $meta ) {
				$ids[] = absint( $meta->value );
			}

			$ids = array_unique( array_filter( $ids ) );

			if ( ! $vault ) {
				// The buyer paid without saving PayPal (or the method cannot be saved): say so once, on new subscriptions.
				foreach ( $ids as $id ) {
					$subscription = ddwcsub_get_subscription( $id );

					if ( $subscription && $subscription->is_manual() && (int) $subscription->get( 'parent_order_id' ) === $order->get_id() && ! $subscription->get( 'renewal_count' ) ) {
						ddwcsub_log( $id, 'note', __( 'PayPal did not save a payment method for this subscription, so renewals use pay links. The customer can save one when paying a renewal.', 'devdiggers-subscriptions-for-woocommerce' ) );
					}
				}

				return;
			}

			$name = method_exists( $source, 'name' ) ? (string) $source->name() : 'paypal';

			$order->update_meta_data( '_ddwcsub_paypal_vault_id', $vault );
			$order->update_meta_data( '_ddwcsub_paypal_source', 'card' === $name ? 'card' : 'paypal' );

			if ( 'card' === $name ) {
				$label = trim( ( isset( $props->brand ) ? ucfirst( strtolower( (string) $props->brand ) ) : '' ) . ' ' . ( isset( $props->last_digits ) ? '•••• ' . $props->last_digits : '' ) );
				$order->update_meta_data( '_ddwcsub_paypal_label', $label );
			} elseif ( ! empty( $props->email_address ) ) {
				$order->update_meta_data( '_ddwcsub_paypal_label', (string) $props->email_address );
			}

			$order->save();

			foreach ( $ids as $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription || $subscription->has_status( [ 'pending', 'cancelled', 'expired' ] ) || $subscription->get_meta( '_payment_method_id' ) === $vault ) {
					continue;
				}

				if ( $this->capture_payment_method( $order, $subscription ) ) {
					ddwcsub_log( $id, 'note', __( 'PayPal saved the payment method. Renewals are charged automatically.', 'devdiggers-subscriptions-for-woocommerce' ) );
				}
			}
		}

		/**
		 * PayPal Payments marks the order paid first and reports the vault right after (after_order_paid() then saves
		 * it, or notes that nothing was saved).
		 *
		 * @param \WC_Order $order Order.
		 * @return bool
		 */
		public function reports_method_later( $order ) {
			return $this->handles( $order->get_payment_method() ) && $order->get_meta( '_ppcp_paypal_order_id' ) && ! $order->get_meta( '_ddwcsub_paypal_vault_id' );
		}

		/**
		 * Vault ID present.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function supports_automatic( DDWCSUB_Subscription $subscription ) {
			return (bool) $subscription->get_meta( '_payment_method_id' );
		}

		/**
		 * Copy the vault ID PayPal returned for a paid order. Returns false when there is none yet (PayPal Payments
		 * reports it right after the order is marked paid, and after_order_paid() fills it in then).
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return bool
		 */
		public function capture_payment_method( $order, DDWCSUB_Subscription $subscription ) {
			$vault = (string) $order->get_meta( '_ddwcsub_paypal_vault_id' );

			if ( ! $vault ) {
				return false;
			}

			$subscription->update_meta( '_payment_method_id', $vault );
			$subscription->update_meta( '_paypal_source', $order->get_meta( '_ddwcsub_paypal_source' ) ? $order->get_meta( '_ddwcsub_paypal_source' ) : 'paypal' );
			$subscription->update_meta( '_paypal_label', (string) $order->get_meta( '_ddwcsub_paypal_label' ) );
			$subscription->delete_meta( '_card_expiry_warned' );

			if ( $order->get_transaction_id() ) {
				$subscription->update_meta( '_paypal_last_capture', $order->get_transaction_id() );
			}

			$token = $this->find_token( $subscription->get_customer_id(), $vault );

			if ( $token ) {
				$subscription->update_meta( '_payment_token_id', $token->get_id() );
			} else {
				$subscription->delete_meta( '_payment_token_id' );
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
		 * Use a token PayPal Payments saved (wallet or card).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param \WC_Payment_Token    $token Token.
		 * @return void
		 */
		protected function store_token( DDWCSUB_Subscription $subscription, $token ) {
			parent::store_token( $subscription, $token );

			$card = $token instanceof \WC_Payment_Token_CC;

			$subscription->update_meta( '_paypal_source', $card ? 'card' : 'paypal' );
			$subscription->update_meta( '_paypal_label', wp_strip_all_tags( $token->get_display_name() ) );
			// A different card: its first merchant charge has no earlier PayPal capture to point at.
			$subscription->delete_meta( '_paypal_last_capture' );
		}

		/**
		 * "PayPal (email)" or the card, from what PayPal returned.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return string
		 */
		public function get_method_label( DDWCSUB_Subscription $subscription ) {
			$label = (string) $subscription->get_meta( '_paypal_label' );

			if ( $label ) {
				/* translators: %s: PayPal email or card */
				return 'card' === $subscription->get_meta( '_paypal_source' ) ? $label : sprintf( __( 'PayPal (%s)', 'devdiggers-subscriptions-for-woocommerce' ), $label );
			}

			return parent::get_method_label( $subscription );
		}

		/**
		 * Charge the vaulted wallet or card. PayPal-Request-Id makes a retry of the same attempt return the first
		 * result instead of charging again.
		 *
		 * @param \WC_Order            $order Order.
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $idempotency_key Key.
		 * @return DDWCSUB_Charge_Result
		 */
		public function charge( $order, DDWCSUB_Subscription $subscription, $idempotency_key ) {
			$vault = (string) $subscription->get_meta( '_payment_method_id' );

			if ( ! $vault || ! $this->is_available() ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SOFT_DECLINE, __( 'PayPal Payments is not available.', 'devdiggers-subscriptions-for-woocommerce' ), 'gateway_unavailable' );
			}

			$source   = (string) $subscription->get_meta( '_paypal_source' );
			$card     = 'card' === $source || ( '' === $source && self::CARD_GATEWAY === $subscription->get_payment_method() );
			$currency = $order->get_currency();
			$decimals = in_array( $currency, [ 'HUF', 'JPY', 'TWD' ], true ) ? 0 : 2;

			if ( $card ) {
				$stored = [
					'payment_initiator' => 'MERCHANT',
					'payment_type'      => 'RECURRING',
					'usage'             => 'SUBSEQUENT',
				];

				if ( $subscription->get_meta( '_paypal_last_capture' ) ) {
					$stored['previous_transaction_reference'] = (string) $subscription->get_meta( '_paypal_last_capture' );
				}

				$source = [
					'card' => [
						'vault_id'          => $vault,
						'stored_credential' => $stored,
					],
				];
			} else {
				$source = [ 'paypal' => [ 'vault_id' => $vault ] ];
			}

			$body = [
				'intent'         => 'CAPTURE',
				'purchase_units' => [
					[
						'reference_id' => 'ddwcsub-' . $subscription->get_id(),
						'custom_id'    => (string) $order->get_id(),
						/* translators: 1: subscription ID, 2: order number */
						'description'  => substr( sprintf( __( 'Subscription #%1$s renewal, order #%2$s', 'devdiggers-subscriptions-for-woocommerce' ), $subscription->get_id(), $order->get_order_number() ), 0, 127 ),
						'amount'       => [
							'currency_code' => $currency,
							'value'         => number_format( (float) $order->get_total(), $decimals, '.', '' ),
						],
					],
				],
				'payment_source' => $source,
			];

			$response = $this->request(
				'POST',
				'/v2/checkout/orders',
				$body,
				[
					'PayPal-Request-Id' => substr( $idempotency_key, 0, 108 ),
					'Prefer'            => 'return=representation',
				]
			);

			if ( is_wp_error( $response ) ) {
				return $this->error_result( $response );
			}

			$capture = isset( $response['purchase_units'][0]['payments']['captures'][0] ) ? (array) $response['purchase_units'][0]['payments']['captures'][0] : [];
			$status  = isset( $capture['status'] ) ? (string) $capture['status'] : '';
			$id      = isset( $capture['id'] ) ? (string) $capture['id'] : '';

			if ( ! empty( $response['id'] ) ) {
				// What PayPal Payments reads to refund this order from its own Refund button.
				$order->update_meta_data( '_ppcp_paypal_order_id', (string) $response['id'] );
				$order->update_meta_data( '_ppcp_paypal_intent', 'CAPTURE' );
				$order->update_meta_data( '_ppcp_paypal_payment_mode', $this->settings()['sandbox'] ? 'sandbox' : 'live' );
				$order->update_meta_data( '_ppcp_paypal_payment_source', $card ? 'card' : 'paypal' );
				$order->save();
			}

			if ( 'COMPLETED' === $status ) {
				$subscription->update_meta( '_paypal_last_capture', $id );

				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SUCCESS, '', '', $id );
			}

			if ( 'PENDING' === $status ) {
				// ponytail: a pending capture (eCheck, review) goes to the admin's review list; no polling of PayPal.
				$reason = isset( $capture['status_details']['reason'] ) ? (string) $capture['status_details']['reason'] : '';

				/* translators: %s: PayPal reason code */
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::PENDING, sprintf( __( 'PayPal holds the payment as pending (%s). Check it in your PayPal account.', 'devdiggers-subscriptions-for-woocommerce' ), $reason ? $reason : 'PENDING' ), 'review', $id );
			}

			if ( isset( $response['status'] ) && 'PAYER_ACTION_REQUIRED' === $response['status'] ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::REQUIRES_ACTION, __( 'PayPal asked the customer to approve the payment.', 'devdiggers-subscriptions-for-woocommerce' ), 'authentication_required' );
			}

			/* translators: %s: PayPal capture status */
			return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SOFT_DECLINE, sprintf( __( 'PayPal did not complete the payment (%s).', 'devdiggers-subscriptions-for-woocommerce' ), $status ? $status : __( 'no capture', 'devdiggers-subscriptions-for-woocommerce' ) ), $status ? strtolower( $status ) : 'declined', $id );
		}

		/**
		 * Classify a refused or failed Orders API call.
		 *
		 * @param \WP_Error $error Error.
		 * @return DDWCSUB_Charge_Result
		 */
		protected function error_result( \WP_Error $error ) {
			$data   = (array) $error->get_error_data();
			$code   = isset( $data['status'] ) ? (int) $data['status'] : 0;
			$issue  = isset( $data['details'][0]['issue'] ) ? (string) $data['details'][0]['issue'] : ( isset( $data['name'] ) ? (string) $data['name'] : '' );
			$detail = isset( $data['details'][0]['description'] ) ? (string) $data['details'][0]['description'] : $error->get_error_message();

			// No HTTP answer, a server error or a request still running at PayPal: the outcome is unknown, never guess.
			if ( 0 === $code || $code >= 500 || 'PREVIOUS_REQUEST_IN_PROGRESS' === $issue ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::PENDING, $detail ? $detail : __( 'No answer from PayPal.', 'devdiggers-subscriptions-for-woocommerce' ), 'no_response' );
			}

			if ( 'PAYER_ACTION_REQUIRED' === $issue ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::REQUIRES_ACTION, $detail, 'authentication_required' );
			}

			// The saved method is gone at PayPal: asking again will never work, the customer has to pay or add a new one.
			$dead = [ 'INVALID_VAULT_ID', 'TOKEN_ID_NOT_FOUND', 'TOKEN_EXPIRED', 'AGREEMENT_ALREADY_CANCELLED', 'CARD_EXPIRED', 'PAYMENT_SOURCE_CANNOT_BE_USED' ];

			if ( in_array( $issue, $dead, true ) ) {
				return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::HARD_DECLINE, $detail, strtolower( $issue ) );
			}

			return new DDWCSUB_Charge_Result( DDWCSUB_Charge_Result::SOFT_DECLINE, $detail, $issue ? strtolower( $issue ) : 'declined' );
		}
	}
}
