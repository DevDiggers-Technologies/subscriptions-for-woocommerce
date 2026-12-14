<?php
/**
 * Front hooks: product page, cart, checkout, My Account and the cancellation page.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Front;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Front_Hooks' ) ) {
	/**
	 * Front hooks class
	 */
	class DDWCSUB_Front_Hooks extends DDWCSUB_Front_Functions {
		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			parent::__construct( $ddwcsub_configuration );

			$endpoint = $ddwcsub_configuration['my_account_endpoint'];

			// Product page and lists.
			add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'ddwcsub_render_product_plans' ], 15 );
			add_filter( 'woocommerce_get_price_html', [ $this, 'ddwcsub_price_html' ], 20, 2 );
			add_filter( 'woocommerce_is_purchasable', [ $this, 'ddwcsub_is_purchasable' ], 20, 2 );
			add_filter( 'woocommerce_variation_is_purchasable', [ $this, 'ddwcsub_is_purchasable' ], 20, 2 );

			// Cart.
			add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'ddwcsub_validate_add_to_cart' ], 20, 4 );
			add_filter( 'woocommerce_add_cart_item_data', [ $this, 'ddwcsub_add_cart_item_data' ], 20, 3 );
			add_action( 'woocommerce_check_cart_items', [ $this, 'ddwcsub_check_cart_limits' ] );
			add_filter( 'woocommerce_package_rates', [ $this, 'ddwcsub_free_shipping_rates' ], 20, 2 );
			add_filter( 'woocommerce_get_cart_item_from_session', [ $this, 'ddwcsub_cart_item_from_session' ], 20, 2 );
			add_action( 'woocommerce_before_calculate_totals', [ $this, 'ddwcsub_set_cart_prices' ], 20 );
			add_filter( 'woocommerce_get_item_data', [ $this, 'ddwcsub_cart_item_data' ], 20, 2 );
			add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'ddwcsub_order_line_item' ], 20, 3 );

			// Checkout (classic; the block checkout is wired in DDWCSUB_Store_Api).
			add_filter( 'woocommerce_checkout_registration_required', [ $this, 'ddwcsub_registration_required' ] );
			add_action( 'woocommerce_cart_totals_after_order_total', [ $this, 'ddwcsub_render_recurring_totals' ] );
			add_action( 'woocommerce_review_order_after_order_total', [ $this, 'ddwcsub_render_recurring_totals' ] );
			add_action( 'woocommerce_review_order_before_submit', [ $this, 'ddwcsub_render_consent' ] );
			add_action( 'woocommerce_after_checkout_validation', [ $this, 'ddwcsub_validate_consent' ], 20, 2 );
			add_action( 'woocommerce_checkout_create_order', [ $this, 'ddwcsub_save_consent' ] );
			new DDWCSUB_Store_Api( $ddwcsub_configuration );

			// My Account.
			add_filter( 'query_vars', [ $this, 'ddwcsub_query_vars' ] );
			add_filter( 'woocommerce_account_menu_items', [ $this, 'ddwcsub_account_menu' ] );
			add_action( 'woocommerce_account_' . $endpoint . '_endpoint', [ $this, 'ddwcsub_account_content' ] );
			// WooCommerce titles its own endpoints, so only our endpoint's title passes through us.
			add_filter( 'woocommerce_get_query_vars', [ $this, 'ddwcsub_wc_query_vars' ] );
			add_filter( 'woocommerce_endpoint_' . $endpoint . '_title', [ $this, 'ddwcsub_endpoint_title' ] );

			// Shortcodes and forms.
			add_shortcode( 'ddwcsub_cancel_contract', [ $this, 'ddwcsub_cancel_contract_shortcode' ] );
			add_shortcode( 'ddwcsub_subscribe', [ $this, 'ddwcsub_subscribe_shortcode' ] );
			add_action( 'template_redirect', [ $this, 'ddwcsub_handle_post' ], 6 );

			add_action( 'wp_footer', [ $this, 'ddwcsub_footer_link' ] );
			add_action( 'wp_enqueue_scripts', [ $this, 'ddwcsub_enqueue_assets' ] );
		}
	}
}
