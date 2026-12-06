<?php
/**
 * Own subscription plan of a variation (shown when "Own subscription plan" is ticked).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var int        $loop Variation index.
 * @var bool       $override Whether the variation has its own plan.
 * @var array|null $plan Stored plan.
 */

use DDWCSubscriptions\Includes\Admin\DDWCSUB_Product_Hooks;

defined( 'ABSPATH' ) || exit();
?>
<div class="ddwcsub-variation-plans form-row form-row-full"<?php echo $override ? '' : ' style="display:none;"'; ?>>
	<strong><?php esc_html_e( 'Subscription plan', 'devdiggers-subscriptions-for-woocommerce' ); ?></strong>
	<p class="description"><?php esc_html_e( 'This variation is sold on this plan instead of the plan in the Subscription tab. Leave "Every" empty to stop selling it as a subscription.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
	<?php DDWCSUB_Product_Hooks::render_plan( 'ddwcsub_variation_plan[' . absint( $loop ) . ']', $plan ); ?>
</div>
