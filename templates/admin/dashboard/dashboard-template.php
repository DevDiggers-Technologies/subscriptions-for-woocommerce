<?php
/**
 * Dashboard template: subscription analytics rendered through the shared devdiggers-framework dashboard builder.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

namespace DDWCSubscriptions\Templates\Admin\Dashboard;

use DDWCSubscriptions\Helper\Dashboard\DDWCSUB_Dashboard_Helper;
use DevDiggers\Framework\Includes\DDFW_Dashboard;
use DevDiggers\Framework\Includes\DDFW_Dashboard_Data;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCSUB_Dashboard_Template' ) ) {
	/**
	 * Dashboard template class
	 */
	class DDWCSUB_Dashboard_Template {
		/**
		 * Helper.
		 *
		 * @var DDWCSUB_Dashboard_Helper
		 */
		protected $helper;

		/**
		 * Range: from, to (UTC), label.
		 *
		 * @var array
		 */
		protected $range;

		/**
		 * Range as the date filter shows it: from, to (site dates), label, key.
		 *
		 * @var array
		 */
		protected $date;

		/**
		 * Filters: currency ('' = all) and product (0 = all).
		 *
		 * @var array
		 */
		protected $filter = [
			'currency' => '',
			'product'  => 0,
		];

		/**
		 * Choices of the filters: currency => label, product ID => name.
		 *
		 * @var array
		 */
		protected $choices = [];

		/**
		 * Metrics of the range.
		 *
		 * @var array
		 */
		protected $metrics;

		/**
		 * Construct
		 */
		public function __construct() {
			if ( ! class_exists( '\DevDiggers\Framework\Includes\DDFW_Dashboard' ) ) {
				return;
			}

			$this->helper = new DDWCSUB_Dashboard_Helper();

			if ( ! $this->helper->has_subscriptions() ) {
				ddfw_print_empty_state(
					[
						'title'       => __( 'No subscriptions yet', 'devdiggers-subscriptions-for-woocommerce' ),
						'description' => __( 'MRR, churn, renewals and retention will show here once customers subscribe. Turn on subscriptions in a product\'s Subscription panel to start selling.', 'devdiggers-subscriptions-for-woocommerce' ),
						'button_url'  => admin_url( 'edit.php?post_type=product' ),
						'button_text' => __( 'Go to products', 'devdiggers-subscriptions-for-woocommerce' ),
					]
				);
				return;
			}

			$this->read_filters();

			$range         = DDFW_Dashboard_Data::get_date_range(); // Any range from the date filter; this month by default.
			$this->date    = $range;
			$this->range   = [
				'from'  => get_gmt_from_date( $range['from'] . ' 00:00:00' ),
				'to'    => get_gmt_from_date( $range['to'] . ' 23:59:59' ),
				'label' => $range['label'],
			];
			$this->metrics = $this->helper->remember(
				'ddwcsub_dashboard_' . md5( $this->range['from'] . $this->range['to'] . wp_json_encode( $this->filter ) ),
				function () {
					return $this->helper->get_metrics( $this->range['from'], $this->range['to'] );
				}
			);

			$this->render();
		}

		/**
		 * Product and currency filters from the request, kept only when they match a choice.
		 *
		 * @return void
		 */
		protected function read_filters() {
			$currencies = $this->helper->get_currency_options();
			$products   = [];

			foreach ( $this->helper->get_product_options() as $product ) {
				$products[ $product['id'] ] = $product['name'];
			}

			// The filter form carries the nonce; any other visit shows every currency and product.
			$ok       = isset( $_GET['ddwcsub_dash_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ddwcsub_dash_nonce'] ) ), 'ddwcsub_dashboard_filter' );
			$currency = $ok && isset( $_GET['ddwcsub_currency'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['ddwcsub_currency'] ) ) ) : '';
			$product  = $ok && isset( $_GET['ddwcsub_product'] ) ? absint( $_GET['ddwcsub_product'] ) : 0;

			$this->filter  = [
				'currency' => in_array( $currency, $currencies, true ) ? $currency : '',
				'product'  => isset( $products[ $product ] ) ? $product : 0,
			];
			$this->choices = [
				'currency' => $currencies,
				'product'  => $products,
			];

			$this->helper->set_segment( $this->filter['currency'], $this->filter['product'] );
		}

		/**
		 * Filters shown beside the date picker. The currency filter shows only when there is more than one currency.
		 *
		 * @return array
		 */
		protected function header_filters() {
			$filters = [];

			if ( count( $this->choices['currency'] ) > 1 ) {
				$filters[] = [
					'name'    => 'ddwcsub_currency',
					'label'   => __( 'Currency', 'devdiggers-subscriptions-for-woocommerce' ),
					'options' => [ '' => __( 'All currencies', 'devdiggers-subscriptions-for-woocommerce' ) ] + array_combine( $this->choices['currency'], $this->choices['currency'] ),
					'value'   => $this->filter['currency'],
				];
			}

			if ( $this->choices['product'] ) {
				$filters[] = [
					'name'    => 'ddwcsub_product',
					'label'   => __( 'Product', 'devdiggers-subscriptions-for-woocommerce' ),
					'options' => [ 0 => __( 'All products', 'devdiggers-subscriptions-for-woocommerce' ) ] + $this->choices['product'],
					'value'   => $this->filter['product'],
				];
			}

			return $filters;
		}

		/**
		 * Price in the filtered currency, or the store currency.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		protected function price( $amount ) {
			return wc_price( $amount, $this->filter['currency'] ? [ 'currency' => $this->filter['currency'] ] : [] );
		}

		/**
		 * Percent change, null when there was nothing before.
		 *
		 * @param float|null $now Now.
		 * @param float|null $before Before.
		 * @return float|null
		 */
		protected function change( $now, $before ) {
			return $before ? 100 * ( (float) $now - $before ) / $before : null;
		}

		/**
		 * Percent text or "–".
		 *
		 * @param float|null $value Value.
		 * @return string
		 */
		protected function percent( $value ) {
			return null === $value ? '–' : number_format_i18n( $value, 1 ) . '%';
		}

		/**
		 * Card icon.
		 *
		 * @param string $paths SVG paths.
		 * @return string
		 */
		protected function icon( $paths ) {
			return '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
		}

		/**
		 * Render.
		 *
		 * @return void
		 */
		protected function render() {
			$m        = $this->metrics;
			$h        = $this->helper;
			$from     = $this->range['from'];
			$to       = $this->range['to'];
			$label    = $this->range['label'];
			$length   = ddwcsub_ts( $to ) - ddwcsub_ts( $from ) + 1;
			$prev     = [ ddwcsub_gmt( ddwcsub_ts( $from ) - $length ), ddwcsub_gmt( ddwcsub_ts( $from ) - 1 ) ];
			$new_prev = $h->get_new_count( $prev[0], $prev[1] );
			$rate_old = $h->get_churn_rate( $prev[0], $prev[1] );
			$rescued  = $h->get_recovered( $from, $to );
			$rescued0 = $h->get_recovered( $prev[0], $prev[1] );

			new DDFW_Dashboard(
				[
					'columns'       => 5,
					'header'        => [
						'date_range'       => $this->date,
						'filters'          => $this->header_filters(),
						// Rides along in the filter form, so read_filters() only trusts a submitted form.
						'date_filter_extra' => [ 'ddwcsub_dash_nonce' => wp_create_nonce( 'ddwcsub_dashboard_filter' ) ],
						/* translators: %s: current user display name. */
						'welcome'  => esc_html__( 'Welcome back, %s! 👋🏻', 'devdiggers-subscriptions-for-woocommerce' ),
						'subtitle' => esc_html__( 'Here is how your recurring revenue, renewals and retention are going.', 'devdiggers-subscriptions-for-woocommerce' ),
						'actions'  => [
							[
								'label'   => esc_html__( 'View subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
								'url'     => admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions' ),
								'primary' => true,
							],
						],
					],
					'summary_cards' => [
						[
							'title'       => esc_html__( 'MRR', 'devdiggers-subscriptions-for-woocommerce' ),
							'value'       => $this->price( $m['mrr'] ),
							'value_type'  => 'html',
							'change'      => $this->change( $m['mrr'], $m['mrr_start'] ),
							'is_positive' => $m['mrr'] >= $m['mrr_start'],
							'previous'    => $this->price( $m['mrr_start'] ),
							/* translators: %s: annual run rate (MRR x 12) */
							'note'        => sprintf( __( 'ARR %s', 'devdiggers-subscriptions-for-woocommerce' ), $this->price( 12 * $m['mrr'] ) ),
							'icon'        => $this->icon( '<path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/>' ),
						],
						[
							'title' => esc_html__( 'Active subscribers', 'devdiggers-subscriptions-for-woocommerce' ),
							'value' => $m['active'],
							'icon'  => $this->icon( '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M17 11a3 3 0 1 0 0-6M22 21a6 6 0 0 0-4-5.7"/>' ),
						],
						[
							'title'       => esc_html__( 'New subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
							'value'       => $m['new'],
							'change'      => $this->change( $m['new'], $new_prev ),
							'is_positive' => $m['new'] >= $new_prev,
							'previous'    => number_format_i18n( $new_prev ),
							'icon'        => $this->icon( '<path d="M12 5v14M5 12h14"/>' ),
						],
						[
							'title'       => esc_html__( 'Churn rate', 'devdiggers-subscriptions-for-woocommerce' ),
							'value'       => $this->percent( $m['churn_rate'] ),
							'value_type'  => 'text',
							'change'      => $this->change( $m['churn_rate'], $rate_old ),
							'is_positive' => (float) $m['churn_rate'] <= (float) $rate_old,
							'previous'    => $this->percent( $rate_old ),
							/* translators: %s: number of churned subscriptions */
							'note'        => esc_html( sprintf( __( '%s ended', 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $m['churned'] ) ) ),
							'icon'        => $this->icon( '<path d="M3 7l6 6 4-4 8 8"/><path d="M14 17h7v-7"/>' ),
						],
						[
							'title'       => esc_html__( 'Recovered revenue', 'devdiggers-subscriptions-for-woocommerce' ),
							'value'       => $this->price( $rescued['amount'] ),
							'value_type'  => 'html',
							'change'      => $this->change( $rescued['amount'], $rescued0['amount'] ),
							'is_positive' => $rescued['amount'] >= $rescued0['amount'],
							'previous'    => $this->price( $rescued0['amount'] ),
							/* translators: %s: number of renewals paid after a failed attempt */
							'note'        => esc_html( sprintf( _n( '%s renewal paid after a failed attempt', '%s renewals paid after a failed attempt', $rescued['count'], 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $rescued['count'] ) ) ),
							'icon'        => $this->icon( '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>' ),
						],
					],
					'charts'        => [
						[
							'id'           => 'revenue',
							'title'        => esc_html__( 'Subscription revenue', 'devdiggers-subscriptions-for-woocommerce' ),
							'date_label'   => $label,
							'full_width'   => true,
							'type'         => 'line',
							'data'         => $h->get_revenue_series( $from, $to ),
							'x_key'        => 'date',
							'value_format' => 'currency',
							'series'       => [
								[
									'key'   => 'renewal',
									'label' => esc_html__( 'Renewals', 'devdiggers-subscriptions-for-woocommerce' ),
									'color' => '#0256ff',
								],
								[
									'key'   => 'parent',
									'label' => esc_html__( 'New subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
									'color' => '#0a7a3d',
								],
							],
							'empty'        => [
								'title' => esc_html__( 'No subscription revenue yet', 'devdiggers-subscriptions-for-woocommerce' ),
								'desc'  => esc_html__( 'Paid sign-ups and renewals will show here.', 'devdiggers-subscriptions-for-woocommerce' ),
							],
						],
						[
							'id'         => 'new-churned',
							'title'      => esc_html__( 'New vs churned', 'devdiggers-subscriptions-for-woocommerce' ),
							'date_label' => $label,
							'full_width' => true,
							'type'       => 'bar',
							'data'       => $h->get_new_vs_churned_series( $from, $to ),
							'x_key'      => 'date',
							'series'     => [
								[
									'key'   => 'new',
									'label' => esc_html__( 'New', 'devdiggers-subscriptions-for-woocommerce' ),
									'color' => '#0a7a3d',
								],
								[
									'key'   => 'churned',
									'label' => esc_html__( 'Churned', 'devdiggers-subscriptions-for-woocommerce' ),
									'color' => '#b42318',
								],
							],
							'empty'      => [
								'title' => esc_html__( 'No sign-ups or cancellations', 'devdiggers-subscriptions-for-woocommerce' ),
								'desc'  => esc_html__( 'New and ended subscriptions in this period will show here.', 'devdiggers-subscriptions-for-woocommerce' ),
							],
						],
					],
					'widgets'       => [
						[
							'title' => esc_html__( 'Status mix', 'devdiggers-subscriptions-for-woocommerce' ),
							'width' => 'half',
							'chart' => [
								'id'    => 'status-mix',
								'type'  => 'doughnut',
								'data'  => $h->get_status_mix(),
								'empty' => [
									'title' => esc_html__( 'No subscriptions yet', 'devdiggers-subscriptions-for-woocommerce' ),
									'desc'  => esc_html__( 'Each status will show here with its share.', 'devdiggers-subscriptions-for-woocommerce' ),
								],
							],
						],
						[
							'title'  => esc_html__( 'Upcoming renewals', 'devdiggers-subscriptions-for-woocommerce' ),
							'width'  => 'half',
							'render' => [ $this, 'render_upcoming' ],
						],
						[
							'title'  => esc_html__( 'MRR movement', 'devdiggers-subscriptions-for-woocommerce' ),
							'width'  => 'half',
							'render' => [ $this, 'render_mrr_movement' ],
						],
						[
							'title'  => esc_html__( 'Why subscriptions ended', 'devdiggers-subscriptions-for-woocommerce' ),
							'width'  => 'half',
							'render' => [ $this, 'render_churn_reasons' ],
						],
						[
							'title'  => esc_html__( 'Reports', 'devdiggers-subscriptions-for-woocommerce' ),
							'width'  => 'full',
							'render' => [ $this, 'render_pro_reports' ],
						],
					],
				]
			);
		}

		/**
		 * Pro reports teaser.
		 *
		 * @return void
		 */
		public function render_pro_reports() {
			?>
			<p class="ddwcsub-pro-lead"><?php echo wp_kses_post( ddfw_get_pro_tag() ); ?> <?php esc_html_e( 'See what drives growth and churn with full subscription reports.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
			<ul class="ddwcsub-pro-list">
				<li><?php esc_html_e( 'Cohort retention and net revenue retention', 'devdiggers-subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Lifetime value and revenue per subscriber', 'devdiggers-subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Renewal health: renewals at risk of failing, before they are due', 'devdiggers-subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Revenue forecast for the coming months and cancellations saved by retention offers', 'devdiggers-subscriptions-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Compare any two periods and export to CSV', 'devdiggers-subscriptions-for-woocommerce' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="<?php echo esc_url( ddwcsub_get_pro_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'devdiggers-subscriptions-for-woocommerce' ); ?></a></p>
			<?php
		}

		/**
		 * MRR movement of the range: what new, returning and upgraded subscriptions added and what ended and downgraded
		 * subscriptions took away.
		 *
		 * @return void
		 */
		public function render_mrr_movement() {
			$movement = $this->helper->get_mrr_movement( $this->range['from'], $this->range['to'] );
			$labels   = [
				'new'          => __( 'New', 'devdiggers-subscriptions-for-woocommerce' ),
				'expansion'    => __( 'Expansion', 'devdiggers-subscriptions-for-woocommerce' ),
				'reactivation' => __( 'Reactivation', 'devdiggers-subscriptions-for-woocommerce' ),
				'contraction'  => __( 'Contraction', 'devdiggers-subscriptions-for-woocommerce' ),
				'churn'        => __( 'Churn', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			$items    = [];

			if ( array_filter( $movement ) ) {
				foreach ( $labels as $type => $label ) {
					$items[] = [
						'title'       => $label,
						'value'       => $this->price( $movement[ $type ] ),
						'value_class' => $movement[ $type ] > 0 ? 'positive' : ( $movement[ $type ] < 0 ? 'negative' : '' ),
					];
				}

				$items[] = [
					'title' => __( 'Net change', 'devdiggers-subscriptions-for-woocommerce' ),
					'value' => $this->price( array_sum( $movement ) ),
				];
			}

			DDFW_Dashboard::render_list( $items, __( 'No MRR changes in this period.', 'devdiggers-subscriptions-for-woocommerce' ), false );
		}

		/**
		 * Why subscriptions ended in the range: cancel reasons the customers picked, failed payments and finished terms.
		 *
		 * @return void
		 */
		public function render_churn_reasons() {
			$labels = wp_list_pluck( ddwcsub_get_reasons( false ), 'label' );
			$labels = array_merge(
				$labels,
				[
					'payment_failed' => __( 'Payment failed', 'devdiggers-subscriptions-for-woocommerce' ),
					'expired'        => __( 'Term ended', 'devdiggers-subscriptions-for-woocommerce' ),
					''               => __( 'No reason given', 'devdiggers-subscriptions-for-woocommerce' ),
				]
			);
			$items  = [];

			foreach ( $this->helper->get_churn_reasons( $this->range['from'], $this->range['to'] ) as $reason => $count ) {
				$items[] = [
					'title' => isset( $labels[ $reason ] ) ? $labels[ $reason ] : ucfirst( str_replace( [ '_', '-' ], ' ', $reason ) ), // A reason since removed from the settings.
					'value' => esc_html( number_format_i18n( $count ) ),
				];
			}

			DDFW_Dashboard::render_list( $items, __( 'No subscriptions ended in this period.', 'devdiggers-subscriptions-for-woocommerce' ), false );
		}

		/**
		 * Subscription screen URL.
		 *
		 * @param int $id Subscription ID.
		 * @return string
		 */
		protected function subscription_url( $id ) {
			return admin_url( 'admin.php?page=ddwcsub-dashboard&menu=subscriptions&subscription-id=' . absint( $id ) );
		}

		/**
		 * Upcoming renewals (next 30 days).
		 *
		 * @return void
		 */
		public function render_upcoming() {
			$items    = [];
			$upcoming = $this->metrics['upcoming'];

			if ( $upcoming['count'] ) {
				?>
				<p class="ddwcsub-upcoming-total">
					<?php
					/* translators: 1: number of renewal charges, 2: expected revenue */
					echo wp_kses_post( sprintf( _n( '%1$s renewal charge expected in the next 30 days, %2$s in total.', '%1$s renewal charges expected in the next 30 days, %2$s in total.', $upcoming['count'], 'devdiggers-subscriptions-for-woocommerce' ), number_format_i18n( $upcoming['count'] ), $this->price( $upcoming['revenue'] ) ) );
					?>
				</p>
				<?php
			}

			foreach ( array_slice( $this->metrics['upcoming']['rows'], 0, 8 ) as $row ) {
				$subscription = ddwcsub_get_subscription( $row['id'] );

				if ( ! $subscription ) {
					continue;
				}

				$items[] = [
					'title' => $subscription->get_title(),
					/* translators: 1: date of the next charge, 2: number of charges */
					'meta'  => sprintf( _n( '%1$s · %2$s charge', '%1$s · %2$s charges', $row['charges'], 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( $row['next'] ), number_format_i18n( $row['charges'] ) ),
					'value' => wc_price( $row['amount'], [ 'currency' => $subscription->get_currency() ] ),
					'url'   => $this->subscription_url( $row['id'] ),
				];
			}

			DDFW_Dashboard::render_list( $items, __( 'No renewals in the next 30 days.', 'devdiggers-subscriptions-for-woocommerce' ), false );
		}
	}
}
