<?php
/**
 * Revenue ledger: one row per paid subscription order and product, kept in step with the order on every save, so
 * reports sum revenue with indexed SQL instead of loading WooCommerce orders. Works the same with HPOS on or off.
 *
 * Net = order total minus tax, minus what was refunded of it (without tax); refunded orders stay in (they add 0).
 * An order's revenue is split over its products by line total (fees and shipping spread with it), so the dashboard's
 * product filter counts each product's share; an order without product lines is split like its subscription.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.2
 */

namespace DDWCSubscriptions\Helper\Dashboard;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Revenue_Helper' ) ) {
	/**
	 * Revenue helper class
	 */
	class DDWCSUB_Revenue_Helper {
		/**
		 * Option holding the last order ID the backfill synced (-1 when finished).
		 *
		 * @var string
		 */
		const BACKFILL_OPTION = 'ddwcsub_revenue_backfill';

		/**
		 * Ledger table.
		 *
		 * @return string
		 */
		public static function table() {
			global $wpdb;

			return $wpdb->prefix . 'ddwcsub_revenue';
		}

		/**
		 * Whether an order is a subscription order (parent, renewal, switch, prepaid …).
		 *
		 * @param \WC_Abstract_Order $order Order.
		 * @return bool
		 */
		public static function is_subscription_order( $order ) {
			return $order instanceof \WC_Order && ( $order->get_meta( '_ddwcsub_order_type' ) || 'yes' === $order->get_meta( '_ddwcsub_has_subscription' ) );
		}

		/**
		 * Whether every order that existed before the ledger has been synced.
		 *
		 * @return bool
		 */
		public static function is_ready() {
			return (int) get_option( self::BACKFILL_OPTION, 0 ) < 0;
		}

		/**
		 * Rewrite one order's ledger rows from the order as it is now (no rows when it is not paid).
		 *
		 * @param \WC_Order|int $order Order or ID.
		 * @return void
		 */
		public function sync( $order ) {
			global $wpdb;

			$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );

			if ( ! self::is_subscription_order( $order ) ) {
				return;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
			$wpdb->delete( self::table(), [ 'order_id' => $order->get_id() ], [ '%d' ] );

			if ( 'shop_order' !== $order->get_type() || ! $order->get_date_paid() || ! $order->has_status( array_merge( wc_get_is_paid_statuses(), [ 'refunded' ] ) ) ) {
				return;
			}

			$ids      = ddwcsub_get_order_subscription_ids( $order );
			$owners   = $this->product_owners( $ids );
			$net      = DDWCSUB_Dashboard_Helper::order_net( $order );
			$refunded = (float) $order->get_total_refunded() - (float) $order->get_total_tax_refunded();
			$type     = (string) $order->get_meta( '_ddwcsub_order_type' );
			$shares   = $this->order_shares( $order, $ids );
			$split    = 1;

			if ( ! $shares ) {
				$shares = [ 0 => 1.0 ];
				$split  = 0;
			}

			$rows   = [];
			$values = [];

			foreach ( $shares as $product_id => $share ) {
				$rows[] = '(%d,%d,%d,%d,%s,%s,%d,%s,%s,%f,%f,%s)';
				array_push(
					$values,
					$order->get_id(),
					isset( $owners[ $product_id ] ) ? $owners[ $product_id ] : ( $ids ? $ids[0] : 0 ),
					$product_id,
					$split,
					$type ? $type : 'parent',
					$order->get_currency(),
					$order->get_customer_id(),
					$order->get_billing_email(),
					substr( (string) $order->get_payment_method_title(), 0, 200 ),
					$net * $share,
					$refunded * $share,
					gmdate( 'Y-m-d H:i:s', $order->get_date_paid()->getTimestamp() )
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table, placeholders built above.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table() . ' (order_id, subscription_id, product_id, split, type, currency, customer_id, billing_email, method, net, refunded, paid_gmt) VALUES ' . implode( ',', $rows ), $values ) );
		}

		/**
		 * Which of the order's subscriptions holds each product (an order can start several subscriptions).
		 *
		 * @param int[] $ids Subscription IDs.
		 * @return array Product ID => subscription ID.
		 */
		protected function product_owners( $ids ) {
			global $wpdb;

			if ( count( $ids ) < 2 ) {
				return [];
			}

			$owners = [];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table, placeholders built here.
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT subscription_id, product_id FROM {$wpdb->prefix}ddwcsub_subscription_items WHERE type = 'line' AND subscription_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC', $ids ), ARRAY_A ) as $row ) {
				if ( ! isset( $owners[ (int) $row['product_id'] ] ) ) {
					$owners[ (int) $row['product_id'] ] = (int) $row['subscription_id'];
				}
			}

			return $owners;
		}

		/**
		 * How an order's revenue splits across products: its line items by line total, or its subscription's products
		 * by price when it has no product lines (a plan change fee).
		 *
		 * @param \WC_Order $order Order.
		 * @param int[]     $ids Its subscription IDs.
		 * @return array Product ID => share (sums to 1), empty when nothing to split by.
		 */
		protected function order_shares( $order, $ids ) {
			global $wpdb;

			$weight = [];

			foreach ( $order->get_items() as $item ) {
				$id            = (int) $item->get_product_id();
				$weight[ $id ] = ( isset( $weight[ $id ] ) ? $weight[ $id ] : 0 ) + max( 0, (float) $item->get_total() );
			}

			if ( ! $weight && $ids ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table read.
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT product_id, quantity, price FROM {$wpdb->prefix}ddwcsub_subscription_items WHERE type = 'line' AND subscription_id = %d ORDER BY id ASC", $ids[0] ), ARRAY_A ) as $item ) {
					$id            = (int) $item['product_id'];
					$weight[ $id ] = ( isset( $weight[ $id ] ) ? $weight[ $id ] : 0 ) + max( 0, (float) $item['price'] * (float) $item['quantity'] );
				}
			}

			$total = array_sum( $weight );

			return array_map(
				function ( $value ) use ( $total, $weight ) {
					return $total > 0 ? $value / $total : 1 / count( $weight );
				},
				$weight
			);
		}

		/**
		 * Remove an order's rows (order deleted or trashed).
		 *
		 * @param int $order_id Order ID.
		 * @return void
		 */
		public function forget( $order_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
			$wpdb->delete( self::table(), [ 'order_id' => absint( $order_id ) ], [ '%d' ] );
		}

		/**
		 * Sync the next batch of existing subscription orders (oldest ID first). Returns true once every order is done.
		 *
		 * @param int $limit Orders per batch.
		 * @return bool
		 */
		public function backfill( $limit = 200 ) {
			global $wpdb;

			$last = (int) get_option( self::BACKFILL_OPTION, 0 );

			if ( $last < 0 ) {
				return true;
			}

			$hpos = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
			$meta = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
			$id   = $hpos ? 'order_id' : 'post_id';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core order meta table, fixed names.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$id} FROM {$meta} WHERE meta_key IN ('_ddwcsub_order_type','_ddwcsub_has_subscription') AND {$id} > %d ORDER BY {$id} ASC LIMIT %d", $last, absint( $limit ) ) );

			foreach ( $ids as $order_id ) {
				$this->sync( (int) $order_id );
			}

			$done = count( $ids ) < $limit;

			update_option( self::BACKFILL_OPTION, $done ? -1 : (int) end( $ids ), false );

			return $done;
		}
	}
}
