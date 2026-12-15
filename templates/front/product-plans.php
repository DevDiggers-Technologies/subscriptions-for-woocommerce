<?php
/**
 * Purchase options on the product page (inside the add-to-cart form): one-time and the subscription plan.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \WC_Product $product
 * @var array       $plan Normalized plan.
 * @var string      $mode subscription|optional
 * @var string      $default subscribe|one_time
 * @var array       $labels
 */

use DDWCSubscriptions\Helper\Checkout\DDWCSUB_Cart_Helper;
use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;

defined( 'ABSPATH' ) || exit();

$ddwcsub_save  = DDWCSUB_Plan_Helper::get_savings_label( $product, $plan );
$ddwcsub_label = ddwcsub_price_period( $plan['period'], $plan['interval'] );
// With nothing to save, "Subscribe & save" would promise a discount that is not there.
$ddwcsub_title = $ddwcsub_save || __( 'Subscribe & save', 'devdiggers-subscriptions-for-woocommerce' ) !== $labels['subscribe'] ? $labels['subscribe'] : __( 'Subscribe', 'devdiggers-subscriptions-for-woocommerce' );
// The price line already names the frequency: keep only the extras (trial, fee, length). Free shipping gets a badge.
$ddwcsub_meta = array_values( array_diff( array_slice( explode( ' · ', DDWCSUB_Plan_Helper::describe( $plan ) ), 1 ), [ __( 'free shipping', 'devdiggers-subscriptions-for-woocommerce' ) ] ) );
if ( $plan['min_qty'] ) {
	/* translators: %d: minimum quantity */
	$ddwcsub_meta[] = sprintf( __( 'min. %d items per delivery', 'devdiggers-subscriptions-for-woocommerce' ), $plan['min_qty'] );
}
$ddwcsub_meta[] = __( 'Cancel anytime', 'devdiggers-subscriptions-for-woocommerce' );
$ddwcsub_today  = DDWCSUB_Cart_Helper::first_payment_price( $product, $plan, (float) $product->get_price( 'edit' ) );
$ddwcsub_each   = DDWCSUB_Plan_Helper::get_price( $product, $plan );
$ddwcsub_data   = [
	'discount_type' => $plan['discount_type'],
	'discount'      => $plan['discount'],
	'min_qty'       => $plan['min_qty'],
];
?>
<div class="ddwcsub-ui ddwcsub-plans" data-plan="<?php echo esc_attr( wp_json_encode( $ddwcsub_data ) ); ?>" data-price="<?php echo esc_attr( wc_get_price_to_display( $product ) ); ?>">
	<fieldset class="ddwcsub-plans-options">
		<legend class="screen-reader-text"><?php esc_html_e( 'Purchase options', 'devdiggers-subscriptions-for-woocommerce' ); ?></legend>

		<?php if ( 'subscription' !== $mode ) : ?>
			<label class="ddwcsub-plan-option">
				<input type="radio" name="ddwcsub_plan" value="one_time" <?php checked( 'one_time', $default ); ?> />
				<span class="ddwcsub-plan-body">
					<span class="ddwcsub-plan-title"><?php echo esc_html( $labels['one_time'] ); ?></span>
					<span class="ddwcsub-plan-price" data-ddwcsub-price="base"><?php echo wp_kses_post( wc_price( wc_get_price_to_display( $product ) ) ); ?></span>
				</span>
			</label>
		<?php endif; ?>

		<label class="ddwcsub-plan-option">
			<input type="radio" name="ddwcsub_plan" value="subscribe" <?php checked( 'subscribe', $default ); ?> />
			<span class="ddwcsub-plan-body">
				<span class="ddwcsub-plan-title">
					<?php echo esc_html( $ddwcsub_title ); ?>
					<?php if ( $ddwcsub_save ) : ?>
						<span class="ddwcsub-badge"><?php echo esc_html( $ddwcsub_save ); ?></span>
					<?php endif; ?>
					<?php if ( $plan['free_shipping'] ) : ?>
						<span class="ddwcsub-badge ddwcsub-badge-ship"><?php esc_html_e( 'Free shipping', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</span>
				<span class="ddwcsub-plan-price" data-ddwcsub-price="plan">
					<?php echo wp_kses_post( wc_price( wc_get_price_to_display( $product, [ 'price' => $ddwcsub_each ] ) ) ); ?>
					<small><?php echo esc_html( $ddwcsub_label ); ?></small>
				</span>
				<?php if ( ! $product->is_type( 'variable' ) && abs( $ddwcsub_today - $ddwcsub_each ) > 0.001 ) : ?>
					<span class="ddwcsub-plan-today">
						<?php
						/* translators: %s: amount due today */
						echo wp_kses_post( sprintf( __( 'Due today: %s', 'devdiggers-subscriptions-for-woocommerce' ), '<strong>' . wc_price( wc_get_price_to_display( $product, [ 'price' => $ddwcsub_today ] ) ) . '</strong>' ) );
						?>
					</span>
				<?php endif; ?>
				<span class="ddwcsub-plan-meta"><?php echo esc_html( implode( ' · ', $ddwcsub_meta ) ); ?></span>
			</span>
		</label>
	</fieldset>

</div>
