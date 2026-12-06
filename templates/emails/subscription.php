<?php
/**
 * Subscription email (HTML)
 *
 * Override by copying it to yourtheme/woocommerce/emails/subscription.php.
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
 * @var WC_Order|null $order Order shown in full (renewal receipt).
 */

defined( 'ABSPATH' ) || exit();

$ddwcsub_color = get_option( 'woocommerce_email_base_color', '#0256ff' );

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
?>
<?php if ( $greeting_name ) : ?>
	<?php /* translators: %s: customer first name */ ?>
	<p><?php echo esc_html( sprintf( __( 'Hi %s,', 'devdiggers-subscriptions-for-woocommerce' ), $greeting_name ) ); ?></p>
<?php elseif ( empty( $sent_to_admin ) ) : ?>
	<p><?php esc_html_e( 'Hello,', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
<?php endif; ?>

<?php if ( $intro ) : ?>
	<p><?php echo esc_html( $intro ); ?></p>
<?php endif; ?>

<?php if ( ! empty( $rows ) ) : ?>
	<table cellspacing="0" cellpadding="8" border="1" style="width:100%;border-collapse:collapse;margin:0 0 20px;border-color:#e5e7eb;">
		<?php foreach ( $rows as $ddwcsub_label => $ddwcsub_value ) : ?>
			<tr>
				<th scope="row" style="text-align:left;width:38%;"><?php echo esc_html( $ddwcsub_label ); ?></th>
				<td style="text-align:left;"><?php echo wp_kses_post( $ddwcsub_value ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>
<?php endif; ?>

<?php
if ( ! empty( $order ) ) {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hooks.
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
	do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );
	// phpcs:enable
}
?>

<?php if ( ! empty( $buttons ) ) : ?>
	<p style="margin:0 0 20px;">
		<?php foreach ( $buttons as $ddwcsub_button ) : ?>
			<?php if ( ! empty( $ddwcsub_button[2] ) ) : ?>
				<a href="<?php echo esc_url( $ddwcsub_button[0] ); ?>" style="display:inline-block;margin:0 8px 8px 0;padding:11px 20px;border-radius:8px;background:<?php echo esc_attr( $ddwcsub_color ); ?>;color:#ffffff;text-decoration:none;font-weight:600;"><?php echo esc_html( $ddwcsub_button[1] ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $ddwcsub_button[0] ); ?>" style="display:inline-block;margin:0 8px 8px 0;padding:10px 18px;border-radius:8px;border:1px solid <?php echo esc_attr( $ddwcsub_color ); ?>;color:<?php echo esc_attr( $ddwcsub_color ); ?>;text-decoration:none;font-weight:600;"><?php echo esc_html( $ddwcsub_button[1] ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
	</p>
<?php endif; ?>

<?php if ( $footer_note ) : ?>
	<p style="font-size:13px;color:#4b5563;">
		<?php echo esc_html( $footer_note ); ?>
		<?php if ( ! empty( $footer_link ) && ! $buttons ) : ?>
			<a href="<?php echo esc_url( $footer_link ); ?>"><?php esc_html_e( 'Manage or cancel online', 'devdiggers-subscriptions-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</p>
<?php endif; ?>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
