<?php
/**
 * Product and coupon admin fields: the Subscription product tab, per-variation plan, products list bulk edit
 * and the coupon "Applies to renewals" setting.
 *
 * Meta written here is what DDWCSUB_Plan_Helper and the order/renewal helpers read on the storefront.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

use DDWCSubscriptions\Helper\Plan\DDWCSUB_Plan_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Product_Hooks' ) ) {
	/**
	 * Product hooks class
	 */
	class DDWCSUB_Product_Hooks {
		/**
		 * Construct
		 */
		public function __construct() {
			add_filter( 'woocommerce_product_data_tabs', [ $this, 'add_tab' ] );
			add_action( 'woocommerce_product_data_panels', [ $this, 'render_panel' ] );
			add_action( 'woocommerce_process_product_meta', [ $this, 'save_product' ] );

			add_action( 'woocommerce_variation_options', [ $this, 'render_variation_override' ], 10, 3 );
			add_action( 'woocommerce_product_after_variable_attributes', [ $this, 'render_variation_plan' ], 10, 3 );
			add_action( 'woocommerce_save_product_variation', [ $this, 'save_variation' ], 10, 2 );

			add_action( 'woocommerce_product_bulk_edit_end', [ $this, 'render_bulk_edit' ] );
			add_action( 'woocommerce_product_bulk_edit_save', [ $this, 'save_bulk_edit' ] );

			add_action( 'woocommerce_coupon_options', [ $this, 'render_coupon' ], 10, 2 );
			add_action( 'woocommerce_coupon_options_save', [ $this, 'save_coupon' ] );
		}

		/**
		 * Subscription tab in the product data box.
		 *
		 * @param array $tabs Tabs.
		 * @return array
		 */
		public function add_tab( $tabs ) {
			$tabs['ddwcsub_subscription'] = [
				'label'    => esc_html__( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ),
				'target'   => 'ddwcsub_product_data',
				'class'    => [ 'show_if_simple', 'show_if_variable' ],
				'priority' => 65,
			];

			return $tabs;
		}

		/**
		 * Subscription tab panel.
		 *
		 * @return void
		 */
		public function render_panel() {
			global $product_object;

			$product = $product_object instanceof \WC_Product ? $product_object : wc_get_product( get_the_ID() );

			if ( ! $product ) {
				return;
			}

			$plan = self::stored_plan( $product->get_id() );

			include DDWCSUB_PLUGIN_FILE . 'templates/admin/product/product-panel.php';
		}

		/**
		 * Plan fields (product tab and variations).
		 *
		 * @param string     $name Field name prefix, e.g. ddwcsub_plan or ddwcsub_variation_plan[3].
		 * @param array|null $plan Stored plan.
		 * @return void
		 */
		public static function render_plan( $name, $plan ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Used by the included template.
			include DDWCSUB_PLUGIN_FILE . 'templates/admin/product/plan-fields.php';
		}

		/**
		 * Save the Subscription tab. WooCommerce verified `woocommerce_meta_nonce` before this action fires.
		 *
		 * @param int $post_id Product ID.
		 * @return void
		 */
		public function save_product( $post_id ) {
			if ( ! current_user_can( 'edit_product', $post_id ) ) {
				return;
			}

			// WooCommerce verified this nonce before the hook; checked again here so the check sits next to the reads.
			if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
				return;
			}

			$mode     = isset( $_POST['ddwcsub_mode'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_mode'] ) ) : '';
			$shipping = isset( $_POST['ddwcsub_shipping'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_shipping'] ) ) : '';
			$enabled  = ! empty( $_POST['ddwcsub_enabled'] );
			$meta     = [
				'_ddwcsub_enabled'        => $enabled ? 'yes' : 'no',
				'_ddwcsub_mode'           => 'subscription' === $mode ? 'subscription' : 'optional',
				'_ddwcsub_shipping'       => in_array( $shipping, [ 'every', 'free', 'once' ], true ) ? $shipping : '',
				'_ddwcsub_limit_one'      => empty( $_POST['ddwcsub_limit_one'] ) ? 'no' : 'yes',
			];

			foreach ( $meta as $key => $value ) {
				update_post_meta( $post_id, $key, $value );
			}

			// Turned off, the plan stays stored so turning it back on restores it.
			if ( $enabled && isset( $_POST['ddwcsub_plan'] ) ) {
				self::save_plan( $post_id, wp_unslash( $_POST['ddwcsub_plan'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_plan().
			}
		}

		/**
		 * "Own subscription plan" checkbox in the variation header.
		 *
		 * @param int      $loop Variation index.
		 * @param array    $variation_data Variation data.
		 * @param \WP_Post $variation Variation post.
		 * @return void
		 */
		public function render_variation_override( $loop, $variation_data, $variation ) {
			$override = 'yes' === get_post_meta( $variation->ID, '_ddwcsub_override', true );
			?>
			<label class="tips" data-tip="<?php esc_attr_e( 'Sell this variation on its own subscription plan instead of the plan in the Subscription tab.', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
				<?php esc_html_e( 'Own subscription plan', 'devdiggers-subscriptions-for-woocommerce' ); ?>
				<input type="checkbox" class="checkbox ddwcsub-variation-override" name="ddwcsub_variation_override[<?php echo esc_attr( $loop ); ?>]" value="yes" <?php checked( $override ); ?> />
			</label>
			<?php
		}

		/**
		 * Plan fields of a variation.
		 *
		 * @param int      $loop Variation index.
		 * @param array    $variation_data Variation data.
		 * @param \WP_Post $variation Variation post.
		 * @return void
		 */
		public function render_variation_plan( $loop, $variation_data, $variation ) {
			$override = 'yes' === get_post_meta( $variation->ID, '_ddwcsub_override', true );
			$plan     = self::stored_plan( $variation->ID );

			include DDWCSUB_PLUGIN_FILE . 'templates/admin/product/variation-fields.php';
		}

		/**
		 * Save a variation. WooCommerce checked the `save-variations` nonce before this action fires.
		 *
		 * @param int $variation_id Variation ID.
		 * @param int $loop Variation index.
		 * @return void
		 */
		public function save_variation( $variation_id, $loop ) {
			if ( ! current_user_can( 'edit_products' ) ) {
				return;
			}

			// Variations save by AJAX (save-variations) or with the product form (woocommerce_save_data); WooCommerce
			// verified the nonce before the hook, checked again here next to the reads.
			$ajax = isset( $_POST['security'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'save-variations' );
			$form = isset( $_POST['woocommerce_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' );

			if ( ! $ajax && ! $form ) {
				return;
			}

			if ( empty( $_POST['ddwcsub_variation_override'][ $loop ] ) ) {
				// Unticked: the variation follows the product again; its own plan stays stored for re-ticking.
				delete_post_meta( $variation_id, '_ddwcsub_override' );
				return;
			}

			update_post_meta( $variation_id, '_ddwcsub_override', 'yes' );

			if ( isset( $_POST['ddwcsub_variation_plan'][ $loop ] ) ) {
				self::save_plan( $variation_id, wp_unslash( $_POST['ddwcsub_variation_plan'][ $loop ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_plan().
			}
		}

		/**
		 * Products list bulk edit fields.
		 *
		 * @return void
		 */
		public function render_bulk_edit() {
			?>
			<div class="inline-edit-group ddwcsub-bulk-edit">
				<label class="alignleft">
					<span class="title"><?php esc_html_e( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
					<span class="input-text-wrap">
						<select name="ddwcsub_bulk_status">
							<option value="nochange"><?php esc_html_e( 'No change', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
							<option value="optional"><?php esc_html_e( 'Enable as subscribe & save', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
							<option value="subscription"><?php esc_html_e( 'Enable as subscription only', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
							<option value="disable"><?php esc_html_e( 'Disable', 'devdiggers-subscriptions-for-woocommerce' ); ?></option>
						</select>
					</span>
				</label>
				<label class="alignleft">
					<span class="title"><?php esc_html_e( 'Plan', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
					<span class="input-text-wrap">
						<?php esc_html_e( 'Every', 'devdiggers-subscriptions-for-woocommerce' ); ?>
						<input type="number" min="1" max="365" step="1" value="1" name="ddwcsub_bulk_interval" style="width:60px;" aria-label="<?php esc_attr_e( 'Interval', 'devdiggers-subscriptions-for-woocommerce' ); ?>" />
						<select name="ddwcsub_bulk_period" aria-label="<?php esc_attr_e( 'Period', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
							<?php foreach ( ddwcsub_get_periods() as $period => $label ) : ?>
								<option value="<?php echo esc_attr( $period ); ?>" <?php selected( 'month', $period ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="number" min="0" max="100" step="0.01" value="0" name="ddwcsub_bulk_discount" style="width:70px;" aria-label="<?php esc_attr_e( 'Discount percent', 'devdiggers-subscriptions-for-woocommerce' ); ?>" />
						<?php esc_html_e( '% off', 'devdiggers-subscriptions-for-woocommerce' ); ?>
					</span>
				</label>
				<p class="description" style="clear:both;"><?php esc_html_e( 'Enabling sells the selected products as subscriptions. The plan is added only to products that have no plan yet; existing plans are never changed. Disable stops selling them as subscriptions and keeps their plan.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
			</div>
			<?php
		}

		/**
		 * Save bulk edit.
		 *
		 * @param \WC_Product $product Product.
		 * @return void
		 */
		public function save_bulk_edit( $product ) {
			if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-posts' ) ) {
				return;
			}

			if ( ! current_user_can( 'edit_product', $product->get_id() ) || ! $product->is_type( [ 'simple', 'variable' ] ) ) {
				return;
			}

			$status = isset( $_REQUEST['ddwcsub_bulk_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['ddwcsub_bulk_status'] ) ) : 'nochange';

			if ( 'disable' === $status ) {
				update_post_meta( $product->get_id(), '_ddwcsub_enabled', 'no' );
				return;
			}

			if ( ! in_array( $status, [ 'optional', 'subscription' ], true ) ) {
				return;
			}

			update_post_meta( $product->get_id(), '_ddwcsub_enabled', 'yes' );
			update_post_meta( $product->get_id(), '_ddwcsub_mode', $status );

			if ( ! self::stored_plan( $product->get_id() ) ) {
				$plan = DDWCSUB_Plan_Helper::normalize(
					[
						'interval'      => isset( $_REQUEST['ddwcsub_bulk_interval'] ) ? absint( $_REQUEST['ddwcsub_bulk_interval'] ) : 1,
						'period'        => isset( $_REQUEST['ddwcsub_bulk_period'] ) ? sanitize_key( wp_unslash( $_REQUEST['ddwcsub_bulk_period'] ) ) : 'month',
						'discount_type' => 'percent',
						'discount'      => isset( $_REQUEST['ddwcsub_bulk_discount'] ) ? min( 100, (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_REQUEST['ddwcsub_bulk_discount'] ) ) ) ) : 0,
					]
				);

				update_post_meta( $product->get_id(), DDWCSUB_Plan_Helper::META_KEY, $plan );
			}
		}

		/**
		 * Coupon General tab: how many renewals the coupon discounts.
		 *
		 * @param int        $coupon_id Coupon ID.
		 * @param \WC_Coupon $coupon Coupon.
		 * @return void
		 */
		public function render_coupon( $coupon_id, $coupon ) {
			$renewals = (int) $coupon->get_meta( '_ddwcsub_renewals' );
			$options  = [
				'first' => esc_html__( 'First payment only', 'devdiggers-subscriptions-for-woocommerce' ),
				'all'   => esc_html__( 'Every renewal', 'devdiggers-subscriptions-for-woocommerce' ),
			];

			// A count of renewals set with Pro: shown and kept, applied again once Pro is active.
			if ( $renewals > 0 ) {
				/* translators: %d: number of renewals */
				$options['pro'] = esc_html( sprintf( _n( 'First payment and the next %d renewal (needs Pro)', 'First payment and the next %d renewals (needs Pro)', $renewals, 'devdiggers-subscriptions-for-woocommerce' ), $renewals ) );
			}

			echo '<div class="ddwcsub-coupon">';

			woocommerce_wp_select(
				[
					'id'          => 'ddwcsub_renewals_mode',
					'label'       => esc_html__( 'Applies to renewals', 'devdiggers-subscriptions-for-woocommerce' ),
					'value'       => $renewals > 0 ? 'pro' : ( $renewals < 0 ? 'all' : 'first' ),
					'options'     => $options,
					'desc_tip'    => true,
					'description' => esc_html__( 'For subscription orders: whether this coupon also discounts renewal payments, not only the first payment.', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);

			echo '<p class="form-field description">' . wp_kses_post( ddfw_get_pro_tag() ) . ' ' . esc_html__( 'Discount only the next few renewals, for example 50% off the first 3 months, with Pro.', 'devdiggers-subscriptions-for-woocommerce' ) . '</p>';

			echo '</div>';
		}

		/**
		 * Save the coupon renewals setting. WooCommerce verified `woocommerce_meta_nonce` before this action fires.
		 *
		 * @param int $post_id Coupon ID.
		 * @return void
		 */
		public function save_coupon( $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			// WooCommerce verified this nonce before the hook; checked again here so the check sits next to the reads.
			if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
				return;
			}

			$mode = isset( $_POST['ddwcsub_renewals_mode'] ) ? sanitize_key( wp_unslash( $_POST['ddwcsub_renewals_mode'] ) ) : 'first';

			if ( 'pro' === $mode ) {
				return; // Count of renewals set with Pro: left as it is.
			}

			update_post_meta( $post_id, '_ddwcsub_renewals', 'all' === $mode ? '-1' : '' );
		}

		/**
		 * Save posted plan fields. Without an interval the product or variation has no plan.
		 *
		 * @param int   $post_id Product or variation ID.
		 * @param mixed $posted Posted fields (unslashed).
		 * @return void
		 */
		protected static function save_plan( $post_id, $posted ) {
			if ( ! is_array( $posted ) || empty( $posted['interval'] ) ) {
				delete_post_meta( $post_id, DDWCSUB_Plan_Helper::META_KEY );
				return;
			}

			$fields = DDWCSUB_Plan_Helper::normalize( array_map( 'sanitize_text_field', array_intersect_key( $posted, DDWCSUB_Plan_Helper::normalize( [] ) ) ) );
			$stored = get_post_meta( $post_id, DDWCSUB_Plan_Helper::META_KEY, true );

			// Keys this screen does not edit (written by other tools) are kept as they are.
			update_post_meta( $post_id, DDWCSUB_Plan_Helper::META_KEY, array_merge( is_array( $stored ) ? $stored : [], $fields ) );
		}

		/**
		 * The plan stored on a product or variation (its own, before the variation → product fallback).
		 *
		 * @param int $post_id Product or variation ID.
		 * @return array|null
		 */
		protected static function stored_plan( $post_id ) {
			$plan = get_post_meta( $post_id, DDWCSUB_Plan_Helper::META_KEY, true );

			return is_array( $plan ) && $plan ? DDWCSUB_Plan_Helper::normalize( $plan ) : null;
		}
	}
}
