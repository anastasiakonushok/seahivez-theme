<?php
/**
 * Charter booking configuration: timezone, slots, and logging.
 *
 * @package seahivez-theme
 */

/**
 * Booking timezone. All availability math uses this, including DST.
 *
 * @return string
 */
function seahivez_get_booking_timezone() {
	if ( defined( 'SEAHIVEZ_BOOKING_TIMEZONE' ) && is_string( SEAHIVEZ_BOOKING_TIMEZONE ) && '' !== trim( SEAHIVEZ_BOOKING_TIMEZONE ) ) {
		return trim( SEAHIVEZ_BOOKING_TIMEZONE );
	}

	return 'Europe/Madrid';
}

/**
 * DateTimeZone for charter availability.
 *
 * @return DateTimeZone
 */
function seahivez_get_booking_datetimezone() {
	return new DateTimeZone( seahivez_get_booking_timezone() );
}

/**
 * Duration at or above this elapsed time is treated as an exclusive/full-day block.
 *
 * @return int
 */
function seahivez_get_exclusive_event_duration_seconds() {
	return 8 * HOUR_IN_SECONDS;
}

/**
 * Canonical charter slots for the single yacht.
 *
 * @return array<string, array<string, mixed>>
 */
function seahivez_get_charter_slots() {
	return array(
		'sunset'             => array(
			'id'            => 'sunset',
			'form_value'    => 'sunset',
			'label'         => __( 'Sunset', 'seahivez-theme' ),
			'start'         => '18:00',
			'end'           => '20:00',
			'packages'      => array( 'sunset' ),
			'booking_type'  => 'sunset',
			'slot'          => 'sunset',
			'exclusive_day' => false,
		),
		'half_day_morning'   => array(
			'id'            => 'half_day_morning',
			'form_value'    => 'morning',
			'label'         => __( 'Half Day Morning', 'seahivez-theme' ),
			'start'         => '10:00',
			'end'           => '14:00',
			'packages'      => array( 'half-day' ),
			'booking_type'  => 'half_day',
			'slot'          => 'morning',
			'exclusive_day' => false,
		),
		'half_day_afternoon' => array(
			'id'            => 'half_day_afternoon',
			'form_value'    => 'afternoon',
			'label'         => __( 'Half Day Afternoon', 'seahivez-theme' ),
			'start'         => '15:00',
			'end'           => '19:00',
			'packages'      => array( 'half-day' ),
			'booking_type'  => 'half_day',
			'slot'          => 'afternoon',
			'exclusive_day' => false,
		),
		'full_day'           => array(
			'id'            => 'full_day',
			'form_value'    => 'full_day',
			'label'         => __( 'Full Day', 'seahivez-theme' ),
			'start'         => '10:00',
			'end'           => '18:00',
			'packages'      => array( 'full-day' ),
			'booking_type'  => 'full_day',
			'slot'          => 'full_day',
			'exclusive_day' => true,
		),
	);
}

/**
 * Slot ids that belong to a package.
 *
 * @param string $package_key Package key.
 * @return array<int, string>
 */
function seahivez_get_package_slot_ids( $package_key ) {
	$package_key = seahivez_normalize_booking_package_key( $package_key );
	$ids         = array();

	foreach ( seahivez_get_charter_slots() as $slot_id => $slot ) {
		if ( in_array( $package_key, $slot['packages'], true ) ) {
			$ids[] = $slot_id;
		}
	}

	return $ids;
}

/**
 * Normalize package keys from forms, REST, and calculator payloads.
 *
 * @param string $package_key Raw package key.
 * @return string
 */
function seahivez_normalize_booking_package_key( $package_key ) {
	$key = str_replace( '_', '-', sanitize_key( (string) $package_key ) );

	if ( in_array( $key, array( 'sunset', 'half-day', 'full-day' ), true ) ) {
		return $key;
	}

	return '';
}

/**
 * Normalize a slot identifier from forms or API payloads.
 *
 * @param string $slot_id Raw slot id.
 * @return string Canonical slot id or empty string.
 */
function seahivez_normalize_booking_slot_id( $slot_id ) {
	$slot_id = sanitize_key( (string) $slot_id );
	$map     = array(
		'sunset'             => 'sunset',
		'morning'            => 'half_day_morning',
		'afternoon'          => 'half_day_afternoon',
		'half_day_morning'   => 'half_day_morning',
		'half-day-morning'   => 'half_day_morning',
		'half_day_afternoon' => 'half_day_afternoon',
		'half-day-afternoon' => 'half_day_afternoon',
		'full_day'           => 'full_day',
		'full-day'           => 'full_day',
	);

	return $map[ $slot_id ] ?? '';
}

/**
 * Get a canonical slot definition.
 *
 * @param string $slot_id Slot id or form value.
 * @return array<string, mixed>
 */
function seahivez_get_charter_slot( $slot_id ) {
	$slot_id = seahivez_normalize_booking_slot_id( $slot_id );
	$slots   = seahivez_get_charter_slots();

	return ( $slot_id && isset( $slots[ $slot_id ] ) ) ? $slots[ $slot_id ] : array();
}

/**
 * Whether a slot belongs to a package.
 *
 * @param string $package_key Package key.
 * @param string $slot_id     Slot id.
 * @return bool
 */
function seahivez_slot_belongs_to_package( $package_key, $slot_id ) {
	$slot = seahivez_get_charter_slot( $slot_id );

	if ( empty( $slot ) ) {
		return false;
	}

	return in_array( seahivez_normalize_booking_package_key( $package_key ), $slot['packages'], true );
}

/**
 * Today's charter date in Europe/Madrid.
 *
 * @return string Y-m-d
 */
function seahivez_get_booking_today() {
	$now = new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() );

	return $now->format( 'Y-m-d' );
}

/**
 * Current charter datetime in Europe/Madrid.
 *
 * @return DateTimeImmutable
 */
function seahivez_get_booking_now() {
	return new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() );
}

/**
 * Validate a charter date string (Y-m-d) and reject dates before today in Madrid.
 *
 * @param string $date Date string.
 * @return string Valid Y-m-d or empty string.
 */
function seahivez_sanitize_charter_date( $date ) {
	$date = sanitize_text_field( (string) $date );

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return '';
	}

	$tz      = seahivez_get_booking_datetimezone();
	$parsed  = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );

	if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
		return '';
	}

	if ( $date < seahivez_get_booking_today() ) {
		return '';
	}

	return $date;
}

/**
 * Build a DateTimeImmutable for a date + HH:MM in the booking timezone.
 *
 * @param string $date Y-m-d
 * @param string $time H:i
 * @return DateTimeImmutable|null
 */
function seahivez_booking_datetime( $date, $time ) {
	$tz     = seahivez_get_booking_datetimezone();
	$parsed = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, $tz );

	return $parsed instanceof DateTimeImmutable ? $parsed : null;
}

/**
 * Slot interval for a charter date.
 *
 * @param string $date    Y-m-d
 * @param string $slot_id Slot id.
 * @return array{start: DateTimeImmutable, end: DateTimeImmutable}|null
 */
function seahivez_get_slot_interval( $date, $slot_id ) {
	$slot = seahivez_get_charter_slot( $slot_id );

	if ( empty( $slot ) ) {
		return null;
	}

	$start = seahivez_booking_datetime( $date, $slot['start'] );
	$end   = seahivez_booking_datetime( $date, $slot['end'] );

	if ( ! $start || ! $end ) {
		return null;
	}

	return array(
		'start' => $start,
		'end'   => $end,
	);
}

/**
 * Format a slot as 15:00–19:00.
 *
 * @param array<string, mixed> $slot Slot definition.
 * @return string
 */
function seahivez_format_slot_time_label( $slot ) {
	if ( empty( $slot['start'] ) || empty( $slot['end'] ) ) {
		return '';
	}

	return $slot['start'] . '–' . $slot['end'];
}

/**
 * Whether booking debug logging is enabled.
 *
 * @return bool
 */
function seahivez_is_booking_debug() {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		return true;
	}

	$env = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';

	return in_array( $env, array( 'local', 'development' ), true );
}

/**
 * Log a booking/calendar error without credentials or tokens.
 *
 * @param string $message Short error description.
 * @param array<string, mixed> $context Optional non-secret context.
 */
function seahivez_log_booking_error( $message, $context = array() ) {
	seahivez_log_booking_message( $message, $context, true );
}

/**
 * Log a booking/calendar info line without credentials or tokens.
 *
 * @param string               $message Short description.
 * @param array<string, mixed> $context Optional non-secret context.
 * @param bool                 $force   Log even when debug is off.
 */
function seahivez_log_booking_info( $message, $context = array(), $force = false ) {
	seahivez_log_booking_message( $message, $context, $force );
}

/**
 * Write a sanitized booking log line.
 *
 * @param string               $message Message.
 * @param array<string, mixed> $context Context.
 * @param bool                 $always  Log even when debug is off.
 */
function seahivez_log_booking_message( $message, $context = array(), $always = false ) {
	if ( ! $always && ! seahivez_is_booking_debug() ) {
		return;
	}

	$safe = array();
	$deny = array( 'token', 'access_token', 'assertion', 'private_key', 'password', 'authorization', 'credential', 'jwt', 'json', 'key' );

	foreach ( (array) $context as $key => $value ) {
		$key = sanitize_key( (string) $key );

		if ( in_array( $key, $deny, true ) ) {
			continue;
		}

		if ( is_scalar( $value ) || null === $value ) {
			$safe[ $key ] = $value;
		} elseif ( is_wp_error( $value ) ) {
			$safe[ $key ] = $value->get_error_code() . ': ' . $value->get_error_message();
		}
	}

	$line = '[SeaHivez Booking] ' . $message;

	if ( ! empty( $safe ) ) {
		$encoded = wp_json_encode( $safe );
		$line   .= $encoded ? ' ' . $encoded : '';
	}

	error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * Google Calendar ID from secrets.
 *
 * @return string
 */
function seahivez_get_google_calendar_id() {
	if ( defined( 'SEAHIVEZ_GOOGLE_CALENDAR_ID' ) ) {
		return trim( (string) SEAHIVEZ_GOOGLE_CALENDAR_ID );
	}

	return '';
}

/**
 * Absolute path to the Google service account JSON file.
 *
 * Always SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH from
 * WP_CONTENT_DIR . '/seahivez-secrets.php'.
 *
 * @return string
 */
function seahivez_get_google_service_account_path() {
	if ( ! defined( 'SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH' ) || ! SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH ) {
		return '';
	}

	return trim( (string) SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH );
}

/**
 * Block HTTP requests that try to fetch credential files through WordPress.
 */
function seahivez_block_credential_http_access() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

	if ( '' === $uri ) {
		return;
	}

	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

	if ( ! preg_match( '#/(seahivez-secrets\.php|seahivez-google-service-account\.json|rental-yacht-[^/]+\.json)$#i', $path ) ) {
		return;
	}

	status_header( 403 );
	nocache_headers();
	wp_die(
		esc_html__( 'Forbidden.', 'seahivez-theme' ),
		esc_html__( 'Forbidden', 'seahivez-theme' ),
		array( 'response' => 403 )
	);
}
add_action( 'parse_request', 'seahivez_block_credential_http_access', 0 );
