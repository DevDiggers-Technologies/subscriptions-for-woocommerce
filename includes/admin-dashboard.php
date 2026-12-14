<?php
/**
 * Admin dashboard: menus, screens, assets, footer.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes;

use DevDiggers\Framework\Includes\DDFW_Plugin_Dashboard;
use DevDiggers\Framework\Includes\DDFW_Assets;
use DevDiggers\Framework\Includes\DDFW_Layout;
use DevDiggers\Framework\Includes\DDFW_SVG;
use DDWCSubscriptions\Templates\Admin;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Admin_Dashboard' ) ) {
	/**
	 * Admin dashboard class
	 */
	class DDWCSUB_Admin_Dashboard {
		/**
		 * Configuration.
		 *
		 * @var array
		 */
		protected $ddwcsub_configuration;

		/**
		 * Framework dashboard.
		 *
		 * @var DDFW_Plugin_Dashboard|null
		 */
		protected $dashboard = null;

		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			$this->ddwcsub_configuration = $ddwcsub_configuration;

			if ( ! class_exists( '\DevDiggers\Framework\Includes\DDFW_Plugin_Dashboard' ) ) {
				return;
			}

			add_filter( 'ddfw_modify_svg_icons', [ $this, 'ddwcsub_add_svg_icons' ], 10, 2 );

			$this->ddwcsub_add_dashboard_menu();

			add_action( 'admin_enqueue_scripts', [ $this, 'ddwcsub_enqueue_admin_scripts' ] );
			add_filter( 'admin_footer_text', [ $this, 'ddwcsub_set_admin_footer_text' ], 99 );
		}

		/**
		 * Tab icons.
		 *
		 * @param array $icons Icons.
		 * @param array $args Args.
		 * @return array
		 */
		public function ddwcsub_add_svg_icons( $icons, $args ) {
			$size = ! empty( $args['size'] ) ? (int) $args['size'] : 24;
			$open = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">';
			$list = [
				'ddwcsub-products'     => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
				'ddwcsub-checkout'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
				'ddwcsub-renewals'     => '<path d="m17 2 4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
				'ddwcsub-portal'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
				'ddwcsub-cancellation' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/>',
				'ddwcsub-dunning'      => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
				'ddwcsub-legal'        => '<path d="M12 3v18M5 7h14M5 7l-3 7a4 4 0 0 0 6 0zM19 7l-3 7a4 4 0 0 0 6 0z"/>',
				'ddwcsub-emails'       => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/>',
				'ddwcsub-integrations' => '<path d="M9 2v6M15 2v6"/><path d="M6 8h12v4a6 6 0 0 1-12 0z"/><path d="M12 18v4"/>',
				'ddwcsub-shortcodes'   => '<path d="M8 4H5v16h3M16 4h3v16h-3"/>',
				'ddwcsub-advanced'     => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
			];

			foreach ( $list as $name => $paths ) {
				$icons[ $name ] = $open . $paths . '</svg>';
			}

			return $icons;
		}

		/**
		 * The plugin logo: a box inside a renewal loop.
		 *
		 * @return string
		 */
		public static function ddwcsub_get_logo() {
			return '<svg width="32" height="32" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect width="64" height="64" rx="17" fill="#0256ff"/><path d="M45 21a17 17 0 1 0 3.5 15" stroke="#fff" stroke-width="5" stroke-linecap="round"/><path d="M47 12v10H37" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/><path d="M32 23l9 5v9l-9 5-9-5v-9z" fill="#cfe0ff"/></svg>';
		}

		/**
		 * Menus.
		 *
		 * @return void
		 */
		public function ddwcsub_add_dashboard_menu() {
			$tab = function ( $label, $icon, $callback ) {
				return [
					'label'    => $label,
					'icon'     => DDFW_SVG::get_svg_icon( $icon, true, [ 'size' => 18 ] ),
					'callback' => [ $this, $callback ],
				];
			};

			$attention = 0;

			if ( ddwcsub_current_user_can() ) {
				$attention = ddwcsub_subscriptions()->count( [ 'failed' => true ] );
			}

			$args = [
				'page_title'              => esc_html__( 'DevDiggers Subscriptions for WooCommerce', 'devdiggers-subscriptions-for-woocommerce' ),
				'menu_title'              => $attention ? esc_html__( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ) . ' <span class="awaiting-mod">' . absint( $attention ) . '</span>' : esc_html__( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
				'slug'                    => 'ddwcsub-dashboard',
				'plugin_name'             => self::ddwcsub_get_logo() . ' ' . esc_html__( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
				'capability'              => 'ddwcsub_manage_subscriptions',
				'upgrade_url'             => ddwcsub_get_pro_url(),
				'screen_options_callback' => [ $this, 'ddwcsub_add_screen_options' ],
				'search'                  => [
					'placeholder' => esc_html__( 'Search subscriptions, customers, orders and settings', 'devdiggers-subscriptions-for-woocommerce' ),
					'index'       => [ $this, 'ddwcsub_search_index' ],
					'callback'    => [ $this, 'ddwcsub_search_find' ],
					'sources'     => [ 'orders', 'customers' ],
				],
				'menus'                   => [
					'dashboard'     => [
						'label'    => esc_html__( 'Dashboard', 'devdiggers-subscriptions-for-woocommerce' ),
						'callback' => [ $this, 'ddwcsub_get_dashboard_template' ],
						'layout'   => 'full-width',
					],
					'subscriptions' => [
						'label'    => esc_html__( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
						'callback' => [ $this, 'ddwcsub_get_subscriptions_template' ],
						'layout'   => 'full-width',
					],
					'reports'       => [
						'label'    => esc_html__( 'Reports', 'devdiggers-subscriptions-for-woocommerce' ),
						'callback' => [ $this, 'ddwcsub_get_reports_template' ],
						'layout'   => 'full-width',
					],
					'retention'     => [
						'label'    => esc_html__( 'Retention', 'devdiggers-subscriptions-for-woocommerce' ),
						'callback' => [ $this, 'ddwcsub_get_retention_template' ],
						'layout'   => 'full-width',
					],
					'configuration' => [
						'label'  => esc_html__( 'Configuration', 'devdiggers-subscriptions-for-woocommerce' ),
						'layout' => 'sidebar',
						'tabs'   => [
							'general'      => $tab( esc_html__( 'General', 'devdiggers-subscriptions-for-woocommerce' ), 'general', 'ddwcsub_configuration_tab' ),
							'products'     => $tab( esc_html__( 'Subscribe & Save', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-products', 'ddwcsub_configuration_tab' ),
							'checkout'     => $tab( esc_html__( 'Checkout', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-checkout', 'ddwcsub_configuration_tab' ),
							'renewals'     => $tab( esc_html__( 'Renewals', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-renewals', 'ddwcsub_configuration_tab' ),
							'portal'       => $tab( esc_html__( 'Customer Actions', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-portal', 'ddwcsub_configuration_tab' ),
							'cancellation' => $tab( esc_html__( 'Cancellation', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-cancellation', 'ddwcsub_configuration_tab' ),
							'dunning'      => $tab( esc_html__( 'Failed Payments', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-dunning', 'ddwcsub_configuration_tab' ),
							'legal'        => $tab( esc_html__( 'Reminders & Legal', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-legal', 'ddwcsub_configuration_tab' ),
							'emails'       => $tab( esc_html__( 'Emails', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-emails', 'ddwcsub_configuration_tab' ),
							'shortcodes'   => $tab( esc_html__( 'Shortcodes', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-shortcodes', 'ddwcsub_shortcodes_tab' ),
							'integrations' => $tab( esc_html__( 'Integrations', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-integrations', 'ddwcsub_integration_tab' ),
							'advanced'     => $tab( esc_html__( 'Advanced', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-advanced', 'ddwcsub_configuration_tab' ),
							'migration'    => $tab( esc_html__( 'Migration', 'devdiggers-subscriptions-for-woocommerce' ), 'upload', 'ddwcsub_get_migration_template' ),
						],
					],
				],
			];

			if ( ! ddwcsub_current_user_can( 'ddwcsub_manage_settings' ) ) {
				unset( $args['menus']['configuration'], $args['menus']['retention'] );
			}

			if ( ! ddwcsub_current_user_can( 'ddwcsub_view_reports' ) ) {
				$args['menus'] = [ 'subscriptions' => $args['menus']['subscriptions'] ] + $args['menus'];
				unset( $args['menus']['dashboard'], $args['menus']['reports'] );
			}

			$this->dashboard = new DDFW_Plugin_Dashboard( $args );
		}

		/**
		 * What the header search matches in the browser: the subscription list by status.
		 *
		 * @return array Items for the framework search.
		 */
		public function ddwcsub_search_index() {
			$list  = admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' );
			$base  = add_query_arg( 'ddwcsub_nonce', wp_create_nonce( 'ddwcsub_nonce_action' ), $list );
			$group = __( 'Subscription statuses', 'devdiggers-subscriptions-for-woocommerce' );
			$words = __( 'subscriptions status filter', 'devdiggers-subscriptions-for-woocommerce' );
			$items = [];

			foreach ( ddwcsub_get_statuses() as $slug => $status ) {
				$items[] = [
					'title'    => $status['label'],
					'url'      => add_query_arg( 'status', $slug, $base ),
					'group'    => $group,
					'meta'     => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					'keywords' => $words,
				];
			}

			$items[] = [
				'title'    => __( 'Payment problems', 'devdiggers-subscriptions-for-woocommerce' ),
				'url'      => add_query_arg( 'status', 'failed', $base ),
				'group'    => $group,
				'meta'     => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
				'keywords' => $words . ' ' . __( 'failed declined renewal payments dunning retry', 'devdiggers-subscriptions-for-woocommerce' ),
			];

			return $items;
		}

		/**
		 * Live header search results: subscriptions by number, first order number, customer email or name, or
		 * product.
		 *
		 * @param string $term What was typed.
		 * @return array Groups for the framework search.
		 */
		public function ddwcsub_search_find( $term ) {
			if ( ! ddwcsub_current_user_can() ) {
				return [];
			}

			$limit = \DevDiggers\Framework\Includes\DDFW_Search::LIMIT;
			$items = [];

			foreach ( $this->ddwcsub_search_subscription_ids( $term, $limit ) as $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription ) {
					continue;
				}

				$items[] = [
					'title' => ddwcsub_number( $id ) . ' ' . $subscription->get_title(),
					'url'   => admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . $id ),
					'meta'  => implode(
						' · ',
						[
							$subscription->get_customer_name(),
							ddwcsub_get_status_label( $subscription->get_status() ),
							wp_strip_all_tags( wc_price( $subscription->get_recurring_total(), [ 'currency' => $subscription->get_currency() ] ) ) . ' ' . ddwcsub_period_label( $subscription->get_period(), $subscription->get_interval() ),
						]
					),
				];
			}

			return [
				[
					'label' => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					'items' => $items,
				],
			];
		}

		/**
		 * Subscription IDs for a term, newest first: the list screen's own search (number, first order number,
		 * email, billing name or address), then subscriptions whose products have that name.
		 *
		 * @param string $term  What was typed.
		 * @param int    $limit Most IDs to return.
		 * @return int[]
		 */
		protected function ddwcsub_search_subscription_ids( $term, $limit ) {
			global $wpdb;

			$ids = ddwcsub_subscriptions()->query(
				[
					'search'   => $term,
					'per_page' => $limit,
					'ids_only' => true,
				]
			);

			if ( count( $ids ) < $limit && ! ctype_digit( ltrim( $term, '#' ) ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table read for a live search.
				$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT subscription_id FROM {$wpdb->prefix}ddwcsub_subscription_items WHERE type = 'line' AND name LIKE %s ORDER BY subscription_id DESC LIMIT %d", '%' . $wpdb->esc_like( $term ) . '%', $limit ) ) );
			}

			$ids = array_unique( array_map( 'absint', $ids ) );
			rsort( $ids );

			return array_slice( $ids, 0, $limit );
		}

		/**
		 * Screen options for list screens.
		 *
		 * @return void
		 */
		public function ddwcsub_add_screen_options() {
			$menu = ! empty( $_GET['menu'] ) ? sanitize_key( wp_unslash( $_GET['menu'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
			$args = [
				'label'    => esc_html__( 'Results per page', 'devdiggers-subscriptions-for-woocommerce' ),
				'default'  => 20,
				'sanitize' => 'intval',
			];

			if ( 'subscriptions' === $menu && empty( $_GET['subscription-id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
				$args['option'] = 'ddwcsub_subscriptions_per_page';
				// Built now so WordPress registers its columns for the Screen Options panel.
				new Admin\Subscription\DDWCSUB_Subscriptions_List_Template();
			}

			if ( ! empty( $args['option'] ) ) {
				add_screen_option( 'per_page', $args );
			}
		}

		/**
		 * Dashboard.
		 *
		 * @return void
		 */
		public function ddwcsub_get_dashboard_template() {
			ddwcsub_print_staging_notice();

			if ( ddwcsub_current_user_can( 'ddwcsub_view_reports' ) ) {
				new Admin\Dashboard\DDWCSUB_Dashboard_Template();
			}
		}

		/**
		 * Subscriptions list or one subscription.
		 *
		 * @return void
		 */
		public function ddwcsub_get_subscriptions_template() {
			// Screen routing on a staff-only page; changes go through nonce-checked admin-post handlers.
			$id = ! empty( $_GET['subscription-id'] ) ? absint( $_GET['subscription-id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.

			ddwcsub_print_admin_notice();

			if ( $id ) {
				new Admin\Subscription\DDWCSUB_Subscription_View_Template( $id );
				return;
			}

			$list = new Admin\Subscription\DDWCSUB_Subscriptions_List_Template();
			?>
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?></h1>
			<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_map( 'rawurlencode', $list->get_export_args() ), admin_url( 'admin-post.php?action=ddwcsub_export_subscriptions' ) ), 'ddwcsub_export_subscriptions', 'ddwcsub_nonce' ) ); ?>" class="page-title-action button"><?php esc_html_e( 'Export CSV', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			<hr class="wp-header-end" />
			<form method="get" class="ddwcsub-list-form">
				<input type="hidden" name="page" value="ddwcsub-dashboard" />
				<input type="hidden" name="menu" value="subscriptions" />
				<?php
				wp_nonce_field( 'ddwcsub_nonce_action', 'ddwcsub_nonce' );
				$list->prepare_items();
				$list->views();
				$list->search_box( esc_html__( 'Search', 'devdiggers-subscriptions-for-woocommerce' ), 'ddwcsub-search' );
				$list->display();
				?>
			</form>
			<?php
		}

		/**
		 * Retention: Pro feature card.
		 *
		 * @return void
		 */
		public function ddwcsub_get_retention_template() {
			$this->upgrade_card(
				'retention.webp',
				esc_html__( 'Save subscribers before they cancel', 'devdiggers-subscriptions-for-woocommerce' ),
				esc_html__( 'Free asks why a customer is leaving. Pro answers with the right offer for that reason and wins lost customers back on its own.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					esc_html__( 'Cancellation offers per reason: discount, pause, skip, swap or a cheaper plan', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Retention rules by product, plan, tenure or order value, with priorities', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'A/B test offers and see which one saves the most revenue', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Win-back emails with a coupon after a customer cancels', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Offer stats: shown, accepted and revenue saved', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
		}

		/**
		 * Reports: Pro feature card.
		 *
		 * @return void
		 */
		public function ddwcsub_get_reports_template() {
			$this->upgrade_card(
				'reports.webp',
				esc_html__( 'Know exactly how your subscription business grows', 'devdiggers-subscriptions-for-woocommerce' ),
				esc_html__( 'The dashboard shows any date range you pick. Reports go deeper, so you can see what drives growth and what drives churn.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					esc_html__( 'Cohort retention and net revenue retention', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Lifetime value, revenue per subscriber and a revenue forecast for the coming months', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Renewal health and cancellations saved by retention offers', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Compare any two periods and export to CSV', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Weekly summary email', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
		}

		/**
		 * Migration tab: Pro feature card.
		 *
		 * @return void
		 */
		public function ddwcsub_get_migration_template() {
			$this->upgrade_card(
				'migration.webp',
				esc_html__( 'Move your subscribers over without asking them to sign up again', 'devdiggers-subscriptions-for-woocommerce' ),
				esc_html__( 'Bring active subscriptions from another plugin, with their saved cards, so renewals keep charging on the same dates.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					esc_html__( 'Import from WooCommerce Subscriptions and other subscription plugins', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Keeps Stripe and PayPal payment tokens, dates and renewal history', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Dry run first, then import in batches', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'CSV import for subscriptions from anywhere else', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
		}

		/**
		 * Print a Pro feature card.
		 *
		 * @param string $image Image file in assets/images/pro.
		 * @param string $heading Heading.
		 * @param string $description Description.
		 * @param array  $features Feature list.
		 * @return void
		 */
		protected function upgrade_card( $image, $heading, $description, $features ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the framework helper.
			echo ddfw_kses_form_html(
				ddwcsub_get_upgrade_card(
					$image,
					[
						'heading'       => $heading,
						'description'   => $description,
						'list_features' => $features,
					]
				)
			);
		}

		/**
		 * Configuration tab.
		 *
		 * @return void
		 */
		public function ddwcsub_configuration_tab() {
			ddwcsub_print_admin_notice();

			if ( ! ddwcsub_current_user_can( 'ddwcsub_manage_settings' ) ) {
				return;
			}

			$tab = ! empty( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.

			new Admin\Configuration\DDWCSUB_Configuration_Template( $tab, $this->ddwcsub_configuration );
		}

		/**
		 * Shortcodes tab.
		 *
		 * @return void
		 */
		public function ddwcsub_shortcodes_tab() {
			if ( ddwcsub_current_user_can( 'ddwcsub_manage_settings' ) ) {
				new Admin\Configuration\DDWCSUB_Shortcodes_Template( $this->ddwcsub_configuration );
			}
		}

		/**
		 * Integrations tab.
		 *
		 * @return void
		 */
		public function ddwcsub_integration_tab() {
			$this->upgrade_card(
				'integrations.webp',
				esc_html__( 'Connect subscriptions to the rest of your store', 'devdiggers-subscriptions-for-woocommerce' ),
				esc_html__( 'Reward loyal subscribers, refund to store credit and connect your own tools.', 'devdiggers-subscriptions-for-woocommerce' ),
				[
					esc_html__( 'Wallet: refund renewals to store credit and let customers pay renewals from their wallet', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'LoyaltyX: points on every renewal and points offers in the cancel flow', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'Returns: send subscription returns and EU withdrawals through one flow', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'REST API, webhooks and AI assistant (MCP) tools for your subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					esc_html__( 'More gateways: Square, Mollie, Razorpay and Wallet', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
		}

		/**
		 * Admin assets.
		 *
		 * @return void
		 */
		public function ddwcsub_enqueue_admin_scripts() {
			$screen  = get_current_screen();
			$version = function ( $file ) {
				return filemtime( DDWCSUB_PLUGIN_FILE . $file );
			};

			// Product, coupon and order screens: the product/coupon fields and the order meta line.
			// WooCommerce > Settings > Emails for one of our emails: the click-to-copy placeholder chips.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
			$our_email = $screen && 'woocommerce_page_wc-settings' === $screen->id && isset( $_GET['section'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['section'] ) ), 'ddwcsub_email_' );

			if ( $our_email || ( $screen && in_array( $screen->id, [ 'product', 'edit-product', 'shop_coupon', 'shop_order', 'woocommerce_page_wc-orders' ], true ) ) ) {
				wp_enqueue_style( 'ddwcsub-admin-style', DDWCSUB_PLUGIN_URL . 'assets/css/admin.css', [], $version( 'assets/css/admin.css' ) );
				wp_enqueue_script( 'ddwcsub-admin-script', DDWCSUB_PLUGIN_URL . 'assets/js/admin.js', [ 'jquery', 'jquery-ui-sortable' ], $version( 'assets/js/admin.js' ), true );
				$this->localize();
			}

			// Users, the WordPress dashboard and WooCommerce > Status show subscription columns, the widget and the status rows.
			if ( $screen && in_array( $screen->id, [ 'users', 'user-edit', 'profile', 'dashboard', 'woocommerce_page_wc-status' ], true ) ) {
				wp_enqueue_style( 'ddwcsub-admin-style', DDWCSUB_PLUGIN_URL . 'assets/css/admin.css', [], $version( 'assets/css/admin.css' ) );
			}

			if ( ! $this->dashboard || ! $this->dashboard->is_a_plugin_page() ) {
				return;
			}

			wp_enqueue_style( 'ddwcsub-admin-style', DDWCSUB_PLUGIN_URL . 'assets/css/admin.css', [ DDFW_Assets::$framework_css_handle ], $version( 'assets/css/admin.css' ) );
			wp_enqueue_script( 'ddwcsub-admin-script', DDWCSUB_PLUGIN_URL . 'assets/js/admin.js', [ DDFW_Assets::$framework_js_handle, 'jquery-ui-sortable' ], $version( 'assets/js/admin.js' ), true );
			$this->localize();
		}

		/**
		 * Admin script data.
		 *
		 * @return void
		 */
		protected function localize() {
			wp_localize_script(
				'ddwcsub-admin-script',
				'ddwcsubAdminObj',
				[
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'emailNonce' => wp_create_nonce( 'ddwcsub_toggle_email' ),
					'i18n'       => [
						'confirmDelete' => esc_html__( 'Delete this permanently? This cannot be undone.', 'devdiggers-subscriptions-for-woocommerce' ),
						'confirmCancel' => esc_html__( 'Cancel this subscription now? The customer is emailed and no more payments are taken.', 'devdiggers-subscriptions-for-woocommerce' ),
						'confirmRefund' => esc_html__( 'Refund the last renewal through the payment gateway? This cannot be undone.', 'devdiggers-subscriptions-for-woocommerce' ),
						'confirmCharge' => esc_html__( 'Charge the customer\'s saved payment method now?', 'devdiggers-subscriptions-for-woocommerce' ),
						'remove'        => esc_html__( 'Remove', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: 1: number, 2: day/week/month/year */
						'planTrial'     => esc_html__( '%1$s-%2$s free trial', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: amount */
						'planFee'       => esc_html__( '%s sign-up fee', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: number of payments */
						'planLength'    => esc_html__( 'ends after %s payments', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: minimum quantity */
						'planMin'       => esc_html__( 'min. %s items', 'devdiggers-subscriptions-for-woocommerce' ),
						'planFreeShip'  => esc_html__( 'free shipping', 'devdiggers-subscriptions-for-woocommerce' ),
						'planNone'      => esc_html__( 'No trial, fee or limits', 'devdiggers-subscriptions-for-woocommerce' ),
					],
				]
			);
		}

		/**
		 * Ask for a review in the admin footer of the plugin pages.
		 *
		 * @param string $footer_text Footer text.
		 * @return string
		 */
		public function ddwcsub_set_admin_footer_text( $footer_text ) {
			if ( ! $this->dashboard || ! $this->dashboard->is_a_plugin_page() ) {
				return $footer_text;
			}

			/* translators: %s: five-star link */
			return wp_kses_post( sprintf( esc_html__( 'If you really like our plugin, please leave us a %s rating, we\'ll really appreciate it.', 'devdiggers-subscriptions-for-woocommerce' ), \DDWCSUB_Free_Init::ddwcsub_get_review_link() ) );
		}
	}
}
