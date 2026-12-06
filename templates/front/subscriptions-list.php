<?php
/**
 * A customer's subscriptions in My Account: what needs attention first, then the running
 * ones, then past subscriptions folded away.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription[] $subscriptions
 * @var string   $channel
 * @var callable $view_url
 */

use DDWCSubscriptions\Helper\Renewal\DDWCSUB_Renewal_Helper;

defined( 'ABSPATH' ) || exit();

$ddwcsub_groups = [
	'attention' => [],
	'running'   => [],
	'past'      => [],
];

foreach ( $subscriptions as $ddwcsub_sub ) {
	$ddwcsub_pay = '';

	if ( $ddwcsub_sub->has_status( [ 'past_due', 'on_hold' ] ) ) {
		$ddwcsub_open  = ( new DDWCSUB_Renewal_Helper() )->get_open( $ddwcsub_sub->get_id() );
		$ddwcsub_order = $ddwcsub_open && $ddwcsub_open[0]['order_id'] ? wc_get_order( $ddwcsub_open[0]['order_id'] ) : false;
		$ddwcsub_pay   = $ddwcsub_order && ! $ddwcsub_order->is_paid() ? $ddwcsub_order->get_checkout_payment_url() : '';
	} elseif ( $ddwcsub_sub->has_status( 'pending' ) && $ddwcsub_sub->get( 'parent_order_id' ) ) {
		$ddwcsub_order = wc_get_order( $ddwcsub_sub->get( 'parent_order_id' ) );
		$ddwcsub_pay   = $ddwcsub_order && $ddwcsub_order->needs_payment() ? $ddwcsub_order->get_checkout_payment_url() : '';
	}

	if ( $ddwcsub_sub->has_status( [ 'past_due', 'on_hold' ] ) || $ddwcsub_pay ) {
		$ddwcsub_groups['attention'][] = [ $ddwcsub_sub, $ddwcsub_pay ];
	} elseif ( $ddwcsub_sub->has_status( [ 'cancelled', 'expired', 'pending' ] ) ) {
		$ddwcsub_groups['past'][] = [ $ddwcsub_sub, '' ];
	} else {
		$ddwcsub_groups['running'][] = [ $ddwcsub_sub, '' ];
	}
}

$ddwcsub_row = function ( $ddwcsub_sub, $ddwcsub_pay ) use ( $view_url ) {
	$ddwcsub_lines = $ddwcsub_sub->get_items( 'line' );
	$ddwcsub_first = $ddwcsub_lines ? $ddwcsub_lines[0] : null;
	$ddwcsub_prod  = $ddwcsub_first ? wc_get_product( $ddwcsub_first['variation_id'] ? $ddwcsub_first['variation_id'] : $ddwcsub_first['product_id'] ) : null;
	$ddwcsub_when  = '';

	if ( $ddwcsub_sub->has_status( 'paused' ) && $ddwcsub_sub->get( 'paused_until_gmt' ) ) {
		/* translators: %s: date */
		$ddwcsub_when = sprintf( __( 'paused until %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $ddwcsub_sub->get( 'paused_until_gmt' ) ) );
	} elseif ( $ddwcsub_sub->has_status( 'pending_cancel' ) && $ddwcsub_sub->get( 'end_gmt' ) ) {
		/* translators: %s: date */
		$ddwcsub_when = sprintf( __( 'ends %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $ddwcsub_sub->get( 'end_gmt' ) ) );
	} elseif ( $ddwcsub_sub->has_status( 'active' ) && $ddwcsub_sub->get( 'next_payment_gmt' ) ) {
		/* translators: %s: date */
		$ddwcsub_when = sprintf( __( 'next %s', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $ddwcsub_sub->get( 'next_payment_gmt' ) ) );
	} elseif ( $ddwcsub_sub->has_status( [ 'past_due', 'on_hold' ] ) ) {
		$ddwcsub_when = __( 'payment did not go through', 'devdiggers-subscriptions-for-woocommerce' );
	}
	?>
	<li class="ddwcsub-row<?php echo $ddwcsub_pay || $ddwcsub_sub->has_status( [ 'past_due', 'on_hold' ] ) ? ' needs-attention' : ''; ?>">
		<?php echo ddwcsub_product_thumb( $ddwcsub_prod, [ 56, 56 ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper. ?>
		<span class="ddwcsub-row-main">
			<a class="ddwcsub-row-link ddwcsub-row-title" href="<?php echo esc_url( call_user_func( $view_url, $ddwcsub_sub->get_id() ) ); ?>"><?php echo esc_html( $ddwcsub_sub->get_title() ); ?></a>
			<span class="ddwcsub-row-meta">
				<?php echo wp_kses_post( $ddwcsub_sub->get_price_string() ); ?>
				<?php echo $ddwcsub_when ? ' · ' . esc_html( $ddwcsub_when ) : ''; ?>
			</span>
		</span>
		<span class="ddwcsub-row-side">
			<?php echo wp_kses_post( ddwcsub_get_status_badge( $ddwcsub_sub->get_status() ) ); ?>
			<?php if ( $ddwcsub_pay ) : ?>
				<a class="ddwcsub-btn" href="<?php echo esc_url( $ddwcsub_pay ); ?>"><?php esc_html_e( 'Pay now', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			<?php endif; ?>
		</span>
	</li>
	<?php
};
?>
<div class="ddwcsub-ui ddwcsub-list">
	<?php if ( ! $subscriptions ) : ?>
		<div class="ddwcsub-card ddwcsub-empty">
			<?php echo wp_kses( ddwcsub_icon( 'repeat', 28 ), ddwcsub_kses_icon() ); ?>
			<p><?php esc_html_e( 'You have no subscriptions yet.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
			<a class="ddwcsub-btn ddwcsub-btn-secondary" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Browse products', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
		</div>
	<?php else : ?>
		<?php if ( $ddwcsub_groups['attention'] ) : ?>
			<section class="ddwcsub-list-group" aria-labelledby="ddwcsub-attention">
				<h2 id="ddwcsub-attention" class="ddwcsub-eyebrow"><?php esc_html_e( 'Needs your attention', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
				<ul class="ddwcsub-rows">
					<?php foreach ( $ddwcsub_groups['attention'] as $ddwcsub_entry ) : ?>
						<?php $ddwcsub_row( $ddwcsub_entry[0], $ddwcsub_entry[1] ); ?>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ( $ddwcsub_groups['running'] ) : ?>
			<section class="ddwcsub-list-group" aria-labelledby="ddwcsub-running">
				<h2 id="ddwcsub-running" class="ddwcsub-eyebrow">
					<?php
					/* translators: %d: number of subscriptions */
					echo esc_html( sprintf( _n( '%d subscription', '%d subscriptions', count( $ddwcsub_groups['running'] ), 'devdiggers-subscriptions-for-woocommerce' ), count( $ddwcsub_groups['running'] ) ) );
					?>
				</h2>
				<ul class="ddwcsub-rows">
					<?php foreach ( $ddwcsub_groups['running'] as $ddwcsub_entry ) : ?>
						<?php $ddwcsub_row( $ddwcsub_entry[0], $ddwcsub_entry[1] ); ?>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ( $ddwcsub_groups['past'] ) : ?>
			<details class="ddwcsub-past" <?php echo $ddwcsub_groups['running'] || $ddwcsub_groups['attention'] ? '' : 'open'; ?>>
				<summary>
					<?php
					/* translators: %d: number of subscriptions */
					echo esc_html( sprintf( _n( 'Past subscription (%d)', 'Past subscriptions (%d)', count( $ddwcsub_groups['past'] ), 'devdiggers-subscriptions-for-woocommerce' ), count( $ddwcsub_groups['past'] ) ) );
					?>
				</summary>
				<ul class="ddwcsub-rows">
					<?php foreach ( $ddwcsub_groups['past'] as $ddwcsub_entry ) : ?>
						<?php $ddwcsub_row( $ddwcsub_entry[0], $ddwcsub_entry[1] ); ?>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
	<?php endif; ?>
</div>
