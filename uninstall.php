<?php
/**
 * Uninstall: removes data only when "Delete all data on uninstall" is on (Configuration › Advanced).
 * Orders are WooCommerce's and are never deleted.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit();

if ( 'yes' !== get_option( 'ddwcsub_delete_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

// Scheduled jobs.
// Every action the plugin schedules (sweep, renewals, retries, backfills, migration, gateway checks) is in the ddwcsub group.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', [], 'ddwcsub' );
}

// Tables.
foreach ( [ 'ddwcsub_subscriptions', 'ddwcsub_subscription_items', 'ddwcsub_subscriptionmeta', 'ddwcsub_renewals', 'ddwcsub_log', 'ddwcsub_rules', 'ddwcsub_tokens', 'ddwcsub_mrr_events', 'ddwcsub_revenue' ] as $ddwcsub_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$ddwcsub_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names on uninstall.
}

// Pages the plugin created. A page the store picked itself (no _ddwcsub_created_page mark) is kept.
$ddwcsub_page = absint( get_option( 'ddwcsub_cancel_page_id' ) );

if ( $ddwcsub_page && 'yes' === get_post_meta( $ddwcsub_page, '_ddwcsub_created_page', true ) ) {
	wp_delete_post( $ddwcsub_page, true );
}

// Options, transients, email settings, product and coupon meta.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", 'ddwcsub\_%', '\_transient\_ddwcsub\_%', '\_transient\_timeout\_ddwcsub\_%', 'woocommerce\_ddwcsub\_%', 'ddfw\_setup\_wizard\_completed\_dd-woocommerce-subscriptions' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", '\_ddwcsub\_%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '\_ddwcsub\_%' ) );
// phpcs:enable

// Capabilities.
foreach ( [ 'administrator', 'shop_manager' ] as $ddwcsub_role_name ) {
	$ddwcsub_role = get_role( $ddwcsub_role_name );

	if ( $ddwcsub_role ) {
		foreach ( [ 'ddwcsub_manage_subscriptions', 'ddwcsub_manage_settings', 'ddwcsub_view_reports' ] as $ddwcsub_cap ) {
			$ddwcsub_role->remove_cap( $ddwcsub_cap );
		}
	}
}
