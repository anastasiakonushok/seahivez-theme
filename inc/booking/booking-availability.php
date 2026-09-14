<?php
/**
 * Yacht availability: Google Calendar primary, local WordPress bookings as fallback.
 *
 * @package seahivez-theme
 */

/**
 * Whether two half-open time intervals overlap.
 *
 * existing_start < candidate_end AND existing_end > candidate_start
 *
 * @param DateTimeInterface $existing_start Existing interval start.
 * @param DateTimeInterface $existing_end   Existing interval end.
 * @param DateTimeInterface $candidate_start Candidate interval start.
 * @param DateTimeInterface $candidate_end   Candidate interval end.
 * @return bool
 */
function seahivez_intervals_overlap( $existing_start, $existing_end, $candidate_start, $candidate_end ) {
	return $existing_start < $candidate_end && $existing_end > $candidate_start;
}

/**
 * Private extended properties from a Google event.
 *
 * @param array<string, mixed> $event Google event.
 * @return array<string, string>
 */
function seahivez_google_event_private_properties( $event ) {
	$private = $event['extendedProperties']['private'] ?? array();

	if ( ! is_array( $private ) ) {
		return array();
	}

	$out = array();

	foreach ( $private as $key => $value ) {
		$out[ (string) $key ] = is_scalar( $value ) ? (string) $value : '';
	}

	return $out;
}

/**
 * Whether a Google event is a SeaHivez website booking.
 *
 * @param array<string, mixed> $event Google event.
 * @return bool
 */
function seahivez_google_event_is_seahivez_booking( $event ) {
	$props = seahivez_google_event_private_properties( $event );
	$flag  = strtolower( (string) ( $props['seahivez_booking'] ?? '' ) );

	return in_array( $flag, array( '1', 'true', 'yes' ), true );
}

/**
 * Whether a Google event should be ignored for availability.
 *
 * @param array<string, mixed> $event Google event.
 * @return bool
 */
function seahivez_google_event_is_ignored( $event ) {
	$status = strtolower( (string) ( $event['status'] ?? 'confirmed' ) );

	if ( 'cancelled' === $status ) {
		return true;
	}

	$transparency = strtolower( (string) ( $event['transparency'] ?? 'opaque' ) );

	return 'transparent' === $transparency;
}

/**
 * Parse a Google event into a busy block in Europe/Madrid.
 *
 * @param array<string, mixed> $event Google event.
 * @return array<string, mixed>|null
 */
function seahivez_google_event_to_busy_block( $event ) {
	if ( empty( $event ) || ! is_array( $event ) || seahivez_google_event_is_ignored( $event ) ) {
		return null;
	}

	$tz     = seahivez_get_booking_datetimezone();
	$start  = $event['start'] ?? array();
	$end    = $event['end'] ?? array();
	$all_day = false;

	if ( ! empty( $start['date'] ) ) {
		$all_day      = true;
		$start_local  = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $start['date'], $tz );
		$end_date     = ! empty( $end['date'] ) ? (string) $end['date'] : '';
		$end_local    = $end_date
			? DateTimeImmutable::createFromFormat( '!Y-m-d', $end_date, $tz )
			: ( $start_local ? $start_local->modify( '+1 day' ) : null );
	} else {
		$start_raw = (string) ( $start['dateTime'] ?? '' );
		$end_raw   = (string) ( $end['dateTime'] ?? '' );

		if ( '' === $start_raw || '' === $end_raw ) {
			return null;
		}

		try {
			$start_local = ( new DateTimeImmutable( $start_raw ) )->setTimezone( $tz );
			$end_local   = ( new DateTimeImmutable( $end_raw ) )->setTimezone( $tz );
		} catch ( Exception $e ) {
			return null;
		}
	}

	if ( ! $start_local || ! $end_local || $end_local <= $start_local ) {
		return null;
	}

	$props          = seahivez_google_event_private_properties( $event );
	$booking_type   = sanitize_key( (string) ( $props['booking_type'] ?? '' ) );
	$exclusive_flag = strtolower( (string) ( $props['exclusive_day'] ?? '' ) );
	$duration       = $end_local->getTimestamp() - $start_local->getTimestamp();
	$exclusive      = $all_day
		|| $duration >= seahivez_get_exclusive_event_duration_seconds()
		|| 'full_day' === $booking_type
		|| in_array( $exclusive_flag, array( '1', 'true', 'yes' ), true );

	return array(
		'start'         => $start_local,
		'end'           => $end_local,
		'exclusive_day' => $exclusive,
		'all_day'       => $all_day,
		'source'        => 'google',
		'event_id'      => (string) ( $event['id'] ?? '' ),
		'title'         => (string) ( $event['summary'] ?? __( 'Untitled event', 'seahivez-theme' ) ),
	);
}

/**
 * Whether a busy block occupies any part of a local calendar date.
 *
 * @param array<string, mixed> $block Busy block.
 * @param string               $date  Y-m-d.
 * @return bool
 */
function seahivez_busy_block_touches_date( $block, $date ) {
	$tz        = seahivez_get_booking_datetimezone();
	$day_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
	$day_end   = $day_start ? $day_start->modify( '+1 day' ) : null;

	if ( ! $day_start || ! $day_end ) {
		return false;
	}

	$start = $block['start'] ?? null;
	$end   = $block['end'] ?? null;

	if ( ! $start instanceof DateTimeInterface || ! $end instanceof DateTimeInterface ) {
		return false;
	}

	return seahivez_intervals_overlap( $start, $end, $day_start, $day_end );
}

/**
 * Evaluate slot availability against busy blocks.
 *
 * Full Day is exclusive: any blocking event on the date makes it unavailable.
 * A Full Day / exclusive block makes every charter slot unavailable.
 *
 * @param string                     $date  Y-m-d.
 * @param array<int, array<string, mixed>> $blocks Busy blocks.
 * @return array<string, bool> Slot id => available
 */
function seahivez_evaluate_slots_against_blocks( $date, $blocks ) {
	$slots   = seahivez_get_charter_slots();
	$result  = array();
	$has_any = false;
	$has_exc = false;

	foreach ( $blocks as $block ) {
		if ( ! seahivez_busy_block_touches_date( $block, $date ) ) {
			continue;
		}

		$has_any = true;

		if ( ! empty( $block['exclusive_day'] ) ) {
			$has_exc = true;
		}
	}

	foreach ( $slots as $slot_id => $slot ) {
		$interval = seahivez_get_slot_interval( $date, $slot_id );

		if ( ! $interval ) {
			$result[ $slot_id ] = false;
			continue;
		}

		if ( $has_exc ) {
			$result[ $slot_id ] = false;
			continue;
		}

		if ( ! empty( $slot['exclusive_day'] ) && $has_any ) {
			$result[ $slot_id ] = false;
			continue;
		}

		$available = true;

		foreach ( $blocks as $block ) {
			$start = $block['start'] ?? null;
			$end   = $block['end'] ?? null;

			if ( ! $start instanceof DateTimeInterface || ! $end instanceof DateTimeInterface ) {
				continue;
			}

			if ( seahivez_intervals_overlap( $start, $end, $interval['start'], $interval['end'] ) ) {
				$available = false;
				break;
			}
		}

		$result[ $slot_id ] = $available;
	}

	return $result;
}

/**
 * First busy block that makes a slot unavailable. Same rules as evaluation.
 *
 * @param string                       $date    Y-m-d.
 * @param string                       $slot_id Slot id.
 * @param array<int, array<string, mixed>> $blocks Busy blocks.
 * @return array<string, mixed>|null
 */
function seahivez_find_slot_conflict( $date, $slot_id, $blocks ) {
	$slot     = seahivez_get_charter_slot( $slot_id );
	$interval = seahivez_get_slot_interval( $date, $slot_id );

	if ( empty( $slot ) || empty( $interval ) ) {
		return null;
	}

	$touching          = array();
	$exclusive_block   = null;

	foreach ( $blocks as $block ) {
		if ( ! seahivez_busy_block_touches_date( $block, $date ) ) {
			continue;
		}

		$touching[] = $block;

		if ( ! $exclusive_block && ! empty( $block['exclusive_day'] ) ) {
			$exclusive_block = $block;
		}
	}

	if ( $exclusive_block ) {
		return $exclusive_block;
	}

	if ( ! empty( $slot['exclusive_day'] ) && ! empty( $touching ) ) {
		return $touching[0];
	}

	foreach ( $blocks as $block ) {
		$start = $block['start'] ?? null;
		$end   = $block['end'] ?? null;

		if ( ! $start instanceof DateTimeInterface || ! $end instanceof DateTimeInterface ) {
			continue;
		}

		if ( seahivez_intervals_overlap( $start, $end, $interval['start'], $interval['end'] ) ) {
			return $block;
		}
	}

	return null;
}

/**
 * Human-readable conflict window, e.g. "Private Charter 16:00–17:00".
 *
 * @param array<string, mixed>|null $block Busy block.
 * @return string
 */
function seahivez_format_busy_block_conflict( $block ) {
	if ( empty( $block ) || ! is_array( $block ) ) {
		return '';
	}

	$title = trim( (string) ( $block['title'] ?? '' ) );

	if ( '' === $title ) {
		$title = __( 'Untitled event', 'seahivez-theme' );
	}

	if ( ! empty( $block['all_day'] ) ) {
		return $title . ' (' . __( 'All day', 'seahivez-theme' ) . ')';
	}

	$start = $block['start'] ?? null;
	$end   = $block['end'] ?? null;

	if ( $start instanceof DateTimeInterface && $end instanceof DateTimeInterface ) {
		return $title . ' ' . $start->format( 'H:i' ) . '–' . $end->format( 'H:i' );
	}

	return $title;
}

/**
 * Mark slots whose end time has already passed today as unavailable.
 *
 * @param string             $date            Y-m-d.
 * @param array<string, bool> $slot_availability Slot availability map.
 * @return array<string, bool>
 */
function seahivez_apply_past_slot_cutoff( $date, $slot_availability ) {
	if ( $date !== seahivez_get_booking_today() ) {
		return $slot_availability;
	}

	$now = seahivez_get_booking_now();

	foreach ( $slot_availability as $slot_id => $available ) {
		if ( ! $available ) {
			continue;
		}

		$interval = seahivez_get_slot_interval( $date, $slot_id );

		if ( $interval && $interval['end'] <= $now ) {
			$slot_availability[ $slot_id ] = false;
		}
	}

	return $slot_availability;
}

/**
 * Convert a WordPress booking into a busy block.
 *
 * @param int    $post_id Booking ID.
 * @param string $date    Y-m-d charter date.
 * @return array<string, mixed>|null
 */
function seahivez_local_booking_to_busy_block( $post_id, $date ) {
	$post_id = (int) $post_id;
	$status  = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_booking_status', true ) );

	if ( '' === $status ) {
		$status = 'pending';
	}

	if ( ! in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
		return null;
	}

	$package_key = seahivez_normalize_booking_package_key( (string) get_post_meta( $post_id, '_seahivez_package_key', true ) );
	$slot_id     = seahivez_normalize_booking_slot_id( (string) get_post_meta( $post_id, '_seahivez_slot', true ) );
	$start_time  = (string) get_post_meta( $post_id, '_seahivez_start_time', true );
	$end_time    = (string) get_post_meta( $post_id, '_seahivez_end_time', true );
	$exclusive   = 'full-day' === $package_key || 'full_day' === $slot_id;

	if ( $slot_id ) {
		$slot = seahivez_get_charter_slot( $slot_id );

		if ( ! empty( $slot['exclusive_day'] ) ) {
			$exclusive = true;
		}

		if ( '' === $start_time ) {
			$start_time = (string) ( $slot['start'] ?? '' );
		}

		if ( '' === $end_time ) {
			$end_time = (string) ( $slot['end'] ?? '' );
		}
	}

	$start = $start_time ? seahivez_booking_datetime( $date, $start_time ) : null;
	$end   = $end_time ? seahivez_booking_datetime( $date, $end_time ) : null;

	if ( ! $start || ! $end ) {
		$tz        = seahivez_get_booking_datetimezone();
		$day_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
		$start     = $day_start;
		$end       = $day_start ? $day_start->modify( '+1 day' ) : null;
		$exclusive = true;
	}

	if ( ! $start || ! $end ) {
		return null;
	}

	return array(
		'start'         => $start,
		'end'           => $end,
		'exclusive_day' => $exclusive,
		'all_day'       => false,
		'source'        => 'wordpress',
		'booking_id'    => $post_id,
		'title'         => (string) get_post_meta( $post_id, '_seahivez_customer_name', true ),
	);
}

/**
 * Booking IDs whose charter date falls in an inclusive Y-m-d range.
 *
 * Uses SQL so private booking requests stay visible to anonymous checkout.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d inclusive.
 * @return array<int, int>
 */
function seahivez_query_local_booking_ids_by_date_range( $start_date, $end_date ) {
	global $wpdb;

	$start_date = seahivez_sanitize_charter_date( $start_date );
	$end_date   = seahivez_sanitize_charter_date( $end_date );

	if ( '' === $start_date || '' === $end_date ) {
		return array();
	}

	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm
				ON pm.post_id = p.ID AND pm.meta_key = %s
			WHERE p.post_type = %s
				AND p.post_status IN ('private','publish','draft')
				AND pm.meta_value BETWEEN %s AND %s",
			'_seahivez_charter_date',
			'seahivez_booking',
			$start_date,
			$end_date
		)
	);

	if ( ! is_array( $ids ) ) {
		return array();
	}

	return array_values( array_filter( array_map( 'intval', $ids ) ) );
}

/**
 * Busy blocks from active local WordPress bookings on a date.
 *
 * @param string $date Y-m-d.
 * @return array<int, array<string, mixed>>
 */
function seahivez_get_local_busy_blocks( $date ) {
	return seahivez_get_local_busy_blocks_for_range( $date, $date );
}

/**
 * Busy blocks from local bookings whose charter date falls in an inclusive range.
 *
 * @param string $start_date Y-m-d.
 * @param string $end_date   Y-m-d inclusive.
 * @return array<int, array<string, mixed>>
 */
function seahivez_get_local_busy_blocks_for_range( $start_date, $end_date ) {
	$blocks = array();

	foreach ( seahivez_query_local_booking_ids_by_date_range( $start_date, $end_date ) as $post_id ) {
		$date  = (string) get_post_meta( $post_id, '_seahivez_charter_date', true );
		$block = seahivez_local_booking_to_busy_block( $post_id, $date );

		if ( $block ) {
			$blocks[] = $block;
		}
	}

	return $blocks;
}

/**
 * Convert Google events into busy blocks.
 *
 * @param array<int, array<string, mixed>> $events Google events.
 * @return array<int, array<string, mixed>>
 */
function seahivez_google_events_to_busy_blocks( $events ) {
	$blocks = array();

	foreach ( $events as $event ) {
		$block = seahivez_google_event_to_busy_block( $event );

		if ( $block ) {
			$blocks[] = $block;
		}
	}

	return $blocks;
}

/**
 * Busy blocks from Google Calendar for a date.
 *
 * @param string $date Y-m-d.
 * @return array<int, array<string, mixed>>|WP_Error
 */
function seahivez_get_google_busy_blocks( $date ) {
	$events = seahivez_google_calendar()->list_events_for_date( $date );

	if ( is_wp_error( $events ) ) {
		return $events;
	}

	return seahivez_google_events_to_busy_blocks( $events );
}

/**
 * Busy blocks from Google Calendar for a half-open datetime range.
 *
 * @param DateTimeInterface $start Inclusive start.
 * @param DateTimeInterface $end   Exclusive end.
 * @return array<int, array<string, mixed>>|WP_Error
 */
function seahivez_get_google_busy_blocks_for_range( $start, $end ) {
	$events = seahivez_google_calendar()->list_events_for_range( $start, $end );

	if ( is_wp_error( $events ) ) {
		return $events;
	}

	return seahivez_google_events_to_busy_blocks( $events );
}

/**
 * Combined availability for a date.
 *
 * Google Calendar is the primary source. Local pending/confirmed bookings are
 * also applied so a failed calendar write cannot leave the yacht double-booked.
 *
 * @param string $date              Y-m-d.
 * @param bool   $include_conflicts Attach the blocking event for unavailable slots.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_get_date_availability( $date, $include_conflicts = false ) {
	$google_blocks = seahivez_get_google_busy_blocks( $date );

	if ( is_wp_error( $google_blocks ) ) {
		return $google_blocks;
	}

	$local_blocks = seahivez_get_local_busy_blocks( $date );
	$blocks       = array_merge( $google_blocks, $local_blocks );
	$evaluated    = seahivez_evaluate_slots_against_blocks( $date, $blocks );
	$availability = seahivez_apply_past_slot_cutoff( $date, $evaluated );

	$slots = array();

	foreach ( seahivez_get_charter_slots() as $slot_id => $slot ) {
		$available = ! empty( $availability[ $slot_id ] );
		$row       = array(
			'start'     => $slot['start'],
			'end'       => $slot['end'],
			'available' => $available,
		);

		if ( $include_conflicts && ! $available ) {
			$conflict = null;

			if ( ! empty( $evaluated[ $slot_id ] ) ) {
				$conflict = array(
					'title'     => __( 'This slot has already ended', 'seahivez-theme' ),
					'source'    => 'cutoff',
					'event_id'  => '',
					'all_day'   => false,
					'start'     => null,
					'end'       => null,
					'label'     => __( 'This slot has already ended', 'seahivez-theme' ),
				);
			} else {
				$block = seahivez_find_slot_conflict( $date, $slot_id, $blocks );

				if ( $block ) {
					$conflict = array(
						'title'    => (string) ( $block['title'] ?? '' ),
						'source'   => (string) ( $block['source'] ?? '' ),
						'event_id' => (string) ( $block['event_id'] ?? '' ),
						'all_day'  => ! empty( $block['all_day'] ),
						'start'    => ( $block['start'] instanceof DateTimeInterface ) ? $block['start']->format( 'H:i' ) : '',
						'end'      => ( $block['end'] instanceof DateTimeInterface ) ? $block['end']->format( 'H:i' ) : '',
						'label'    => seahivez_format_busy_block_conflict( $block ),
					);

					seahivez_log_booking_info(
						'Availability conflict.',
						array(
							'date'     => $date,
							'slot'     => $slot_id,
							'event_id' => $conflict['event_id'],
							'title'    => $conflict['title'],
							'source'   => $conflict['source'],
						),
						true
					);
				}
			}

			$row['conflict'] = $conflict;
		}

		$slots[ $slot_id ] = $row;
	}

	return array(
		'date'     => $date,
		'timezone' => seahivez_get_booking_timezone(),
		'slots'    => $slots,
		'ok'       => true,
	);
}

/**
 * Availability payload filtered to a package's slots.
 *
 * @param string $date        Y-m-d.
 * @param string $package_key Package key.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_get_package_availability( $date, $package_key ) {
	$package_key = seahivez_normalize_booking_package_key( $package_key );

	if ( '' === $package_key ) {
		seahivez_log_booking_error( 'Invalid slot/package for availability.', array( 'package' => $package_key ) );
		return new WP_Error( 'invalid_package', __( 'Invalid package.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	$date = seahivez_sanitize_charter_date( $date );

	if ( '' === $date ) {
		return new WP_Error( 'invalid_date', __( 'Please choose a valid future date.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	$result = seahivez_get_date_availability( $date );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$allowed = seahivez_get_package_slot_ids( $package_key );
	$slots   = array();

	foreach ( $allowed as $slot_id ) {
		if ( isset( $result['slots'][ $slot_id ] ) ) {
			$slots[ $slot_id ] = $result['slots'][ $slot_id ];
		}
	}

	$result['package'] = $package_key;
	$result['slots']   = $slots;

	return $result;
}

/**
 * Transient TTL for Google month event previews.
 *
 * @return int
 */
function seahivez_month_availability_cache_ttl() {
	return 45;
}

/**
 * Monotonic revision used to bust HTTP caches of availability JSON.
 *
 * @return int
 */
function seahivez_get_availability_revision() {
	return max( 1, (int) get_option( 'seahivez_availability_rev', 1 ) );
}

/**
 * Bump the public availability revision after bookings change.
 */
function seahivez_bump_availability_revision() {
	update_option( 'seahivez_availability_rev', time(), false );
}

/**
 * Transient key for a package month preview (legacy composed days).
 *
 * @param string $package_key Package key.
 * @param int    $year        Year.
 * @param int    $month       Month 1-12.
 * @return string
 */
function seahivez_month_availability_cache_key( $package_key, $year, $month ) {
	return 'seahivez_mavail_' . sanitize_key( $package_key ) . '_' . sprintf( '%04d%02d', (int) $year, (int) $month );
}

/**
 * Transient key for Google events of a month.
 *
 * @param int $year  Year.
 * @param int $month Month 1-12.
 * @return string
 */
function seahivez_month_google_events_cache_key( $year, $month ) {
	return 'seahivez_mgevt_' . sprintf( '%04d%02d', (int) $year, (int) $month );
}

/**
 * Purge host/CDN copies of availability REST JSON.
 *
 * LiteSpeed on production caches GET /wp-json/ for up to 7 days, which made
 * the month calendar show free days after Google already had the booking.
 *
 * @param int $year  Optional year to purge package month URLs.
 * @param int $month Optional month 1-12.
 */
function seahivez_purge_availability_http_cache( $year = 0, $month = 0 ) {
	do_action( 'litespeed_purge', 'REST' );
	do_action( 'litespeed_purge_url', rest_url( 'seahivez/v1/availability' ) );
	do_action( 'litespeed_purge_url', rest_url( 'seahivez/v1/availability-month' ) );

	$year  = (int) $year;
	$month = (int) $month;

	if ( $year < 2020 || $month < 1 || $month > 12 ) {
		return;
	}

	foreach ( array( 'sunset', 'half-day', 'full-day' ) as $package_key ) {
		do_action(
			'litespeed_purge_url',
			add_query_arg(
				array(
					'package' => $package_key,
					'year'    => $year,
					'month'   => $month,
				),
				rest_url( 'seahivez/v1/availability-month' )
			)
		);
	}
}

/**
 * Drop cached month previews that include a charter date.
 *
 * @param string $date Y-m-d.
 */
function seahivez_invalidate_month_availability_cache( $date = '' ) {
	seahivez_bump_availability_revision();
	seahivez_purge_availability_http_cache();

	if ( ! preg_match( '/^(\d{4})-(\d{2})/', (string) $date, $matches ) ) {
		return;
	}

	$year  = (int) $matches[1];
	$month = (int) $matches[2];

	delete_transient( seahivez_month_google_events_cache_key( $year, $month ) );

	foreach ( array( 'sunset', 'half-day', 'full-day' ) as $package_key ) {
		delete_transient( seahivez_month_availability_cache_key( $package_key, $year, $month ) );
	}

	seahivez_purge_availability_http_cache( $year, $month );
}

/**
 * Google events that overlap a calendar month. Cached briefly; local bookings are never cached here.
 *
 * @param int $year  Year.
 * @param int $month Month 1-12.
 * @return array<int, array<string, mixed>>|WP_Error
 */
function seahivez_get_google_events_for_month( $year, $month ) {
	$year  = (int) $year;
	$month = (int) $month;
	$key   = seahivez_month_google_events_cache_key( $year, $month );
	$cached = get_transient( $key );

	if ( is_array( $cached ) && array_key_exists( 'events', $cached ) && is_array( $cached['events'] ) ) {
		return $cached['events'];
	}

	$tz    = seahivez_get_booking_datetimezone();
	$start = DateTimeImmutable::createFromFormat( '!Y-n-j', $year . '-' . $month . '-1', $tz );
	$end   = $start ? $start->modify( 'first day of next month' ) : null;

	if ( ! $start || ! $end ) {
		return new WP_Error( 'invalid_date', __( 'Please choose a valid future date.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	$events = seahivez_google_calendar()->list_events_for_range( $start, $end );

	if ( is_wp_error( $events ) ) {
		return $events;
	}

	set_transient(
		$key,
		array(
			'events' => $events,
		),
		seahivez_month_availability_cache_ttl()
	);

	return $events;
}

/**
 * Map slot availability onto a package day status.
 *
 * @param string             $package_key       Package key.
 * @param array<string, bool> $slot_availability Slot id => available.
 * @param bool               $past              Whether the date is before today.
 * @return array<string, mixed>
 */
function seahivez_format_package_day_availability( $package_key, $slot_availability, $past = false ) {
	$package_key = seahivez_normalize_booking_package_key( $package_key );
	$slot_ids    = seahivez_get_package_slot_ids( $package_key );
	$slots       = array();
	$available   = 0;

	foreach ( $slot_ids as $slot_id ) {
		$slot = seahivez_get_charter_slot( $slot_id );
		$key  = (string) ( $slot['form_value'] ?? $slot_id );
		$ok   = $past ? false : ! empty( $slot_availability[ $slot_id ] );

		$slots[ $key ] = $ok;

		if ( $ok ) {
			++$available;
		}
	}

	$total  = count( $slot_ids );
	$status = 'unavailable';

	if ( ! $past && $total > 0 ) {
		if ( $available === $total ) {
			$status = 'available';
		} elseif ( $available > 0 ) {
			$status = 'partial';
		}
	}

	return array(
		'status' => $status,
		'past'   => (bool) $past,
		'slots'  => $slots,
	);
}

/**
 * Monthly availability for one package. One Google Calendar read for the month.
 *
 * @param string $package_key Package key.
 * @param int    $year        Year.
 * @param int    $month       Month 1-12.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_get_package_month_availability( $package_key, $year, $month ) {
	$package_key = seahivez_normalize_booking_package_key( $package_key );
	$year        = (int) $year;
	$month       = (int) $month;

	if ( '' === $package_key ) {
		return new WP_Error( 'invalid_package', __( 'Invalid package.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	if ( $year < 2020 || $year > 2100 || $month < 1 || $month > 12 ) {
		return new WP_Error( 'invalid_date', __( 'Please choose a valid future date.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	$tz    = seahivez_get_booking_datetimezone();
	$start = DateTimeImmutable::createFromFormat( '!Y-n-j', $year . '-' . $month . '-1', $tz );
	$end   = $start ? $start->modify( 'first day of next month' ) : null;

	if ( ! $start || ! $end ) {
		return new WP_Error( 'invalid_date', __( 'Please choose a valid future date.', 'seahivez-theme' ), array( 'status' => 400 ) );
	}

	$events = seahivez_get_google_events_for_month( $year, $month );

	if ( is_wp_error( $events ) ) {
		return $events;
	}

	$google_blocks = seahivez_google_events_to_busy_blocks( $events );

	$local_blocks = seahivez_get_local_busy_blocks_for_range(
		$start->format( 'Y-m-d' ),
		$end->modify( '-1 day' )->format( 'Y-m-d' )
	);
	$blocks       = array_merge( $google_blocks, $local_blocks );
	$today        = seahivez_get_booking_today();
	$days         = array();

	for ( $cursor = $start; $cursor < $end; $cursor = $cursor->modify( '+1 day' ) ) {
		$date = $cursor->format( 'Y-m-d' );
		$past = $date < $today;

		if ( $past ) {
			$availability = array();
		} else {
			$availability = seahivez_apply_past_slot_cutoff(
				$date,
				seahivez_evaluate_slots_against_blocks( $date, $blocks )
			);
		}

		$days[ $date ] = seahivez_format_package_day_availability( $package_key, $availability, $past );
	}

	$payload = array(
		'package'  => $package_key,
		'year'     => $year,
		'month'    => $month,
		'timezone' => seahivez_get_booking_timezone(),
		'days'     => $days,
	);

	return $payload;
}

/**
 * Whether a specific package slot is free on a date.
 *
 * @param string $date        Y-m-d.
 * @param string $package_key Package key.
 * @param string $slot_id     Slot id.
 * @return true|WP_Error
 */
function seahivez_assert_slot_available( $date, $package_key, $slot_id ) {
	$package_key = seahivez_normalize_booking_package_key( $package_key );
	$slot_id     = seahivez_normalize_booking_slot_id( $slot_id );

	if ( ! seahivez_slot_belongs_to_package( $package_key, $slot_id ) ) {
		seahivez_log_booking_error(
			'Invalid slot for package.',
			array(
				'package' => $package_key,
				'slot'    => $slot_id,
			)
		);

		return new WP_Error( 'invalid_slot', __( 'Invalid time slot for this package.', 'seahivez-theme' ) );
	}

	$availability = seahivez_get_package_availability( $date, $package_key );

	if ( is_wp_error( $availability ) ) {
		return $availability;
	}

	if ( empty( $availability['slots'][ $slot_id ]['available'] ) ) {
		seahivez_log_booking_error(
			'Availability conflict.',
			array(
				'date'    => $date,
				'package' => $package_key,
				'slot'    => $slot_id,
			)
		);

		return new WP_Error(
			'unavailable',
			__( 'Sorry, this date or time was just booked. Please select another available option.', 'seahivez-theme' )
		);
	}

	return true;
}

/**
 * Acquire a date-level MySQL lock for the final booking write.
 *
 * @param string $date    Y-m-d.
 * @param int    $timeout Seconds to wait.
 * @return bool
 */
function seahivez_acquire_booking_date_lock( $date, $timeout = 20 ) {
	global $wpdb;

	$name = 'seahivez_bk_' . preg_replace( '/[^0-9]/', '', (string) $date );
	$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, (int) $timeout ) );

	return '1' === (string) $got;
}

/**
 * Release a date-level booking lock.
 *
 * @param string $date Y-m-d.
 */
function seahivez_release_booking_date_lock( $date ) {
	global $wpdb;

	$name = 'seahivez_bk_' . preg_replace( '/[^0-9]/', '', (string) $date );
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
}

/**
 * Run a callback while holding the date lock.
 *
 * @param string   $date     Y-m-d.
 * @param callable $callback Callback.
 * @return mixed|WP_Error
 */
function seahivez_with_booking_date_lock( $date, $callback ) {
	if ( ! seahivez_acquire_booking_date_lock( $date ) ) {
		seahivez_log_booking_error( 'Booking date lock was not acquired.', array( 'date' => $date ) );

		return new WP_Error(
			'booking_lock',
			__( 'We could not verify availability right now. Please try again or contact us.', 'seahivez-theme' )
		);
	}

	try {
		return $callback();
	} finally {
		seahivez_release_booking_date_lock( $date );
	}
}
