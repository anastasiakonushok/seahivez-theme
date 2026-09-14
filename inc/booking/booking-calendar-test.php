<?php
/**
 * Admin-only Google Calendar diagnostic page.
 *
 * @package seahivez-theme
 */

/**
 * Stored manual test event (Google only, not a WordPress booking).
 */
const SEAHIVEZ_GCAL_TEST_EVENT_OPTION = 'seahivez_gcal_manual_test_event';

/**
 * Stored WordPress test booking ID created from this page.
 */
const SEAHIVEZ_GCAL_TEST_BOOKING_OPTION = 'seahivez_gcal_manual_test_booking';

/**
 * Last connection/write probe snapshot.
 */
const SEAHIVEZ_GCAL_TEST_STATUS_OPTION = 'seahivez_gcal_last_probe';

/**
 * Register Calendar Test under Booking Requests.
 */
function seahivez_register_calendar_test_page() {
	add_submenu_page(
		'edit.php?post_type=seahivez_booking',
		__( 'Calendar Test', 'seahivez-theme' ),
		__( 'Calendar Test', 'seahivez-theme' ),
		'manage_options',
		'seahivez-calendar-test',
		'seahivez_render_calendar_test_page'
	);
}
add_action( 'admin_menu', 'seahivez_register_calendar_test_page' );

/**
 * Calendar Test admin URL.
 *
 * @param array<string, string> $args Query args.
 * @return string
 */
function seahivez_calendar_test_url( $args = array() ) {
	return add_query_arg(
		array_merge(
			array(
				'post_type' => 'seahivez_booking',
				'page'      => 'seahivez-calendar-test',
			),
			$args
		),
		admin_url( 'edit.php' )
	);
}

/**
 * Tomorrow (or $days ahead) in the booking timezone.
 *
 * @param int $days Days ahead.
 * @return string Y-m-d
 */
function seahivez_calendar_test_future_date( $days = 1 ) {
	$now = new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() );

	return $now->modify( '+' . max( 1, (int) $days ) . ' day' )->format( 'Y-m-d' );
}

/**
 * Persist an admin notice for the current user after redirect.
 *
 * @param array<string, mixed> $notice Notice payload.
 */
function seahivez_calendar_test_set_notice( $notice ) {
	set_transient( 'seahivez_gcal_test_notice_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
}

/**
 * Consume the redirected admin notice.
 *
 * @return array<string, mixed>|null
 */
function seahivez_calendar_test_get_notice() {
	$key    = 'seahivez_gcal_test_notice_' . get_current_user_id();
	$notice = get_transient( $key );

	if ( is_array( $notice ) ) {
		delete_transient( $key );
		return $notice;
	}

	return null;
}

/**
 * Store last probe flags for the status panel.
 *
 * @param array<string, mixed> $status Status flags.
 */
function seahivez_calendar_test_store_status( $status ) {
	$current = get_option( SEAHIVEZ_GCAL_TEST_STATUS_OPTION, array() );

	if ( ! is_array( $current ) ) {
		$current = array();
	}

	update_option(
		SEAHIVEZ_GCAL_TEST_STATUS_OPTION,
		array_merge(
			$current,
			$status,
			array(
				'at' => ( new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() ) )->format( 'Y-m-d H:i:s' ),
			)
		),
		false
	);
}

/**
 * Configuration snapshot. Never includes private_key, tokens, or JSON.
 *
 * @return array<string, mixed>
 */
function seahivez_calendar_test_config_status() {
	$secrets_path = WP_CONTENT_DIR . '/seahivez-secrets.php';
	$json_path    = seahivez_get_google_service_account_path();
	$calendar_id  = seahivez_get_google_calendar_id();
	$json_found   = $json_path && file_exists( $json_path );
	$json_read    = $json_found && is_readable( $json_path );
	$email        = '';

	if ( $json_read ) {
		$email = seahivez_get_google_service_account_email();
	}

	$probe = get_option( SEAHIVEZ_GCAL_TEST_STATUS_OPTION, array() );
	$probe = is_array( $probe ) ? $probe : array();

	return array(
		'secrets_file'     => is_readable( $secrets_path ),
		'calendar_id'      => $calendar_id,
		'calendar_ok'      => '' !== $calendar_id,
		'json_path'        => $json_path,
		'json_found'       => $json_found,
		'json_readable'    => $json_read,
		'service_email'    => $email,
		'timezone'         => seahivez_get_booking_timezone(),
		'auth'             => $probe['auth'] ?? null,
		'read'             => $probe['read'] ?? null,
		'write'            => $probe['write'] ?? null,
		'calendar_name'    => (string) ( $probe['calendar_name'] ?? 'SeaHivez Bookings' ),
		'probed_at'        => (string) ( $probe['at'] ?? '' ),
	);
}

/**
 * Summarize a Google event for the admin table. Never includes tokens or keys.
 *
 * @param array<string, mixed> $event Google event.
 * @return array<string, mixed>
 */
function seahivez_calendar_test_summarize_event( $event ) {
	$tz      = seahivez_get_booking_datetimezone();
	$start   = $event['start'] ?? array();
	$end     = $event['end'] ?? array();
	$all_day = ! empty( $start['date'] );
	$props   = seahivez_google_event_private_properties( $event );

	try {
		if ( $all_day ) {
			$start_local = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $start['date'], $tz );
			$end_local   = ! empty( $end['date'] )
				? DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $end['date'], $tz )
				: $start_local;
			$date_label  = $start_local ? $start_local->format( 'Y-m-d' ) : '';
			$start_label = __( 'All day', 'seahivez-theme' );
			$end_label   = $end_local ? $end_local->modify( '-1 day' )->format( 'Y-m-d' ) : '';
		} else {
			$start_local = new DateTimeImmutable( (string) ( $start['dateTime'] ?? '' ) );
			$end_local   = new DateTimeImmutable( (string) ( $end['dateTime'] ?? '' ) );
			$start_local = $start_local->setTimezone( $tz );
			$end_local   = $end_local->setTimezone( $tz );
			$date_label  = $start_local->format( 'Y-m-d' );
			$start_label = $start_local->format( 'H:i' );
			$end_label   = $end_local->format( 'H:i' );
		}
	} catch ( Exception $e ) {
		$date_label  = '';
		$start_label = '';
		$end_label   = '';
	}

	$meta_keys = array( 'booking_reference', 'booking_type', 'slot', 'exclusive_day', 'environment' );
	$meta      = array();

	foreach ( $meta_keys as $key ) {
		if ( isset( $props[ $key ] ) && '' !== (string) $props[ $key ] ) {
			$meta[ $key ] = (string) $props[ $key ];
		}
	}

	return array(
		'id'       => (string) ( $event['id'] ?? '' ),
		'title'    => (string) ( $event['summary'] ?? __( 'Untitled event', 'seahivez-theme' ) ),
		'date'     => $date_label,
		'start'    => $start_label,
		'end'      => $end_label,
		'all_day'  => $all_day,
		'htmlLink' => esc_url_raw( (string) ( $event['htmlLink'] ?? '' ) ),
		'meta'     => $meta,
	);
}

/**
 * Body for the lasting manual test event.
 *
 * @param string $date Y-m-d.
 * @return array<string, mixed>
 */
function seahivez_calendar_test_manual_event_body( $date ) {
	$timezone = seahivez_get_booking_timezone();
	$slot     = seahivez_get_charter_slot( 'half_day_afternoon' );

	$description = implode(
		"\n",
		array(
			'TEST BOOKING CREATED FROM WORDPRESS',
			'',
			'Customer:',
			'Google Calendar Test',
			'',
			'Package:',
			'Half Day Charter',
			'',
			'Slot:',
			'15:00–19:00',
			'',
			'Route:',
			"S'Arenal → Cala de Reina → Cala Vela → Es Rocal → S'Arenal",
			'',
			'Guests:',
			'4',
			'',
			'Charter total:',
			'€1500',
			'',
			'Refundable deposit:',
			'€300',
			'',
			'This is a test event only.',
		)
	);

	return array(
		'summary'            => 'SeaHivez TEST — Half Day Charter',
		'description'        => $description,
		'start'              => array(
			'dateTime' => $date . 'T15:00:00',
			'timeZone' => $timezone,
		),
		'end'                => array(
			'dateTime' => $date . 'T19:00:00',
			'timeZone' => $timezone,
		),
		'extendedProperties' => array(
			'private' => array(
				'seahivez_booking'  => '1',
				'booking_reference' => 'TEST-GCAL',
				'booking_type'      => (string) ( $slot['booking_type'] ?? 'half_day' ),
				'slot'              => (string) ( $slot['slot'] ?? 'afternoon' ),
				'exclusive_day'     => '0',
				'environment'       => 'test',
			),
		),
	);
}

/**
 * Build a checkout-like Half Day afternoon payload.
 *
 * @param string $date Y-m-d.
 * @return array{customer: array<string, mixed>, booking: array<string, mixed>, slot: array<string, mixed>}|WP_Error
 */
function seahivez_calendar_test_half_day_payload( $date ) {
	$slot = seahivez_get_charter_slot( 'half_day_afternoon' );

	if ( empty( $slot ) ) {
		return new WP_Error( 'invalid_slot', __( 'Half Day afternoon slot is not configured.', 'seahivez-theme' ) );
	}

	$booking = seahivez_calculate_charter_booking(
		array(
			'package'    => 'half-day',
			'route_id'   => 'half-day-east',
			'extras'     => array(),
			'quantities' => array(
				'food'     => 0,
				'drinks'   => 0,
				'children' => 0,
			),
		)
	);

	if ( empty( $booking ) ) {
		$booking = array(
			'package'       => array(
				'key'   => 'half-day',
				'title' => 'Half Day Charter',
				'price' => 1500,
			),
			'route'         => array(
				'id'    => 'half-day-east',
				'label' => 'East Coast',
				'path'  => "S'Arenal → Cala de Reina → Cala Vela → Es Rocal → S'Arenal",
			),
			'charter_total' => 1500,
			'deposit'       => seahivez_get_charter_security_deposit(),
			'extras_lines'  => array(),
			'price_lines'   => array(
				array(
					'key'    => 'base',
					'amount' => 1500,
				),
			),
			'selection'     => array(
				'quantities' => array(
					'food'     => 0,
					'drinks'   => 0,
					'children' => 0,
				),
			),
		);
	}

	$customer = array(
		'name'           => 'Test Customer',
		'email'          => 'test@example.com',
		'phone'          => '+000000000',
		'date'           => $date,
		'guests'         => 4,
		'message'        => 'TEST BOOKING CREATED FROM WORDPRESS',
		'slot'           => 'half_day_afternoon',
		'time_slot'      => (string) ( $slot['form_value'] ?? 'afternoon' ),
		'preferred_time' => seahivez_format_slot_time_label( $slot ),
		'start_time'     => (string) ( $slot['start'] ?? '15:00' ),
		'end_time'       => (string) ( $slot['end'] ?? '19:00' ),
	);

	return array(
		'customer' => $customer,
		'booking'  => $booking,
		'slot'     => $slot,
	);
}

/**
 * Run JWT auth + calendar read.
 *
 * @return array<string, mixed>
 */
function seahivez_calendar_test_run_connection() {
	$result = array(
		'ok'             => false,
		'auth'           => false,
		'calendar_found' => false,
		'read'           => false,
		'calendar_name'  => '',
		'events'         => array(),
		'error'          => '',
		'messages'       => array(),
	);

	$config = seahivez_calendar_test_config_status();

	if ( ! $config['calendar_ok'] ) {
		$result['error']      = __( 'Invalid Calendar ID', 'seahivez-theme' );
		$result['messages'][] = $result['error'];
		seahivez_calendar_test_store_status( array( 'auth' => false, 'read' => false ) );
		return $result;
	}

	if ( ! $config['json_found'] || ! $config['json_readable'] ) {
		$result['error']      = __( 'Credentials file missing', 'seahivez-theme' );
		$result['messages'][] = $result['error'];
		seahivez_calendar_test_store_status( array( 'auth' => false, 'read' => false ) );
		return $result;
	}

	$token = seahivez_google_calendar()->get_access_token( true );

	if ( is_wp_error( $token ) ) {
		$result['error']      = seahivez_google_calendar_human_error( $token );
		$result['messages'][] = __( 'Authentication failed', 'seahivez-theme' );
		$result['messages'][] = $result['error'];
		seahivez_calendar_test_store_status( array( 'auth' => false, 'read' => false ) );
		seahivez_log_booking_error( 'Calendar test authentication failed.', array( 'error' => $token ) );
		return $result;
	}

	$result['auth']       = true;
	$result['messages'][] = __( 'Authentication successful', 'seahivez-theme' );

	$calendar = seahivez_google_calendar()->get_calendar();

	if ( is_wp_error( $calendar ) ) {
		$result['error']      = seahivez_google_calendar_human_error( $calendar );
		$result['messages'][] = $result['error'];
		seahivez_log_booking_error( 'Calendar test calendar lookup failed.', array( 'error' => $calendar ) );
	} else {
		$result['calendar_found'] = true;
		$result['calendar_name']  = (string) ( $calendar['summary'] ?? 'SeaHivez Bookings' );
		$result['messages'][]     = __( 'Calendar found', 'seahivez-theme' );
	}

	$events = seahivez_google_calendar()->list_upcoming_events( 10 );

	if ( is_wp_error( $events ) ) {
		$result['error']      = seahivez_google_calendar_human_error( $events );
		$result['messages'][] = $result['error'];
		seahivez_calendar_test_store_status(
			array(
				'auth'          => true,
				'read'          => false,
				'calendar_name' => $result['calendar_name'],
			)
		);
		seahivez_log_booking_error( 'Calendar test read failed.', array( 'error' => $events ) );
		return $result;
	}

	$result['read']     = true;
	$result['ok']       = $result['auth'] && $result['read'];
	$result['events']   = $events;
	$result['messages'][] = __( 'Read permission works', 'seahivez-theme' );

	seahivez_calendar_test_store_status(
		array(
			'auth'          => true,
			'read'          => true,
			'calendar_name' => $result['calendar_name'],
		)
	);

	seahivez_log_booking_info(
		'Calendar test connection succeeded.',
		array(
			'calendar_name' => $result['calendar_name'],
			'event_count'   => count( $events ),
		),
		true
	);

	return $result;
}

/**
 * Create / read / delete a temporary event immediately.
 *
 * @return array<string, mixed>
 */
function seahivez_calendar_test_run_crud() {
	$result = array(
		'create'   => false,
		'read'     => false,
		'delete'   => false,
		'event_id' => '',
		'error'    => '',
	);

	$date     = seahivez_calendar_test_future_date( 21 );
	$timezone = seahivez_get_booking_timezone();
	$stamp    = ( new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() ) )->format( 'YmdHis' );

	$created = seahivez_google_calendar()->create_event(
		array(
			'summary'            => 'SeaHivez TEMP CRUD TEST ' . $stamp,
			'description'        => 'Temporary write test. Deleted immediately.',
			'start'              => array(
				'dateTime' => $date . 'T12:00:00',
				'timeZone' => $timezone,
			),
			'end'                => array(
				'dateTime' => $date . 'T12:15:00',
				'timeZone' => $timezone,
			),
			'extendedProperties' => array(
				'private' => array(
					'seahivez_booking' => '1',
					'environment'      => 'test',
					'exclusive_day'    => '0',
				),
			),
		)
	);

	if ( is_wp_error( $created ) ) {
		$result['error'] = seahivez_google_calendar_human_error( $created );
		seahivez_calendar_test_store_status( array( 'write' => false ) );
		return $result;
	}

	$event_id = (string) ( $created['id'] ?? '' );

	if ( '' === $event_id ) {
		$result['error'] = __( 'Google Calendar did not return an event ID.', 'seahivez-theme' );
		seahivez_calendar_test_store_status( array( 'write' => false ) );
		return $result;
	}

	$result['create']   = true;
	$result['event_id'] = $event_id;

	$fetched = seahivez_google_calendar()->get_event( $event_id );

	if ( is_wp_error( $fetched ) || (string) ( $fetched['id'] ?? '' ) !== $event_id ) {
		$result['error'] = is_wp_error( $fetched )
			? seahivez_google_calendar_human_error( $fetched )
			: __( 'Read-back event ID did not match.', 'seahivez-theme' );
	} else {
		$result['read'] = true;
	}

	$deleted = seahivez_google_calendar()->delete_event( $event_id );

	if ( is_wp_error( $deleted ) ) {
		$result['error'] = seahivez_google_calendar_human_error( $deleted );
		seahivez_calendar_test_store_status( array( 'write' => false ) );
		return $result;
	}

	$result['delete'] = true;
	seahivez_calendar_test_store_status( array( 'write' => $result['create'] && $result['read'] && $result['delete'] ) );

	return $result;
}

/**
 * Create the lasting manual test event.
 *
 * @return array<string, mixed>|WP_Error
 */
function seahivez_calendar_test_create_manual_event() {
	$date    = seahivez_calendar_test_future_date( 1 );
	$created = seahivez_google_calendar()->create_event( seahivez_calendar_test_manual_event_body( $date ) );

	if ( is_wp_error( $created ) ) {
		return $created;
	}

	$event_id  = (string) ( $created['id'] ?? '' );
	$html_link = esc_url_raw( (string) ( $created['htmlLink'] ?? '' ) );

	if ( '' === $event_id ) {
		return new WP_Error( 'calendar_http', __( 'Google Calendar did not return an event ID.', 'seahivez-theme' ) );
	}

	$record = array(
		'event_id'  => $event_id,
		'html_link' => $html_link,
		'date'      => $date,
		'start'     => $date . ' 15:00',
		'end'       => $date . ' 19:00',
		'calendar'  => 'SeaHivez Bookings',
	);

	update_option( SEAHIVEZ_GCAL_TEST_EVENT_OPTION, $record, false );
	seahivez_calendar_test_store_status( array( 'write' => true ) );

	return $record;
}

/**
 * Delete the stored manual test event only.
 *
 * @return true|WP_Error
 */
function seahivez_calendar_test_delete_manual_event() {
	$record = get_option( SEAHIVEZ_GCAL_TEST_EVENT_OPTION, array() );
	$id     = is_array( $record ) ? (string) ( $record['event_id'] ?? '' ) : '';

	if ( '' === $id ) {
		return new WP_Error( 'not_found', __( 'No stored test event to delete.', 'seahivez-theme' ) );
	}

	$deleted = seahivez_google_calendar()->delete_event( $id );

	if ( is_wp_error( $deleted ) ) {
		return $deleted;
	}

	delete_option( SEAHIVEZ_GCAL_TEST_EVENT_OPTION );

	return true;
}

/**
 * Create a WordPress test booking and Google event using checkout availability.
 *
 * @return array<string, mixed>|WP_Error
 */
function seahivez_calendar_test_create_wp_booking() {
	$date    = seahivez_calendar_test_future_date( 1 );
	$payload = seahivez_calendar_test_half_day_payload( $date );

	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	return seahivez_with_booking_date_lock(
		$date,
		static function () use ( $date, $payload ) {
			$available = seahivez_assert_slot_available( $date, 'half-day', 'half_day_afternoon' );

			if ( is_wp_error( $available ) ) {
				return $available;
			}

			$created = seahivez_create_booking_with_calendar(
				$payload['customer'],
				$payload['booking'],
				$payload['slot'],
				array(
					'is_test' => true,
				)
			);

			if ( is_wp_error( $created ) ) {
				return $created;
			}

			update_option(
				SEAHIVEZ_GCAL_TEST_BOOKING_OPTION,
				array(
					'booking_id'       => (int) $created['post_id'],
					'reference'        => (string) $created['reference'],
					'google_event_id'  => (string) $created['google_event_id'],
					'html_link'        => (string) $created['google_html_link'],
					'sync'             => (string) $created['calendar_sync_status'],
					'date'             => $date,
				),
				false
			);

			if ( ! empty( $created['google_event_id'] ) ) {
				seahivez_calendar_test_store_status( array( 'write' => true ) );
			}

			return $created;
		}
	);
}

/**
 * Delete a test-only WordPress booking and its Google event.
 *
 * @param int $post_id Booking ID.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_calendar_test_delete_wp_booking( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 || 'seahivez_booking' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'not_found', __( 'Test booking was not found.', 'seahivez-theme' ) );
	}

	if ( '1' !== (string) get_post_meta( $post_id, '_seahivez_is_test', true ) ) {
		return new WP_Error( 'forbidden', __( 'This is not a test booking and cannot be deleted from this page.', 'seahivez-theme' ) );
	}

	$event_id     = (string) get_post_meta( $post_id, '_seahivez_google_event_id', true );
	$calendar_msg = __( 'No Google event was stored.', 'seahivez-theme' );

	if ( '' !== $event_id ) {
		$deleted = seahivez_google_calendar()->delete_event( $event_id );

		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}

		$calendar_msg = __( 'Google Calendar event deleted.', 'seahivez-theme' );
	}

	$trashed = wp_trash_post( $post_id );

	if ( ! $trashed ) {
		return new WP_Error( 'booking_save', __( 'The Google event was deleted, but the WordPress booking could not be trashed.', 'seahivez-theme' ) );
	}

	$stored = get_option( SEAHIVEZ_GCAL_TEST_BOOKING_OPTION, array() );

	if ( is_array( $stored ) && (int) ( $stored['booking_id'] ?? 0 ) === $post_id ) {
		delete_option( SEAHIVEZ_GCAL_TEST_BOOKING_OPTION );
	}

	return array(
		'calendar'         => '' !== $event_id,
		'wordpress'        => true,
		'calendar_message' => $calendar_msg,
	);
}

/**
 * Latest booking requests for the diagnostic table.
 *
 * @param int $limit Number of posts.
 * @return array<int, array<string, mixed>>
 */
function seahivez_calendar_test_latest_bookings( $limit = 8 ) {
	$query = new WP_Query(
		array(
			'post_type'      => 'seahivez_booking',
			'post_status'    => array( 'private', 'publish', 'draft', 'trash' ),
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$rows = array();

	foreach ( $query->posts as $post ) {
		$post_id = (int) $post->ID;
		$extras  = get_post_meta( $post_id, '_seahivez_extras', true );
		$labels  = array();

		if ( is_array( $extras ) ) {
			foreach ( $extras as $extra ) {
				$label = trim( (string) ( $extra['label'] ?? '' ) );

				if ( '' !== $label ) {
					$labels[] = $label;
				}
			}
		}

		$rows[] = array(
			'id'              => $post_id,
			'is_test'         => '1' === (string) get_post_meta( $post_id, '_seahivez_is_test', true ),
			'reference'       => (string) get_post_meta( $post_id, '_seahivez_booking_reference', true ),
			'name'            => (string) get_post_meta( $post_id, '_seahivez_customer_name', true ),
			'email'           => (string) get_post_meta( $post_id, '_seahivez_customer_email', true ),
			'phone'           => (string) get_post_meta( $post_id, '_seahivez_customer_phone', true ),
			'date'            => (string) get_post_meta( $post_id, '_seahivez_charter_date', true ),
			'package'         => (string) get_post_meta( $post_id, '_seahivez_package', true ),
			'slot'            => (string) get_post_meta( $post_id, '_seahivez_slot', true ),
			'start'           => (string) get_post_meta( $post_id, '_seahivez_start_time', true ),
			'end'             => (string) get_post_meta( $post_id, '_seahivez_end_time', true ),
			'route'           => (string) get_post_meta( $post_id, '_seahivez_route_path', true ),
			'guests'          => (int) get_post_meta( $post_id, '_seahivez_guests', true ),
			'extras'          => $labels ? implode( ', ', $labels ) : __( 'None', 'seahivez-theme' ),
			'food'            => (int) get_post_meta( $post_id, '_seahivez_food_qty', true ),
			'drinks'          => (int) get_post_meta( $post_id, '_seahivez_drinks_qty', true ),
			'children'        => (int) get_post_meta( $post_id, '_seahivez_children_qty', true ),
			'base'            => (int) get_post_meta( $post_id, '_seahivez_base_price', true ),
			'route_surcharge' => (int) get_post_meta( $post_id, '_seahivez_route_surcharge', true ),
			'extras_total'    => (int) get_post_meta( $post_id, '_seahivez_extras_total', true ),
			'food_total'      => (int) get_post_meta( $post_id, '_seahivez_food_drinks_total', true ),
			'total'           => (int) get_post_meta( $post_id, '_seahivez_charter_total', true ),
			'deposit'         => (int) get_post_meta( $post_id, '_seahivez_deposit', true ),
			'booking_status'  => (string) get_post_meta( $post_id, '_seahivez_booking_status', true ),
			'payment_status'  => (string) get_post_meta( $post_id, '_seahivez_payment_status', true ),
			'event_id'        => (string) get_post_meta( $post_id, '_seahivez_google_event_id', true ),
			'sync'            => (string) get_post_meta( $post_id, '_seahivez_calendar_sync_status', true ),
			'email_status'    => (string) get_post_meta( $post_id, '_seahivez_customer_email_status', true ),
			'email_sent_at'   => (string) get_post_meta( $post_id, '_seahivez_customer_email_sent_at', true ),
		);
	}

	return $rows;
}

/**
 * Handle Calendar Test POST actions.
 */
function seahivez_handle_calendar_test_actions() {
	if ( ! is_admin() || empty( $_POST['seahivez_calendar_test_action'] ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to run Calendar Test.', 'seahivez-theme' ) );
	}

	check_admin_referer( 'seahivez_calendar_test' );

	$action = sanitize_key( wp_unslash( $_POST['seahivez_calendar_test_action'] ) );
	$notice = array(
		'type'     => 'success',
		'title'    => '',
		'messages' => array(),
		'data'     => array(),
	);

	switch ( $action ) {
		case 'test_connection':
			$run                 = seahivez_calendar_test_run_connection();
			$notice['type']      = $run['ok'] ? 'success' : 'error';
			$notice['title']     = $run['ok']
				? __( 'Google Calendar connection', 'seahivez-theme' )
				: __( 'Connection test failed', 'seahivez-theme' );
			$notice['messages']  = $run['messages'];
			$notice['data']      = array(
				'auth'           => $run['auth'],
				'calendar_found' => $run['calendar_found'],
				'read'           => $run['read'],
			);
			break;

		case 'create_test_event':
			$created = seahivez_calendar_test_create_manual_event();

			if ( is_wp_error( $created ) ) {
				$notice['type']      = 'error';
				$notice['title']     = __( 'Could not create test event', 'seahivez-theme' );
				$notice['messages']  = array( seahivez_google_calendar_human_error( $created ) );
			} else {
				$notice['title']    = __( 'Test event created successfully', 'seahivez-theme' );
				$notice['messages'] = array(
					__( 'Google Event ID:', 'seahivez-theme' ) . ' ' . $created['event_id'],
					__( 'Event start:', 'seahivez-theme' ) . ' ' . $created['start'] . ' Europe/Madrid',
					__( 'Event end:', 'seahivez-theme' ) . ' ' . $created['end'] . ' Europe/Madrid',
					__( 'Calendar:', 'seahivez-theme' ) . ' SeaHivez Bookings',
				);
				$notice['data']     = $created;
			}
			break;

		case 'delete_test_event':
			$deleted = seahivez_calendar_test_delete_manual_event();

			if ( is_wp_error( $deleted ) ) {
				$notice['type']     = 'error';
				$notice['title']    = __( 'Could not delete test event', 'seahivez-theme' );
				$notice['messages'] = array( seahivez_google_calendar_human_error( $deleted ) ?: $deleted->get_error_message() );
			} else {
				$notice['title']    = __( 'Test event deleted from Google Calendar', 'seahivez-theme' );
				$notice['messages'] = array( $notice['title'] );
			}
			break;

		case 'crud_test':
			$crud               = seahivez_calendar_test_run_crud();
			$notice['type']     = ( $crud['create'] && $crud['read'] && $crud['delete'] ) ? 'success' : 'error';
			$notice['title']    = __( 'TEST CREATE / READ / DELETE', 'seahivez-theme' );
			$notice['messages'] = array(
				'CREATE  ' . ( $crud['create'] ? '✓' : '✗' ),
				'READ    ' . ( $crud['read'] ? '✓' : '✗' ),
				'DELETE  ' . ( $crud['delete'] ? '✓' : '✗' ),
			);

			if ( $crud['event_id'] ) {
				$notice['messages'][] = __( 'Temporary Google Event ID:', 'seahivez-theme' ) . ' ' . $crud['event_id'];
			}

			if ( $crud['error'] ) {
				$notice['messages'][] = $crud['error'];
			}
			break;

		case 'create_test_booking':
			$created = seahivez_calendar_test_create_wp_booking();

			if ( is_wp_error( $created ) ) {
				$code               = $created->get_error_code();
				$notice['type']     = 'error';
				$notice['title']    = __( 'Test booking was not created', 'seahivez-theme' );
				$notice['messages'] = array(
					'unavailable' === $code
						? __( 'That slot is already occupied. Delete the conflicting event first.', 'seahivez-theme' )
						: ( seahivez_google_calendar_human_error( $created ) ?: $created->get_error_message() ),
				);
			} else {
				$synced             = 'synced' === ( $created['calendar_sync_status'] ?? '' );
				$notice['type']     = $synced ? 'success' : 'error';
				$notice['title']    = __( 'WORDPRESS BOOKING', 'seahivez-theme' );
				$notice['messages'] = array(
					__( 'Booking ID:', 'seahivez-theme' ) . ' ' . (int) $created['post_id'],
					__( 'Booking reference:', 'seahivez-theme' ) . ' ' . $created['reference'],
					__( 'Google Calendar event:', 'seahivez-theme' ) . ' ' . ( $created['google_event_id'] ? __( 'Created', 'seahivez-theme' ) : __( 'Failed', 'seahivez-theme' ) ),
					__( 'Google Event ID:', 'seahivez-theme' ) . ' ' . ( $created['google_event_id'] ?: '—' ),
					__( 'Calendar sync:', 'seahivez-theme' ) . ' ' . ( $synced ? '✓ Synced' : ( $created['calendar_sync_status'] ?: 'failed' ) ),
				);
			}
			break;

		case 'delete_test_booking':
			$booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
			$deleted    = seahivez_calendar_test_delete_wp_booking( $booking_id );

			if ( is_wp_error( $deleted ) ) {
				$notice['type']     = 'error';
				$notice['title']    = __( 'Could not delete test booking', 'seahivez-theme' );
				$notice['messages'] = array( seahivez_google_calendar_human_error( $deleted ) ?: $deleted->get_error_message() );
			} else {
				$notice['title']    = __( 'Test booking cleanup', 'seahivez-theme' );
				$notice['messages'] = array(
					$deleted['calendar_message'],
					__( 'WordPress test booking moved to trash.', 'seahivez-theme' ),
				);
			}
			break;

		case 'send_test_email':
			$test_to = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( $_POST['test_email'] ) ) : '';
			$sent    = seahivez_send_test_customer_confirmation_email( $test_to );
			$mail    = seahivez_get_mail_transport_status();

			if ( is_wp_error( $sent ) ) {
				$notice['type']     = 'error';
				$notice['title']    = __( 'Test confirmation email was not sent', 'seahivez-theme' );
				$notice['messages'] = array( $sent->get_error_message() );
			} else {
				$notice['type']  = ! empty( $sent['sent'] ) ? 'success' : 'error';
				$notice['title'] = __( 'Test confirmation email', 'seahivez-theme' );
				$notice['messages'] = array(
					__( 'Recipient:', 'seahivez-theme' ) . ' ' . (string) ( $sent['to'] ?? $test_to ),
					__( 'wp_mail() returned true', 'seahivez-theme' ) . ': ' . ( ! empty( $sent['sent'] ) ? __( 'Yes', 'seahivez-theme' ) : __( 'No', 'seahivez-theme' ) ),
					__( 'SMTP configured', 'seahivez-theme' ) . ': ' . ( ! empty( $sent['smtp_configured'] ) ? __( 'Yes', 'seahivez-theme' ) : __( 'No', 'seahivez-theme' ) ),
					__( 'Inbox delivery confirmed', 'seahivez-theme' ) . ': ' . ( ! empty( $sent['delivery_confirmed'] ) ? __( 'Yes', 'seahivez-theme' ) : __( 'No', 'seahivez-theme' ) ),
					(string) $mail['note'],
				);
			}
			break;

		default:
			return;
	}

	seahivez_calendar_test_set_notice( $notice );
	wp_safe_redirect( seahivez_calendar_test_url() );
	exit;
}
add_action( 'admin_init', 'seahivez_handle_calendar_test_actions' );

/**
 * Render a status pill.
 *
 * @param bool|null $value Connected flag.
 * @param string    $yes   Positive label.
 * @param string    $no    Negative label.
 */
function seahivez_calendar_test_status_label( $value, $yes, $no ) {
	if ( null === $value ) {
		echo '<span class="seahivez-gcal-pill seahivez-gcal-pill--muted">' . esc_html__( 'Not tested', 'seahivez-theme' ) . '</span>';
		return;
	}

	$class = $value ? 'seahivez-gcal-pill--ok' : 'seahivez-gcal-pill--fail';
	echo '<span class="seahivez-gcal-pill ' . esc_attr( $class ) . '">' . esc_html( $value ? $yes : $no ) . '</span>';
}

/**
 * Render the Calendar Test page.
 */
function seahivez_render_calendar_test_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'seahivez-theme' ) );
	}

	$config      = seahivez_calendar_test_config_status();
	$notice      = seahivez_calendar_test_get_notice();
	$mail        = seahivez_get_mail_transport_status();
	$manual      = get_option( SEAHIVEZ_GCAL_TEST_EVENT_OPTION, array() );
	$test_book   = get_option( SEAHIVEZ_GCAL_TEST_BOOKING_OPTION, array() );
	$avail_date  = seahivez_sanitize_charter_date( wp_unslash( $_GET['availability_date'] ?? '' ) );
	$avail_date  = $avail_date ? $avail_date : seahivez_calendar_test_future_date( 1 );
	$availability = seahivez_get_date_availability( $avail_date, true );
	$events      = array();
	$events_error = '';

	if ( $config['json_readable'] && $config['calendar_ok'] ) {
		$listed = seahivez_google_calendar()->list_upcoming_events( 10 );

		if ( is_wp_error( $listed ) ) {
			$events_error = seahivez_google_calendar_human_error( $listed );
		} else {
			foreach ( $listed as $event ) {
				$events[] = seahivez_calendar_test_summarize_event( $event );
			}
		}
	}

	$slot_cards = array(
		'full_day'           => __( 'FULL DAY', 'seahivez-theme' ),
		'half_day_morning'   => __( 'HALF DAY MORNING', 'seahivez-theme' ),
		'half_day_afternoon' => __( 'HALF DAY AFTERNOON', 'seahivez-theme' ),
		'sunset'             => __( 'SUNSET', 'seahivez-theme' ),
	);

	$bookings = seahivez_calendar_test_latest_bookings();
	?>
	<style>
		.seahivez-gcal { max-width: 1100px; }
		.seahivez-gcal h2 { margin-top: 1.75em; }
		.seahivez-gcal-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
		.seahivez-gcal-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 16px; }
		.seahivez-gcal-card dt { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #646970; margin: 0 0 4px; }
		.seahivez-gcal-card dd { margin: 0 0 10px; font-weight: 600; }
		.seahivez-gcal-card dd:last-child { margin-bottom: 0; }
		.seahivez-gcal-pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
		.seahivez-gcal-pill--ok { background: #edfaef; color: #1e4620; }
		.seahivez-gcal-pill--fail { background: #fcf0f1; color: #8a2424; }
		.seahivez-gcal-pill--muted { background: #f0f0f1; color: #50575e; }
		.seahivez-gcal-actions { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0; }
		.seahivez-gcal-meta { color: #646970; font-size: 12px; }
		.seahivez-gcal-conflict { color: #8a2424; margin: 6px 0 0; }
		.seahivez-gcal-book { border-top: 1px solid #dcdcde; padding-top: 12px; margin-top: 12px; }
		.seahivez-gcal-book h3 { margin: 0 0 8px; }
	</style>
	<div class="wrap seahivez-gcal">
		<h1><?php esc_html_e( 'Google Calendar Test', 'seahivez-theme' ); ?></h1>
		<p><?php esc_html_e( 'Admin-only diagnostic for the SeaHivez Bookings calendar. Secrets, JWT assertions, access tokens, and private keys are never displayed.', 'seahivez-theme' ); ?></p>

		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible">
				<p><strong><?php echo esc_html( (string) ( $notice['title'] ?? '' ) ); ?></strong></p>
				<?php foreach ( (array) ( $notice['messages'] ?? array() ) as $message ) : ?>
					<p><?php echo esc_html( (string) $message ); ?></p>
				<?php endforeach; ?>
				<?php if ( ! empty( $notice['data']['html_link'] ) ) : ?>
					<p><a href="<?php echo esc_url( $notice['data']['html_link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View in Google Calendar', 'seahivez-theme' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Google Calendar connection', 'seahivez-theme' ); ?></h2>
		<div class="seahivez-gcal-grid">
			<div class="seahivez-gcal-card">
				<dl>
					<dt><?php esc_html_e( 'Secrets file', 'seahivez-theme' ); ?></dt>
					<dd><?php echo $config['secrets_file'] ? esc_html__( 'Found', 'seahivez-theme' ) : esc_html__( 'Missing', 'seahivez-theme' ); ?></dd>
					<dt><?php esc_html_e( 'Calendar ID', 'seahivez-theme' ); ?></dt>
					<dd><?php echo $config['calendar_ok'] ? esc_html__( 'Configured', 'seahivez-theme' ) : esc_html__( 'Missing', 'seahivez-theme' ); ?></dd>
					<?php if ( $config['calendar_ok'] ) : ?>
						<dd class="seahivez-gcal-meta"><?php echo esc_html( $config['calendar_id'] ); ?></dd>
					<?php endif; ?>
				</dl>
			</div>
			<div class="seahivez-gcal-card">
				<dl>
					<dt><?php esc_html_e( 'Credentials path', 'seahivez-theme' ); ?></dt>
					<dd class="seahivez-gcal-meta">WP_CONTENT_DIR/<?php echo esc_html( $config['json_path'] ? basename( $config['json_path'] ) : 'seahivez-google-service-account.json' ); ?></dd>
					<dt><?php esc_html_e( 'Found', 'seahivez-theme' ); ?></dt>
					<dd><?php echo $config['json_found'] ? esc_html__( 'Yes', 'seahivez-theme' ) : esc_html__( 'No', 'seahivez-theme' ); ?></dd>
					<dt><?php esc_html_e( 'Readable', 'seahivez-theme' ); ?></dt>
					<dd><?php echo $config['json_readable'] ? esc_html__( 'Yes', 'seahivez-theme' ) : esc_html__( 'No', 'seahivez-theme' ); ?></dd>
					<dt><?php esc_html_e( 'Service Account Email', 'seahivez-theme' ); ?></dt>
					<dd><?php echo $config['service_email'] ? esc_html( $config['service_email'] ) : '—'; ?></dd>
				</dl>
			</div>
			<div class="seahivez-gcal-card">
				<dl>
					<dt><?php esc_html_e( 'Timezone', 'seahivez-theme' ); ?></dt>
					<dd><?php echo esc_html( $config['timezone'] ); ?></dd>
					<dt><?php esc_html_e( 'Authentication', 'seahivez-theme' ); ?></dt>
					<dd><?php seahivez_calendar_test_status_label( $config['auth'], __( 'Connected', 'seahivez-theme' ), __( 'Failed', 'seahivez-theme' ) ); ?></dd>
					<dt><?php esc_html_e( 'Calendar read', 'seahivez-theme' ); ?></dt>
					<dd><?php seahivez_calendar_test_status_label( $config['read'], __( 'Connected', 'seahivez-theme' ), __( 'Failed', 'seahivez-theme' ) ); ?></dd>
					<dt><?php esc_html_e( 'Calendar write', 'seahivez-theme' ); ?></dt>
					<dd><?php seahivez_calendar_test_status_label( $config['write'], __( 'Connected', 'seahivez-theme' ), __( 'Failed', 'seahivez-theme' ) ); ?></dd>
				</dl>
			</div>
		</div>

		<form method="post" class="seahivez-gcal-actions">
			<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
			<button type="submit" class="button button-primary" name="seahivez_calendar_test_action" value="test_connection"><?php esc_html_e( 'Test connection', 'seahivez-theme' ); ?></button>
			<button type="submit" class="button" name="seahivez_calendar_test_action" value="crud_test"><?php esc_html_e( 'Test create / read / delete', 'seahivez-theme' ); ?></button>
		</form>

		<h2><?php esc_html_e( 'Upcoming Google Calendar events', 'seahivez-theme' ); ?></h2>
		<?php if ( $events_error ) : ?>
			<p><?php echo esc_html( $events_error ); ?></p>
		<?php elseif ( empty( $events ) ) : ?>
			<p><?php esc_html_e( 'No upcoming events were returned.', 'seahivez-theme' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'Date', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'Start', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'End', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'All day', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'Google Event ID', 'seahivez-theme' ); ?></th>
						<th><?php esc_html_e( 'SeaHivez metadata', 'seahivez-theme' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $events as $event ) : ?>
						<tr>
							<td>
								<?php echo esc_html( $event['title'] ); ?>
								<?php if ( $event['htmlLink'] ) : ?>
									<br><a href="<?php echo esc_url( $event['htmlLink'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View in Google Calendar', 'seahivez-theme' ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $event['date'] ); ?></td>
							<td><?php echo esc_html( $event['start'] ); ?></td>
							<td><?php echo esc_html( $event['end'] ); ?></td>
							<td><?php echo $event['all_day'] ? esc_html__( 'Yes', 'seahivez-theme' ) : esc_html__( 'No', 'seahivez-theme' ); ?></td>
							<td><code><?php echo esc_html( $event['id'] ); ?></code></td>
							<td>
								<?php if ( empty( $event['meta'] ) ) : ?>
									—
								<?php else : ?>
									<?php foreach ( $event['meta'] as $meta_key => $meta_value ) : ?>
										<div><code><?php echo esc_html( $meta_key ); ?></code>: <?php echo esc_html( $meta_value ); ?></div>
									<?php endforeach; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Create a real test booking event', 'seahivez-theme' ); ?></h2>
		<p><?php esc_html_e( 'Creates tomorrow 15:00–19:00 Europe/Madrid in SeaHivez Bookings and leaves it there until you delete it.', 'seahivez-theme' ); ?></p>
		<form method="post" class="seahivez-gcal-actions">
			<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
			<button type="submit" class="button button-primary" name="seahivez_calendar_test_action" value="create_test_event"><?php esc_html_e( 'Create test booking event', 'seahivez-theme' ); ?></button>
		</form>
		<?php if ( is_array( $manual ) && ! empty( $manual['event_id'] ) ) : ?>
			<div class="seahivez-gcal-card">
				<p><strong><?php esc_html_e( 'Stored test event', 'seahivez-theme' ); ?></strong></p>
				<p><?php esc_html_e( 'Google Event ID:', 'seahivez-theme' ); ?> <code><?php echo esc_html( $manual['event_id'] ); ?></code></p>
				<p><?php esc_html_e( 'Event start:', 'seahivez-theme' ); ?> <?php echo esc_html( $manual['start'] ?? '' ); ?></p>
				<p><?php esc_html_e( 'Event end:', 'seahivez-theme' ); ?> <?php echo esc_html( $manual['end'] ?? '' ); ?></p>
				<p><?php esc_html_e( 'Calendar:', 'seahivez-theme' ); ?> SeaHivez Bookings</p>
				<?php if ( ! empty( $manual['html_link'] ) ) : ?>
					<p><a href="<?php echo esc_url( $manual['html_link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View in Google Calendar', 'seahivez-theme' ); ?></a></p>
				<?php endif; ?>
				<form method="post">
					<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
					<button type="submit" class="button" name="seahivez_calendar_test_action" value="delete_test_event"><?php esc_html_e( 'Delete test event', 'seahivez-theme' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Test availability for date', 'seahivez-theme' ); ?></h2>
		<form method="get" class="seahivez-gcal-actions">
			<input type="hidden" name="post_type" value="seahivez_booking">
			<input type="hidden" name="page" value="seahivez-calendar-test">
			<label>
				<?php esc_html_e( 'Date', 'seahivez-theme' ); ?>
				<input type="date" name="availability_date" value="<?php echo esc_attr( $avail_date ); ?>" required>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Check', 'seahivez-theme' ); ?></button>
		</form>
		<?php if ( is_wp_error( $availability ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( seahivez_google_calendar_human_error( $availability ) ?: $availability->get_error_message() ); ?></p></div>
		<?php else : ?>
			<div class="seahivez-gcal-grid">
				<?php foreach ( $slot_cards as $slot_id => $label ) : ?>
					<?php
					$slot_row  = $availability['slots'][ $slot_id ] ?? array();
					$available = ! empty( $slot_row['available'] );
					$conflict  = $slot_row['conflict'] ?? null;
					?>
					<div class="seahivez-gcal-card">
						<dl>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php echo esc_html( ( $slot_row['start'] ?? '' ) . '–' . ( $slot_row['end'] ?? '' ) ); ?></dd>
							<dd><?php seahivez_calendar_test_status_label( $available, __( 'Available', 'seahivez-theme' ), __( 'Unavailable', 'seahivez-theme' ) ); ?></dd>
						</dl>
						<?php if ( ! $available && is_array( $conflict ) && ! empty( $conflict['label'] ) ) : ?>
							<p class="seahivez-gcal-conflict">
								<strong><?php esc_html_e( 'Conflict:', 'seahivez-theme' ); ?></strong>
								<?php echo esc_html( $conflict['label'] ); ?>
							</p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Send test confirmation email', 'seahivez-theme' ); ?></h2>
		<div class="seahivez-gcal-card">
			<p>
				<strong><?php esc_html_e( 'SMTP configured', 'seahivez-theme' ); ?>:</strong>
				<?php echo ! empty( $mail['smtp_configured'] ) ? esc_html__( 'Yes', 'seahivez-theme' ) : esc_html__( 'No', 'seahivez-theme' ); ?>
			</p>
			<p class="seahivez-gcal-meta"><?php echo esc_html( (string) $mail['note'] ); ?></p>
			<?php if ( ! empty( $mail['from_email'] ) ) : ?>
				<p class="seahivez-gcal-meta"><?php esc_html_e( 'From', 'seahivez-theme' ); ?>: <?php echo esc_html( $mail['from_email'] ); ?></p>
			<?php endif; ?>
		</div>
		<p><?php esc_html_e( 'Sends a realistic Half Day confirmation marked TEST BOOKING. It does not create a Google Calendar event or a WordPress booking.', 'seahivez-theme' ); ?></p>
		<form method="post" class="seahivez-gcal-actions">
			<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
			<label>
				<?php esc_html_e( 'Test email address', 'seahivez-theme' ); ?>
				<input type="email" name="test_email" required placeholder="you@example.com" class="regular-text">
			</label>
			<button type="submit" class="button button-primary" name="seahivez_calendar_test_action" value="send_test_email"><?php esc_html_e( 'Send test confirmation email', 'seahivez-theme' ); ?></button>
		</form>

		<h2><?php esc_html_e( 'Test WordPress → Google booking sync', 'seahivez-theme' ); ?></h2>
		<p><?php esc_html_e( 'Creates a test Booking Request, checks the same availability used by Checkout, then writes a Google event if the slot is free.', 'seahivez-theme' ); ?></p>
		<form method="post" class="seahivez-gcal-actions">
			<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
			<button type="submit" class="button button-primary" name="seahivez_calendar_test_action" value="create_test_booking"><?php esc_html_e( 'Create test booking + calendar event', 'seahivez-theme' ); ?></button>
		</form>
		<?php if ( is_array( $test_book ) && ! empty( $test_book['booking_id'] ) ) : ?>
			<div class="seahivez-gcal-card">
				<p><strong><?php esc_html_e( 'Stored test booking', 'seahivez-theme' ); ?></strong></p>
				<p><?php esc_html_e( 'Booking ID:', 'seahivez-theme' ); ?> <?php echo esc_html( (string) $test_book['booking_id'] ); ?></p>
				<p><?php esc_html_e( 'Booking reference:', 'seahivez-theme' ); ?> <?php echo esc_html( (string) ( $test_book['reference'] ?? '' ) ); ?></p>
				<p><?php esc_html_e( 'Google Event ID:', 'seahivez-theme' ); ?> <code><?php echo esc_html( (string) ( $test_book['google_event_id'] ?? '' ) ); ?></code></p>
				<form method="post">
					<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
					<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $test_book['booking_id'] ); ?>">
					<button type="submit" class="button" name="seahivez_calendar_test_action" value="delete_test_booking"><?php esc_html_e( 'Delete test booking', 'seahivez-theme' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Latest Booking Requests', 'seahivez-theme' ); ?></h2>
		<?php if ( empty( $bookings ) ) : ?>
			<p><?php esc_html_e( 'No booking requests stored yet.', 'seahivez-theme' ); ?></p>
		<?php else : ?>
			<?php foreach ( $bookings as $row ) : ?>
				<div class="seahivez-gcal-card seahivez-gcal-book">
					<h3>
						<?php echo esc_html( $row['reference'] ?: ( '#' . $row['id'] ) ); ?>
						<?php if ( $row['is_test'] ) : ?>
							<span class="seahivez-gcal-pill seahivez-gcal-pill--muted"><?php esc_html_e( 'Test', 'seahivez-theme' ); ?></span>
						<?php endif; ?>
					</h3>
					<p>
						<?php echo esc_html( $row['name'] ); ?> ·
						<?php echo esc_html( $row['email'] ); ?> ·
						<?php echo esc_html( $row['phone'] ); ?>
					</p>
					<p>
						<?php echo esc_html( $row['date'] ); ?> ·
						<?php echo esc_html( $row['package'] ); ?> ·
						<?php echo esc_html( $row['slot'] ); ?> ·
						<?php echo esc_html( $row['start'] . '–' . $row['end'] ); ?>
					</p>
					<p><?php esc_html_e( 'Route', 'seahivez-theme' ); ?>: <?php echo esc_html( $row['route'] ); ?> · <?php esc_html_e( 'Guests', 'seahivez-theme' ); ?>: <?php echo esc_html( (string) $row['guests'] ); ?></p>
					<p><?php esc_html_e( 'Extras', 'seahivez-theme' ); ?>: <?php echo esc_html( $row['extras'] ); ?></p>
					<p><?php esc_html_e( 'Food', 'seahivez-theme' ); ?>: <?php echo esc_html( (string) $row['food'] ); ?> · <?php esc_html_e( 'Drinks', 'seahivez-theme' ); ?>: <?php echo esc_html( (string) $row['drinks'] ); ?> · <?php esc_html_e( "Children's drinks", 'seahivez-theme' ); ?>: <?php echo esc_html( (string) $row['children'] ); ?></p>
					<p>
						<?php esc_html_e( 'Base', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['base'] ) ); ?> ·
						<?php esc_html_e( 'Route surcharge', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['route_surcharge'] ) ); ?> ·
						<?php esc_html_e( 'Extras total', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['extras_total'] ) ); ?> ·
						<?php esc_html_e( 'Food & drinks', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['food_total'] ) ); ?>
					</p>
					<p>
						<?php esc_html_e( 'Charter total', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['total'] ) ); ?> ·
						<?php esc_html_e( 'Refundable deposit', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_format_checkout_amount( $row['deposit'] ) ); ?>
					</p>
					<p>
						<?php esc_html_e( 'Booking status', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_get_booking_status_label( $row['booking_status'] ) ); ?> ·
						<?php esc_html_e( 'Payment status', 'seahivez-theme' ); ?>: <?php echo esc_html( $row['payment_status'] ?: 'unpaid' ); ?>
					</p>
					<p>
						<?php esc_html_e( 'Google Event ID', 'seahivez-theme' ); ?>: <code><?php echo esc_html( $row['event_id'] ?: '—' ); ?></code> ·
						<?php esc_html_e( 'Google sync', 'seahivez-theme' ); ?>: <?php echo esc_html( seahivez_get_calendar_sync_status_label( $row['sync'] ) ); ?>
					</p>
					<p>
						<?php esc_html_e( 'Customer Email', 'seahivez-theme' ); ?>:
						<?php echo esc_html( seahivez_get_customer_email_status_label( $row['email_status'] ) ); ?>
						<?php if ( ! empty( $row['email_sent_at'] ) ) : ?>
							· <?php esc_html_e( 'Sent at', 'seahivez-theme' ); ?>: <?php echo esc_html( $row['email_sent_at'] ); ?>
						<?php endif; ?>
					</p>
					<?php if ( $row['is_test'] && 'trash' !== get_post_status( $row['id'] ) ) : ?>
						<form method="post">
							<?php wp_nonce_field( 'seahivez_calendar_test' ); ?>
							<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
							<button type="submit" class="button" name="seahivez_calendar_test_action" value="delete_test_booking"><?php esc_html_e( 'Delete test booking', 'seahivez-theme' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
	<?php
}
