<?php
/**
 * Guest checkout customer details form.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$errors     = ! empty( $args['errors'] ) && is_array( $args['errors'] ) ? $args['errors'] : array();
$form_state = ! empty( $args['form_state'] ) && is_array( $args['form_state'] ) ? $args['form_state'] : array();
?>

<section class="checkout-customer-form">
	<p class="checkout-field__label"><?php esc_html_e( 'Your details', 'seahivez-theme' ); ?></p>
	<h2 class="mt-1 text-lg font-medium text-navy-900"><?php esc_html_e( 'How can we reach you?', 'seahivez-theme' ); ?></h2>

	<div class="mt-6 space-y-5">
		<div class="checkout-field">
			<label class="checkout-field__label" for="customer_name"><?php esc_html_e( 'Full name', 'seahivez-theme' ); ?> <span aria-hidden="true">*</span></label>
			<input class="checkout-field__input<?php echo in_array( 'name', $errors, true ) ? ' is-invalid' : ''; ?>" type="text" id="customer_name" name="customer_name" required autocomplete="name" value="<?php echo esc_attr( (string) ( $form_state['name'] ?? '' ) ); ?>">
		</div>

		<div class="checkout-field">
			<label class="checkout-field__label" for="customer_email"><?php esc_html_e( 'Email', 'seahivez-theme' ); ?> <span aria-hidden="true">*</span></label>
			<input class="checkout-field__input<?php echo in_array( 'email', $errors, true ) ? ' is-invalid' : ''; ?>" type="email" id="customer_email" name="customer_email" required autocomplete="email" value="<?php echo esc_attr( (string) ( $form_state['email'] ?? '' ) ); ?>">
		</div>

		<div class="checkout-field checkout-field--phone" data-checkout-phone>
			<label class="checkout-field__label" for="customer_phone"><?php esc_html_e( 'Phone / WhatsApp', 'seahivez-theme' ); ?> <span aria-hidden="true">*</span></label>
			<input class="checkout-field__input--phone<?php echo in_array( 'phone', $errors, true ) ? ' is-invalid' : ''; ?>" type="tel" id="customer_phone" name="customer_phone" required autocomplete="tel" inputmode="tel" value="<?php echo esc_attr( (string) ( $form_state['phone'] ?? '' ) ); ?>">
		</div>

		<div class="checkout-field">
			<label class="checkout-field__label" for="customer_guests"><?php esc_html_e( 'Number of guests', 'seahivez-theme' ); ?> <span aria-hidden="true">*</span></label>
			<input class="checkout-field__input" type="number" id="customer_guests" name="customer_guests" min="1" max="<?php echo esc_attr( (string) seahivez_get_yacht_max_guests() ); ?>" value="<?php echo esc_attr( (string) ( $form_state['guests'] ?? 1 ) ); ?>" required>
		</div>

		<div class="checkout-field">
			<label class="checkout-field__label" for="customer_message"><?php esc_html_e( 'Message / special requests', 'seahivez-theme' ); ?></label>
			<textarea class="checkout-field__textarea" id="customer_message" name="customer_message" rows="4"><?php echo esc_textarea( (string) ( $form_state['message'] ?? '' ) ); ?></textarea>
		</div>
	</div>
</section>
