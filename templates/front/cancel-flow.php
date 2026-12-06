<?php
/**
 * Cancel flow: one screen with an optional reason and the cancel button.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription
 * @var string     $channel
 * @var array      $config
 * @var string     $self_url
 */

use DDWCSubscriptions\Includes\Front\DDWCSUB_Front_Functions as Front;

defined( 'ABSPATH' ) || exit();

$ddwcsub_end = $subscription->get( 'next_payment_gmt' );
?>
<div class="ddwcsub-ui ddwcsub-cancel">
	<a class="ddwcsub-back" href="<?php echo esc_url( $self_url ); ?>"><?php echo wp_kses( ddwcsub_icon( 'chevron-left', 16 ), ddwcsub_kses_icon() ); ?><?php esc_html_e( 'Back to my subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>

	<section class="ddwcsub-card" aria-labelledby="ddwcsub-cancel-title">
		<h2 id="ddwcsub-cancel-title"><?php esc_html_e( 'Cancel subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<p>
			<?php
			echo esc_html(
				'immediately' !== $config['cancel_timing'] && $ddwcsub_end
					/* translators: %s: date */
					? sprintf( __( 'Your subscription stays active until %s and then ends. Nothing more is charged.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $ddwcsub_end ) )
					: __( 'Your subscription ends now. Nothing more is charged.', 'devdiggers-subscriptions-for-woocommerce' )
			);
			?>
		</p>
		<form method="post">
			<?php Front::form_fields( $subscription, $channel, 'cancel' ); ?>
			<fieldset class="ddwcsub-reasons">
				<legend><?php esc_html_e( 'Would you tell us why? (optional)', 'devdiggers-subscriptions-for-woocommerce' ); ?></legend>
				<?php foreach ( ddwcsub_get_reasons() as $ddwcsub_slug => $ddwcsub_reason ) : ?>
					<label class="ddwcsub-reason"><input type="radio" name="ddwcsub_reason" value="<?php echo esc_attr( $ddwcsub_slug ); ?>" /> <?php echo esc_html( $ddwcsub_reason['label'] ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<div class="ddwcsub-offer-actions">
				<button type="submit" class="ddwcsub-btn ddwcsub-btn-danger"><?php esc_html_e( 'Cancel subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
				<a class="ddwcsub-btn ddwcsub-btn-secondary" href="<?php echo esc_url( $self_url ); ?>"><?php esc_html_e( 'Keep my subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			</div>
		</form>
	</section>
</div>
