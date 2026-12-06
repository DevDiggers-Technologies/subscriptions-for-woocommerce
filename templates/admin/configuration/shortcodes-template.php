<?php
/**
 * Shortcodes tab: every shortcode, ready to copy, with what it shows and where it is used.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Templates\Admin\Configuration;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Shortcodes_Template' ) ) {
	/**
	 * Shortcodes template class
	 */
	class DDWCSUB_Shortcodes_Template {
		/**
		 * Render the tab.
		 *
		 * @param array $config Configuration.
		 */
		public function __construct( $config ) {
			$general = admin_url( 'admin.php?page=ddwcsub-dashboard&menu=configuration&tab=general' );
			?>
			<hr class="wp-header-end" />
			<div class="ddfw-fields-section ddwcsub-integrations ddwcsub-shortcodes">
				<?php
				ddfw_fields_heading(
					[
						'heading'     => __( 'Shortcodes', 'devdiggers-subscriptions-for-woocommerce' ),
						'description' => __( 'Copy a shortcode and paste it into any page, post or page builder. The customer pages below were created for you when the plugin was activated.', 'devdiggers-subscriptions-for-woocommerce' ),
					]
				);

				$this->render_row(
					[
						'title' => __( 'Subscribe box', 'devdiggers-subscriptions-for-woocommerce' ),
						'intro' => __( 'A product\'s subscribe options and Add to cart button, for landing pages and page builders.', 'devdiggers-subscriptions-for-woocommerce' ),
						'code'  => '[ddwcsub_subscribe id="123"]',
						'cards' => [
							[ 'id', __( 'The product ID (Products > hover a product). Leave it out to use the product of the page it is on.', 'devdiggers-subscriptions-for-woocommerce' ) ],
							[ __( 'Also on product pages', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Product pages, WooCommerce\'s [product_page] shortcode and page builder Add to cart widgets show the plan picker without any shortcode.', 'devdiggers-subscriptions-for-woocommerce' ) ],
						],
					]
				);

				$this->render_row(
					[
						'title'   => __( 'Cancellation page', 'devdiggers-subscriptions-for-woocommerce' ),
						'intro'   => __( 'Anyone can cancel a subscription here without signing in, as German law requires (§312k BGB). No save offers are shown on this page.', 'devdiggers-subscriptions-for-woocommerce' ),
						'code'    => '[ddwcsub_cancel_contract]',
						'page_id' => absint( $config['cancel_page_id'] ),
						'general' => $general,
						'cards'   => [
							[ __( 'How it works', 'devdiggers-subscriptions-for-woocommerce' ), __( 'The customer fills in a short form, confirms with one button and gets a confirmation email.', 'devdiggers-subscriptions-for-woocommerce' ) ],
							[ __( 'Footer link', 'devdiggers-subscriptions-for-woocommerce' ), __( 'Configuration > Reminders & Legal can add a "Cancel contract" link to every page.', 'devdiggers-subscriptions-for-woocommerce' ) ],
						],
					]
				);
				?>
			</div>
			<?php
		}

		/**
		 * One shortcode.
		 *
		 * @param array $row title, intro, code, cards, and for page shortcodes page_id + general (settings URL).
		 * @return void
		 */
		protected function render_row( $row ) {
			$tag = trim( strtok( $row['code'], ' ]' ), '[' );
			?>
			<div class="ddwcsub-integration is-active">
				<div class="ddwcsub-integration-hero">
					<div class="ddwcsub-integration-title">
						<h2><?php echo esc_html( $row['title'] ); ?></h2>
						<p><?php echo esc_html( $row['intro'] ); ?></p>
					</div>
					<?php if ( isset( $row['page_id'] ) ) : ?>
						<div class="ddwcsub-integration-actions">
							<?php
							// Not has_shortcode(): our shortcodes are only registered on the storefront, not in wp-admin.
							$page = $row['page_id'] ? get_post( $row['page_id'] ) : null;

							if ( $page && 'publish' === $page->post_status && preg_match( '/\[' . preg_quote( $tag, '/' ) . '[\s\]]/', $page->post_content ) ) :
								?>
								<mark class="ddwcsub-status ddwcsub-status-active"><?php esc_html_e( 'In use', 'devdiggers-subscriptions-for-woocommerce' ); ?></mark>
								<a class="button" href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( get_the_title( $page ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'devdiggers-subscriptions-for-woocommerce' ); ?></span></a>
							<?php else : ?>
								<mark class="ddwcsub-status ddwcsub-status-pending"><?php echo esc_html( $page ? __( 'Shortcode missing on the page', 'devdiggers-subscriptions-for-woocommerce' ) : __( 'No page chosen', 'devdiggers-subscriptions-for-woocommerce' ) ); ?></mark>
								<a class="button" href="<?php echo esc_url( $row['general'] ); ?>"><?php esc_html_e( 'Choose page', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
				<?php
				/* translators: %s: shortcode name, e.g. Subscribe box */
				ddwcsub_copy_field( $row['code'], sprintf( __( 'Copy the %s shortcode', 'devdiggers-subscriptions-for-woocommerce' ), $row['title'] ) );
				?>
				<div class="ddwcsub-integration-cards">
					<?php foreach ( $row['cards'] as $card ) : ?>
						<div class="ddwcsub-integration-card">
							<h3><?php echo esc_html( $card[0] ); ?></h3>
							<p><?php echo esc_html( $card[1] ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		}
	}
}
