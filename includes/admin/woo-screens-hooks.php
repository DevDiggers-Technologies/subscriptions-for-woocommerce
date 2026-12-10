<?php
/**
 * Subscription data on WooCommerce and WordPress screens: hooks.
 *
 * Shared by the free plugin and Pro (same file in both).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Woo_Screens_Hooks' ) ) {
	/**
	 * Woo screens hooks class
	 */
	class DDWCSUB_Woo_Screens_Hooks extends DDWCSUB_Woo_Screens_Functions {
		/**
		 * Construct
		 */
		public function __construct() {
			// Orders list (orders tables and posts).
			add_filter( 'woocommerce_shop_order_list_table_columns', [ $this, 'ddwcsub_order_columns' ] );
			add_action( 'woocommerce_shop_order_list_table_custom_column', [ $this, 'ddwcsub_order_column' ], 10, 2 );
			add_filter( 'manage_edit-shop_order_columns', [ $this, 'ddwcsub_order_columns' ] );
			add_action( 'manage_shop_order_posts_custom_column', [ $this, 'ddwcsub_order_column_legacy' ], 10, 2 );
			add_action( 'woocommerce_order_list_table_restrict_manage_orders', [ $this, 'ddwcsub_order_filter' ], 10, 2 );
			add_filter( 'woocommerce_order_list_table_prepare_items_query_args', [ $this, 'ddwcsub_filter_orders' ] );
			add_action( 'restrict_manage_posts', [ $this, 'ddwcsub_posts_filter' ], 10, 2 );
			add_filter( 'request', [ $this, 'ddwcsub_filter_posts' ] );

			// Orders search.
			add_filter( 'woocommerce_hpos_admin_search_filters', [ $this, 'ddwcsub_search_filters' ] );
			add_filter( 'woocommerce_hpos_generate_where_for_search_filter', [ $this, 'ddwcsub_search_where' ], 10, 4 );
			add_filter( 'woocommerce_order_table_search_query_meta_keys', [ $this, 'ddwcsub_search_meta_keys' ] );
			add_filter( 'woocommerce_shop_order_search_fields', [ $this, 'ddwcsub_search_meta_keys' ] );

			// Edit order and the orders list preview.
			add_action( 'add_meta_boxes', [ $this, 'ddwcsub_add_order_box' ], 10, 2 );
			add_action( 'woocommerce_after_order_itemmeta', [ $this, 'ddwcsub_item_schedule' ], 10, 3 );
			add_filter( 'woocommerce_order_actions', [ $this, 'ddwcsub_order_actions' ], 10, 2 );
			add_action( 'woocommerce_order_action_ddwcsub_order_retry', [ $this, 'ddwcsub_action_retry_renewal' ] );
			add_action( 'woocommerce_order_action_ddwcsub_order_renew_now', [ $this, 'ddwcsub_action_renew_now' ] );
			add_filter( 'woocommerce_admin_order_preview_get_order_details', [ $this, 'ddwcsub_preview_details' ], 10, 2 );
			add_action( 'woocommerce_admin_order_preview_end', [ $this, 'ddwcsub_preview_template' ] );

			// Users.
			add_filter( 'manage_users_columns', [ $this, 'ddwcsub_user_columns' ] );
			add_filter( 'manage_users_custom_column', [ $this, 'ddwcsub_user_column' ], 11, 3 );
			add_action( 'show_user_profile', [ $this, 'ddwcsub_user_profile' ], 20 );
			add_action( 'edit_user_profile', [ $this, 'ddwcsub_user_profile' ], 20 );

			// Products.
			add_filter( 'manage_edit-product_columns', [ $this, 'ddwcsub_product_columns' ], 20 );
			add_action( 'manage_product_posts_custom_column', [ $this, 'ddwcsub_product_column' ], 10, 2 );
			add_action( 'ddwcsub_product_panel_top', [ $this, 'ddwcsub_product_panel_subscribers' ] );

			// WordPress dashboard and WooCommerce > Status.
			add_action( 'wp_dashboard_setup', [ $this, 'ddwcsub_dashboard_setup' ] );
			add_action( 'woocommerce_system_status_report', [ $this, 'ddwcsub_status_report' ] );
			add_filter( 'woocommerce_debug_tools', [ $this, 'ddwcsub_debug_tools' ] );
		}
	}
}
