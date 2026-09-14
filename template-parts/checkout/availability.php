<?php
/**
 * Checkout date and availability selector.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$errors        = ! empty( $args['errors'] ) && is_array( $args['errors'] ) ? $args['errors'] : array();
$booking       = ! empty( $args['booking'] ) && is_array( $args['booking'] ) ? $args['booking'] : array();
$form_state    = ! empty( $args['form_state'] ) && is_array( $args['form_state'] ) ? $args['form_state'] : array();
$package_key   = ! empty( $args['package_key'] ) ? (string) $args['package_key'] : seahivez_get_checkout_booking_package_key( $booking );
$slot_ids      = ! empty( $args['slots'] ) && is_array( $args['slots'] ) ? $args['slots'] : seahivez_get_package_slot_ids( $package_key );
$min_date      = ! empty( $args['min_date'] ) ? (string) $args['min_date'] : seahivez_get_booking_today();
$selected_date = (string) ( $form_state['date'] ?? '' );
$selected_slot = seahivez_normalize_booking_slot_id( (string) ( $form_state['slot'] ?? '' ) );
$package       = ! empty( $booking['package'] ) && is_array( $booking['package'] ) ? $booking['package'] : array();
$weekdays      = array(
	__( 'Mon', 'seahivez-theme' ),
	__( 'Tue', 'seahivez-theme' ),
	__( 'Wed', 'seahivez-theme' ),
	__( 'Thu', 'seahivez-theme' ),
	__( 'Fri', 'seahivez-theme' ),
	__( 'Sat', 'seahivez-theme' ),
	__( 'Sun', 'seahivez-theme' ),
);
?>

<section
	class="checkout-availability"
	data-checkout-availability
	data-package="<?php echo esc_attr( $package_key ); ?>"
	data-min-date="<?php echo esc_attr( $min_date ); ?>"
>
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
					__( 'Availability is shown for %s. Days are marked before you click — there is one yacht, so overlapping times cannot be booked.', 'seahivez-theme' ),
					(string) ( $package['title'] ?? __( 'this charter', 'seahivez-theme' ) )
				)
			);
			?>
		</p>
	</div>

	<div class="checkout-calendar mt-6 is-loading<?php echo in_array( 'date', $errors, true ) ? ' is-invalid' : ''; ?>" data-availability-calendar>
		<div class="checkout-calendar__nav">
			<button type="button" class="checkout-calendar__nav-btn" data-calendar-prev aria-label="<?php esc_attr_e( 'Previous month', 'seahivez-theme' ); ?>">
				<span aria-hidden="true">←</span>
			</button>
			<p class="checkout-calendar__month" data-calendar-month-label><?php esc_html_e( 'Checking availability...', 'seahivez-theme' ); ?></p>
			<button type="button" class="checkout-calendar__nav-btn" data-calendar-next aria-label="<?php esc_attr_e( 'Next month', 'seahivez-theme' ); ?>">
				<span aria-hidden="true">→</span>
			</button>
		</div>

		<div class="checkout-calendar__weekdays" aria-hidden="true">
			<?php foreach ( $weekdays as $weekday ) : ?>
				<span><?php echo esc_html( $weekday ); ?></span>
			<?php endforeach; ?>
		</div>

		<div class="checkout-calendar__grid" role="grid" aria-labelledby="checkout_calendar_label" data-calendar-grid></div>

		<p class="sr-only" id="checkout_calendar_label"><?php esc_html_e( 'Charter availability calendar', 'seahivez-theme' ); ?></p>

		<div class="checkout-calendar__status">
			<p class="checkout-availability__loading" data-availability-loading>
				<?php esc_html_e( 'Checking availability...', 'seahivez-theme' ); ?>
			</p>
			<div class="checkout-availability__error" data-availability-error hidden role="alert">
				<p><?php esc_html_e( 'Availability temporarily unavailable. Please try again or contact us.', 'seahivez-theme' ); ?></p>
				<button type="button" class="checkout-calendar__retry" data-calendar-retry>
					<?php esc_html_e( 'Try again', 'seahivez-theme' ); ?>
				</button>
			</div>
		</div>

		<ul class="checkout-calendar__legend">
			<li>
				<span class="checkout-calendar__dot checkout-calendar__dot--available" aria-hidden="true"></span>
				<?php esc_html_e( 'Available', 'seahivez-theme' ); ?>
			</li>
			<li>
				<span class="checkout-calendar__dot checkout-calendar__dot--partial" aria-hidden="true"></span>
				<?php esc_html_e( 'Limited availability', 'seahivez-theme' ); ?>
			</li>
			<li>
				<span class="checkout-calendar__dot checkout-calendar__dot--unavailable" aria-hidden="true"></span>
				<?php esc_html_e( 'Unavailable', 'seahivez-theme' ); ?>
			</li>
		</ul>
	</div>

	<label class="sr-only" for="customer_date"><?php esc_html_e( 'Date', 'seahivez-theme' ); ?></label>
	<input
		class="sr-only"
		type="text"
		id="customer_date"
		name="customer_date"
		value="<?php echo esc_attr( $selected_date ); ?>"
		required
		readonly
		autocomplete="off"
		inputmode="none"
		data-availability-date
	>

	<input type="hidden" name="customer_slot" value="<?php echo esc_attr( $selected_slot ); ?>" data-availability-slot>

	<div class="checkout-availability__slots mt-6" data-availability-slots hidden>
		<p class="checkout-field__label" id="checkout_available_time_label">
			<?php echo count( $slot_ids ) > 1 ? esc_html__( 'Select time', 'seahivez-theme' ) : esc_html__( 'Available time', 'seahivez-theme' ); ?>
		</p>
		<div class="checkout-slot-list mt-3" role="radiogroup" aria-labelledby="checkout_available_time_label" data-availability-slot-list></div>
	</div>
</section>
