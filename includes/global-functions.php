<?php
/**
 * Global helper functions
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Subscription_Helper;
use DDWCSubscriptions\Helper\Subscription\DDWCSUB_Actions_Helper;
use DDWCSubscriptions\Helper\Store\DDWCSUB_Store_Adapter_Interface;
use DDWCSubscriptions\Helper\Store\DDWCSUB_WooCommerce_Store_Adapter;
use DDWCSubscriptions\Includes\Payments\DDWCSUB_Payment_Registry;

defined( 'ABSPATH' ) || exit();

if ( ! function_exists( 'ddwcsub_get_pro_url' ) ) {
	/**
	 * Where the Pro version is sold.
	 *
	 * @return string
	 */
	function ddwcsub_get_pro_url() {
		return 'https://devdiggers.com/product/woocommerce-subscriptions-plugin/';
	}
}

if ( ! function_exists( 'ddwcsub_get_upgrade_card' ) ) {
	/**
	 * Upgrade to Pro card (framework design) with an optional screenshot from assets/images/pro/.
	 *
	 * @param string $image Image file name in assets/images/pro/, empty for none.
	 * @param array  $args  Card arguments: title, description, features.
	 * @return string
	 */
	function ddwcsub_get_upgrade_card( $image, $args ) {
		if ( ! function_exists( 'ddfw_get_upgrade_to_pro_section' ) ) {
			return '';
		}

		$path = 'assets/images/pro/' . $image;

		return ddfw_get_upgrade_to_pro_section(
			array_merge(
				$args,
				[
					'image_url'   => $image && file_exists( DDWCSUB_PLUGIN_FILE . $path ) ? DDWCSUB_PLUGIN_URL . $path : '',
					'upgrade_url' => ddwcsub_get_pro_url(),
				]
			)
		);
	}
}

if ( ! function_exists( 'ddwcsub_now' ) ) {
	/**
	 * Current UTC timestamp for every billing decision. The development time-travel command moves it through the
	 * `ddwcsub_now` filter; production builds do not ship that command.
	 *
	 * @return int
	 */
	function ddwcsub_now() {
		return (int) apply_filters( 'ddwcsub_now', time() );
	}
}

if ( ! function_exists( 'ddwcsub_gmt' ) ) {
	/**
	 * MySQL UTC datetime for a timestamp (default now).
	 *
	 * @param int|null $timestamp Timestamp.
	 * @return string
	 */
	function ddwcsub_gmt( $timestamp = null ) {
		return gmdate( 'Y-m-d H:i:s', null === $timestamp ? ddwcsub_now() : (int) $timestamp );
	}
}

if ( ! function_exists( 'ddwcsub_item_meta_for_display' ) ) {
	/**
	 * The details of a subscription item a person should see (variation attributes). Shipping and fee
	 * items keep only technical data (method IDs, taxes), so they show none.
	 *
	 * @param array $item Subscription item.
	 * @return array label => value
	 */
	function ddwcsub_item_meta_for_display( $item ) {
		if ( 'line' !== ( isset( $item['type'] ) ? $item['type'] : 'line' ) ) {
			return [];
		}

		$shown = [];
		// The plan text copied from the order item at checkout ("Every month · 14-day free trial") describes the
		// purchase; on the subscription the schedule is shown on its own, so the copy only repeats it.
		$plan_label = __( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' );

		foreach ( isset( $item['meta'] ) ? (array) $item['meta'] : [] as $key => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value && '_' !== substr( (string) $key, 0, 1 ) && ! in_array( $key, [ 'unit_taxes', 'plan', $plan_label ], true ) ) {
				// Attribute taxonomies were stored by slug at checkout ("pa_color" => "green"): show their names.
				$taxonomy = 0 === strpos( (string) $key, 'attribute_' ) ? substr( (string) $key, 10 ) : (string) $key;

				if ( taxonomy_exists( $taxonomy ) ) {
					$term  = get_term_by( 'slug', (string) $value, $taxonomy );
					$value = $term ? $term->name : $value;
					$key   = wc_attribute_label( $taxonomy );
				} elseif ( taxonomy_exists( wc_attribute_taxonomy_name( (string) $key ) ) ) {
					// Older swaps stored the label with the slug ("Color" => "red").
					$term  = get_term_by( 'slug', (string) $value, wc_attribute_taxonomy_name( (string) $key ) );
					$value = $term ? $term->name : $value;
				}

				$shown[ $key ] = $value;
			}
		}

		return $shown;
	}
}

if ( ! function_exists( 'ddwcsub_decline_label' ) ) {
	/**
	 * A gateway decline code as words people read: "insufficient_funds" → "Insufficient funds".
	 *
	 * @param string $code Decline code.
	 * @return string
	 */
	function ddwcsub_decline_label( $code ) {
		$labels = [
			'insufficient_funds'      => __( 'Insufficient funds', 'devdiggers-subscriptions-for-woocommerce' ),
			'card_declined'           => __( 'Card declined', 'devdiggers-subscriptions-for-woocommerce' ),
			'generic_decline'         => __( 'Card declined', 'devdiggers-subscriptions-for-woocommerce' ),
			'expired_card'            => __( 'Card expired', 'devdiggers-subscriptions-for-woocommerce' ),
			'incorrect_cvc'           => __( 'Wrong security code', 'devdiggers-subscriptions-for-woocommerce' ),
			'lost_card'               => __( 'Card reported lost', 'devdiggers-subscriptions-for-woocommerce' ),
			'stolen_card'             => __( 'Card reported stolen', 'devdiggers-subscriptions-for-woocommerce' ),
			'do_not_honor'            => __( 'Declined by the bank', 'devdiggers-subscriptions-for-woocommerce' ),
			'authentication_required' => __( 'Customer must confirm the payment', 'devdiggers-subscriptions-for-woocommerce' ),
			'processing_error'        => __( 'Gateway error', 'devdiggers-subscriptions-for-woocommerce' ),
		];

		$code = sanitize_key( (string) $code );

		return isset( $labels[ $code ] ) ? $labels[ $code ] : ( '' === $code ? '' : ucfirst( str_replace( [ '_', '-' ], ' ', $code ) ) );
	}
}

if ( ! function_exists( 'ddwcsub_is_date' ) ) {
	/**
	 * Whether a value is a real calendar day in Y-m-d (2027-02-31 and 2027-13-01 are not).
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	function ddwcsub_is_date( $date ) {
		return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}

if ( ! function_exists( 'ddwcsub_ts' ) ) {
	/**
	 * Timestamp for a stored UTC datetime (0 when empty).
	 *
	 * @param string|null $gmt UTC datetime.
	 * @return int
	 */
	function ddwcsub_ts( $gmt ) {
		if ( empty( $gmt ) || '0000-00-00 00:00:00' === $gmt ) {
			return 0;
		}

		$time = strtotime( $gmt . ' UTC' );

		return $time ? $time : 0;
	}
}

if ( ! function_exists( 'ddwcsub_format_date' ) ) {
	/**
	 * Store-time-zone display of a stored UTC datetime.
	 *
	 * @param string|null $gmt UTC datetime.
	 * @param bool        $with_time Include the time.
	 * @return string
	 */
	function ddwcsub_format_date( $gmt, $with_time = false ) {
		$timestamp = ddwcsub_ts( $gmt );

		if ( ! $timestamp ) {
			return '–';
		}

		$format = get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' );

		return wp_date( $format, $timestamp );
	}
}

if ( ! function_exists( 'ddwcsub_get_subscription' ) ) {
	/**
	 * Load a subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return DDWCSUB_Subscription|null
	 */
	function ddwcsub_get_subscription( $subscription_id ) {
		return ( new DDWCSUB_Subscription_Helper() )->get( $subscription_id );
	}
}

if ( ! function_exists( 'ddwcsub_subscriptions' ) ) {
	/**
	 * The subscription data helper.
	 *
	 * @return DDWCSUB_Subscription_Helper
	 */
	function ddwcsub_subscriptions() {
		static $helper = null;

		if ( null === $helper ) {
			$helper = new DDWCSUB_Subscription_Helper();
		}

		return $helper;
	}
}

if ( ! function_exists( 'ddwcsub_store' ) ) {
	/**
	 * The store adapter every engine call goes through.
	 *
	 * @return DDWCSUB_Store_Adapter_Interface
	 */
	function ddwcsub_store() {
		static $adapter = null;

		if ( null === $adapter ) {
			$adapter = apply_filters( 'ddwcsub_store_adapter', new DDWCSUB_WooCommerce_Store_Adapter() );
		}

		return $adapter;
	}
}

if ( ! function_exists( 'ddwcsub_payments' ) ) {
	/**
	 * The payment adapter registry.
	 *
	 * @return DDWCSUB_Payment_Registry
	 */
	function ddwcsub_payments() {
		static $registry = null;

		if ( null === $registry ) {
			$registry = new DDWCSUB_Payment_Registry();
		}

		return $registry;
	}
}

if ( ! function_exists( 'ddwcsub_get_statuses' ) ) {
	/**
	 * Subscription statuses: slug => [ label, color ]. Colors keep 4.5:1 as badge text on their 12% tint.
	 *
	 * @return array
	 */
	function ddwcsub_get_statuses() {
		return apply_filters(
			'ddwcsub_statuses',
			[
				'pending'        => [
					'label' => __( 'Pending payment', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#b45309',
				],
				'active'         => [
					'label' => __( 'Active', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#15803d',
				],
				'past_due'       => [
					'label' => __( 'Past due', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#b91c1c',
				],
				'on_hold'        => [
					'label' => __( 'On hold', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#c2410c',
				],
				// Only the Pro add-on pauses; the label keeps its subscriptions readable if it is deactivated.
				'paused'         => [
					'label' => __( 'Paused', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#0256ff',
				],
				'pending_cancel' => [
					'label' => __( 'Pending cancellation', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#6d28d9',
				],
				'cancelled'      => [
					'label' => __( 'Canceled', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#4b5563',
				],
				'expired'        => [
					'label' => __( 'Expired', 'devdiggers-subscriptions-for-woocommerce' ),
					'color' => '#4b5563',
				],
			]
		);
	}
}

if ( ! function_exists( 'ddwcsub_get_status_label' ) ) {
	/**
	 * Status label.
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	function ddwcsub_get_status_label( $status ) {
		$statuses = ddwcsub_get_statuses();

		return isset( $statuses[ $status ] ) ? $statuses[ $status ]['label'] : ucwords( str_replace( '_', ' ', (string) $status ) );
	}
}

if ( ! function_exists( 'ddwcsub_get_status_badge' ) ) {
	/**
	 * Status badge markup (escaped).
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	function ddwcsub_get_status_badge( $status ) {
		$statuses = ddwcsub_get_statuses();
		$color    = isset( $statuses[ $status ] ) ? sanitize_hex_color( $statuses[ $status ]['color'] ) : '#4b5563';

		return sprintf(
			'<mark class="ddwcsub-status ddwcsub-status-%1$s" style="--ddwcsub-status-color:%2$s">%3$s</mark>',
			esc_attr( sanitize_html_class( $status ) ),
			esc_attr( $color ? $color : '#4b5563' ),
			esc_html( ddwcsub_get_status_label( $status ) )
		);
	}
}

if ( ! function_exists( 'ddwcsub_get_periods' ) ) {
	/**
	 * Billing periods.
	 *
	 * @return array
	 */
	function ddwcsub_get_periods() {
		return [
			'day'   => __( 'Day', 'devdiggers-subscriptions-for-woocommerce' ),
			'week'  => __( 'Week', 'devdiggers-subscriptions-for-woocommerce' ),
			'month' => __( 'Month', 'devdiggers-subscriptions-for-woocommerce' ),
			'year'  => __( 'Year', 'devdiggers-subscriptions-for-woocommerce' ),
		];
	}
}

if ( ! function_exists( 'ddwcsub_period_label' ) ) {
	/**
	 * "every month", "every 2 weeks".
	 *
	 * @param string $period Period.
	 * @param int    $interval Interval.
	 * @return string
	 */
	function ddwcsub_period_label( $period, $interval = 1 ) {
		$interval = max( 1, absint( $interval ) );

		switch ( $period ) {
			case 'day':
				/* translators: %d: number of days */
				return 1 === $interval ? __( 'every day', 'devdiggers-subscriptions-for-woocommerce' ) : sprintf( _n( 'every %d day', 'every %d days', $interval, 'devdiggers-subscriptions-for-woocommerce' ), $interval );
			case 'week':
				/* translators: %d: number of weeks */
				return 1 === $interval ? __( 'every week', 'devdiggers-subscriptions-for-woocommerce' ) : sprintf( _n( 'every %d week', 'every %d weeks', $interval, 'devdiggers-subscriptions-for-woocommerce' ), $interval );
			case 'year':
				/* translators: %d: number of years */
				return 1 === $interval ? __( 'every year', 'devdiggers-subscriptions-for-woocommerce' ) : sprintf( _n( 'every %d year', 'every %d years', $interval, 'devdiggers-subscriptions-for-woocommerce' ), $interval );
			default:
				/* translators: %d: number of months */
				return 1 === $interval ? __( 'every month', 'devdiggers-subscriptions-for-woocommerce' ) : sprintf( _n( 'every %d month', 'every %d months', $interval, 'devdiggers-subscriptions-for-woocommerce' ), $interval );
		}
	}
}

if ( ! function_exists( 'ddwcsub_price_period' ) ) {
	/**
	 * The period after a price, in the style chosen under Configuration › Products › Price display: "every year",
	 * "/ year", "per year" or "/yr". Labels without a price ("Billing: Every year") keep ddwcsub_period_label().
	 *
	 * @param string $period Period.
	 * @param int    $interval Interval.
	 * @return string
	 */
	function ddwcsub_price_period( $period, $interval = 1 ) {
		global $ddwcsub_configuration;

		$style    = isset( $ddwcsub_configuration['price_display'] ) ? (string) $ddwcsub_configuration['price_display'] : 'every';
		$interval = max( 1, absint( $interval ) );
		$period   = in_array( $period, [ 'day', 'week', 'month', 'year' ], true ) ? $period : 'month';
		$label    = '';

		if ( 'slash' === $style ) {
			$one  = [
				'day'   => __( '/ day', 'devdiggers-subscriptions-for-woocommerce' ),
				'week'  => __( '/ week', 'devdiggers-subscriptions-for-woocommerce' ),
				'month' => __( '/ month', 'devdiggers-subscriptions-for-woocommerce' ),
				'year'  => __( '/ year', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			$many = [
				/* translators: %d: number of days */
				'day'   => _n_noop( '/ %d day', '/ %d days', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of weeks */
				'week'  => _n_noop( '/ %d week', '/ %d weeks', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of months */
				'month' => _n_noop( '/ %d month', '/ %d months', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of years */
				'year'  => _n_noop( '/ %d year', '/ %d years', 'devdiggers-subscriptions-for-woocommerce' ),
			];
		} elseif ( 'short' === $style ) {
			$one  = [
				'day'   => __( '/day', 'devdiggers-subscriptions-for-woocommerce' ),
				'week'  => __( '/wk', 'devdiggers-subscriptions-for-woocommerce' ),
				'month' => __( '/mo', 'devdiggers-subscriptions-for-woocommerce' ),
				'year'  => __( '/yr', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			$many = [
				/* translators: %d: number of days */
				'day'   => _n_noop( '/%d day', '/%d days', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of weeks */
				'week'  => _n_noop( '/%d wk', '/%d wks', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of months */
				'month' => _n_noop( '/%d mo', '/%d mos', 'devdiggers-subscriptions-for-woocommerce' ),
				/* translators: %d: number of years */
				'year'  => _n_noop( '/%d yr', '/%d yrs', 'devdiggers-subscriptions-for-woocommerce' ),
			];
		} elseif ( 'per' === $style ) {
			// "per 3 months" reads oddly, so longer periods keep "every 3 months".
			$one  = [
				'day'   => __( 'per day', 'devdiggers-subscriptions-for-woocommerce' ),
				'week'  => __( 'per week', 'devdiggers-subscriptions-for-woocommerce' ),
				'month' => __( 'per month', 'devdiggers-subscriptions-for-woocommerce' ),
				'year'  => __( 'per year', 'devdiggers-subscriptions-for-woocommerce' ),
			];
			$many = [];
		}

		if ( ! empty( $one ) ) {
			$label = 1 === $interval ? $one[ $period ] : ( isset( $many[ $period ] ) ? sprintf( translate_nooped_plural( $many[ $period ], $interval, 'devdiggers-subscriptions-for-woocommerce' ), $interval ) : '' );
		}

		if ( '' === $label ) {
			$label = ddwcsub_period_label( $period, $interval );
		}

		/**
		 * Filter the period shown after a subscription price.
		 *
		 * @param string $label Period text, e.g. "every year" or "/ year".
		 * @param string $period day|week|month|year.
		 * @param int    $interval Interval.
		 * @param string $style every|slash|per|short.
		 */
		return (string) apply_filters( 'ddwcsub_price_period', $label, $period, $interval, $style );
	}
}

if ( ! function_exists( 'ddwcsub_price_with_period' ) ) {
	/**
	 * A formatted price (HTML) followed by its period: "$20.00 every month", "$20.00/mo".
	 *
	 * @param string $price_html Price HTML from wc_price().
	 * @param string $period Period.
	 * @param int    $interval Interval.
	 * @param bool   $wrap Wrap the period in span.ddwcsub-price-period (product prices).
	 * @return string
	 */
	function ddwcsub_price_with_period( $price_html, $period, $interval = 1, $wrap = false ) {
		$text = ddwcsub_price_period( $period, $interval );

		// "/yr" sits right after the amount; every other style has a space.
		$separator = '/' === substr( $text, 0, 1 ) && ' ' !== substr( $text, 1, 1 ) ? '' : ' ';
		$label     = $wrap ? '<span class="ddwcsub-price-period">' . esc_html( $text ) . '</span>' : esc_html( $text );

		/**
		 * Filter a subscription price with its period.
		 *
		 * @param string $html Price and period HTML.
		 * @param string $price_html Price HTML.
		 * @param string $period Period.
		 * @param int    $interval Interval.
		 */
		return (string) apply_filters( 'ddwcsub_price_with_period', $price_html . $separator . $label, $price_html, $period, $interval );
	}
}

if ( ! function_exists( 'ddwcsub_price_string' ) ) {
	/**
	 * "$20.00 every month" (HTML from wc_price), in the store's price display style.
	 *
	 * @param float  $amount Amount.
	 * @param string $period Period.
	 * @param int    $interval Interval.
	 * @param string $currency Currency.
	 * @return string
	 */
	function ddwcsub_price_string( $amount, $period, $interval = 1, $currency = '' ) {
		return ddwcsub_price_with_period( wc_price( $amount, $currency ? [ 'currency' => $currency ] : [] ), $period, $interval );
	}
}

if ( ! function_exists( 'ddwcsub_get_reasons' ) ) {
	/**
	 * Cancellation reasons keyed by slug.
	 *
	 * @param bool $active_only Only active ones.
	 * @return array
	 */
	function ddwcsub_get_reasons( $active_only = true ) {
		global $ddwcsub_configuration;

		$reasons = [];

		foreach ( (array) $ddwcsub_configuration['reasons'] as $reason ) {
			if ( empty( $reason['slug'] ) || ( $active_only && isset( $reason['status'] ) && 'active' !== $reason['status'] ) ) {
				continue;
			}

			$reasons[ $reason['slug'] ] = wp_parse_args(
				$reason,
				[
					'label'  => $reason['slug'],
					'status' => 'active',
				]
			);
		}

		return apply_filters( 'ddwcsub_reasons', $reasons );
	}
}

if ( ! function_exists( 'ddwcsub_current_user_can' ) ) {
	/**
	 * Capability check that also lets site administrators through.
	 *
	 * @param string $capability Capability.
	 * @return bool
	 */
	function ddwcsub_current_user_can( $capability = 'ddwcsub_manage_subscriptions' ) {
		return current_user_can( $capability ) || current_user_can( 'manage_options' ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Wrapper: callers pass one of the plugin capabilities.
	}
}

if ( ! function_exists( 'ddwcsub_option_name' ) ) {
	/**
	 * Option a settings field saves to: its id with dashes as underscores.
	 *
	 * @param string $field_id Field id.
	 * @return string
	 */
	function ddwcsub_option_name( $field_id ) {
		return str_replace( '-', '_', $field_id );
	}
}

if ( ! function_exists( 'ddwcsub_decode' ) ) {
	/**
	 * Decode a JSON column to an array.
	 *
	 * @param mixed $value JSON string or array.
	 * @return array
	 */
	function ddwcsub_decode( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}

		$decoded = json_decode( (string) $value, true );

		return is_array( $decoded ) ? $decoded : [];
	}
}

if ( ! function_exists( 'ddwcsub_log' ) ) {
	/**
	 * Write a log row (billing log, notes, history, analytics events). Never pass card data.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $type Type.
	 * @param string $message Message.
	 * @param array  $args amount, renewal_id, actor, data.
	 * @return int Log ID.
	 */
	function ddwcsub_log( $subscription_id, $type, $message, $args = [] ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			[
				'amount'     => 0,
				'renewal_id' => 0,
				'actor'      => ddwcsub_current_actor(),
				'data'       => [],
			]
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table write.
		$wpdb->insert(
			$wpdb->prefix . 'ddwcsub_log',
			[
				'subscription_id' => absint( $subscription_id ),
				'renewal_id'      => absint( $args['renewal_id'] ),
				'type'            => sanitize_key( $type ),
				'actor'           => substr( (string) $args['actor'], 0, 40 ),
				'message'         => html_entity_decode( wp_strip_all_tags( (string) $message ), ENT_QUOTES, 'UTF-8' ),
				'amount'          => wc_format_decimal( $args['amount'] ),
				'data'            => $args['data'] ? wp_json_encode( $args['data'] ) : null,
				'created_gmt'     => ddwcsub_gmt(),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s' ]
		);

		return (int) $wpdb->insert_id;
	}
}

if ( ! function_exists( 'ddwcsub_current_actor' ) ) {
	/**
	 * Who is acting: "admin:ID", "customer:ID", "guest" (magic link) or "system" (cron, CLI).
	 *
	 * @return string
	 */
	function ddwcsub_current_actor() {
		global $ddwcsub_actor;

		if ( ! empty( $ddwcsub_actor ) ) {
			return $ddwcsub_actor;
		}

		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! get_current_user_id() ) {
			return 'system';
		}

		return ( ddwcsub_current_user_can() ? 'admin:' : 'customer:' ) . get_current_user_id();
	}
}

if ( ! function_exists( 'ddwcsub_admin_redirect' ) ) {
	/**
	 * Redirect after an admin action, keeping the message for the next screen of this user only.
	 *
	 * @param string $url Admin URL to go to.
	 * @param string $message Message to show there.
	 * @param bool   $error Show it as an error.
	 * @return void
	 */
	function ddwcsub_admin_redirect( $url, $message, $error = false ) {
		set_transient(
			'ddwcsub_admin_notice_' . get_current_user_id(),
			[
				'message' => $message,
				'error'   => $error,
			],
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $url );
		exit;
	}
}

if ( ! function_exists( 'ddwcsub_print_admin_notice' ) ) {
	/**
	 * Print, once, the message left by ddwcsub_admin_redirect().
	 *
	 * @return void
	 */
	function ddwcsub_print_admin_notice() {
		ddwcsub_print_staging_notice();

		$key    = 'ddwcsub_admin_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
			delete_transient( $key );
			ddfw_print_notification( esc_html( $notice['message'] ), empty( $notice['error'] ) ? 'success' : 'error' );
		}
	}
}

if ( ! function_exists( 'ddwcsub_get_order_subscription_ids' ) ) {
	/**
	 * Subscriptions an order belongs to.
	 *
	 * @param WC_Order|int $order Order.
	 * @return int[]
	 */
	function ddwcsub_get_order_subscription_ids( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );

		if ( ! $order ) {
			return [];
		}

		// Parent orders can start several subscriptions (one per billing schedule); renewals belong to one.
		$ids   = (array) $order->get_meta( '_ddwcsub_subscription_ids' );
		$ids[] = $order->get_meta( '_ddwcsub_subscription_id' );

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}
}

if ( ! function_exists( 'ddwcsub_cancel_page_url' ) ) {
	/**
	 * The public cancellation page (§312k BGB).
	 *
	 * @return string
	 */
	function ddwcsub_cancel_page_url() {
		global $ddwcsub_configuration;

		return $ddwcsub_configuration['cancel_page_id'] ? get_permalink( $ddwcsub_configuration['cancel_page_id'] ) : ddwcsub_account_url();
	}
}

if ( ! function_exists( 'ddwcsub_account_url' ) ) {
	/**
	 * My Account subscriptions URL, or one subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return string
	 */
	function ddwcsub_account_url( $subscription_id = 0 ) {
		global $ddwcsub_configuration;

		return wc_get_endpoint_url( $ddwcsub_configuration['my_account_endpoint'], $subscription_id ? (string) absint( $subscription_id ) : '', wc_get_page_permalink( 'myaccount' ) );
	}
}

if ( ! function_exists( 'ddwcsub_number' ) ) {
	/**
	 * Human subscription number, e.g. #SUB-42.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return string
	 */
	function ddwcsub_number( $subscription_id ) {
		return apply_filters( 'ddwcsub_subscription_number', '#' . absint( $subscription_id ), $subscription_id );
	}
}

if ( ! function_exists( 'ddwcsub_icon' ) ) {
	/**
	 * Small stroke icons for the customer screens (escaped SVG).
	 *
	 * @param string $name Icon name.
	 * @param int    $size Size.
	 * @return string
	 */
	function ddwcsub_icon( $name, $size = 18 ) {
		$paths = [
			'skip'         => '<path d="M5 5v14l9-7z"/><path d="M19 5v14"/>',
			'calendar'     => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
			'repeat'       => '<path d="m17 2 4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
			'swap'         => '<path d="M16 3h5v5"/><path d="M4 20 21 3"/><path d="M21 16v5h-5"/><path d="m15 15 6 6"/><path d="M4 4l5 5"/>',
			'plus'         => '<path d="M12 5v14M5 12h14"/>',
			'card'         => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
			'tag'          => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
			'home'         => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
			'bolt'         => '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>',
			'x'            => '<path d="M18 6 6 18M6 6l12 12"/>',
			'box'          => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
			'qty'          => '<path d="M4 7h16M4 12h16M4 17h10"/>',
			'check'        => '<path d="m5 12 5 5L20 7"/>',
			'copy'         => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'mail'         => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/>',
			'gift'         => '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M12 8v13M3 12h18M12 8S10 3 7.5 4.5 9 8 12 8zm0 0s2-5 4.5-3.5S15 8 12 8z"/>',
			'chevron-left' => '<path d="M15 18l-6-6 6-6"/>',
			'alert'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/>',
			'info'         => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5v.01"/>',
		];

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="ddwcsub-icon" xmlns="http://www.w3.org/2000/svg" width="' . absint( $size ) . '" height="' . absint( $size ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}
}

if ( ! function_exists( 'ddwcsub_product_thumb' ) ) {
	/**
	 * Product picture for customer screens, the same one WooCommerce shows in the cart and orders: the product's image,
	 * the parent's for a variation, else the store's placeholder (WooCommerce > Settings > Products).
	 *
	 * @param \WC_Product|false|null $product Product, or nothing when it was deleted.
	 * @param string|int[]           $size Image size.
	 * @return string
	 */
	function ddwcsub_product_thumb( $product, $size = 'woocommerce_gallery_thumbnail' ) {
		$image = $product instanceof \WC_Product ? $product->get_image( $size ) : wc_placeholder_img( $size );

		return '<span class="ddwcsub-thumb">' . wp_kses_post( $image ) . '</span>';
	}
}

if ( ! function_exists( 'ddwcsub_copy_field' ) ) {
	/**
	 * A value with a copy button inside the same box (admin). The button turns into a check once copied.
	 *
	 * @param string $value Text to show and copy.
	 * @param string $label What it is, for the button's accessible name ("Copy shortcode").
	 * @return void
	 */
	function ddwcsub_copy_field( $value, $label ) {
		?>
		<span class="ddwcsub-copy-field">
			<code><?php echo esc_html( $value ); ?></code>
			<button type="button" class="ddwcsub-copy-btn" data-ddwcsub-copy="<?php echo esc_attr( $value ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'devdiggers-subscriptions-for-woocommerce' ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php esc_attr_e( 'Copy', 'devdiggers-subscriptions-for-woocommerce' ); ?>">
				<?php echo wp_kses( ddwcsub_icon( 'copy', 16 ) . ddwcsub_icon( 'check', 16 ), ddwcsub_kses_icon() ); ?>
			</button>
		</span>
		<?php
	}
}

if ( ! function_exists( 'ddwcsub_kses_icon' ) ) {
	/**
	 * Allowed tags for ddwcsub_icon() output.
	 *
	 * @return array
	 */
	function ddwcsub_kses_icon() {
		$shape = [
			'd'      => true,
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'cx'     => true,
			'cy'     => true,
			'r'      => true,
		];

		return [
			'svg'    => [
				'class'           => true,
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			],
			'path'   => $shape,
			'rect'   => $shape,
			'circle' => $shape,
		];
	}
}

// Metadata API table for subscriptions: get_metadata( 'ddwcsub_subscription', … ).
$GLOBALS['wpdb']->ddwcsub_subscriptionmeta = $GLOBALS['wpdb']->prefix . 'ddwcsub_subscriptionmeta';

if ( ! function_exists( 'ddwcsub_actions' ) ) {
	/**
	 * The actions service (address, payment method, cancel, …).
	 *
	 * @return DDWCSUB_Actions_Helper
	 */
	function ddwcsub_actions() {
		static $helper = null;

		if ( null === $helper ) {
			$helper = new DDWCSUB_Actions_Helper();
		}

		return $helper;
	}
}

if ( ! function_exists( 'ddwcsub_send_email' ) ) {
	/**
	 * Send one of the plugin's WooCommerce emails and note it in the subscription log.
	 *
	 * @param string                    $type Email type (class suffix), e.g. renewal_reminder.
	 * @param DDWCSUB_Subscription|null $subscription Subscription.
	 * @param array                     $args Extra data for the template (order, dates).
	 * @return void
	 */
	function ddwcsub_send_email( $type, $subscription, $args = [] ) {
		if ( ! $subscription instanceof DDWCSUB_Subscription || ! function_exists( 'WC' ) ) {
			return;
		}

		// Loads WC_Email classes (ours register on woocommerce_email_classes).
		WC()->mailer();

		/**
		 * Trigger for a plugin email. Each email class listens to its own type.
		 *
		 * @param DDWCSUB_Subscription $subscription Subscription.
		 * @param array                $args Args.
		 */
		do_action( 'ddwcsub_email_' . sanitize_key( $type ), $subscription, $args );
	}
}

if ( ! function_exists( 'ddwcsub_cart_has_subscription' ) ) {
	/**
	 * Whether the cart holds a subscription item.
	 *
	 * @return bool
	 */
	function ddwcsub_cart_has_subscription() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item['ddwcsub'] ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'ddwcsub_needs_saved_method' ) ) {
	/**
	 * Whether the payment being made must save a reusable method: a subscription checkout, or paying a renewal or
	 * plan-change order of an automatic subscription.
	 *
	 * @param int|null $order_id Order being paid.
	 * @return bool
	 */
	function ddwcsub_needs_saved_method( $order_id = null ) {
		if ( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( $order && ( $order->get_meta( '_ddwcsub_order_type' ) || $order->get_meta( '_ddwcsub_has_subscription' ) ) ) {
				return true;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of which order is being paid.
		if ( is_wc_endpoint_url( 'order-pay' ) && ! empty( $GLOBALS['wp']->query_vars['order-pay'] ) ) {
			return ddwcsub_needs_saved_method( absint( $GLOBALS['wp']->query_vars['order-pay'] ) );
		}

		return ddwcsub_cart_has_subscription();
	}
}

if ( ! function_exists( 'ddwcsub_withdrawal_open' ) ) {
	/**
	 * Whether the EU withdrawal period of a subscription is still open (days from the start).
	 *
	 * @param DDWCSUB_Subscription $subscription Subscription.
	 * @return bool
	 */
	function ddwcsub_withdrawal_open( $subscription ) {
		global $ddwcsub_configuration;

		if ( 'yes' !== $ddwcsub_configuration['withdrawal_enabled'] || ddwcsub_returns_handles_withdrawal() ) {
			return false;
		}

		// Already withdrawn, or ended: there is no contract left to withdraw from.
		if ( $subscription->get_meta( '_withdrawn' ) || $subscription->has_status( [ 'cancelled', 'expired' ] ) ) {
			return false;
		}

		$billing = $subscription->get_address();
		$country = isset( $billing['country'] ) ? $billing['country'] : '';

		if ( 'eu' === $ddwcsub_configuration['withdrawal_scope'] && ! in_array( $country, array_merge( WC()->countries->get_european_union_countries(), [ 'IS', 'LI', 'NO' ] ), true ) ) {
			return false;
		}

		$start = ddwcsub_ts( $subscription->get( 'start_gmt' ) );

		return $start && ddwcsub_now() <= $start + absint( $ddwcsub_configuration['withdrawal_days'] ) * DAY_IN_SECONDS;
	}
}

if ( ! function_exists( 'ddwcsub_returns_handles_withdrawal' ) ) {
	/**
	 * DevDiggers Returns is active with its own withdrawal button: do not show a second one.
	 *
	 * @return bool
	 */
	function ddwcsub_returns_handles_withdrawal() {
		return ( class_exists( 'DDWCWR_Free_Init' ) || class_exists( 'DDWCWR_Init' ) ) && 'yes' === get_option( 'ddwcwr_enabled', 'yes' ) && 'yes' === get_option( 'ddwcwr_withdrawal_enabled', 'yes' );
	}
}

if ( ! function_exists( 'ddwcsub_split_method_label' ) ) {
	/**
	 * "Visa ending in 4242 (expires 12/29)" -> [ 'Visa ending in 4242', 'expires 12/29' ], so screens can put the detail on its own line.
	 *
	 * @param string $label Payment method label.
	 * @return array{0: string, 1: string} Main text and detail (empty when there is none).
	 */
	function ddwcsub_split_method_label( $label ) {
		return preg_match( '/^(.+?)\s*\((.+)\)$/u', (string) $label, $parts ) ? [ $parts[1], $parts[2] ] : [ (string) $label, '' ];
	}
}

if ( ! function_exists( 'ddwcsub_the_trash_icon' ) ) {
	/**
	 * Print the delete icon every remove button uses (admin rows, plan cards, the customer's add-ons), so they all match.
	 *
	 * @return void
	 */
	function ddwcsub_the_trash_icon() {
		echo '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M9 2a1 1 0 0 0-1 1v1H4a1 1 0 0 0 0 2h16a1 1 0 1 0 0-2h-4V3a1 1 0 0 0-1-1H9Zm-3 6a1 1 0 0 1 1 .9l.8 10.2a1 1 0 0 0 1 .9h6.4a1 1 0 0 0 1-.9L18 8.9a1 1 0 1 1 2 .2l-.8 10.2A3 3 0 0 1 16.2 22H7.8a3 3 0 0 1-3-2.7L4 9.1A1 1 0 0 1 6 8Z"/></svg>';
	}
}

if ( ! function_exists( 'ddwcsub_site_fingerprint' ) ) {
	/**
	 * A site address reduced to host and path, so http/https, "www." and a trailing slash do not count as a move.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function ddwcsub_site_fingerprint( $url ) {
		$parts = wp_parse_url( strtolower( (string) $url ) );
		$host  = isset( $parts['host'] ) ? preg_replace( '/^www\./', '', $parts['host'] ) : '';
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path  = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';

		return $host . $port . $path;
	}
}

if ( ! function_exists( 'ddwcsub_is_staging' ) ) {
	/**
	 * Whether this is a copy of the store (staging, a local backup, a clone): the site address differs from the one the
	 * plugin first ran on. A copy never charges saved cards or cancels mandates at the payment provider, so cloning
	 * the live store cannot bill real customers twice. The owner confirms a real move with ddwcsub_confirm_live_site().
	 *
	 * @return bool
	 */
	function ddwcsub_is_staging() {
		$here = ddwcsub_site_fingerprint( get_site_url() );
		$live = (string) get_option( 'ddwcsub_live_site', '' );

		if ( '' === $live ) {
			update_option( 'ddwcsub_live_site', $here, true );
			$live = $here;
		}

		/**
		 * Force staging mode on or off (for example from wp-config on a staging host).
		 *
		 * @param bool   $staging Whether this site is treated as a copy.
		 * @param string $live Address of the live store.
		 * @param string $here Address of this site.
		 */
		return (bool) apply_filters( 'ddwcsub_is_staging', $live !== $here, $live, $here );
	}
}

if ( ! function_exists( 'ddwcsub_confirm_live_site' ) ) {
	/**
	 * The store moved for real: this address is the live store from now on, and automatic renewals resume.
	 *
	 * @return void
	 */
	function ddwcsub_confirm_live_site() {
		update_option( 'ddwcsub_live_site', ddwcsub_site_fingerprint( get_site_url() ), true );
	}
}

if ( ! function_exists( 'ddwcsub_print_staging_notice' ) ) {
	/**
	 * Tell the store owner this copy does not charge anyone, with the button for a real move.
	 *
	 * @return void
	 */
	function ddwcsub_print_staging_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// Only on the plugin's own screens and WooCommerce's order screens, where renewals show.
		if ( ! $screen || ! preg_match( '/ddwcsub|wc-orders|shop_order/', $screen->id ) || ! ddwcsub_is_staging() || ! ddwcsub_current_user_can( 'ddwcsub_manage_settings' ) ) {
			return;
		}

		?>
		<div class="notice notice-warning inline ddwcsub-staging-notice">
			<p>
				<strong><?php esc_html_e( 'Staging copy: subscriptions do not charge anyone here.', 'devdiggers-subscriptions-for-woocommerce' ); ?></strong>
				<?php
				printf(
					/* translators: 1: live store address, 2: this site's address */
					esc_html__( 'The store runs at %1$s, and this site is %2$s. Renewals that come due here wait for review instead of charging saved cards, and nothing is canceled at the payment provider, so real customers are never billed from a copy.', 'devdiggers-subscriptions-for-woocommerce' ),
					'<code>' . esc_html( get_option( 'ddwcsub_live_site' ) ) . '</code>',
					'<code>' . esc_html( ddwcsub_site_fingerprint( get_site_url() ) ) . '</code>'
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ddwcsub_confirm_live_site" />
				<?php wp_nonce_field( 'ddwcsub_confirm_live_site' ); ?>
				<p>
					<label><input type="checkbox" required="required" /> <?php esc_html_e( 'Automatic renewals will charge customers from this site.', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
					<button type="submit" class="button"><?php esc_html_e( 'This is my live store now', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}
}

if ( ! function_exists( 'ddwcsub_client_ip' ) ) {
	/**
	 * The visitor's address for rate limits. The connecting address by default, because forwarded headers can be
	 * forged; a site behind a trusted proxy (Cloudflare, a load balancer) returns the real client address here, or every
	 * visitor shares one limit.
	 *
	 * @return string
	 */
	function ddwcsub_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filter the client address used for rate limits.
		 *
		 * @param string $ip Connecting address.
		 */
		return (string) apply_filters( 'ddwcsub_client_ip', $ip );
	}
}

if ( ! function_exists( 'ddwcsub_kses_allowed_html' ) ) {
	/**
	 * Allowed HTML for the shortcode output: post tags, form controls (WooCommerce's add-to-cart form included),
	 * the plugin's icons and the aria attributes kses has no wildcard for.
	 *
	 * @return array
	 */
	function ddwcsub_kses_allowed_html() {
		$allowed = [];

		foreach ( [ wp_kses_allowed_html( 'post' ), ddfw_kses_allowed_form_html(), ddwcsub_kses_icon() ] as $set ) {
			foreach ( $set as $tag => $attributes ) {
				$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : [], (array) $attributes );
			}
		}
		$extra = [
			'aria-describedby' => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-hidden'      => true,
			'aria-invalid'     => true,
			'aria-required'    => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-current'     => true,
			'aria-live'        => true,
			'aria-relevant'    => true,
			'aria-atomic'      => true,
			'aria-checked'     => true,
			'aria-pressed'     => true,
			'role'             => true,
			'tabindex'         => true,
			'hidden'           => true,
		];

		foreach ( [ 'input', 'select', 'option', 'textarea', 'button', 'label', 'form', 'fieldset', 'legend', 'a', 'div', 'span', 'p', 'ul', 'ol', 'li', 'section', 'nav', 'template', 'table', 'tr', 'td', 'th', 'dl', 'dt', 'dd', 'details', 'summary', 'img' ] as $tag ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : [], $extra );
		}

		$allowed['template'] = [
			'class' => true,
			'id'    => true,
		];
		$allowed['form']     = array_merge(
			$allowed['form'],
			[
				'novalidate' => true,
				'enctype'    => true,
				'method'     => true,
				'action'     => true,
			]
		);
		$allowed['input']    = array_merge(
			$allowed['input'],
			[
				'inputmode'    => true,
				'autocomplete' => true,
				'step'         => true,
				'min'          => true,
				'max'          => true,
				'size'         => true,
				'pattern'      => true,
				'required'     => true,
				'checked'      => true,
				'readonly'     => true,
				'disabled'     => true,
				'placeholder'  => true,
			]
		);
		$allowed['img']      = array_merge(
			$allowed['img'],
			[
				'srcset'        => true,
				'sizes'         => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			]
		);

		return $allowed;
	}
}

if ( ! function_exists( 'ddwcsub_kses_output' ) ) {
	/**
	 * Escape shortcode output with ddwcsub_kses_allowed_html(). WooCommerce's variation gallery template uses an
	 * inline "transition", which core's safe CSS list leaves out, so it is allowed while this markup is escaped.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	function ddwcsub_kses_output( $html ) {
		$styles = function ( $properties ) {
			$properties[] = 'transition';
			return $properties;
		};

		add_filter( 'safe_style_css', $styles );
		$html = wp_kses( $html, ddwcsub_kses_allowed_html() );
		remove_filter( 'safe_style_css', $styles );

		return $html;
	}
}

