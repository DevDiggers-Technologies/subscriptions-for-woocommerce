<?php
/**
 * Setup wizard (DDFW_Setup_Wizard): welcome, selling, payments, customer actions, legal.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Includes\Admin;

use DevDiggers\Framework\Includes\DDFW_Setup_Wizard;
use DevDiggers\Framework\Includes\DDFW_Form_Field;
use DDWCSubscriptions\Includes\DDWCSUB_Admin_Dashboard;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Setup_Wizard' ) ) {
	/**
	 * Setup wizard class
	 */
	class DDWCSUB_Setup_Wizard {
		const SLUG = 'dd-woocommerce-subscriptions';

		/**
		 * Options a wizard step may write.
		 *
		 * @var array
		 */
		protected $allowed = [
			'ddwcsub_enabled',
			'ddwcsub_default_choice',
			'ddwcsub_allow_address',
			'ddwcsub_allow_payment_update',
			'ddwcsub_consent_required',
			'ddwcsub_cancel_footer_link',
			'ddwcsub_withdrawal_enabled',
			'ddwcsub_after_dunning',
		];

		/**
		 * Configuration.
		 *
		 * @var array
		 */
		protected $configuration;

		/**
		 * Construct
		 *
		 * @param array $ddwcsub_configuration Configuration.
		 */
		public function __construct( $ddwcsub_configuration ) {
			$this->configuration = $ddwcsub_configuration;

			if ( ! class_exists( '\DevDiggers\Framework\Includes\DDFW_Setup_Wizard' ) ) {
				return;
			}

			// Stores that already saved settings don't need the wizard.
			if ( ! get_option( 'ddfw_setup_wizard_completed_' . self::SLUG ) && false !== get_option( 'ddwcsub_enabled', false ) ) {
				update_option( 'ddfw_setup_wizard_completed_' . self::SLUG, true );
			}

			new DDFW_Setup_Wizard( $this->get_wizard_config() );
		}

		/**
		 * Wizard configuration.
		 *
		 * @return array
		 */
		protected function get_wizard_config() {
			return [
				'plugin_slug'    => self::SLUG,
				'plugin_file'    => DDWCSUB_PLUGIN_BASENAME,
				'dashboard_page' => 'ddwcsub-dashboard',
				'redirect_url'   => admin_url( 'admin.php?page=ddwcsub-dashboard' ),
				'brand'          => [
					'name'        => esc_html__( 'DevDiggers Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
					'description' => esc_html__( 'Subscriptions, subscribe and save, customer self-service and failed-payment recovery for WooCommerce.', 'devdiggers-subscriptions-for-woocommerce' ),
				],
				'steps'          => [
					'welcome'  => [
						'label'         => esc_html__( 'Welcome', 'devdiggers-subscriptions-for-woocommerce' ),
						'view_callback' => [ $this, 'welcome_view' ],
					],
					'selling'  => [
						'label'         => esc_html__( 'Selling', 'devdiggers-subscriptions-for-woocommerce' ),
						'title'         => esc_html__( 'How you sell subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
						'description'   => esc_html__( 'Turn subscriptions on per product in its Subscription tab, then pick what the product page shows first.', 'devdiggers-subscriptions-for-woocommerce' ),
						'view_callback' => [ $this, 'selling_view' ],
						'save_callback' => [ $this, 'save_fields' ],
					],
					'payments' => [
						'label'         => esc_html__( 'Payments', 'devdiggers-subscriptions-for-woocommerce' ),
						'title'         => esc_html__( 'How renewals are paid', 'devdiggers-subscriptions-for-woocommerce' ),
						'description'   => esc_html__( 'Payment methods that can save a card or account charge renewals automatically. The others email the customer a link to pay, with the same reminders and recovery.', 'devdiggers-subscriptions-for-woocommerce' ),
						'view_callback' => [ $this, 'payments_view' ],
						'save_callback' => [ $this, 'save_fields' ],
					],
					'portal'   => [
						'label'         => esc_html__( 'Customers', 'devdiggers-subscriptions-for-woocommerce' ),
						'title'         => esc_html__( 'What customers can do themselves', 'devdiggers-subscriptions-for-woocommerce' ),
						'description'   => esc_html__( 'Customers manage subscriptions in My Account: update their address and card, and cancel. Canceling is always available: the law requires it.', 'devdiggers-subscriptions-for-woocommerce' ),
						'view_callback' => [ $this, 'portal_view' ],
						'save_callback' => [ $this, 'save_fields' ],
					],
					'legal'    => [
						'label'         => esc_html__( 'Legal', 'devdiggers-subscriptions-for-woocommerce' ),
						'title'         => esc_html__( 'Consent, cancellation and withdrawal', 'devdiggers-subscriptions-for-woocommerce' ),
						'description'   => esc_html__( 'Defaults that cover California, New York, the EU, Germany and card network rules. Reminders and receipts are on already.', 'devdiggers-subscriptions-for-woocommerce' ),
						'view_callback' => [ $this, 'legal_view' ],
						'save_callback' => [ $this, 'save_fields' ],
					],
					'ready'    => [
						'label'             => esc_html__( 'Ready!', 'devdiggers-subscriptions-for-woocommerce' ),
						'ready_title'       => esc_html__( 'You are ready to sell subscriptions.', 'devdiggers-subscriptions-for-woocommerce' ),
						'ready_description' => esc_html__( 'Add plans to products in their Subscription tab. Subscriptions and the dashboard are in the Subscriptions menu.', 'devdiggers-subscriptions-for-woocommerce' ),
					],
				],
			];
		}

		/**
		 * Welcome.
		 *
		 * @return void
		 */
		public function welcome_view() {
			?>
			<div class="ddfw-setup-wizard-ready ddfw-setup-wizard-onboarding">
				<div class="ddfw-success-icon-wrap"><?php echo wp_kses( str_replace( 'width="32" height="32"', 'width="100" height="100"', DDWCSUB_Admin_Dashboard::ddwcsub_get_logo() ), ddfw_kses_allowed_svg_tags() ); ?></div>
				<h2 class="ddfw-setup-wizard-ready-title"><?php esc_html_e( 'Welcome to DevDiggers Subscriptions!', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
				<p class="ddfw-setup-wizard-ready-desc"><?php esc_html_e( 'Let\'s choose how you sell subscriptions, how renewals are paid, what customers can change themselves and the legal defaults. About three minutes; everything can be changed later.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
			</div>
			<?php
		}

		/**
		 * Print fields.
		 *
		 * @param array $fields Fields.
		 * @return void
		 */
		protected function fields( $fields ) {
			?>
			<div class="ddfw-fields-section">
				<table class="form-table">
					<tbody>
						<?php
						foreach ( $fields as $field ) {
							DDFW_Form_Field::display_form_field( $field );
						}
						?>
					</tbody>
				</table>
			</div>
			<?php
		}

		/**
		 * Checkbox field.
		 *
		 * @param string $key Key.
		 * @param string $label Label.
		 * @param string $description Description.
		 * @return array
		 */
		protected function checkbox( $key, $label, $description ) {
			return [
				'type'           => 'checkbox',
				'id'             => 'ddwcsub-' . str_replace( '_', '-', $key ),
				'name'           => 'ddwcsub_' . $key,
				'label'          => $label,
				'checkbox_label' => $label,
				'description'    => $description,
				'value'          => $this->configuration[ $key ],
			];
		}

		/**
		 * Selling step.
		 *
		 * @return void
		 */
		public function selling_view() {
			$this->fields(
				[
					$this->checkbox( 'enabled', esc_html__( 'Sell subscriptions', 'devdiggers-subscriptions-for-woocommerce' ), esc_html__( 'Products with plans show a subscribe option on their page and at checkout.', 'devdiggers-subscriptions-for-woocommerce' ) ),
					[
						'type'        => 'select',
						'id'          => 'ddwcsub-default-choice',
						'name'        => 'ddwcsub_default_choice',
						'label'       => esc_html__( 'Selected by default', 'devdiggers-subscriptions-for-woocommerce' ),
						'description' => esc_html__( 'Which option is preselected on product pages.', 'devdiggers-subscriptions-for-woocommerce' ),
						'options'     => [
							'one_time'  => esc_html__( 'One-time purchase', 'devdiggers-subscriptions-for-woocommerce' ),
							'subscribe' => esc_html__( 'Subscribe & save', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'value'       => $this->configuration['default_choice'],
					],
				]
			);
		}

		/**
		 * Payments step: which enabled gateways renew automatically.
		 *
		 * @return void
		 */
		public function payments_view() {
			$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : [];
			?>
			<div class="ddfw-fields-section">
				<div class="ddfw-table-wrapper">
					<table class="widefat fixed ddfw-table">
						<thead><tr><th><?php esc_html_e( 'Payment method', 'devdiggers-subscriptions-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Renewals', 'devdiggers-subscriptions-for-woocommerce' ); ?></th></tr></thead>
						<tbody>
							<?php if ( ! $gateways ) : ?>
								<tr><td colspan="2"><?php esc_html_e( 'No payment method is enabled yet (WooCommerce › Settings › Payments).', 'devdiggers-subscriptions-for-woocommerce' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $gateways as $gateway ) : ?>
								<?php $auto = ddwcsub_payments()->gateway_supports_automatic( $gateway->id ); ?>
								<tr>
									<?php
									// Checkout titles can repeat ("PayPal" from two plugins); the method title says which plugin it is.
									$title    = wp_specialchars_decode( wp_strip_all_tags( $gateway->get_title() ), ENT_QUOTES );
									$provider = 0 === strpos( $gateway->id, 'ppcp' ) ? 'WooCommerce PayPal Payments' : wp_specialchars_decode( wp_strip_all_tags( $gateway->get_method_title() ), ENT_QUOTES );
									?>
									<td>
										<strong><?php echo esc_html( $title ); ?></strong>
										<?php if ( $provider && strtolower( $provider ) !== strtolower( $title ) ) : ?>
											<br /><span class="description"><?php echo esc_html( $provider ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( $auto ) : ?>
											<span class="ddwcsub-pill ddwcsub-pill-success"><?php esc_html_e( 'Automatic', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
											<?php if ( 0 === strpos( $gateway->id, 'stripe' ) && 'yes' !== $gateway->get_option( 'saved_cards', 'yes' ) ) : ?>
												<br /><span class="description"><?php esc_html_e( 'Turn on "Saved cards" in the Stripe settings so cards can be saved for renewals.', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
											<?php endif; ?>
										<?php else : ?>
											<span class="ddwcsub-pill ddwcsub-pill-muted"><?php esc_html_e( 'Pay link', 'devdiggers-subscriptions-for-woocommerce' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
			<?php
			$this->fields(
				[
					[
						'type'        => 'select',
						'id'          => 'ddwcsub-after-dunning',
						'name'        => 'ddwcsub_after_dunning',
						'label'       => esc_html__( 'If it stays unpaid', 'devdiggers-subscriptions-for-woocommerce' ),
						'description' => esc_html__( 'When a renewal fails, the customer is emailed a link to update the card or pay now. After the grace period, this happens.', 'devdiggers-subscriptions-for-woocommerce' ),
						'options'     => [
							'on_hold' => esc_html__( 'Put the subscription on hold', 'devdiggers-subscriptions-for-woocommerce' ),
							'cancel'  => esc_html__( 'Cancel the subscription', 'devdiggers-subscriptions-for-woocommerce' ),
						],
						'value'       => $this->configuration['after_dunning'],
					],
				]
			);
		}

		/**
		 * Portal step.
		 *
		 * @return void
		 */
		public function portal_view() {
			$this->fields(
				[
					$this->checkbox( 'allow_address', esc_html__( 'Change the delivery address', 'devdiggers-subscriptions-for-woocommerce' ), esc_html__( 'Used from the next renewal.', 'devdiggers-subscriptions-for-woocommerce' ) ),
					$this->checkbox( 'allow_payment_update', esc_html__( 'Change the payment method', 'devdiggers-subscriptions-for-woocommerce' ), esc_html__( 'Choose a saved card or add one; a failed renewal is retried with it right away.', 'devdiggers-subscriptions-for-woocommerce' ) ),
				]
			);
		}

		/**
		 * Legal step.
		 *
		 * @return void
		 */
		public function legal_view() {
			$this->fields(
				[
					$this->checkbox( 'consent_required', esc_html__( 'Consent checkbox at checkout', 'devdiggers-subscriptions-for-woocommerce' ), esc_html__( 'The customer agrees to the amount, frequency and how to cancel; the record is kept as proof (California).', 'devdiggers-subscriptions-for-woocommerce' ) ),
					$this->checkbox( 'cancel_footer_link', esc_html__( 'Cancellation link in the footer', 'devdiggers-subscriptions-for-woocommerce' ), esc_html__( 'A "cancel contracts here" page reachable without signing in. Required for German customers (§312k BGB).', 'devdiggers-subscriptions-for-woocommerce' ) ),
					$this->checkbox( 'withdrawal_enabled', esc_html__( 'EU withdrawal button', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_returns_handles_withdrawal() ? esc_html__( 'DevDiggers Returns already shows one, so ours stays hidden.', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( '"Withdraw from contract here" during the 14-day withdrawal period (EU Directive 2023/2673).', 'devdiggers-subscriptions-for-woocommerce' ) ),
				]
			);
		}

		/**
		 * Save a step.
		 *
		 * @param array $form_data name/value pairs.
		 * @return true
		 */
		public function save_fields( $form_data ) {
			foreach ( (array) $form_data as $field ) {
				if ( isset( $field['name'], $field['value'] ) && in_array( $field['name'], $this->allowed, true ) ) {
					update_option( $field['name'], $field['value'] ); // Registered sanitize callbacks run inside update_option().
				}
			}

			return true;
		}
	}
}
