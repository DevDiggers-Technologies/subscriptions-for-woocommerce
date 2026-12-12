<?php
/**
 * Privacy: personal data exporter and eraser, privacy policy text. Logs never hold card data; payment references
 * are gateway IDs only.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Integrations;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Privacy' ) ) {
	/**
	 * Privacy class
	 */
	class DDWCSUB_Privacy {
		/**
		 * Hooks.
		 *
		 * @return void
		 */
		public static function init() {
			add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporter' ] );
			add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'register_eraser' ] );
			add_action( 'admin_init', [ __CLASS__, 'policy_text' ] );
		}

		/**
		 * Register the exporter.
		 *
		 * @param array $exporters Exporters.
		 * @return array
		 */
		public static function register_exporter( $exporters ) {
			$exporters['ddwcsub-subscriptions'] = [
				'exporter_friendly_name' => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
				'callback'               => [ __CLASS__, 'export' ],
			];

			return $exporters;
		}

		/**
		 * Register the eraser.
		 *
		 * @param array $erasers Erasers.
		 * @return array
		 */
		public static function register_eraser( $erasers ) {
			$erasers['ddwcsub-subscriptions'] = [
				'eraser_friendly_name' => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
				'callback'             => [ __CLASS__, 'erase' ],
			];

			return $erasers;
		}

		/**
		 * Subscriptions of an email address (as billing email or account email).
		 *
		 * @param string $email Email.
		 * @return int[]
		 */
		protected static function find( $email ) {
			$user = get_user_by( 'email', $email );

			return ddwcsub_subscriptions()->query(
				[
					'owner'    => [
						'user_id' => $user ? $user->ID : 0,
						'email'   => $email,
					],
					'per_page' => 0,
					'ids_only' => true,
				]
			);
		}

		/**
		 * Export.
		 *
		 * @param string $email Email.
		 * @param int    $page Page.
		 * @return array
		 */
		public static function export( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress exporter signature; all rows fit in one page.
			$items = [];

			foreach ( self::find( $email ) as $id ) {
				$subscription = ddwcsub_get_subscription( $id );
				$data         = [
					[
						'name'  => __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => ddwcsub_number( $id ),
					],
					[
						'name'  => __( 'Status', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => ddwcsub_get_status_label( $subscription->get_status() ),
					],
					[
						'name'  => __( 'Products', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => $subscription->get_title(),
					],
					[
						'name'  => __( 'Price', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => wp_strip_all_tags( $subscription->get_price_string() ),
					],
					[
						'name'  => __( 'Started', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => ddwcsub_format_date( $subscription->get( 'start_gmt' ) ),
					],
					[
						'name'  => __( 'Billing address', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => implode( ', ', array_filter( $subscription->get_address( 'billing' ) ) ),
					],
					[
						'name'  => __( 'Shipping address', 'devdiggers-subscriptions-for-woocommerce' ),
						'value' => implode( ', ', array_filter( $subscription->get_address( 'shipping' ) ) ),
					],
				];

				foreach ( ddwcsub_subscriptions()->get_log( $id, [ 'consent', 'cancel_flow', 'withdrawal' ] ) as $row ) {
					$data[] = [
						'name'  => ddwcsub_format_date( $row['created_gmt'], true ),
						'value' => $row['message'] . ( $row['data'] ? ' ' . $row['data'] : '' ),
					];
				}

				$items[] = [
					'group_id'    => 'ddwcsub-subscriptions',
					'group_label' => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					'item_id'     => 'ddwcsub-subscription-' . $id,
					'data'        => $data,
				];
			}

			return [
				'data' => $items,
				'done' => true,
			];
		}

		/**
		 * Erase: anonymize ended subscriptions; keep active ones (the store still bills them) and say so.
		 *
		 * @param string $email Email.
		 * @param int    $page Page.
		 * @return array
		 */
		public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress eraser signature; all rows fit in one page.
			global $wpdb;

			$removed  = false;
			$retained = false;
			$messages = [];

			foreach ( self::find( $email ) as $id ) {
				$subscription = ddwcsub_get_subscription( $id );

				if ( ! $subscription->has_status( [ 'cancelled', 'expired' ] ) ) {
					$retained = true;
					/* translators: %s: subscription number */
					$messages[] = sprintf( __( 'Subscription %s is still running and was kept. Cancel it first to erase it.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $id ) );
					continue;
				}

				ddwcsub_subscriptions()->update(
					$id,
					[
						'billing_email'    => wp_privacy_anonymize_data( 'email', $email ),
						'billing_address'  => [],
						'shipping_address' => [],
					]
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our log table.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}ddwcsub_log SET data = NULL WHERE subscription_id = %d AND type IN ('consent','cancel_flow','withdrawal','email')", $id ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our revenue ledger: its amounts stay for the reports, the email goes.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}ddwcsub_revenue SET billing_email = %s WHERE subscription_id = %d", wp_privacy_anonymize_data( 'email', $email ), $id ) );

				$removed = true;
			}

			return [
				'items_removed'  => $removed,
				'items_retained' => $retained,
				'messages'       => $messages,
				'done'           => true,
			];
		}

		/**
		 * Suggested privacy policy text.
		 *
		 * @return void
		 */
		public static function policy_text() {
			if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
				return;
			}

			wp_add_privacy_policy_content(
				__( 'DevDiggers Subscriptions for WooCommerce', 'devdiggers-subscriptions-for-woocommerce' ),
				wp_kses_post( wpautop( __( 'When you subscribe we keep your subscription details (products, schedule, price, billing and shipping address) to deliver and bill it. We record your agreement to the automatic renewal terms (date, time, the text you agreed to and your IP address) for as long as the law requires, at least three years or one year after the subscription ends. Your card is saved by our payment provider, not on this site; we only keep the provider\'s reference to it. If you cancel, we keep the reason you chose to improve our service.', 'devdiggers-subscriptions-for-woocommerce' ) ) )
			);
		}
	}
}
