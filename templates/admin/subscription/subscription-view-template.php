<?php
/**
 * One subscription: items, schedule, orders, billing log and notes on the left; customer, payment method,
 * renewals that need attention and admin actions in the rail. Every action is its own small form posting to
 * admin-post.php (nonce + capability checked there).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Templates\Admin\Subscription;

use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Subscription_View_Template' ) ) {
	/**
	 * Subscription view class
	 */
	class DDWCSUB_Subscription_View_Template {
		/**
		 * Subscription.
		 *
		 * @var DDWCSUB_Subscription
		 */
		protected $subscription;

		/**
		 * Construct (renders).
		 *
		 * @param int $subscription_id Subscription ID.
		 */
		public function __construct( $subscription_id ) {
			$this->subscription = ddwcsub_get_subscription( $subscription_id );

			if ( ! $this->subscription ) {
				ddfw_print_empty_state(
					[
						'title'       => __( 'Subscription not found', 'devdiggers-subscriptions-for-woocommerce' ),
						'button_url'  => admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ),
						'button_text' => __( 'All subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					]
				);
				return;
			}

			$this->render();
		}

		/**
		 * Opening of an action form.
		 *
		 * @param string $action Action.
		 * @param string $css_class Extra class.
		 * @param string $confirm Confirm message key (ddwcsubAdminObj.i18n).
		 * @return void
		 */
		protected function form_open( $action, $css_class = '', $confirm = '' ) {
			printf(
				'<form method="post" action="%1$s" class="ddwcsub-admin-form %2$s"%3$s><input type="hidden" name="action" value="ddwcsub_subscription_action" /><input type="hidden" name="ddwcsub_do" value="%4$s" /><input type="hidden" name="subscription_id" value="%5$d" />',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( $css_class ),
				$confirm ? ' data-ddwcsub-confirm="' . esc_attr( $confirm ) . '"' : '',
				esc_attr( $action ),
				absint( $this->subscription->get_id() )
			);
			wp_nonce_field( 'ddwcsub_admin_' . $this->subscription->get_id(), 'ddwcsub_nonce', false );
		}

		/**
		 * Render.
		 *
		 * @return void
		 */
		protected function render() {
			$sub      = $this->subscription;
			$engine   = new DDWCSUB_Renewal_Helper();
			$adapter  = ddwcsub_payments()->get_for_subscription( $sub );
			$renewals = $engine->get_for_subscription( $sub->get_id() );
			$open     = array_filter(
				$renewals,
				function ( $renewal ) {
					return in_array( $renewal['status'], [ 'failed', 'requires_action', 'manual', 'review', 'pending', 'unpaid' ], true );
				}
			);
			$customer = $sub->get_customer_id() ? get_userdata( $sub->get_customer_id() ) : null;
			?>
			<hr class="wp-header-end" />
			<div class="ddfw-edit-screen-form ddwcsub-subscription-screen">
				<div class="ddfw-edit-screen-bar">
					<div class="ddfw-edit-screen-bar-title">
						<div class="ddfw-edit-screen-bar-heading">
							<h2>
								<?php
								/* translators: %s: subscription number */
								echo esc_html( sprintf( __( 'Subscription %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_number( $sub->get_id() ) ) );
								?>
								<?php echo wp_kses_post( ddwcsub_get_status_badge( $sub->get_status() ) ); ?>
							</h2>
							<a class="ddfw-edit-screen-back" href="<?php echo esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ) ); ?>">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M15 19.5 7.7 12.2l7.3-7.3" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
								<?php esc_html_e( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?>
							</a>
						</div>
						<p><?php echo esc_html( $sub->get_title() ); ?> · <?php echo wp_kses_post( $sub->get_price_string() ); ?></p>
					</div>
					<div class="ddfw-edit-screen-bar-actions">
						<?php if ( $sub->has_status( 'active' ) && $sub->get( 'next_payment_gmt' ) ) : ?>
							<?php $this->form_open( 'charge_now', 'ddwcsub-inline', 'confirmCharge' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Renew now', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( $sub->has_status( 'active' ) ) : ?>
							<?php $this->form_open( 'pause', 'ddwcsub-inline' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Pause one cycle', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						<?php elseif ( $sub->has_status( [ 'paused', 'on_hold' ] ) ) : ?>
							<?php $this->form_open( 'resume', 'ddwcsub-inline' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Resume', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						<?php elseif ( $sub->has_status( 'pending_cancel' ) ) : ?>
							<?php $this->form_open( 'reactivate', 'ddwcsub-inline' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Undo cancellation', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>

				<div class="ddfw-edit-screen">
					<div class="ddfw-edit-screen-main">
						<?php $this->render_items(); ?>
						<?php $this->render_schedule(); ?>
						<?php $this->render_orders(); ?>
						<?php $this->render_log(); ?>
					</div>
					<div class="ddfw-edit-screen-side">
						<?php if ( $open ) : ?>
							<div class="ddfw-fields-section ddwcsub-attention">
								<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Needs attention', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'Fix these first: the next renewal may fail or charge the wrong amount.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
								<?php foreach ( $open as $renewal ) : ?>
									<?php $order = $renewal['order_id'] ? wc_get_order( $renewal['order_id'] ) : false; ?>
									<div class="ddwcsub-attention-row">
										<p>
											<strong><?php echo esc_html( $this->renewal_status_label( $renewal['status'] ) ); ?></strong>
											<?php if ( $order ) : ?>
												· <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
											<?php endif; ?>
											<br /><span class="ddwcsub-list-meta">
												<?php echo esc_html( trim( ddwcsub_decline_label( $renewal['decline_code'] ) . ' · ' . sprintf( /* translators: %d: attempts */ _n( '%d attempt', '%d attempts', (int) $renewal['attempts'], 'devdiggers-subscriptions-for-woocommerce' ), (int) $renewal['attempts'] ), ' ·' ) ); ?>
												<?php if ( $renewal['next_retry_gmt'] ) : ?>
													<?php /* translators: %s: date */ ?>
													· <?php echo esc_html( sprintf( __( 'retry %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $renewal['next_retry_gmt'], true ) ) ); ?>
												<?php endif; ?>
											</span>
										</p>
										<?php if ( 'review' === $renewal['status'] ) : ?>
											<p class="description"><?php esc_html_e( 'The charge did not finish. Check the payment in your gateway dashboard first.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
										<?php endif; ?>
										<div class="ddwcsub-attention-actions">
											<?php if ( in_array( $renewal['status'], [ 'failed', 'review', 'requires_action', 'unpaid' ], true ) && ! $sub->has_status( [ 'cancelled', 'expired' ] ) ) : ?>
												<?php $this->form_open( 'retry', 'ddwcsub-inline', 'confirmCharge' ); ?>
												<input type="hidden" name="renewal_id" value="<?php echo esc_attr( $renewal['id'] ); ?>" />
												<button type="submit" class="button"><?php esc_html_e( 'Retry now', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
												</form>
											<?php endif; ?>
											<?php $this->form_open( 'mark_paid', 'ddwcsub-inline' ); ?>
											<input type="hidden" name="renewal_id" value="<?php echo esc_attr( $renewal['id'] ); ?>" />
											<button type="submit" class="button"><?php esc_html_e( 'Mark paid', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
											</form>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<div class="ddfw-fields-section">
							<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Customer', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'Who pays and where orders ship. Addresses apply from the next renewal.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
							<div class="ddwcsub-customer">
								<?php echo get_avatar( $sub->get_email(), 40 ); ?>
								<div class="ddwcsub-customer-text">
									<strong><?php echo esc_html( $sub->get_customer_name() ); ?></strong>
									<a class="ddwcsub-customer-email" href="mailto:<?php echo esc_attr( $sub->get_email() ); ?>" title="<?php echo esc_attr( $sub->get_email() ); ?>"><?php echo esc_html( $sub->get_email() ); ?></a>
									<?php if ( $customer ) : ?>
										<a class="ddwcsub-customer-profile" href="<?php echo esc_url( get_edit_user_link( $customer->ID ) ); ?>"><?php esc_html_e( 'View profile', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
									<?php endif; ?>
								</div>
							</div>
							<?php
							$ddwcsub_shipping = WC()->countries->get_formatted_address( $sub->get_address( 'shipping' ) );
							$ddwcsub_billing  = WC()->countries->get_formatted_address( $sub->get_address( 'billing' ) );
							?>
							<div class="ddwcsub-addresses">
								<div>
									<h4><?php esc_html_e( 'Shipping', 'devdiggers-subscriptions-for-woocommerce' ); ?></h4>
									<address><?php echo wp_kses_post( $ddwcsub_shipping ? $ddwcsub_shipping : '–' ); ?></address>
								</div>
								<div>
									<h4><?php esc_html_e( 'Billing', 'devdiggers-subscriptions-for-woocommerce' ); ?></h4>
									<address><?php echo $ddwcsub_billing && $ddwcsub_billing === $ddwcsub_shipping ? esc_html__( 'Same as shipping', 'devdiggers-subscriptions-for-woocommerce' ) : wp_kses_post( $ddwcsub_billing ? $ddwcsub_billing : '–' ); ?></address>
								</div>
							</div>
						</div>

						<div class="ddfw-fields-section">
							<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'How renewals are paid. Automatic charges use the saved card or account.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
							<?php
							$method_label = $adapter->get_method_label( $sub ) ? $adapter->get_method_label( $sub ) : $sub->get( 'payment_method_title' );
							$expiry       = $method_label && false !== stripos( $method_label, (string) gmdate( 'y', (int) $adapter->get_expiry( $sub ) ) . ')' ) ? 0 : $adapter->get_expiry( $sub ); // Card labels often carry the expiry already.
							$current      = (int) $sub->get_meta( '_payment_token_id' );
							$methods      = [];

							// Other saved cards of this customer, once each (gateways can store the same card twice).
							foreach ( ddwcsub_payments()->get_adapters() as $candidate ) {
								if ( $candidate->is_available() ) {
									foreach ( $candidate->get_saved_methods( $sub->get_customer_id() ) as $token_id => $label ) {
										if ( (int) $token_id !== $current && ! in_array( $label, $methods, true ) && $label !== $method_label ) {
											$methods[ $token_id ] = $label;
										}
									}
								}
							}
							?>
							<div class="ddwcsub-pay-method">
								<span class="ddwcsub-pay-icon" aria-hidden="true"><?php echo wp_kses( ddwcsub_icon( $sub->is_manual() ? 'mail' : 'card', 18 ), ddwcsub_kses_icon() ); ?></span>
								<?php list( $method_main, $method_detail ) = ddwcsub_split_method_label( $method_label ? $method_label : __( 'No payment method', 'devdiggers-subscriptions-for-woocommerce' ) ); ?>
								<span class="ddwcsub-pay-text">
									<strong><?php echo esc_html( $method_main ); ?></strong>
									<?php if ( $method_detail ) : ?>
										<span class="ddwcsub-pay-detail"><?php echo esc_html( $method_detail ); ?></span>
									<?php endif; ?>
									<span class="ddwcsub-list-meta">
										<?php echo $sub->is_manual() ? esc_html__( 'The customer gets a pay link for each renewal.', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Renewals are charged automatically.', 'devdiggers-subscriptions-for-woocommerce' ); ?>
										<?php if ( $expiry ) : ?>
											<?php /* translators: %s: month and year */ ?>
											<br /><?php echo esc_html( sprintf( __( 'Card expires %s', 'devdiggers-subscriptions-for-woocommerce' ), gmdate( 'm/Y', $expiry ) ) ); ?>
										<?php endif; ?>
									</span>
								</span>
								<span class="ddwcsub-pay-mode <?php echo $sub->is_manual() ? 'is-manual' : 'is-auto'; ?>"><?php echo $sub->is_manual() ? esc_html__( 'Pay link', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Automatic', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
							</div>
							<?php $gateway_note = method_exists( $adapter, 'admin_notice' ) ? $adapter->admin_notice( $sub ) : ''; ?>
							<?php if ( $gateway_note ) : ?>
								<p class="ddwcsub-gateway-note"><?php echo esc_html( $gateway_note ); ?></p>
							<?php endif; ?>
							<?php if ( $methods ) : ?>
								<?php $this->form_open( 'payment_method', 'ddwcsub-pay-switch' ); ?>
									<label for="ddwcsub-admin-token"><?php esc_html_e( 'Charge another saved card', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
									<span class="ddwcsub-pay-switch-row">
										<select id="ddwcsub-admin-token" name="token_id">
											<?php foreach ( $methods as $token_id => $label ) : ?>
												<option value="<?php echo esc_attr( $token_id ); ?>"><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
										<button type="submit" class="button"><?php esc_html_e( 'Use card', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
									</span>
								</form>
							<?php endif; ?>
							<?php $this->form_open( 'toggle_manual', 'ddwcsub-block' ); ?>
								<button type="submit" class="button"><?php echo $sub->is_manual() ? esc_html__( 'Charge renewals automatically', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Send a pay link instead', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						</div>

						<div class="ddfw-fields-section">
							<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Manage', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'Cancel, refund the last renewal or delete. The customer is emailed when it affects them.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
							<?php if ( $sub->has_status( [ 'active', 'past_due', 'on_hold', 'paused' ] ) ) : ?>
								<?php $this->form_open( 'cancel_end', 'ddwcsub-block' ); ?>
								<button type="submit" class="button"><?php esc_html_e( 'Cancel at period end', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
								</form>
							<?php endif; ?>
							<?php if ( $sub->has_status( [ 'pending', 'active', 'past_due', 'on_hold', 'paused', 'pending_cancel' ] ) ) : ?>
								<?php $this->form_open( 'cancel_now', 'ddwcsub-block', 'confirmCancel' ); ?>
								<button type="submit" class="button ddwcsub-button-danger"><?php esc_html_e( 'Cancel now', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
								</form>
							<?php endif; ?>
							<?php
							$last_paid = null;

							foreach ( $renewals as $renewal ) {
								if ( 'succeeded' === $renewal['status'] && $renewal['order_id'] ) {
									$last_paid = wc_get_order( $renewal['order_id'] );
									break;
								}
							}
							?>
							<?php if ( $last_paid && $last_paid->get_remaining_refund_amount() > 0 ) : ?>
								<?php $this->form_open( 'refund_last', 'ddwcsub-block', 'confirmRefund' ); ?>
								<button type="submit" class="button">
									<?php
									/* translators: %s: amount */
									echo esc_html( sprintf( __( 'Refund last renewal (%s)', 'devdiggers-subscriptions-for-woocommerce' ), wp_strip_all_tags( wc_price( $last_paid->get_remaining_refund_amount(), [ 'currency' => $last_paid->get_currency() ] ) ) ) );
									?>
								</button>
								</form>
							<?php endif; ?>
							<?php if ( $sub->has_status( [ 'cancelled', 'expired', 'pending' ] ) ) : ?>
								<?php $this->form_open( 'delete', 'ddwcsub-block', 'confirmDelete' ); ?>
								<button type="submit" class="button-link ddwcsub-link-danger"><?php esc_html_e( 'Delete subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
								</form>
							<?php endif; ?>
							<?php if ( $sub->get( 'source' ) && 'checkout' !== $sub->get( 'source' ) ) : ?>
								<p class="ddwcsub-list-meta">
									<?php
									/* translators: 1: source plugin, 2: original ID */
									echo esc_html( sprintf( __( 'Imported from %1$s (original #%2$d).', 'devdiggers-subscriptions-for-woocommerce' ), strtoupper( $sub->get( 'source' ) ), $sub->get( 'source_id' ) ) );
									?>
								</p>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Items with quantity edit, remove, add product, change price (with notice).
		 *
		 * @return void
		 */
		protected function render_items() {
			$sub      = $this->subscription;
			$editable = ! $sub->has_status( [ 'cancelled', 'expired' ] );
			$pending  = (array) $sub->get_meta( '_price_change' );
			?>
			<div class="ddfw-fields-section">
				<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Items', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'What every renewal charges for.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
				<div class="ddwcsub-table-scroll">
					<table class="ddwcsub-plain-table ddwcsub-items-table">
						<thead><tr><th scope="col"><?php esc_html_e( 'Product', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col" class="ddwcsub-col-qty"><?php esc_html_e( 'Qty', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Price', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Total', 'devdiggers-subscriptions-for-woocommerce' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $sub->get_items( [ 'line', 'fee', 'shipping' ] ) as $item ) : ?>
								<?php $ddwcsub_product = 'shipping' === $item['type'] ? null : wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( isset( $item['product_id'] ) ? $item['product_id'] : 0 ) ); ?>
								<tr>
									<td class="ddwcsub-item-cell">
										<span class="ddwcsub-item-thumb" aria-hidden="true">
											<?php if ( $ddwcsub_product && $ddwcsub_product->get_image_id() ) : ?>
												<?php echo wp_kses_post( $ddwcsub_product->get_image( [ 40, 40 ] ) ); ?>
											<?php else : ?>
												<?php echo wp_kses( ddwcsub_icon( 'shipping' === $item['type'] ? 'box' : 'box', 18 ), ddwcsub_kses_icon() ); ?>
											<?php endif; ?>
										</span>
										<span class="ddwcsub-item-text">
										<?php if ( $ddwcsub_product ) : ?>
											<a class="ddwcsub-item-name" href="<?php echo esc_url( get_edit_post_link( $ddwcsub_product->is_type( 'variation' ) ? $ddwcsub_product->get_parent_id() : $ddwcsub_product->get_id() ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
										<?php else : ?>
											<span class="ddwcsub-item-name"><?php echo esc_html( $item['name'] ); ?></span>
										<?php endif; ?>
										<?php if ( 'shipping' === $item['type'] ) : ?>
											<span class="ddwcsub-pill ddwcsub-pill-muted"><?php esc_html_e( 'Shipping', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
										<?php endif; ?>
										<?php foreach ( ddwcsub_item_meta_for_display( $item ) as $key => $value ) : ?>
											<span class="ddwcsub-list-meta"><?php echo esc_html( $key . ': ' . $value ); ?></span>
										<?php endforeach; ?>
										<?php if ( isset( $pending[ $item['id'] ] ) ) : ?>
											<span class="ddwcsub-list-meta">
												<?php
												/* translators: 1: new price, 2: date */
												echo esc_html( sprintf( __( 'Changes to %1$s on %2$s (customer notified)', 'devdiggers-subscriptions-for-woocommerce' ), wp_strip_all_tags( wc_price( $pending[ $item['id'] ], [ 'currency' => $sub->get_currency() ] ) ), ddwcsub_format_date( $sub->get_meta( '_price_change_from' ) ) ) );
												?>
											</span>
										<?php endif; ?>
										</span>
									</td>
									<td>
										<?php echo esc_html( 'shipping' === $item['type'] ? '' : wc_stock_amount( $item['quantity'] ) ); ?>
									</td>
									<td><?php echo wp_kses_post( wc_price( $item['price'], [ 'currency' => $sub->get_currency() ] ) ); ?></td>
									<td><?php echo wp_kses_post( wc_price( 'line' === $item['type'] ? $item['price'] * $item['quantity'] : $item['price'], [ 'currency' => $sub->get_currency() ] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<dl class="ddwcsub-totals">
					<div><dt><?php esc_html_e( 'Recurring total', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo wp_kses_post( $sub->get_price_string() ); ?> <span><?php esc_html_e( 'before tax', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></dd></div>
				</dl>

				<?php if ( $editable ) : ?>
					<div class="ddwcsub-tools">
						<div class="ddwcsub-tool ddwcsub-tool-locked ddfw-upgrade-to-pro-tag-wrapper">
							<div class="ddwcsub-tool-summary">
								<span class="ddwcsub-tool-icon" aria-hidden="true"><?php echo wp_kses( ddwcsub_icon( 'plus', 18 ), ddwcsub_kses_icon() ); ?></span>
								<span class="ddwcsub-tool-text">
									<strong><?php esc_html_e( 'Edit products', 'devdiggers-subscriptions-for-woocommerce' ); ?></strong>
									<small><?php esc_html_e( 'Add or remove products and change quantities on a subscription with Pro.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
								</span>
								<?php echo wp_kses_post( ddfw_get_pro_tag() ); ?>
							</div>
						</div>

						<details class="ddwcsub-tool">
							<summary>
								<span class="ddwcsub-tool-icon" aria-hidden="true"><?php echo wp_kses( ddwcsub_icon( 'tag', 18 ), ddwcsub_kses_icon() ); ?></span>
								<span class="ddwcsub-tool-text">
									<strong><?php esc_html_e( 'Change price', 'devdiggers-subscriptions-for-woocommerce' ); ?></strong>
									<?php /* translators: %d: days */ ?>
									<small><?php echo esc_html( sprintf( __( 'The customer is emailed now; the new price starts at least %d days later.', 'devdiggers-subscriptions-for-woocommerce' ), absint( get_option( 'ddwcsub_price_notice_days', 21 ) ) ) ); ?></small>
								</span>
							</summary>
							<?php $this->form_open( 'change_price', 'ddwcsub-tool-body' ); ?>
								<table class="ddwcsub-plain-table ddwcsub-price-table">
									<thead><tr><th scope="col"><?php esc_html_e( 'Product', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Now', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'New price', 'devdiggers-subscriptions-for-woocommerce' ); ?></th></tr></thead>
									<tbody>
										<?php foreach ( $sub->get_items( 'line' ) as $item ) : ?>
											<tr>
												<td><label for="ddwcsub-price-<?php echo esc_attr( $item['id'] ); ?>"><?php echo esc_html( $item['name'] ); ?></label></td>
												<td><?php echo wp_kses_post( wc_price( $item['price'], [ 'currency' => $sub->get_currency() ] ) ); ?></td>
												<td><span class="ddwcsub-affix ddwcsub-affix-before"><span><?php echo esc_html( html_entity_decode( get_woocommerce_currency_symbol( $sub->get_currency() ), ENT_QUOTES, 'UTF-8' ) ); ?></span><input id="ddwcsub-price-<?php echo esc_attr( $item['id'] ); ?>" type="text" inputmode="decimal" class="wc_input_price" name="prices[<?php echo esc_attr( $item['id'] ); ?>]" placeholder="<?php echo esc_attr( wc_format_localized_price( $item['price'] ) ); ?>" /></span></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<div class="ddwcsub-tool-fields">
									<p class="ddwcsub-tool-field">
										<label for="ddwcsub-price-from"><?php esc_html_e( 'Effective from', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
										<input id="ddwcsub-price-from" type="date" name="effective" min="<?php echo esc_attr( wp_date( 'Y-m-d', ddwcsub_now() + absint( get_option( 'ddwcsub_price_notice_days', 21 ) ) * DAY_IN_SECONDS ) ); ?>" />
										<small><?php esc_html_e( 'Empty: the earliest allowed date. Lower prices get the same notice.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
									</p>
								</div>
								<div class="ddwcsub-tool-actions">
									<button type="submit" class="button button-primary"><?php echo wp_kses( ddwcsub_icon( 'mail', 15 ), ddwcsub_kses_icon() ); ?><?php esc_html_e( 'Notify customer and schedule', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
								</div>
							</form>
						</details>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Schedule with an editable next payment date.
		 *
		 * @return void
		 */
		protected function render_schedule() {
			$sub  = $this->subscription;
			$rows = [
				__( 'Billing', 'devdiggers-subscriptions-for-woocommerce' )       => ucfirst( ddwcsub_period_label( $sub->get_period(), $sub->get_interval() ) ),
				__( 'Started', 'devdiggers-subscriptions-for-woocommerce' )       => ddwcsub_format_date( $sub->get( 'start_gmt' ), true ),
				__( 'Trial ends', 'devdiggers-subscriptions-for-woocommerce' )    => ddwcsub_format_date( $sub->get( 'trial_end_gmt' ) ),
				__( 'Last payment', 'devdiggers-subscriptions-for-woocommerce' )  => ddwcsub_format_date( $sub->get( 'last_payment_gmt' ), true ),
				__( 'Paused until', 'devdiggers-subscriptions-for-woocommerce' )  => ddwcsub_format_date( $sub->get( 'paused_until_gmt' ) ),
				__( 'Ends', 'devdiggers-subscriptions-for-woocommerce' )          => ddwcsub_format_date( $sub->get( 'end_gmt' ) ),
				__( 'Renewals paid', 'devdiggers-subscriptions-for-woocommerce' ) => (string) (int) $sub->get( 'renewal_count' ) . ( $sub->get( 'max_renewals' ) ? ' / ' . (int) $sub->get( 'max_renewals' ) : '' ),
			];


			if ( $sub->get_meta( '_credit' ) ) {
				$rows[ __( 'Credit for next renewals', 'devdiggers-subscriptions-for-woocommerce' ) ] = wp_strip_all_tags( wc_price( $sub->get_meta( '_credit' ), [ 'currency' => $sub->get_currency() ] ) );
			}

			// A failed renewal waiting for its retry: that date comes before the regular next payment.
			foreach ( ( new DDWCSUB_Renewal_Helper() )->get_open( $sub->get_id() ) as $open_renewal ) {
				if ( ! empty( $open_renewal['next_retry_gmt'] ) ) {
					$rows[ __( 'Payment retry', 'devdiggers-subscriptions-for-woocommerce' ) ] = ddwcsub_format_date( $open_renewal['next_retry_gmt'], true );
					break;
				}
			}

			$offer = (array) $sub->get_meta( '_offer_discount' );

			if ( ! empty( $offer['remaining'] ) ) {
				/* translators: 1: percent, 2: renewals */
				$rows[ __( 'Retention discount', 'devdiggers-subscriptions-for-woocommerce' ) ] = sprintf( __( '%1$s%% off the next %2$d renewals', 'devdiggers-subscriptions-for-woocommerce' ), wc_format_localized_decimal( $offer['percent'] ), (int) $offer['remaining'] );
			}
			?>
			<div class="ddfw-fields-section">
				<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Schedule', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'When the customer is charged. Moving the date does not charge anything now.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
				<table class="form-table ddwcsub-schedule">
					<?php foreach ( $rows as $label => $value ) : ?>
						<?php if ( '–' !== $value && '' !== $value ) : ?>
							<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
						<?php endif; ?>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
						<td>
							<?php if ( $sub->get( 'next_payment_gmt' ) && $sub->has_status( [ 'active', 'paused' ] ) ) : ?>
								<?php $this->form_open( 'next_date', 'ddwcsub-inline' ); ?>
								<label class="screen-reader-text" for="ddwcsub-next-date"><?php esc_html_e( 'Next payment date', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
								<input id="ddwcsub-next-date" type="date" name="date" value="<?php echo esc_attr( wp_date( 'Y-m-d', ddwcsub_ts( $sub->get( 'next_payment_gmt' ) ) ) ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d', ddwcsub_now() + DAY_IN_SECONDS + HOUR_IN_SECONDS ) ); ?>" />
								<button type="submit" class="button"><?php esc_html_e( 'Change date', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
								</form>
								<p class="description">
									<?php
									/* translators: %s: time of day */
									echo esc_html( sprintf( __( 'Charged at %s, store time.', 'devdiggers-subscriptions-for-woocommerce' ), wp_date( get_option( 'time_format' ), ddwcsub_ts( $sub->get( 'next_payment_gmt' ) ) ) ) );
									?>
								</p>
							<?php else : ?>
								<?php echo esc_html( ddwcsub_format_date( $sub->get( 'next_payment_gmt' ), true ) ); ?>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
			<?php
		}

		/**
		 * Related orders.
		 *
		 * @return void
		 */
		protected function render_orders() {
			$orders = ddwcsub_subscriptions()->get_related_orders( $this->subscription->get_id() );
			$types  = [
				''        => __( 'First order', 'devdiggers-subscriptions-for-woocommerce' ),
				'renewal' => __( 'Renewal', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			?>
			<div class="ddfw-fields-section">
				<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'Orders', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'The latest orders this subscription created, newest first, and its first order.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
				<?php if ( ! $orders ) : ?>
					<p class="description"><?php esc_html_e( 'No orders yet.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
				<?php else : ?>
					<div class="ddwcsub-table-scroll">
						<table class="ddwcsub-plain-table ddwcsub-orders-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Order', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Type', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Date', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Total', 'devdiggers-subscriptions-for-woocommerce' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( array_slice( $orders, 0, 50 ) as $order ) : ?>
									<?php $type = (string) $order->get_meta( '_ddwcsub_order_type' ); ?>
									<tr>
										<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
										<td><?php echo esc_html( isset( $types[ $type ] ) ? $types[ $type ] : __( 'Subscription order', 'devdiggers-subscriptions-for-woocommerce' ) ); ?></td>
										<td><?php echo esc_html( $order->get_date_created() ? wc_format_datetime( $order->get_date_created(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></td>
										<td><span class="ddwcsub-pill <?php echo esc_attr( $order->is_paid() ? 'ddwcsub-pill-success' : 'ddwcsub-pill-muted' ); ?>"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span></td>
										<td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Billing log and notes.
		 *
		 * @return void
		 */
		protected function render_log() {
			$rows   = ddwcsub_subscriptions()->get_log( $this->subscription->get_id(), [], 300 );
			$labels = [
				'charge'      => __( 'Billing', 'devdiggers-subscriptions-for-woocommerce' ),
				'status'      => __( 'Status', 'devdiggers-subscriptions-for-woocommerce' ),
				'action'      => __( 'Change', 'devdiggers-subscriptions-for-woocommerce' ),
				'note'        => __( 'Note', 'devdiggers-subscriptions-for-woocommerce' ),
				'email'       => __( 'Email', 'devdiggers-subscriptions-for-woocommerce' ),
				'cancel_flow' => __( 'Cancel flow', 'devdiggers-subscriptions-for-woocommerce' ),
				'consent'     => __( 'Consent', 'devdiggers-subscriptions-for-woocommerce' ),
				'migration'   => __( 'Import', 'devdiggers-subscriptions-for-woocommerce' ),
				'withdrawal'  => __( 'Withdrawal', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			?>
			<div class="ddfw-fields-section">
				<div class="ddfw-fields-section-header"><h3><?php esc_html_e( 'History and billing log', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3><p class="description"><?php esc_html_e( 'Status changes, payments and emails, with private notes for your team.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p></div>
				<?php $this->form_open( 'add_note', 'ddwcsub-note-form' ); ?>
				<label class="screen-reader-text" for="ddwcsub-note"><?php esc_html_e( 'Add a note', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<input id="ddwcsub-note" type="text" class="regular-text" name="note" placeholder="<?php esc_attr_e( 'Add a private note…', 'devdiggers-subscriptions-for-woocommerce' ); ?>" required />
				<button type="submit" class="button"><?php esc_html_e( 'Add note', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
				</form>
				<ol class="ddwcsub-log" tabindex="0" aria-label="<?php esc_attr_e( 'History and billing log', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
					<?php foreach ( $rows as $row ) : ?>
						<li class="ddwcsub-log-<?php echo esc_attr( $row['type'] ); ?>">
							<span class="ddwcsub-pill <?php echo 'charge' === $row['type'] ? '' : 'ddwcsub-pill-muted'; ?>"><?php echo esc_html( isset( $labels[ $row['type'] ] ) ? $labels[ $row['type'] ] : $row['type'] ); ?></span>
							<span class="ddwcsub-log-message"><?php echo esc_html( $row['message'] ); ?></span>
							<span class="ddwcsub-list-meta"><?php echo esc_html( ddwcsub_format_date( $row['created_gmt'], true ) . ' · ' . $this->actor_label( $row['actor'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
			<?php
		}

		/**
		 * Who did it.
		 *
		 * @param string $actor Actor.
		 * @return string
		 */
		protected function actor_label( $actor ) {
			if ( 0 === strpos( $actor, 'admin:' ) ) {
				$user = get_userdata( absint( substr( $actor, 6 ) ) );
				/* translators: %s: name */
				return sprintf( __( 'by %s', 'devdiggers-subscriptions-for-woocommerce' ), $user ? $user->display_name : __( 'staff', 'devdiggers-subscriptions-for-woocommerce' ) );
			}

			return 0 === strpos( $actor, 'customer:' ) || 'guest' === $actor ? __( 'by the customer', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'automatic', 'devdiggers-subscriptions-for-woocommerce' );
		}

		/**
		 * Renewal status label.
		 *
		 * @param string $status Status.
		 * @return string
		 */
		protected function renewal_status_label( $status ) {
			$labels = [
				'failed'          => __( 'Payment failed, retries scheduled', 'devdiggers-subscriptions-for-woocommerce' ),
				'requires_action' => __( 'Waiting for the customer to authenticate', 'devdiggers-subscriptions-for-woocommerce' ),
				'manual'          => __( 'Waiting for the customer to pay', 'devdiggers-subscriptions-for-woocommerce' ),
				'review'          => __( 'Charge needs review', 'devdiggers-subscriptions-for-woocommerce' ),
				'pending'         => __( 'Payment processing', 'devdiggers-subscriptions-for-woocommerce' ),
				'unpaid'          => __( 'Unpaid after every retry', 'devdiggers-subscriptions-for-woocommerce' ),
			];

			return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		}
	}
}
