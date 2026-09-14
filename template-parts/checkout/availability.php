<?php
/**
 * Checkout date and availability selector.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$errors      = ! empty( $args['errors'] ) && is_array( $args['errors'] ) ? $args['errors'] : array();
$booking     = ! empty( $args['booking'] ) && is_array( $args['booking'] ) ? $args['booking'] : array();
$form_state  = ! empty( $args['form_state'] ) && is_array( $args['form_state'] ) ? $args['form_state'] : array();
$package_key = ! empty( $args['package_key'] ) ? (string) $args['package_key'] : seahivez_get_checkout_booking_package_key( $booking );
$slot_ids    = ! empty( $args['slots'] ) && is_array( $args['slots'] ) ? $args['slots'] : seahivez_get_package_slot_ids( $package_key );
$min_date    = ! empty( $args['min_date'] ) ? (string) $args['min_date'] : seahivez_get_booking_today();
$selected_date = (string) ( $form_state['date'] ?? '' );
$selected_slot = seahivez_normalize_booking_slot_id( (string) ( $form_state['slot'] ?? '' ) );
$package       = ! empty( $booking['package'] ) && is_array( $booking['package'] ) ? $booking['package'] : array();
?>

<section class="checkout-availability" data-checkout-availability data-package="<?php echo esc_attr( $package_key ); ?>">
	<div class="checkout-availability__intro">
		<p class="checkout-field__label"><?php esc_html_e( 'Date & availability', 'seahivez-theme' ); ?></p>
		<h2 class="checkout-availability__heading text-lg font-medium text-navy-900">
			<?php esc_html_e( 'Choose your charter date', 'seahivez-theme' ); ?>
		</h2>
		<p class="mt-2 text-sm text-slate-600">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: package title */
					__( 'Availability is checked live for %s. There is one yacht — overlapping times cannot be booked.', 'seahivez-theme' ),
					(string) ( $package['title'] ?? __( 'this charter', 'seahivez-theme' ) )
				)
			);
			?>
		</p>
	</div>

	<div class="checkout-field mt-6<?php echo in_array( 'date', $errors, true ) ? ' is-invalid' : ''; ?>">
		<label class="checkout-field__label" for="customer_date"><?php esc_html_e( 'Date', 'seahivez-theme' ); ?> <span aria-hidden="true">*</span></label>
		<input
			class="checkout-field__input<?php echo in_array( 'date', $errors, true ) ? ' is-invalid' : ''; ?>"
			type="date"
			id="customer_date"
			name="customer_date"
			required
			min="<?php echo esc_attr( $min_date ); ?>"
			value="<?php echo esc_attr( $selected_date ); ?>"
			data-availability-date
		>
	</div>

	<input type="hidden" name="customer_slot" value="<?php echo esc_attr( $selected_slot ); ?>" data-availability-slot>

	<div class="checkout-availability__slots mt-6" data-availability-slots hidden>
		<p class="checkout-field__label" id="checkout_available_time_label">
			<?php echo count( $slot_ids ) > 1 ? esc_html__( 'Select time', 'seahivez-theme' ) : esc_html__( 'Available time', 'seahivez-theme' ); ?>
		</p>
		<div class="checkout-slot-list mt-3" role="radiogroup" aria-labelledby="checkout_available_time_label" data-availability-slot-list></div>
	</div>

	<p class="checkout-availability__loading mt-4 text-sm text-slate-600" data-availability-loading hidden>
		<?php esc_html_e( 'Checking availability...', 'seahivez-theme' ); ?>
	</p>

	<p class="checkout-availability__error mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-availability-error hidden role="alert">
		<?php esc_html_e( 'We couldn\'t verify availability right now. Please try again or contact us.', 'seahivez-theme' ); ?>
	</p>

	<p class="checkout-availability__empty mt-4 text-sm text-slate-600" data-availability-empty hidden>
		<?php esc_html_e( 'Select a date to check available times.', 'seahivez-theme' ); ?>
	</p>
</section>
