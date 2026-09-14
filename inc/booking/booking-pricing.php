<?php
/**
 * Booking pricing helpers. Reuses the charter calculator — no duplicate price tables.
 *
 * @package seahivez-theme
 */

/**
 * Recalculate a checkout booking from its sanitized selection.
 *
 * Client-provided totals are never trusted.
 *
 * @param array<string, mixed> $booking Checkout booking payload.
 * @return array<string, mixed>|null
 */
function seahivez_recalculate_checkout_booking( $booking ) {
	if ( empty( $booking ) || ! is_array( $booking ) ) {
		return null;
	}

	$selection = ! empty( $booking['selection'] ) && is_array( $booking['selection'] )
		? $booking['selection']
		: array();

	if ( empty( $selection ) ) {
		return null;
	}

	return seahivez_calculate_charter_booking( $selection );
}

/**
 * Numeric price breakdown from a calculated booking payload.
 *
 * @param array<string, mixed> $booking Calculated booking.
 * @return array<string, int>
 */
function seahivez_get_booking_price_parts( $booking ) {
	$price_lines = ! empty( $booking['price_lines'] ) && is_array( $booking['price_lines'] )
		? $booking['price_lines']
		: array();

	$parts = array(
		'base_price'         => (int) ( $booking['package']['price'] ?? 0 ),
		'route_surcharge'    => 0,
		'extras_total'       => 0,
		'food_drinks_total'  => 0,
		'charter_total'      => (int) ( $booking['charter_total'] ?? 0 ),
		'deposit'            => (int) ( $booking['deposit'] ?? seahivez_get_charter_security_deposit() ),
	);

	foreach ( $price_lines as $line ) {
		$key    = sanitize_key( (string) ( $line['key'] ?? '' ) );
		$amount = (int) ( $line['amount'] ?? 0 );

		if ( 'base' === $key ) {
			$parts['base_price'] = $amount;
		} elseif ( 'route' === $key ) {
			$parts['route_surcharge'] = $amount;
		} elseif ( 'extras' === $key ) {
			$parts['extras_total'] = $amount;
		} elseif ( 'food' === $key ) {
			$parts['food_drinks_total'] = $amount;
		}
	}

	return $parts;
}

/**
 * Food / drinks / children quantities from a booking payload.
 *
 * @param array<string, mixed> $booking Calculated booking.
 * @return array{food: int, drinks: int, children: int}
 */
function seahivez_get_booking_quantity_parts( $booking ) {
	$quantities = ! empty( $booking['selection']['quantities'] ) && is_array( $booking['selection']['quantities'] )
		? $booking['selection']['quantities']
		: array();

	return array(
		'food'     => max( 0, (int) ( $quantities['food'] ?? 0 ) ),
		'drinks'   => max( 0, (int) ( $quantities['drinks'] ?? 0 ) ),
		'children' => max( 0, (int) ( $quantities['children'] ?? 0 ) ),
	);
}
