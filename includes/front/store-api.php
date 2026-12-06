<?php
/**
 * Block cart and checkout: recurring totals and the consent checkbox through the Store API (extension data
 * `ddwcsub`), the consent check on the server, and the small script that renders them in the order summary.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Front;

use DDWCSubscriptions\Helper\Checkout\DDWCSUB_Cart_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Store_Api' ) ) {
	/**
	 * Store API class
	 */
	class DDWCSUB_Store_Api {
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

			if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
				woocommerce_store_api_register_endpoint_data(
					[
						'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
						'namespace'       => 'ddwcsub',
						'data_callback'   => [ $this, 'cart_data' ],
						'schema_callback' => [ $this, 'cart_schema' ],
						'schema_type'     => ARRAY_A,
					]
				);
				woocommerce_store_api_register_endpoint_data(
					[
						'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
						'namespace'       => 'ddwcsub',
						'schema_callback' => [ $this, 'checkout_schema' ],
						'schema_type'     => ARRAY_A,
					]
				);
			}

			add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $this, 'check_consent' ], 10, 2 );
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		}

		/**
		 * Cart extension data.
		 *
		 * @return array
		 */
		public function cart_data() {
			$rows = [];

			$plus_tax = wc_tax_enabled() && ! wc_prices_include_tax();

			foreach ( DDWCSUB_Cart_Helper::get_recurring_totals() as $group ) {
				$every  = $group['interval'];
				$rows[] = [
					// Split for the block's totals rows: "Every month" on the left, "$37.80" on the right.
					'period'        => ucfirst( ddwcsub_period_label( $group['period'], $every ) ),
					'amount'        => html_entity_decode( wp_strip_all_tags( wc_price( $group['amount'] ) ), ENT_QUOTES, 'UTF-8' ) . ( empty( $group['shipping_amount'] ) ? '' : ' ' . __( 'incl. shipping', 'devdiggers-subscriptions-for-woocommerce' ) ),
					'plus_tax'      => $plus_tax,
					// Same as the classic checkout: say that tax comes on top when prices are shown before tax.
					'label'         => html_entity_decode( wp_strip_all_tags( $group['label'] ), ENT_QUOTES, 'UTF-8' ) . ( wc_tax_enabled() && ! wc_prices_include_tax() ? ' ' . __( '+ tax', 'devdiggers-subscriptions-for-woocommerce' ) : '' ),
					'first_renewal' => ddwcsub_format_date( $group['first_renewal'] ),
					'trial'         => ! empty( $group['trial'] ),
					'plan'          => $group['plan_text'],
					'coupon_note'   => $group['coupon_note'],
				];
			}

			$required = $rows && 'yes' === $this->ddwcsub_configuration['consent_required'];

			return [
				'recurring'        => $rows,
				'consent_required' => $required,
				'consent_text'     => $required ? DDWCSUB_Cart_Helper::get_consent_text() : '',
			];
		}

		/**
		 * Cart extension schema.
		 *
		 * @return array
		 */
		public function cart_schema() {
			return [
				'recurring'        => [
					'description' => __( 'Recurring totals', 'devdiggers-subscriptions-for-woocommerce' ),
					'type'        => 'array',
					'context'     => [ 'view', 'edit' ],
					'readonly'    => true,
				],
				'consent_required' => [
					'description' => __( 'Whether consent to the renewal terms is required', 'devdiggers-subscriptions-for-woocommerce' ),
					'type'        => 'boolean',
					'context'     => [ 'view', 'edit' ],
					'readonly'    => true,
				],
				'consent_text'     => [
					'description' => __( 'Renewal terms the customer agrees to', 'devdiggers-subscriptions-for-woocommerce' ),
					'type'        => 'string',
					'context'     => [ 'view', 'edit' ],
					'readonly'    => true,
				],
			];
		}

		/**
		 * Checkout extension schema (the consent flag sent by the block).
		 *
		 * @return array
		 */
		public function checkout_schema() {
			return [
				'consent' => [
					'description' => __( 'Customer agreed to the automatic renewal terms', 'devdiggers-subscriptions-for-woocommerce' ),
					'type'        => [ 'boolean', 'null' ],
					'context'     => [ 'view', 'edit' ],
				],
			];
		}

		/**
		 * Refuse a block checkout without consent; save the consent record.
		 *
		 * @param \WC_Order        $order Order.
		 * @param \WP_REST_Request $request Request.
		 * @return void
		 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException Missing consent.
		 */
		public function check_consent( $order, $request ) {
			if ( ! ddwcsub_cart_has_subscription() ) {
				return;
			}

			$extensions = $request->get_param( 'extensions' );
			$consent    = ! empty( $extensions['ddwcsub']['consent'] );

			if ( 'yes' === $this->ddwcsub_configuration['consent_required'] && ! $consent ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'ddwcsub_consent_required', esc_html__( 'Please agree to the automatic renewal terms to subscribe.', 'devdiggers-subscriptions-for-woocommerce' ), 400 );
			}

			$order->update_meta_data( '_ddwcsub_consent', DDWCSUB_Cart_Helper::build_consent_record() );
		}

		/**
		 * The block script on block cart/checkout pages.
		 *
		 * @return void
		 */
		public function enqueue() {
			if ( ! ( is_cart() || is_checkout() ) || ! function_exists( 'has_block' ) ) {
				return;
			}

			$page_id = is_cart() ? wc_get_page_id( 'cart' ) : wc_get_page_id( 'checkout' );

			if ( ! has_block( 'woocommerce/cart', $page_id ) && ! has_block( 'woocommerce/checkout', $page_id ) ) {
				return;
			}

			wp_enqueue_script( 'ddwcsub-blocks', DDWCSUB_PLUGIN_URL . 'assets/js/blocks.js', [ 'wc-blocks-checkout', 'wp-plugins', 'wp-element', 'wp-data', 'wp-i18n' ], filemtime( DDWCSUB_PLUGIN_FILE . 'assets/js/blocks.js' ), true );
			wp_set_script_translations( 'ddwcsub-blocks', 'devdiggers-subscriptions-for-woocommerce', DDWCSUB_PLUGIN_FILE . 'i18n' );
		}
	}
}
