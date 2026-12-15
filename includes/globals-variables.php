<?php
/**
 * Global configuration
 *
 * Every setting the plugin reads, with its default. A setting that was never saved gets its default; a saved empty
 * checkbox stays empty, so turning a feature off sticks.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit();

global $ddwcsub_configuration;

$ddwcsub_german_store = 0 === strpos( (string) get_option( 'woocommerce_default_country', '' ), 'DE' );

$ddwcsub_defaults = [
	// General.
	'enabled'                    => 'yes',
	'my_account_endpoint'        => 'subscriptions',
	'my_account_endpoint_title'  => __( 'Subscriptions', 'devdiggers-subscriptions-for-woocommerce' ),
	// Products & subscribe-and-save.
	'default_choice'             => 'one_time',
	'subscribe_label'            => __( 'Subscribe & save', 'devdiggers-subscriptions-for-woocommerce' ),
	'one_time_label'             => __( 'One-time purchase', 'devdiggers-subscriptions-for-woocommerce' ),
	'price_note'                 => '',
	'price_display'              => 'every',
	// Checkout.
	'consent_required'           => 'yes',
	'consent_text'               => '',
	'mixed_checkout'             => 'yes',
	// Renewals.
	'catch_up'                   => 'latest',
	'recalculate_taxes'          => 'yes',
	'out_of_stock_action'        => 'backorder',
	// Customer self-service.
	'allow_address'              => 'yes',
	'allow_payment_update'       => 'yes',
	'allow_resubscribe'          => 'yes',
	'purchase_limit'             => 'none',
	'one_trial_per_customer'     => 'yes',
	'renewal_shipping'           => 'every',
	'min_renewals_before_cancel' => 0,
	'cancel_timing'              => 'end_of_period',
	// Dunning.
	'grace_days'                 => 7,
	'after_dunning'              => 'on_hold',
	'india_mandate_limit'        => 15000,
	// Reminders & legal.
	'renewal_reminder_days'      => 7,
	'renewal_reminder_min_days'  => 28,
	'yearly_reminder_days'       => 30,
	'trial_reminder_days'        => 7,
	'annual_reminder'            => 'yes',
	'contract_reminder_months'   => 6,
	'price_notice_days'          => 21,
	'cancel_page_enabled'        => 'yes',
	'cancel_footer_link'         => $ddwcsub_german_store ? 'yes' : '',
	'cancel_button_label'        => $ddwcsub_german_store ? 'Verträge hier kündigen' : __( 'Cancel contracts here', 'devdiggers-subscriptions-for-woocommerce' ),
	'cancel_confirm_label'       => $ddwcsub_german_store ? 'Jetzt kündigen' : __( 'Cancel now', 'devdiggers-subscriptions-for-woocommerce' ),
	'withdrawal_enabled'         => 'yes',
	'withdrawal_scope'           => 'eu',
	'withdrawal_days'            => 14,
	// Advanced.
	'delete_data_on_uninstall'   => '',
	'accent_color'               => '#0256ff',
	'accent_text_color'          => '#ffffff',
];

$ddwcsub_configuration = [];

foreach ( $ddwcsub_defaults as $ddwcsub_key => $ddwcsub_default ) {
	$ddwcsub_value = get_option( 'ddwcsub_' . $ddwcsub_key, null );

	// Numbers and lists fall back to the default when saved empty; text and checkboxes keep what was saved.
	if ( null === $ddwcsub_value || ( '' === $ddwcsub_value && ( is_int( $ddwcsub_default ) || is_array( $ddwcsub_default ) ) ) ) {
		$ddwcsub_value = $ddwcsub_default;
	}

	if ( is_array( $ddwcsub_default ) && ! is_array( $ddwcsub_value ) ) {
		$ddwcsub_value = array_filter( (array) $ddwcsub_value );
	}

	$ddwcsub_configuration[ $ddwcsub_key ] = $ddwcsub_value;
}

if ( empty( $ddwcsub_configuration['my_account_endpoint'] ) ) {
	$ddwcsub_configuration['my_account_endpoint'] = 'subscriptions';
}

$ddwcsub_configuration['reasons']        = get_option( 'ddwcsub_reasons', DDWCSUB_Install::ddwcsub_get_default_reasons() );
$ddwcsub_configuration['cancel_page_id'] = absint( get_option( 'ddwcsub_cancel_page_id' ) );

$ddwcsub_configuration = apply_filters( 'ddwcsub_configuration', $ddwcsub_configuration );

unset( $ddwcsub_defaults, $ddwcsub_key, $ddwcsub_default, $ddwcsub_value, $ddwcsub_german_store );
