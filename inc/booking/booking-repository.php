<?php
/**
 * WordPress booking request storage and Google Calendar orchestration.
 *
 * @package seahivez-theme
 */

/**
 * Register private booking request post type.
 */
function seahivez_register_booking_request_post_type() {
	register_post_type(
		'seahivez_booking',
		array(
			'labels'              => array(
				'name'               => __( 'Booking Requests', 'seahivez-theme' ),
				'singular_name'      => __( 'Booking Request', 'seahivez-theme' ),
				'add_new'            => __( 'Add Booking Request', 'seahivez-theme' ),
				'add_new_item'       => __( 'Add Booking Request', 'seahivez-theme' ),
				'edit_item'          => __( 'Booking Request', 'seahivez-theme' ),
				'new_item'           => __( 'Booking Request', 'seahivez-theme' ),
				'view_item'          => __( 'View Booking Request', 'seahivez-theme' ),
				'search_items'       => __( 'Search Booking Requests', 'seahivez-theme' ),
				'not_found'          => __( 'No booking requests found.', 'seahivez-theme' ),
				'not_found_in_trash' => __( 'No booking requests found in Trash.', 'seahivez-theme' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 26,
			'menu_icon'           => 'dashicons-calendar-alt',
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'capabilities'        => array(
				'create_posts' => 'do_not_allow',
			),
			'supports'            => array( 'title' ),
			'has_archive'         => false,
			'exclude_from_search' => true,
		)
	);
}
add_action( 'init', 'seahivez_register_booking_request_post_type' );

/**
 * Generate a unique booking reference like SH-20260920-AB12.
 *
 * @param string $date Y-m-d.
 * @return string
 */
function seahivez_generate_booking_reference( $date ) {
	$ymd = preg_replace( '/[^0-9]/', '', (string) $date );

	for ( $i = 0; $i < 8; $i++ ) {
		$suffix    = strtoupper( wp_generate_password( 4, false, false ) );
		$reference = 'SH-' . $ymd . '-' . $suffix;
		$existing  = get_posts(
			array(
				'post_type'      => 'seahivez_booking',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_seahivez_booking_reference',
				'meta_value'     => $reference,
			)
		);

		if ( empty( $existing ) ) {
			return $reference;
		}
	}

	return 'SH-' . $ymd . '-' . strtoupper( wp_generate_password( 6, false, false ) );
}

/**
 * Build structured meta for a booking request.
 *
 * @param array<string, mixed> $customer Customer data.
 * @param array<string, mixed> $booking  Calculated booking.
 * @param array<string, mixed> $slot     Slot definition.
 * @param array<string, mixed> $extra    System fields.
 * @return array<string, mixed>
 */
function seahivez_build_booking_meta( $customer, $booking, $slot, $extra = array() ) {
	$prices     = seahivez_get_booking_price_parts( $booking );
	$quantities = seahivez_get_booking_quantity_parts( $booking );
	$extras     = array();

	foreach ( (array) ( $booking['extras_lines'] ?? array() ) as $line ) {
		$extras[] = array(
			'id'     => sanitize_key( (string) ( $line['id'] ?? '' ) ),
			'label'  => (string) ( $line['label'] ?? '' ),
			'amount' => (int) ( $line['amount'] ?? 0 ),
		);
	}

	return array(
		'_seahivez_customer_name'        => (string) ( $customer['name'] ?? '' ),
		'_seahivez_customer_email'       => (string) ( $customer['email'] ?? '' ),
		'_seahivez_customer_phone'       => (string) ( $customer['phone'] ?? '' ),
		'_seahivez_customer_message'     => (string) ( $customer['message'] ?? '' ),
		'_seahivez_booking_reference'    => (string) ( $extra['reference'] ?? '' ),
		'_seahivez_charter_date'         => (string) ( $customer['date'] ?? '' ),
		'_seahivez_package'              => (string) ( $booking['package']['title'] ?? '' ),
		'_seahivez_package_key'          => seahivez_normalize_booking_package_key( (string) ( $booking['package']['key'] ?? '' ) ),
		'_seahivez_slot'                 => (string) ( $slot['id'] ?? '' ),
		'_seahivez_start_time'           => (string) ( $slot['start'] ?? '' ),
		'_seahivez_end_time'             => (string) ( $slot['end'] ?? '' ),
		'_seahivez_route_id'             => (string) ( $booking['route']['id'] ?? '' ),
		'_seahivez_route_label'          => (string) ( $booking['route']['label'] ?? '' ),
		'_seahivez_route_path'           => (string) ( $booking['route']['path'] ?? '' ),
		'_seahivez_guests'               => max( 1, (int) ( $customer['guests'] ?? 1 ) ),
		'_seahivez_extras'               => $extras,
		'_seahivez_food_qty'             => $quantities['food'],
		'_seahivez_drinks_qty'           => $quantities['drinks'],
		'_seahivez_children_qty'         => $quantities['children'],
		'_seahivez_base_price'           => $prices['base_price'],
		'_seahivez_route_surcharge'      => $prices['route_surcharge'],
		'_seahivez_extras_total'         => $prices['extras_total'],
		'_seahivez_food_drinks_total'    => $prices['food_drinks_total'],
		'_seahivez_charter_total'        => $prices['charter_total'],
		'_seahivez_deposit'              => $prices['deposit'],
		'_seahivez_booking_status'       => (string) ( $extra['booking_status'] ?? 'pending' ),
		'_seahivez_payment_status'       => (string) ( $extra['payment_status'] ?? 'unpaid' ),
		'_seahivez_payment_method'       => (string) ( $extra['payment_method'] ?? '' ),
		'_seahivez_google_event_id'      => (string) ( $extra['google_event_id'] ?? '' ),
		'_seahivez_google_html_link'     => esc_url_raw( (string) ( $extra['google_html_link'] ?? '' ) ),
		'_seahivez_calendar_sync_status' => (string) ( $extra['calendar_sync_status'] ?? 'pending' ),
		'_seahivez_calendar_sync_error'  => (string) ( $extra['calendar_sync_error'] ?? '' ),
		'_seahivez_customer_email_status'=> (string) ( $extra['customer_email_status'] ?? 'pending' ),
		'_seahivez_customer_email_sent_at' => (string) ( $extra['customer_email_sent_at'] ?? '' ),
		'_seahivez_customer_email_error' => (string) ( $extra['customer_email_error'] ?? '' ),
		'_seahivez_is_test'              => ! empty( $extra['is_test'] ) ? '1' : '0',
		'_seahivez_customer'             => $customer,
		'_seahivez_booking'              => $booking,
	);
}

/**
 * Persist structured booking meta.
 *
 * @param int                  $post_id Post ID.
 * @param array<string, mixed> $meta    Meta map.
 */
function seahivez_write_booking_meta( $post_id, $meta ) {
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, $key, $value );
	}
}

/**
 * Build a manager-facing Google Calendar event body.
 *
 * @param string               $reference Booking reference.
 * @param array<string, mixed> $customer  Customer data.
 * @param array<string, mixed> $booking   Calculated booking.
 * @param array<string, mixed> $slot      Slot definition.
 * @param array<string, mixed> $extra     Extra fields.
 * @return array<string, mixed>
 */
function seahivez_build_google_calendar_event( $reference, $customer, $booking, $slot, $extra = array() ) {
	$date     = (string) ( $customer['date'] ?? '' );
	$package  = (string) ( $booking['package']['title'] ?? '' );
	$name     = (string) ( $customer['name'] ?? '' );
	$quantities = seahivez_get_booking_quantity_parts( $booking );
	$extras     = array();

	foreach ( (array) ( $booking['extras_lines'] ?? array() ) as $line ) {
		$label = trim( (string) ( $line['label'] ?? '' ) );

		if ( '' !== $label ) {
			$extras[] = $label;
		}
	}

	$description = array(
		__( 'Booking reference', 'seahivez-theme' ) . ': ' . $reference,
		'',
		__( 'Customer', 'seahivez-theme' ) . ':',
		$name,
		'',
		__( 'Phone', 'seahivez-theme' ) . ':',
		(string) ( $customer['phone'] ?? '' ),
		'',
		__( 'Email', 'seahivez-theme' ) . ':',
		(string) ( $customer['email'] ?? '' ),
		'',
		__( 'Package', 'seahivez-theme' ) . ':',
		$package,
		'',
		__( 'Route', 'seahivez-theme' ) . ':',
		(string) ( $booking['route']['path'] ?? $booking['route']['label'] ?? '' ),
		'',
		__( 'Guests', 'seahivez-theme' ) . ':',
		(string) max( 1, (int) ( $customer['guests'] ?? 1 ) ),
		'',
		__( 'Extras', 'seahivez-theme' ) . ':',
		! empty( $extras ) ? implode( ', ', $extras ) : __( 'None', 'seahivez-theme' ),
		'',
		__( 'Food', 'seahivez-theme' ) . ':',
		(string) $quantities['food'],
		'',
		__( 'Drinks', 'seahivez-theme' ) . ':',
		(string) $quantities['drinks'],
		'',
		__( "Children's drinks", 'seahivez-theme' ) . ':',
		(string) $quantities['children'],
		'',
		__( 'Charter total', 'seahivez-theme' ) . ':',
		seahivez_format_checkout_amount( (int) ( $booking['charter_total'] ?? 0 ) ),
		'',
		__( 'Refundable deposit', 'seahivez-theme' ) . ':',
		seahivez_format_checkout_amount( (int) ( $booking['deposit'] ?? seahivez_get_charter_security_deposit() ) ),
		'',
		__( 'Booking status', 'seahivez-theme' ) . ':',
		seahivez_get_booking_status_label( (string) ( $extra['booking_status'] ?? 'pending' ) ),
	);

	if ( ! empty( $extra['booking_id'] ) ) {
		$description[] = '';
		$description[] = __( 'WordPress booking ID', 'seahivez-theme' ) . ': ' . (int) $extra['booking_id'];
	}

	if ( ! empty( $customer['message'] ) ) {
		$description[] = '';
		$description[] = __( 'Message', 'seahivez-theme' ) . ':';
		$description[] = (string) $customer['message'];
	}

	$private = array(
		'seahivez_booking'  => '1',
		'booking_reference' => $reference,
		'booking_type'      => (string) ( $slot['booking_type'] ?? '' ),
		'slot'              => (string) ( $slot['slot'] ?? $slot['id'] ?? '' ),
		'exclusive_day'     => ! empty( $slot['exclusive_day'] ) ? '1' : '0',
	);

	if ( ! empty( $extra['booking_id'] ) ) {
		$private['booking_id'] = (string) (int) $extra['booking_id'];
	}

	if ( ! empty( $extra['environment'] ) ) {
		$private['environment'] = sanitize_key( (string) $extra['environment'] );
	}

	$timezone = seahivez_get_booking_timezone();

	return array(
		'summary'            => sprintf( 'SeaHivez — %s — %s', $package, $name ),
		'description'        => implode( "\n", $description ),
		'start'              => array(
			'dateTime' => $date . 'T' . $slot['start'] . ':00',
			'timeZone' => $timezone,
		),
		'end'                => array(
			'dateTime' => $date . 'T' . $slot['end'] . ':00',
			'timeZone' => $timezone,
		),
		'extendedProperties' => array(
			'private' => $private,
		),
	);
}

/**
 * Human-readable booking status.
 *
 * @param string $status Status slug.
 * @return string
 */
function seahivez_get_booking_status_label( $status ) {
	$labels = array(
		'pending'   => __( 'Pending', 'seahivez-theme' ),
		'confirmed' => __( 'Confirmed', 'seahivez-theme' ),
		'cancelled' => __( 'Cancelled', 'seahivez-theme' ),
	);

	$status = sanitize_key( $status );

	return $labels[ $status ] ?? $status;
}

/**
 * Human-readable calendar sync status.
 *
 * @param string $status Status slug.
 * @return string
 */
function seahivez_get_calendar_sync_status_label( $status ) {
	$labels = array(
		'synced'  => __( 'Synced', 'seahivez-theme' ),
		'failed'  => __( 'Failed', 'seahivez-theme' ),
		'pending' => __( 'Pending', 'seahivez-theme' ),
	);

	$status = sanitize_key( $status );

	return $labels[ $status ] ?? $status;
}

/**
 * Create the Google event and WordPress booking after a successful availability recheck.
 *
 * @param array<string, mixed> $customer Customer data.
 * @param array<string, mixed> $booking  Calculated booking.
 * @param array<string, mixed> $slot     Slot definition.
 * @param array<string, mixed> $options  Extra flags (is_test, environment).
 * @return array<string, mixed>|WP_Error
 */
function seahivez_create_booking_with_calendar( $customer, $booking, $slot, $options = array() ) {
	$is_test   = ! empty( $options['is_test'] );
	$reference = seahivez_generate_booking_reference( (string) ( $customer['date'] ?? '' ) );
	$event_extra = array(
		'booking_status' => 'pending',
	);

	if ( $is_test ) {
		$event_extra['environment'] = 'test';
	} elseif ( ! empty( $options['environment'] ) ) {
		$event_extra['environment'] = sanitize_key( (string) $options['environment'] );
	}

	$event = seahivez_build_google_calendar_event(
		$reference,
		$customer,
		$booking,
		$slot,
		$event_extra
	);

	$created    = seahivez_google_calendar()->create_event( $event );
	$sync_error = '';
	$event_id   = '';
	$html_link  = '';
	$sync       = 'pending';

	if ( is_wp_error( $created ) ) {
		$sync       = 'failed';
		$sync_error = $created->get_error_message();
		seahivez_log_booking_error(
			'Calendar event creation failure.',
			array(
				'reference' => $reference,
				'error'     => $created,
			)
		);
	} else {
		$event_id  = (string) ( $created['id'] ?? '' );
		$html_link = (string) ( $created['htmlLink'] ?? '' );
		$sync      = $event_id ? 'synced' : 'failed';

		if ( ! $event_id ) {
			$sync_error = __( 'Google Calendar did not return an event ID.', 'seahivez-theme' );
			$sync       = 'failed';
		}
	}

	$title = sprintf(
		'%1$s — %2$s — %3$s',
		$reference,
		(string) ( $customer['name'] ?? '' ),
		(string) ( $booking['package']['title'] ?? '' )
	);

	$post_id = wp_insert_post(
		array(
			'post_type'   => 'seahivez_booking',
			'post_status' => 'private',
			'post_title'  => $title,
		),
		true
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		seahivez_log_booking_error(
			'Booking creation failure.',
			array(
				'reference' => $reference,
				'error'     => is_wp_error( $post_id ) ? $post_id : 'insert_failed',
			)
		);

		return new WP_Error( 'booking_save', __( 'We could not save your request. Please try again.', 'seahivez-theme' ) );
	}

	$booking_status = ( $event_id && 'synced' === $sync ) ? 'confirmed' : 'pending';

	$meta = seahivez_build_booking_meta(
		$customer,
		$booking,
		$slot,
		array(
			'reference'            => $reference,
			'booking_status'       => $booking_status,
			'payment_status'       => 'unpaid',
			'payment_method'       => '',
			'google_event_id'      => $event_id,
			'google_html_link'     => $html_link,
			'calendar_sync_status' => $sync,
			'calendar_sync_error'  => $sync_error,
			'customer_email_status'=> 'pending',
			'is_test'              => $is_test,
		)
	);

	seahivez_write_booking_meta( (int) $post_id, $meta );

	if ( $event_id ) {
		$patched = seahivez_google_calendar()->update_event(
			$event_id,
			seahivez_build_google_calendar_event(
				$reference,
				$customer,
				$booking,
				$slot,
				array_merge(
					$event_extra,
					array(
						'booking_id'     => (int) $post_id,
						'booking_status' => $booking_status,
					)
				)
			)
		);

		if ( is_wp_error( $patched ) ) {
			seahivez_log_booking_error(
				'Calendar event update failure after booking save.',
				array(
					'reference' => $reference,
					'event_id'  => $event_id,
					'error'     => $patched,
				)
			);
		} elseif ( ! empty( $patched['htmlLink'] ) ) {
			update_post_meta( (int) $post_id, '_seahivez_google_html_link', esc_url_raw( (string) $patched['htmlLink'] ) );
			$html_link = (string) $patched['htmlLink'];
		}
	}

	seahivez_invalidate_month_availability_cache( (string) ( $customer['date'] ?? '' ) );

	seahivez_log_booking_info(
		'Booking calendar sync result.',
		array(
			'booking_id' => (int) $post_id,
			'reference'  => $reference,
			'event_id'   => $event_id,
			'sync'       => $sync,
			'is_test'    => $is_test ? '1' : '0',
		),
		true
	);

	$email_result = array(
		'sent'               => false,
		'smtp_configured'    => seahivez_is_smtp_configured(),
		'delivery_confirmed' => false,
	);

	if ( ! $is_test ) {
		seahivez_send_booking_request_email( $customer, $booking, (int) $post_id );

		if ( $event_id && 'synced' === $sync && 'confirmed' === $booking_status ) {
			$sent = seahivez_send_customer_booking_confirmation( (int) $post_id );

			if ( is_array( $sent ) ) {
				$email_result = $sent;
			}
		}
	}

	return array(
		'post_id'                 => (int) $post_id,
		'reference'               => $reference,
		'google_event_id'         => $event_id,
		'google_html_link'        => $html_link,
		'calendar_sync_status'    => $sync,
		'calendar_sync_error'     => $sync_error,
		'booking_status'          => $booking_status,
		'customer_email_status'   => (string) get_post_meta( (int) $post_id, '_seahivez_customer_email_status', true ),
		'customer_email_sent'     => ! empty( $email_result['sent'] ),
		'customer_email_delivery' => ! empty( $email_result['delivery_confirmed'] ),
	);
}

/**
 * Cancel the Google Calendar event for a WordPress booking.
 *
 * @param int $post_id Booking ID.
 * @return true|WP_Error
 */
function seahivez_cancel_booking_calendar_event( $post_id ) {
	$event_id = (string) get_post_meta( $post_id, '_seahivez_google_event_id', true );

	if ( '' === $event_id ) {
		return true;
	}

	$result = seahivez_google_calendar()->delete_event( $event_id );

	if ( is_wp_error( $result ) ) {
		update_post_meta( $post_id, '_seahivez_calendar_sync_status', 'failed' );
		update_post_meta( $post_id, '_seahivez_calendar_sync_error', $result->get_error_message() );

		return $result;
	}

	update_post_meta( $post_id, '_seahivez_calendar_sync_status', 'synced' );
	update_post_meta( $post_id, '_seahivez_calendar_sync_error', '' );

	return true;
}

/**
 * Update Google event description after a status change.
 *
 * @param int    $post_id Booking ID.
 * @param string $status  New status.
 */
function seahivez_sync_booking_calendar_status( $post_id, $status ) {
	$event_id = (string) get_post_meta( $post_id, '_seahivez_google_event_id', true );

	if ( '' === $event_id ) {
		return;
	}

	$customer = get_post_meta( $post_id, '_seahivez_customer', true );
	$booking  = get_post_meta( $post_id, '_seahivez_booking', true );
	$slot     = seahivez_get_charter_slot( (string) get_post_meta( $post_id, '_seahivez_slot', true ) );
	$reference = (string) get_post_meta( $post_id, '_seahivez_booking_reference', true );

	if ( ! is_array( $customer ) || ! is_array( $booking ) || empty( $slot ) ) {
		return;
	}

	$updated = seahivez_google_calendar()->update_event(
		$event_id,
		seahivez_build_google_calendar_event(
			$reference,
			$customer,
			$booking,
			$slot,
			array(
				'booking_status' => $status,
				'booking_id'     => $post_id,
			)
		)
	);

	if ( is_wp_error( $updated ) ) {
		seahivez_log_booking_error(
			'Calendar event status update failure.',
			array(
				'booking_id' => $post_id,
				'error'      => $updated,
			)
		);
	}
}
