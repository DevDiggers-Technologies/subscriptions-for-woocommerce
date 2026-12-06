<?php
/**
 * Plugin Name: DevDiggers Subscriptions for WooCommerce
 * Description: Sell subscriptions and subscribe-and-save products with automatic Stripe and PayPal renewals, free trials, sign-up fees, failed-payment recovery and a customer self-service area in My Account.
 * Plugin URI: https://devdiggers.com/product/woocommerce-subscriptions-plugin/
 * Author: DevDiggers
 * Author URI: https://devdiggers.com/
 * Version: 1.0.0
 * Text Domain: devdiggers-subscriptions-for-woocommerce
 * Domain Path: /i18n
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * WC requires at least: 9.0
 * WC tested up to: 11.3
 * DevDiggersPrefix: ddwcsub
 * Requires Plugins: woocommerce
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package DevDiggers Subscriptions for WooCommerce
 */

// ddwcsub: DevDiggers Subscriptions for WooCommerce.

use DDWCSubscriptions\Includes\DDWCSUB_File_Handler;

defined( 'ABSPATH' ) || exit();

/**
 * Point the plugin constants at this directory.
 *
 * @return void
 */
function ddwcsub_free_define_constants() {
	defined( 'DDWCSUB_PLUGIN_FILE' ) || define( 'DDWCSUB_PLUGIN_FILE', plugin_dir_path( __FILE__ ) );
	defined( 'DDWCSUB_PLUGIN_URL' ) || define( 'DDWCSUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
	defined( 'DDWCSUB_PLUGIN_BASENAME' ) || define( 'DDWCSUB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
	// ponytail: its own schema marker, so Pro sees a different value after an upgrade and creates the tables Free leaves out.
}

if ( ! class_exists( 'DDWCSUB_Free_Init' ) ) {
	/**
	 * Free plugin bootstrap.
	 */
	final class DDWCSUB_Free_Init {
		/**
		 * Instance variable
		 *
		 * @var DDWCSUB_Free_Init|null
		 */
		private static $instance = null;

		/**
		 * Class constructor
		 */
		public function __construct() {
			// Priority 4: Free hooks in on plugins_loaded, after WooCommerce added its own init:5 callbacks (some build the gateway list there).
			add_action( 'init', [ $this, 'ddwcsub_init' ], 4 );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'ddwcsub_plugin_settings_link' ] );
			add_filter( 'plugin_row_meta', [ $this, 'ddwcsub_plugin_row_meta' ], 10, 2 );
		}

		/**
		 * Create a plugin instance.
		 *
		 * @return static
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();

				do_action( 'ddwcsub_loaded' );
			}

			return self::$instance;
		}

		/**
		 * Init function
		 *
		 * @return void
		 */
		public function ddwcsub_init() {
			if ( ! class_exists( 'WooCommerce' ) ) {
				add_action(
					'admin_notices',
					function () {
						?>
						<div class="error">
							<p>
								<?php
								/* translators: %1$s: opening link tag, %2$s: closing link tag */
								printf( esc_html__( 'DevDiggers Subscriptions for WooCommerce is activated but not effective. It requires %1$sWooCommerce%2$s.', 'devdiggers-subscriptions-for-woocommerce' ), '<a href="' . esc_url( 'https://wordpress.org/plugins/woocommerce/' ) . '" target="_blank">', '</a>' );
								?>
							</p>
						</div>
						<?php
					}
				);
				return;
			}

			require_once DDWCSUB_PLUGIN_FILE . 'autoload/autoload.php';
			require_once DDWCSUB_PLUGIN_FILE . 'includes/global-functions.php';
			require_once DDWCSUB_PLUGIN_FILE . 'includes/install.php';
			require_once DDWCSUB_PLUGIN_FILE . 'includes/globals-variables.php';

			// Set on activation; tables and pages need WooCommerce loaded, so the install runs here once.
			if ( get_option( 'ddwcsub_run_install' ) ) {
				DDWCSUB_Install::ddwcsub_run_install();
			}

			// Development builds only: the test gateway and the time-travel command live in dev/, which .distignore drops.
			if ( 'production' !== wp_get_environment_type() && file_exists( DDWCSUB_PLUGIN_FILE . 'dev/dev-loader.php' ) ) {
				require_once DDWCSUB_PLUGIN_FILE . 'dev/dev-loader.php';
			}

			new DDWCSUB_File_Handler();

			// Review notice on our own screens only (and its dismiss request).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
			$our_page = isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'ddwcsub' );

			if ( is_admin() && ( $our_page || wp_doing_ajax() ) && class_exists( '\DevDiggers\Framework\Includes\DDFW_Review_Notice' ) ) {
				new \DevDiggers\Framework\Includes\DDFW_Review_Notice(
					[
						'plugin_name'   => esc_html__( 'DevDiggers Subscriptions for WooCommerce', 'devdiggers-subscriptions-for-woocommerce' ),
						'plugin_prefix' => 'ddwcsub',
						'review_url'    => 'https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/reviews/#new-post',
					]
				);
			}
		}

		/**
		 * Plugin settings link
		 *
		 * @param array $links Links Array.
		 * @return array
		 */
		public function ddwcsub_plugin_settings_link( $links ) {
			ob_start();
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard' ) ); ?>"><?php esc_html_e( 'Dashboard', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			|
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ddwcsub-dashboard&menu=configuration' ) ); ?>"><?php esc_html_e( 'Configuration', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			|
			<a href="<?php echo esc_url( 'https://devdiggers.com/product/woocommerce-subscriptions-plugin/' ); ?>" style="color: #0256ff; font-weight: bold;" target="_blank"><?php esc_html_e( 'Upgrade to Pro', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
			<?php
			array_unshift( $links, ob_get_clean() );
			return $links;
		}

		/**
		 * Five-star link to the reviews of the free plugin on WordPress.org.
		 *
		 * @return string
		 */
		public static function ddwcsub_get_review_link() {
			return '<a href="https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/reviews/#new-post" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Review', 'devdiggers-subscriptions-for-woocommerce' ) . '" aria-label="' . esc_attr__( 'Review on WordPress.org', 'devdiggers-subscriptions-for-woocommerce' ) . '"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 192 32" height="10"><path d="M16 26.534L6.111 32 8 20.422l-8-8.2 11.056-1.688L16 0l4.944 10.534L32 12.223l-8 8.2L25.889 32zm40 0L46.111 32 48 20.422l-8-8.2 11.056-1.688L56 0l4.944 10.534L72 12.223l-8 8.2L65.889 32zm40 0L86.111 32 88 20.422l-8-8.2 11.056-1.688L96 0l4.944 10.534L112 12.223l-8 8.2L105.889 32zm40 0L126.111 32 128 20.422l-8-8.2 11.056-1.688L136 0l4.944 10.534L152 12.223l-8 8.2L145.889 32zm40 0L166.111 32 168 20.422l-8-8.2 11.056-1.688L176 0l4.944 10.534L192 12.223l-8 8.2L185.889 32z" fill="#F5A623" fill-rule="evenodd"/></svg></a>';
		}

		/**
		 * Plugin row links: support, docs, review.
		 *
		 * @param array  $links Links.
		 * @param string $file File name.
		 * @return array
		 */
		public function ddwcsub_plugin_row_meta( $links, $file ) {
			if ( plugin_basename( __FILE__ ) === $file ) {
				$links = array_merge(
					$links,
					[
						'support'       => '<a href="https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>',
						'documentation' => '<a href="https://docs.devdiggers.com/woocommerce-subscriptions/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>',
						'review'        => '<a href="https://wordpress.org/support/plugin/devdiggers-subscriptions-for-woocommerce/reviews/#new-post" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a review', 'devdiggers-subscriptions-for-woocommerce' ) . '</a>',
					]
				);
			}

			return $links;
		}
	}
}

// Load Free only when Pro is not running (Pro builds on top of Free and brings its own copy).
add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( 'DDWCSUB_Init' ) ) {
			return;
		}

		ddwcsub_free_define_constants();
		DDWCSUB_Free_Init::get_instance();

		// Load DevDiggers Framework if not loaded already.
		if ( ! defined( 'DDFW_LOADED' ) && file_exists( DDWCSUB_PLUGIN_FILE . 'devdiggers-framework/init.php' ) ) {
			$should_load = true;

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing input.
			if ( ! empty( $_GET['page'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing input.
				$current_page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
				$prefix       = explode( '-', $current_page )[0];

				if ( 0 === strpos( $prefix, 'ddwc' ) || 0 === strpos( $prefix, 'ddwp' ) ) {
					$pro_class  = strtoupper( $prefix ) . '_Init';
					$free_class = strtoupper( $prefix ) . '_Free_Init';

					// Yield to a sibling DevDiggers plugin except on this plugin's own pages.
					if ( class_exists( $free_class ) && ! class_exists( $pro_class ) && 'ddwcsub' !== $prefix ) {
						$should_load = false;
					}
				}
			}

			if ( $should_load ) {
				require DDWCSUB_PLUGIN_FILE . 'devdiggers-framework/init.php';
			}
		}
	},
	0 // ponytail: before older DevDiggers plugins (priority 1) claim DDFW_LOADED with a copy that cannot pick the newest framework.
);

// For HPOS and block checkout compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		ddwcsub_free_define_constants();
		require_once __DIR__ . '/includes/install.php';
		DDWCSUB_Install::ddwcsub_on_plugin_activation();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		require_once __DIR__ . '/includes/install.php';
		DDWCSUB_Install::ddwcsub_on_plugin_deactivation();
	}
);
