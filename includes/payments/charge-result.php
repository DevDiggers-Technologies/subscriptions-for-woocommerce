<?php
/**
 * Outcome of one charge attempt.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Payments;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Charge_Result' ) ) {
	/**
	 * Charge result class
	 */
	class DDWCSUB_Charge_Result {
		const SUCCESS         = 'success';
		const SOFT_DECLINE    = 'soft_decline';
		const HARD_DECLINE    = 'hard_decline';
		const REQUIRES_ACTION = 'requires_action';
		const MANUAL          = 'manual';
		const PENDING         = 'pending';

		/**
		 * Status.
		 *
		 * @var string
		 */
		public $status;

		/**
		 * Gateway decline code.
		 *
		 * @var string
		 */
		public $decline_code = '';

		/**
		 * Message for the log.
		 *
		 * @var string
		 */
		public $message = '';

		/**
		 * Gateway transaction ID.
		 *
		 * @var string
		 */
		public $transaction_id = '';

		/**
		 * Construct
		 *
		 * @param string $status Status.
		 * @param string $message Message.
		 * @param string $decline_code Decline code.
		 * @param string $transaction_id Transaction ID.
		 */
		public function __construct( $status, $message = '', $decline_code = '', $transaction_id = '' ) {
			$this->status         = $status;
			$this->message        = (string) $message;
			$this->decline_code   = (string) $decline_code;
			$this->transaction_id = (string) $transaction_id;
		}

		/**
		 * Whether the money moved.
		 *
		 * @return bool
		 */
		public function is_success() {
			return self::SUCCESS === $this->status;
		}

		/**
		 * Classify a gateway decline code. Hard declines are never retried (Stripe's own list); authentication
		 * requests go to the customer as a pay link.
		 *
		 * @param string $code Decline code.
		 * @param string $message Message.
		 * @return DDWCSUB_Charge_Result
		 */
		public static function from_decline( $code, $message = '' ) {
			$code = sanitize_key( $code );

			$hard = apply_filters(
				'ddwcsub_hard_decline_codes',
				[ 'incorrect_number', 'lost_card', 'pickup_card', 'stolen_card', 'revocation_of_authorization', 'revocation_of_all_authorizations', 'highest_risk_level', 'transaction_not_allowed', 'expired_card', 'invalid_account', 'card_not_supported', 'do_not_honor_permanent', 'fraudulent', 'restricted_card', 'security_violation', 'account_closed' ]
			);
			$auth = apply_filters( 'ddwcsub_authentication_decline_codes', [ 'authentication_required', 'card_velocity_exceeded_requires_auth', 'mandate_limit_exceeded' ] );

			if ( in_array( $code, $auth, true ) ) {
				return new self( self::REQUIRES_ACTION, $message, $code );
			}

			return new self( in_array( $code, $hard, true ) ? self::HARD_DECLINE : self::SOFT_DECLINE, $message, $code );
		}
	}
}
