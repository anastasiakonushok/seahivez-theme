<?php
/**
 * Palma de Mallorca weather via Google Weather API (server-side).
 *
 * @package seahivez-theme
 */

/**
 * Palma de Mallorca coordinates for the homepage weather card.
 *
 * @return array{lat: float, lng: float, label: string}
 */
function seahivez_get_palma_weather_location() {
	return array(
		'lat'   => 39.5696,
		'lng'   => 2.6502,
		'label' => 'Palma de Mallorca, Spain',
	);
}

/**
 * Log a weather error without exposing secrets.
 *
 * @param string $message Short error description.
 */
function seahivez_log_weather_error( $message ) {
	error_log( '[SeaHivez Weather] ' . $message );
}

/**
 * Cached 3-day Palma forecast for the homepage widget.
 *
 * @return array{days: array<int, array<string, mixed>>}|null
 */
function seahivez_get_palma_weather() {
	$cached = get_transient( 'seahivez_palma_weather_3days' );

	if ( is_array( $cached ) && ! empty( $cached['days'] ) && count( $cached['days'] ) >= 3 ) {
		return $cached;
	}

	if ( get_transient( 'seahivez_palma_weather_fail' ) ) {
		return null;
	}

	$fresh = seahivez_fetch_palma_weather_forecast();

	if ( is_array( $fresh ) ) {
		delete_transient( 'seahivez_palma_weather_fail' );
		set_transient( 'seahivez_palma_weather_3days', $fresh, 20 * MINUTE_IN_SECONDS );
		return $fresh;
	}

	// Short pause after a failure so the next page view retries once billing or the API recovers.
	set_transient( 'seahivez_palma_weather_fail', 1, 2 * MINUTE_IN_SECONDS );

	return null;
}

/**
 * Fetch a 3-day forecast from Google Weather API.
 *
 * @return array{days: array<int, array<string, mixed>>}|null
 */
function seahivez_fetch_palma_weather_forecast() {
	$api_key = seahivez_get_weather_api_key();

	if ( '' === $api_key ) {
		seahivez_log_weather_error( 'API key not configured (SEAHIVEZ_WEATHER_API_KEY).' );
		return null;
	}

	$location = seahivez_get_palma_weather_location();

	$url = add_query_arg(
		array(
			'key'                => $api_key,
			'location.latitude'  => sprintf( '%.4F', (float) $location['lat'] ),
			'location.longitude' => sprintf( '%.4F', (float) $location['lng'] ),
			'days'               => '3',
			'unitsSystem'        => 'METRIC',
			'languageCode'       => 'en',
		),
		'https://weather.googleapis.com/v1/forecast/days:lookup'
	);

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 6,
			'headers' => array(
				'Accept' => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		seahivez_log_weather_error( 'Request failed: ' . $response->get_error_message() );
		return null;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $code ) {
		$decoded_error = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$google_message = '';

		if ( is_array( $decoded_error ) && ! empty( $decoded_error['error']['message'] ) ) {
			$google_message = sanitize_text_field( (string) $decoded_error['error']['message'] );
		}

		seahivez_log_weather_error( 'HTTP ' . $code . ( '' !== $google_message ? ': ' . $google_message : '' ) );
		return null;
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['forecastDays'] ) || ! is_array( $body['forecastDays'] ) ) {
		seahivez_log_weather_error( 'Invalid or empty forecast response.' );
		return null;
	}

	if ( count( $body['forecastDays'] ) < 3 ) {
		seahivez_log_weather_error( 'Forecast response has fewer than 3 days.' );
		return null;
	}

	$days = array();

	for ( $index = 0; $index < 3; $index++ ) {
		$parsed = seahivez_parse_palma_forecast_day( $body['forecastDays'][ $index ], $index );

		if ( null === $parsed ) {
			return null;
		}

		$days[] = $parsed;
	}

	return array(
		'days' => $days,
	);
}

/**
 * Normalize a single forecast day into a compact cached structure.
 *
 * @param array<string, mixed> $day    forecastDays[n].
 * @param int                  $index  0-based day offset.
 * @return array<string, mixed>|null
 */
function seahivez_parse_palma_forecast_day( $day, $index = 0 ) {
	$daytime = isset( $day['daytimeForecast'] ) && is_array( $day['daytimeForecast'] )
		? $day['daytimeForecast']
		: array();

	$condition_source = $daytime;

	if ( empty( $condition_source['weatherCondition'] ) && ! empty( $day['weatherCondition'] ) && is_array( $day['weatherCondition'] ) ) {
		$condition_source = $day;
	}

	$condition = '';
	if ( ! empty( $condition_source['weatherCondition']['description']['text'] ) ) {
		$condition = sanitize_text_field( $condition_source['weatherCondition']['description']['text'] );
	}

	$icon = '';
	if ( ! empty( $condition_source['weatherCondition']['iconBaseUri'] ) ) {
		$icon = esc_url_raw( $condition_source['weatherCondition']['iconBaseUri'] . '.svg' );
	}

	$max = isset( $day['maxTemperature']['degrees'] )
		? (int) round( (float) $day['maxTemperature']['degrees'] )
		: null;
	$min = isset( $day['minTemperature']['degrees'] )
		? (int) round( (float) $day['minTemperature']['degrees'] )
		: null;

	$rain = null;
	if ( isset( $daytime['precipitation']['probability']['percent'] ) ) {
		$rain = (int) $daytime['precipitation']['probability']['percent'];
	}

	$label = '';
	if ( ! empty( $day['displayDate'] ) && is_array( $day['displayDate'] ) ) {
		$label = seahivez_format_palma_forecast_day_label( $index, $day['displayDate'] );
	}

	if ( '' === $condition || null === $max || null === $min || '' === $label ) {
		seahivez_log_weather_error( 'Incomplete forecast data for day ' . ( $index + 1 ) . '.' );
		return null;
	}

	return array(
		'label'     => $label,
		'condition' => $condition,
		'icon'      => $icon,
		'max'       => $max,
		'min'       => $min,
		'rain'      => $rain,
	);
}

/**
 * Day column label: "Today" for index 0, otherwise short weekday (e.g. Thu).
 *
 * @param int                  $index        0-based day offset.
 * @param array<string, int>   $display_date year, month, day.
 * @return string
 */
function seahivez_format_palma_forecast_day_label( $index, $display_date ) {
	if ( 0 === $index ) {
		return __( 'Today', 'seahivez-theme' );
	}

	$year  = (int) ( $display_date['year'] ?? 0 );
	$month = (int) ( $display_date['month'] ?? 0 );
	$day   = (int) ( $display_date['day'] ?? 0 );

	if ( $year < 1 || $month < 1 || $day < 1 ) {
		return '';
	}

	$timestamp = gmmktime( 12, 0, 0, $month, $day, $year );

	return wp_date( 'D', $timestamp, new DateTimeZone( 'Europe/Madrid' ) );
}

/**
 * Public forecast payload for the weather card.
 *
 * The homepage HTML may be cached with a stale "Weather unavailable" message.
 * This route is not cacheable, so the card can recover without a full purge.
 *
 * @return WP_REST_Response
 */
function seahivez_rest_get_palma_weather() {
	if ( function_exists( 'seahivez_mark_availability_uncacheable' ) ) {
		seahivez_mark_availability_uncacheable();
	}

	$weather = seahivez_get_palma_weather();
	$payload = array(
		'days' => array(),
	);

	if ( is_array( $weather ) && ! empty( $weather['days'] ) ) {
		$payload['days'] = array_values( $weather['days'] );
	}

	if ( function_exists( 'seahivez_rest_nocache_response' ) ) {
		return seahivez_rest_nocache_response( $payload );
	}

	$response = new WP_REST_Response( $payload, 200 );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

	return $response;
}

/**
 * Register the uncached Palma weather route.
 */
function seahivez_register_weather_rest_route() {
	register_rest_route(
		'seahivez/v1',
		'/weather',
		array(
			'methods'             => 'GET',
			'callback'            => 'seahivez_rest_get_palma_weather',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'seahivez_register_weather_rest_route' );
