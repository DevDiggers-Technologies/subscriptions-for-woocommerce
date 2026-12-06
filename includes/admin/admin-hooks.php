<?php
/**
 * Admin hooks.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Admin_Hooks' ) ) {
	/**
	 * Admin hooks class
	 */
	class DDWCSUB_Admin_Hooks extends DDWCSUB_Admin_Functions {
		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			parent::__construct( $ddwcsub_configuration );

			add_action( 'admin_init', [ $this, 'ddwcsub_register_settings' ] );
			add_filter( 'woocommerce_hidden_order_itemmeta', [ $this, 'ddwcsub_hide_order_item_meta' ] );
			add_action( 'admin_post_ddwcsub_subscription_action', [ $this, 'ddwcsub_subscription_action' ] );
			add_action( 'admin_post_ddwcsub_export_subscriptions', [ $this, 'ddwcsub_export_subscriptions' ] );
			add_action( 'admin_post_ddwcsub_email_preview', [ $this, 'ddwcsub_email_preview' ] );
			add_action( 'admin_post_ddwcsub_email_test', [ $this, 'ddwcsub_email_test' ] );
			add_action( 'wp_ajax_ddwcsub_toggle_email', [ $this, 'ddwcsub_toggle_email' ] );
			add_action( 'admin_notices', [ $this, 'ddwcsub_wc_withdrawal_notice' ] );
			add_action( 'admin_notices', 'ddwcsub_print_staging_notice' );
			add_action( 'admin_post_ddwcsub_confirm_live_site', [ $this, 'ddwcsub_confirm_live_site' ] );
			add_action( 'update_option_ddwcsub_my_account_endpoint', [ $this, 'ddwcsub_endpoint_changed' ], 10, 2 );

			new DDWCSUB_Product_Hooks();
		}
	}
}
