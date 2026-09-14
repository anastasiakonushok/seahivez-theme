<?php
/**
 * Compact selected booking recap on checkout.
 *
 * @package seahivez-theme
 *
 * @var array<string, mixed> $args Checkout view args.
 */

$booking = ! empty( $args['booking'] ) && is_array( $args['booking'] ) ? $args['booking'] : array();

if ( empty( $booking ) ) {
	return;
}

$package = ! empty( $booking['package'] ) && is_array( $booking['package'] ) ? $booking['package'] : array();
$route   = ! empty( $booking['route'] ) && is_array( $booking['route'] ) ? $booking['route'] : array();
$extras  = ! empty( $booking['extras_lines'] ) && is_array( $booking['extras_lines'] ) ? $booking['extras_lines'] : array();
$food    = ! empty( $booking['food_lines'] ) && is_array( $booking['food_lines'] ) ? $booking['food_lines'] : array();
?>

<section class="checkout-booking-summary rounded-md border border-slate-200 bg-white p-5 sm:p-6" data-checkout-booking-summary>
	<p class="text-xs font-medium uppercase tracking-[0.14em] text-navy-900"><?php esc_html_e( 'Your booking', 'seahivez-theme' ); ?></p>

	<div class="mt-4 space-y-2 text-sm">
		<p class="font-medium text-navy-900"><?php echo esc_html( (string) ( $package['title'] ?? '' ) ); ?></p>
		<p class="text-slate-600" data-summary-date><?php esc_html_e( 'Date: not selected yet', 'seahivez-theme' ); ?></p>
		<p class="text-slate-600" data-summary-time><?php esc_html_e( 'Time: not selected yet', 'seahivez-theme' ); ?></p>
		<?php if ( ! empty( $route['path'] ) || ! empty( $route['label'] ) ) : ?>
			<p class="text-slate-600"><?php echo esc_html( (string) ( $route['path'] ?? $route['label'] ) ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $extras ) ) : ?>
			<p class="text-slate-600">
				<?php
				echo esc_html(
					implode(
						', ',
						array_filter(
							array_map(
								static function ( $line ) {
									return (string) ( $line['label'] ?? '' );
								},
								$extras
							)
						)
					)
				);
				?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $food ) ) : ?>
			<p class="text-slate-600">
				<?php
				$food_bits = array();

				foreach ( $food as $line ) {
					$food_bits[] = sprintf(
						'%s × %d',
						(string) ( $line['label'] ?? '' ),
						(int) ( $line['qty'] ?? 0 )
					);
				}

				echo esc_html( implode( ' · ', $food_bits ) );
				?>
			</p>
		<?php endif; ?>
		<p class="pt-2 text-base font-medium text-navy-900">
			<?php echo esc_html( seahivez_format_checkout_amount( (int) ( $booking['charter_total'] ?? 0 ) ) ); ?>
		</p>
	</div>
</section>
