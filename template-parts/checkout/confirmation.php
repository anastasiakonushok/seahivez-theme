<?php
/**
 * Checkout confirmation screen.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$confirmation = ! empty( $args['confirmation'] ) && is_array( $args['confirmation'] ) ? $args['confirmation'] : array();
$booking      = ! empty( $confirmation['booking'] ) && is_array( $confirmation['booking'] ) ? $confirmation['booking'] : array();
$sync_failed  = 'failed' === ( $confirmation['calendar_sync_status'] ?? '' );
$email_sent   = ! empty( $confirmation['customer_email_sent'] ) || 'sent' === ( $confirmation['customer_email_status'] ?? '' );
$customer_email = sanitize_email( (string) ( $confirmation['customer']['email'] ?? '' ) );
$reference      = (string) ( $confirmation['reference'] ?? '' );
?>

<section class="checkout-confirmation section-spacing">
	<div class="site-container">
		<div class="checkout-confirmation__grid grid gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,420px)] lg:items-start lg:gap-12">
			<div class="checkout-confirmation__message max-w-xl">
				<p class="section-eyebrow"><?php esc_html_e( 'Thank you', 'seahivez-theme' ); ?></p>
				<h1 class="section-heading mt-3">
					<?php
					echo $sync_failed
						? esc_html__( 'Your request was saved — calendar confirmation is pending', 'seahivez-theme' )
						: esc_html__( 'Booking confirmed', 'seahivez-theme' );
					?>
				</h1>
				<p class="type-body mt-4 text-slate-600">
					<?php
					if ( $sync_failed ) {
						esc_html_e( 'We saved your booking request, but could not fully confirm the calendar hold. We will contact you shortly to complete the reservation. Please do not assume the yacht is booked until we confirm.', 'seahivez-theme' );
					} elseif ( $email_sent && $customer_email ) {
						echo esc_html__( 'Your reservation has been added to our calendar.', 'seahivez-theme' );
						echo '<br>';
						echo esc_html__( 'A confirmation email has been sent to:', 'seahivez-theme' );
						echo '<br><strong class="text-navy-900">' . esc_html( $customer_email ) . '</strong>';
					} elseif ( ! $sync_failed ) {
						echo esc_html__( 'Your booking is confirmed, but we couldn\'t send the confirmation email.', 'seahivez-theme' );
						if ( $reference ) {
							echo '<br>';
							echo esc_html__( 'Please save your booking reference:', 'seahivez-theme' );
							echo ' <strong class="text-navy-900">' . esc_html( $reference ) . '</strong>';
						}
					}
					?>
				</p>
				<?php if ( $reference ) : ?>
					<p class="mt-4 text-sm font-medium text-navy-900">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: booking reference */
								__( 'Booking reference: %s', 'seahivez-theme' ),
								$reference
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $confirmation['customer']['date'] ) || ! empty( $confirmation['customer']['preferred_time'] ) ) : ?>
					<p class="mt-2 text-sm text-slate-600">
						<?php
						echo esc_html(
							trim(
								(string) ( $confirmation['customer']['date'] ?? '' ) . ' ' . (string) ( $confirmation['customer']['preferred_time'] ?? '' )
							)
						);
						?>
					</p>
				<?php endif; ?>

				<?php get_template_part( 'template-parts/checkout/contact-fallback' ); ?>
			</div>

			<div class="checkout-confirmation__summary">
				<?php
				get_template_part(
					'template-parts/checkout/summary',
					null,
					array(
						'booking'      => $booking,
						'heading'      => __( 'Booking summary', 'seahivez-theme' ),
						'charter_date' => (string) ( $confirmation['customer']['date'] ?? '' ),
						'charter_time' => (string) ( $confirmation['customer']['preferred_time'] ?? '' ),
					)
				);
				?>
			</div>
		</div>
	</div>
</section>
