<?php
/**
 * Cancellation page (§312k BGB): reachable without signing in, a form, then a confirmation button, then a
 * confirmation with date and time. No retention offers on this page (BGH I ZR 200/25).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var string   $step '' (button, then the form below it), confirm, done, link (opened from the emailed confirmation)
 * @var array    $data
 * @var string   $key
 * @var array    $config
 * @var \WP_User $user
 */

defined( 'ABSPATH' ) || exit();
?>
<?php if ( '' === $step ) : ?>
	<section class="ddwcsub-card">
		<h2><?php esc_html_e( 'Cancel a subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'You can cancel your subscription contract here, without signing in.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
		<a class="ddwcsub-btn" href="#ddwcsub-cancel-form"><?php echo esc_html( $config['cancel_button_label'] ); ?></a>
	</section>
	<?php // In-page anchor: no query string, so the button keeps working on cached pages. ?>
	<section class="ddwcsub-card ddwcsub-cancel-form" id="ddwcsub-cancel-form" aria-labelledby="ddwcsub-cc-title">
		<h2 id="ddwcsub-cc-title"><?php echo esc_html( $config['cancel_button_label'] ); ?></h2>
		<form method="post">
			<input type="hidden" name="ddwcsub_do" value="cancel_contract" />
			<input type="hidden" name="ddwcsub_step" value="review" />
			<?php wp_nonce_field( 'ddwcsub_cancel_contract', 'ddwcsub_nonce', false ); ?>
			<p class="ddwcsub-hp" aria-hidden="true"><label for="ddwcsub-cc-website"><?php esc_html_e( 'Leave this empty', 'devdiggers-subscriptions-for-woocommerce' ); ?></label><input type="text" id="ddwcsub-cc-website" name="ddwcsub_website" tabindex="-1" autocomplete="off" /></p>
			<fieldset class="ddwcsub-reasons">
				<legend><?php esc_html_e( 'Type of cancellation', 'devdiggers-subscriptions-for-woocommerce' ); ?></legend>
				<label class="ddwcsub-reason"><input type="radio" name="ddwcsub_type" value="ordinary" checked /> <?php esc_html_e( 'Ordinary cancellation at the next possible date', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
				<label class="ddwcsub-reason"><input type="radio" name="ddwcsub_type" value="extraordinary" /> <?php esc_html_e( 'Extraordinary cancellation with immediate effect (for good cause)', 'devdiggers-subscriptions-for-woocommerce' ); ?></label>
			</fieldset>
			<p class="ddwcsub-field ddwcsub-reason-text"><label for="ddwcsub-cc-reason"><?php esc_html_e( 'Reason (only for an extraordinary cancellation)', 'devdiggers-subscriptions-for-woocommerce' ); ?></label><textarea id="ddwcsub-cc-reason" name="ddwcsub_reason_text" rows="2" maxlength="1000"></textarea></p>
			<p class="ddwcsub-field"><label for="ddwcsub-cc-name"><?php esc_html_e( 'Your name', 'devdiggers-subscriptions-for-woocommerce' ); ?></label><input id="ddwcsub-cc-name" type="text" name="ddwcsub_name" required autocomplete="name" value="<?php echo esc_attr( $user->ID ? $user->display_name : '' ); ?>" /></p>
			<p class="ddwcsub-field"><label for="ddwcsub-cc-email"><?php esc_html_e( 'Email address of your subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></label><input id="ddwcsub-cc-email" type="email" name="ddwcsub_email" required autocomplete="email" value="<?php echo esc_attr( $user->ID ? $user->user_email : '' ); ?>" /></p>
			<p class="ddwcsub-field"><label for="ddwcsub-cc-number"><?php esc_html_e( 'Subscription number (optional, leave empty to cancel all your subscriptions)', 'devdiggers-subscriptions-for-woocommerce' ); ?></label><input id="ddwcsub-cc-number" type="text" name="ddwcsub_number" inputmode="numeric" /></p>
			<button type="submit" class="ddwcsub-btn"><?php esc_html_e( 'Continue', 'devdiggers-subscriptions-for-woocommerce' ); ?></button>
		</form>
	</section>
<?php elseif ( 'confirm' === $step ) : ?>
	<section class="ddwcsub-card" aria-labelledby="ddwcsub-cc-confirm">
		<h2 id="ddwcsub-cc-confirm"><?php esc_html_e( 'Check and confirm your cancellation', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<dl class="ddwcsub-facts">
			<div><dt><?php esc_html_e( 'Type', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo 'extraordinary' === $data['type'] ? esc_html__( 'Extraordinary, with immediate effect', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Ordinary, at the next possible date', 'devdiggers-subscriptions-for-woocommerce' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Name', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $data['name'] ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Email', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $data['email'] ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo $data['number'] ? esc_html( ddwcsub_number( $data['number'] ) ) : esc_html__( 'All subscriptions of this email address', 'devdiggers-subscriptions-for-woocommerce' ); ?></dd></div>
		</dl>
		<form method="post">
			<input type="hidden" name="ddwcsub_do" value="cancel_contract" />
			<input type="hidden" name="ddwcsub_step" value="submit" />
			<input type="hidden" name="ddwcsub_key" value="<?php echo esc_attr( $key ); ?>" />
			<?php wp_nonce_field( 'ddwcsub_cancel_contract', 'ddwcsub_nonce', false ); ?>
			<button type="submit" class="ddwcsub-btn ddwcsub-btn-danger"><?php echo esc_html( $config['cancel_confirm_label'] ); ?></button>
		</form>
	</section>
<?php elseif ( 'link' === $step ) : ?>
	<section class="ddwcsub-card" aria-labelledby="ddwcsub-cc-link">
		<h2 id="ddwcsub-cc-link"><?php esc_html_e( 'Confirm your cancellation', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<dl class="ddwcsub-facts">
			<div><dt><?php esc_html_e( 'Subscription', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo esc_html( ddwcsub_number( $data['id'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Type', 'devdiggers-subscriptions-for-woocommerce' ); ?></dt><dd><?php echo 'extraordinary' === $data['type'] ? esc_html__( 'Extraordinary, with immediate effect', 'devdiggers-subscriptions-for-woocommerce' ) : esc_html__( 'Ordinary, at the next possible date', 'devdiggers-subscriptions-for-woocommerce' ); ?></dd></div>
		</dl>
		<form method="post">
			<input type="hidden" name="ddwcsub_do" value="cancel_contract" />
			<input type="hidden" name="ddwcsub_step" value="confirm_link" />
			<input type="hidden" name="ddwcsub_key" value="<?php echo esc_attr( $key ); ?>" />
			<?php wp_nonce_field( 'ddwcsub_cancel_contract', 'ddwcsub_nonce', false ); ?>
			<button type="submit" class="ddwcsub-btn ddwcsub-btn-danger"><?php echo esc_html( $config['cancel_confirm_label'] ); ?></button>
		</form>
	</section>
<?php else : ?>
	<section class="ddwcsub-card" aria-labelledby="ddwcsub-cc-done" role="status">
		<h2 id="ddwcsub-cc-done"><?php esc_html_e( 'Your cancellation was received', 'devdiggers-subscriptions-for-woocommerce' ); ?></h2>
		<p>
			<?php
			/* translators: %s: date and time */
			echo esc_html( sprintf( __( 'Received on %s.', 'devdiggers-subscriptions-for-woocommerce' ), ddwcsub_format_date( isset( $data['received'] ) ? $data['received'] : ddwcsub_gmt(), true ) ) );
			?>
		</p>
		<p><?php esc_html_e( 'If you were signed in to the account that owns the subscription, it is canceled and a confirmation with the end date is on its way. Otherwise we email a confirmation link to the email address of the subscription: open it and confirm to finish. If we cannot match your notice to a subscription, our team processes it and replies to the email address you entered.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
		<p class="ddwcsub-muted"><?php esc_html_e( 'Please keep this page or the email as your record.', 'devdiggers-subscriptions-for-woocommerce' ); ?></p>
	</section>
<?php endif; ?>
