<?php
/**
 * Everything a customer or the store can do to a subscription. My Account and the admin screen both call these
 * methods, so the rules are enforced in one place.
 *
 * Context keys: channel (portal|admin|system), as_customer (apply the store's customer rules).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Subscription;

use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Schedule\DDWCSUB_Schedule_Helper;
use WP_Error;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Actions_Helper' ) ) {
	/**
	 * Actions helper class
	 */
	class DDWCSUB_Actions_Helper {
		/**
		 * Customer actions and their settings.
		 *
		 * @return array action => setting key
		 */
		public static function customer_actions() {
			return [
				'resume'         => '', // Customer pause is Pro; resume restarts one the store paused.
				'address'        => 'allow_address',
				'payment_method' => 'allow_payment_update',
				'resubscribe'    => 'allow_resubscribe',
				'cancel'         => '',
				'reactivate'     => '',
				'withdraw'       => '',
			];
		}

		/**
		 * Whether a customer may take an action now. Cancel is always available (law: same channel, online).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $action Action.
		 * @return true|WP_Error
		 */
		public function can( DDWCSUB_Subscription $subscription, $action ) {
			global $ddwcsub_configuration;

			$map = self::customer_actions();

			if ( ! isset( $map[ $action ] ) ) {
				return new WP_Error( 'ddwcsub_unknown_action', __( 'This action is not available.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( $map[ $action ] && 'yes' !== $ddwcsub_configuration[ $map[ $action ] ] ) {
				return new WP_Error( 'ddwcsub_not_allowed', __( 'The store does not allow this change online. Please contact us.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$states = [
				'resume'         => [ 'paused' ],
				'address'        => [ 'active', 'paused', 'past_due', 'on_hold', 'pending_cancel' ],
				'payment_method' => [ 'active', 'paused', 'past_due', 'on_hold', 'pending_cancel' ],
				'cancel'         => [ 'pending', 'active', 'past_due', 'on_hold', 'paused' ],
				'reactivate'     => [ 'pending_cancel' ],
				'resubscribe'    => [ 'cancelled', 'expired' ],
				'withdraw'       => [ 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ],
			];

			$adapter = ddwcsub_payments()->get_for_subscription( $subscription );

			if ( $adapter && method_exists( $adapter, 'locked_actions' ) && in_array( $action, $adapter->locked_actions( $subscription ), true ) ) {
				return new WP_Error( 'ddwcsub_locked_by_gateway', __( 'Your card provider bills this subscription on a fixed schedule, so this change is not possible online. Please contact us.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( ! $subscription->has_status( $states[ $action ] ) ) {
				return new WP_Error( 'ddwcsub_wrong_status', __( 'This change is not possible for the subscription right now.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			// Never paid (unpaid first order canceled): subscribing "again" would skip the sign-up fee.
			if ( 'resubscribe' === $action && ! $subscription->get( 'last_payment_gmt' ) ) {
				return new WP_Error( 'ddwcsub_never_paid', __( 'This subscription never started. Choose a plan on the product page instead.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( 'withdraw' === $action && ! ddwcsub_withdrawal_open( $subscription ) ) {
				return new WP_Error( 'ddwcsub_withdrawal_closed', __( 'The withdrawal period for this subscription has ended. You can still cancel it.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			/**
			 * Final say on a customer action.
			 *
			 * @param true|WP_Error        $allowed Allowed.
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param string               $action Action.
			 */
			return apply_filters( 'ddwcsub_customer_can', true, $subscription, $action );
		}

		/**
		 * Run an action by name with request args (My Account).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $action Action.
		 * @param array                $args Sanitized args.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function run( DDWCSUB_Subscription $subscription, $action, $args = [], $context = [] ) {
			$context = wp_parse_args(
				$context,
				[
					'channel'     => 'portal',
					'as_customer' => true,
				]
			);

			if ( $context['as_customer'] ) {
				$allowed = $this->can( $subscription, $action );

				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
			}

			switch ( $action ) {
				case 'resume':
					return $this->resume( $subscription, $context );
				case 'address':
					return $this->update_address( $subscription, isset( $args['type'] ) ? $args['type'] : 'shipping', isset( $args['address'] ) ? (array) $args['address'] : [], $context );
				case 'payment_method':
					return $this->set_payment_method( $subscription, isset( $args['token_id'] ) ? absint( $args['token_id'] ) : 0, $context );
				case 'cancel':
					return $this->cancel( $subscription, isset( $args['when'] ) ? $args['when'] : '', isset( $args['reason'] ) ? $args['reason'] : '', $context );
				case 'reactivate':
					return $this->reactivate( $subscription, $context );
				case 'withdraw':
					return $this->withdraw( $subscription, $context );
			}

			return new WP_Error( 'ddwcsub_unknown_action', __( 'This action is not available.', 'devdiggers-subscriptions-for-woocommerce' ) );
		}

		/**
		 * Pause for a number of billing cycles (store admin). Renewals stop; they start again on the resume date.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param int                  $cycles Cycles to pause.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function pause( DDWCSUB_Subscription $subscription, $cycles, $context = [] ) {
			$cycles = max( 1, absint( $cycles ) );

			$next   = $subscription->get( 'next_payment_gmt' ) ? $subscription->get( 'next_payment_gmt' ) : ddwcsub_gmt();
			$resume = DDWCSUB_Schedule_Helper::add( $next, $subscription->get_period(), $subscription->get_interval(), absint( $subscription->get_meta( '_anchor_day' ) ), $cycles );

			ddwcsub_subscriptions()->update(
				$subscription->get_id(),
				[
					'paused_until_gmt' => $resume,
					'next_payment_gmt' => $resume,
				]
			);
			// Remembered so an early resume only moves the date by the time actually spent paused.
			$subscription->update_meta(
				'_pause_base',
				[
					'next' => $next,
					'at'   => ddwcsub_now(),
				]
			);

			$note = sprintf(
				/* translators: 1: cycles, 2: date */
				_n( 'Paused for %1$d cycle. Renewals start again on %2$s.', 'Paused for %1$d cycles. Renewals start again on %2$s.', $cycles, 'devdiggers-subscriptions-for-woocommerce' ),
				$cycles,
				ddwcsub_format_date( $resume )
			);

			if ( ! ddwcsub_subscriptions()->transition( $subscription, 'paused', $note, $context ) ) {
				ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'next_payment_gmt' => $next ] );
				$subscription->delete_meta( '_pause_base' );
				return new WP_Error( 'ddwcsub_failed', __( 'The subscription could not be paused.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_send_email( 'paused', ddwcsub_get_subscription( $subscription->get_id() ) );

			return true;
		}

		/**
		 * Resume a paused subscription. The next payment keeps its date if it is still ahead, else it is due now.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function resume( DDWCSUB_Subscription $subscription, $context = [] ) {
			$next = ddwcsub_ts( $subscription->get( 'next_payment_gmt' ) );
			$base = $subscription->get_meta( '_pause_base' );

			// Early resume: the old date plus the paused time, never the full pause length (pause and resume must not buy free time).
			if ( is_array( $base ) && ! empty( $base['next'] ) && ! empty( $base['at'] ) ) {
				$earned = ddwcsub_ts( $base['next'] ) + max( 0, ddwcsub_now() - (int) $base['at'] );

				if ( $next && $earned < $next ) {
					$next = $earned;
					ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'next_payment_gmt' => ddwcsub_gmt( max( $earned, ddwcsub_now() ) ) ] );
				}
			}
			$subscription->delete_meta( '_pause_base' );

			if ( ! $next || $next < ddwcsub_now() ) {
				ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'next_payment_gmt' => ddwcsub_gmt() ] );
			}

			if ( ! ddwcsub_subscriptions()->transition( $subscription, 'active', __( 'Subscription resumed.', 'devdiggers-subscriptions-for-woocommerce' ), $context ) ) {
				return new WP_Error( 'ddwcsub_failed', __( 'The subscription could not be resumed.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_send_email( 'resumed', ddwcsub_get_subscription( $subscription->get_id() ) );

			return true;
		}

		/**
		 * Cart items to subscribe again to an ended subscription: same products and frequency, today's plan price
		 * when the product still offers that frequency, never a second trial or sign-up fee.
		 *
		 * @param DDWCSUB_Subscription $subscription Ended subscription.
		 * @return array [ [ product_id, variation_id, quantity, ddwcsub ] ] (items whose product is gone are left out)
		 */
		public function resubscribe_items( DDWCSUB_Subscription $subscription ) {
			$items = [];

			foreach ( $subscription->get_items( 'line' ) as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );

				if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
					continue;
				}

				$plan = DDWCSUB_Plan_Helper::find( $product, $subscription->get_period(), $subscription->get_interval() );

				if ( ! $plan ) {
					// The product no longer offers this frequency: keep the old terms at the old price.
					$plan = DDWCSUB_Plan_Helper::normalize(
						[
							'period'        => $subscription->get_period(),
							'interval'      => $subscription->get_interval(),
							'discount_type' => 'price',
							'discount'      => (float) $item['price'],
						]
					);
				}

				$plan['trial_length'] = 0;
				$plan['signup_fee']   = 0;
				$data                 = [
					'plan'        => $plan,
					'key'         => DDWCSUB_Plan_Helper::key( $plan ),
					'resubscribe' => $subscription->get_id(),
				];

				$items[] = [
					'product_id'   => (int) $item['product_id'],
					'variation_id' => (int) $item['variation_id'],
					'quantity'     => max( 1, (int) $item['quantity'] ),
					'ddwcsub'      => $data,
				];
			}

			return $items;
		}

		/**
		 * Move the next payment to a chosen date.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $date Local date "Y-m-d".
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function reschedule( DDWCSUB_Subscription $subscription, $date, $context = [] ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Same signature for every action.
			$current = $subscription->get( 'next_payment_gmt' );

			if ( ! ddwcsub_is_date( $date ) || ! $current ) {
				return new WP_Error( 'ddwcsub_bad_date', __( 'Choose a valid date.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			// Keep the renewal's time of day; the new day is in the store's time zone.
			$local = ( new \DateTimeImmutable( $current, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
			$parts = array_map( 'absint', explode( '-', $date ) );
			$new   = $local->setDate( $parts[0], $parts[1], $parts[2] );
			$ts    = $new->getTimestamp();

			if ( $ts <= ddwcsub_now() + DAY_IN_SECONDS ) {
				return new WP_Error( 'ddwcsub_bad_date', __( 'Choose a date from tomorrow on.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( ddwcsub_gmt( $ts ) === $current ) { // Same day: nothing to change or log.
				return true;
			}

			$gmt = ddwcsub_gmt( $ts );

			ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'next_payment_gmt' => $gmt ] );
			$subscription->update_meta( '_anchor_day', (int) $new->format( 'j' ) );

			ddwcsub_log(
				$subscription->get_id(),
				'action',
				sprintf(
					/* translators: 1: old date, 2: new date */
					__( 'Next renewal moved from %1$s to %2$s.', 'devdiggers-subscriptions-for-woocommerce' ),
					ddwcsub_format_date( $current ),
					ddwcsub_format_date( $gmt )
				),
				[ 'data' => [ 'action' => 'reschedule' ] ]
			);

			return true;
		}

		/**
		 * Update the shipping or billing address of a subscription.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $type shipping|billing.
		 * @param array                $address Address fields.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function update_address( DDWCSUB_Subscription $subscription, $type, $address, $context = [] ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Same signature for every action (run()).
			$type   = 'billing' === $type ? 'billing' : 'shipping';
			$fields = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ];

			if ( 'billing' === $type ) {
				$fields[] = 'email';
			}

			$clean = $subscription->get_address( $type );

			foreach ( $fields as $field ) {
				if ( isset( $address[ $field ] ) ) {
					$clean[ $field ] = 'email' === $field ? sanitize_email( $address[ $field ] ) : sanitize_text_field( $address[ $field ] );
				}
			}

			if ( empty( $clean['address_1'] ) || empty( $clean['country'] ) || ! array_key_exists( $clean['country'], WC()->countries->get_allowed_countries() + WC()->countries->get_shipping_countries() ) ) {
				return new WP_Error( 'ddwcsub_bad_address', __( 'Enter the street address and a country we ship to.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_subscriptions()->update( $subscription->get_id(), [ $type . '_address' => $clean ] );

			ddwcsub_log(
				$subscription->get_id(),
				'action',
				'billing' === $type ? __( 'Billing address updated.', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'Shipping address updated.', 'devdiggers-subscriptions-for-woocommerce' ),
				[ 'data' => [ 'action' => 'address' ] ]
			);

			return true;
		}

		/**
		 * Switch to one of the customer's saved payment methods; an open failed renewal is retried with it.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param int                  $token_id Token ID.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function set_payment_method( DDWCSUB_Subscription $subscription, $token_id, $context = [] ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Same signature for every action (run()).
			$token   = \WC_Payment_Tokens::get( $token_id );
			$adapter = $token ? ddwcsub_payments()->get_for_gateway( $token->get_gateway_id() ) : null;

			if ( ! $adapter || ! $adapter->set_saved_method( $subscription, $token_id ) ) {
				return new WP_Error( 'ddwcsub_bad_method', __( 'Choose one of your saved payment methods.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_log(
				$subscription->get_id(),
				'action',
				sprintf(
					/* translators: %s: payment method */
					__( 'Payment method changed to %s.', 'devdiggers-subscriptions-for-woocommerce' ),
					wp_strip_all_tags( $token->get_display_name() )
				),
				[ 'data' => [ 'action' => 'payment_method' ] ]
			);

			( new DDWCSUB_Renewal_Helper() )->retry_after_method_change( $subscription->get_id() );

			do_action( 'ddwcsub_payment_method_changed', ddwcsub_get_subscription( $subscription->get_id() ) );

			return true;
		}

		/**
		 * Charge the next renewal now.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function renew_now( DDWCSUB_Subscription $subscription, $context = [] ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Same signature for every action (run()).
			$local = ( new \DateTimeImmutable( '@' . ddwcsub_now() ) )->setTimezone( wp_timezone() );
			$subscription->update_meta( '_anchor_day', (int) $local->format( 'j' ) );

			$renewal_id = ( new DDWCSUB_Renewal_Helper() )->renew_now( $subscription );

			if ( ! $renewal_id ) {
				return new WP_Error( 'ddwcsub_failed', __( 'The renewal could not be started.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$renewal = ( new DDWCSUB_Renewal_Helper() )->get( $renewal_id );

			if ( $renewal && 'succeeded' !== $renewal['status'] && 'manual' !== $renewal['status'] ) {
				return new WP_Error( 'ddwcsub_payment_failed', __( 'The payment did not go through. Check your payment method or use the pay link we emailed you.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			return true;
		}

		/**
		 * Resume as the store: an On hold subscription is reactivated (its next payment brought to now if it has
		 * passed), a Paused one resumes as usual.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function resume_by_store( DDWCSUB_Subscription $subscription, $context = [] ) {
			if ( ! $subscription->has_status( 'on_hold' ) ) {
				return $this->resume( $subscription, $context );
			}

			$next = ddwcsub_ts( $subscription->get( 'next_payment_gmt' ) );

			if ( ! $next || $next < ddwcsub_now() ) {
				ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'next_payment_gmt' => ddwcsub_gmt() ] );
			}

			return ddwcsub_subscriptions()->transition( $subscription, 'active', __( 'Reactivated by the store.', 'devdiggers-subscriptions-for-woocommerce' ) ) ? true : new WP_Error( 'ddwcsub_failed', __( 'Could not reactivate.', 'devdiggers-subscriptions-for-woocommerce' ) );
		}

		/**
		 * Cancel. Customers cancel at the end of the paid period (or at once, setting); with a minimum term the
		 * cancellation takes effect when the term is served. The cancel itself is never refused.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $when end|now ('' = store default).
		 * @param string               $reason Reason slug.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function cancel( DDWCSUB_Subscription $subscription, $when = '', $reason = '', $context = [] ) {
			global $ddwcsub_configuration;

			$reason  = sanitize_key( $reason );
			$context = array_merge( (array) $context, [ 'reason' => $reason ] );

			if ( ! empty( $context['as_customer'] ) || '' === $when ) {
				$when = 'immediately' === $ddwcsub_configuration['cancel_timing'] ? 'now' : 'end';
			}

			$end = $subscription->get( 'next_payment_gmt' );

			// Minimum term: the last committed renewal is still charged, then it ends.
			$min = absint( $ddwcsub_configuration['min_renewals_before_cancel'] );

			if ( ( ! empty( $context['as_customer'] ) || ! empty( $context['min_term'] ) ) && $min && (int) $subscription->get( 'renewal_count' ) < $min && $end ) {
				// The committed renewals are still charged; the subscription ends when the last committed period runs out.
				$end  = DDWCSUB_Schedule_Helper::add( $end, $subscription->get_period(), $subscription->get_interval(), absint( $subscription->get_meta( '_anchor_day' ) ), $min - (int) $subscription->get( 'renewal_count' ) );
				$when = 'end';

				if ( $end !== $subscription->get( 'next_payment_gmt' ) ) {
					// Renewals continue until the term is served; the end date is set now.
					ddwcsub_subscriptions()->update( $subscription->get_id(), [ 'end_gmt' => $end ] );
					$subscription->update_meta( '_cancel_requested', ddwcsub_gmt() );
					$subscription->update_meta( '_cancel_reason', $reason );

					ddwcsub_log(
						$subscription->get_id(),
						'status',
						sprintf(
							/* translators: %s: date */
							__( 'Cancellation requested. The minimum term ends on %s; the subscription ends then.', 'devdiggers-subscriptions-for-woocommerce' ),
							ddwcsub_format_date( $end )
						),
						[
							'data' => [
								'reason'  => $reason,
								'channel' => isset( $context['channel'] ) ? $context['channel'] : '',
								'to'      => 'cancel_scheduled',
							],
						]
					);
					ddwcsub_send_email( 'cancelled', ddwcsub_get_subscription( $subscription->get_id() ), [ 'end' => $end ] );
					return true;
				}
			}

			if ( 'end' === $when && $end && $subscription->has_status( [ 'active', 'paused' ] ) ) {
				ddwcsub_subscriptions()->update(
					$subscription->get_id(),
					[
						'end_gmt'          => $end,
						'next_payment_gmt' => null,
					]
				);

				/* translators: %s: date */
				$done = ddwcsub_subscriptions()->transition( $subscription, 'pending_cancel', sprintf( __( 'Canceled by request. It stays active until %s and will not renew.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $end ) ), $context );

				if ( ! $done ) {
					ddwcsub_subscriptions()->update(
						$subscription->get_id(),
						[
							'end_gmt'          => null,
							'next_payment_gmt' => $end,
						]
					);
				}
			} else {
				$done = ddwcsub_subscriptions()->transition( $subscription, 'cancelled', __( 'Canceled by request.', 'devdiggers-subscriptions-for-woocommerce' ), $context );

				// Unpaid renewal orders of a canceled subscription can no longer be paid.
				foreach ( ( new DDWCSUB_Renewal_Helper() )->get_open( $subscription->get_id() ) as $renewal ) {
					$order = $renewal['order_id'] ? wc_get_order( $renewal['order_id'] ) : false;

					if ( $order && ! $order->is_paid() ) {
						$order->update_status( 'cancelled', __( 'Subscription canceled.', 'devdiggers-subscriptions-for-woocommerce' ) );
					}
				}
			}

			if ( ! $done ) {
				return new WP_Error( 'ddwcsub_failed', __( 'The subscription could not be canceled. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$subscription->update_meta( '_cancel_reason', $reason );

			// Marks a cancellation the customer (or the store for them) asked for: win-back emails follow only these.
			if ( ! $subscription->get_meta( '_cancel_requested' ) ) {
				$subscription->update_meta( '_cancel_requested', ddwcsub_gmt() );
			}

			$fresh = ddwcsub_get_subscription( $subscription->get_id() );

			ddwcsub_send_email( 'cancelled', $fresh, [ 'end' => $fresh->get( 'end_gmt' ) ] );
			ddwcsub_send_email( 'admin_cancelled', $fresh, [ 'reason' => $reason ] );

			return true;
		}

		/**
		 * Undo a cancellation before the paid period ends.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function reactivate( DDWCSUB_Subscription $subscription, $context = [] ) {
			$end = $subscription->get( 'end_gmt' );

			if ( ! $end || ddwcsub_ts( $end ) <= ddwcsub_now() ) {
				return new WP_Error( 'ddwcsub_failed', __( 'This subscription has already ended.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			ddwcsub_subscriptions()->update(
				$subscription->get_id(),
				[
					'next_payment_gmt' => $end,
					'end_gmt'          => null,
				]
			);

			if ( ! ddwcsub_subscriptions()->transition( $subscription, 'active', __( 'Cancellation undone. Subscription active again.', 'devdiggers-subscriptions-for-woocommerce' ), $context ) ) {
				return new WP_Error( 'ddwcsub_failed', __( 'The subscription could not be reactivated.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$subscription->delete_meta( '_cancel_reason' );
			$subscription->delete_meta( '_cancel_requested' );

			return true;
		}

		/**
		 * EU right of withdrawal (Directive 2023/2673): ends the contract now and confirms on a durable medium. The
		 * store refunds from the order screen (the admin is emailed).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $context Context.
		 * @return true|WP_Error
		 */
		public function withdraw( DDWCSUB_Subscription $subscription, $context = [] ) {
			$context = array_merge( (array) $context, [ 'reason' => 'withdrawal' ] );

			if ( ! ddwcsub_subscriptions()->transition( $subscription, 'cancelled', __( 'Contract withdrawn by the customer (right of withdrawal).', 'devdiggers-subscriptions-for-woocommerce' ), $context ) ) {
				return new WP_Error( 'ddwcsub_failed', __( 'The withdrawal could not be recorded. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$received = ddwcsub_gmt();
			$subscription->update_meta( '_withdrawn', $received );
			ddwcsub_log( $subscription->get_id(), 'withdrawal', __( 'Withdrawal statement received.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'data' => [ 'received' => $received ] ] );

			// The plugin does not refund on its own: the store refunds within 14 days (EU Directive 2011/83 Art. 13).
			$due    = ddwcsub_gmt( ddwcsub_ts( $received ) + 14 * DAY_IN_SECONDS );
			$refund = [];

			foreach ( ddwcsub_subscriptions()->get_related_orders( $subscription->get_id() ) as $order ) {
				if ( ! $order->is_paid() || (float) $order->get_total() - (float) $order->get_total_refunded() <= 0 ) {
					continue;
				}

				$refund[] = $order->get_id();
				$order->add_order_note(
					sprintf(
						/* translators: 1: subscription number, 2: date and time, 3: date */
						__( 'The customer withdrew from subscription %1$s on %2$s (right of withdrawal). Refund this order by %3$s. Nothing is refunded automatically.', 'devdiggers-subscriptions-for-woocommerce' ),
						ddwcsub_number( $subscription->get_id() ),
						ddwcsub_format_date( $received, true ),
						ddwcsub_format_date( $due )
					)
				);
			}

			$subscription->update_meta( '_withdrawal_refund_due', $due );
			ddwcsub_log(
				$subscription->get_id(),
				'withdrawal',
				$refund
					/* translators: 1: date, 2: order numbers */
					? sprintf( __( 'Refund due by %1$s for orders %2$s. Nothing is refunded automatically.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $due ), '#' . implode( ', #', $refund ) )
					: __( 'No paid order to refund.', 'devdiggers-subscriptions-for-woocommerce' )
			);

			$fresh = ddwcsub_get_subscription( $subscription->get_id() );

			ddwcsub_send_email( 'withdrawal_confirmation', $fresh, [ 'received' => $received ] );
			ddwcsub_send_email(
				'admin_cancelled',
				$fresh,
				[
					'reason'        => 'withdrawal',
					'refund_due'    => $due,
					'refund_orders' => $refund,
				]
			);

			return true;
		}

		/**
		 * Announce a price change. It applies from the effective date (at least the notice period away).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $prices item ID => new unit price.
		 * @param string               $effective_gmt Effective date (empty = notice period from now).
		 * @return true|WP_Error
		 */
		public function schedule_price_change( DDWCSUB_Subscription $subscription, $prices, $effective_gmt = '' ) {
			global $ddwcsub_configuration;

			$earliest = ddwcsub_now() + absint( $ddwcsub_configuration['price_notice_days'] ) * DAY_IN_SECONDS;
			$from     = $effective_gmt ? max( ddwcsub_ts( $effective_gmt ), $earliest ) : $earliest;
			$clean    = [];
			$base     = [];

			foreach ( $subscription->get_items( 'line' ) as $item ) {
				if ( isset( $prices[ $item['id'] ] ) && '' !== $prices[ $item['id'] ] ) {
					$clean[ $item['id'] ] = (float) wc_format_decimal( $prices[ $item['id'] ] );
					$base[ $item['id'] ]  = $this->price_change_fingerprint( $item );
				}
			}

			if ( ! $clean ) {
				return new WP_Error( 'ddwcsub_no_prices', __( 'Enter at least one new price.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$subscription->update_meta( '_price_change', $clean );
			$subscription->update_meta( '_price_change_base', $base );
			$subscription->update_meta( '_price_change_from', ddwcsub_gmt( $from ) );

			ddwcsub_log(
				$subscription->get_id(),
				'action',
				sprintf(
					/* translators: %s: date */
					__( 'Price change announced to the customer, effective %s.', 'devdiggers-subscriptions-for-woocommerce' ),
					ddwcsub_format_date( ddwcsub_gmt( $from ) )
				),
				[ 'data' => [ 'action' => 'price_change' ] ]
			);

			ddwcsub_send_email(
				'price_change',
				$subscription,
				[
					'prices' => $clean,
					'from'   => ddwcsub_gmt( $from ),
				]
			);

			return true;
		}

		/**
		 * Apply an announced price change (sweeper).
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function apply_price_change( $subscription_id ) {
			$subscription = ddwcsub_get_subscription( $subscription_id );

			if ( ! $subscription ) {
				return;
			}

			$base    = (array) $subscription->get_meta( '_price_change_base' );
			$applied = 0;
			$kept    = 0;

			foreach ( (array) $subscription->get_meta( '_price_change' ) as $item_id => $price ) {
				$item = $this->get_item( $subscription, $item_id, 'line' );

				if ( ! $item ) {
					continue;
				}

				// A swap, switch or frequency change after the announcement set a newer price: it wins. Changes
				// announced before this check existed carry no base and apply as before.
				if ( isset( $base[ $item_id ] ) && $base[ $item_id ] !== $this->price_change_fingerprint( $item ) ) {
					++$kept;
					continue;
				}

				ddwcsub_subscriptions()->update_item( $item_id, [ 'price' => $price ] );
				++$applied;
			}

			$subscription->delete_meta( '_price_change' );
			$subscription->delete_meta( '_price_change_base' );
			$subscription->delete_meta( '_price_change_from' );
			ddwcsub_subscriptions()->recalculate_total( $subscription_id );

			if ( $applied ) {
				ddwcsub_log( $subscription_id, 'action', __( 'New price applied as announced.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( $kept ) {
				ddwcsub_log( $subscription_id, 'action', __( 'Announced price not applied to a product changed since the announcement; its newer price stays.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}
		}

		/**
		 * What an item was when a price change was announced: product and price.
		 *
		 * @param array $item Subscription item.
		 * @return string
		 */
		protected function price_change_fingerprint( $item ) {
			return (int) $item['product_id'] . '|' . (int) $item['variation_id'] . '|' . wc_format_decimal( $item['price'] );
		}

		/**
		 * An item of this subscription.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param int                  $item_id Item ID.
		 * @param string               $type Type.
		 * @return array|null
		 */
		protected function get_item( DDWCSUB_Subscription $subscription, $item_id, $type ) {
			foreach ( $subscription->get_items( $type ) as $item ) {
				if ( (int) $item['id'] === (int) $item_id ) {
					return $item;
				}
			}

			return null;
		}
	}
}
