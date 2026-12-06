<?php
/**
 * Base payment adapter: saved-token behavior shared by token gateways (WooCommerce payment tokens).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Payment_Adapter' ) ) {
	/**
	 * Payment adapter base class
	 */
	abstract class DDWCSUB_Payment_Adapter implements DDWCSUB_Payment_Adapter_Interface {
		/**
		 * Gateway IDs this adapter charges.
		 *
		 * @var array
		 */
		protected $gateway_ids = [];

		/**
		 * Whether the adapter charges this gateway.
		 *
		 * @param string $gateway_id Gateway ID.
		 * @return bool
		 */
		public function handles( $gateway_id ) {
			return in_array( $gateway_id, $this->gateway_ids, true );
		}

		/**
		 * Nothing to prepare by default.
		 *
		 * @return void
		 */
		public function prepare_checkout() {}

		/**
		 * Plain-text note for the admin subscription screen (e.g. the gateway bills on its own schedule). None by default.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return string
		 */
		public function admin_notice( DDWCSUB_Subscription $subscription ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Overridden by adapters that bill on their own.
			return '';
		}

		/**
		 * Customer actions this payment method cannot follow for a subscription (e.g. a gateway that runs its own
		 * billing schedule). None by default.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return string[]
		 */
		public function locked_actions( DDWCSUB_Subscription $subscription ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Overridden by adapters that lock actions.
			return [];
		}

		/**
		 * The WooCommerce payment token saved on the subscription.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return \WC_Payment_Token|null
		 */
		protected function get_token( DDWCSUB_Subscription $subscription ) {
			$token_id = absint( $subscription->get_meta( '_payment_token_id' ) );
			$token    = $token_id ? \WC_Payment_Tokens::get( $token_id ) : null;

			return $token && $this->handles( $token->get_gateway_id() ) ? $token : null;
		}

		/**
		 * Label from the saved token.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return string
		 */
		public function get_method_label( DDWCSUB_Subscription $subscription ) {
			$token = $this->get_token( $subscription );

			if ( $token ) {
				return wp_strip_all_tags( $token->get_display_name() );
			}

			return (string) $subscription->get( 'payment_method_title' );
		}

		/**
		 * Expiry from a card token.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return int
		 */
		public function get_expiry( DDWCSUB_Subscription $subscription ) {
			$token = $this->get_token( $subscription );

			if ( ! $token instanceof \WC_Payment_Token_CC || ! $token->get_expiry_year() ) {
				return 0;
			}

			// Cards are valid through the last day of the expiry month.
			return (int) gmmktime( 23, 59, 59, (int) $token->get_expiry_month() + 1, 0, (int) $token->get_expiry_year() );
		}

		/**
		 * Saved tokens of a user for this adapter's gateways.
		 *
		 * @param int $user_id User ID.
		 * @return array token ID => label
		 */
		public function get_saved_methods( $user_id ) {
			$methods = [];

			if ( ! $user_id ) {
				return $methods;
			}

			foreach ( $this->gateway_ids as $gateway_id ) {
				foreach ( \WC_Payment_Tokens::get_customer_tokens( $user_id, $gateway_id ) as $token ) {
					$methods[ $token->get_id() ] = wp_strip_all_tags( $token->get_display_name() );
				}
			}

			return $methods;
		}

		/**
		 * Use one of the customer's saved tokens.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param int                  $token_id Token ID.
		 * @return bool
		 */
		public function set_saved_method( DDWCSUB_Subscription $subscription, $token_id ) {
			$token = \WC_Payment_Tokens::get( absint( $token_id ) );

			if ( ! $token || ! $this->handles( $token->get_gateway_id() ) || (int) $token->get_user_id() !== $subscription->get_customer_id() ) {
				return false;
			}

			$this->store_token( $subscription, $token );

			ddwcsub_subscriptions()->update(
				$subscription->get_id(),
				[
					'payment_method'  => $token->get_gateway_id(),
					'requires_manual' => 0,
				]
			);

			return true;
		}

		/**
		 * Save a token on the subscription.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param \WC_Payment_Token    $token Token.
		 * @return void
		 */
		protected function store_token( DDWCSUB_Subscription $subscription, $token ) {
			$subscription->update_meta( '_payment_token_id', $token->get_id() );
			$subscription->update_meta( '_payment_method_id', $token->get_token() );
			$subscription->delete_meta( '_card_expiry_warned' );
		}

		/**
		 * Find a user's token by its gateway reference (e.g. pm_…).
		 *
		 * @param int    $user_id User ID.
		 * @param string $reference Gateway reference.
		 * @return \WC_Payment_Token|null
		 */
		protected function find_token( $user_id, $reference ) {
			if ( ! $user_id || ! $reference ) {
				return null;
			}

			foreach ( $this->gateway_ids as $gateway_id ) {
				foreach ( \WC_Payment_Tokens::get_customer_tokens( $user_id, $gateway_id ) as $token ) {
					if ( $token->get_token() === $reference ) {
						return $token;
					}
				}
			}

			return null;
		}
	}
}
