<?php
/**
 * Configuration tabs. Field definitions live here once and are reused by
 * DDWCSUB_Admin_Functions::ddwcsub_register_settings(), so every field shown is registered and sanitized by its type.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Templates\Admin\Configuration;

use DevDiggers\Framework\Includes\DDFW_SVG;
use DDWCSubscriptions\Includes\Emails\DDWCSUB_Email;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Configuration_Template' ) ) {
	/**
	 * Configuration template class
	 */
	class DDWCSUB_Configuration_Template {
		/**
		 * Construct (renders one tab).
		 *
		 * @param string $tab Tab.
		 * @param array  $config Configuration.
		 */
		public function __construct( $tab, $config ) {
			$all = self::get_all_sections( $config );
			$tab = isset( $all[ $tab ] ) || 'emails' === $tab ? $tab : 'general';

			settings_errors();
			echo '<hr class="wp-header-end" />';

			if ( 'emails' === $tab ) {
				$this->render_emails();
				return;
			}

			?>
			<form action="options.php" method="post" class="ddwcsub-settings-form">
				<?php
				settings_fields( 'ddwcsub-' . $tab . '-configuration-fields' );

				foreach ( $all[ $tab ] as $section ) {
					if ( isset( $section['render'] ) ) {
						echo '<div class="ddfw-fields-section">';
						ddfw_fields_heading( $section['header'] );
						call_user_func( $section['render'], $config );
						echo '</div>';
						continue;
					}

					$args = [ $section ]; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variable the framework template reads.
					include DDFW_FILE . 'templates/layout/field-section.php';
				}
				?>
				<p class="submit">
					<button type="submit" name="submit" id="submit" class="button button-primary">
						<?php DDFW_SVG::get_svg_icon( 'circle-check', false, [ 'size' => 15 ] ); ?>
						<?php esc_html_e( 'Save Changes', 'devdiggers-subscriptions-for-woocommerce' ); ?>
					</button>
				</p>
			</form>
			<?php
		}

		/*
		|--------------------------------------------------------------------------
		| Field builders (id ddwcsub-foo-bar saves to option ddwcsub_foo_bar)
		|--------------------------------------------------------------------------
		*/

		/**
		 * Checkbox.
		 *
		 * @param string $key Config key.
		 * @param string $label Label.
		 * @param string $description Description.
		 * @param array  $c Configuration.
		 * @param array  $extra Extra keys.
		 * @return array
		 */
		protected static function checkbox( $key, $label, $description, $c, $extra = [] ) {
			return array_merge(
				[
					'type'           => 'checkbox',
					'id'             => 'ddwcsub-' . str_replace( '_', '-', $key ),
					'name'           => 'ddwcsub_' . $key,
					'label'          => $label,
					'checkbox_label' => $label,
					'description'    => $description,
					'value'          => isset( $c[ $key ] ) ? $c[ $key ] : '',
				],
				$extra
			);
		}

		/**
		 * Number.
		 *
		 * @param string $key Config key.
		 * @param string $label Label.
		 * @param string $description Description.
		 * @param array  $c Configuration.
		 * @param int    $min Min.
		 * @param int    $max Max.
		 * @param float  $step Step.
		 * @return array
		 */
		protected static function number( $key, $label, $description, $c, $min = 0, $max = 365, $step = 1 ) {
			return [
				'type'              => 'number',
				'id'                => 'ddwcsub-' . str_replace( '_', '-', $key ),
				'name'              => 'ddwcsub_' . $key,
				'label'             => $label,
				'description'       => $description,
				'value'             => isset( $c[ $key ] ) ? $c[ $key ] : '',
				'custom_attributes' => [
					'min'  => $min,
					'max'  => $max,
					'step' => $step,
				],
			];
		}

		/**
		 * Select.
		 *
		 * @param string $key Config key.
		 * @param string $label Label.
		 * @param string $description Description.
		 * @param array  $options Options.
		 * @param array  $c Configuration.
		 * @param array  $extra Extra keys.
		 * @return array
		 */
		protected static function select( $key, $label, $description, $options, $c, $extra = [] ) {
			return array_merge(
				[
					'type'        => 'select',
					'id'          => 'ddwcsub-' . str_replace( '_', '-', $key ),
					'name'        => 'ddwcsub_' . $key,
					'label'       => $label,
					'description' => $description,
					'options'     => $options,
					'value'       => isset( $c[ $key ] ) && ! is_array( $c[ $key ] ) ? (string) $c[ $key ] : '',
				],
				$extra
			);
		}

		/**
		 * Text.
		 *
		 * @param string $key Config key.
		 * @param string $label Label.
		 * @param string $description Description.
		 * @param array  $c Configuration.
		 * @param string $type text|textarea.
		 * @param array  $extra Extra keys.
		 * @return array
		 */
		protected static function text( $key, $label, $description, $c, $type = 'text', $extra = [] ) {
			return array_merge(
				[
					'type'        => $type,
					'id'          => 'ddwcsub-' . str_replace( '_', '-', $key ),
					'name'        => 'ddwcsub_' . $key,
					'label'       => $label,
					'description' => $description,
					'value'       => isset( $c[ $key ] ) ? $c[ $key ] : '',
				],
				$extra
			);
		}

		/**
		 * Shipping on renewals: the choices (store default and per product).
		 *
		 * @return array
		 */
		public static function shipping_modes() {
			return [
				'every' => __( 'Charge shipping on every renewal', 'devdiggers-subscriptions-for-woocommerce' ),
				'free'  => __( 'Ship renewals for free', 'devdiggers-subscriptions-for-woocommerce' ),
				'once'  => __( 'Charge and ship the first order only', 'devdiggers-subscriptions-for-woocommerce' ),
			];
		}

		/**
		 * Published pages.
		 *
		 * @return array
		 */
		protected static function pages() {
			$pages = [ '0' => __( 'Choose a page', 'devdiggers-subscriptions-for-woocommerce' ) ];

			foreach ( get_pages( [ 'post_status' => 'publish' ] ) as $page ) {
				$pages[ (string) $page->ID ] = $page->post_title;
			}

			return $pages;
		}

		/**
		 * A section that is Pro from top to bottom: an upgrade card only.
		 *
		 * @param string $image Image file in assets/images/pro.
		 * @param string $heading Heading.
		 * @param string $description Description.
		 * @param array  $features Feature list.
		 * @return array
		 */
		protected static function pro_card( $image, $heading, $description, $features ) {
			return [
				'header' => [
					'heading'     => $heading,
					'description' => '',
				],
				'render' => function () use ( $image, $heading, $description, $features ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the framework helper.
					echo ddfw_kses_form_html(
						ddwcsub_get_upgrade_card(
							$image,
							[
								'heading'       => $heading,
								'description'   => $description,
								'list_features' => $features,
							]
						)
					);
				},
			];
		}

		/**
		 * A Pro field: shown disabled with a PRO tag, never registered or saved.
		 *
		 * @param array  $field Field.
		 * @param string $value Value to show (the Pro default).
		 * @return array
		 */
		protected static function locked( $field, $value = '' ) {
			$field['value'] = $value;
			unset( $field['sanitize'] );

			return ddfw_locked_field( $field, 'ddwcsub' );
		}

		/**
		 * Every tab's sections.
		 *
		 * @param array $c Configuration.
		 * @return array tab => sections
		 */
		public static function get_all_sections( $c ) {
			$sections = [
				'general'      => [
					[
						'header' => [
							'heading'     => __( 'General', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Switch subscription sales on or off and set where customers manage and cancel their subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::checkbox( 'enabled', __( 'Sell subscriptions', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Off: products are sold as one-time purchases only and subscription-only products cannot be bought. Existing subscriptions keep renewing and customers can still manage and cancel them.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::text( 'my_account_endpoint', __( 'My Account endpoint', 'devdiggers-subscriptions-for-woocommerce' ), __( 'URL part of the Subscriptions page in My Account, e.g. "subscriptions" → /my-account/subscriptions/. Letters, numbers and dashes.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 'text', [ 'sanitize' => 'sanitize_title' ] ),
							self::text( 'my_account_endpoint_title', __( 'My Account menu title', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Name of the Subscriptions item in the My Account menu.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::select( 'cancel_page_id', __( 'Cancellation page', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Page with the [ddwcsub_cancel_contract] shortcode: anyone can cancel a subscription contract here without signing in (required in Germany, §312k BGB).', 'devdiggers-subscriptions-for-woocommerce' ), self::pages(), $c, [ 'sanitize' => 'absint' ] ),
						],
					],
				],
				'products'     => [
					[
						'header' => [
							'heading'     => __( 'Plan choice, plan library and store-wide plans', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Let customers pick a plan, and set up plans once for every product.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'render' => function () {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the framework helper.
							echo ddfw_kses_form_html(
								ddwcsub_get_upgrade_card(
									'plans.webp',
									[
										'heading'       => esc_html__( 'Give customers a choice of plans', 'devdiggers-subscriptions-for-woocommerce' ),
										'description'   => esc_html__( 'Stores that offer weekly, monthly and quarterly side by side convert more shoppers into subscribers.', 'devdiggers-subscriptions-for-woocommerce' ),
										'list_features' => [
											esc_html__( 'Up to 12 plans per product and per variation', 'devdiggers-subscriptions-for-woocommerce' ),
											esc_html__( 'A plan library: edit a plan once, every product follows', 'devdiggers-subscriptions-for-woocommerce' ),
											esc_html__( 'Store-wide subscribe & save on all products or chosen categories', 'devdiggers-subscriptions-for-woocommerce' ),
											esc_html__( 'Prepaid plans: 3, 6 or 12 deliveries paid up front', 'devdiggers-subscriptions-for-woocommerce' ),
											esc_html__( 'Gift subscriptions and build-a-box', 'devdiggers-subscriptions-for-woocommerce' ),
										],
									]
								)
							);
						},
					],
					[
						'header' => [
							'heading'     => __( 'Product page', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'The labels shoppers see when they choose between subscribing and buying once on a product page. To show a product\'s subscribe box on any other page (a landing page or page builder), add the shortcode [ddwcsub_subscribe id="123"] with the product ID (see the Shortcodes tab).', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::select(
								'default_choice',
								__( 'Selected by default', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'Which option is preselected on products that offer both. Subscription-only products always preselect the first plan.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'one_time'  => __( 'One-time purchase', 'devdiggers-subscriptions-for-woocommerce' ),
									'subscribe' => __( 'Subscribe & save', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
							self::text( 'subscribe_label', __( 'Subscribe label', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Shown when a product has one plan.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::text( 'one_time_label', __( 'One-time label', 'devdiggers-subscriptions-for-woocommerce' ), __( 'The non-subscription option.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
						],
					],
				],
				'checkout'     => [
					[
						'header' => [
							'heading'     => __( 'Checkout', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Classic and block checkout both show the recurring total and the first renewal date. Subscription checkout needs an account so the card can be saved and the customer can manage the subscription.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::checkbox( 'consent_required', __( 'Ask for consent to the renewal terms', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A required checkbox stating the amount, frequency and how to cancel. Its text, time and IP are kept with the order as proof (California law, Visa rules for trials). Strongly recommended.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::text( 'consent_text', __( 'Consent text', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Leave empty for the built-in text, which names the actual amounts and frequencies of the cart.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 'textarea' ),
							self::checkbox( 'mixed_checkout', __( 'Allow subscriptions and one-time products in one order', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Off: customers check out subscriptions separately from other products.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::checkbox( 'one_trial_per_customer', __( 'One free trial per customer', 'devdiggers-subscriptions-for-woocommerce' ), __( 'A customer (account or email address) who already had a free trial pays from the first day on later subscriptions. Stops trial-and-cancel repeats.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::select(
								'purchase_limit',
								__( 'Subscriptions per customer', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'Stop customers from buying a second subscription they already have. A single product can also be limited in its Subscription tab. Ended subscriptions do not count.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'none'    => __( 'No limit', 'devdiggers-subscriptions-for-woocommerce' ),
									'product' => __( 'One per product', 'devdiggers-subscriptions-for-woocommerce' ),
									'store'   => __( 'One in total', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
						],
					],
				],
				'renewals'     => [
					[
						'header' => [
							'heading'     => __( 'Renewals', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Each renewal is a normal WooCommerce order, created and charged once per period even if the site or cron runs late.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::select(
								'catch_up',
								__( 'After downtime', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'If renewals could not run for a while (site down, cron off), charge only the latest period, or every missed period one by one.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'latest' => __( 'Charge only the latest period (recommended)', 'devdiggers-subscriptions-for-woocommerce' ),
									'all'    => __( 'Charge every missed period', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
							self::select(
								'renewal_shipping',
								__( 'Shipping on renewals', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'The default for physical products; a product can set its own in its Subscription tab. Applies to new subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ),
								self::shipping_modes(),
								$c
							),
							self::checkbox( 'recalculate_taxes', __( 'Recalculate taxes on each renewal', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Use today\'s tax rates for the customer\'s address. Off: keep the tax amount from sign-up.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::select(
								'out_of_stock_action',
								__( 'When a product is out of stock', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'What a renewal does when it cannot ship. Skip and pause email the customer; backorder charges as usual.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'backorder' => __( 'Charge and backorder', 'devdiggers-subscriptions-for-woocommerce' ),
									'skip'      => __( 'Skip this renewal (no charge)', 'devdiggers-subscriptions-for-woocommerce' ),
									'pause'     => __( 'Pause the subscription', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
						],
					],
					self::pro_card(
						'sync.webp',
						esc_html__( 'Ship every subscription on the same day', 'devdiggers-subscriptions-for-woocommerce' ),
						esc_html__( 'Renew all subscriptions of one schedule on a fixed day, so you pick, pack and ship in one batch.', 'devdiggers-subscriptions-for-woocommerce' ),
						[
							esc_html__( 'Monthly, weekly or yearly renewal day', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Prorate, charge in full or start free until the renewal day', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Works with every payment method', 'devdiggers-subscriptions-for-woocommerce' ),
						]
					),
				],
				'portal'       => [
					[
						'header' => [
							'heading'     => __( 'What customers can change', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'In My Account › Subscriptions. Canceling is always possible: the law requires it.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::locked( self::checkbox( 'allow_pause', __( 'Pause and resume', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Pause for a few deliveries; nothing is charged or shipped while paused.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::number( 'max_pause_cycles', __( 'Longest pause', 'devdiggers-subscriptions-for-woocommerce' ), __( 'In deliveries.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 1, 24 ), '3' ),
							self::locked( self::checkbox( 'allow_skip', __( 'Skip the next delivery', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Moves the next payment one period later.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::number( 'max_skips_in_row', __( 'Most skips in a row', 'devdiggers-subscriptions-for-woocommerce' ), __( '0 = no limit. Resets after a paid renewal.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 24 ), '2' ),
							self::locked( self::checkbox( 'allow_reschedule', __( 'Change the next date', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Pick another day for the next renewal.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::number( 'reschedule_max_days', __( 'Move up to', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days after the current next date. 0 = no limit.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 365 ), '60' ),
							self::locked( self::checkbox( 'allow_frequency', __( 'Change frequency', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Choose another of the product\'s plans; its discount applies.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::checkbox( 'allow_quantity', __( 'Change quantity', 'devdiggers-subscriptions-for-woocommerce' ), __( 'For the next renewals.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::checkbox( 'allow_swap', __( 'Swap products and edit boxes', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Swap for another variation (or another product, below) and change build-a-box contents.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked(
								self::select(
									'swap_scope',
									__( 'Swap to', 'devdiggers-subscriptions-for-woocommerce' ),
									__( 'Which products a customer can swap to. Only products with a plan on the same schedule are offered.', 'devdiggers-subscriptions-for-woocommerce' ),
									[
										'variations' => __( 'Other variations of the same product', 'devdiggers-subscriptions-for-woocommerce' ),
										'products'   => __( 'Any subscription product', 'devdiggers-subscriptions-for-woocommerce' ),
									],
									$c
								)
							),
							self::locked( self::checkbox( 'allow_switch', __( 'Upgrade and downgrade (with proration)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Change plan mid-period: upgrades pay the prorated difference now. Downgrades of digital products keep the difference as credit; downgrades of physical products switch at once with no credit, since the delivery already shipped. In a free trial the new price starts with the first payment. The customer sees the amount first.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::checkbox( 'allow_add_one_time', __( 'Add products to the next order', 'devdiggers-subscriptions-for-woocommerce' ), __( 'One-time extras shipped with the next renewal.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::checkbox( 'allow_address', __( 'Change the delivery address', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Used from the next renewal.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::checkbox( 'allow_payment_update', __( 'Change the payment method', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Choose a saved card or add one; a failed renewal is retried with it right away.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::locked( self::checkbox( 'allow_renew_now', __( 'Order now', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Charge and ship the next renewal today; the schedule restarts from today.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::locked( self::checkbox( 'allow_auto_renew_toggle', __( 'Turn automatic payments off and on', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Customers can switch to paying each renewal by link instead of an automatic charge, and back.', 'devdiggers-subscriptions-for-woocommerce' ), $c ) ),
							self::checkbox( 'allow_resubscribe', __( 'Subscribe again', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Ended and canceled subscriptions show "Subscribe again": the same products and frequency go to the cart, without a second free trial or sign-up fee.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
						],
					],
					[
						'header' => [
							'heading'     => __( 'Changes and cancellations', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'How close to a renewal customers can still change it, how long they commit for, and when a cancellation takes effect.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::locked( self::number( 'cutoff_days', __( 'Cut-off before a renewal', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days before the next renewal when customers can no longer pause, skip or change it (you are preparing the shipment). Canceling is never blocked.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 30 ), '1' ),
							self::number( 'min_renewals_before_cancel', __( 'Minimum term', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Renewals a customer commits to. Canceling is still accepted online at any time; it takes effect when the committed renewals are paid. 0 = none.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 60 ),
							self::select(
								'cancel_timing',
								__( 'When a cancellation takes effect', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'End of the paid period: the subscription stays active until the date already paid for, then ends without renewing. Immediately: it ends as soon as the customer cancels.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'end_of_period' => __( 'At the end of the paid period', 'devdiggers-subscriptions-for-woocommerce' ),
									'immediately'   => __( 'Immediately', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
						],
					],
					self::pro_card(
						'portal.webp',
						esc_html__( 'Let customers manage subscriptions without a password', 'devdiggers-subscriptions-for-woocommerce' ),
						esc_html__( 'Customers who never set a password are the ones who email you to cancel. Give them a link instead.', 'devdiggers-subscriptions-for-woocommerce' ),
						[
							esc_html__( 'Passwordless sign-in links on a Manage subscription page', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'One-click skip, update card and manage buttons in every email', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Skip, reschedule, change frequency, quantity and swap products', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Upgrade and downgrade with proration, add one-time products to the next box', 'devdiggers-subscriptions-for-woocommerce' ),
						]
					),
					[
						'header' => [
							'heading'     => __( 'Appearance', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Colors of the buttons on customer screens.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::text( 'accent_color', __( 'Accent color', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Buttons and highlights on customer screens.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 'colorpicker', [ 'class' => [ 'ddfw-color-picker' ] ] ),
							self::text( 'accent_text_color', __( 'Button text color', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Text on accent-colored buttons; keep a 4.5:1 contrast.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 'colorpicker', [ 'class' => [ 'ddfw-color-picker' ] ] ),
						],
					],
				],
				'cancellation' => [
					[
						'header' => [
							'heading'     => __( 'Reasons', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'The reasons customers choose from when they cancel. Answers show on the dashboard. Drag to reorder.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'render' => [ __CLASS__, 'render_reasons' ],
					],
					self::pro_card(
						'retention.webp',
						esc_html__( 'Turn cancellations into saved subscribers', 'devdiggers-subscriptions-for-woocommerce' ),
						esc_html__( 'Free asks why a customer is leaving. Pro answers with the offer that fits the reason, the moment they try to cancel.', 'devdiggers-subscriptions-for-woocommerce' ),
						[
							esc_html__( 'Save offers per reason: discount, pause, skip, swap or a cheaper plan', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Retention rules by product, plan, tenure or order value', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'A/B test offers and see which saves the most revenue', 'devdiggers-subscriptions-for-woocommerce' ),
							esc_html__( 'Win-back emails with a personal coupon after a customer cancels', 'devdiggers-subscriptions-for-woocommerce' ),
						]
					),
				],
				'dunning'      => [
					[
						'header' => [
							'heading'     => __( 'Failed payments', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Soft declines (insufficient funds, network) are retried; hard declines (stolen or closed card) are never retried; payments that need authentication get a pay link. The customer is emailed each time with a link to update the card in My Account.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::locked(
								self::text(
									'retry_schedule',
									__( 'Retry schedule', 'devdiggers-subscriptions-for-woocommerce' ),
									__( 'Days after the first failure, comma separated. E.g. "1,3,5,7" retries 4 times over a week.', 'devdiggers-subscriptions-for-woocommerce' ),
									$c,
									'text',
									[]
								),
								'1,3,5,7'
							),
							self::number( 'grace_days', __( 'Grace period', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days the subscription stays usable while a renewal is unpaid (Visa asks for at least 7 days to pay another way).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 60 ),
							self::select(
								'after_dunning',
								__( 'When it stays unpaid', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'After every retry and the grace period. On hold: paying the renewal order later reactivates it.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'on_hold' => __( 'Put the subscription on hold', 'devdiggers-subscriptions-for-woocommerce' ),
									'cancel'  => __( 'Cancel the subscription', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
							self::locked( self::number( 'card_expiry_days', __( 'Card expiry warning', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Look this many days ahead and email customers whose card expires before their next renewal.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 120 ), '30' ),
							self::number( 'india_mandate_limit', __( 'India e-mandate limit (INR)', 'devdiggers-subscriptions-for-woocommerce' ), __( 'RBI rules: INR renewals above this amount need the customer to authenticate, so they get a pay link instead of an automatic charge. 0 = off.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 1000000 ),
						],
					],
				],
				'legal'        => [
					[
						'header' => [
							'heading'     => __( 'Reminders', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Emails the law and card networks expect. Each is also listed under Emails, where you can edit its text.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::number( 'renewal_reminder_days', __( 'Renewal reminder', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days before a renewal is charged. 0 = off.', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 60 ),
							self::number( 'renewal_reminder_min_days', __( 'Only for plans of at least', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days per period, so weekly customers are not emailed every week (28 = monthly and longer).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 1, 366 ),
							self::number( 'yearly_reminder_days', __( 'Reminder for yearly plans', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days before a yearly renewal (California and New York: 15 to 45 days).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 90 ),
							self::number( 'trial_reminder_days', __( 'Trial ending reminder', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days before a free trial turns paid (Visa: at least 7).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 0, 60 ),
							self::checkbox( 'annual_reminder', __( 'Subscription terms reminder', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Remind customers what they pay, how often, and how to cancel (California annual notice; UK reminder notices).', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::number( 'contract_reminder_months', __( 'Every', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Months (6 covers California and the UK rules).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 1, 12 ),
							self::number( 'price_notice_days', __( 'Price change notice', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days between telling customers about a new price and charging it (California 7–30, New York 5 business days to 30).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 1, 90 ),
						],
					],
					[
						'header' => [
							'heading'     => __( 'Cancellation page', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'A page where anyone can cancel without signing in, with a confirmation step and an email with the date and time. Required for German customers (§312k BGB); useful everywhere.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::checkbox( 'cancel_page_enabled', __( 'Use the cancellation page', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Linked from My Account › Subscriptions and the footer link below.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::checkbox( 'cancel_footer_link', __( 'Link in the site footer', 'devdiggers-subscriptions-for-woocommerce' ), __( 'German courts require the button to be reachable directly, not only inside the account. On by default for stores based in Germany.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::text( 'cancel_button_label', __( 'Button label', 'devdiggers-subscriptions-for-woocommerce' ), __( 'In Germany it must be "Verträge hier kündigen" or equally clear.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::text( 'cancel_confirm_label', __( 'Confirm button label', 'devdiggers-subscriptions-for-woocommerce' ), __( 'In Germany "Jetzt kündigen" or equally clear (courts rejected vaguer labels).', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
						],
					],
					[
						'header' => [
							'heading'     => __( 'EU withdrawal button', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => ddwcsub_returns_handles_withdrawal() ? __( 'DevDiggers Returns shows its own withdrawal button, so this one stays hidden (customers never see two).', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'A "Withdraw from contract here" link on each subscription during the withdrawal period, with a confirmation step and an acknowledgment email (EU Directive 2023/2673).', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::checkbox( 'withdrawal_enabled', __( 'Show the withdrawal button', 'devdiggers-subscriptions-for-woocommerce' ), __( 'The subscription ends at once and you are emailed to refund the payments.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
							self::select(
								'withdrawal_scope',
								__( 'For customers in', 'devdiggers-subscriptions-for-woocommerce' ),
								__( 'Based on the billing country.', 'devdiggers-subscriptions-for-woocommerce' ),
								[
									'eu'  => __( 'The EU and EEA', 'devdiggers-subscriptions-for-woocommerce' ),
									'all' => __( 'All countries', 'devdiggers-subscriptions-for-woocommerce' ),
								],
								$c
							),
							self::number( 'withdrawal_days', __( 'Withdrawal period', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Days from the start of the subscription (EU minimum 14).', 'devdiggers-subscriptions-for-woocommerce' ), $c, 14, 365 ),
						],
					],
					[
						'header' => [
							'heading'     => __( 'Cancellation notices to answer', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'Notices from the cancellation page that matched no subscription (wrong email or number), or came from someone not signed in for a subscription with an open payment. Check them and cancel by hand.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'render' => [ __CLASS__, 'render_unmatched' ],
					],
				],
				'advanced'     => [
					[
						'header' => [
							'heading'     => __( 'Advanced', 'devdiggers-subscriptions-for-woocommerce' ),
							'description' => __( 'What happens to your subscription data when you delete the plugin from the Plugins screen.', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'fields' => [
							self::checkbox( 'delete_data_on_uninstall', __( 'Delete all data on uninstall', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Removes subscriptions, logs and settings when you delete the plugin. Orders stay. Leave off unless you are sure: subscribers would stop renewing.', 'devdiggers-subscriptions-for-woocommerce' ), $c ),
						],
					],
				],
			];

			return apply_filters( 'ddwcsub_configuration_sections', $sections, $c );
		}

		/**
		 * Reasons repeater.
		 *
		 * @param array $c Configuration.
		 * @return void
		 */
		public static function render_reasons( $c ) {
			$row = function ( $index, $reason ) {
				$reason = wp_parse_args(
					(array) $reason,
					[
						'slug'   => '',
						'label'  => '',
						'offer'  => 'none',
						'status' => 'active',
					]
				);
				$name   = function ( $key ) use ( $index ) {
					return 'ddwcsub_reasons[' . $index . '][' . $key . ']';
				};
				?>
				<tr class="ddwcsub-repeater-row">
					<td class="ddwcsub-col-drag"><span class="ddwcsub-drag-handle" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Reorder. Drag, or use the up and down arrow keys.', 'devdiggers-subscriptions-for-woocommerce' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="9" cy="5" r="1.6"/><circle cx="15" cy="5" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="19" r="1.6"/><circle cx="15" cy="19" r="1.6"/></svg></span></td>
					<td>
						<input type="hidden" name="<?php echo esc_attr( $name( 'slug' ) ); ?>" value="<?php echo esc_attr( $reason['slug'] ); ?>" />
						<?php // ponytail: the offer set with Pro rides along unchanged, so moving back to Pro keeps it. ?>
						<input type="hidden" name="<?php echo esc_attr( $name( 'offer' ) ); ?>" value="<?php echo esc_attr( $reason['offer'] ); ?>" />
						<input type="text" class="regular-text" name="<?php echo esc_attr( $name( 'label' ) ); ?>" value="<?php echo esc_attr( $reason['label'] ); ?>" aria-label="<?php esc_attr_e( 'Reason', 'devdiggers-subscriptions-for-woocommerce' ); ?>" />
					</td>
					<td class="ddwcsub-col-center"><input type="checkbox" name="<?php echo esc_attr( $name( 'status' ) ); ?>" value="active" <?php checked( 'active', $reason['status'] ); ?> aria-label="<?php esc_attr_e( 'Active', 'devdiggers-subscriptions-for-woocommerce' ); ?>" /></td>
					<td class="ddwcsub-col-actions"><button type="button" class="ddwcsub-icon-button ddwcsub-repeater-remove" aria-label="<?php esc_attr_e( 'Remove reason', 'devdiggers-subscriptions-for-woocommerce' ); ?>"><?php ddwcsub_the_trash_icon(); ?></button></td>
				</tr>
				<?php
			};
			?>
			<div class="ddfw-table-wrapper ddwcsub-repeater">
				<table class="widefat fixed ddfw-table">
					<thead><tr><th class="ddwcsub-col-drag"><span class="screen-reader-text"><?php esc_html_e( 'Order', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></th><th><?php esc_html_e( 'Reason', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th class="ddwcsub-col-center"><?php esc_html_e( 'Active', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th class="ddwcsub-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></th></tr></thead>
					<tbody>
						<?php foreach ( array_values( (array) $c['reasons'] ) as $index => $reason ) : ?>
							<?php $row( $index, $reason ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
				<script type="text/html" class="ddwcsub-repeater-template"><?php $row( '__i__', [] ); ?></script>
				<p><button type="button" class="button ddwcsub-repeater-add"><?php esc_html_e( 'Add reason', 'devdiggers-subscriptions-for-woocommerce' ); ?></button></p>
			</div>
			<?php
		}

		/**
		 * Unmatched notices from the cancellation page.
		 *
		 * @return void
		 */
		public static function render_unmatched() {
			$rows = array_reverse( (array) get_option( 'ddwcsub_unmatched_cancellations', [] ) );

			if ( ! $rows ) {
				echo '<p class="description">' . esc_html__( 'None. Every notice was handled.', 'devdiggers-subscriptions-for-woocommerce' ) . '</p>';
				return;
			}
			?>
			<div class="ddfw-table-wrapper">
				<table class="widefat fixed ddfw-table">
					<thead><tr><th><?php esc_html_e( 'Received', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Name', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Email', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Type', 'devdiggers-subscriptions-for-woocommerce' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
							<tr>
								<td><?php echo esc_html( ddwcsub_format_date( isset( $row['received'] ) ? $row['received'] : '', true ) ); ?></td>
								<td><?php echo esc_html( isset( $row['name'] ) ? $row['name'] : '' ); ?></td>
								<td><a href="mailto:<?php echo esc_attr( isset( $row['email'] ) ? $row['email'] : '' ); ?>"><?php echo esc_html( isset( $row['email'] ) ? $row['email'] : '' ); ?></a></td>
								<td>
									<?php if ( ! empty( $row['held'] ) ) : ?>
										<?php foreach ( (array) $row['held'] as $held_id ) : ?>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . absint( $held_id ) ) ); ?>"><?php echo esc_html( ddwcsub_number( $held_id ) ); ?></a>
										<?php endforeach; ?>
										<br /><span class="description"><?php esc_html_e( 'Payment is open: cancel it yourself if the request is genuine.', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
									<?php else : ?>
										<?php echo ! empty( $row['number'] ) ? esc_html( ddwcsub_number( $row['number'] ) ) : '–'; ?>
									<?php endif; ?>
								</td>
								<td><?php echo isset( $row['type'] ) && 'extraordinary' === $row['type'] ? esc_html__( 'Extraordinary', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Ordinary', 'devdiggers-subscriptions-for-woocommerce' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php
		}

		/**
		 * Emails tab: every email with an on/off switch and a link to its WooCommerce settings.
		 *
		 * @return void
		 */
		protected function render_emails() {
			?>
			<div class="ddfw-fields-section">
				<?php
				ddfw_fields_heading(
					[
						'heading'     => __( 'Emails', 'devdiggers-subscriptions-for-woocommerce' ),
						'description' => __( 'Each email is a WooCommerce email: edit its subject, heading, message and recipients under Manage, preview it, or copy its template to your theme. Emails marked "Legal" carry information the law or card networks require; keep them on.', 'devdiggers-subscriptions-for-woocommerce' ),
					]
				);
				$legal = [ 'new_subscription', 'renewal_reminder', 'trial_ending', 'renewal_receipt', 'payment_failed', 'payment_action_required', 'renewal_invoice', 'cancelled', 'withdrawal_confirmation', 'price_change', 'contract_reminder' ];
				?>
				<div class="ddfw-table-wrapper">
					<table class="widefat fixed ddfw-table ddwcsub-emails-table">
						<thead><tr><th><?php esc_html_e( 'Email', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Sent to', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th class="ddwcsub-col-center"><?php esc_html_e( 'On', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th class="ddwcsub-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Manage', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></th></tr></thead>
						<tbody>
							<?php foreach ( DDWCSUB_Email::get_types() as $type => $def ) : ?>
								<?php
								$settings = (array) get_option( 'woocommerce_ddwcsub_' . $type . '_settings', [] );
								$enabled  = ! isset( $settings['enabled'] ) || 'yes' === $settings['enabled'];
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( $def[0] ); ?></strong>
										<?php if ( in_array( $type, $legal, true ) ) : ?>
											<span class="ddwcsub-pill"><?php esc_html_e( 'Legal', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
										<?php endif; ?>
										<span class="ddwcsub-list-meta"><?php echo esc_html( $def[1] ); ?></span>
									</td>
									<td><?php echo $def[4] ? esc_html__( 'Store', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Customer', 'devdiggers-subscriptions-for-woocommerce' ); ?></td>
									<td class="ddwcsub-col-center">
										<label class="ddwcsub-switch">
											<input type="checkbox" class="ddwcsub-email-toggle" data-email="<?php echo esc_attr( 'ddwcsub_' . $type ); ?>" <?php checked( $enabled ); ?> />
											<span class="screen-reader-text"><?php echo esc_html( $def[0] ); ?></span>
										</label>
									</td>
									<td class="ddwcsub-col-actions">
										<div class="ddwcsub-email-actions" role="group" aria-label="<?php echo esc_attr( $def[0] ); ?>">
											<a class="button button-small" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ddwcsub_email_preview&type=' . $type ), 'ddwcsub_email_preview_' . $type, 'ddwcsub_nonce' ) ); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><?php esc_html_e( 'Preview', 'devdiggers-subscriptions-for-woocommerce' ); ?><span class="screen-reader-text"> <?php echo esc_html( $def[0] ); ?> <?php esc_html_e( '(opens in a new tab)', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></a>
											<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ddwcsub_email_test&type=' . $type ), 'ddwcsub_email_test_' . $type, 'ddwcsub_nonce' ) ); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg><?php esc_html_e( 'Send test', 'devdiggers-subscriptions-for-woocommerce' ); ?><span class="screen-reader-text"> <?php echo esc_html( $def[0] ); ?></span></a>
											<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=ddwcsub_email_' . $type ) ); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></svg><?php esc_html_e( 'Manage', 'devdiggers-subscriptions-for-woocommerce' ); ?><span class="screen-reader-text"> <?php echo esc_html( $def[0] ); ?></span></a>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
							<?php
							$pro_emails = [
								[ __( 'Card expiring', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Asks for a new card before the saved one expires, so the renewal does not fail.', 'devdiggers-subscriptions-for-woocommerce' ), false ],
								[ __( 'Delivery skipped', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Confirms a skipped delivery and the new date.', 'devdiggers-subscriptions-for-woocommerce' ), false ],
								[ __( 'Passwordless sign-in link', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Lets customers manage subscriptions without a password.', 'devdiggers-subscriptions-for-woocommerce' ), false ],
								[ __( 'Win-back', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Invites canceled customers back, with a personal coupon.', 'devdiggers-subscriptions-for-woocommerce' ), false ],
								[ __( 'Gift received', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Tells the recipient of a gift subscription what is coming.', 'devdiggers-subscriptions-for-woocommerce' ), false ],
								[ __( 'Weekly summary', 'devdiggers-subscriptions-for-woocommerce' ), __( 'MRR, new subscribers, churn and failed payments of the past week.', 'devdiggers-subscriptions-for-woocommerce' ), true ],
							];
							?>
							<?php foreach ( $pro_emails as $pro_email ) : ?>
								<tr class="ddwcsub-locked-row">
									<td>
										<strong><?php echo esc_html( $pro_email[0] ); ?></strong>
										<?php echo wp_kses_post( ddfw_get_pro_tag() ); ?>
										<span class="ddwcsub-list-meta"><?php echo esc_html( $pro_email[1] ); ?></span>
									</td>
									<td><?php echo $pro_email[2] ? esc_html__( 'Store', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Customer', 'devdiggers-subscriptions-for-woocommerce' ); ?></td>
									<td class="ddwcsub-col-center">
										<label class="ddwcsub-switch">
											<input type="checkbox" disabled="disabled" />
											<span class="screen-reader-text"><?php echo esc_html( $pro_email[0] ); ?></span>
										</label>
									</td>
									<td class="ddwcsub-col-actions"><a class="button button-small" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( ddwcsub_get_pro_url() ); ?>"><?php esc_html_e( 'Upgrade to Pro', 'devdiggers-subscriptions-for-woocommerce' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
			<?php
		}
	}
}
