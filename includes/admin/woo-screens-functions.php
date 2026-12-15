<?php
/**
 * Subscription data on WooCommerce and WordPress screens: orders list, edit order, order preview, users, products,
 * the WordPress dashboard and WooCommerce > Status.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_Dashboard_Helper;
use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_Revenue_Helper;
use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Woo_Screens_Functions' ) ) {
	/**
	 * Woo screens functions class
	 */
	class DDWCSUB_Woo_Screens_Functions {
		/**
		 * Statuses that still bill or can bill again.
		 *
		 * @var string[]
		 */
		const LIVE = [ 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ];

		/**
		 * Renewal rows the store can retry from the order.
		 *
		 * @var string[]
		 */
		const RETRYABLE = [ 'failed', 'review', 'requires_action', 'unpaid' ];

		/**
		 * Loaded subscriptions, by ID (one page can show the same one several times).
		 *
		 * @var array
		 */
		protected $subscriptions = [];

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * Shared helpers.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * A subscription, loaded once per request.
		 *
		 * @param int $id Subscription ID.
		 * @return DDWCSUB_Subscription|null
		 */
		protected function subscription( $id ) {
			$id = absint( $id );

			if ( ! array_key_exists( $id, $this->subscriptions ) ) {
				$this->subscriptions[ $id ] = $id ? ddwcsub_get_subscription( $id ) : null;
			}

			return $this->subscriptions[ $id ];
		}

		/**
		 * What an order is to its subscription: signup, renewal, prepaid, switch, or '' (not a subscription order).
		 *
		 * @param \WC_Order $order Order.
		 * @return string
		 */
		protected function order_role( $order ) {
			$type = sanitize_key( (string) $order->get_meta( '_ddwcsub_order_type' ) );

			if ( $type ) {
				return $type;
			}

			return 'yes' === $order->get_meta( '_ddwcsub_has_subscription' ) ? 'signup' : '';
		}

		/**
		 * Order roles for the filter and labels.
		 *
		 * @return array
		 */
		protected function order_roles() {
			return [
				'signup'  => __( 'Sign-up', 'devdiggers-subscriptions-for-woocommerce' ),
				'renewal' => __( 'Renewal', 'devdiggers-subscriptions-for-woocommerce' ),
				'switch'  => __( 'Plan change', 'devdiggers-subscriptions-for-woocommerce' ),
				'prepaid' => __( 'Prepaid delivery', 'devdiggers-subscriptions-for-woocommerce' ),
			];
		}

		/**
		 * Label for an order role.
		 *
		 * @param string $role Role.
		 * @return string
		 */
		protected function role_label( $role ) {
			$roles = $this->order_roles();

			return isset( $roles[ $role ] ) ? $roles[ $role ] : __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' );
		}

		/**
		 * The plugin's subscription screen.
		 *
		 * @param int $id Subscription ID.
		 * @return string
		 */
		protected function subscription_url( $id ) {
			return admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . absint( $id ) );
		}

		/**
		 * The subscriptions list with filters (the list checks this nonce before it applies them).
		 *
		 * @param array $filters customer, product, status.
		 * @return string
		 */
		protected function list_url( $filters ) {
			return add_query_arg( array_merge( [ 'ddwcsub_nonce' => wp_create_nonce( 'ddwcsub_nonce_action' ) ], $filters ), admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ) );
		}

		/**
		 * The WooCommerce orders list, filtered to one subscription's orders.
		 *
		 * @param int $id Subscription ID.
		 * @return string
		 */
		protected function orders_url( $id ) {
			$base = $this->hpos() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );

			return add_query_arg( 'ddwcsub_subscription', absint( $id ), $base );
		}

		/**
		 * Whether orders live in the WooCommerce orders tables.
		 *
		 * @return bool
		 */
		protected function hpos() {
			return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}

		/**
		 * Can the current user open subscriptions?
		 *
		 * @return bool
		 */
		protected function can_manage() {
			return ddwcsub_current_user_can( 'ddwcsub_manage_subscriptions' );
		}

		/**
		 * "#123" linked to its screen when the user may open it.
		 *
		 * @param int $id Subscription ID.
		 * @return string HTML.
		 */
		protected function number_link( $id ) {
			if ( ! $this->can_manage() ) {
				return esc_html( ddwcsub_number( $id ) );
			}

			return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $this->subscription_url( $id ) ), esc_html( ddwcsub_number( $id ) ) );
		}

		/**
		 * Next payment, or why there is none.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @return array [ label, date ].
		 */
		protected function next_line( DDWCSUB_Subscription $subscription ) {
			if ( $subscription->has_status( [ 'cancelled', 'expired' ] ) ) {
				$end = $subscription->get( 'end_gmt' ) ? $subscription->get( 'end_gmt' ) : $subscription->get( 'cancelled_gmt' );

				return [ __( 'Ended', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $end ) ];
			}

			if ( $subscription->has_status( 'pending_cancel' ) ) {
				return [ __( 'Ends', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'end_gmt' ) ) ];
			}

			if ( $subscription->has_status( 'paused' ) && $subscription->get( 'paused_until_gmt' ) ) {
				return [ __( 'Paused until', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'paused_until_gmt' ) ) ];
			}

			return [ __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'next_payment_gmt' ) ) ];
		}

		/**
		 * Live subscription counts for SQL with a status list.
		 *
		 * @return string Placeholders for self::LIVE.
		 */
		protected function live_placeholders() {
			return implode( ',', array_fill( 0, count( self::LIVE ), '%s' ) );
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * Orders list: column, filter, search.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add the Subscription column after Status.
		 *
		 * @param array $columns Columns.
		 * @return array
		 */
		public function ddwcsub_order_columns( $columns ) {
			$new = [];

			foreach ( $columns as $key => $label ) {
				$new[ $key ] = $label;

				if ( 'order_status' === $key ) {
					$new['ddwcsub_subscription'] = __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' );
				}
			}

			if ( ! isset( $new['ddwcsub_subscription'] ) ) {
				$new['ddwcsub_subscription'] = __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' );
			}

			return $new;
		}

		/**
		 * Subscription column (orders tables).
		 *
		 * @param string    $column Column.
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_order_column( $column, $order ) {
			if ( 'ddwcsub_subscription' !== $column || ! $order instanceof \WC_Order ) {
				return;
			}

			$role = $this->order_role( $order );
			$ids  = $role ? ddwcsub_get_order_subscription_ids( $order ) : [];

			if ( ! $ids ) {
				echo '<span class="ddwcsub-muted" aria-hidden="true">&ndash;</span>';
				return;
			}

			$links = array_map( [ $this, 'number_link' ], $ids );
			$tip   = 'signup' === $role
				/* translators: %s: subscription numbers */
				? sprintf( _n( 'This order started subscription %s.', 'This order started subscriptions %s.', count( $ids ), 'devdiggers-subscriptions-for-woocommerce' ), implode( ', ', array_map( 'ddwcsub_number', $ids ) ) )
				/* translators: 1: order type, e.g. Renewal, 2: subscription number */
				: sprintf( __( '%1$s order of subscription %2$s.', 'devdiggers-subscriptions-for-woocommerce' ), $this->role_label( $role ), ddwcsub_number( $ids[0] ) );

			printf(
				'<span class="ddwcsub-order-role ddwcsub-order-role-%1$s tips" data-tip="%2$s">%3$s%4$s</span> <span class="ddwcsub-order-role-links">%5$s</span>',
				esc_attr( $role ),
				esc_attr( $tip ),
				wp_kses( ddwcsub_icon( 'signup' === $role ? 'plus' : ( 'switch' === $role ? 'swap' : ( 'prepaid' === $role ? 'box' : 'repeat' ) ), 14 ), ddwcsub_kses_icon() ),
				esc_html( $this->role_label( $role ) ),
				wp_kses_post( implode( ', ', $links ) )
			);
		}

		/**
		 * Subscription column (orders stored as posts).
		 *
		 * @param string $column Column.
		 * @param int    $post_id Order ID.
		 * @return void
		 */
		public function ddwcsub_order_column_legacy( $column, $post_id ) {
			if ( 'ddwcsub_subscription' === $column ) {
				$this->ddwcsub_order_column( $column, wc_get_order( $post_id ) );
			}
		}

		/**
		 * Read the orders list filters (GET, read-only: WooCommerce's list filters carry no nonce).
		 *
		 * @return array [ role, subscription ID ].
		 */
		protected function order_filters() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filter, like WooCommerce's own.
			$role = isset( $_GET['ddwcsub_order'] ) ? sanitize_key( wp_unslash( $_GET['ddwcsub_order'] ) ) : '';
			$id   = isset( $_GET['ddwcsub_subscription'] ) ? absint( $_GET['ddwcsub_subscription'] ) : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			return [ isset( $this->order_roles()[ $role ] ) || in_array( $role, [ 'any', 'none' ], true ) ? $role : '', $id ];
		}

		/**
		 * "All orders / Subscription orders / ..." dropdown.
		 *
		 * @return void
		 */
		protected function print_order_filter() {
			list( $role, $id ) = $this->order_filters();

			$options = array_merge(
				[
					''     => __( 'All orders', 'devdiggers-subscriptions-for-woocommerce' ),
					'any'  => __( 'Any subscription order', 'devdiggers-subscriptions-for-woocommerce' ),
					'none' => __( 'Not a subscription order', 'devdiggers-subscriptions-for-woocommerce' ),
				],
				// The order types this plugin creates; plan change and prepaid orders keep their labels in the list.
				array_intersect_key( $this->order_roles(), array_flip( [ 'signup', 'renewal' ] ) )
			);
			?>
			<label for="ddwcsub-order-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by subscription order type', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
			<select name="ddwcsub_order" id="ddwcsub-order-filter">
				<?php foreach ( $options as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $role, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( $id ) : ?>
				<input type="hidden" name="ddwcsub_subscription" value="<?php echo esc_attr( $id ); ?>" />
			<?php endif; ?>
			<?php
		}

		/**
		 * Filter dropdown on the orders tables list.
		 *
		 * @param string $order_type Order type.
		 * @param string $which top or bottom.
		 * @return void
		 */
		public function ddwcsub_order_filter( $order_type, $which = 'top' ) {
			if ( 'shop_order' === $order_type && 'top' === $which ) {
				$this->print_order_filter();
			}
		}

		/**
		 * Filter dropdown on the posts list (orders and products).
		 *
		 * @param string $post_type Post type.
		 * @param string $which top or bottom.
		 * @return void
		 */
		public function ddwcsub_posts_filter( $post_type, $which = 'top' ) {
			if ( 'top' !== $which ) {
				return;
			}

			if ( 'shop_order' === $post_type ) {
				$this->print_order_filter();
			} elseif ( 'product' === $post_type ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
				$current = isset( $_GET['ddwcsub_product'] ) ? sanitize_key( wp_unslash( $_GET['ddwcsub_product'] ) ) : '';
				?>
				<label for="ddwcsub-product-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<select name="ddwcsub_product" id="ddwcsub-product-filter">
					<option value=""><?php esc_html_e( 'Subscription or not', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
					<option value="yes" <?php selected( $current, 'yes' ); ?>><?php esc_html_e( 'Subscription products', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
					<option value="no" <?php selected( $current, 'no' ); ?>><?php esc_html_e( 'One-time products', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
				</select>
				<?php
			}
		}

		/**
		 * Meta query for an order role filter.
		 *
		 * @param string $role Role.
		 * @return array
		 */
		protected function role_meta_query( $role ) {
			switch ( $role ) {
				case 'signup':
					return [
						[
							'key'   => '_ddwcsub_has_subscription',
							'value' => 'yes',
						],
					];
				case 'any':
					return [
						[
							'relation' => 'OR',
							[
								'key'   => '_ddwcsub_has_subscription',
								'value' => 'yes',
							],
							[
								'key'     => '_ddwcsub_order_type',
								'compare' => 'EXISTS',
							],
						],
					];
				case 'none':
					return [
						[
							'key'     => '_ddwcsub_has_subscription',
							'compare' => 'NOT EXISTS',
						],
						[
							'key'     => '_ddwcsub_order_type',
							'compare' => 'NOT EXISTS',
						],
					];
				default:
					return [
						[
							'key'   => '_ddwcsub_order_type',
							'value' => $role,
						],
					];
			}
		}

		/**
		 * IDs of one subscription's orders (sign-up and renewals), or [0] when it has none.
		 *
		 * @param int $id Subscription ID.
		 * @return int[]
		 */
		protected function subscription_order_ids( $id ) {
			$ids = array_map(
				function ( $order ) {
					return $order->get_id();
				},
				ddwcsub_subscriptions()->get_related_orders( $id, 500 )
			);

			return $ids ? $ids : [ 0 ];
		}

		/**
		 * Apply the filters to the orders tables query.
		 *
		 * @param array $args Query args.
		 * @return array
		 */
		public function ddwcsub_filter_orders( $args ) {
			list( $role, $id ) = $this->order_filters();

			if ( $role ) {
				$args['meta_query'] = array_merge( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : [], $this->role_meta_query( $role ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Order meta filter chosen by the admin.
			}

			if ( $id ) {
				$args['id'] = $this->subscription_order_ids( $id );
			}

			return $args;
		}

		/**
		 * Apply the filters to the posts list query (orders stored as posts, products).
		 *
		 * @param array $vars Query vars.
		 * @return array
		 */
		public function ddwcsub_filter_posts( $vars ) {
			global $pagenow;

			if ( 'edit.php' !== $pagenow || empty( $vars['post_type'] ) ) {
				return $vars;
			}

			if ( 'shop_order' === $vars['post_type'] ) {
				list( $role, $id ) = $this->order_filters();

				if ( $role ) {
					$vars['meta_query'] = array_merge( isset( $vars['meta_query'] ) ? (array) $vars['meta_query'] : [], $this->role_meta_query( $role ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Order meta filter chosen by the admin.
				}

				if ( $id ) {
					$vars['post__in'] = $this->subscription_order_ids( $id );
				}
			} elseif ( 'product' === $vars['post_type'] ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
				$want = isset( $_GET['ddwcsub_product'] ) ? sanitize_key( wp_unslash( $_GET['ddwcsub_product'] ) ) : '';

				if ( 'yes' === $want ) {
					$query = [
						[
							'key'   => '_ddwcsub_enabled',
							'value' => 'yes',
						],
					];
				} elseif ( 'no' === $want ) {
					$query = [
						[
							'relation' => 'OR',
							[
								'key'     => '_ddwcsub_enabled',
								'compare' => 'NOT EXISTS',
							],
							[
								'key'     => '_ddwcsub_enabled',
								'value'   => 'yes',
								'compare' => '!=',
							],
						],
					];
				}

				if ( ! empty( $query ) ) {
					$vars['meta_query'] = array_merge( isset( $vars['meta_query'] ) ? (array) $vars['meta_query'] : [], $query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Product meta filter chosen by the admin.
				}
			}

			return $vars;
		}

		/**
		 * "Subscription" choice in the orders search dropdown.
		 *
		 * @param array $options Options.
		 * @return array
		 */
		public function ddwcsub_search_filters( $options ) {
			$options['ddwcsub_subscription'] = __( 'Subscription number', 'devdiggers-subscriptions-for-woocommerce' );

			return $options;
		}

		/**
		 * Orders of the searched subscription number: its renewals and its sign-up order.
		 *
		 * @param string $where Where.
		 * @param string $term Search term.
		 * @param string $filter Search filter.
		 * @param object $query Orders table query.
		 * @return string
		 */
		public function ddwcsub_search_where( $where, $term, $filter, $query ) {
			if ( 'ddwcsub_subscription' !== $filter ) {
				return $where;
			}

			global $wpdb;

			$id     = absint( ltrim( trim( (string) $term ), '#' ) );
			$orders = $query->get_table_name( 'orders' );
			$meta   = $query->get_table_name( 'meta' );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from WooCommerce.
			return $wpdb->prepare( "( `{$orders}`.id IN ( SELECT order_id FROM `{$meta}` WHERE meta_key = '_ddwcsub_subscription_id' AND meta_value = %s ) OR `{$orders}`.id IN ( SELECT parent_order_id FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE id = %d ) )", (string) $id, $id );
		}

		/**
		 * The "All" search also matches subscription numbers in order meta.
		 *
		 * @param array $keys Meta keys.
		 * @return array
		 */
		public function ddwcsub_search_meta_keys( $keys ) {
			$keys[] = '_ddwcsub_subscription_id';
			$keys[] = '_ddwcsub_subscription_ids';

			return $keys;
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * Edit order: Subscription box, item schedule, order actions, preview.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add the Subscription box to subscription orders.
		 *
		 * @param string                  $screen_id Screen ID.
		 * @param \WP_Post|\WC_Order|null $post_or_order Post or order.
		 * @return void
		 */
		public function ddwcsub_add_order_box( $screen_id, $post_or_order = null ) {
			$screens = [ 'shop_order' ];

			if ( function_exists( 'wc_get_page_screen_id' ) ) {
				$screens[] = wc_get_page_screen_id( 'shop-order' );
			}

			if ( ! in_array( $screen_id, $screens, true ) ) {
				return;
			}

			$order = $post_or_order instanceof \WC_Order ? $post_or_order : ( $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : null );

			if ( ! $order || ! ddwcsub_get_order_subscription_ids( $order ) ) {
				return;
			}

			add_meta_box( 'ddwcsub-order-subscription', __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ), [ $this, 'ddwcsub_order_box' ], $screen_id, 'side', 'high' );
		}

		/**
		 * Subscription box.
		 *
		 * @param \WP_Post|\WC_Order $post_or_order Post or order.
		 * @return void
		 */
		public function ddwcsub_order_box( $post_or_order ) {
			$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );

			if ( ! $order ) {
				return;
			}

			$role = $this->order_role( $order );

			foreach ( ddwcsub_get_order_subscription_ids( $order ) as $id ) {
				$subscription = $this->subscription( $id );

				if ( ! $subscription ) {
					/* translators: %s: subscription number */
					echo '<p class="ddwcsub-list-meta">' . esc_html( sprintf( __( 'Subscription %s was deleted.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $id ) ) ) . '</p>';
					continue;
				}

				$this->print_order_box( $subscription, $order, $role );
			}
		}

		/**
		 * One subscription in the box.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param \WC_Order            $order Current order.
		 * @param string               $role Current order's role.
		 * @return void
		 */
		protected function print_order_box( DDWCSUB_Subscription $subscription, $order, $role ) {
			$id                  = $subscription->get_id();
			list( $next, $date ) = $this->next_line( $subscription );
			$related             = ddwcsub_subscriptions()->get_related_orders( $id, 6 );
			$max                 = absint( $subscription->get( 'max_renewals' ) );
			$renewals            = absint( $subscription->get( 'renewal_count' ) );
			$method              = $subscription->get( 'payment_method_title' ) ? $subscription->get( 'payment_method_title' ) : $subscription->get_payment_method();
			?>
			<div class="ddwcsub-order-box">
				<div class="ddwcsub-order-box-head">
					<strong><?php echo wp_kses_post( $this->number_link( $id ) ); ?></strong>
					<?php echo wp_kses_post( ddwcsub_get_status_badge( $subscription->get_status() ) ); ?>
				</div>
				<p class="ddwcsub-list-meta">
					<?php
					/* translators: %s: order type, e.g. Renewal */
					echo esc_html( sprintf( __( 'This order: %s', 'devdiggers-subscriptions-for-woocommerce' ), $this->role_label( $role ) ) );
					?>
				</p>
				<dl class="ddwcsub-rows">
					<div><dt><?php esc_html_e( 'Plan', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo wp_kses_post( $subscription->get_price_string() ); ?></dd></div>
					<div><dt><?php echo esc_html( $next ); ?></dt><dd><?php echo esc_html( $date ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Started', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( ddwcsub_format_date( $subscription->get( 'start_gmt' ) ) ); ?></dd></div>
					<div>
						<dt><?php esc_html_e( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
						<dd><?php echo esc_html( $method ? $method : '–' ); ?> <span class="ddwcsub-pill <?php echo $subscription->is_manual() ? 'ddwcsub-pill-muted' : 'ddwcsub-pill-success'; ?>"><?php echo $subscription->is_manual() ? esc_html__( 'Manual', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Automatic', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Renewals', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
						<dd>
							<?php
							/* translators: 1: renewals so far, 2: total renewals */
							echo esc_html( $max ? sprintf( __( '%1$d of %2$d', 'devdiggers-subscriptions-for-woocommerce' ), $renewals, $max ) : number_format_i18n( $renewals ) );
							?>
						</dd>
					</div>
				</dl>

				<?php if ( count( $related ) > 1 ) : ?>
					<p class="ddwcsub-order-box-title"><?php esc_html_e( 'Related orders', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
					<ul class="ddwcsub-related-orders">
						<?php foreach ( array_slice( $related, 0, 5 ) as $other ) : ?>
							<li class="<?php echo $other->get_id() === $order->get_id() ? 'is-current' : ''; ?>">
								<span>
									<?php if ( $other->get_id() === $order->get_id() ) : ?>
										<strong><?php echo esc_html( '#' . $other->get_order_number() ); ?></strong>
									<?php else : ?>
										<a href="<?php echo esc_url( $other->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $other->get_order_number() ); ?></a>
									<?php endif; ?>
									<small><?php echo esc_html( $this->role_label( $this->order_role( $other ) ) . ' · ' . ( $other->get_date_created() ? wc_format_datetime( $other->get_date_created(), _x( 'M j, Y', 'short date format for related orders', 'devdiggers-subscriptions-for-woocommerce' ) ) : '' ) ); ?></small>
								</span>
								<span class="ddwcsub-related-right">
									<mark class="order-status status-<?php echo esc_attr( $other->get_status() ); ?>"><span><?php echo esc_html( wc_get_order_status_name( $other->get_status() ) ); ?></span></mark>
									<small><?php echo wp_kses_post( $other->get_formatted_order_total() ); ?></small>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( count( $related ) > 5 || $renewals > 4 ) : ?>
						<p><a href="<?php echo esc_url( $this->orders_url( $id ) ); ?>"><?php esc_html_e( 'View all orders of this subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a></p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( 'signup' === $role && $subscription->has_status( array_merge( self::LIVE, [ 'pending' ] ) ) ) : ?>
					<p class="ddwcsub-order-box-warning"><?php esc_html_e( 'Canceling or fully refunding this order also cancels the subscription.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
				<?php endif; ?>

				<?php if ( $this->can_manage() ) : ?>
					<p class="ddwcsub-order-box-actions"><a class="button" href="<?php echo esc_url( $this->subscription_url( $id ) ); ?>"><?php esc_html_e( 'Manage subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * The subscription an order item belongs to, or null for a one-time item.
		 *
		 * @param \WC_Order_Item_Product $item Item.
		 * @param \WC_Order              $order Order.
		 * @return DDWCSUB_Subscription|null
		 */
		protected function item_subscription( $item, $order ) {
			$role = $this->order_role( $order );
			$ids  = $role ? ddwcsub_get_order_subscription_ids( $order ) : [];

			if ( ! $ids ) {
				return null;
			}

			// A renewal, prepaid delivery or plan change order bills one subscription.
			if ( 'signup' !== $role ) {
				return $this->subscription( $ids[0] );
			}

			if ( ! $item->get_meta( '_ddwcsub_plan' ) ) {
				return null;
			}

			foreach ( $ids as $id ) {
				$subscription = $this->subscription( $id );

				if ( ! $subscription ) {
					continue;
				}

				foreach ( $subscription->get_items( 'line' ) as $line ) {
					if ( (int) $line['product_id'] === (int) $item->get_product_id() && (int) $line['variation_id'] === (int) $item->get_variation_id() ) {
						return $subscription;
					}
				}
			}

			return 1 === count( $ids ) ? $this->subscription( $ids[0] ) : null;
		}

		/**
		 * Under a subscription line item: its subscription, status and next payment.
		 *
		 * @param int            $item_id Item ID.
		 * @param \WC_Order_Item $item Item.
		 * @param \WC_Product    $product Product.
		 * @return void
		 */
		public function ddwcsub_item_schedule( $item_id, $item, $product ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed, Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				return;
			}

			$order        = $item->get_order();
			$subscription = $order instanceof \WC_Order ? $this->item_subscription( $item, $order ) : null;

			if ( ! $subscription ) {
				return;
			}

			list( $next, $date ) = $this->next_line( $subscription );
			$plan                = $item->get_meta( '_ddwcsub_plan' );
			$parts               = [];

			// The plan text is shown already when checkout saved it as visible item meta.
			if ( ! $item->get_meta( __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ) ) ) {
				$parts[] = esc_html( is_array( $plan ) ? DDWCSUB_Plan_Helper::describe( $plan ) : ucfirst( ddwcsub_period_label( $subscription->get_period(), $subscription->get_interval() ) ) );
			}

			$parts[] = esc_html( $next . ' ' . $date );

			printf(
				'<div class="ddwcsub-item-schedule">%1$s %2$s %3$s <span>%4$s</span></div>',
				wp_kses( ddwcsub_icon( 'repeat', 12 ), ddwcsub_kses_icon() ),
				wp_kses_post( $this->number_link( $subscription->get_id() ) ),
				wp_kses_post( ddwcsub_get_status_badge( $subscription->get_status() ) ),
				wp_kses_post( implode( ' · ', $parts ) )
			);
		}

		/**
		 * The renewal row billed by an order.
		 *
		 * @param \WC_Order $order Order.
		 * @return array|null
		 */
		protected function order_renewal( $order ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state must be fresh.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_renewals WHERE order_id = %d ORDER BY id DESC LIMIT 1", $order->get_id() ), ARRAY_A );

			return $row ? $row : null;
		}

		/**
		 * The one live subscription an order belongs to (actions need exactly one).
		 *
		 * @param \WC_Order $order Order.
		 * @return DDWCSUB_Subscription|null
		 */
		protected function order_live_subscription( $order ) {
			$ids = ddwcsub_get_order_subscription_ids( $order );

			if ( 1 !== count( $ids ) ) {
				return null;
			}

			$subscription = $this->subscription( $ids[0] );

			return $subscription && $subscription->has_status( [ 'active', 'past_due' ] ) ? $subscription : null;
		}

		/**
		 * Subscription choices in the Order actions box.
		 *
		 * @param array          $actions Actions.
		 * @param \WC_Order|null $order Order.
		 * @return array
		 */
		public function ddwcsub_order_actions( $actions, $order = null ) {
			global $theorder;

			$order = $order instanceof \WC_Order ? $order : $theorder;

			if ( ! $order instanceof \WC_Order || ! $this->can_manage() || ! $this->order_role( $order ) ) {
				return $actions;
			}

			$renewal = in_array( $this->order_role( $order ), [ 'renewal', 'prepaid' ], true ) ? $this->order_renewal( $order ) : null;

			if ( $renewal && in_array( $renewal['status'], self::RETRYABLE, true ) && $order->needs_payment() ) {
				$actions['ddwcsub_order_retry'] = __( 'Retry this renewal payment now', 'devdiggers-subscriptions-for-woocommerce' );
			}

			$subscription = $this->order_live_subscription( $order );

			if ( $subscription ) {
				/* translators: %s: subscription number */
				$actions['ddwcsub_order_renew_now'] = sprintf( __( 'Charge the next renewal of %s now', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $subscription->get_id() ) );
			}

			return $actions;
		}

		/**
		 * Order action: one immediate retry of this order's failed renewal.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_action_retry_renewal( $order ) {
			global $wpdb;

			$renewal = $this->can_manage() ? $this->order_renewal( $order ) : null;

			if ( ! $renewal || ! in_array( $renewal['status'], self::RETRYABLE, true ) ) {
				$this->action_error( __( 'This renewal can no longer be retried.', 'devdiggers-subscriptions-for-woocommerce' ) );
				return;
			}

			// Same steps as Retry on the subscription screen: mark it failed, then one attempt now.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap.
			$wpdb->update(
				$wpdb->prefix . 'ddwcsub_renewals',
				[ 'status' => 'failed' ],
				[
					'id'     => $renewal['id'],
					'status' => $renewal['status'],
				]
			);

			$subscription = $this->subscription( $renewal['subscription_id'] );

			if ( $subscription && $subscription->has_status( 'on_hold' ) ) {
				ddwcsub_subscriptions()->transition( $subscription, 'past_due', __( 'Retry started by the store.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			$status = ( new DDWCSUB_Renewal_Helper() )->retry( $renewal['id'] );

			if ( 'succeeded' === $status ) {
				$order->add_order_note( __( 'Renewal payment retried from the order screen: paid.', 'devdiggers-subscriptions-for-woocommerce' ), false, true );
			} else {
				$order->add_order_note( __( 'Renewal payment retried from the order screen: it did not go through.', 'devdiggers-subscriptions-for-woocommerce' ), false, true );
				$this->action_error( __( 'The retry did not go through. See the order notes and the subscription billing log.', 'devdiggers-subscriptions-for-woocommerce' ) );
			}
		}

		/**
		 * Order action: bill the subscription's next renewal now.
		 *
		 * @param \WC_Order $order Order.
		 * @return void
		 */
		public function ddwcsub_action_renew_now( $order ) {
			$subscription = $this->can_manage() ? $this->order_live_subscription( $order ) : null;

			if ( ! $subscription ) {
				$this->action_error( __( 'Only an active subscription can be renewed now.', 'devdiggers-subscriptions-for-woocommerce' ) );
				return;
			}

			$result = ddwcsub_actions()->renew_now(
				$subscription,
				[
					'channel'     => 'admin',
					'as_customer' => false,
				]
			);

			if ( is_wp_error( $result ) ) {
				$this->action_error( $result->get_error_message() );
				return;
			}

			/* translators: %s: subscription number */
			$order->add_order_note( sprintf( __( 'Next renewal of subscription %s charged from the order screen.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $subscription->get_id() ) ), false, true );
		}

		/**
		 * Show an error on the edit order screen after saving.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		protected function action_error( $message ) {
			if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
				\WC_Admin_Meta_Boxes::add_error( $message );
			}
		}

		/**
		 * Subscription details for the orders list preview.
		 *
		 * @param array     $details Details.
		 * @param \WC_Order $order Order.
		 * @return array
		 */
		public function ddwcsub_preview_details( $details, $order ) {
			$role = $order instanceof \WC_Order ? $this->order_role( $order ) : '';

			if ( ! $role ) {
				return $details;
			}

			$rows = '';

			foreach ( ddwcsub_get_order_subscription_ids( $order ) as $id ) {
				$subscription = $this->subscription( $id );

				if ( ! $subscription ) {
					continue;
				}

				list( $next, $date ) = $this->next_line( $subscription );

				$rows .= sprintf(
					'<li>%1$s %2$s <span>%3$s</span></li>',
					$this->number_link( $id ),
					ddwcsub_get_status_badge( $subscription->get_status() ),
					esc_html( wp_strip_all_tags( $subscription->get_price_string() ) . ' · ' . $next . ' ' . $date )
				);
			}

			if ( $rows ) {
				$details['ddwcsub_preview'] = wp_kses_post(
					sprintf(
						'<div class="wc-order-preview-addresses ddwcsub-preview"><div class="wc-order-preview-address"><h2>%1$s</h2><p class="ddwcsub-list-meta">%2$s</p><ul>%3$s</ul></div></div>',
						esc_html__( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: order type, e.g. Renewal */
						esc_html( sprintf( __( 'This order: %s', 'devdiggers-subscriptions-for-woocommerce' ), $this->role_label( $role ) ) ),
						$rows
					)
				);
			}

			return $details;
		}

		/**
		 * Print the subscription part in the preview template (built and escaped in ddwcsub_preview_details()).
		 *
		 * @return void
		 */
		public function ddwcsub_preview_template() {
			echo '<# if ( data.ddwcsub_preview ) { #>{{{ data.ddwcsub_preview }}}<# } #>';
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * Users.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Subscriptions column on Users.
		 *
		 * @param array $columns Columns.
		 * @return array
		 */
		public function ddwcsub_user_columns( $columns ) {
			if ( $this->can_manage() ) {
				$columns['ddwcsub_subscriptions'] = __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' );
			}

			return $columns;
		}

		/**
		 * A customer's subscription counts by status.
		 *
		 * @param int $user_id User ID.
		 * @return array status => count.
		 */
		protected function user_counts( $user_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small indexed aggregate.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE customer_id = %d GROUP BY status", absint( $user_id ) ), ARRAY_A );

			return wp_list_pluck( (array) $rows, 'total', 'status' );
		}

		/**
		 * Subscriptions column value.
		 *
		 * @param string $value Value.
		 * @param string $column Column.
		 * @param int    $user_id User ID.
		 * @return string
		 */
		public function ddwcsub_user_column( $value, $column, $user_id ) {
			if ( 'ddwcsub_subscriptions' !== $column ) {
				return $value;
			}

			$counts = $this->user_counts( $user_id );

			if ( ! $counts ) {
				return '<span class="ddwcsub-muted" aria-hidden="true">&ndash;</span>';
			}

			$live  = array_sum( array_intersect_key( $counts, array_flip( self::LIVE ) ) );
			$total = array_sum( $counts );

			return sprintf(
				'<a href="%1$s">%2$s</a><span class="ddwcsub-list-meta">%3$s</span>',
				esc_url( $this->list_url( [ 'customer' => absint( $user_id ) ] ) ),
				/* translators: %s: number of live subscriptions */
				esc_html( sprintf( _n( '%s active', '%s active', $live, 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $live ) ) ),
				/* translators: %s: number of subscriptions */
				esc_html( sprintf( _n( '%s in total', '%s in total', $total, 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $total ) ) )
			);
		}

		/**
		 * Subscriptions table on the edit user screen.
		 *
		 * @param \WP_User $user User.
		 * @return void
		 */
		public function ddwcsub_user_profile( $user ) {
			if ( ! $this->can_manage() || ! $user instanceof \WP_User ) {
				return;
			}

			$ids = ddwcsub_subscriptions()->query(
				[
					'customer_id' => $user->ID,
					'per_page'    => 10,
					'ids_only'    => true,
				]
			);
			?>
			<h2 id="ddwcsub-subscriptions"><?php esc_html_e( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
			<?php if ( ! $ids ) : ?>
				<p class="description"><?php esc_html_e( 'This customer has no subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
				<?php
				return;
			endif;
			?>
			<table class="widefat striped ddwcsub-user-subscriptions">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Status', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Products', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $ids as $id ) :
						$subscription = $this->subscription( $id );

						if ( ! $subscription ) {
							continue;
						}

						list( $next, $date ) = $this->next_line( $subscription );
						?>
						<tr>
							<td><?php echo wp_kses_post( $this->number_link( $id ) ); ?></td>
							<td><?php echo wp_kses_post( ddwcsub_get_status_badge( $subscription->get_status() ) ); ?></td>
							<td><?php echo esc_html( $subscription->get_title() ); ?></td>
							<td><?php echo wp_kses_post( $subscription->get_price_string() ); ?></td>
							<td>
								<?php echo esc_html( $date ); ?>
								<?php if ( __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) !== $next ) : ?>
									<span class="ddwcsub-list-meta"><?php echo esc_html( $next ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><a href="<?php echo esc_url( $this->list_url( [ 'customer' => $user->ID ] ) ); ?>"><?php esc_html_e( 'View all of this customer\'s subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?></a></p>
			<?php
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * Products.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Live subscriptions that contain a product (or one of its variations).
		 *
		 * @param int $product_id Product ID.
		 * @return int
		 */
		protected function product_subscribers( $product_id ) {
			global $wpdb;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin tables; placeholders built from a fixed list.
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT( DISTINCT s.id ) FROM {$wpdb->prefix}ddwcsub_subscription_items i INNER JOIN {$wpdb->prefix}ddwcsub_subscriptions s ON s.id = i.subscription_id WHERE i.type = 'line' AND i.product_id = %d AND s.status IN ( " . $this->live_placeholders() . ' )',
					array_merge( [ absint( $product_id ) ], self::LIVE )
				)
			);
			// phpcs:enable
		}

		/**
		 * Subscribers column on Products.
		 *
		 * @param array $columns Columns.
		 * @return array
		 */
		public function ddwcsub_product_columns( $columns ) {
			$new = [];

			foreach ( $columns as $key => $label ) {
				$new[ $key ] = $label;

				if ( 'price' === $key ) {
					$new['ddwcsub_subscribers'] = __( 'Subscribers', 'devdiggers-subscriptions-for-woocommerce' );
				}
			}

			if ( ! isset( $new['ddwcsub_subscribers'] ) ) {
				$new['ddwcsub_subscribers'] = __( 'Subscribers', 'devdiggers-subscriptions-for-woocommerce' );
			}

			return $new;
		}

		/**
		 * Subscribers column value.
		 *
		 * @param string $column Column.
		 * @param int    $post_id Product ID.
		 * @return void
		 */
		public function ddwcsub_product_column( $column, $post_id ) {
			if ( 'ddwcsub_subscribers' !== $column ) {
				return;
			}

			$product = wc_get_product( $post_id );
			$count   = $this->product_subscribers( $post_id );

			if ( ! $product || ( ! DDWCSUB_Plan_Helper::is_subscribable( $product ) && ! $count ) ) {
				echo '<span class="ddwcsub-muted" aria-hidden="true">&ndash;</span>';
				return;
			}

			if ( ! $count ) {
				echo '<span class="ddwcsub-muted">' . esc_html__( 'None yet', 'devdiggers-subscriptions-for-woocommerce' ) . '</span>';
				return;
			}

			$label = sprintf(
				/* translators: %s: number of subscribers */
				_n( '%s active', '%s active', $count, 'devdiggers-subscriptions-for-woocommerce' ),
				number_format_i18n( $count )
			);

			printf(
				'<span class="ddwcsub-order-role">%1$s%2$s</span>',
				wp_kses( ddwcsub_icon( 'repeat', 14 ), ddwcsub_kses_icon() ),
				$this->can_manage() ? '<a href="' . esc_url( $this->list_url( [ 'product' => absint( $post_id ) ] ) ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in place.
			);
		}

		/**
		 * Top of the product's Subscription tab: who is subscribed already.
		 *
		 * @param \WC_Product $product Product.
		 * @return void
		 */
		public function ddwcsub_product_panel_subscribers( $product ) {
			if ( ! $product instanceof \WC_Product || ! $product->get_id() ) {
				return;
			}

			$count = $this->product_subscribers( $product->get_id() );

			if ( ! $count ) {
				return;
			}

			echo '<p class="ddwcsub-product-subscribers">';
			echo wp_kses( ddwcsub_icon( 'repeat', 14 ), ddwcsub_kses_icon() );
			echo ' <span>';
			echo esc_html(
				sprintf(
					/* translators: %s: number of subscribers */
					_n( '%s active subscriber. Plan changes here apply to new sign-ups; existing subscriptions keep their price and schedule.', '%s active subscribers. Plan changes here apply to new sign-ups; existing subscriptions keep their price and schedule.', $count, 'devdiggers-subscriptions-for-woocommerce' ),
					number_format_i18n( $count )
				)
			);
			echo '</span>';

			if ( $this->can_manage() ) {
				echo ' <a href="' . esc_url( $this->list_url( [ 'product' => $product->get_id() ] ) ) . '">' . esc_html__( 'View them', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>';
			}

			echo '</p>';
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * WordPress dashboard widget.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Register the widget for subscription managers.
		 *
		 * @return void
		 */
		public function ddwcsub_dashboard_setup() {
			if ( $this->can_manage() ) {
				wp_add_dashboard_widget( 'ddwcsub_dashboard_widget', __( 'Subscriptions at a glance', 'devdiggers-subscriptions-for-woocommerce' ), [ $this, 'ddwcsub_dashboard_widget' ] );
			}
		}

		/**
		 * Widget body.
		 *
		 * @return void
		 */
		public function ddwcsub_dashboard_widget() {
			$helper = new DDWCSUB_Dashboard_Helper();
			$data   = $helper->remember(
				'ddwcsub_wp_dashboard_widget',
				function () use ( $helper ) {
					$upcoming = $helper->get_upcoming( 7 );

					return [
						'mrr'      => $helper->get_mrr(),
						'paying'   => $helper->get_paying_count(),
						'upcoming' => $upcoming,
						'past_due' => ddwcsub_subscriptions()->count( [ 'status' => 'past_due' ] ),
						'on_hold'  => ddwcsub_subscriptions()->count( [ 'status' => 'on_hold' ] ),
					];
				}
			);

			$dashboard = admin_url( 'admin.php?page=ddwcsub-dashboard' );
			$tiles     = [
				[
					'label' => __( 'Monthly recurring revenue', 'devdiggers-subscriptions-for-woocommerce' ),
					'value' => wc_price( $data['mrr'] ),
					'url'   => $dashboard,
				],
				[
					'label' => __( 'Paying subscribers', 'devdiggers-subscriptions-for-woocommerce' ),
					'value' => esc_html( number_format_i18n( $data['paying'] ) ),
					'url'   => $this->list_url( [ 'status' => 'active' ] ),
				],
				[
					'label' => __( 'Renewals in the next 7 days', 'devdiggers-subscriptions-for-woocommerce' ),
					'value' => esc_html( number_format_i18n( $data['upcoming']['count'] ) ) . ' <small>' . wc_price( $data['upcoming']['revenue'] ) . '</small>',
					'url'   => $this->list_url(
						[
							'next_from' => wp_date( 'Y-m-d' ),
							'next_to'   => wp_date( 'Y-m-d', time() + 7 * DAY_IN_SECONDS ),
						]
					),
				],
				[
					'label' => __( 'Payment problems', 'devdiggers-subscriptions-for-woocommerce' ),
					'value' => esc_html( number_format_i18n( $data['past_due'] + $data['on_hold'] ) ) . ' <small>' . sprintf(
						'<a href="%1$s">%2$s</a> · <a href="%3$s">%4$s</a>',
						esc_url( $this->list_url( [ 'status' => 'past_due' ] ) ),
						/* translators: %s: number of subscriptions */
						esc_html( sprintf( __( '%s past due', 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $data['past_due'] ) ) ),
						esc_url( $this->list_url( [ 'status' => 'on_hold' ] ) ),
						/* translators: %s: number of subscriptions */
						esc_html( sprintf( __( '%s on hold', 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $data['on_hold'] ) ) )
					) . '</small>',
					'url'   => '',
					'alert' => $data['past_due'] + $data['on_hold'] > 0,
				],
			];
			?>
			<div class="ddwcsub-wp-widget">
				<div class="ddwcsub-wp-widget-tiles">
					<?php foreach ( $tiles as $tile ) : ?>
						<?php $ddwcsub_tag = $tile['url'] ? 'a' : 'div'; ?>
						<<?php echo esc_attr( $ddwcsub_tag ); ?> class="ddwcsub-wp-widget-tile<?php echo ! empty( $tile['alert'] ) ? ' is-alert' : ''; ?>"<?php echo $tile['url'] ? ' href="' . esc_url( $tile['url'] ) . '"' : ''; ?>>
							<span><?php echo esc_html( $tile['label'] ); ?></span>
							<strong><?php echo wp_kses_post( $tile['value'] ); ?></strong>
						</<?php echo esc_attr( $ddwcsub_tag ); ?>>
					<?php endforeach; ?>
				</div>

				<?php if ( ! empty( $data['upcoming']['rows'] ) ) : ?>
					<p class="ddwcsub-order-box-title"><?php esc_html_e( 'Next renewals', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
					<ul class="ddwcsub-related-orders">
						<?php
						foreach ( array_slice( $data['upcoming']['rows'], 0, 5 ) as $row ) :
							$subscription = $this->subscription( $row['id'] );
							?>
							<li>
								<span><?php echo wp_kses_post( $this->number_link( $row['id'] ) ); ?> <small><?php echo esc_html( $subscription ? $subscription->get_title() : '' ); ?></small></span>
								<span class="ddwcsub-related-right"><small><?php echo esc_html( ddwcsub_format_date( $row['next'] ) ); ?></small> <?php echo wp_kses_post( wc_price( $row['amount'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<p class="ddwcsub-wp-widget-links">
					<a href="<?php echo esc_url( $dashboard ); ?>"><?php esc_html_e( 'Open the subscriptions dashboard', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
		}

		/*
		 * ---------------------------------------------------------------------------------------------------------
		 * WooCommerce > Status: report section and tools.
		 * ---------------------------------------------------------------------------------------------------------
		 */

		/**
		 * One status row.
		 *
		 * @param string $label Label.
		 * @param string $value Value HTML (escaped by the caller).
		 * @param string $help Help tip.
		 * @return void
		 */
		protected function status_row( $label, $value, $help = '' ) {
			?>
			<tr>
				<td data-export-label="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( $label ); ?>:</td>
				<td class="help"><?php echo $help ? wp_kses( wc_help_tip( $help ), ddwcsub_kses_allowed_html() ) : '&nbsp;'; ?></td>
				<td><?php echo wp_kses_post( $value ); ?></td>
			</tr>
			<?php
		}

		/**
		 * Green check or warning mark.
		 *
		 * @param bool   $ok Fine.
		 * @param string $text Text.
		 * @return string
		 */
		protected function mark( $ok, $text ) {
			return $ok
				? '<mark class="yes"><span class="dashicons dashicons-yes"></span> ' . esc_html( $text ) . '</mark>'
				: '<mark class="error"><span class="dashicons dashicons-warning"></span> ' . esc_html( $text ) . '</mark>';
		}

		/**
		 * Subscriptions section of the system status report.
		 *
		 * @return void
		 */
		public function ddwcsub_status_report() {
			global $wpdb;

			$plugin = get_file_data(
				DDWCSUB_PLUGIN_FILE . 'functions.php',
				[
					'name'    => 'Plugin Name',
					'version' => 'Version',
				]
			);
			$tables = [ 'ddwcsub_subscriptions', 'ddwcsub_subscription_items', 'ddwcsub_subscriptionmeta', 'ddwcsub_renewals' ];
			$miss   = [];

			foreach ( $tables as $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $table ) ) ) !== $wpdb->prefix . $table ) {
					$miss[] = $wpdb->prefix . $table;
				}
			}

			$counts = [];

			foreach ( ddwcsub_subscriptions()->count_by_status() as $status => $count ) {
				if ( $count ) {
					$counts[] = number_format_i18n( $count ) . ' ' . ddwcsub_get_status_label( $status );
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live health check.
			$late = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE status = 'active' AND next_payment_gmt IS NOT NULL AND next_payment_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ) ) );

			$next_sweep = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( 'ddwcsub_sweep' ) : false;
			$overdue    = function_exists( 'as_get_scheduled_actions' ) ? count(
				as_get_scheduled_actions(
					[
						'group'        => 'ddwcsub',
						'status'       => 'pending',
						'date'         => gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ),
						'date_compare' => '<=',
						'per_page'     => 100,
					],
					'ids'
				)
			) : 0;

			$gateways = [];

			foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
				if ( 'yes' === $gateway->enabled ) {
					$gateways[] = $gateway->get_title() . ' (' . ( ddwcsub_payments()->get_for_gateway( $gateway->id ) ? __( 'automatic renewals', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'pay link', 'devdiggers-subscriptions-for-woocommerce' ) ) . ')';
				}
			}
			?>
			<table class="wc_status_table widefat" cellspacing="0" id="ddwcsub-status">
				<thead>
					<tr><th colspan="3" data-export-label="Subscriptions"><h2><?php esc_html_e( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2></th></tr>
				</thead>
				<tbody>
					<?php
					$this->status_row( __( 'Plugin', 'devdiggers-subscriptions-for-woocommerce' ), esc_html( $plugin['name'] . ' ' . $plugin['version'] ) );
					$this->status_row( __( 'Database tables', 'devdiggers-subscriptions-for-woocommerce' ), $this->mark( ! $miss, $miss ? implode( ', ', $miss ) : __( 'All present', 'devdiggers-subscriptions-for-woocommerce' ) ) );
					$this->status_row( __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ), esc_html( $counts ? implode( ', ', $counts ) : __( 'None yet', 'devdiggers-subscriptions-for-woocommerce' ) ) );
					$this->status_row(
						__( 'Renewal check', 'devdiggers-subscriptions-for-woocommerce' ),
						/* translators: %s: date and time */
						$this->mark( (bool) $next_sweep, $next_sweep ? sprintf( __( 'Next run %s', 'devdiggers-subscriptions-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sweep ) ) : __( 'Not scheduled', 'devdiggers-subscriptions-for-woocommerce' ) ),
						__( 'The scheduled job that finds due renewals and charges them.', 'devdiggers-subscriptions-for-woocommerce' )
					);
					$this->status_row(
						__( 'Overdue jobs', 'devdiggers-subscriptions-for-woocommerce' ),
						$this->mark( ! $overdue, $overdue ? sprintf( '%s%s', number_format_i18n( $overdue ), 100 === $overdue ? '+' : '' ) : __( 'None', 'devdiggers-subscriptions-for-woocommerce' ) ),
						__( 'Subscription jobs that should have run more than 15 minutes ago. Several usually mean WP-Cron is not running.', 'devdiggers-subscriptions-for-woocommerce' )
					);
					$this->status_row(
						__( 'Late renewals', 'devdiggers-subscriptions-for-woocommerce' ),
						$this->mark( ! $late, $late ? number_format_i18n( $late ) : __( 'None', 'devdiggers-subscriptions-for-woocommerce' ) ),
						__( 'Active subscriptions whose next payment date passed more than two hours ago.', 'devdiggers-subscriptions-for-woocommerce' )
					);
					$this->status_row( __( 'WP-Cron', 'devdiggers-subscriptions-for-woocommerce' ), defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? esc_html__( 'Disabled: a server cron must call wp-cron.php', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Enabled', 'devdiggers-subscriptions-for-woocommerce' ) );
					$this->status_row( __( 'Site mode', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_is_staging() ? $this->mark( false, __( 'Staging copy: renewals are not charged', 'devdiggers-subscriptions-for-woocommerce' ) ) : esc_html__( 'Live', 'devdiggers-subscriptions-for-woocommerce' ) );
					$this->status_row( __( 'Order storage', 'devdiggers-subscriptions-for-woocommerce' ), $this->hpos() ? esc_html__( 'High-performance order storage', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'WordPress posts', 'devdiggers-subscriptions-for-woocommerce' ) );
					$this->status_row( __( 'Enabled gateways', 'devdiggers-subscriptions-for-woocommerce' ), esc_html( $gateways ? implode( ', ', $gateways ) : '–' ) );
					?>
				</tbody>
			</table>
			<?php
		}

		/**
		 * Buttons on WooCommerce > Status > Tools.
		 *
		 * @param array $tools Tools.
		 * @return array
		 */
		public function ddwcsub_debug_tools( $tools ) {
			$tools['ddwcsub_run_renewals'] = [
				'name'     => __( 'Check for due subscription renewals', 'devdiggers-subscriptions-for-woocommerce' ),
				'button'   => __( 'Run now', 'devdiggers-subscriptions-for-woocommerce' ),
				'desc'     => __( 'Queues the renewal check right away instead of waiting for its next scheduled run. Subscriptions that are due are charged in the background.', 'devdiggers-subscriptions-for-woocommerce' ),
				'callback' => [ $this, 'ddwcsub_tool_run_renewals' ],
			];

			$tools['ddwcsub_rebuild_revenue'] = [
				'name'     => __( 'Rebuild subscription revenue data', 'devdiggers-subscriptions-for-woocommerce' ),
				'button'   => __( 'Rebuild', 'devdiggers-subscriptions-for-woocommerce' ),
				'desc'     => __( 'Reads every subscription order again and refills the revenue figures on the subscriptions dashboard. Runs in the background; orders and subscriptions are not changed.', 'devdiggers-subscriptions-for-woocommerce' ),
				'callback' => [ $this, 'ddwcsub_tool_rebuild_revenue' ],
			];

			return $tools;
		}

		/**
		 * Tool: queue the renewal check now.
		 *
		 * @return string
		 */
		public function ddwcsub_tool_run_renewals() {
			if ( ! function_exists( 'as_enqueue_async_action' ) ) {
				return __( 'Action Scheduler is not available.', 'devdiggers-subscriptions-for-woocommerce' );
			}

			as_enqueue_async_action( 'ddwcsub_sweep', [], 'ddwcsub' );

			return __( 'The renewal check was queued and runs within a minute.', 'devdiggers-subscriptions-for-woocommerce' );
		}

		/**
		 * Tool: refill the revenue ledger from the orders.
		 *
		 * @return string
		 */
		public function ddwcsub_tool_rebuild_revenue() {
			if ( ! function_exists( 'as_enqueue_async_action' ) ) {
				return __( 'Action Scheduler is not available.', 'devdiggers-subscriptions-for-woocommerce' );
			}

			update_option( DDWCSUB_Revenue_Helper::BACKFILL_OPTION, 0, false );
			as_enqueue_async_action( 'ddwcsub_revenue_backfill', [], 'ddwcsub' );

			return __( 'The revenue rebuild started. It runs in batches in the background.', 'devdiggers-subscriptions-for-woocommerce' );
		}
	}
}
