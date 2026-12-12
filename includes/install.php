<?php
/**
 * Install routine: schema, defaults, pages, capabilities, schedules.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Install' ) ) {
	/**
	 * Install class
	 */
	class DDWCSUB_Install {
		/**
		 * Plugin capabilities.
		 *
		 * @var array
		 */
		public static $capabilities = [ 'ddwcsub_manage_subscriptions', 'ddwcsub_manage_settings', 'ddwcsub_view_reports' ];

		/**
		 * Plugin tables (without the WordPress prefix).
		 *
		 * @var array
		 */
		public static $tables = [ 'ddwcsub_subscriptions', 'ddwcsub_subscription_items', 'ddwcsub_subscriptionmeta', 'ddwcsub_renewals', 'ddwcsub_log', 'ddwcsub_mrr_events', 'ddwcsub_revenue' ];

		/**
		 * On plugin activation.
		 *
		 * @return void
		 */
		public static function ddwcsub_on_plugin_activation() {
			// No redirect after activation: WordPress shows its usual "Plugin activated" screen. The setup wizard opens the
			// first time the store opens the plugin's dashboard.
			add_option( 'ddwcsub_installed_at', time() );

			// The schema can only be created once WooCommerce is loaded (pages use its functions); install runs on init.
			update_option( 'ddwcsub_run_install', 'yes' );
			update_option( 'ddwcsub_flush_rewrite_rules', 'yes' );
		}

		/**
		 * On plugin deactivation: stop our scheduled actions. Subscriptions are not touched.
		 *
		 * @return void
		 */
		public static function ddwcsub_on_plugin_deactivation() {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( 'ddwcsub_sweep' );
			}

			flush_rewrite_rules();
		}

		/**
		 * Full install: schema, defaults, pages, capabilities.
		 *
		 * @return void
		 */
		public static function ddwcsub_run_install() {
			self::ddwcsub_create_schema();
			self::ddwcsub_add_capabilities();
			self::ddwcsub_create_pages();
			self::ddwcsub_start_mrr_backfill();
			self::ddwcsub_start_revenue_backfill();

			delete_option( 'ddwcsub_run_install' );
		}

		/**
		 * Create the tables.
		 *
		 * @return void
		 */
		public static function ddwcsub_create_schema() {
			global $wpdb;

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$collate = $wpdb->get_charset_collate();

			dbDelta(
				"CREATE TABLE {$wpdb->prefix}ddwcsub_subscriptions (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				status varchar(20) NOT NULL DEFAULT 'pending',
				customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
				billing_email varchar(200) NOT NULL DEFAULT '',
				parent_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				currency varchar(10) NOT NULL DEFAULT '',
				billing_period varchar(10) NOT NULL DEFAULT 'month',
				billing_interval smallint(5) unsigned NOT NULL DEFAULT 1,
				start_gmt datetime NULL DEFAULT NULL,
				trial_end_gmt datetime NULL DEFAULT NULL,
				next_payment_gmt datetime NULL DEFAULT NULL,
				end_gmt datetime NULL DEFAULT NULL,
				last_payment_gmt datetime NULL DEFAULT NULL,
				paused_until_gmt datetime NULL DEFAULT NULL,
				cancelled_gmt datetime NULL DEFAULT NULL,
				payment_method varchar(100) NOT NULL DEFAULT '',
				payment_method_title varchar(200) NOT NULL DEFAULT '',
				requires_manual tinyint(1) NOT NULL DEFAULT 0,
				recurring_total decimal(19,4) NOT NULL DEFAULT 0,
				renewal_count int(10) unsigned NOT NULL DEFAULT 0,
				max_renewals int(10) unsigned NOT NULL DEFAULT 0,
				billing_address longtext NULL,
				shipping_address longtext NULL,
				source varchar(40) NOT NULL DEFAULT '',
				source_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_gmt datetime NOT NULL,
				updated_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status_next (status,next_payment_gmt),
				KEY customer_id (customer_id),
				KEY billing_email (billing_email(100)),
				KEY parent_order_id (parent_order_id),
				KEY source (source,source_id),
				KEY status_end (status,end_gmt),
				KEY status_cancelled (status,cancelled_gmt),
				KEY start_gmt (start_gmt),
				KEY trial_end_gmt (trial_end_gmt),
				KEY currency_status (currency,status),
				KEY payment_method (payment_method)
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_subscription_items (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				subscription_id bigint(20) unsigned NOT NULL,
				type varchar(20) NOT NULL DEFAULT 'line',
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(255) NOT NULL DEFAULT '',
				quantity decimal(19,4) NOT NULL DEFAULT 1,
				price decimal(19,4) NOT NULL DEFAULT 0,
				tax_class varchar(100) NOT NULL DEFAULT '',
				meta longtext NULL,
				PRIMARY KEY  (id),
				KEY subscription_id (subscription_id),
				KEY product_id (product_id),
				KEY variation_id (variation_id)
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_subscriptionmeta (
				meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ddwcsub_subscription_id bigint(20) unsigned NOT NULL DEFAULT 0,
				meta_key varchar(255) NULL DEFAULT NULL,
				meta_value longtext NULL,
				PRIMARY KEY  (meta_id),
				KEY ddwcsub_subscription_id (ddwcsub_subscription_id),
				KEY meta_key (meta_key(191)),
				KEY meta_key_value (meta_key(100),meta_value(100))
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_renewals (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				subscription_id bigint(20) unsigned NOT NULL,
				period_key varchar(20) NOT NULL,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'claimed',
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				amount decimal(19,4) NOT NULL DEFAULT 0,
				decline_code varchar(80) NOT NULL DEFAULT '',
				decline_type varchar(20) NOT NULL DEFAULT '',
				recovered tinyint(1) NOT NULL DEFAULT 0,
				created_gmt datetime NOT NULL,
				updated_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY sub_period (subscription_id,period_key),
				KEY status (status),
				KEY order_id (order_id),
				KEY recovered (recovered,updated_gmt)
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				subscription_id bigint(20) unsigned NOT NULL DEFAULT 0,
				renewal_id bigint(20) unsigned NOT NULL DEFAULT 0,
				type varchar(30) NOT NULL DEFAULT 'note',
				actor varchar(40) NOT NULL DEFAULT 'system',
				message text NULL,
				amount decimal(19,4) NOT NULL DEFAULT 0,
				data longtext NULL,
				created_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY subscription_id (subscription_id),
				KEY type_created (type,created_gmt)
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_mrr_events (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				subscription_id bigint(20) unsigned NOT NULL,
				type varchar(20) NOT NULL,
				mrr_before decimal(19,4) NOT NULL DEFAULT 0,
				mrr_after decimal(19,4) NOT NULL DEFAULT 0,
				currency varchar(10) NOT NULL DEFAULT '',
				reason varchar(40) NOT NULL DEFAULT '',
				created_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY subscription_created (subscription_id,created_gmt),
				KEY created_gmt (created_gmt),
				KEY created_mrr (created_gmt,currency,mrr_before,mrr_after)
				) $collate;
				CREATE TABLE {$wpdb->prefix}ddwcsub_revenue (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL,
				subscription_id bigint(20) unsigned NOT NULL DEFAULT 0,
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				split tinyint(1) NOT NULL DEFAULT 1,
				type varchar(20) NOT NULL DEFAULT 'parent',
				currency varchar(10) NOT NULL DEFAULT '',
				customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
				billing_email varchar(200) NOT NULL DEFAULT '',
				method varchar(200) NOT NULL DEFAULT '',
				net decimal(19,4) NOT NULL DEFAULT 0,
				refunded decimal(19,4) NOT NULL DEFAULT 0,
				paid_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id),
				KEY paid_gmt (paid_gmt),
				KEY subscription_id (subscription_id),
				KEY customer_id (customer_id),
				KEY billing_email (billing_email(100))
				) $collate;"
			);
		}

		/**
		 * Fill the MRR event log from existing subscriptions, in background batches.
		 *
		 * @return void
		 */
		public static function ddwcsub_start_mrr_backfill() {
			if ( (int) get_option( 'ddwcsub_mrr_backfill', 0 ) < 0 ) {
				return;
			}

			if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( 'ddwcsub_mrr_backfill' ) ) {
				as_enqueue_async_action( 'ddwcsub_mrr_backfill', [], 'ddwcsub' );
			}
		}

		/**
		 * Fill the revenue ledger from existing subscription orders, in background batches.
		 *
		 * @return void
		 */
		public static function ddwcsub_start_revenue_backfill() {
			if ( (int) get_option( 'ddwcsub_revenue_backfill', 0 ) < 0 ) {
				return;
			}

			if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( 'ddwcsub_revenue_backfill' ) ) {
				as_enqueue_async_action( 'ddwcsub_revenue_backfill', [], 'ddwcsub' );
			}
		}

		/**
		 * Give administrators and shop managers the plugin capabilities.
		 *
		 * @return void
		 */
		public static function ddwcsub_add_capabilities() {
			foreach ( [ 'administrator', 'shop_manager' ] as $role_name ) {
				$role = get_role( $role_name );

				if ( $role ) {
					foreach ( self::$capabilities as $capability ) {
						$role->add_cap( $capability );
					}
				}
			}
		}

		/**
		 * Create the cancellation page (§312k BGB) once.
		 *
		 * @return void
		 */
		public static function ddwcsub_create_pages() {
			$pages = [
				'ddwcsub_cancel_page_id' => [
					'title'   => __( 'Cancel a subscription', 'devdiggers-subscriptions-for-woocommerce' ),
					'slug'    => 'cancel-subscription',
					'content' => '<!-- wp:shortcode -->[ddwcsub_cancel_contract]<!-- /wp:shortcode -->',
				],
			];

			foreach ( $pages as $option => $page ) {
				$page_id = absint( get_option( $option ) );

				if ( $page_id && get_post( $page_id ) && 'trash' !== get_post_status( $page_id ) ) {
					continue;
				}

				// A page that already holds the shortcode (options wiped, plugin reinstalled) is reused, not duplicated.
				$existing = get_posts(
					[
						'post_type'      => 'page',
						'post_status'    => 'publish',
						's'              => wp_strip_all_tags( $page['content'] ),
						'posts_per_page' => 1,
						'fields'         => 'ids',
					]
				);

				if ( $existing ) {
					update_option( $option, (int) $existing[0] );
					continue;
				}

				$page_id = wp_insert_post(
					[
						'post_type'      => 'page',
						'post_status'    => 'publish',
						'post_title'     => $page['title'],
						'post_name'      => $page['slug'],
						'post_content'   => $page['content'],
						'comment_status' => 'closed',
					]
				);

				if ( $page_id && ! is_wp_error( $page_id ) ) {
					update_option( $option, $page_id );
					// Marks the page as ours: uninstall deletes only pages the plugin created, never a page the store chose.
					update_post_meta( $page_id, '_ddwcsub_created_page', 'yes' );
				}
			}
		}

		/**
		 * Default cancellation reasons.
		 *
		 * @return array
		 */
		public static function ddwcsub_get_default_reasons() {
			return [
				[
					'slug'   => 'too_much',
					'label'  => __( 'I have too much product', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'too_expensive',
					'label'  => __( 'It is too expensive', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'too_often',
					'label'  => __( 'Deliveries come too often', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'travel',
					'label'  => __( 'I am traveling or away', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'try_other',
					'label'  => __( 'I want to try a different product', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'not_happy',
					'label'  => __( 'I am not happy with the product', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
				[
					'slug'   => 'other',
					'label'  => __( 'Another reason', 'devdiggers-subscriptions-for-woocommerce' ),
					'status' => 'active',
				],
			];
		}
	}
}
