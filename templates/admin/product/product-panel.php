<?php
/**
 * Subscription tab of the product data box.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \WC_Product $product
 * @var array|null  $plan
 */

use DDWCSubscriptions\Includes\Admin\DDWCSUB_Product_Hooks;

defined( 'ABSPATH' ) || exit();

$ddwcsub_enabled = 'yes' === $product->get_meta( '_ddwcsub_enabled' );
?>
<div id="ddwcsub_product_data" class="panel woocommerce_options_panel hidden ddwcsub-product-panel">
	<div class="options_group">
		<?php
		woocommerce_wp_checkbox(
			[
				'id'          => 'ddwcsub_enabled',
				'label'       => esc_html__( 'Sell as a subscription', 'devdiggers-subscriptions-for-woocommerce' ),
				'value'       => $ddwcsub_enabled ? 'yes' : 'no',
				'cbvalue'     => 'yes',
				'description' => esc_html__( 'Customers can buy this product on the plan below and are charged automatically on every renewal.', 'devdiggers-subscriptions-for-woocommerce' ),
			]
		);
		?>

		<div class="ddwcsub-show-if-enabled">
			<?php
			woocommerce_wp_select(
				[
					'id'          => 'ddwcsub_mode',
					'label'       => esc_html__( 'Mode', 'devdiggers-subscriptions-for-woocommerce' ),
					'value'       => 'subscription' === $product->get_meta( '_ddwcsub_mode' ) ? 'subscription' : 'optional',
					'options'     => [
						'optional'     => esc_html__( 'Subscribe & save option', 'devdiggers-subscriptions-for-woocommerce' ),
						'subscription' => esc_html__( 'Subscription only', 'devdiggers-subscriptions-for-woocommerce' ),
					],
					'description' => esc_html__( 'Subscribe & save shows the plan next to a one-time purchase. Subscription only removes the one-time purchase.', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
			?>
		</div>

	</div>

	<div class="options_group ddwcsub-show-if-enabled">
		<div class="form-field ddwcsub-plans-field">
			<h4 class="ddwcsub-panel-heading"><?php esc_html_e( 'Plan', 'devdiggers-subscriptions-for-woocommerce' ); ?></h4>
			<p class="description"><?php esc_html_e( 'How often the customer is charged and shipped, with an optional subscriber discount, free trial and sign-up fee.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
			<?php DDWCSUB_Product_Hooks::render_plan( 'ddwcsub_plan', $plan ); ?>
		</div>
	</div>
	<div class="options_group ddwcsub-show-if-enabled">
		<?php
		woocommerce_wp_select(
			[
				'id'          => 'ddwcsub_shipping',
				'label'       => esc_html__( 'Shipping on renewals', 'devdiggers-subscriptions-for-woocommerce' ),
				'value'       => (string) $product->get_meta( '_ddwcsub_shipping' ),
				'options'     => [ '' => esc_html__( 'Store default', 'devdiggers-subscriptions-for-woocommerce' ) ] + \DDWCSubscriptions\Templates\Admin\Configuration\DDWCSUB_Configuration_Template::shipping_modes(),
				'desc_tip'    => true,
				'description' => esc_html__( 'For physical products. "First order only" suits a starter kit with refills sent another way; "free" still ships each renewal.', 'devdiggers-subscriptions-for-woocommerce' ),
			]
		);
		woocommerce_wp_checkbox(
			[
				'id'          => 'ddwcsub_limit_one',
				'label'       => esc_html__( 'One per customer', 'devdiggers-subscriptions-for-woocommerce' ),
				'value'       => $product->get_meta( '_ddwcsub_limit_one' ),
				'cbvalue'     => 'yes',
				'description' => esc_html__( 'A customer with a running subscription to this product cannot buy a second one.', 'devdiggers-subscriptions-for-woocommerce' ),
			]
		);
		?>
	</div>

	<div class="options_group ddwcsub-show-if-enabled ddwcsub-pro-product-features">
		<p class="form-field ddfw-upgrade-to-pro-tag-wrapper">
			<label><?php esc_html_e( 'More with Pro', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
			<?php echo wp_kses_post( ddfw_get_pro_tag() ); ?>
			<span class="description">
				<?php esc_html_e( 'Up to 12 plans per product (weekly, monthly, quarterly…), a reusable plan library, store-wide subscribe & save, prepaid plans, synced renewal dates, gift subscriptions and build-a-box.', 'devdiggers-subscriptions-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( ddwcsub_get_pro_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			</span>
		</p>
	</div>
</div>
