<?php
/**
 * Consent to the automatic renewal terms (classic checkout).
 *
 * @package DevDiggers Subscriptions for WooCommerce
 * @version 1.0.0
 *
 * @var string $text
 */

defined( 'ABSPATH' ) || exit();
?>
<?php // No validate-required: WooCommerce would print its generic "<label> is a required field"; ddwcsub_validate_consent() adds the plain message. ?>
<p class="form-row ddwcsub-consent">
	<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
		<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="ddwcsub_consent" value="1" required />
		<span><?php echo esc_html( $text ); ?></span>&nbsp;<abbr class="required" title="<?php esc_attr_e( 'required', 'devdiggers-subscriptions-for-woocommerce' ); ?>">*</abbr>
	</label>
</p>
