<?php
/**
 * One WooCommerce email per subscription event. Each type is registered as its own WC_Email (own settings,
 * enable switch, subject, heading, message, recipient, preview and theme override); the shared class keeps the
 * layout and the legal content (amounts, dates, how to cancel) identical everywhere.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Emails;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Email' ) ) {
	/**
	 * Email class
	 */
	class DDWCSUB_Email extends \WC_Email {
		/**
		 * Email type (e.g. renewal_reminder).
		 *
		 * @var string
		 */
		public $type = '';

		/**
		 * Subscription.
		 *
		 * @var DDWCSUB_Subscription|null
		 */
		public $subscription = null;

		/**
		 * Trigger args.
		 *
		 * @var array
		 */
		public $args = [];

		/**
		 * Intro text.
		 *
		 * @var string
		 */
		public $intro = '';

		/**
		 * Summary rows label => html.
		 *
		 * @var array
		 */
		public $rows = [];

		/**
		 * Buttons [ [ url, label, primary ] ].
		 *
		 * @var array
		 */
		public $buttons = [];

		/**
		 * Closing line (how to cancel).
		 *
		 * @var string
		 */
		public $footer_note = '';

		/**
		 * Link after the footer note (the online cancel link the card networks require).
		 *
		 * @var string
		 */
		public $footer_link = '';

		/**
		 * Order whose full WooCommerce details (items, totals, addresses) the email shows.
		 *
		 * @var \WC_Order|null
		 */
		public $details_order = null;

		/**
		 * Default subject and heading.
		 *
		 * @var array
		 */
		protected $defaults = [];

		/**
		 * All email types: type => [ title, description, subject, heading, admin ].
		 *
		 * @return array
		 */
		public static function get_types() {
			return apply_filters(
				'ddwcsub_email_types',
				[
					'new_subscription'        => [ __( 'Subscription started', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a subscription starts: the renewal terms (amount, frequency, first charge after a trial) and how to cancel online. Card networks require it for trials.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription {subscription_number} has started', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription has started', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'renewal_reminder'        => [ __( 'Renewal reminder', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent before a renewal is charged (days set under Reminders), with a link to manage or cancel.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription renews on {next_payment_date}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription renews soon', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'trial_ending'            => [ __( 'Trial ending', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent before a free trial turns into a paid subscription, with the amount, date and an online cancel link (Visa requires 7 days notice).', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} free trial ends on {next_payment_date}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your free trial ends soon', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'renewal_receipt'         => [ __( 'Renewal receipt', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent after every paid renewal, with how to cancel.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} receipt for subscription {subscription_number}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Thanks for your renewal', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'payment_failed'          => [ __( 'Payment failed', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a renewal payment fails, with a link to update the card or pay now.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Action needed: your {site_title} payment did not go through', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your payment did not go through', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'payment_action_required' => [ __( 'Payment needs authentication', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when the bank asks the customer to confirm a renewal (3-D Secure, RBI e-mandate limit).', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Please confirm your {site_title} subscription payment', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Please confirm your payment', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'renewal_invoice'         => [ __( 'Renewal invoice', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a renewal is paid by link (manual renewals and payment methods without automatic charging).', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription renewal is ready to pay', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your renewal is ready to pay', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'paused'                  => [ __( 'Subscription paused', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a subscription is paused.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription is paused', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription is paused', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'resumed'                 => [ __( 'Subscription resumed', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a paused subscription starts again.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription is active again', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Welcome back', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'cancelled'               => [ __( 'Cancellation confirmed', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent right after a cancellation, with the date and time it was received and when the subscription ends (durable-medium confirmation).', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your cancellation of {site_title} subscription {subscription_number} is confirmed', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Cancellation confirmed', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'expired'                 => [ __( 'Subscription ended', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a fixed-length plan has run its course.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your {site_title} subscription {subscription_number} has ended', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription has ended', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'withdrawal_confirmation' => [ __( 'Withdrawal received', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a customer withdraws from the contract online: the statement, its date and time (EU Directive 2023/2673).', 'devdiggers-subscriptions-for-woocommerce' ), __( '{site_title} received your withdrawal', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Withdrawal received', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'price_change'            => [ __( 'Price change notice', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when the store changes a subscriber\'s price, ahead of the date it applies, with how to cancel.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A change to your {site_title} subscription price', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription price is changing', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'contract_reminder'       => [ __( 'Subscription terms reminder', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Periodic reminder of what the customer pays, how often, and how to cancel (California annual notice, UK reminder notices).', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A reminder about your {site_title} subscription', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Your subscription at a glance', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'out_of_stock'            => [ __( 'Renewal skipped: out of stock', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a renewal is skipped or the subscription paused because a product is out of stock.', 'devdiggers-subscriptions-for-woocommerce' ), __( 'About your next {site_title} delivery', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A product is out of stock', 'devdiggers-subscriptions-for-woocommerce' ), false ],
					'admin_new_subscription'  => [ __( 'New subscription (admin)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent to the store when a subscription starts.', 'devdiggers-subscriptions-for-woocommerce' ), __( '[{site_title}] New subscription {subscription_number}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'New subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ],
					'admin_cancelled'         => [ __( 'Subscription canceled (admin)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent to the store when a customer cancels or withdraws, with the reason.', 'devdiggers-subscriptions-for-woocommerce' ), __( '[{site_title}] Subscription {subscription_number} canceled', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Subscription canceled', 'devdiggers-subscriptions-for-woocommerce' ), true ],
					'admin_payment_failed'    => [ __( 'Renewal failed (admin)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent to the store on the first failed attempt of a renewal.', 'devdiggers-subscriptions-for-woocommerce' ), __( '[{site_title}] Renewal payment failed for {subscription_number}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Renewal payment failed', 'devdiggers-subscriptions-for-woocommerce' ), true ],
					'admin_review'            => [ __( 'Charge needs review (admin)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Sent when a charge did not finish (the site stopped mid-payment). Check the gateway before retrying.', 'devdiggers-subscriptions-for-woocommerce' ), __( '[{site_title}] Check a renewal charge for {subscription_number}', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A renewal charge needs your review', 'devdiggers-subscriptions-for-woocommerce' ), true ],
				]
			);
		}

		/**
		 * Construct
		 *
		 * @param string $type Email type.
		 */
		public function __construct( $type ) {
			$types = self::get_types();
			$def   = $types[ $type ];

			$this->type           = $type;
			$this->id             = 'ddwcsub_' . $type;
			$this->title          = $def[0];
			$this->description    = $def[1];
			$this->defaults       = [ $def[2], $def[3] ];
			$this->customer_email = ! $def[4];
			$this->template_html  = 'emails/subscription.php';
			$this->template_plain = 'emails/plain/subscription.php';
			$this->template_base  = DDWCSUB_PLUGIN_FILE . 'templates/';
			$this->placeholders   = array_merge(
				$this->placeholders,
				[
					'{subscription_number}' => '',
					'{customer_name}'       => '',
					'{next_payment_date}'   => '',
					'{amount}'              => '',
				]
			);

			add_action( 'ddwcsub_email_' . $type, [ $this, 'trigger' ], 10, 2 );

			parent::__construct();

			if ( ! $this->customer_email ) {
				$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
			}
		}

		/**
		 * Default subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return $this->defaults[0];
		}

		/**
		 * Default heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return $this->defaults[1];
		}

		/**
		 * Send.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $args Args (order, next_retry, hard, end, received, prices, from, reason).
		 * @return void
		 */
		public function trigger( $subscription, $args = [] ) {
			$this->setup_locale();

			$this->subscription = $subscription;
			$this->args         = (array) $args;
			$this->object       = isset( $args['order'] ) ? $args['order'] : null;

			$this->fill_placeholders();
			$this->build();
			$this->apply_custom_message();

			if ( $this->customer_email ) {
				$this->recipient = $subscription->get_email();
			}

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

				ddwcsub_log(
					$subscription->get_id(),
					'email',
					/* translators: 1: email title, 2: recipient */
					sprintf( __( 'Email "%1$s" sent to %2$s.', 'devdiggers-subscriptions-for-woocommerce' ), $this->title, $this->get_recipient() ),
					[
						'data' => [
							'email' => $this->type,
							'sent'  => (bool) $sent,
						],
					]
				);
			}

			$this->restore_locale();
		}

		/**
		 * First name for the greeting: billing, then the account's first name; never a login name (empty = "Hello").
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $billing Billing address.
		 * @return string
		 */
		protected function first_name( $subscription, $billing ) {
			if ( ! empty( $billing['first_name'] ) ) {
				return $billing['first_name'];
			}

			return $subscription->get_customer_id() ? (string) get_user_meta( $subscription->get_customer_id(), 'first_name', true ) : '';
		}

		/**
		 * Placeholders from the subscription.
		 *
		 * @return void
		 */
		protected function fill_placeholders() {
			$subscription = $this->subscription;
			$billing      = $subscription->get_address();

			$this->placeholders['{subscription_number}'] = ddwcsub_number( $subscription->get_id() );
			$this->placeholders['{customer_name}']       = $this->first_name( $subscription, $billing );
			$this->placeholders['{next_payment_date}']   = ddwcsub_format_date( $subscription->get( 'next_payment_gmt' ) );
			$this->placeholders['{amount}']              = wp_strip_all_tags( $subscription->get_price_string() );
		}

		/**
		 * Content per type: intro, summary rows, buttons, cancel note.
		 *
		 * @return void
		 */
		protected function build() {
			$subscription = $this->subscription;
			$args         = $this->args;
			$order        = isset( $args['order'] ) && $args['order'] instanceof \WC_Order ? $args['order'] : null;
			$manage       = $this->manage_url();
			$next         = $subscription->get( 'next_payment_gmt' );
			$amount       = wp_strip_all_tags( $subscription->get_price_string() );
			$pay_url      = $order && ! $order->is_paid() ? $order->get_checkout_payment_url() : '';

			$this->intro         = '';
			$this->buttons       = [];
			$this->footer_note   = '';
			$this->footer_link   = '';
			$this->details_order = null;
			$this->rows          = [
				__( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ) => esc_html( ddwcsub_number( $subscription->get_id() ) . ' · ' . $subscription->get_title() ),
				__( 'Price', 'devdiggers-subscriptions-for-woocommerce' )        => wp_kses_post( $subscription->get_price_string() ),
			];

			if ( $next && ! $subscription->has_status( [ 'cancelled', 'expired', 'pending_cancel' ] ) ) {
				$this->rows[ __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( ddwcsub_format_date( $next ) );
			}

			// A renewal still owed: the subscription's next date is already the one after it, so show what is due now.
			if ( $pay_url ) {
				unset( $this->rows[ __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) ] );
				$this->rows[ __( 'Amount due', 'devdiggers-subscriptions-for-woocommerce' ) ] = wp_kses_post( $order->get_formatted_order_total() );
			}

			$cancel_text = __( 'You can cancel online at any time, in one click.', 'devdiggers-subscriptions-for-woocommerce' );

			switch ( $this->type ) {
				case 'new_subscription':
					$this->intro = $subscription->in_trial()
						/* translators: 1: date, 2: amount */
						? sprintf( __( 'Your free trial has started. Unless you cancel before %1$s, you will be charged %2$s and then on the same schedule until you cancel.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'trial_end_gmt' ) ), $amount )
						/* translators: 1: amount, 2: date */
						: sprintf( __( 'Thanks for subscribing. Your subscription renews automatically: you will be charged %1$s, next on %2$s, until you cancel.', 'devdiggers-subscriptions-for-woocommerce' ), $amount, ddwcsub_format_date( $next ) );
					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'renewal_reminder':
					/* translators: 1: date, 2: amount */
					$this->intro       = sprintf( __( 'Your subscription renews on %1$s and you will be charged %2$s. Need a change? You can cancel it before then.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $next ), $amount );
					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'trial_ending':
					/* translators: 1: date, 2: amount */
					$this->intro       = sprintf( __( 'Your free trial ends on %1$s. From then you will be charged %2$s unless you cancel before that date.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $next ), $amount );
					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage or cancel', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'renewal_receipt':
					$this->intro = __( 'Your subscription has renewed. Here is your receipt.', 'devdiggers-subscriptions-for-woocommerce' );

					// The order itself (items, totals, addresses) as in WooCommerce's order emails, so plugins that add
					// to those (license keys, downloads) add to this receipt too. It replaces WooCommerce's own email.
					$this->details_order = $order;

					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'payment_failed':
					$this->intro = ! empty( $args['hard'] )
						? __( 'Your bank declined the renewal payment. Please update your payment method so your subscription continues.', 'devdiggers-subscriptions-for-woocommerce' )
						: __( 'We could not charge your renewal payment. Please update your payment method or pay now so your subscription continues.', 'devdiggers-subscriptions-for-woocommerce' );

					// The open renewal comes first: its retry date, not the regular next payment.
					unset( $this->rows[ __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) ] );

					if ( ! empty( $args['next_retry'] ) ) {
						$this->rows[ __( 'We will try again on', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( ddwcsub_format_date( $args['next_retry'] ) );
					}

					$this->buttons[] = [ $manage, __( 'Update payment method', 'devdiggers-subscriptions-for-woocommerce' ), true ];

					if ( $pay_url ) {
						$this->buttons[] = [ $pay_url, __( 'Pay now', 'devdiggers-subscriptions-for-woocommerce' ), false ];
					}
					break;
				case 'payment_action_required':
					$this->intro = __( 'Your bank asks you to confirm this renewal payment. It takes a moment: open the link and follow your bank\'s steps.', 'devdiggers-subscriptions-for-woocommerce' );

					if ( $pay_url ) {
						$this->buttons[] = [ $pay_url, __( 'Confirm payment', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					}
					break;
				case 'renewal_invoice':
					$this->intro = __( 'Your subscription renewal is ready. Use the link to pay it.', 'devdiggers-subscriptions-for-woocommerce' );

					if ( $pay_url ) {
						$this->buttons[] = [ $pay_url, __( 'Pay now', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					}

					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					break;
				case 'paused':
					$this->intro = $subscription->get( 'paused_until_gmt' )
						/* translators: %s: date */
						? sprintf( __( 'Your subscription is paused. Nothing will be charged or shipped until %s, when it starts again on its own. You can resume earlier at any time.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'paused_until_gmt' ) ) )
						: __( 'Your subscription is paused. Nothing will be charged or shipped until you resume it.', 'devdiggers-subscriptions-for-woocommerce' );

					unset( $this->rows[ __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) ] );

					if ( $subscription->get( 'paused_until_gmt' ) ) {
						$this->rows[ __( 'Resumes on', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( ddwcsub_format_date( $subscription->get( 'paused_until_gmt' ) ) );
					}

					$this->buttons[] = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'resumed':
					$this->intro     = __( 'Your subscription is active again.', 'devdiggers-subscriptions-for-woocommerce' );
					$this->buttons[] = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'cancelled':
					$end         = ! empty( $args['end'] ) ? $args['end'] : '';
					$this->intro = $end && ddwcsub_ts( $end ) > ddwcsub_now()
						/* translators: %s: date */
						? sprintf( __( 'We received your cancellation. Your subscription stays active until %s and will not renew after that. No further payments will be taken.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $end ) )
						: __( 'We received your cancellation. Your subscription has ended and no further payments will be taken.', 'devdiggers-subscriptions-for-woocommerce' );

					$this->rows[ __( 'Cancellation received', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), ddwcsub_now() ) );

					if ( $end ) {
						$this->rows[ __( 'Ends on', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( ddwcsub_format_date( $end ) );
					}

					if ( $subscription->has_status( 'pending_cancel' ) ) {
						$this->buttons[] = [ $manage, __( 'Changed your mind? Keep my subscription', 'devdiggers-subscriptions-for-woocommerce' ), false ];
					}
					break;
				case 'expired':
					$this->intro = __( 'Your subscription plan has run its course and has ended. Thank you for being a subscriber.', 'devdiggers-subscriptions-for-woocommerce' );
					break;
				case 'withdrawal_confirmation':
					$received    = ! empty( $args['received'] ) ? $args['received'] : ddwcsub_gmt();
					$this->intro = __( 'We received your statement that you withdraw from this contract. The subscription has ended and nothing more will be charged. We will refund the payments made under it within 14 days, as the law requires.', 'devdiggers-subscriptions-for-woocommerce' );

					$this->rows[ __( 'Statement', 'devdiggers-subscriptions-for-woocommerce' ) ]     = esc_html__( 'I hereby withdraw from the contract for this subscription.', 'devdiggers-subscriptions-for-woocommerce' );
					$this->rows[ __( 'Received on', 'devdiggers-subscriptions-for-woocommerce' ) ]   = esc_html( ddwcsub_format_date( $received, true ) );
					$this->rows[ __( 'Contract date', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( ddwcsub_format_date( $subscription->get( 'start_gmt' ) ) );
					break;
				case 'price_change':
					$lines = [];

					foreach ( $subscription->get_items( 'line' ) as $item ) {
						if ( isset( $args['prices'][ $item['id'] ] ) ) {
							$lines[] = esc_html( $item['name'] ) . ': ' . wp_kses_post( wc_price( $item['price'], [ 'currency' => $subscription->get_currency() ] ) ) . ' → ' . wp_kses_post( wc_price( $args['prices'][ $item['id'] ], [ 'currency' => $subscription->get_currency() ] ) );
						}
					}

					/* translators: %s: date */
					$this->intro = sprintf( __( 'The price of your subscription changes from %s. If you do not want to continue at the new price, you can cancel online before then.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( isset( $args['from'] ) ? $args['from'] : '' ) );

					$this->rows[ __( 'New price', 'devdiggers-subscriptions-for-woocommerce' ) ] = implode( '<br>', $lines );
					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage or cancel', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'contract_reminder':
					$this->intro = sprintf(
						/* translators: 1: amount and frequency, 2: payment method */
						__( 'A reminder of your subscription: you pay %1$s with %2$s and it renews automatically until you cancel.', 'devdiggers-subscriptions-for-woocommerce' ),
						$amount,
						ddwcsub_payments()->get_for_subscription( $subscription )->get_method_label( $subscription )
					);
					$this->footer_note = $cancel_text;
					$this->footer_link = $manage;
					$this->buttons[]   = [ $manage, __( 'Manage or cancel', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				case 'out_of_stock':
					$this->intro     = $subscription->has_status( 'paused' ) ? __( 'A product in your subscription is out of stock, so we paused it. It starts again on its own when you resume it. Nothing was charged.', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'A product in your subscription is out of stock, so we skipped this delivery. Nothing was charged.', 'devdiggers-subscriptions-for-woocommerce' );
					$this->buttons[] = [ $manage, __( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
					break;
				default:
					// Admin emails.
					$this->rows[ __( 'Customer', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( $subscription->get_customer_name() . ' <' . $subscription->get_email() . '>' );
					$this->rows[ __( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ) ]  = esc_html( ddwcsub_payments()->get_for_subscription( $subscription )->get_method_label( $subscription ) ? ddwcsub_payments()->get_for_subscription( $subscription )->get_method_label( $subscription ) : __( 'Pay link', 'devdiggers-subscriptions-for-woocommerce' ) );

					if ( 'admin_cancelled' === $this->type && ! empty( $args['reason'] ) ) {
						$reasons = ddwcsub_get_reasons( false );
						$this->rows[ __( 'Reason', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( isset( $reasons[ $args['reason'] ] ) ? $reasons[ $args['reason'] ]['label'] : ( 'withdrawal' === $args['reason'] ? __( 'Right of withdrawal: refund the payments', 'devdiggers-subscriptions-for-woocommerce' ) : $args['reason'] ) );
					}

					if ( 'admin_cancelled' === $this->type && ! empty( $args['refund_due'] ) ) {
						$this->intro = __( 'The customer withdrew from this subscription. Nothing is refunded automatically: refund the orders below from WooCommerce > Orders before the date shown.', 'devdiggers-subscriptions-for-woocommerce' );

						$this->rows[ __( 'Refund by', 'devdiggers-subscriptions-for-woocommerce' ) ]         = esc_html( ddwcsub_format_date( $args['refund_due'] ) );
						$this->rows[ __( 'Orders to refund', 'devdiggers-subscriptions-for-woocommerce' ) ] = esc_html( empty( $args['refund_orders'] ) ? __( 'None paid', 'devdiggers-subscriptions-for-woocommerce' ) : '#' . implode( ', #', array_map( 'absint', (array) $args['refund_orders'] ) ) );
					}

					if ( 'admin_payment_failed' === $this->type ) {
						$this->intro = __( 'A renewal payment failed. Automatic retries and customer emails are running; nothing to do unless it stays unpaid.', 'devdiggers-subscriptions-for-woocommerce' );
					}

					if ( 'admin_review' === $this->type ) {
						$this->intro = __( 'A renewal charge did not finish (the site stopped in the middle of the payment). To avoid charging twice it will not be retried automatically. Check the payment in your gateway dashboard, then mark it paid or retry it from the subscription screen.', 'devdiggers-subscriptions-for-woocommerce' );
					}

					$this->buttons[] = [ admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . $subscription->get_id() ), __( 'Open subscription', 'devdiggers-subscriptions-for-woocommerce' ), true ];
			}
		}

		/**
		 * Where the customer manages the subscription: My Account.
		 *
		 * @return string
		 */
		protected function manage_url() {
			return ddwcsub_account_url( $this->subscription->get_id() );
		}

		/**
		 * Placeholders as small buttons that copy themselves (admin JS).
		 *
		 * @return string
		 */
		protected function placeholder_chips() {
			$chips = '';

			foreach ( array_keys( $this->placeholders ) as $placeholder ) {
				$chips .= sprintf( '<button type="button" class="ddwcsub-token" data-ddwcsub-copy="%1$s" data-copied="%2$s" title="%3$s">%1$s</button> ', esc_attr( $placeholder ), esc_attr__( 'Copied', 'devdiggers-subscriptions-for-woocommerce' ), esc_attr__( 'Copy', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			return '<span class="ddwcsub-tokens">' . $chips . '</span>';
		}

		/**
		 * Settings: standard fields plus an editable message.
		 *
		 * @return void
		 */
		public function init_form_fields() {
			parent::init_form_fields();

			$fields = [];

			foreach ( $this->form_fields as $key => $field ) {
				$fields[ $key ] = $field;

				if ( 'heading' === $key ) {
					$fields['intro'] = [
						'title'       => __( 'Message', 'devdiggers-subscriptions-for-woocommerce' ),
						'type'        => 'textarea',
						'css'         => 'width:400px; height:75px;',
						'placeholder' => __( 'Leave empty to use the built-in text, which includes the dates and amounts the law asks for.', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: placeholders */
						'description' => sprintf( __( 'Placeholders (click one to copy it): %s', 'devdiggers-subscriptions-for-woocommerce' ), $this->placeholder_chips() ),
						'desc_tip'    => false,
						'default'     => '',
					];
				}
			}

			if ( ! $this->customer_email ) {
				$fields = array_merge(
					[
						'recipient' => [
							'title'       => __( 'Recipient(s)', 'devdiggers-subscriptions-for-woocommerce' ),
							'type'        => 'text',
							/* translators: %s: admin email */
							'description' => sprintf( __( 'Enter recipients (comma separated). Defaults to %s.', 'devdiggers-subscriptions-for-woocommerce' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
							'placeholder' => '',
							'default'     => '',
							'desc_tip'    => true,
						],
					],
					$fields
				);
			}

			$this->form_fields = $fields;
		}

		/**
		 * The store's own message replaces the built-in intro; the legal rows and the cancel line stay.
		 *
		 * @return void
		 */
		protected function apply_custom_message() {
			$message = trim( (string) $this->get_option( 'intro', '' ) );

			if ( '' !== $message ) {
				$this->intro = $this->format_string( $message );
			}
		}

		/**
		 * Sample content for WooCommerce's email preview.
		 *
		 * @return $this
		 */
		public function prepare_preview() {
			$this->subscription = new DDWCSUB_Subscription(
				[
					'id'               => 1001,
					'status'           => 'active',
					'billing_email'    => 'jane@example.com',
					'billing_period'   => 'month',
					'billing_interval' => 1,
					'recurring_total'  => 29,
					'currency'         => get_woocommerce_currency(),
					'start_gmt'        => ddwcsub_gmt(),
					'next_payment_gmt' => ddwcsub_gmt( ddwcsub_now() + 7 * DAY_IN_SECONDS ),
					'billing_address'  => wp_json_encode(
						[
							'first_name' => 'Jane',
							'last_name'  => 'Doe',
						]
					),
				]
			);
			$this->args         = [];
			$this->fill_placeholders();
			$this->build();
			$this->apply_custom_message();

			return $this;
		}

		/**
		 * Fill the email from a real subscription with sample details for its type (admin Preview and Send test).
		 * Nothing is sent or logged here.
		 *
		 * @param DDWCSUB_Subscription|null $subscription Subscription; null = the store's newest one, or a made-up one.
		 * @return $this
		 */
		public function prepare_sample( $subscription = null ) {
			if ( ! $subscription ) {
				// The newest subscription in the state this email is about, so the sample reads like the real thing.
				$fits = [
					'paused'                  => [ 'paused' ],
					'resumed'                 => [ 'active' ],
					'payment_failed'          => [ 'past_due', 'on_hold' ],
					'admin_payment_failed'    => [ 'past_due', 'on_hold' ],
					'cancelled'               => [ 'pending_cancel', 'cancelled' ],
					'admin_cancelled'         => [ 'pending_cancel', 'cancelled' ],
					'expired'                 => [ 'expired', 'cancelled' ],
					'withdrawal_confirmation' => [ 'cancelled' ],
				];

				$passes = [ isset( $fits[ $this->type ] ) ? $fits[ $this->type ] : [ 'active' ], [ 'active', 'paused', 'past_due', 'pending_cancel', 'cancelled' ] ];

				foreach ( $passes as $pass => $statuses ) {
					foreach ( ddwcsub_subscriptions()->query(
						[
							'status'   => $statuses,
							'per_page' => 20,
							'ids_only' => true,
						]
					) as $id ) {
						$candidate = ddwcsub_get_subscription( $id );
						$preferred = 0 === $pass;

						// First pass only: a trial for "trial ending".
						if ( $preferred && 'trial_ending' === $this->type && ! $candidate->in_trial() ) {
							continue;
						}

						$subscription = $candidate;
						break 2;
					}
				}
			}

			if ( ! $subscription ) {
				return $this->prepare_preview();
			}

			$next   = $subscription->get( 'next_payment_gmt' ) ? $subscription->get( 'next_payment_gmt' ) : ddwcsub_gmt( ddwcsub_now() + 7 * DAY_IN_SECONDS );
			$orders = ddwcsub_subscriptions()->get_related_orders( $subscription->get_id(), 1 );
			$prices = [];

			foreach ( $subscription->get_items( 'line' ) as $item ) {
				$prices[ $item['id'] ] = round( $item['price'] * 1.1, wc_get_price_decimals() );
			}

			$this->subscription = $subscription;
			$this->args         = [
				'order'      => $orders ? $orders[0] : null,
				'next_retry' => ddwcsub_gmt( ddwcsub_now() + 3 * DAY_IN_SECONDS ),
				'end'        => $subscription->get( 'end_gmt' ) ? $subscription->get( 'end_gmt' ) : $next,
				'received'   => ddwcsub_gmt(),
				'prices'     => $prices,
				'from'       => ddwcsub_gmt( ddwcsub_now() + 21 * DAY_IN_SECONDS ),
				'reason'     => 'too_expensive',
			];
			$this->object       = $this->args['order'];

			$this->fill_placeholders();
			$this->build();
			$this->apply_custom_message();

			return $this;
		}

		/**
		 * Template args.
		 *
		 * @param bool $plain Plain text.
		 * @return array
		 */
		protected function get_template_args( $plain ) {
			return [
				'email'              => $this,
				'email_heading'      => $this->get_heading(),
				'greeting_name'      => $this->customer_email ? $this->placeholders['{customer_name}'] : '',
				'intro'              => $this->intro,
				'rows'               => $this->rows,
				'order'              => $this->details_order,
				'buttons'            => $this->buttons,
				'footer_note'        => $this->footer_note,
				'footer_link'        => $this->footer_link,
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => ! $this->customer_email,
				'plain_text'         => $plain,
			];
		}

		/**
		 * HTML content.
		 *
		 * @return string
		 */
		public function get_content_html() {
			return wc_get_template_html( $this->template_html, $this->get_template_args( false ), '', $this->template_base );
		}

		/**
		 * Plain content.
		 *
		 * @return string
		 */
		public function get_content_plain() {
			return wc_get_template_html( $this->template_plain, $this->get_template_args( true ), '', $this->template_base );
		}
	}
}

// One named class per email type. WooCommerce keys its email preview (and anything else that uses get_class()) by
// class name, so 24 instances of one class collapsed into a single entry and every preview showed the same email.
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_new_subscription', false ) ) { class DDWCSUB_Email_new_subscription extends DDWCSUB_Email { public function __construct( $type = 'new_subscription' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_renewal_reminder', false ) ) { class DDWCSUB_Email_renewal_reminder extends DDWCSUB_Email { public function __construct( $type = 'renewal_reminder' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_trial_ending', false ) ) { class DDWCSUB_Email_trial_ending extends DDWCSUB_Email { public function __construct( $type = 'trial_ending' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_renewal_receipt', false ) ) { class DDWCSUB_Email_renewal_receipt extends DDWCSUB_Email { public function __construct( $type = 'renewal_receipt' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_payment_failed', false ) ) { class DDWCSUB_Email_payment_failed extends DDWCSUB_Email { public function __construct( $type = 'payment_failed' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_payment_action_required', false ) ) { class DDWCSUB_Email_payment_action_required extends DDWCSUB_Email { public function __construct( $type = 'payment_action_required' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_renewal_invoice', false ) ) { class DDWCSUB_Email_renewal_invoice extends DDWCSUB_Email { public function __construct( $type = 'renewal_invoice' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_paused', false ) ) { class DDWCSUB_Email_paused extends DDWCSUB_Email { public function __construct( $type = 'paused' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_resumed', false ) ) { class DDWCSUB_Email_resumed extends DDWCSUB_Email { public function __construct( $type = 'resumed' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_cancelled', false ) ) { class DDWCSUB_Email_cancelled extends DDWCSUB_Email { public function __construct( $type = 'cancelled' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_expired', false ) ) { class DDWCSUB_Email_expired extends DDWCSUB_Email { public function __construct( $type = 'expired' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_withdrawal_confirmation', false ) ) { class DDWCSUB_Email_withdrawal_confirmation extends DDWCSUB_Email { public function __construct( $type = 'withdrawal_confirmation' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_price_change', false ) ) { class DDWCSUB_Email_price_change extends DDWCSUB_Email { public function __construct( $type = 'price_change' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_contract_reminder', false ) ) { class DDWCSUB_Email_contract_reminder extends DDWCSUB_Email { public function __construct( $type = 'contract_reminder' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_out_of_stock', false ) ) { class DDWCSUB_Email_out_of_stock extends DDWCSUB_Email { public function __construct( $type = 'out_of_stock' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_admin_new_subscription', false ) ) { class DDWCSUB_Email_admin_new_subscription extends DDWCSUB_Email { public function __construct( $type = 'admin_new_subscription' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_admin_cancelled', false ) ) { class DDWCSUB_Email_admin_cancelled extends DDWCSUB_Email { public function __construct( $type = 'admin_cancelled' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_admin_payment_failed', false ) ) { class DDWCSUB_Email_admin_payment_failed extends DDWCSUB_Email { public function __construct( $type = 'admin_payment_failed' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( ! class_exists( __NAMESPACE__ . '\\DDWCSUB_Email_admin_review', false ) ) { class DDWCSUB_Email_admin_review extends DDWCSUB_Email { public function __construct( $type = 'admin_review' ) { parent::__construct( $type ); } } } // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
