<?php
/**
 * Subscription email (plain text)
 *
 * Override by copying it to yourtheme/woocommerce/emails/plain/subscription.php.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var \WC_Email $email
 * @var string    $email_heading
 * @var string    $greeting_name
 * @var string    $intro
 * @var array     $rows
 * @var array     $buttons
 * @var string    $footer_note
 * @var string    $footer_link
 * @var string    $additional_content
 * @var bool      $sent_to_admin
 * @var bool      $plain_text
 * @var \WC_Order|null $order Order shown in full (renewal receipt).
 */

defined( 'ABSPATH' ) || exit();

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

if ( $greeting_name ) {
	/* translators: %s: customer first name */
	echo esc_html( sprintf( __( 'Hi %s,', 'devdiggers-subscriptions-for-woocommerce' ), $greeting_name ) ) . "\n\n";
} elseif ( empty( $sent_to_admin ) ) {
	echo esc_html__( 'Hello,', 'devdiggers-subscriptions-for-woocommerce' ) . "\n\n";
}

if ( $intro ) {
	echo esc_html( $intro ) . "\n\n";
}

foreach ( (array) $rows as $ddwcsub_label => $ddwcsub_value ) {
	echo esc_html( $ddwcsub_label ) . ': ' . esc_html( wp_strip_all_tags( str_replace( '<br>', ', ', $ddwcsub_value ) ) ) . "\n";
}

echo "\n";

if ( ! empty( $order ) ) {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hooks.
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
	do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );
	// phpcs:enable
	echo "\n";
}

foreach ( (array) $buttons as $ddwcsub_button ) {
	echo esc_html( $ddwcsub_button[1] ) . ': ' . esc_url( $ddwcsub_button[0] ) . "\n";
}

if ( $footer_note ) {
	echo "\n" . esc_html( $footer_note ) . "\n";

	if ( ! empty( $footer_link ) ) {
		echo esc_url( $footer_link ) . "\n";
	}
}

if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
