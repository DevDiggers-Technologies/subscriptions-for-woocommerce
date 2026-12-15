<?php
/**
 * Front callbacks: product page, cart and checkout, My Account, the cancellation page and the footer link.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Front;

use DDWCSubscriptions\Helper\Checkout\DDWCSUB_Cart_Helper;
use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Front_Functions' ) ) {
	/**
	 * Front functions class
	 */
	class DDWCSUB_Front_Functions {
		/**
		 * Configuration.
		 *
		 * @var array
		 */
		protected $ddwcsub_configuration;

		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			$this->ddwcsub_configuration = $ddwcsub_configuration;
		}

		/**
		 * Load a front template.
		 *
		 * @param string $name Template name (templates/front/{name}.php).
		 * @param array  $args Variables.
		 * @return void
		 */
		public static function template( $name, $args = [] ) {
			wc_get_template( $name . '.php', $args, 'devdiggers-subscriptions/', DDWCSUB_PLUGIN_FILE . 'templates/front/' );
		}

		/**
		 * Hidden fields every subscription form posts (action, subscription, nonce).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $channel account.
		 * @param string               $action Action.
		 * @return void
		 */
		public static function form_fields( $subscription, $channel, $action ) {
			printf(
				'<input type="hidden" name="ddwcsub_do" value="%1$s" /><input type="hidden" name="ddwcsub_subscription" value="%2$d" />',
				esc_attr( $action ),
				absint( $subscription->get_id() )
			);
			wp_nonce_field( 'ddwcsub_do_' . $subscription->get_id(), 'ddwcsub_nonce', false );
		}

		/*
		|--------------------------------------------------------------------------
		| Product page
		|--------------------------------------------------------------------------
		*/

		/**
		 * Plan picker in the add-to-cart form.
		 *
		 * @return void
		 */
		public function ddwcsub_render_product_plans() {
			global $product;

			if ( ! $product instanceof \WC_Product || ! DDWCSUB_Cart_Helper::selling_enabled() ) {
				return;
			}

			$plan = DDWCSUB_Plan_Helper::get_plan( $product );

			if ( ! $plan ) {
				return;
			}

			// Also shown by [product_page], [ddwcsub_subscribe] and page-builder add-to-cart widgets on other pages.
			if ( ! wp_script_is( 'ddwcsub-front' ) ) {
				$this->ddwcsub_enqueue_assets( true );
			}

			self::template(
				'product-plans',
				[
					'product' => $product,
					'plan'    => $plan,
					'mode'    => DDWCSUB_Plan_Helper::get_mode( $product ),
					'default' => 'subscription' === DDWCSUB_Plan_Helper::get_mode( $product ) || 'subscribe' === $this->ddwcsub_configuration['default_choice'] ? 'subscribe' : 'one_time',
					'labels'  => [
						'subscribe' => $this->ddwcsub_configuration['subscribe_label'],
						'one_time'  => $this->ddwcsub_configuration['one_time_label'],
					],
				]
			);
		}

		/**
		 * Price HTML: "$18.00 / month" for subscription-only products, a "subscribe & save" line for optional ones.
		 *
		 * @param string      $html Price HTML.
		 * @param \WC_Product $product Product.
		 * @return string
		 */
		public function ddwcsub_price_html( $html, $product ) {
			if ( ! DDWCSUB_Cart_Helper::selling_enabled() || is_admin() || '' === $html ) {
				return $html;
			}

			$plan = DDWCSUB_Plan_Helper::get_plan( $product );

			if ( ! $plan || ( $product->is_type( 'variable' ) && 'subscription' !== DDWCSUB_Plan_Helper::get_mode( $product ) ) ) {
				return $html;
			}

			if ( 'subscription' === DDWCSUB_Plan_Helper::get_mode( $product ) ) {
				if ( $product->is_type( 'variable' ) ) {
					return $this->variable_price_html( $product, $html );
				}

				return '<span class="ddwcsub-price">' . wp_kses_post( ddwcsub_price_with_period( wc_price( wc_get_price_to_display( $product, [ 'price' => DDWCSUB_Plan_Helper::get_price( $product, $plan ) ] ) ), $plan['period'], $plan['interval'], true ) ) . '</span>';
			}

			$best = DDWCSUB_Plan_Helper::get_savings_percent( $product, $plan );

			if ( ! $best ) {
				return $html;
			}

			$note = trim( (string) $this->ddwcsub_configuration['price_note'] );
			/* translators: %s: percent saved, e.g. "10%" */
			$note = '' !== $note ? str_replace( '{saving}', $best . '%', $note ) : sprintf( __( 'or subscribe and save %s', 'devdiggers-subscriptions-for-woocommerce' ), $best . '%' );

			return $html . ' <span class="ddwcsub-price-save">' . esc_html( $note ) . '</span>';
		}

		/**
		 * Price of a subscription-only variable product: "From $99.00 every year" (the cheapest variation with its
		 * period), or just the price when every variation costs the same on the same schedule.
		 *
		 * @param \WC_Product_Variable $product Product.
		 * @param string               $html WooCommerce price HTML, kept when no variation has a plan.
		 * @return string
		 */
		protected function variable_price_html( $product, $html ) {
			$lowest = null;
			$prices = [];

			// ponytail: loads every visible variation; fine for normal products, cache it if one has hundreds.
			foreach ( array_keys( $product->get_variation_prices( true )['price'] ) as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				$plan      = $variation ? DDWCSUB_Plan_Helper::get_plan( $variation ) : null;

				if ( ! $plan ) {
					continue;
				}

				$amount = (float) wc_get_price_to_display( $variation, [ 'price' => DDWCSUB_Plan_Helper::get_price( $variation, $plan ) ] );

				$prices[ $amount . '|' . $plan['period'] . '|' . $plan['interval'] ] = true;

				if ( null === $lowest || $amount < $lowest[0] ) {
					$lowest = [ $amount, $plan ];
				}
			}

			if ( ! $lowest ) {
				return $html;
			}

			$price = ddwcsub_price_with_period( wc_price( $lowest[0] ), $lowest[1]['period'], $lowest[1]['interval'], true );

			if ( count( $prices ) > 1 ) {
				/* translators: %s: the lowest price with its period, e.g. "$99.00 every year" */
				$price = sprintf( __( 'From %s', 'devdiggers-subscriptions-for-woocommerce' ), $price );
			}

			return '<span class="ddwcsub-price">' . wp_kses_post( $price ) . '</span>';
		}

		/**
		 * Selling disabled: subscription-only products cannot be bought at a one-time price.
		 *
		 * @param bool        $purchasable Purchasable.
		 * @param \WC_Product $product Product.
		 * @return bool
		 */
		public function ddwcsub_is_purchasable( $purchasable, $product ) {
			if ( $purchasable && ! DDWCSUB_Cart_Helper::selling_enabled() ) {
				$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;

				if ( $parent && 'yes' === $parent->get_meta( '_ddwcsub_enabled' ) && 'subscription' === $parent->get_meta( '_ddwcsub_mode' ) ) {
					return false;
				}
			}

			return $purchasable;
		}

		/*
		|--------------------------------------------------------------------------
		| Cart
		|--------------------------------------------------------------------------
		*/

		/**
		 * Read the posted plan (the add-to-cart form; WooCommerce does not nonce it).
		 *
		 * @return string Plan choice.
		 */
		protected function posted_choice() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- WooCommerce's add-to-cart form has no nonce; the value is validated against the product's plans.
			return isset( $_REQUEST['ddwcsub_plan'] ) ? sanitize_key( wp_unslash( $_REQUEST['ddwcsub_plan'] ) ) : '';
		}

		/**
		 * Validate the plan choice when adding to cart.
		 *
		 * @param bool $passed Passed.
		 * @param int  $product_id Product ID.
		 * @param int  $quantity Quantity.
		 * @param int  $variation_id Variation ID.
		 * @return bool
		 */
		public function ddwcsub_validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0 ) {
			if ( ! $passed || ! DDWCSUB_Cart_Helper::selling_enabled() ) {
				return $passed;
			}

			$product = wc_get_product( $variation_id ? $variation_id : $product_id );

			if ( ! $product || ! DDWCSUB_Plan_Helper::is_subscribable( $product ) ) {
				return $passed;
			}

			$data  = DDWCSUB_Cart_Helper::build_item_data( $product, $this->posted_choice() );
			$valid = DDWCSUB_Cart_Helper::validate_item_data( $product, $data );

			if ( true !== $valid ) {
				wc_add_notice( $valid, 'error' );
				return false;
			}

			$limit = $data ? DDWCSUB_Cart_Helper::limit_error( $product, get_current_user_id() ) : '';

			if ( $limit ) {
				wc_add_notice( $limit, 'error' );
				return false;
			}

			if ( 'yes' !== $this->ddwcsub_configuration['mixed_checkout'] && WC()->cart && ! WC()->cart->is_empty() && ddwcsub_cart_has_subscription() !== (bool) $data ) {
				wc_add_notice( __( 'Subscriptions and one-time purchases are checked out separately. Please complete or empty your cart first.', 'devdiggers-subscriptions-for-woocommerce' ), 'error' );
				return false;
			}

			return $passed;
		}

		/**
		 * Purchase limit on the cart and checkout (classic and block): a customer who signed in after adding to cart,
		 * or bought the same subscription in another tab, is stopped here.
		 *
		 * @return void
		 */
		public function ddwcsub_check_cart_limits() {
			if ( ! WC()->cart || ! DDWCSUB_Cart_Helper::selling_enabled() ) {
				return;
			}

			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( empty( $item['ddwcsub']['plan'] ) || empty( $item['data'] ) ) {
					continue;
				}

				$error = DDWCSUB_Cart_Helper::limit_error( $item['data'], get_current_user_id(), $key );

				if ( $error ) {
					wc_add_notice( $error, 'error' );
					return;
				}
			}

			$error = DDWCSUB_Cart_Helper::min_qty_error();

			if ( $error ) {
				wc_add_notice( $error, 'error' );
			}
		}

		/**
		 * Plans with free shipping: when everything in the package that ships is on such a plan, offer shipping free.
		 * The store's own free method (or local pickup) is kept; otherwise the first paid rate becomes "Free shipping".
		 *
		 * @param \WC_Shipping_Rate[] $rates Rates.
		 * @param array               $package Package.
		 * @return \WC_Shipping_Rate[]
		 */
		public function ddwcsub_free_shipping_rates( $rates, $package ) {
			$ships = false;

			foreach ( isset( $package['contents'] ) ? (array) $package['contents'] : [] as $item ) {
				if ( empty( $item['data'] ) || ! $item['data']->needs_shipping() ) {
					continue;
				}

				if ( empty( $item['ddwcsub']['plan'] ) || ! DDWCSUB_Plan_Helper::normalize( $item['ddwcsub']['plan'] )['free_shipping'] ) {
					return $rates;
				}

				$ships = true;
			}

			if ( ! $ships || ! $rates ) {
				return $rates;
			}

			$free       = [];
			$paid       = null;
			$store_free = false;

			foreach ( $rates as $id => $rate ) {
				if ( (float) $rate->get_cost() > 0 ) {
					$paid = $paid ? $paid : $rate;
					continue;
				}

				$free[ $id ] = $rate;
				$store_free  = $store_free || 'free_shipping' === $rate->get_method_id();
			}

			if ( $paid && ! $store_free ) {
				$paid->set_cost( 0 );
				$paid->set_taxes( [] );
				$paid->set_label( __( 'Free shipping', 'devdiggers-subscriptions-for-woocommerce' ) );
				$free = [ $paid->get_id() => $paid ] + $free;
			}

			return $free;
		}

		/**
		 * Put the plan on the cart item.
		 *
		 * @param array $cart_item_data Item data.
		 * @param int   $product_id Product ID.
		 * @param int   $variation_id Variation ID.
		 * @return array
		 */
		public function ddwcsub_add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
			if ( ! DDWCSUB_Cart_Helper::selling_enabled() || isset( $cart_item_data['ddwcsub'] ) ) {
				return $cart_item_data;
			}

			$product = wc_get_product( $variation_id ? $variation_id : $product_id );

			if ( ! $product ) {
				return $cart_item_data;
			}

			$data = DDWCSUB_Cart_Helper::build_item_data( $product, $this->posted_choice() );

			if ( $data ) {
				$cart_item_data['ddwcsub'] = $data;
			}

			return $cart_item_data;
		}

		/**
		 * Keep the plan when the cart is restored from the session.
		 *
		 * @param array $item Cart item.
		 * @param array $values Session values.
		 * @return array
		 */
		public function ddwcsub_cart_item_from_session( $item, $values ) {
			if ( ! empty( $values['ddwcsub'] ) ) {
				$item['ddwcsub'] = $values['ddwcsub'];
			}

			return $item;
		}

		/**
		 * Charge today's price: trial and sign-up fee.
		 *
		 * @param \WC_Cart $cart Cart.
		 * @return void
		 */
		public function ddwcsub_set_cart_prices( $cart ) {
			$had_trial = null;

			foreach ( $cart->get_cart() as $key => $item ) {
				if ( empty( $item['ddwcsub']['plan'] ) || empty( $item['data'] ) ) {
					continue;
				}

				// One free trial per customer: a returning trialist pays from day one (the plan saved on the order follows).
				if ( ! empty( $item['ddwcsub']['plan']['trial_length'] ) ) {
					if ( null === $had_trial ) {
						$had_trial = DDWCSUB_Cart_Helper::had_trial( get_current_user_id(), WC()->customer ? WC()->customer->get_billing_email() : '' );
					}

					if ( $had_trial ) {
						$cart->cart_contents[ $key ]['ddwcsub']['plan']['trial_length'] = 0;
						$cart->cart_contents[ $key ]['ddwcsub']['no_trial']             = true;
						$item = $cart->cart_contents[ $key ];
					}
				}

				$product = $item['data'];
				$base    = $product->get_meta( '_ddwcsub_base_price' );

				if ( '' === $base ) {
					// Keep the catalog price: recurring totals are computed from it, not from today's price.
					$base = (float) $product->get_price( 'edit' );
					$product->update_meta_data( '_ddwcsub_base_price', $base );
				}

				$today = DDWCSUB_Cart_Helper::first_payment_price( $product, $item['ddwcsub']['plan'], (float) $base );

				$product->set_price( $today );

				// During a trial today's price is the sign-up fee (or nothing), not a discount: stop the block cart
				// striking the catalog price through and showing a "Save" badge.
				if ( ! empty( $item['ddwcsub']['plan']['trial_length'] ) ) {
					$product->set_regular_price( $today );
					$product->set_sale_price( '' );
				}
			}
		}

		/**
		 * Plan details under the item name (classic and block cart).
		 *
		 * @param array $data Item data.
		 * @param array $item Cart item.
		 * @return array
		 */
		public function ddwcsub_cart_item_data( $data, $item ) {
			if ( empty( $item['ddwcsub']['plan'] ) ) {
				return $data;
			}

			$plan = DDWCSUB_Plan_Helper::normalize( $item['ddwcsub']['plan'] );

			// ponytail: one line, because the block cart joins separate item-data rows with " / ".
			$first  = ddwcsub_format_date( DDWCSUB_Cart_Helper::first_renewal_date( $plan ) );
			$data[] = [
				'key'   => esc_html__( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ),
				'value' => esc_html(
					DDWCSUB_Plan_Helper::describe( $plan ) . ', ' . ( $plan['trial_length']
						/* translators: %s: date */
						? sprintf( __( 'first payment %s', 'devdiggers-subscriptions-for-woocommerce' ), $first )
						/* translators: %s: date */
						: sprintf( __( 'first renewal %s', 'devdiggers-subscriptions-for-woocommerce' ), $first ) )
				),
			];

			return $data;
		}

		/**
		 * Store the plan and recurring price on the order line (classic and block checkout).
		 *
		 * @param \WC_Order_Item_Product $item Order item.
		 * @param string                 $cart_item_key Key.
		 * @param array                  $values Cart item.
		 * @return void
		 */
		public function ddwcsub_order_line_item( $item, $cart_item_key, $values ) {
			if ( empty( $values['ddwcsub']['plan'] ) ) {
				return;
			}

			$plan = DDWCSUB_Plan_Helper::normalize( $values['ddwcsub']['plan'] );
			$base = $values['data']->get_meta( '_ddwcsub_base_price' );

			$item->add_meta_data( '_ddwcsub_plan', $plan, true );
			$item->add_meta_data( '_ddwcsub_recurring_price', DDWCSUB_Plan_Helper::get_price( $values['data'], $plan, '' !== $base ? (float) $base : null ), true );
			$item->add_meta_data( __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ), DDWCSUB_Plan_Helper::describe( $plan ), true );
		}

		/**
		 * Subscriptions need an account (saved cards, My Account).
		 *
		 * @param bool $required Required.
		 * @return bool
		 */
		public function ddwcsub_registration_required( $required ) {
			return $required || ddwcsub_cart_has_subscription();
		}

		/*
		|--------------------------------------------------------------------------
		| Classic checkout
		|--------------------------------------------------------------------------
		*/

		/**
		 * Recurring totals rows in the cart and checkout tables.
		 *
		 * @return void
		 */
		public function ddwcsub_render_recurring_totals() {
			$totals = DDWCSUB_Cart_Helper::get_recurring_totals();

			if ( $totals ) {
				self::template( 'recurring-totals', [ 'totals' => $totals ] );
			}
		}

		/**
		 * Consent checkbox above the place-order button.
		 *
		 * @return void
		 */
		public function ddwcsub_render_consent() {
			if ( 'yes' !== $this->ddwcsub_configuration['consent_required'] || ! ddwcsub_cart_has_subscription() ) {
				return;
			}

			self::template( 'checkout-consent', [ 'text' => DDWCSUB_Cart_Helper::get_consent_text() ] );
		}

		/**
		 * Consent must be given.
		 *
		 * @param array     $data Posted data.
		 * @param \WP_Error $errors Errors.
		 * @return void
		 */
		public function ddwcsub_validate_consent( $data, $errors ) {
			$consent = isset( $_POST['woocommerce-process-checkout-nonce'], $_POST['ddwcsub_consent'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' );

			if ( 'yes' === $this->ddwcsub_configuration['consent_required'] && ddwcsub_cart_has_subscription() && ! $consent ) {
				$errors->add( 'ddwcsub_consent', __( 'Please agree to the automatic renewal terms to subscribe.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}
		}

		/**
		 * Save the consent record on the order.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_save_consent( $order ) {
			$consent = isset( $_POST['woocommerce-process-checkout-nonce'], $_POST['ddwcsub_consent'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' );

			if ( ddwcsub_cart_has_subscription() && ( $consent || 'yes' !== $this->ddwcsub_configuration['consent_required'] ) ) {
				$order->update_meta_data( '_ddwcsub_consent', DDWCSUB_Cart_Helper::build_consent_record() );
			}
		}

		/*
		|--------------------------------------------------------------------------
		| My Account
		|--------------------------------------------------------------------------
		*/

		/**
		 * Query var.
		 *
		 * @param array $vars Vars.
		 * @return array
		 */
		public function ddwcsub_query_vars( $vars ) {
			$vars[] = $this->ddwcsub_configuration['my_account_endpoint'];
			return $vars;
		}

		/**
		 * Register the endpoint with WooCommerce, which then titles it through woocommerce_endpoint_{$endpoint}_title.
		 *
		 * @param array $vars WooCommerce query vars.
		 * @return array
		 */
		public function ddwcsub_wc_query_vars( $vars ) {
			$endpoint          = $this->ddwcsub_configuration['my_account_endpoint'];
			$vars[ $endpoint ] = $endpoint;
			return $vars;
		}

		/**
		 * Menu item before Log out.
		 *
		 * @param array $items Items.
		 * @return array
		 */
		public function ddwcsub_account_menu( $items ) {
			$endpoint = $this->ddwcsub_configuration['my_account_endpoint'];
			$logout   = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;

			unset( $items['customer-logout'] );
			$items[ $endpoint ] = esc_html( $this->ddwcsub_configuration['my_account_endpoint_title'] );

			if ( null !== $logout ) {
				$items['customer-logout'] = $logout;
			}

			return $items;
		}

		/**
		 * Title of our My Account endpoint (WooCommerce calls this only on that endpoint).
		 *
		 * @return string
		 */
		public function ddwcsub_endpoint_title() {
			global $wp;

			$endpoint = $this->ddwcsub_configuration['my_account_endpoint'];
			$id       = isset( $wp->query_vars[ $endpoint ] ) ? absint( $wp->query_vars[ $endpoint ] ) : 0;

			return $id ? sprintf(
				/* translators: %s: subscription number */
				esc_html__( 'Subscription %s', 'devdiggers-subscriptions-for-woocommerce' ),
				esc_html( ddwcsub_number( $id ) )
			) : esc_html( $this->ddwcsub_configuration['my_account_endpoint_title'] );
		}

		/**
		 * Endpoint content: list or one subscription.
		 *
		 * @param string $value Endpoint value (subscription ID).
		 * @return void
		 */
		public function ddwcsub_account_content( $value ) {
			$this->ddwcsub_print_message();

			$id = absint( $value );

			if ( $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription || ! $subscription->is_owned_by( get_current_user_id() ) ) {
					echo '<div class="ddwcsub-ui"><p class="ddwcsub-empty">' . esc_html__( 'This subscription was not found in your account.', 'devdiggers-subscriptions-for-woocommerce' ) . '</p></div>';
					return;
				}

				$this->render_subscription( $subscription, 'account' );
				return;
			}

			$this->render_list( get_current_user_id(), 'account' );
		}

		/**
		 * List of a customer's subscriptions.
		 *
		 * @param int    $user_id User ID.
		 * @param string $channel account.
		 * @return void
		 */
		protected function render_list( $user_id, $channel ) {
			$rows = ddwcsub_subscriptions()->query(
				[
					'owner'    => [
						'user_id' => $user_id,
						'email'   => '',
					],
					'per_page' => 100,
					'orderby'  => 'id',
				]
			);

			self::template(
				'subscriptions-list',
				[
					'subscriptions' => array_map(
						function ( $row ) {
							return new DDWCSUB_Subscription( $row );
						},
						$rows
					),
					'channel'       => $channel,
					'view_url'      => function ( $id ) use ( $channel ) {
						return self::view_url( $id, $channel );
					},
				]
			);
		}

		/**
		 * URL of one subscription for the channel.
		 *
		 * @param int    $subscription_id ID.
		 * @param string $channel account.
		 * @param array  $args Extra query args.
		 * @return string
		 */
		public static function view_url( $subscription_id, $channel, $args = [] ) {
			$base = ddwcsub_account_url( $subscription_id );

			return $args ? add_query_arg( $args, $base ) : $base;
		}

		/**
		 * One subscription with its actions, cancel flow or withdrawal step.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $channel account.
		 * @return void
		 */
		protected function render_subscription( DDWCSUB_Subscription $subscription, $channel ) {
			$view = '';

			if ( isset( $_GET['ddwcsub-view'], $_GET['ddwcsub-view-nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub-view-nonce'] ) ), 'ddwcsub_view_' . $subscription->get_id() ) ) {
				$view = sanitize_key( wp_unslash( $_GET['ddwcsub-view'] ) );
			}

			$args = [
				'subscription' => $subscription,
				'channel'      => $channel,
				'config'       => $this->ddwcsub_configuration,
				'adapter'      => ddwcsub_payments()->get_for_subscription( $subscription ),
				'back_url'     => ddwcsub_account_url(),
				'self_url'     => self::view_url( $subscription->get_id(), $channel ),
			];

			if ( 'cancel' === $view && $subscription->has_status( [ 'pending', 'active', 'past_due', 'on_hold', 'paused' ] ) ) {
				self::template( 'cancel-flow', $args );
				return;
			}

			if ( 'withdraw' === $view && ddwcsub_withdrawal_open( $subscription ) ) {
				self::template( 'withdrawal', $args );
				return;
			}

			self::template( 'subscription-view', $args );
		}

		/**
		 * [ddwcsub_subscribe id="123"]: a product's add-to-cart form with its plan picker, for landing pages. Without
		 * an ID it uses the product of the current page.
		 *
		 * @param array $atts Shortcode attributes.
		 * @return string
		 */
		public function ddwcsub_subscribe_shortcode( $atts ) {
			$atts = shortcode_atts( [ 'id' => 0 ], $atts, 'ddwcsub_subscribe' );
			$item = wc_get_product( absint( $atts['id'] ) ? absint( $atts['id'] ) : get_the_ID() );

			if ( ! $item || ! $item->is_purchasable() || ! DDWCSUB_Plan_Helper::is_subscribable( $item ) ) {
				return '';
			}

			// WooCommerce templates read the global product; restored below.
			$previous           = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
			$GLOBALS['product'] = $item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Templates read the global product; restored below.

			ob_start();
			?>
			<div class="woocommerce ddwcsub-subscribe-box">
				<a class="ddwcsub-subscribe-head" href="<?php echo esc_url( $item->get_permalink() ); ?>">
					<?php echo wp_kses_post( $item->get_image( 'woocommerce_gallery_thumbnail' ) ); ?>
					<span><?php echo esc_html( $item->get_name() ); ?></span>
				</a>
				<?php woocommerce_template_single_add_to_cart(); ?>
			</div>
			<?php

			$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restores the previous product.

			return ddwcsub_kses_output( ob_get_clean() );
		}

		/*
		|--------------------------------------------------------------------------
		| Request handling (all changes: nonce + ownership, then PRG redirect)
		|--------------------------------------------------------------------------
		*/

		/**
		 * Every POST from our front forms.
		 *
		 * @return void
		 */
		public function ddwcsub_handle_post() {
			// Only our forms: nothing is read from them before their nonce is checked below.
			if ( ! isset( $_POST['ddwcsub_do'], $_POST['ddwcsub_nonce'] ) || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- isset() only.
				return;
			}

			$nonce = sanitize_text_field( wp_unslash( $_POST['ddwcsub_nonce'] ) );
			$id    = isset( $_POST['ddwcsub_subscription'] ) ? absint( $_POST['ddwcsub_subscription'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Part of the nonce action, verified on the next line.

			// The public cancellation page signs its forms with one action, My Account forms with one per subscription.
			$cancel_page = (bool) wp_verify_nonce( $nonce, 'ddwcsub_cancel_contract' );
			$account     = $id && wp_verify_nonce( $nonce, 'ddwcsub_do_' . $id );

			if ( ! $cancel_page && ! $account ) {
				$back = wp_get_referer();
				$this->redirect( $back ? $back : ddwcsub_account_url(), __( 'The page expired. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
			}

			$do = sanitize_key( wp_unslash( $_POST['ddwcsub_do'] ) );

			if ( $cancel_page ) {
				if ( 'cancel_contract' === $do ) {
					$this->handle_cancel_contract();
				}
				return;
			}

			$subscription = ddwcsub_get_subscription( $id );

			if ( ! $subscription ) {
				$this->redirect( ddwcsub_account_url(), __( 'The page expired. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
			}

			if ( ! is_user_logged_in() || ! $subscription->is_owned_by( get_current_user_id() ) ) {
				// Another customer's subscription: never act, never reveal.
				wp_die(
					esc_html__( 'You cannot change this subscription.', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Not allowed', 'devdiggers-subscriptions-for-woocommerce' ),
					[
						'response'  => 403,
						'back_link' => true,
					]
				);
			}

			$back    = self::view_url( $id, 'account' );
			$context = [
				'channel'     => 'portal',
				'as_customer' => true,
			];

			switch ( $do ) {
				case 'cancel':
					$reason = isset( $_POST['ddwcsub_reason'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_reason'] ) ) : '';
					$result = ddwcsub_actions()->run( $subscription, 'cancel', [ 'reason' => $reason ], $context );

					if ( true === $result ) {
						$this->log_cancel_flow( $subscription, $reason );
					}

					$this->redirect( $back, is_wp_error( $result ) ? $result->get_error_message() : $this->cancel_message( $id ), is_wp_error( $result ) );
					break;

				case 'resubscribe':
					$allowed = ddwcsub_actions()->can( $subscription, 'resubscribe' );
					$items   = true === $allowed ? ddwcsub_actions()->resubscribe_items( $subscription ) : [];

					if ( true !== $allowed || ! $items ) {
						$this->redirect( $back, true !== $allowed ? $allowed->get_error_message() : __( 'The products of this subscription are no longer available.', 'devdiggers-subscriptions-for-woocommerce' ), true );
					}

					$this->start_resubscribe( $subscription, $items );
					break;

				case 'add_card':
					wp_safe_redirect( wc_get_endpoint_url( 'add-payment-method', '', wc_get_page_permalink( 'myaccount' ) ) );
					exit;

				default:
					$result = ddwcsub_actions()->run( $subscription, $do, $this->posted_action_args(), $context );

					$messages = [
						'address'        => __( 'Your address is updated.', 'devdiggers-subscriptions-for-woocommerce' ),
						'payment_method' => __( 'Your payment method is updated.', 'devdiggers-subscriptions-for-woocommerce' ),
						'reactivate'     => __( 'Your subscription will continue.', 'devdiggers-subscriptions-for-woocommerce' ),
						'withdraw'       => __( 'We received your withdrawal. A confirmation with the date and time is on its way by email.', 'devdiggers-subscriptions-for-woocommerce' ),
					];

					$this->redirect( $back, is_wp_error( $result ) ? $result->get_error_message() : ( isset( $messages[ $do ] ) ? $messages[ $do ] : __( 'Done.', 'devdiggers-subscriptions-for-woocommerce' ) ), is_wp_error( $result ) );
			}
		}

		/**
		 * Put an ended subscription's products in a fresh cart and go to checkout.
		 *
		 * @param \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription Ended subscription.
		 * @param array                                                       $items From resubscribe_items().
		 * @return void
		 */
		protected function start_resubscribe( $subscription, $items ) {
			if ( ! WC()->cart ) {
				wc_load_cart();
			}

			WC()->cart->empty_cart();

			// The plan travels on the item; add-to-cart checks for a posted plan are not needed here.
			remove_filter( 'woocommerce_add_to_cart_validation', [ $this, 'ddwcsub_validate_add_to_cart' ], 20 );

			foreach ( $items as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
				$limit   = $product ? DDWCSUB_Cart_Helper::limit_error( $product, get_current_user_id() ) : '';

				if ( $limit ) {
					wc_add_notice( $limit, 'error' );
					continue;
				}

				WC()->cart->add_to_cart( $item['product_id'], $item['quantity'], $item['variation_id'], $item['variation_id'] ? wc_get_product_variation_attributes( $item['variation_id'] ) : [], [ 'ddwcsub' => $item['ddwcsub'] ] );
			}

			ddwcsub_log( $subscription->get_id(), 'action', __( 'The customer started subscribing again (products added to the cart).', 'devdiggers-subscriptions-for-woocommerce' ), [ 'data' => [ 'action' => 'resubscribe' ] ] );

			wp_safe_redirect( WC()->cart->is_empty() ? wc_get_cart_url() : wc_get_checkout_url() );
			exit;
		}

		/**
		 * Action arguments from the POST (sanitized per field; validated by the actions service).
		 *
		 * @return array
		 */
		protected function posted_action_args() {
			$args = [];
			$id   = isset( $_POST['ddwcsub_subscription'] ) ? absint( $_POST['ddwcsub_subscription'] ) : 0;

			if ( ! isset( $_POST['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ddwcsub_nonce'] ) ), 'ddwcsub_do_' . $id ) ) {
				return $args;
			}

			foreach ( [ 'token_id' ] as $key ) {
				if ( isset( $_POST[ 'ddwcsub_' . $key ] ) ) {
					$args[ $key ] = absint( $_POST[ 'ddwcsub_' . $key ] );
				}
			}

			foreach ( [ 'type' ] as $key ) {
				if ( isset( $_POST[ 'ddwcsub_' . $key ] ) ) {
					$args[ $key ] = sanitize_text_field( wp_unslash( $_POST[ 'ddwcsub_' . $key ] ) );
				}
			}

			if ( isset( $_POST['ddwcsub_address'] ) && is_array( $_POST['ddwcsub_address'] ) ) {
				$args['address'] = array_map( 'sanitize_text_field', wp_unslash( $_POST['ddwcsub_address'] ) );
			}

			return $args;
		}

		/**
		 * "Canceled" message with the end date.
		 *
		 * @param int $subscription_id ID.
		 * @return string
		 */
		protected function cancel_message( $subscription_id ) {
			$subscription = ddwcsub_get_subscription( $subscription_id );
			$end          = $subscription ? $subscription->get( 'end_gmt' ) : '';

			return $end && ddwcsub_ts( $end ) > ddwcsub_now()
				/* translators: %s: date */
				? sprintf( __( 'Your subscription is canceled. It stays active until %s and will not renew. A confirmation is on its way by email.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $end ) )
				: __( 'Your subscription is canceled. A confirmation is on its way by email.', 'devdiggers-subscriptions-for-woocommerce' );
		}

		/**
		 * Cancel-flow analytics event.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param string               $reason Reason.
		 * @return void
		 */
		protected function log_cancel_flow( $subscription, $reason ) {
			ddwcsub_log(
				$subscription->get_id(),
				'cancel_flow',
				__( 'Canceled through the cancel flow.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					'data' => [
						'event'  => 'canceled',
						'reason' => $reason,
					],
				]
			);
		}

		/*
		|--------------------------------------------------------------------------
		| Cancellation page ([ddwcsub_cancel_contract], §312k BGB) — no save offers here (D11)
		|--------------------------------------------------------------------------
		*/

		/**
		 * The cancellation page.
		 *
		 * @return string
		 */
		public function ddwcsub_cancel_contract_shortcode() {
			$this->ddwcsub_enqueue_assets( true );
			ob_start();

			// Confirm and done are reached only by the redirect after the nonce-checked form, which signs the key.
			$step = '';
			$key  = '';

			if ( isset( $_GET['ddwcsub-key'], $_GET['ddwcsub-cc-nonce'], $_GET['ddwcsub-step'] ) ) {
				$candidate = sanitize_key( wp_unslash( $_GET['ddwcsub-key'] ) );

				if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub-cc-nonce'] ) ), 'ddwcsub_cc_' . $candidate ) ) {
					$key  = $candidate;
					$step = sanitize_key( wp_unslash( $_GET['ddwcsub-step'] ) );
				}
			}

			$data = $key ? get_transient( 'ddwcsub_cc_' . $key ) : false;

			// The confirmation link emailed to the subscription's address: its secret key is the proof (no nonce in an
			// email). Opening it only shows a button, so mail scanners that follow links cannot cancel anything.
			if ( isset( $_GET['ddwcsub-cc-link'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Emailed key link.
				$link_key = sanitize_key( wp_unslash( $_GET['ddwcsub-cc-link'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Emailed key link.
				$link     = get_transient( 'ddwcsub_ccl_' . $link_key );

				if ( is_array( $link ) ) {
					$step = 'link';
					$key  = $link_key;
					$data = $link;
				}
			}

			echo '<div class="ddwcsub-ui ddwcsub-cancel-contract">';
			$this->ddwcsub_print_message();

			self::template(
				'cancel-contract',
				[
					'step'   => in_array( $step, [ 'confirm', 'done', 'link' ], true ) && is_array( $data ) ? $step : '',
					'data'   => is_array( $data ) ? $data : [],
					'key'    => $key,
					'config' => $this->ddwcsub_configuration,
					'user'   => wp_get_current_user(),
				]
			);

			echo '</div>';

			return ddwcsub_kses_output( ob_get_clean() );
		}

		/**
		 * Cancellation page steps: form → confirm ("Jetzt kündigen") → done + confirmation email.
		 *
		 * @return void
		 */
		protected function handle_cancel_contract() {
			$url = ddwcsub_cancel_page_url();

			if ( 'yes' !== $this->ddwcsub_configuration['cancel_page_enabled'] ) {
				$this->redirect( home_url( '/' ), __( 'This page is not available.', 'devdiggers-subscriptions-for-woocommerce' ), true );
			}

			if ( ! isset( $_POST['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ddwcsub_nonce'] ) ), 'ddwcsub_cancel_contract' ) ) {
				$this->redirect( $url, __( 'The page expired. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
			}

			$step = isset( $_POST['ddwcsub_step'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_step'] ) ) : '';

			if ( 'review' === $step ) {
				if ( ! empty( $_POST['ddwcsub_website'] ) ) {
					$this->redirect( $url, __( 'The page expired. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				$data = [
					'name'   => isset( $_POST['ddwcsub_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ddwcsub_name'] ) ) : '',
					'email'  => isset( $_POST['ddwcsub_email'] ) ? sanitize_email( wp_unslash( $_POST['ddwcsub_email'] ) ) : '',
					'number' => isset( $_POST['ddwcsub_number'] ) ? absint( preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['ddwcsub_number'] ) ) ) ) : 0,
					'type'   => isset( $_POST['ddwcsub_type'] ) && 'extraordinary' === $_POST['ddwcsub_type'] ? 'extraordinary' : 'ordinary',
					'reason' => isset( $_POST['ddwcsub_reason_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ddwcsub_reason_text'] ) ) : '',
				];

				if ( ! $data['name'] || ! is_email( $data['email'] ) ) {
					$this->redirect( $url . '#ddwcsub-cancel-form', __( 'Enter your name and the email address of your subscription.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				// Each review stores the form for an hour, so cap reviews per address (looser than submissions: people fix typos).
				$review_key = 'ddwcsub_ccr_ip_' . md5( ddwcsub_client_ip() );
				$reviews    = (int) get_transient( $review_key );

				if ( $reviews >= 30 ) {
					$this->redirect( $url, __( 'Too many requests. Please wait 15 minutes and try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				set_transient( $review_key, $reviews + 1, 15 * MINUTE_IN_SECONDS );

				$key = wp_generate_password( 20, false, false );
				set_transient( 'ddwcsub_cc_' . strtolower( $key ), $data, HOUR_IN_SECONDS );
				wp_safe_redirect(
					add_query_arg(
						[
							'ddwcsub-step'     => 'confirm',
							'ddwcsub-key'      => strtolower( $key ),
							'ddwcsub-cc-nonce' => wp_create_nonce( 'ddwcsub_cc_' . strtolower( $key ) ),
						],
						$url
					)
				);
				exit;
			}

			if ( 'submit' === $step ) {
				$key  = isset( $_POST['ddwcsub_key'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_key'] ) ) : '';
				$data = get_transient( 'ddwcsub_cc_' . $key );

				if ( ! is_array( $data ) ) {
					$this->redirect( $url . '#ddwcsub-cancel-form', __( 'The page expired. Please fill in the form again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				// Limit submissions per IP (the form sends emails).
				$ip_key = 'ddwcsub_cc_ip_' . md5( ddwcsub_client_ip() ); // Rate limit on the connecting address: forwarded headers can be faked.
				$count  = (int) get_transient( $ip_key );

				if ( $count >= 10 ) {
					$this->redirect( $url, __( 'Too many requests. Please wait 15 minutes and try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				set_transient( $ip_key, $count + 1, 15 * MINUTE_IN_SECONDS );

				$data['received'] = ddwcsub_gmt();
				$data['matched']  = $this->cancel_matching_subscriptions( $data );
				set_transient( 'ddwcsub_cc_' . $key, $data, HOUR_IN_SECONDS );

				wp_safe_redirect(
					add_query_arg(
						[
							'ddwcsub-step'     => 'done',
							'ddwcsub-key'      => $key,
							'ddwcsub-cc-nonce' => wp_create_nonce( 'ddwcsub_cc_' . $key ),
						],
						$url
					)
				);
				exit;
			}

			if ( 'confirm_link' === $step ) {
				$key  = isset( $_POST['ddwcsub_key'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_key'] ) ) : '';
				$link = $key ? get_transient( 'ddwcsub_ccl_' . $key ) : false;

				if ( ! is_array( $link ) ) {
					$this->redirect( $url, __( 'This link has expired or was already used. Please send your cancellation again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				delete_transient( 'ddwcsub_ccl_' . $key );
				$subscription = ddwcsub_get_subscription( $link['id'] );

				// The link proves access to the subscription's own email address, so it ends it like its owner would.
				if ( ! $subscription || ! hash_equals( strtolower( $subscription->get_email() ), strtolower( $link['email'] ) ) || ! $this->cancel_verified( $subscription, $link ) ) {
					$this->redirect( $url, __( 'This subscription can no longer be canceled here. Please contact us.', 'devdiggers-subscriptions-for-woocommerce' ), true );
				}

				/* translators: %s: subscription number */
				$this->redirect( $url, sprintf( __( 'Subscription %s is canceled. We sent a confirmation with the end date to its email address.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $subscription->get_id() ) ) );
			}

			$this->redirect( $url, __( 'The page expired. Please try again.', 'devdiggers-subscriptions-for-woocommerce' ), true );
		}

		/**
		 * Cancel the subscriptions that match a cancellation notice. Unmatched notices are kept for the store.
		 *
		 * @param array $data Notice.
		 * @return int[] Canceled subscription IDs.
		 */
		protected function cancel_matching_subscriptions( $data ) {
			$user = get_user_by( 'email', $data['email'] );
			$ids  = ddwcsub_subscriptions()->query(
				[
					'owner'    => [
						'user_id' => $user ? $user->ID : 0,
						'email'   => $data['email'],
					],
					'status'   => [ 'pending', 'active', 'past_due', 'on_hold', 'paused' ],
					'per_page' => 50,
					'ids_only' => true,
				]
			);

			if ( $data['number'] ) {
				$ids = array_values( array_intersect( $ids, [ $data['number'] ] ) );
			}

			$done = [];
			$sent = [];

			foreach ( $ids as $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription ) {
					continue;
				}

				// The signed-in owner proved who they are: cancel now.
				if ( is_user_logged_in() && $subscription->is_owned_by( get_current_user_id() ) ) {
					if ( $this->cancel_verified( $subscription, $data ) ) {
						$done[] = $id;
					}
					continue;
				}

				/*
				 * Anyone can send the notice without signing in (§312k BGB), but an email address alone proves nothing.
				 * The subscription's own email address gets a one-time confirmation link instead; nothing changes until
				 * it is opened and confirmed. One link per subscription per hour, so the form cannot flood an inbox.
				 */
				if ( get_transient( 'ddwcsub_ccl_sent_' . $id ) ) {
					$sent[] = $id;
					continue;
				}

				$link_key = strtolower( wp_generate_password( 32, false, false ) );

				set_transient(
					'ddwcsub_ccl_' . $link_key,
					[
						'id'     => $id,
						'email'  => $subscription->get_email(),
						'name'   => $data['name'],
						'type'   => $data['type'],
						'reason' => $data['reason'],
					],
					7 * DAY_IN_SECONDS
				);
				set_transient( 'ddwcsub_ccl_sent_' . $id, 1, HOUR_IN_SECONDS );

				ddwcsub_send_email(
					'cancel_request',
					$subscription,
					[
						'confirm_url' => add_query_arg( 'ddwcsub-cc-link', $link_key, ddwcsub_cancel_page_url() ),
						'received'    => ddwcsub_gmt(),
					]
				);
				ddwcsub_log( $id, 'cancel_flow', __( 'Cancellation requested on the cancellation page. A confirmation link was emailed to the subscription\'s email address.', 'devdiggers-subscriptions-for-woocommerce' ) );
				$sent[] = $id;
			}

			// Every notice that did not end a subscription at once stays on record for the store.
			if ( ! $done || $sent ) {
				$unmatched   = (array) get_option( 'ddwcsub_unmatched_cancellations', [] );
				$unmatched[] = array_merge(
					$data,
					[
						'received' => ddwcsub_gmt(),
						'sent'     => $sent,
					]
				);
				update_option( 'ddwcsub_unmatched_cancellations', array_slice( $unmatched, -200 ), false );
			}

			return $done;
		}

		/**
		 * Cancel for someone who proved they own the subscription (signed in, or opened the emailed link).
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $notice Notice: type, reason, name.
		 * @return bool
		 */
		protected function cancel_verified( DDWCSUB_Subscription $subscription, $notice ) {
			if ( ! $subscription->has_status( [ 'pending', 'active', 'past_due', 'on_hold', 'paused' ] ) ) {
				return false;
			}

			$now    = 'extraordinary' === $notice['type'];
			$result = ddwcsub_actions()->cancel(
				$subscription,
				$now ? 'now' : 'end',
				'cancel_page',
				[
					'channel'     => 'cancel_page',
					'as_customer' => false,
					// A notice during the minimum term takes effect when the term ends; only a for-good-cause notice ends it at once.
					'min_term'    => ! $now,
				]
			);

			if ( true !== $result ) {
				return false;
			}

			ddwcsub_log(
				$subscription->get_id(),
				'cancel_flow',
				__( 'Canceled on the cancellation page.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					'data' => [
						'event'  => 'cancel_page',
						'type'   => $notice['type'],
						'reason' => $notice['reason'],
						'name'   => $notice['name'],
					],
				]
			);

			return true;
		}

		/*
		|--------------------------------------------------------------------------
		| Messages, footer, assets
		|--------------------------------------------------------------------------
		*/

		/**
		 * Redirect with a one-time message (works for logged-out visitors without a WooCommerce session).
		 *
		 * @param string $url URL.
		 * @param string $message Message.
		 * @param bool   $error Error.
		 * @return void
		 */
		protected function redirect( $url, $message, $error = false ) {
			$key = strtolower( wp_generate_password( 16, false, false ) );
			set_transient(
				'ddwcsub_msg_' . $key,
				[
					'message' => $message,
					'error'   => $error,
				],
				5 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect(
				add_query_arg(
					[
						'ddwcsub-msg'       => $key,
						'ddwcsub-msg-nonce' => wp_create_nonce( 'ddwcsub_msg_' . $key ),
					],
					remove_query_arg( [ 'ddwcsub-msg', 'ddwcsub-msg-nonce', 'ddwcsub-view', 'ddwcsub-view-nonce', 'ddwcsub-reason', 'ddwcsub-step', 'ddwcsub-key', 'ddwcsub-cc-nonce' ], $url )
				)
			);
			exit;
		}

		/**
		 * Print the one-time message.
		 *
		 * @return void
		 */
		public function ddwcsub_print_message() {
			static $printed = false;

			if ( $printed || ! isset( $_GET['ddwcsub-msg'], $_GET['ddwcsub-msg-nonce'] ) ) {
				return;
			}

			$key = sanitize_key( wp_unslash( $_GET['ddwcsub-msg'] ) );

			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub-msg-nonce'] ) ), 'ddwcsub_msg_' . $key ) ) {
				return;
			}

			$message = get_transient( 'ddwcsub_msg_' . $key );

			if ( is_array( $message ) ) {
				delete_transient( 'ddwcsub_msg_' . $key );
				$printed = true;
				printf( '<div class="ddwcsub-ui"><p class="ddwcsub-notice %1$s" role="%2$s">%3$s</p></div>', esc_attr( $message['error'] ? 'ddwcsub-notice-error' : 'ddwcsub-notice-success' ), esc_attr( $message['error'] ? 'alert' : 'status' ), esc_html( $message['message'] ) );
			}
		}

		/**
		 * Footer link to the cancellation page (§312k BGB: directly reachable without signing in).
		 *
		 * @return void
		 */
		public function ddwcsub_footer_link() {
			if ( 'yes' !== $this->ddwcsub_configuration['cancel_footer_link'] || 'yes' !== $this->ddwcsub_configuration['cancel_page_enabled'] || ! $this->ddwcsub_configuration['cancel_page_id'] || is_page( $this->ddwcsub_configuration['cancel_page_id'] ) ) {
				return;
			}

			printf(
				'<div class="ddwcsub-footer-link"><a class="ddwcsub-footer-cancel" href="%1$s">%2$s</a></div>',
				esc_url( ddwcsub_cancel_page_url() . '#ddwcsub-cancel-form' ),
				esc_html( $this->ddwcsub_configuration['cancel_button_label'] )
			);
		}

		/**
		 * Assets on pages that need them.
		 *
		 * @param bool $force Load styles and script now (a shortcode or widget on another page).
		 * @return void
		 */
		public function ddwcsub_enqueue_assets( $force = false ) {
			$force  = true === $force;
			$needed = $force || is_product() || is_cart() || is_checkout() || is_account_page() || is_page( $this->ddwcsub_configuration['cancel_page_id'] ) || 'yes' === $this->ddwcsub_configuration['cancel_footer_link'];

			if ( ! $needed ) {
				return;
			}

			wp_enqueue_style( 'ddwcsub-front', DDWCSUB_PLUGIN_URL . 'assets/css/front.css', [], filemtime( DDWCSUB_PLUGIN_FILE . 'assets/css/front.css' ) );
			wp_add_inline_style( 'ddwcsub-front', sprintf( '.ddwcsub-ui{--ddwcsub-accent:%1$s;--ddwcsub-accent-text:%2$s;}', sanitize_hex_color( $this->ddwcsub_configuration['accent_color'] ), sanitize_hex_color( $this->ddwcsub_configuration['accent_text_color'] ) ) );

			if ( $force || is_product() || is_account_page() ) {
				wp_enqueue_script( 'ddwcsub-front', DDWCSUB_PLUGIN_URL . 'assets/js/front.js', [], filemtime( DDWCSUB_PLUGIN_FILE . 'assets/js/front.js' ), true );
				wp_localize_script(
					'ddwcsub-front',
					'ddwcsubFrontObj',
					[
						'priceFormat' => [
							'decimals' => wc_get_price_decimals(),
							'decimal'  => wc_get_price_decimal_separator(),
							'thousand' => wc_get_price_thousand_separator(),
							'format'   => get_woocommerce_price_format(),
							'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
						],
					]
				);
			}
		}
	}
}
