<?php
/**
 * Admin callbacks: subscription actions, CSV export, settings registration, email switches and
 * the WooCommerce 11.1 order-withdrawal overlap notice.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Templates\Admin\Configuration\DDWCSUB_Configuration_Template;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Admin_Functions' ) ) {
	/**
	 * Admin functions class
	 */
	class DDWCSUB_Admin_Functions {
		/**
		 * Configuration.
		 *
		 * @var array
		 */
		protected $ddwcsub_configuration;

		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			$this->ddwcsub_configuration = $ddwcsub_configuration;
		}

		/**
		 * Keep our internal line item fields out of the order screen's item list.
		 *
		 * @param array $keys Hidden meta keys.
		 * @return array
		 */
		public function ddwcsub_hide_order_item_meta( $keys ) {
			$keys[] = '_ddwcsub_plan';
			$keys[] = '_ddwcsub_recurring_price';
			return $keys;
		}

		/**
		 * Subscription screen actions.
		 *
		 * @return void
		 */
		public function ddwcsub_subscription_action() {
			$id = isset( $_POST['subscription_id'] ) ? absint( $_POST['subscription_id'] ) : 0;

			if ( ! isset( $_POST['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ddwcsub_nonce'] ) ), 'ddwcsub_admin_' . $id ) ) {
				wp_die( esc_html__( 'The link expired. Go back and try again.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			if ( ! ddwcsub_current_user_can( 'ddwcsub_manage_subscriptions' ) ) {
				wp_die( esc_html__( 'You are not allowed to manage subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			$subscription = ddwcsub_get_subscription( $id );
			$back         = admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . $id );

			if ( ! $subscription ) {
				ddwcsub_admin_redirect( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ), __( 'Subscription not found.', 'devdiggers-subscriptions-for-woocommerce' ), true );
			}

			$do = isset( $_POST['ddwcsub_do'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_do'] ) ) : '';

			// Actions that move money or change what is billed need a store manager, not only subscription support.
			if ( in_array( $do, [ 'mark_paid', 'change_price', 'refund_last', 'delete' ], true ) && ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'Only store managers can change prices, payments or items.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			$actions = ddwcsub_actions();
			$engine  = new DDWCSUB_Renewal_Helper();
			$context = [
				'channel'     => 'admin',
				'as_customer' => false,
			];
			$result  = new \WP_Error( 'ddwcsub_unknown', __( 'Unknown action.', 'devdiggers-subscriptions-for-woocommerce' ) );
			$message = __( 'Saved.', 'devdiggers-subscriptions-for-woocommerce' );

			switch ( $do ) {
				case 'charge_now':
					$result  = $actions->renew_now( $subscription, $context );
					$message = __( 'Renewed and charged.', 'devdiggers-subscriptions-for-woocommerce' );
					break;

				case 'retry':
					$renewal = $engine->get( isset( $_POST['renewal_id'] ) ? absint( $_POST['renewal_id'] ) : 0 );

					if ( $renewal && (int) $renewal['subscription_id'] === $id && in_array( $renewal['status'], [ 'failed', 'review', 'requires_action', 'unpaid' ], true ) ) {
						global $wpdb;

						// The admin checked the gateway and asked for one charge now.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap.
						$wpdb->update(
							$wpdb->prefix . 'ddwcsub_renewals',
							[ 'status' => 'failed' ],
							[
								'id'     => $renewal['id'],
								'status' => $renewal['status'],
							]
						);

						if ( $subscription->has_status( 'on_hold' ) ) {
							ddwcsub_subscriptions()->transition( $subscription, 'past_due', __( 'Retry started by the store.', 'devdiggers-subscriptions-for-woocommerce' ) );
						}

						$status  = $engine->retry( $renewal['id'] );
						$result  = 'succeeded' === $status ? true : new \WP_Error( 'ddwcsub_retry', __( 'The retry did not go through. See the billing log.', 'devdiggers-subscriptions-for-woocommerce' ) );
						$message = __( 'Payment collected.', 'devdiggers-subscriptions-for-woocommerce' );
					}
					break;

				case 'mark_paid':
					$renewal = $engine->get( isset( $_POST['renewal_id'] ) ? absint( $_POST['renewal_id'] ) : 0 );
					$order   = $renewal && (int) $renewal['subscription_id'] === $id && $renewal['order_id'] ? wc_get_order( $renewal['order_id'] ) : false;

					if ( $order ) {
						if ( ! $order->is_paid() ) {
							$order->add_order_note( __( 'Marked paid by the store from the subscription screen.', 'devdiggers-subscriptions-for-woocommerce' ) );
							$order->payment_complete();
						}

						$result  = $engine->complete( $renewal['id'], wc_get_order( $order->get_id() ) ) || 'succeeded' === $engine->get( $renewal['id'] )['status'];
						$message = __( 'Renewal marked paid.', 'devdiggers-subscriptions-for-woocommerce' );
					}
					break;

				case 'next_date':
					$result  = $actions->reschedule( $subscription, isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '', $context );
					$message = __( 'Next payment date changed.', 'devdiggers-subscriptions-for-woocommerce' );
					break;

				case 'change_price':
					$prices    = isset( $_POST['prices'] ) && is_array( $_POST['prices'] ) ? array_map( 'wc_format_decimal', array_map( 'sanitize_text_field', wp_unslash( $_POST['prices'] ) ) ) : [];
					$effective = isset( $_POST['effective'] ) ? sanitize_text_field( wp_unslash( $_POST['effective'] ) ) : '';
					$result    = $actions->schedule_price_change( $subscription, $prices, ddwcsub_is_date( $effective ) ? get_gmt_from_date( $effective . ' 00:00:00' ) : '' );
					$message   = __( 'Price change scheduled and the customer notified.', 'devdiggers-subscriptions-for-woocommerce' );
					break;

				case 'unhold':
					$result = $actions->reactivate_by_store( $subscription, $context );
					break;

				case 'reactivate':
					$result = $actions->reactivate( $subscription, $context );
					break;

				case 'cancel_end':
					$result = $actions->cancel( $subscription, 'end', 'admin', $context );
					break;

				case 'cancel_now':
					$result = $actions->cancel( $subscription, 'now', 'admin', $context );
					break;

				case 'refund_last':
					foreach ( $engine->get_for_subscription( $id ) as $renewal ) {
						$order = 'succeeded' === $renewal['status'] && $renewal['order_id'] ? wc_get_order( $renewal['order_id'] ) : false;

						if ( $order && $order->get_remaining_refund_amount() > 0 ) {
							$amount    = $order->get_remaining_refund_amount();
							$refund    = wc_create_refund(
								[
									'order_id'       => $order->get_id(),
									'amount'         => $amount,
									'reason'         => __( 'Renewal refunded from the subscription screen.', 'devdiggers-subscriptions-for-woocommerce' ),
									'refund_payment' => true,
									'restock_items'  => false,
								]
							);

							$result = is_wp_error( $refund ) ? $refund : true;

							if ( true === $result ) {
								/* translators: %s: order number */
								ddwcsub_log( $id, 'charge', sprintf( __( 'Renewal order #%s refunded by the store.', 'devdiggers-subscriptions-for-woocommerce' ), $order->get_order_number() ), [ 'amount' => -1 * (float) $refund->get_amount() ] );
							}

							break;
						}
					}

					$message = __( 'Last renewal refunded.', 'devdiggers-subscriptions-for-woocommerce' );
					break;

				case 'payment_method':
					$result  = $actions->set_payment_method( $subscription, isset( $_POST['token_id'] ) ? absint( $_POST['token_id'] ) : 0, $context );
					$message = __( 'Payment method updated.', 'devdiggers-subscriptions-for-woocommerce' );
					break;

				case 'toggle_manual':
					$manual = $subscription->is_manual() ? 0 : 1;
					ddwcsub_subscriptions()->update( $id, [ 'requires_manual' => $manual ] );
					ddwcsub_log( $id, 'action', $manual ? __( 'Switched to pay-link renewals by the store.', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'Automatic renewals turned back on by the store.', 'devdiggers-subscriptions-for-woocommerce' ) );
					$result = true;
					break;

				case 'add_note':
					$note = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';

					if ( '' !== $note ) {
						ddwcsub_log( $id, 'note', $note );
						$result  = true;
						$message = __( 'Note added.', 'devdiggers-subscriptions-for-woocommerce' );
					}
					break;

				case 'delete':
					if ( $subscription->has_status( [ 'cancelled', 'expired', 'pending' ] ) ) {
						ddwcsub_subscriptions()->delete( $id );
						ddwcsub_admin_redirect( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ), __( 'Subscription deleted. Its orders are kept.', 'devdiggers-subscriptions-for-woocommerce' ) );
					}
					break;
			}

			if ( is_wp_error( $result ) ) {
				ddwcsub_admin_redirect( $back, $result->get_error_message(), true );
			}

			ddwcsub_admin_redirect( $back, true === $result ? $message : __( 'That change is not possible for this subscription right now.', 'devdiggers-subscriptions-for-woocommerce' ), true !== $result );
		}

		/**
		 * CSV export of the subscriptions list (with its filters).
		 *
		 * @return void
		 */
		public function ddwcsub_export_subscriptions() {
			if ( ! isset( $_GET['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_nonce'] ) ), 'ddwcsub_export_subscriptions' ) ) {
				wp_die( esc_html__( 'The link expired.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			if ( ! ddwcsub_current_user_can( 'ddwcsub_manage_subscriptions' ) ) {
				wp_die( esc_html__( 'You are not allowed to export subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			$args = [
				'per_page' => 500,
				'orderby'  => 'id',
				'order'    => 'ASC',
			];

			// Same filters as the list.
			$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

			if ( 'failed' === $status ) {
				$args['failed'] = true;
			} elseif ( $status ) {
				$args['status'] = $status;
			}

			foreach ( [
				's'       => 'search',
				'gateway' => 'payment_method',
			] as $key => $arg ) {
				if ( ! empty( $_GET[ $key ] ) ) {
					$args[ $arg ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				}
			}

			foreach ( [
				'product'  => 'product_id',
				'customer' => 'customer_id',
			] as $key => $arg ) {
				if ( ! empty( $_GET[ $key ] ) ) {
					$args[ $arg ] = absint( $_GET[ $key ] );
				}
			}

			// Millions of rows stream out 500 at a time, so memory stays flat and the download starts at once.
			wc_set_time_limit( 0 );
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=subscriptions-' . gmdate( 'Y-m-d' ) . '.csv' );
			header( 'X-Accel-Buffering: no' );

			$out  = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download.
			$cell = function ( $value ) {
				$value = (string) $value;
				return preg_match( '/^\s*(?:[=+\-@|\t\r]|\xEF\xBC[\x8B\x8D\x9D\xA0])/', $value ) ? "'" . $value : $value;
			};

			fputcsv( $out, [ 'ID', 'Status', 'Customer', 'Email', 'Products', 'Recurring total', 'Currency', 'Period', 'Interval', 'Next payment (UTC)', 'Started (UTC)', 'Payment method', 'Renewals paid', 'Source' ], ',', '"', '\\' );

			do {
				$rows = ddwcsub_subscriptions()->query( $args );

				cache_users( array_filter( array_map( 'absint', wp_list_pluck( $rows, 'customer_id' ) ) ) );

				foreach ( $rows as $row ) {
					$subscription = new \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription( $row );
					fputcsv(
						$out,
						array_map(
							$cell,
							[
								$row['id'],
								$row['status'],
								$subscription->get_customer_name(),
								$row['billing_email'],
								$subscription->get_title(),
								$row['recurring_total'],
								$row['currency'],
								$row['billing_period'],
								$row['billing_interval'],
								$row['next_payment_gmt'],
								$row['start_gmt'],
								$row['payment_method_title'],
								$row['renewal_count'],
								$row['source'],
							]
						),
						',',
						'"',
						'\\'
					);
				}

				$full             = count( $rows ) === $args['per_page'];
				$args['after_id'] = $rows ? (int) end( $rows )['id'] : 0;

				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			} while ( $full );

			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the download.
			exit;
		}

		/**
		 * "This is my live store now": the store moved to this address, so renewals charge from here again.
		 *
		 * @return void
		 */
		public function ddwcsub_confirm_live_site() {
			if ( ! ddwcsub_current_user_can( 'ddwcsub_manage_settings' ) ) {
				wp_die( esc_html__( 'You are not allowed to change this.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			check_admin_referer( 'ddwcsub_confirm_live_site' );

			ddwcsub_confirm_live_site();
			ddwcsub_admin_redirect( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ), __( 'This site is now the live store. Automatic renewals charge from here.', 'devdiggers-subscriptions-for-woocommerce' ) );
		}

		/**
		 * Register every setting of the configuration tabs with its sanitizer.
		 *
		 * @return void
		 */
		public function ddwcsub_register_settings() {
			foreach ( DDWCSUB_Configuration_Template::get_all_sections( $this->ddwcsub_configuration ) as $tab => $sections ) {
				foreach ( $sections as $section ) {
					foreach ( isset( $section['fields'] ) ? $section['fields'] : [] as $field ) {
						if ( empty( $field['name'] ) ) {
							continue;
						}

						register_setting(
							'ddwcsub-' . $tab . '-configuration-fields',
							rtrim( $field['name'], '[]' ),
							[ 'sanitize_callback' => $this->sanitizer_for( $field ) ]
						);
					}
				}
			}

			register_setting( 'ddwcsub-cancellation-configuration-fields', 'ddwcsub_reasons', [ 'sanitize_callback' => [ $this, 'ddwcsub_sanitize_reasons' ] ] );
		}

		/**
		 * Sanitizer for a field type.
		 *
		 * @param array $field Field.
		 * @return callable
		 */
		protected function sanitizer_for( $field ) {
			$type = isset( $field['type'] ) ? $field['type'] : 'text';

			if ( ! empty( $field['sanitize'] ) ) {
				return $field['sanitize'];
			}

			switch ( $type ) {
				case 'checkbox':
					return function ( $value ) {
						return 'yes' === $value ? 'yes' : '';
					};
				case 'number':
					$min = isset( $field['custom_attributes']['min'] ) ? (float) $field['custom_attributes']['min'] : 0;
					$max = isset( $field['custom_attributes']['max'] ) ? (float) $field['custom_attributes']['max'] : PHP_INT_MAX;

					return function ( $value ) use ( $min, $max ) {
						return '' === $value ? '' : max( $min, min( $max, 0 + wc_format_decimal( $value ) ) );
					};
				case 'select':
				case 'radio':
					$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( $field['options'] ) ) : [];
					$multi   = ! empty( $field['custom_attributes']['multiple'] );

					return function ( $value ) use ( $options, $multi ) {
						if ( $multi ) {
							return array_values( array_intersect( array_map( 'sanitize_text_field', (array) $value ), $options ) );
						}

						return in_array( (string) $value, $options, true ) ? sanitize_text_field( $value ) : ( $options ? $options[0] : '' );
					};
				case 'categories':
				case 'products':
					return function ( $value ) {
						return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
					};
				case 'colorpicker':
				case 'color':
					return 'sanitize_hex_color';
				case 'textarea':
					return 'sanitize_textarea_field';
			}

			return 'sanitize_text_field';
		}

		/**
		 * Cancellation reasons repeater.
		 *
		 * @param mixed $value Posted rows.
		 * @return array
		 */
		public function ddwcsub_sanitize_reasons( $value ) {
			$clean = [];

			foreach ( (array) $value as $row ) {
				$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';

				if ( '' === $label ) {
					continue;
				}

				$slug = ! empty( $row['slug'] ) ? sanitize_key( $row['slug'] ) : sanitize_key( sanitize_title( $label ) );

				$clean[ $slug ] = [
					'slug'   => $slug,
					'label'  => $label,
					'status' => ! empty( $row['status'] ) ? 'active' : 'inactive',
				];
			}

			return array_values( $clean );
		}

		/**
		 * Email on/off switch on the Emails tab.
		 *
		 * @return void
		 */
		public function ddwcsub_toggle_email() {
			check_ajax_referer( 'ddwcsub_toggle_email', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( __( 'You are not allowed to change emails.', 'devdiggers-subscriptions-for-woocommerce' ), 403 );
			}

			$id      = isset( $_POST['email'] ) ? sanitize_key( wp_unslash( $_POST['email'] ) ) : '';
			$enabled = ! empty( $_POST['enabled'] ) ? 'yes' : 'no';

			$email = null;

			foreach ( WC()->mailer()->get_emails() as $candidate ) {
				if ( 0 === strpos( $id, 'ddwcsub_' ) && $id === $candidate->id ) {
					$email = $candidate;
					break;
				}
			}

			if ( ! $email ) {
				wp_send_json_error( __( 'Unknown email.', 'devdiggers-subscriptions-for-woocommerce' ), 400 );
			}

			$email->update_option( 'enabled', $enabled );

			wp_send_json_success( [ 'enabled' => $enabled ] );
		}

		/**
		 * WooCommerce 11.1 has its own order-withdrawal feature; two withdrawal buttons confuse customers.
		 *
		 * @return void
		 */
		public function ddwcsub_wc_withdrawal_notice() {
			$screen = get_current_screen();

			if ( ! $screen || ! preg_match( '/ddwcsub|wc-settings/', $screen->id ) || 'yes' !== $this->ddwcsub_configuration['withdrawal_enabled'] || ddwcsub_returns_handles_withdrawal() ) {
				return;
			}

			if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) || ! \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'order_withdrawal' ) ) {
				return;
			}

			ddfw_print_notification(
				sprintf(
					/* translators: 1: WooCommerce features link, 2: our legal settings link */
					esc_html__( 'WooCommerce\'s own Order withdrawal feature is on and DevDiggers Subscriptions also shows a withdrawal button for subscriptions. Keep one: turn WooCommerce\'s off under %1$s, or ours off under %2$s.', 'devdiggers-subscriptions-for-woocommerce' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=features' ) ) . '">' . esc_html__( 'WooCommerce › Settings › Advanced › Features', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>',
					'<a href="' . esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=configuration&tab=legal' ) ) . '">' . esc_html__( 'Subscriptions › Configuration › Reminders & Legal', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>'
				),
				'warning'
			);
		}

		/**
		 * Rewrite rules after the My Account endpoint changes.
		 *
		 * @param mixed $old Old value.
		 * @param mixed $new_value New value.
		 * @return void
		 */
		public function ddwcsub_endpoint_changed( $old, $new_value ) {
			if ( $old !== $new_value ) {
				update_option( 'ddwcsub_flush_rewrite_rules', 'yes' );
			}
		}

		/**
		 * The email object of a type (Preview and Send test). The callers check the nonce and capability first.
		 *
		 * @param string $type Email type.
		 * @return \DDWCSubscriptions\Includes\Emails\DDWCSUB_Email
		 */
		protected function requested_email( $type ) {
			$emails = WC()->mailer()->get_emails();
			$key    = 'DDWCSUB_Email_' . $type;

			if ( ! isset( $emails[ $key ] ) ) {
				wp_die( esc_html__( 'Unknown email.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 404 ] );
			}

			return $emails[ $key ];
		}

		/**
		 * Show an email as the customer gets it, filled from the newest subscription.
		 *
		 * @return void
		 */
		public function ddwcsub_email_preview() {
			$type = isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( $_REQUEST['type'] ) ) : '';

			if ( ! isset( $_REQUEST['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['ddwcsub_nonce'] ) ), 'ddwcsub_email_preview_' . $type ) ) {
				wp_die( esc_html__( 'The link expired. Go back and try again.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You are not allowed to manage emails.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			$email = $this->requested_email( $type );

			$email->prepare_sample();
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			// The email is a whole HTML document: shown escaped inside a sandboxed frame.
			printf(
				'<!DOCTYPE html><html><head><meta charset="utf-8" /><title>%1$s</title><style>html,body,iframe{margin:0;border:0;width:100%%;height:100%%;display:block}</style></head><body><iframe sandbox title="%1$s" srcdoc="%2$s"></iframe></body></html>',
				esc_attr( $email->get_title() ),
				esc_attr( $email->style_inline( $email->get_content() ) )
			);
			exit;
		}

		/**
		 * Send an email to the signed-in admin, filled from the newest subscription. Nothing is logged on it.
		 *
		 * @return void
		 */
		public function ddwcsub_email_test() {
			$type = isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( $_REQUEST['type'] ) ) : '';

			if ( ! isset( $_REQUEST['ddwcsub_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['ddwcsub_nonce'] ) ), 'ddwcsub_email_test_' . $type ) ) {
				wp_die( esc_html__( 'The link expired. Go back and try again.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You are not allowed to manage emails.', 'devdiggers-subscriptions-for-woocommerce' ), '', [ 'response' => 403 ] );
			}

			$email = $this->requested_email( $type );
			$to    = wp_get_current_user()->user_email;

			$email->prepare_sample();
			$sent = $email->send( $to, '[' . __( 'Test', 'devdiggers-subscriptions-for-woocommerce' ) . '] ' . $email->get_subject(), $email->get_content(), $email->get_headers(), [] );

			ddwcsub_admin_redirect(
				admin_url( 'admin.php?page=ddwcsub-dashboard&menu=configuration&tab=emails' ),
				$sent
					/* translators: 1: email title, 2: address */
					? sprintf( __( 'Test of "%1$s" sent to %2$s.', 'devdiggers-subscriptions-for-woocommerce' ), $email->get_title(), $to )
					: __( 'The test email could not be sent. Check your site\'s email setup.', 'devdiggers-subscriptions-for-woocommerce' ),
				! $sent
			);
		}
	}
}
