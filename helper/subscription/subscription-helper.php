<?php
/**
 * Subscription data: create, read, update, query, items and the state machine.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Helper\Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Subscription_Helper' ) ) {
	/**
	 * Subscription helper class
	 */
	class DDWCSUB_Subscription_Helper {
		/**
		 * Columns that can be written.
		 *
		 * @var array
		 */
		protected $columns = [
			'status'               => '%s',
			'customer_id'          => '%d',
			'billing_email'        => '%s',
			'parent_order_id'      => '%d',
			'currency'             => '%s',
			'billing_period'       => '%s',
			'billing_interval'     => '%d',
			'start_gmt'            => '%s',
			'trial_end_gmt'        => '%s',
			'next_payment_gmt'     => '%s',
			'end_gmt'              => '%s',
			'last_payment_gmt'     => '%s',
			'paused_until_gmt'     => '%s',
			'cancelled_gmt'        => '%s',
			'payment_method'       => '%s',
			'payment_method_title' => '%s',
			'requires_manual'      => '%d',
			'recurring_total'      => '%f',
			'renewal_count'        => '%d',
			'max_renewals'         => '%d',
			'billing_address'      => '%s',
			'shipping_address'     => '%s',
			'source'               => '%s',
			'source_id'            => '%d',
		];

		/**
		 * Allowed transitions: from => [ to, ... ].
		 *
		 * @return array
		 */
		public static function get_transitions() {
			return apply_filters(
				'ddwcsub_status_transitions',
				[
					'pending'        => [ 'active', 'cancelled', 'on_hold' ],
					'active'         => [ 'paused', 'past_due', 'on_hold', 'pending_cancel', 'cancelled', 'expired' ],
					'past_due'       => [ 'active', 'on_hold', 'cancelled', 'pending_cancel', 'expired' ],
					'on_hold'        => [ 'active', 'cancelled', 'past_due' ],
					'paused'         => [ 'active', 'cancelled', 'pending_cancel' ],
					'pending_cancel' => [ 'active', 'cancelled' ],
					'cancelled'      => [],
					'expired'        => [],
				]
			);
		}

		/**
		 * Table name.
		 *
		 * @param string $name Short name.
		 * @return string
		 */
		protected function table( $name = 'subscriptions' ) {
			global $wpdb;

			return $wpdb->prefix . 'ddwcsub_' . $name;
		}

		/**
		 * Load one subscription.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return DDWCSUB_Subscription|null
		 */
		public function get( $subscription_id ) {
			global $wpdb;

			$subscription_id = absint( $subscription_id );

			if ( ! $subscription_id ) {
				return null;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Billing state must never come from a stale cache.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_subscriptions WHERE id = %d", $subscription_id ), ARRAY_A );

			return $row ? new DDWCSUB_Subscription( $row ) : null;
		}

		/**
		 * Create a subscription with its items.
		 *
		 * @param array $data Columns.
		 * @param array $items Items (type, product_id, variation_id, name, quantity, price, tax_class, meta).
		 * @return int Subscription ID (0 on failure).
		 */
		public function create( $data, $items = [] ) {
			global $wpdb;

			$data = wp_parse_args(
				$data,
				[
					'status'           => 'pending',
					'billing_period'   => 'month',
					'billing_interval' => 1,
					'currency'         => get_woocommerce_currency(),
				]
			);

			list( $row, $formats ) = $this->prepare_row( $data );

			$row['created_gmt'] = ddwcsub_gmt();
			$row['updated_gmt'] = $row['created_gmt'];
			$formats[]          = '%s';
			$formats[]          = '%s';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin table write.
			if ( ! $wpdb->insert( $this->table(), $row, $formats ) ) {
				return 0;
			}

			$subscription_id = (int) $wpdb->insert_id;

			foreach ( $items as $item ) {
				$this->add_item( $subscription_id, $item );
			}

			if ( $items ) {
				$this->recalculate_total( $subscription_id );
			}

			ddwcsub_log( $subscription_id, 'status', __( 'Subscription created.', 'devdiggers-subscriptions-for-woocommerce' ), [ 'data' => [ 'to' => $row['status'] ] ] );

			/**
			 * Fires after a subscription is created.
			 *
			 * @param int $subscription_id Subscription ID.
			 */
			do_action( 'ddwcsub_subscription_created', $subscription_id );

			return $subscription_id;
		}

		/**
		 * Update columns (not the status: use transition()).
		 *
		 * @param int   $subscription_id Subscription ID.
		 * @param array $data Columns.
		 * @return bool
		 */
		public function update( $subscription_id, $data ) {
			global $wpdb;

			unset( $data['status'] );

			list( $row, $formats ) = $this->prepare_row( $data );

			if ( ! $row ) {
				return false;
			}

			$row['updated_gmt'] = ddwcsub_gmt();
			$formats[]          = '%s';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
			$updated = false !== $wpdb->update( $this->table(), $row, [ 'id' => absint( $subscription_id ) ], $formats, [ '%d' ] );

			if ( $updated ) {
				/**
				 * Fires after subscription columns change.
				 *
				 * @param int   $subscription_id Subscription ID.
				 * @param array $data Changed columns.
				 */
				do_action( 'ddwcsub_subscription_updated', absint( $subscription_id ), $data );
			}

			return $updated;
		}

		/**
		 * Update columns only while other columns still hold the values the caller read (compare-and-swap).
		 *
		 * @param int   $subscription_id Subscription ID.
		 * @param array $data Columns to write.
		 * @param array $expected Column => value that must still match.
		 * @return bool True when the row was changed.
		 */
		public function update_if( $subscription_id, $data, $expected ) {
			global $wpdb;

			list( $row, $formats )        = $this->prepare_row( $data );
			list( $where, $where_format ) = $this->prepare_row( $expected );

			if ( ! $row || ! $where ) {
				return false;
			}

			$row['updated_gmt'] = ddwcsub_gmt();
			$formats[]          = '%s';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table compare-and-swap.
			$changed = 1 === (int) $wpdb->update( $this->table(), $row, array_merge( [ 'id' => absint( $subscription_id ) ], $where ), $formats, array_merge( [ '%d' ], $where_format ) );

			if ( $changed ) {
				do_action( 'ddwcsub_subscription_updated', absint( $subscription_id ), $data );
			}

			return $changed;
		}

		/**
		 * Keep only known columns, encode JSON, NULL empty dates.
		 *
		 * @param array $data Data.
		 * @return array [ row, formats ]
		 */
		protected function prepare_row( $data ) {
			$row     = [];
			$formats = [];

			foreach ( $data as $key => $value ) {
				if ( ! isset( $this->columns[ $key ] ) ) {
					continue;
				}

				if ( in_array( $key, [ 'billing_address', 'shipping_address' ], true ) && is_array( $value ) ) {
					$value = wp_json_encode( $value );
				}

				if ( '_gmt' === substr( $key, -4 ) && empty( $value ) ) {
					$value = null;
				}

				if ( 'recurring_total' === $key ) {
					$value = wc_format_decimal( $value );
				}

				$row[ $key ] = $value;
				$formats[]   = $this->columns[ $key ];
			}

			return [ $row, $formats ];
		}

		/**
		 * Move a subscription to another status through the state machine.
		 *
		 * @param DDWCSUB_Subscription|int $subscription Subscription.
		 * @param string                   $to New status.
		 * @param string                   $note Why (shown in the history).
		 * @param array                    $context Extra data for hooks/logs (reason, actor).
		 * @return bool True when the status changed.
		 */
		public function transition( $subscription, $to, $note = '', $context = [] ) {
			global $wpdb;

			$subscription = $subscription instanceof DDWCSUB_Subscription ? $this->get( $subscription->get_id() ) : $this->get( $subscription );

			if ( ! $subscription ) {
				return false;
			}

			$from        = $subscription->get_status();
			$transitions = self::get_transitions();

			if ( $from === $to || ! isset( $transitions[ $from ] ) || ! in_array( $to, $transitions[ $from ], true ) ) {
				return false;
			}

			/**
			 * Veto a status change by returning false.
			 *
			 * @param bool                 $allowed Allowed.
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param string               $to New status.
			 * @param array                $context Context.
			 */
			if ( ! apply_filters( 'ddwcsub_before_status_change', true, $subscription, $to, $context ) ) {
				return false;
			}

			$set = [
				'status'      => $to,
				'updated_gmt' => ddwcsub_gmt(),
			];

			if ( 'cancelled' === $to ) {
				$set['cancelled_gmt']    = ddwcsub_gmt();
				$set['next_payment_gmt'] = null;
			} elseif ( 'expired' === $to ) {
				$set['next_payment_gmt'] = null;
			}

			if ( 'active' === $to && $subscription->has_status( 'paused' ) ) {
				$set['paused_until_gmt'] = null;
			}

			// Compare-and-swap on the old status: two requests cannot both move the same subscription.
			$where = [
				'id'     => $subscription->get_id(),
				'status' => $from,
			];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic status change.
			$changed = $wpdb->update( $this->table(), $set, $where );

			if ( 1 !== $changed ) {
				return false;
			}

			ddwcsub_log(
				$subscription->get_id(),
				'status',
				$note ? $note : sprintf(
					/* translators: 1: old status, 2: new status */
					__( 'Status changed from %1$s to %2$s.', 'devdiggers-subscriptions-for-woocommerce' ),
					ddwcsub_get_status_label( $from ),
					ddwcsub_get_status_label( $to )
				),
				[
					'data' => array_merge(
						[
							'from' => $from,
							'to'   => $to,
						],
						array_intersect_key( $context, array_flip( [ 'reason', 'offer', 'channel' ] ) )
					),
				]
			);

			$subscription = $this->get( $subscription->get_id() );

			/**
			 * Fires after any status change.
			 *
			 * @param DDWCSUB_Subscription $subscription Subscription (new state).
			 * @param string               $from Old status.
			 * @param string               $to New status.
			 * @param array                $context Context.
			 */
			do_action( 'ddwcsub_status_changed', $subscription, $from, $to, $context );

			/**
			 * Fires after a subscription reaches a status, e.g. ddwcsub_status_cancelled.
			 *
			 * @param DDWCSUB_Subscription $subscription Subscription.
			 * @param string               $from Old status.
			 * @param array                $context Context.
			 */
			do_action( 'ddwcsub_status_' . $to, $subscription, $from, $context );

			return true;
		}

		/**
		 * Query subscriptions.
		 *
		 * @param array $args status, customer_id, email, product_id, payment_method, next_from, next_to, search, source, failed, orderby, order, per_page, page, ids_only; after_id (IDs above it, for paging through every row without OFFSET).
		 * @return array Rows (arrays) or IDs.
		 */
		public function query( $args = [] ) {
			global $wpdb;

			$args = wp_parse_args(
				$args,
				[
					'orderby'  => 'id',
					'order'    => 'DESC',
					'per_page' => 20,
					'page'     => 1,
					'ids_only' => false,
				]
			);

			list( $where, $values ) = $this->build_where( $args );

			if ( ! empty( $args['after_id'] ) ) {
				$where   .= ' AND s.id > %d';
				$values[] = absint( $args['after_id'] );
			}

			$orderby = in_array( $args['orderby'], [ 'id', 'status', 'next_payment_gmt', 'start_gmt', 'recurring_total', 'billing_email', 'updated_gmt' ], true ) ? $args['orderby'] : 'id';
			$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
			$limit   = '';

			if ( $args['per_page'] > 0 ) {
				$limit    = 'LIMIT %d OFFSET %d';
				$values[] = absint( $args['per_page'] );
				$values[] = absint( $args['per_page'] ) * ( max( 1, absint( $args['page'] ) ) - 1 );
			}

			$select = $args['ids_only'] ? 's.id' : 's.*';
			$sql    = "SELECT DISTINCT {$select} FROM {$wpdb->prefix}ddwcsub_subscriptions s {$where} ORDER BY s.{$orderby} {$order} {$limit}";

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers whitelisted above; values prepared.
			if ( $args['ids_only'] ) {
				return array_map( 'absint', $values ? $wpdb->get_col( $wpdb->prepare( $sql, $values ) ) : $wpdb->get_col( $sql ) );
			}

			return $values ? $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
			// phpcs:enable
		}

		/**
		 * Count subscriptions.
		 *
		 * @param array $args Query args.
		 * @return int
		 */
		public function count( $args = [] ) {
			global $wpdb;

			list( $where, $values ) = $this->build_where( $args );

			$sql = "SELECT COUNT(DISTINCT s.id) FROM {$wpdb->prefix}ddwcsub_subscriptions s {$where}";

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Values prepared.
			return (int) ( $values ? $wpdb->get_var( $wpdb->prepare( $sql, $values ) ) : $wpdb->get_var( $sql ) );
		}

		/**
		 * Counts per status.
		 *
		 * @return array
		 */
		public function count_by_status() {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small aggregate.
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$wpdb->prefix}ddwcsub_subscriptions GROUP BY status", ARRAY_A );

			return wp_list_pluck( $rows, 'total', 'status' );
		}

		/**
		 * WHERE clause for query()/count().
		 *
		 * @param array $args Args.
		 * @return array [ sql, values ]
		 */
		protected function build_where( $args ) {
			global $wpdb;

			$joins  = '';
			$where  = [ '1=1' ];
			$values = [];

			if ( ! empty( $args['status'] ) ) {
				$statuses = array_map( 'sanitize_key', (array) $args['status'] );
				$where[]  = 's.status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
				$values   = array_merge( $values, $statuses );
			}

			if ( ! empty( $args['customer_id'] ) ) {
				$where[]  = 's.customer_id = %d';
				$values[] = absint( $args['customer_id'] );
			}

			if ( ! empty( $args['email'] ) ) {
				$where[]  = 's.billing_email = %s';
				$values[] = sanitize_email( $args['email'] );
			}

			if ( ! empty( $args['owner'] ) && is_array( $args['owner'] ) ) {
				// Logged-in user or magic-link email.
				$email = sanitize_email( $args['owner']['email'] );

				// No email: match the account only (migrated rows can have an empty billing email).
				if ( '' === $email ) {
					$where[]  = '( s.customer_id > 0 AND s.customer_id = %d )';
					$values[] = absint( $args['owner']['user_id'] );
				} else {
					$where[]  = '( ( s.customer_id > 0 AND s.customer_id = %d ) OR s.billing_email = %s )';
					$values[] = absint( $args['owner']['user_id'] );
					$values[] = $email;
				}
			}

			if ( ! empty( $args['payment_method'] ) ) {
				$where[]  = 's.payment_method = %s';
				$values[] = sanitize_text_field( $args['payment_method'] );
			}

			if ( ! empty( $args['source'] ) ) {
				$where[]  = 's.source = %s';
				$values[] = sanitize_key( $args['source'] );
			}

			if ( ! empty( $args['next_from'] ) ) {
				$where[]  = 's.next_payment_gmt >= %s';
				$values[] = $args['next_from'];
			}

			if ( ! empty( $args['next_to'] ) ) {
				$where[]  = 's.next_payment_gmt <= %s';
				$values[] = $args['next_to'];
			}

			if ( ! empty( $args['product_id'] ) ) {
				$joins   .= " INNER JOIN {$wpdb->prefix}ddwcsub_subscription_items i ON i.subscription_id = s.id";
				$where[]  = '( i.product_id = %d OR i.variation_id = %d )';
				$values[] = absint( $args['product_id'] );
				$values[] = absint( $args['product_id'] );
			}

			if ( ! empty( $args['failed'] ) ) {
				$where[] = "EXISTS ( SELECT 1 FROM {$wpdb->prefix}ddwcsub_renewals r WHERE r.subscription_id = s.id AND r.status IN ('failed','requires_action','review') )";
			}

			if ( isset( $args['search'] ) && '' !== $args['search'] ) {
				$search = trim( $args['search'] );

				if ( ctype_digit( ltrim( $search, '#' ) ) ) {
					$where[]  = '( s.id = %d OR s.parent_order_id = %d )';
					$values[] = absint( ltrim( $search, '#' ) );
					$values[] = absint( ltrim( $search, '#' ) );
				} elseif ( is_email( $search ) ) {
					// A whole email address: an indexed lookup instead of scanning every row.
					$where[]  = 's.billing_email = %s';
					$values[] = $search;
				} else {
					// ponytail: a name or part of an email scans the table (about a second per million rows); add a
					// search index table if stores search by name all day.
					$like     = '%' . $wpdb->esc_like( $search ) . '%';
					$where[]  = '( s.billing_email LIKE %s OR s.billing_address LIKE %s )';
					$values[] = $like;
					$values[] = $like;
				}
			}

			return [ $joins . ' WHERE ' . implode( ' AND ', $where ), $values ];
		}

		/**
		 * Items of a subscription.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return array
		 */
		public function get_items( $subscription_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table read.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_subscription_items WHERE subscription_id = %d ORDER BY id ASC", absint( $subscription_id ) ), ARRAY_A );

			foreach ( $rows as &$row ) {
				$row['meta']     = ddwcsub_decode( $row['meta'] );
				$row['quantity'] = (float) $row['quantity'];
				$row['price']    = (float) $row['price'];
			}

			return $rows;
		}

		/**
		 * Add an item.
		 *
		 * @param int   $subscription_id Subscription ID.
		 * @param array $item Item.
		 * @return int Item ID.
		 */
		public function add_item( $subscription_id, $item ) {
			global $wpdb;

			$item = wp_parse_args(
				$item,
				[
					'type'         => 'line',
					'product_id'   => 0,
					'variation_id' => 0,
					'name'         => '',
					'quantity'     => 1,
					'price'        => 0,
					'tax_class'    => '',
					'meta'         => [],
				]
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin table write.
			$wpdb->insert(
				$this->table( 'subscription_items' ),
				[
					'subscription_id' => absint( $subscription_id ),
					'type'            => sanitize_key( $item['type'] ),
					'product_id'      => absint( $item['product_id'] ),
					'variation_id'    => absint( $item['variation_id'] ),
					'name'            => wp_strip_all_tags( (string) $item['name'] ),
					'quantity'        => wc_format_decimal( $item['quantity'] ),
					'price'           => wc_format_decimal( $item['price'] ),
					'tax_class'       => sanitize_title( $item['tax_class'] ),
					'meta'            => wp_json_encode( (array) $item['meta'] ),
				],
				[ '%d', '%s', '%d', '%d', '%s', '%f', '%f', '%s', '%s' ]
			);

			return (int) $wpdb->insert_id;
		}

		/**
		 * Update an item.
		 *
		 * @param int   $item_id Item ID.
		 * @param array $data quantity, price, product_id, variation_id, name, meta.
		 * @return void
		 */
		public function update_item( $item_id, $data ) {
			global $wpdb;

			$row     = [];
			$formats = [];
			$map     = [
				'quantity'     => '%f',
				'price'        => '%f',
				'product_id'   => '%d',
				'variation_id' => '%d',
				'name'         => '%s',
				'meta'         => '%s',
				'tax_class'    => '%s',
			];

			foreach ( $map as $key => $format ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $key ] = 'meta' === $key ? wp_json_encode( (array) $data[ $key ] ) : $data[ $key ];
					$formats[]   = $format;
				}
			}

			if ( $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table write.
				$wpdb->update( $this->table( 'subscription_items' ), $row, [ 'id' => absint( $item_id ) ], $formats, [ '%d' ] );
			}
		}

		/**
		 * Recalculate the recurring total from recurring items (one-time extras excluded).
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return float
		 */
		public function recalculate_total( $subscription_id ) {
			$total = 0.0;

			foreach ( $this->get_items( $subscription_id ) as $item ) {
				// Extras added with Pro for one order never count toward the recurring total.
				if ( 'one_time' === $item['type'] ) {
					continue;
				}

				$total += 'line' === $item['type'] ? $item['price'] * $item['quantity'] : $item['price'];
			}

			$total = (float) wc_format_decimal( $total, wc_get_price_decimals() );

			$this->update( $subscription_id, [ 'recurring_total' => $total ] );

			return $total;
		}

		/**
		 * Delete a subscription and everything attached (admin delete, uninstall, privacy erase).
		 *
		 * @param int $subscription_id Subscription ID.
		 * @return void
		 */
		public function delete( $subscription_id ) {
			global $wpdb;

			$subscription_id = absint( $subscription_id );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table writes.
			$wpdb->delete( $this->table( 'subscription_items' ), [ 'subscription_id' => $subscription_id ], [ '%d' ] );
			$wpdb->delete( $this->table( 'subscriptionmeta' ), [ 'ddwcsub_subscription_id' => $subscription_id ], [ '%d' ] );
			$wpdb->delete( $this->table( 'renewals' ), [ 'subscription_id' => $subscription_id ], [ '%d' ] );
			$wpdb->delete( $this->table( 'log' ), [ 'subscription_id' => $subscription_id ], [ '%d' ] );
			$wpdb->delete( $this->table(), [ 'id' => $subscription_id ], [ '%d' ] );
			// phpcs:enable

			wp_cache_delete( $subscription_id, 'ddwcsub_subscription_meta' );

			do_action( 'ddwcsub_subscription_deleted', $subscription_id );
		}

		/**
		 * Log rows of a subscription, newest first.
		 *
		 * @param int          $subscription_id Subscription ID.
		 * @param string|array $types Types to include.
		 * @param int          $limit Max rows.
		 * @return array
		 */
		public function get_log( $subscription_id, $types = [], $limit = 200 ) {
			global $wpdb;

			$values = [ absint( $subscription_id ) ];
			$where  = 'subscription_id = %d';

			if ( $types ) {
				$types  = array_map( 'sanitize_key', (array) $types );
				$where .= ' AND type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
				$values = array_merge( $values, $types );
			}

			$values[] = absint( $limit );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built above.
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ddwcsub_log WHERE {$where} ORDER BY id DESC LIMIT %d", $values ), ARRAY_A );
		}

		/**
		 * Orders linked to a subscription (parent, renewals, switches), newest first, plus the parent order.
		 *
		 * @param int $subscription_id Subscription ID.
		 * @param int $limit Newest orders loaded (a daily plan makes hundreds over the years).
		 * @return \WC_Order[]
		 */
		public function get_related_orders( $subscription_id, $limit = 50 ) {
			$orders = wc_get_orders(
				[
					'limit'      => max( 1, absint( $limit ) ),
					'meta_key'   => '_ddwcsub_subscription_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed order meta lookup.
					'meta_value' => absint( $subscription_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Indexed order meta lookup.
					'orderby'    => 'date',
					'order'      => 'DESC',
				]
			);

			$subscription = $this->get( $subscription_id );

			if ( $subscription && $subscription->get( 'parent_order_id' ) ) {
				$parent = wc_get_order( $subscription->get( 'parent_order_id' ) );

				$ids = array_map(
					function ( $order ) {
						return $order->get_id();
					},
					$orders
				);

				if ( $parent && ! in_array( $parent->get_id(), $ids, true ) ) {
					$orders[] = $parent;
				}
			}

			return $orders;
		}
	}
}
