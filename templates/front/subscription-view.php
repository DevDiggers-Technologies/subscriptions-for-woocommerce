<?php
/**
 * One subscription: what comes next, what the customer can change, what they get, address, payment, orders, cancel.
 * Every change is a small POST form (works without JavaScript); the store's rules decide what is shown.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription
 * @var string $channel account
 * @var array  $config
 * @var \DDWCSubscriptions\Includes\Payments\DDWCSUB_Payment_Adapter_Interface $adapter
 * @var string $back_url
 * @var string $self_url
 */

use DDWCSubscriptions\Includes\Front\DDWCSUB_Front_Functions as Front;
use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;

defined( 'ABSPATH' ) || exit();

$ddwcsub_actions  = ddwcsub_actions();
$ddwcsub_can      = function ( $action ) use ( $ddwcsub_actions, $subscription ) {
	return true === $ddwcsub_actions->can( $subscription, $action );
};
$ddwcsub_next     = $subscription->get( 'next_payment_gmt' );
$ddwcsub_open     = ( new DDWCSUB_Renewal_Helper() )->get_open( $subscription->get_id() );
$ddwcsub_unpaid   = $ddwcsub_open ? wc_get_order( $ddwcsub_open[0]['order_id'] ) : false;
$ddwcsub_kses     = ddwcsub_kses_icon();
$ddwcsub_currency = [ 'currency' => $subscription->get_currency() ];
$ddwcsub_lines    = $subscription->get_items( 'line' );
$ddwcsub_method   = $adapter->get_method_label( $subscription );
$ddwcsub_tax_note = wc_tax_enabled() ? __( 'before tax', 'devdiggers-subscriptions-for-woocommerce' ) : '';

$ddwcsub_thumb = function ( $ddwcsub_item, $ddwcsub_size = 56 ) {
	return ddwcsub_product_thumb( wc_get_product( $ddwcsub_item['variation_id'] ? $ddwcsub_item['variation_id'] : $ddwcsub_item['product_id'] ), [ $ddwcsub_size, $ddwcsub_size ] );
};

// "Use another card": saved methods that are not the current one, once per label.
$ddwcsub_saved = [];

foreach ( ddwcsub_payments()->get_adapters() as $ddwcsub_adapter ) {
	if ( $ddwcsub_adapter->is_available() ) {
		foreach ( $ddwcsub_adapter->get_saved_methods( $subscription->get_customer_id() ) as $ddwcsub_tid => $ddwcsub_tlabel ) {
			if ( (int) $ddwcsub_tid !== (int) $subscription->get_meta( '_payment_token_id' ) && $ddwcsub_tlabel !== $ddwcsub_method && ! in_array( $ddwcsub_tlabel, $ddwcsub_saved, true ) ) {
				$ddwcsub_saved[ $ddwcsub_tid ] = $ddwcsub_tlabel;
			}
		}
	}
}
?>
<div class="ddwcsub-ui ddwcsub-view">
	<a class="ddwcsub-back" href="<?php echo esc_url( $back_url ); ?>"><?php echo wp_kses( ddwcsub_icon( 'chevron-left', 16 ), $ddwcsub_kses ); ?><?php esc_html_e( 'All subscriptions', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>

	<section class="ddwcsub-card ddwcsub-hero" aria-labelledby="ddwcsub-title">
		<div class="ddwcsub-hero-head">
			<div class="ddwcsub-hero-thumbs">
				<?php foreach ( array_slice( $ddwcsub_lines, 0, 3 ) as $ddwcsub_line ) : ?>
					<?php echo wp_kses_post( $ddwcsub_thumb( $ddwcsub_line, 64 ) ); ?>
				<?php endforeach; ?>
			</div>
			<div class="ddwcsub-hero-title">
				<h2 id="ddwcsub-title"><?php echo esc_html( $subscription->get_title() ); ?></h2>
				<p class="ddwcsub-muted">
					<?php echo esc_html( ddwcsub_number( $subscription->get_id() ) ); ?>
					·
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'since %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $subscription->get( 'start_gmt' ) ? $subscription->get( 'start_gmt' ) : $subscription->get( 'created_gmt' ) ) ) );
					?>
				</p>
			</div>
			<?php echo wp_kses_post( ddwcsub_get_status_badge( $subscription->get_status() ) ); ?>
		</div>

		<dl class="ddwcsub-stats">
			<?php if ( $ddwcsub_unpaid && ! $ddwcsub_unpaid->is_paid() && $subscription->has_status( [ 'past_due', 'on_hold' ] ) ) : ?>
				<div class="ddwcsub-stat-main is-danger">
					<dt><?php echo ! empty( $ddwcsub_open[0]['next_retry_gmt'] ) ? esc_html__( 'We try again on', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
					<dd><?php echo ! empty( $ddwcsub_open[0]['next_retry_gmt'] ) ? esc_html( ddwcsub_format_date( $ddwcsub_open[0]['next_retry_gmt'] ) ) : esc_html__( 'Due now', 'devdiggers-subscriptions-for-woocommerce' ); ?></dd>
				</div>
			<?php elseif ( $ddwcsub_next && $subscription->has_status( [ 'active', 'past_due', 'on_hold' ] ) ) : ?>
				<div class="ddwcsub-stat-main">
					<dt><?php echo $subscription->in_trial() ? esc_html__( 'Free trial ends', 'devdiggers-subscriptions-for-woocommerce' ) : ( $subscription->needs_shipping() ? esc_html__( 'Next delivery', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Next payment', 'devdiggers-subscriptions-for-woocommerce' ) ); ?></dt>
					<dd><?php echo esc_html( ddwcsub_format_date( $ddwcsub_next ) ); ?></dd>
				</div>
			<?php elseif ( $subscription->has_status( 'paused' ) ) : ?>
				<div class="ddwcsub-stat-main">
					<dt><?php esc_html_e( 'Paused until', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
					<dd><?php echo esc_html( ddwcsub_format_date( $subscription->get( 'paused_until_gmt' ) ) ); ?></dd>
				</div>
			<?php elseif ( $subscription->get( 'end_gmt' ) ) : ?>
				<div class="ddwcsub-stat-main">
					<dt><?php echo $subscription->has_status( 'pending_cancel' ) ? esc_html__( 'Ends on', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Ended on', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
					<dd><?php echo esc_html( ddwcsub_format_date( $subscription->get( 'end_gmt' ) ) ); ?></dd>
				</div>
			<?php endif; ?>
			<div>
				<dt><?php esc_html_e( 'Price', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
				<dd><?php echo wp_kses_post( $subscription->get_price_string() ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt>
				<?php list( $ddwcsub_method_main, $ddwcsub_method_detail ) = ddwcsub_split_method_label( $ddwcsub_method ? $ddwcsub_method : __( 'Pay by link', 'devdiggers-subscriptions-for-woocommerce' ) ); ?>
				<dd><?php echo esc_html( $ddwcsub_method_main ); ?><?php echo $ddwcsub_method_detail ? ' <small>' . esc_html( $ddwcsub_method_detail ) . '</small>' : ''; ?></dd>
			</div>
		</dl>

		<?php if ( $ddwcsub_unpaid && ! $ddwcsub_unpaid->is_paid() && $subscription->has_status( [ 'past_due', 'on_hold' ] ) ) : ?>
			<div class="ddwcsub-alert" role="alert">
				<?php echo wp_kses( ddwcsub_icon( 'alert', 20 ), $ddwcsub_kses ); ?>
				<div>
					<p><strong><?php esc_html_e( 'Your last payment did not go through.', 'devdiggers-subscriptions-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Pay now, or choose another card below, to keep your deliveries coming.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
					<a class="ddwcsub-btn" href="<?php echo esc_url( $ddwcsub_unpaid->get_checkout_payment_url() ); ?>">
						<?php
						/* translators: %s: amount */
						echo esc_html( sprintf( __( 'Pay %s now', 'devdiggers-subscriptions-for-woocommerce' ), wp_strip_all_tags( wc_price( $ddwcsub_unpaid->get_total(), $ddwcsub_currency ) ) ) );
						?>
					</a>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $subscription->has_status( 'pending_cancel' ) ) : ?>
			<form method="post" class="ddwcsub-alert ddwcsub-alert-info">
				<?php echo wp_kses( ddwcsub_icon( 'info', 20 ), $ddwcsub_kses ); ?>
				<div>
					<p><?php esc_html_e( 'Your subscription is canceled and will not renew. Changed your mind?', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
					<?php Front::form_fields( $subscription, $channel, 'reactivate' ); ?>
					<button type="submit" class="ddwcsub-btn"><?php esc_html_e( 'Keep my subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
				</div>
			</form>
		<?php endif; ?>

		<?php if ( $ddwcsub_can( 'resubscribe' ) ) : ?>
			<form method="post" class="ddwcsub-alert ddwcsub-alert-info">
				<?php echo wp_kses( ddwcsub_icon( 'repeat', 20 ), $ddwcsub_kses ); ?>
				<div>
					<p><?php esc_html_e( 'This subscription has ended. Start it again with the same products and schedule, without a sign-up fee.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
					<?php Front::form_fields( $subscription, $channel, 'resubscribe' ); ?>
					<button type="submit" class="ddwcsub-btn"><?php esc_html_e( 'Subscribe again', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
				</div>
			</form>
		<?php endif; ?>

		<?php if ( $ddwcsub_can( 'resume' ) ) : ?>
			<div class="ddwcsub-manage" aria-labelledby="ddwcsub-manage">
				<h3 id="ddwcsub-manage" class="ddwcsub-eyebrow"><?php esc_html_e( 'Manage your next delivery', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3>
				<div class="ddwcsub-chips">
					<form method="post">
						<?php Front::form_fields( $subscription, $channel, 'resume' ); ?>
						<button type="submit" class="ddwcsub-chip ddwcsub-chip-primary"><?php echo wp_kses( ddwcsub_icon( 'play', 16 ), $ddwcsub_kses ); ?><?php esc_html_e( 'Resume now', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
					</form>
				</div>
			</div>
		<?php endif; ?>
	</section>

	<section class="ddwcsub-card" aria-labelledby="ddwcsub-items">
		<h3 id="ddwcsub-items"><?php esc_html_e( 'What you get', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3>
		<ul class="ddwcsub-items">
			<?php foreach ( $ddwcsub_lines as $ddwcsub_item ) : ?>
				<li class="ddwcsub-item">
					<?php echo wp_kses_post( $ddwcsub_thumb( $ddwcsub_item ) ); ?>
					<div class="ddwcsub-item-main">
						<p class="ddwcsub-item-name"><?php echo esc_html( $ddwcsub_item['name'] ); ?></p>
						<p class="ddwcsub-item-meta">
							<?php
							$ddwcsub_bits = [];

							foreach ( ddwcsub_item_meta_for_display( $ddwcsub_item ) as $ddwcsub_mk => $ddwcsub_mv ) {
								$ddwcsub_bits[] = $ddwcsub_mk . ': ' . $ddwcsub_mv;
							}

							/* translators: 1: quantity, 2: unit price */
							array_unshift( $ddwcsub_bits, sprintf( __( '%1$s × %2$s', 'devdiggers-subscriptions-for-woocommerce' ), wc_stock_amount( $ddwcsub_item['quantity'] ), wp_strip_all_tags( wc_price( $ddwcsub_item['price'], $ddwcsub_currency ) ) ) );
							echo esc_html( implode( ' · ', $ddwcsub_bits ) );
							?>
						</p>
					</div>
					<span class="ddwcsub-item-price"><?php echo wp_kses_post( wc_price( $ddwcsub_item['price'] * $ddwcsub_item['quantity'], $ddwcsub_currency ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<dl class="ddwcsub-summary">
			<div><dt><?php esc_html_e( 'Every renewal', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo wp_kses_post( $subscription->get_price_string() ); ?></dd></div>
			<?php if ( $ddwcsub_tax_note ) : ?>
				<p class="ddwcsub-muted"><?php
					// The renewal amount above already holds the shipping lines a renewal repeats.
					$ddwcsub_shipped = array_filter( $subscription->get_items( 'shipping' ), function ( $line ) { return (float) $line['price'] > 0; } );
					echo esc_html( $ddwcsub_shipped ? __( 'Shipping included, before tax; your order shows the final amount.', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'Prices before tax; your order shows the final amount.', 'devdiggers-subscriptions-for-woocommerce' ) );
					?></p>
			<?php endif; ?>
		</dl>
	</section>

	<div class="ddwcsub-split">
		<?php if ( $ddwcsub_can( 'address' ) ) : ?>
			<?php
			$ddwcsub_address   = $subscription->get_address( 'shipping' );
			$ddwcsub_formatted = WC()->countries->get_formatted_address( $ddwcsub_address );
			if ( '' === trim( wp_strip_all_tags( $ddwcsub_formatted ) ) ) {
				// ponytail: no shipping on the order (store without shipping), so the form starts from the billing address.
				$ddwcsub_address = $subscription->get_address( 'billing' );
			}
			?>
			<section class="ddwcsub-card" aria-labelledby="ddwcsub-address">
				<h3 id="ddwcsub-address"><?php esc_html_e( 'Delivery address', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3>
				<?php if ( '' === trim( wp_strip_all_tags( $ddwcsub_formatted ) ) ) : ?>
					<p class="ddwcsub-muted"><?php esc_html_e( 'No delivery address yet.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
				<?php else : ?>
					<address class="ddwcsub-address"><?php echo wp_kses_post( $ddwcsub_formatted ); ?></address>
				<?php endif; ?>
				<details class="ddwcsub-inline-pop">
					<summary class="ddwcsub-text-btn"><?php esc_html_e( 'Change address', 'devdiggers-subscriptions-for-woocommerce' ); ?></summary>
					<form method="post" class="ddwcsub-address-form">
						<?php Front::form_fields( $subscription, $channel, 'address' ); ?>
						<input type="hidden" name="ddwcsub_type" value="shipping" />
						<?php
						$ddwcsub_fields = [
							'first_name' => [ __( 'First name', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping given-name' ],
							'last_name'  => [ __( 'Last name', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping family-name' ],
							'address_1'  => [ __( 'Street address', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping address-line1' ],
							'address_2'  => [ __( 'Apartment, suite (optional)', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping address-line2' ],
							'city'       => [ __( 'City', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping address-level2' ],
							'state'      => [ __( 'State / County', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping address-level1' ],
							'postcode'   => [ __( 'Postcode / ZIP', 'devdiggers-subscriptions-for-woocommerce' ), 'shipping postal-code' ],
						];
						?>
						<?php foreach ( $ddwcsub_fields as $ddwcsub_field => $ddwcsub_f ) : ?>
							<p class="ddwcsub-field"><label for="ddwcsub-a-<?php echo esc_attr( $ddwcsub_field ); ?>"><?php echo esc_html( $ddwcsub_f[0] ); ?></label><input id="ddwcsub-a-<?php echo esc_attr( $ddwcsub_field ); ?>" type="text" name="ddwcsub_address[<?php echo esc_attr( $ddwcsub_field ); ?>]" value="<?php echo esc_attr( isset( $ddwcsub_address[ $ddwcsub_field ] ) ? $ddwcsub_address[ $ddwcsub_field ] : '' ); ?>" autocomplete="<?php echo esc_attr( $ddwcsub_f[1] ); ?>" /></p>
						<?php endforeach; ?>
						<p class="ddwcsub-field">
							<label for="ddwcsub-a-country"><?php esc_html_e( 'Country', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
							<select id="ddwcsub-a-country" name="ddwcsub_address[country]" autocomplete="shipping country">
								<?php foreach ( WC()->countries->get_shipping_countries() as $ddwcsub_code => $ddwcsub_cname ) : ?>
									<option value="<?php echo esc_attr( $ddwcsub_code ); ?>" <?php selected( isset( $ddwcsub_address['country'] ) ? $ddwcsub_address['country'] : '', $ddwcsub_code ); ?>><?php echo esc_html( $ddwcsub_cname ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<button type="submit" class="ddwcsub-btn"><?php esc_html_e( 'Save address', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
					</form>
				</details>
			</section>
		<?php endif; ?>

		<?php if ( true === $ddwcsub_actions->can( $subscription, 'payment_method' ) || $subscription->has_status( [ 'past_due', 'on_hold' ] ) ) : ?>
			<section class="ddwcsub-card" id="ddwcsub-payment" aria-labelledby="ddwcsub-payment-title">
				<h3 id="ddwcsub-payment-title"><?php esc_html_e( 'Payment', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3>
				<p class="ddwcsub-method"><?php echo wp_kses( ddwcsub_icon( 'card', 18 ), $ddwcsub_kses ); ?><span><?php echo esc_html( $ddwcsub_method ? $ddwcsub_method_main : __( 'Pay by link: we email you before each renewal.', 'devdiggers-subscriptions-for-woocommerce' ) ); ?><?php echo $ddwcsub_method && $ddwcsub_method_detail ? ' <small class="ddwcsub-muted">' . esc_html( $ddwcsub_method_detail ) . '</small>' : ''; ?></span></p>

				<div class="ddwcsub-payment-actions">
					<?php if ( $ddwcsub_saved ) : ?>
						<details class="ddwcsub-inline-pop">
							<summary class="ddwcsub-text-btn"><?php esc_html_e( 'Use another saved card', 'devdiggers-subscriptions-for-woocommerce' ); ?></summary>
							<form method="post" class="ddwcsub-panel">
								<?php Front::form_fields( $subscription, $channel, 'payment_method' ); ?>
								<label for="ddwcsub-token"><?php esc_html_e( 'Card', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
								<select id="ddwcsub-token" name="ddwcsub_token_id">
									<?php foreach ( $ddwcsub_saved as $ddwcsub_tid => $ddwcsub_tlabel ) : ?>
										<option value="<?php echo esc_attr( $ddwcsub_tid ); ?>"><?php echo esc_html( $ddwcsub_tlabel ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="submit" class="ddwcsub-btn"><?php esc_html_e( 'Use this card', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
							</form>
						</details>
					<?php endif; ?>
					<form method="post">
						<?php Front::form_fields( $subscription, $channel, 'add_card' ); ?>
						<button type="submit" class="ddwcsub-text-btn"><?php esc_html_e( 'Add a new card', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
					</form>
				</div>
			</section>
		<?php endif; ?>
	</div>

	<?php $ddwcsub_orders = ddwcsub_subscriptions()->get_related_orders( $subscription->get_id(), 24 ); ?>
	<?php if ( $ddwcsub_orders ) : ?>
		<section class="ddwcsub-card" aria-labelledby="ddwcsub-orders">
			<h3 id="ddwcsub-orders"><?php esc_html_e( 'Orders', 'devdiggers-subscriptions-for-woocommerce' ); ?></h3>
			<ul class="ddwcsub-orders">
				<?php foreach ( array_slice( $ddwcsub_orders, 0, 24 ) as $ddwcsub_n => $ddwcsub_order ) : ?>
					<li class="<?php echo $ddwcsub_n >= 5 ? 'is-more' : ''; ?>">
						<span class="ddwcsub-order-no">
							<?php if ( 'account' === $channel ) : ?>
								<a href="<?php echo esc_url( $ddwcsub_order->get_view_order_url() ); ?>">#<?php echo esc_html( $ddwcsub_order->get_order_number() ); ?></a>
							<?php else : ?>
								#<?php echo esc_html( $ddwcsub_order->get_order_number() ); ?>
							<?php endif; ?>
						</span>
						<span class="ddwcsub-muted"><?php echo esc_html( $ddwcsub_order->get_date_created() ? wc_format_datetime( $ddwcsub_order->get_date_created() ) : '' ); ?></span>
						<span class="ddwcsub-order-status"><?php echo esc_html( wc_get_order_status_name( $ddwcsub_order->get_status() ) ); ?></span>
						<span class="ddwcsub-order-total"><?php echo wp_kses_post( $ddwcsub_order->get_formatted_order_total() ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( count( $ddwcsub_orders ) > 5 ) : ?>
				<button type="button" class="ddwcsub-text-btn ddwcsub-orders-more" hidden>
					<?php
					/* translators: %d: number of orders */
					echo esc_html( sprintf( __( 'Show all %d orders', 'devdiggers-subscriptions-for-woocommerce' ), min( 24, count( $ddwcsub_orders ) ) ) );
					?>
				</button>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php
	/**
	 * Fires after the subscription details, before the cancel links (e.g. license keys, delivery notes).
	 *
	 * @param \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription Subscription.
	 * @param string                                                     $channel account.
	 */
	do_action( 'ddwcsub_after_subscription_details', $subscription, $channel );
	?>

	<footer class="ddwcsub-view-footer">
		<?php if ( $subscription->has_status( [ 'pending', 'active', 'past_due', 'on_hold', 'paused' ] ) ) : ?>
			<a class="ddwcsub-cancel-link" href="<?php echo esc_url( add_query_arg( [ 'ddwcsub-view' => 'cancel', 'ddwcsub-view-nonce' => wp_create_nonce( 'ddwcsub_view_' . $subscription->get_id() ) ], $self_url ) ); ?>"><?php esc_html_e( 'Cancel subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
		<?php endif; ?>
		<?php if ( ddwcsub_withdrawal_open( $subscription ) ) : ?>
			<a class="ddwcsub-cancel-link" href="<?php echo esc_url( add_query_arg( [ 'ddwcsub-view' => 'withdraw', 'ddwcsub-view-nonce' => wp_create_nonce( 'ddwcsub_view_' . $subscription->get_id() ) ], $self_url ) ); ?>"><?php esc_html_e( 'Withdraw from contract here', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</footer>
</div>
