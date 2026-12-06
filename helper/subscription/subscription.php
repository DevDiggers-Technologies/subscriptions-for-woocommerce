<?php
/**
 * Subscription entity: one row of ddwcsub_subscriptions with its items and meta.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Subscription' ) ) {
	/**
	 * Subscription class
	 */
	class DDWCSUB_Subscription {
		/**
		 * Row data.
		 *
		 * @var array
		 */
		protected $data = [];

		/**
		 * Items cache.
		 *
		 * @var array|null
		 */
		protected $items = null;

		/**
		 * Construct
		 *
		 * @param array $row Database row.
		 */
		public function __construct( $row ) {
			$this->data = (array) $row;
		}

		/**
		 * Read a column.
		 *
		 * @param string $key Column.
		 * @return mixed
		 */
		public function get( $key ) {
			return isset( $this->data[ $key ] ) ? $this->data[ $key ] : null;
		}

		/**
		 * All columns.
		 *
		 * @return array
		 */
		public function get_data() {
			return $this->data;
		}

		/**
		 * ID.
		 *
		 * @return int
		 */
		public function get_id() {
			return (int) $this->get( 'id' );
		}

		/**
		 * Status slug.
		 *
		 * @return string
		 */
		public function get_status() {
			return (string) $this->get( 'status' );
		}

		/**
		 * Status check.
		 *
		 * @param string|array $status One or more statuses.
		 * @return bool
		 */
		public function has_status( $status ) {
			return in_array( $this->get_status(), (array) $status, true );
		}

		/**
		 * Customer user ID.
		 *
		 * @return int
		 */
		public function get_customer_id() {
			return (int) $this->get( 'customer_id' );
		}

		/**
		 * Billing email.
		 *
		 * @return string
		 */
		public function get_email() {
			return (string) $this->get( 'billing_email' );
		}

		/**
		 * Billing or shipping address.
		 *
		 * @param string $type billing|shipping.
		 * @return array
		 */
		public function get_address( $type = 'billing' ) {
			return ddwcsub_decode( $this->get( 'shipping' === $type ? 'shipping_address' : 'billing_address' ) );
		}

		/**
		 * Customer display name.
		 *
		 * @return string
		 */
		public function get_customer_name() {
			$billing = $this->get_address();
			$name    = trim( ( isset( $billing['first_name'] ) ? $billing['first_name'] : '' ) . ' ' . ( isset( $billing['last_name'] ) ? $billing['last_name'] : '' ) );

			if ( ! $name && $this->get_customer_id() ) {
				$user = get_userdata( $this->get_customer_id() );
				$name = $user ? $user->display_name : '';
			}

			return $name ? $name : $this->get_email();
		}

		/**
		 * Items (line, fee, shipping, one_time).
		 *
		 * @param string $type Item type filter.
		 * @return array
		 */
		public function get_items( $type = '' ) {
			if ( null === $this->items ) {
				$this->items = ddwcsub_subscriptions()->get_items( $this->get_id() );
			}

			if ( ! $type ) {
				return $this->items;
			}

			return array_values(
				array_filter(
					$this->items,
					function ( $item ) use ( $type ) {
						return in_array( $item['type'], (array) $type, true );
					}
				)
			);
		}

		/**
		 * Forget cached items after a change.
		 *
		 * @return void
		 */
		public function clear_items_cache() {
			$this->items = null;
		}

		/**
		 * Meta value.
		 *
		 * @param string $key Meta key.
		 * @param bool   $single Single value.
		 * @return mixed
		 */
		public function get_meta( $key, $single = true ) {
			return get_metadata( 'ddwcsub_subscription', $this->get_id(), $key, $single );
		}

		/**
		 * Save a meta value.
		 *
		 * @param string $key Meta key.
		 * @param mixed  $value Value.
		 * @return void
		 */
		public function update_meta( $key, $value ) {
			update_metadata( 'ddwcsub_subscription', $this->get_id(), $key, $value );
		}

		/**
		 * Delete a meta value.
		 *
		 * @param string $key Meta key.
		 * @return void
		 */
		public function delete_meta( $key ) {
			delete_metadata( 'ddwcsub_subscription', $this->get_id(), $key );
		}

		/**
		 * Billing period.
		 *
		 * @return string
		 */
		public function get_period() {
			return (string) $this->get( 'billing_period' );
		}

		/**
		 * Billing interval.
		 *
		 * @return int
		 */
		public function get_interval() {
			return max( 1, (int) $this->get( 'billing_interval' ) );
		}

		/**
		 * Recurring amount (store price convention).
		 *
		 * @return float
		 */
		public function get_recurring_total() {
			return (float) $this->get( 'recurring_total' );
		}

		/**
		 * Currency.
		 *
		 * @return string
		 */
		public function get_currency() {
			$currency = (string) $this->get( 'currency' );

			return $currency ? $currency : get_woocommerce_currency();
		}

		/**
		 * Whether any product on it is shipped (otherwise it renews, nothing is delivered).
		 *
		 * @return bool
		 */
		public function needs_shipping() {
			foreach ( $this->get_items( 'line' ) as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );

				if ( $product && $product->needs_shipping() ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Gateway ID.
		 *
		 * @return string
		 */
		public function get_payment_method() {
			return (string) $this->get( 'payment_method' );
		}

		/**
		 * Whether renewals wait for the customer to pay.
		 *
		 * @return bool
		 */
		public function is_manual() {
			return (bool) (int) $this->get( 'requires_manual' );
		}

		/**
		 * In trial right now.
		 *
		 * @return bool
		 */
		public function in_trial() {
			$trial_end = ddwcsub_ts( $this->get( 'trial_end_gmt' ) );

			return $trial_end && $trial_end > ddwcsub_now();
		}

		/**
		 * Price string "$20.00 every month".
		 *
		 * @return string
		 */
		public function get_price_string() {
			$prepaid = absint( $this->get_meta( '_prepaid_cycles' ) );

			if ( $prepaid > 1 ) {
				return ddwcsub_price_string( $this->get_recurring_total() * $prepaid, $this->get_period(), $this->get_interval() * $prepaid, $this->get_currency() );
			}

			return ddwcsub_price_string( $this->get_recurring_total(), $this->get_period(), $this->get_interval(), $this->get_currency() );
		}

		/**
		 * Product names joined, for titles.
		 *
		 * @return string
		 */
		public function get_title() {
			$names = [];

			foreach ( $this->get_items( 'line' ) as $item ) {
				$names[] = $item['quantity'] > 1 ? sprintf( '%s × %s', $item['name'], wc_stock_amount( $item['quantity'] ) ) : $item['name'];
			}

			return $names ? implode( ', ', $names ) : ddwcsub_number( $this->get_id() );
		}

		/**
		 * Owner check for a logged-in user or a magic-link session email.
		 *
		 * @param int    $user_id User ID.
		 * @param string $email Verified email (magic link).
		 * @return bool
		 */
		public function is_owned_by( $user_id, $email = '' ) {
			if ( $user_id && $this->get_customer_id() && (int) $user_id === $this->get_customer_id() ) {
				return true;
			}

			return $email && $this->get_email() && 0 === strcasecmp( $email, $this->get_email() );
		}
	}
}
