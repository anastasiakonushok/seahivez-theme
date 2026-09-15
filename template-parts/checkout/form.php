<?php
/**
 * Checkout booking request form.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$booking = ! empty( $args['booking'] ) && is_array( $args['booking'] ) ? $args['booking'] : array();
$errors  = ! empty( $args['errors'] ) && is_array( $args['errors'] ) ? $args['errors'] : array();
?>

<div class="checkout-form">
	<div class="checkout-form__intro max-w-xl">
		<p class="section-eyebrow"><?php esc_html_e( 'Booking request', 'seahivez-theme' ); ?></p>
		<h1 class="section-heading mt-3"><?php esc_html_e( 'Complete your charter request', 'seahivez-theme' ); ?></h1>
		<p class="type-body mt-4 text-slate-600">
			<?php esc_html_e( 'Choose an available date and time, then send your details. No payment is taken at this stage.', 'seahivez-theme' ); ?>
		</p>
	</div>

	<?php if ( ! empty( $args['error'] ) ) : ?>
		<p class="checkout-form__notice mt-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
			<?php
			if ( 'expired' === $args['error'] ) {
				esc_html_e( 'Your charter selection has expired. Please choose your package again.', 'seahivez-theme' );
			} elseif ( 'save' === $args['error'] ) {
				esc_html_e( 'We could not save your request. Please try again.', 'seahivez-theme' );
			} elseif ( 'prepare' === $args['error'] ) {
				esc_html_e( 'Your charter selection could not be updated. Please return to the homepage and click Book now again.', 'seahivez-theme' );
			} elseif ( 'unavailable' === $args['error'] ) {
				esc_html_e( 'Sorry, this date or time was just booked. Please select another available option.', 'seahivez-theme' );
			} elseif ( 'availability' === $args['error'] ) {
				esc_html_e( 'Availability temporarily unavailable. Please try again or contact us.', 'seahivez-theme' );
			} elseif ( 'invalid_date' === $args['error'] ) {
				esc_html_e( 'Please choose a valid future date.', 'seahivez-theme' );
			} elseif ( 'invalid_slot' === $args['error'] ) {
				esc_html_e( 'Please choose a valid time for this charter.', 'seahivez-theme' );
			} else {
				esc_html_e( 'Something went wrong. Please try again.', 'seahivez-theme' );
			}
			?>
		</p>
	<?php endif; ?>

	<form class="checkout-form__fields mt-8 space-y-10" method="post" action="<?php echo esc_url( seahivez_get_checkout_url() ); ?>" novalidate data-checkout-form>
		<?php wp_nonce_field( 'seahivez_checkout_submit', 'seahivez_checkout_submit_nonce' ); ?>
		<input type="hidden" name="seahivez_checkout_action" value="submit">

		<?php get_template_part( 'template-parts/checkout/availability', null, $args ); ?>

		<?php get_template_part( 'template-parts/checkout/booking-summary', null, array( 'booking' => $booking ) ); ?>

		<?php get_template_part( 'template-parts/checkout/customer-form', null, $args ); ?>

		<?php
		/**
		 * Future payment methods (Stripe card, pay on arrival) can be rendered here
		 * before the submit action via seahivez_render_checkout_payment_methods().
		 */
		?>

		<div class="checkout-form__actions pt-2">
			<?php
			seahivez_render_privacy_consent_field(
				array(
					'checked' => ! empty( $args['form_state']['consent'] ),
					'invalid' => in_array( 'consent', $errors, true ),
				)
			);
			?>

			<button type="submit" class="btn-primary checkout-form__submit mt-5 w-full sm:w-auto" data-checkout-submit disabled>
				<span><?php esc_html_e( 'Send booking request', 'seahivez-theme' ); ?></span>
				<?php seahivez_render_link_arrow_icon( 'sm' ); ?>
			</button>
			<p class="mt-3 text-sm text-slate-500">
				<?php esc_html_e( 'The request is sent only after this time is confirmed available.', 'seahivez-theme' ); ?>
			</p>
		</div>
	</form>
</div>
