<?php
/**
 * Plan fields, shared by the Subscription tab and variations.
 *
 * One card: how often and the price (discount), with a one-line summary of the extras; "Trial, fee and more" opens
 * trial, sign-up fee, length, minimum quantity and free shipping in a grid under it. The card wraps, so it fits a variation panel as well as the tab.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var string     $name Field name prefix (ddwcsub_plan, ddwcsub_variation_plan[3]).
 * @var array|null $plan Stored plan, null for none (the card then shows the defaults: every 1 month, no discount).
 */

use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;

defined( 'ABSPATH' ) || exit();

$ddwcsub_periods  = ddwcsub_get_periods();
$ddwcsub_currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
$ddwcsub_field    = function ( $key ) use ( $name ) {
	return $name . '[' . $key . ']';
};
$ddwcsub_uid      = 'ddwcsub-plan-' . substr( md5( $name ), 0, 8 );
$ddwcsub_plan     = DDWCSUB_Plan_Helper::normalize( $plan ? $plan : [] );
$ddwcsub_extras   = array_slice( explode( ' · ', DDWCSUB_Plan_Helper::describe( $ddwcsub_plan ) ), 1 );

if ( $ddwcsub_plan['min_qty'] ) {
	/* translators: %d: minimum quantity */
	$ddwcsub_extras[] = sprintf( __( 'min. %d items', 'devdiggers-subscriptions-for-woocommerce' ), $ddwcsub_plan['min_qty'] );
}
?>
<div class="ddwcsub-plan-editor">
	<div class="ddwcsub-plan-row">
		<div class="ddwcsub-plan-main">

			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-interval' ); ?>"><?php esc_html_e( 'Every', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-pair">
					<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-interval' ); ?>" class="ddwcsub-plan-num" min="1" max="365" step="1" name="<?php echo esc_attr( $ddwcsub_field( 'interval' ) ); ?>" value="<?php echo esc_attr( $ddwcsub_plan['interval'] ); ?>" />
					<select name="<?php echo esc_attr( $ddwcsub_field( 'period' ) ); ?>" aria-label="<?php esc_attr_e( 'Billing period', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
						<?php foreach ( $ddwcsub_periods as $ddwcsub_period => $ddwcsub_period_label ) : ?>
							<option value="<?php echo esc_attr( $ddwcsub_period ); ?>" <?php selected( $ddwcsub_plan['period'], $ddwcsub_period ); ?>><?php echo esc_html( $ddwcsub_period_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
			</div>

			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-discount' ); ?>"><?php esc_html_e( 'Subscription price', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-pair">
					<select name="<?php echo esc_attr( $ddwcsub_field( 'discount_type' ) ); ?>" class="ddwcsub-plan-discount-type" aria-label="<?php esc_attr_e( 'Discount type', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
						<option value="percent" <?php selected( $ddwcsub_plan['discount_type'], 'percent' ); ?>><?php esc_html_e( '% off', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
						<option value="fixed" <?php selected( $ddwcsub_plan['discount_type'], 'fixed' ); ?>><?php esc_html_e( 'Amount off', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
						<option value="price" <?php selected( $ddwcsub_plan['discount_type'], 'price' ); ?>><?php esc_html_e( 'Set price', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
					</select>
					<span class="ddwcsub-plan-affix">
						<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-discount' ); ?>" class="ddwcsub-plan-num" min="0" step="any" name="<?php echo esc_attr( $ddwcsub_field( 'discount' ) ); ?>" value="<?php echo esc_attr( wc_format_localized_decimal( $ddwcsub_plan['discount'] ) ); ?>" />
						<span class="ddwcsub-plan-unit" data-percent="%" data-money="<?php echo esc_attr( $ddwcsub_currency ); ?>"><?php echo esc_html( 'percent' === $ddwcsub_plan['discount_type'] ? '%' : $ddwcsub_currency ); ?></span>
					</span>
				</span>
			</div>

		</div>

		<div class="ddwcsub-plan-summary">
			<button type="button" class="ddwcsub-plan-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $ddwcsub_uid . '-extras' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>
				<?php esc_html_e( 'Trial, fee and more', 'devdiggers-subscriptions-for-woocommerce' ); ?>
			</button>
			<span class="ddwcsub-plan-summary-text"><?php echo esc_html( $ddwcsub_extras ? implode( ' · ', $ddwcsub_extras ) : __( 'No trial, fee or limits', 'devdiggers-subscriptions-for-woocommerce' ) ); ?></span>
		</div>

		<div class="ddwcsub-plan-extras" id="<?php echo esc_attr( $ddwcsub_uid . '-extras' ); ?>" hidden>
			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-trial' ); ?>"><?php esc_html_e( 'Free trial', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-pair">
					<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-trial' ); ?>" class="ddwcsub-plan-num" min="0" step="1" name="<?php echo esc_attr( $ddwcsub_field( 'trial_length' ) ); ?>" value="<?php echo esc_attr( $ddwcsub_plan['trial_length'] ); ?>" />
					<select name="<?php echo esc_attr( $ddwcsub_field( 'trial_period' ) ); ?>" aria-label="<?php esc_attr_e( 'Free trial unit', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
						<?php foreach ( $ddwcsub_periods as $ddwcsub_period => $ddwcsub_period_label ) : ?>
							<option value="<?php echo esc_attr( $ddwcsub_period ); ?>" <?php selected( $ddwcsub_plan['trial_period'], $ddwcsub_period ); ?>><?php echo esc_html( $ddwcsub_period_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
				<small><?php esc_html_e( 'Free before the first charge. 0 = no trial.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
			</div>
			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-fee' ); ?>"><?php esc_html_e( 'Sign-up fee', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-affix ddwcsub-plan-affix-before">
					<span class="ddwcsub-plan-unit"><?php echo esc_html( $ddwcsub_currency ); ?></span>
					<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-fee' ); ?>" class="ddwcsub-plan-num" min="0" step="any" name="<?php echo esc_attr( $ddwcsub_field( 'signup_fee' ) ); ?>" value="<?php echo esc_attr( wc_format_localized_decimal( $ddwcsub_plan['signup_fee'] ) ); ?>" />
				</span>
				<small><?php esc_html_e( 'Added to the first payment only.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
			</div>
			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-length' ); ?>"><?php esc_html_e( 'Ends after', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-affix">
					<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-length' ); ?>" class="ddwcsub-plan-num" min="0" step="1" name="<?php echo esc_attr( $ddwcsub_field( 'length' ) ); ?>" value="<?php echo esc_attr( $ddwcsub_plan['length'] ); ?>" />
					<span class="ddwcsub-plan-unit"><?php esc_html_e( 'renewals', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
				</span>
				<small><?php esc_html_e( 'After the first payment; 11 = 12 payments. 0 = until canceled.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
			</div>
			<div class="ddwcsub-plan-field">
				<label for="<?php echo esc_attr( $ddwcsub_uid . '-min' ); ?>"><?php esc_html_e( 'Minimum quantity', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<span class="ddwcsub-plan-affix">
					<input type="number" id="<?php echo esc_attr( $ddwcsub_uid . '-min' ); ?>" class="ddwcsub-plan-num" min="0" max="999" step="1" name="<?php echo esc_attr( $ddwcsub_field( 'min_qty' ) ); ?>" value="<?php echo esc_attr( $ddwcsub_plan['min_qty'] ); ?>" />
					<span class="ddwcsub-plan-unit"><?php esc_html_e( 'items', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
				</span>
				<small><?php esc_html_e( 'Per delivery, any mix of products on this schedule. 0 = no minimum.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
			</div>
			<div class="ddwcsub-plan-field">
				<span class="ddwcsub-plan-label"><?php esc_html_e( 'Shipping', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
				<span class="ddwcsub-plan-check">
					<label><input type="checkbox" name="<?php echo esc_attr( $ddwcsub_field( 'free_shipping' ) ); ?>" value="1" <?php checked( $ddwcsub_plan['free_shipping'], 1 ); ?> /> <?php esc_html_e( 'Free shipping', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				</span>
				<small><?php esc_html_e( 'On the first order and every renewal.', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
			</div>
		</div>
	</div>

</div>
