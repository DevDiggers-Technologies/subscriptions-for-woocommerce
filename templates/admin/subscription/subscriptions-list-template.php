<?php
/**
 * Subscriptions list.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Templates\Admin\Subscription;

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_Dashboard_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

if ( ! class_exists( 'DDWCSUB_Subscriptions_List_Template' ) ) {
	/**
	 * Subscriptions list class
	 */
	class DDWCSUB_Subscriptions_List_Template extends \WP_List_Table {
		/**
		 * Construct
		 */
		public function __construct() {
			parent::__construct(
				[
					'singular' => 'ddwcsub-subscription',
					'plural'   => 'ddwcsub-subscriptions',
					'ajax'     => false,
				]
			);
		}


		/**
		 * Filters from the URL.
		 *
		 * @return array
		 */
		public function get_filters() {
			$ok = isset( $_GET['ddwcsub_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_nonce'] ) ), 'ddwcsub_nonce_action' );

			$filters = [];

			if ( ! $ok ) {
				return $filters;
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified above ($ok).
			$status = ! empty( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

			if ( 'failed' === $status ) {
				$filters['failed'] = true;
			} elseif ( $status && isset( ddwcsub_get_statuses()[ $status ] ) ) {
				$filters['status'] = $status;
			}

			if ( ! empty( $_GET['s'] ) ) {
				$filters['search'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}

			if ( ! empty( $_GET['product'] ) ) {
				$filters['product_id'] = absint( $_GET['product'] );
			}

			if ( ! empty( $_GET['gateway'] ) ) {
				$filters['payment_method'] = sanitize_text_field( wp_unslash( $_GET['gateway'] ) );
			}

			if ( ! empty( $_GET['customer'] ) ) {
				$filters['customer_id'] = absint( $_GET['customer'] );
			}

			foreach ( [
				'next_from' => '00:00:00',
				'next_to'   => '23:59:59',
			] as $key => $time ) {
				$value = ! empty( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';

				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
					$filters[ $key ] = get_gmt_from_date( $value . ' ' . $time );
				}
			}
			// phpcs:enable

			return $filters;
		}

		/**
		 * Filter values for the CSV export link.
		 *
		 * @return array
		 */
		public function get_export_args() {
			$ok = isset( $_GET['ddwcsub_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_nonce'] ) ), 'ddwcsub_nonce_action' );

			if ( ! $ok ) {
				return [];
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above; sanitized below.
			return array_map( 'sanitize_text_field', wp_unslash( array_intersect_key( $_GET, array_flip( [ 'status', 's', 'product', 'gateway', 'customer', 'next_from', 'next_to' ] ) ) ) );
		}

		/**
		 * Prepare items.
		 *
		 * @return void
		 */
		public function prepare_items() {
			$this->_column_headers = $this->get_column_info();

			$filters  = $this->get_filters();
			$per_page = $this->get_items_per_page( 'ddwcsub_subscriptions_per_page', 20 );
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Sort order only; whitelisted in the query.
			$orderby = ! empty( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id';
			$order   = ! empty( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
			// phpcs:enable

			$this->set_pagination_args(
				[
					'total_items' => ddwcsub_subscriptions()->count( $filters ),
					'per_page'    => $per_page,
				]
			);

			$this->items = ddwcsub_subscriptions()->query(
				$filters + [
					'orderby'  => $orderby,
					'order'    => $order,
					'per_page' => $per_page,
					'page'     => $this->get_pagenum(),
				]
			);
		}

		/**
		 * Status views.
		 *
		 * @return array
		 */
		protected function get_views() {
			$ok = isset( $_GET['ddwcsub_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_nonce'] ) ), 'ddwcsub_nonce_action' );

			$counts  = ddwcsub_subscriptions()->count_by_status();
			$base    = add_query_arg( 'ddwcsub_nonce', wp_create_nonce( 'ddwcsub_nonce_action' ), admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ) );
			$current = $ok && ! empty( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above ($ok).
			$link    = function ( $slug, $label, $count ) use ( $base, $current ) {
				return sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>', esc_url( $slug ? add_query_arg( 'status', $slug, $base ) : $base ), $current === $slug ? ' class="current" aria-current="page"' : '', esc_html( $label ), (int) $count );
			};

			$views = [ 'all' => $link( '', __( 'All', 'devdiggers-subscriptions-for-woocommerce' ), array_sum( $counts ) ) ];

			foreach ( ddwcsub_get_statuses() as $slug => $status ) {
				if ( ! empty( $counts[ $slug ] ) ) {
					$views[ $slug ] = $link( $slug, $status['label'], $counts[ $slug ] );
				}
			}

			$failed = ddwcsub_subscriptions()->count( [ 'failed' => true ] );

			if ( $failed ) {
				$views['failed'] = $link( 'failed', __( 'Payment problems', 'devdiggers-subscriptions-for-woocommerce' ), $failed );
			}

			return $views;
		}

		/**
		 * Columns.
		 *
		 * @return array
		 */
		public function get_columns() {
			return [
				'subscription' => __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ),
				'status'       => __( 'Status', 'devdiggers-subscriptions-for-woocommerce' ),
				'price'        => __( 'Price', 'devdiggers-subscriptions-for-woocommerce' ),
				'next'         => __( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ),
				'payment'      => __( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ),
				'start'        => __( 'Started', 'devdiggers-subscriptions-for-woocommerce' ),
			];
		}

		/**
		 * Sortable columns.
		 *
		 * @return array
		 */
		protected function get_sortable_columns() {
			return [
				'subscription' => [ 'id', true ],
				'status'       => [ 'status', false ],
				'price'        => [ 'recurring_total', false ],
				'next'         => [ 'next_payment_gmt', false ],
				'start'        => [ 'start_gmt', false ],
			];
		}

		/**
		 * Title column with row actions.
		 *
		 * @param array $item Row.
		 * @return string
		 */
		public function column_subscription( $item ) {
			$subscription = new DDWCSUB_Subscription( $item );
			$url          = admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . absint( $item['id'] ) );
			$actions      = [
				'view' => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Manage', 'devdiggers-subscriptions-for-woocommerce' ) ),
			];

			if ( $item['parent_order_id'] && wc_get_order( $item['parent_order_id'] ) ) {
				$actions['order'] = sprintf( '<a href="%s">%s</a>', esc_url( wc_get_order( $item['parent_order_id'] )->get_edit_order_url() ), esc_html__( 'First order', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			if ( $item['customer_id'] ) {
				$actions['customer'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url(
						add_query_arg(
							[
								'ddwcsub_nonce' => wp_create_nonce( 'ddwcsub_nonce_action' ),
								'customer'      => absint( $item['customer_id'] ),
							],
							admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' )
						)
					),
					esc_html__( 'All of this customer', 'devdiggers-subscriptions-for-woocommerce' )
				);
			}

			return sprintf(
				'<a class="row-title" href="%1$s">%2$s %3$s</a><span class="ddwcsub-list-meta">%4$s</span>%5$s',
				esc_url( $url ),
				esc_html( ddwcsub_number( $item['id'] ) ),
				esc_html( $subscription->get_title() ),
				esc_html( $subscription->get_customer_name() . ( $subscription->get_customer_name() !== $subscription->get_email() ? ' · ' . $subscription->get_email() : '' ) ),
				$this->row_actions( apply_filters( 'ddwcsub_subscriptions_list_row_actions', $actions, $item ) )
			);
		}

		/**
		 * Other columns.
		 *
		 * @param array  $item Row.
		 * @param string $column Column.
		 * @return string
		 */
		public function column_default( $item, $column ) {
			$subscription = new DDWCSUB_Subscription( $item );

			switch ( $column ) {
				case 'status':
					return wp_kses_post( ddwcsub_get_status_badge( $item['status'] ) );
				case 'price':
					// Amount on top, "every month" under it, so the column never wraps mid-phrase.
					return wp_kses_post( wc_price( $subscription->get_recurring_total(), [ 'currency' => $subscription->get_currency() ] ) ) . '<span class="ddwcsub-list-meta">' . esc_html( ddwcsub_period_label( $subscription->get_period(), $subscription->get_interval() ) ) . '</span>';
				case 'next':
					if ( $item['next_payment_gmt'] ) {
						return esc_html( ddwcsub_format_date( $item['next_payment_gmt'] ) );
					}

					/* translators: %s: date */
					return $item['end_gmt'] ? esc_html( sprintf( __( 'Ends %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $item['end_gmt'] ) ) ) : '–';
				case 'payment':
					$adapter = ddwcsub_payments()->get_for_subscription( $subscription );
					$label   = $adapter->get_method_label( $subscription );

					if ( 'manual' === $adapter->get_id() ) {
						return '<span class="ddwcsub-pay">' . esc_html( $label ? $label : __( 'Manual', 'devdiggers-subscriptions-for-woocommerce' ) ) . '</span> <span class="ddwcsub-pill ddwcsub-pill-muted">' . esc_html__( 'Pay link', 'devdiggers-subscriptions-for-woocommerce' ) . '</span>';
					}

					list( $main, $detail ) = ddwcsub_split_method_label( $label );

					return '<span class="ddwcsub-pay">' . esc_html( $main ) . '</span>' . ( $detail ? '<span class="ddwcsub-list-meta">' . esc_html( $detail ) . '</span>' : '' );
				case 'start':
					return esc_html( ddwcsub_format_date( $item['start_gmt'] ? $item['start_gmt'] : $item['created_gmt'] ) );
			}

			return '';
		}

		/**
		 * Filters above the table.
		 *
		 * @param string $which top|bottom.
		 * @return void
		 */
		protected function extra_tablenav( $which ) {
			$ok = isset( $_GET['ddwcsub_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_nonce'] ) ), 'ddwcsub_nonce_action' );

			global $wpdb;

			if ( 'top' !== $which ) {
				return;
			}

			$filters = $this->get_filters();
			// The 200 products with the most subscriptions (cached on big stores), and the gateways in use (one index
			// entry per gateway).
			$products = ( new DDWCSUB_Dashboard_Helper() )->get_product_options();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Distinct values of an indexed column.
			$gateways     = $wpdb->get_col( "SELECT DISTINCT payment_method FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE payment_method <> '' LIMIT 50" );
			$all_gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
			?>
			<div class="alignleft actions ddwcsub-filters">
				<label class="screen-reader-text" for="ddwcsub-filter-product"><?php esc_html_e( 'Product', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<select name="product" id="ddwcsub-filter-product" data-placeholder="<?php esc_attr_e( 'All products', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
					<option value=""><?php esc_html_e( 'All products', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
					<?php foreach ( $products as $product ) : ?>
						<option value="<?php echo esc_attr( $product['id'] ); ?>" <?php selected( isset( $filters['product_id'] ) ? $filters['product_id'] : 0, $product['id'] ); ?>><?php echo esc_html( $product['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="ddwcsub-filter-gateway"><?php esc_html_e( 'Payment method', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<select name="gateway" id="ddwcsub-filter-gateway" data-placeholder="<?php esc_attr_e( 'All payment methods', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
					<option value=""><?php esc_html_e( 'All payment methods', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
					<?php foreach ( $gateways as $gateway ) : ?>
						<option value="<?php echo esc_attr( $gateway ); ?>" <?php selected( isset( $filters['payment_method'] ) ? $filters['payment_method'] : '', $gateway ); ?>><?php echo esc_html( isset( $all_gateways[ $gateway ] ) ? $all_gateways[ $gateway ]->get_method_title() : $gateway ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="ddwcsub-date-range"><span class="ddwcsub-date-range-label" aria-hidden="true"><?php esc_html_e( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
				<label class="screen-reader-text" for="ddwcsub-filter-from"><?php esc_html_e( 'Next payment from', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<input type="date" id="ddwcsub-filter-from" name="next_from" placeholder="<?php esc_attr_e( 'Next payment from', 'devdiggers-subscriptions-for-woocommerce' ); ?>" value="<?php echo esc_attr( $ok && ! empty( $_GET['next_from'] ) ? sanitize_text_field( wp_unslash( $_GET['next_from'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above ($ok). ?>" />
				<label class="screen-reader-text" for="ddwcsub-filter-to"><?php esc_html_e( 'Next payment to', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-date-range-sep" aria-hidden="true">–</span>
				<input type="date" id="ddwcsub-filter-to" name="next_to" placeholder="<?php esc_attr_e( 'Next payment to', 'devdiggers-subscriptions-for-woocommerce' ); ?>" value="<?php echo esc_attr( $ok && ! empty( $_GET['next_to'] ) ? sanitize_text_field( wp_unslash( $_GET['next_to'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above ($ok). ?>" />
				</span>
				<?php if ( ! empty( $filters['customer_id'] ) ) : ?>
					<input type="hidden" name="customer" value="<?php echo esc_attr( $filters['customer_id'] ); ?>" />
				<?php endif; ?>
				<?php if ( $ok && ! empty( $_GET['status'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above ($ok). ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above ($ok). ?>" />
				<?php endif; ?>
				<?php submit_button( __( 'Filter', 'devdiggers-subscriptions-for-woocommerce' ), '', 'ddwcsub-filter', false ); ?>
				<?php
				if ( array_diff_key(
					$filters,
					[
						'status' => 1,
						'failed' => 1,
					]
				) ) :
					?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ) ); ?>"><?php esc_html_e( 'Reset filters', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="alignleft actions ddfw-upgrade-to-pro-tag-wrapper ddwcsub-locked-action">
				<select disabled="disabled" aria-label="<?php esc_attr_e( 'Bulk actions', 'devdiggers-subscriptions-for-woocommerce' ); ?>"><option><?php esc_html_e( 'Bulk actions', 'devdiggers-subscriptions-for-woocommerce' ); ?></option></select>
				<?php echo wp_kses_post( ddfw_get_pro_tag() ); ?>
			</div>
			<?php
		}

		/**
		 * Empty state.
		 *
		 * @return void
		 */
		public function no_items() {
			ddfw_print_empty_state(
				[
					'title'       => __( 'No subscriptions yet', 'devdiggers-subscriptions-for-woocommerce' ),
					'description' => __( 'Turn on subscriptions on a product in its Subscription tab. New subscriptions show here as soon as customers check out.', 'devdiggers-subscriptions-for-woocommerce' ),
					'button_url'  => admin_url( 'edit.php?post_type=product' ),
					'button_text' => __( 'Go to products', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
		}
	}
}
