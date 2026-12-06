<?php
/**
 * Recurring totals rows (classic cart and checkout tables).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var array $totals
 */

defined( 'ABSPATH' ) || exit();
?>
<tr class="ddwcsub-recurring-totals">
	<th><?php esc_html_e( 'Recurring total', 'devdiggers-subscriptions-for-woocommerce' ); ?></th>
	<td data-title="<?php esc_attr_e( 'Recurring total', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
		<?php foreach ( $totals as $ddwcsub_total ) : ?>
			<div class="ddwcsub-recurring-row">
				<strong><?php echo wp_kses_post( $ddwcsub_total['label'] ); ?></strong>
				<?php if ( ! empty( $ddwcsub_total['shipping_amount'] ) ) : ?>
					<small>
						<?php
						/* translators: %s: shipping amount */
						echo wp_kses_post( sprintf( __( 'incl. %s shipping', 'devdiggers-subscriptions-for-woocommerce' ), wc_price( $ddwcsub_total['shipping_amount'] ) ) );
						?>
					</small>
				<?php endif; ?>
				<?php if ( wc_tax_enabled() && ! wc_prices_include_tax() ) : ?>
					<small><?php esc_html_e( '+ tax', 'devdiggers-subscriptions-for-woocommerce' ); ?></small>
				<?php endif; ?>
				<br /><small>
					<?php
					$ddwcsub_date = ddwcsub_format_date( $ddwcsub_total['first_renewal'] );

					if ( ! empty( $ddwcsub_total['trial'] ) ) {
						/* translators: %s: date the trial ends and the first charge is taken */
						echo esc_html( sprintf( __( 'First payment: %s', 'devdiggers-subscriptions-for-woocommerce' ), $ddwcsub_date ) );
					} else {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'First renewal: %s', 'devdiggers-subscriptions-for-woocommerce' ), $ddwcsub_date ) );
					}
					?>
				</small>
				<?php if ( ! empty( $ddwcsub_total['coupon_note'] ) ) : ?>
					<br /><small class="ddwcsub-recurring-coupon"><?php echo esc_html( $ddwcsub_total['coupon_note'] ); ?></small>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</td>
</tr>
