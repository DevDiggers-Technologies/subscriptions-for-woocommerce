<?php
/**
 * File handler: wires the plugin together.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes;

use DDWCSubscriptions\Includes\Admin;
use DDWCSubscriptions\Includes\Common;
use DDWCSubscriptions\Includes\Front;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_File_Handler' ) ) {
	/**
	 * File handler class
	 */
	class DDWCSUB_File_Handler {
		/**
		 * Construct
		 */
		public function __construct() {
			global $ddwcsub_configuration;

			add_rewrite_endpoint( $ddwcsub_configuration['my_account_endpoint'], EP_PAGES );

			if ( 'yes' === get_option( 'ddwcsub_flush_rewrite_rules' ) ) {
				delete_option( 'ddwcsub_flush_rewrite_rules' );
				flush_rewrite_rules();
			}

			// Always: renewals, dunning, emails and order routing (D1: existing subscriptions keep working).
			new Common\DDWCSUB_Common_Hooks( $ddwcsub_configuration );

			// Subscription data on WooCommerce screens; its Status tools also run from the REST API and WP-CLI.
			new Admin\DDWCSUB_Woo_Screens_Hooks();

			if ( is_admin() ) {
				new DDWCSUB_Admin_Dashboard( $ddwcsub_configuration );
				new Admin\DDWCSUB_Admin_Hooks( $ddwcsub_configuration );
				new Admin\DDWCSUB_Setup_Wizard( $ddwcsub_configuration );
			}

			// Front: selling, My Account and the cancel paths.
			if ( ! is_admin() || wp_doing_ajax() ) {
				new Front\DDWCSUB_Front_Hooks( $ddwcsub_configuration );
			}
		}
	}
}
