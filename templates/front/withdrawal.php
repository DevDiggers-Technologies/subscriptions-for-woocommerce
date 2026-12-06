<?php
/**
 * EU withdrawal: the "Confirm withdrawal" step (Directive 2023/2673 Art. 11a). A signed-in customer is
 * not asked to identify again.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription $subscription
 * @var string $channel
 * @var string $self_url
 */

use DDWCSubscriptions\Includes\Front\DDWCSUB_Front_Functions as Front;

defined( 'ABSPATH' ) || exit();
?>
<div class="ddwcsub-ui ddwcsub-withdraw">
	<a class="ddwcsub-back" href="<?php echo esc_url( $self_url ); ?>"><?php echo wp_kses( ddwcsub_icon( 'chevron-left', 16 ), ddwcsub_kses_icon() ); ?><?php esc_html_e( 'Back to my subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
	<section class="ddwcsub-card" aria-labelledby="ddwcsub-withdraw-title">
		<h2 id="ddwcsub-withdraw-title"><?php esc_html_e( 'Withdraw from contract', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<dl class="ddwcsub-facts">
			<div><dt><?php esc_html_e( 'Contract', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( ddwcsub_number( $subscription->get_id() ) . ' · ' . $subscription->get_title() ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Concluded on', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( ddwcsub_format_date( $subscription->get( 'start_gmt' ) ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Name', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $subscription->get_customer_name() ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Confirmation goes to', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $subscription->get_email() ); ?></dd></div>
		</dl>
		<p><?php esc_html_e( 'I hereby withdraw from the contract for this subscription. It ends now and nothing more is charged. The store refunds the payments made under it within 14 days, as the law requires.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
		<form method="post">
			<?php Front::form_fields( $subscription, $channel, 'withdraw' ); ?>
			<button type="submit" class="ddwcsub-btn ddwcsub-btn-danger"><?php esc_html_e( 'Confirm withdrawal', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
		</form>
	</section>
</div>
