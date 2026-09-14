<?php
/**
 * Google Calendar service for SeaHivez Bookings.
 *
 * Authenticates with a service account via JWT and WordPress HTTP API.
 *
 * @package seahivez-theme
 */

/**
 * Google Calendar API client.
 */
class SeaHivez_Google_Calendar_Service {
	const TOKEN_TRANSIENT = 'seahivez_gcal_access_token_v2';
	const SCOPE           = 'https://www.googleapis.com/auth/calendar';
	const TOKEN_URL       = 'https://oauth2.googleapis.com/token';
	const API_BASE        = 'https://www.googleapis.com/calendar/v3';

	/**
	 * Whether calendar ID and credentials are present.
	 *
	 * @return bool
	 */
	public function is_configured() {
		if ( '' === seahivez_get_google_calendar_id() ) {
			return false;
		}

		$credentials = $this->get_credentials();

		return ! is_wp_error( $credentials );
	}

	/**
	 * List events that overlap a local charter date.
	 *
	 * @param string $date Y-m-d in Europe/Madrid.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_events_for_date( $date ) {
		$tz    = seahivez_get_booking_datetimezone();
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
		$end   = $start ? $start->modify( '+1 day' ) : null;

		if ( ! $start || ! $end ) {
			return new WP_Error( 'invalid_date', __( 'Invalid date.', 'seahivez-theme' ) );
		}

		return $this->list_events_for_range( $start, $end );
	}

	/**
	 * List events that overlap a half-open local datetime range.
	 *
	 * @param DateTimeInterface $start Inclusive start.
	 * @param DateTimeInterface $end   Exclusive end.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_events_for_range( $start, $end ) {
		if ( ! $start instanceof DateTimeInterface || ! $end instanceof DateTimeInterface || $end <= $start ) {
			return new WP_Error( 'invalid_date', __( 'Invalid date.', 'seahivez-theme' ) );
		}

		return $this->list_events(
			array(
				'timeMin'      => $this->format_api_time( $start ),
				'timeMax'      => $this->format_api_time( $end ),
				'singleEvents' => 'true',
				'orderBy'      => 'startTime',
				'maxResults'   => '250',
			)
		);
	}

	/**
	 * List calendar events with pagination.
	 *
	 * @param array<string, string> $query Query parameters.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_events( $query = array() ) {
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $calendar_id ) {
			seahivez_log_booking_error( 'Calendar read failure: calendar ID is not configured.' );
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		$events = array();
		$page   = '';
		$pages  = 0;

		do {
			$params = $query;

			if ( $page ) {
				$params['pageToken'] = $page;
			}

			$path     = '/calendars/' . rawurlencode( $calendar_id ) . '/events';
			$response = $this->request( 'GET', $path, $params );

			if ( is_wp_error( $response ) ) {
				seahivez_log_booking_error( 'Calendar read failure.', array( 'error' => $response ) );
				return $response;
			}

			$batch = ! empty( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : array();

			foreach ( $batch as $event ) {
				if ( is_array( $event ) ) {
					$events[] = $event;
				}
			}

			$page = (string) ( $response['nextPageToken'] ?? '' );
			++$pages;
		} while ( $page && $pages < 10 );

		return $events;
	}

	/**
	 * Fetch a single event by ID.
	 *
	 * @param string $event_id Event ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_event( $event_id ) {
		$event_id    = sanitize_text_field( (string) $event_id );
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $event_id || '' === $calendar_id ) {
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		$path     = '/calendars/' . rawurlencode( $calendar_id ) . '/events/' . rawurlencode( $event_id );
		$response = $this->request( 'GET', $path );

		if ( is_wp_error( $response ) ) {
			seahivez_log_booking_error( 'Calendar event read failure.', array( 'event_id' => $event_id, 'error' => $response ) );
		}

		return $response;
	}

	/**
	 * Upcoming events from now.
	 *
	 * @param int $limit Max events.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_upcoming_events( $limit = 10 ) {
		$now = new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() );

		return $this->list_events(
			array(
				'timeMin'      => $this->format_api_time( $now ),
				'singleEvents' => 'true',
				'orderBy'      => 'startTime',
				'maxResults'   => (string) max( 1, min( 50, (int) $limit ) ),
			)
		);
	}

	/**
	 * Calendar metadata (summary, timeZone).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_calendar() {
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $calendar_id ) {
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		return $this->request( 'GET', '/calendars/' . rawurlencode( $calendar_id ) );
	}

	/**
	 * Create a calendar event.
	 *
	 * @param array<string, mixed> $event Event resource.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_event( $event ) {
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $calendar_id ) {
			seahivez_log_booking_error( 'Calendar event creation failure: calendar ID is not configured.' );
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		$path     = '/calendars/' . rawurlencode( $calendar_id ) . '/events';
		$response = $this->request( 'POST', $path, array(), $event );

		if ( is_wp_error( $response ) ) {
			seahivez_log_booking_error( 'Calendar event creation failure.', array( 'error' => $response ) );
			return $response;
		}

		seahivez_log_booking_info(
			'Calendar event created.',
			array(
				'event_id' => (string) ( $response['id'] ?? '' ),
			),
			true
		);

		return $response;
	}

	/**
	 * Update a calendar event.
	 *
	 * @param string               $event_id Event ID.
	 * @param array<string, mixed> $event    Partial event resource.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_event( $event_id, $event ) {
		$event_id    = sanitize_text_field( (string) $event_id );
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $event_id || '' === $calendar_id ) {
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		$path = '/calendars/' . rawurlencode( $calendar_id ) . '/events/' . rawurlencode( $event_id );

		return $this->request( 'PATCH', $path, array(), $event );
	}

	/**
	 * Delete or cancel a calendar event.
	 *
	 * @param string $event_id Event ID.
	 * @return true|WP_Error
	 */
	public function delete_event( $event_id ) {
		$event_id    = sanitize_text_field( (string) $event_id );
		$calendar_id = seahivez_get_google_calendar_id();

		if ( '' === $event_id ) {
			return true;
		}

		if ( '' === $calendar_id ) {
			return new WP_Error( 'calendar_unconfigured', __( 'Google Calendar is not configured.', 'seahivez-theme' ) );
		}

		$path     = '/calendars/' . rawurlencode( $calendar_id ) . '/events/' . rawurlencode( $event_id );
		$response = $this->request( 'DELETE', $path );

		if ( is_wp_error( $response ) ) {
			$code = (int) $response->get_error_data( 'status' );

			if ( 404 === $code || 410 === $code ) {
				seahivez_log_booking_info(
					'Calendar event already absent.',
					array(
						'event_id' => $event_id,
					),
					true
				);
				return true;
			}

			$cancelled = $this->update_event(
				$event_id,
				array(
					'status' => 'cancelled',
				)
			);

			if ( is_wp_error( $cancelled ) ) {
				seahivez_log_booking_error(
					'Calendar event delete/cancel failure.',
					array(
						'event_id' => $event_id,
						'error'    => $cancelled,
					)
				);

				return $cancelled;
			}
		}

		seahivez_log_booking_info(
			'Calendar event deleted.',
			array(
				'event_id' => $event_id,
			),
			true
		);

		return true;
	}

	/**
	 * Decode service account credentials without logging secrets.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_credentials() {
		$path = seahivez_get_google_service_account_path();

		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'calendar_unconfigured', __( 'Google service account credentials were not found.', 'seahivez-theme' ) );
		}

		$json = (string) file_get_contents( $path );
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
			return new WP_Error( 'calendar_credentials', __( 'Google service account credentials are invalid.', 'seahivez-theme' ) );
		}

		return $data;
	}

	/**
	 * OAuth access token for the service account.
	 *
	 * @param bool $force Bypass the cached token and mint a new JWT.
	 * @return string|WP_Error
	 */
	public function get_access_token( $force = false ) {
		if ( $force ) {
			delete_transient( self::TOKEN_TRANSIENT );
		}

		$cached = get_transient( self::TOKEN_TRANSIENT );

		if ( ! $force && is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$credentials = $this->get_credentials();

		if ( is_wp_error( $credentials ) ) {
			seahivez_log_booking_error( 'Google authentication failure: credentials missing or invalid.' );
			return $credentials;
		}

		$now     = time();
		$header  = $this->base64url_encode( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims  = $this->base64url_encode(
			wp_json_encode(
				array(
					'iss'   => (string) $credentials['client_email'],
					'scope' => self::SCOPE,
					'aud'   => self::TOKEN_URL,
					'iat'   => $now,
					'exp'   => $now + HOUR_IN_SECONDS,
				)
			)
		);
		$unsigned = $header . '.' . $claims;
		$key      = openssl_pkey_get_private( (string) $credentials['private_key'] );

		if ( ! $key ) {
			seahivez_log_booking_error( 'Google authentication failure: private key could not be loaded.' );
			return new WP_Error( 'calendar_auth', __( 'Google authentication failed.', 'seahivez-theme' ) );
		}

		$signature = '';
		$signed    = openssl_sign( $unsigned, $signature, $key, OPENSSL_ALGO_SHA256 );

		if ( function_exists( 'openssl_pkey_free' ) && PHP_VERSION_ID < 80000 ) {
			openssl_pkey_free( $key );
		}

		if ( ! $signed || '' === $signature ) {
			seahivez_log_booking_error( 'Google authentication failure: JWT could not be signed.' );
			return new WP_Error( 'calendar_auth', __( 'Google authentication failed.', 'seahivez-theme' ) );
		}

		$jwt      = $unsigned . '.' . $this->base64url_encode( $signature );
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			seahivez_log_booking_error( 'Google authentication failure: token request error.', array( 'error' => $response ) );
			return new WP_Error( 'calendar_auth', __( 'Google authentication failed.', 'seahivez-theme' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || empty( $body['access_token'] ) ) {
			$google_message = is_array( $body ) ? (string) ( $body['error_description'] ?? $body['error'] ?? '' ) : '';
			seahivez_log_booking_error(
				'Google authentication failure: token rejected.',
				array(
					'status' => $code,
					'error'  => $google_message,
				)
			);

			return new WP_Error( 'calendar_auth', __( 'Google authentication failed.', 'seahivez-theme' ) );
		}

		$token = (string) $body['access_token'];
		$ttl   = max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 60 );

		set_transient( self::TOKEN_TRANSIENT, $token, $ttl );
		seahivez_log_booking_info(
			'Google authentication successful.',
			array(
				'email' => (string) ( $credentials['client_email'] ?? '' ),
			),
			true
		);

		return $token;
	}

	/**
	 * Perform an authenticated Calendar API request.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $path   Path beginning with /calendars.
	 * @param array<string, string> $query Query string.
	 * @param array<string, mixed>|null $body JSON body.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function request( $method, $path, $query = array(), $body = null ) {
		$token = $this->get_access_token();

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url = self::API_BASE . $path;

		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => strtoupper( (string) $method ),
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json; charset=utf-8';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'calendar_http', $response->get_error_message() );
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = (string) wp_remote_retrieve_body( $response );

		if ( 204 === $code || ( 200 <= $code && $code < 300 && '' === $raw_body ) ) {
			return array();
		}

		$decoded = json_decode( $raw_body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = __( 'Google Calendar request failed.', 'seahivez-theme' );

			if ( is_array( $decoded ) && ! empty( $decoded['error']['message'] ) ) {
				$message = (string) $decoded['error']['message'];
			}

			$error = new WP_Error( 'calendar_http', $message, array( 'status' => $code ) );

			if ( 401 === $code ) {
				delete_transient( self::TOKEN_TRANSIENT );
			}

			return $error;
		}

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * UTC timestamp for Google Calendar query params.
	 *
	 * Offsets like +02:00 are rejected as HTTP 400; Zulu time is accepted.
	 *
	 * @param DateTimeInterface $datetime Local or UTC instant.
	 * @return string
	 */
	protected function format_api_time( $datetime ) {
		return $datetime->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Base64 URL-safe encoding without padding.
	 *
	 * @param string $data Raw data.
	 * @return string
	 */
	protected function base64url_encode( $data ) {
		return rtrim( strtr( base64_encode( (string) $data ), '+/', '-_' ), '=' );
	}
}

/**
 * Shared Google Calendar service instance.
 *
 * @return SeaHivez_Google_Calendar_Service
 */
function seahivez_google_calendar() {
	static $service = null;

	if ( ! $service instanceof SeaHivez_Google_Calendar_Service ) {
		$service = new SeaHivez_Google_Calendar_Service();
	}

	return $service;
}

/**
 * Safe service account email (never the private key).
 *
 * @return string
 */
function seahivez_get_google_service_account_email() {
	$credentials = seahivez_google_calendar()->get_credentials();

	if ( is_wp_error( $credentials ) ) {
		return '';
	}

	return sanitize_email( (string) ( $credentials['client_email'] ?? '' ) );
}

/**
 * Human-readable Calendar API error without secrets.
 *
 * @param WP_Error $error Error.
 * @return string
 */
function seahivez_google_calendar_human_error( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return '';
	}

	$code = $error->get_error_code();
	$data = $error->get_error_data();
	$status = 0;

	if ( is_array( $data ) && isset( $data['status'] ) ) {
		$status = (int) $data['status'];
	}

	$msg = strtolower( $error->get_error_message() );

	if ( in_array( $code, array( 'not_found', 'forbidden', 'unavailable', 'invalid_slot', 'invalid_date', 'booking_save' ), true ) ) {
		return $error->get_error_message();
	}

	if ( 'calendar_unconfigured' === $code || str_contains( $msg, 'were not found' ) ) {
		return __( 'Credentials file missing', 'seahivez-theme' );
	}

	if ( 'calendar_auth' === $code || 'calendar_credentials' === $code ) {
		return __( 'Authentication failed', 'seahivez-theme' );
	}

	if ( 404 === $status ) {
		return __( 'Calendar not found / Invalid Calendar ID', 'seahivez-theme' );
	}

	if ( 403 === $status || str_contains( $msg, 'insufficient' ) || str_contains( $msg, 'forbidden' ) ) {
		return __( 'Insufficient permission', 'seahivez-theme' );
	}

	if ( $status > 0 ) {
		return sprintf(
			/* translators: %d: HTTP status */
			__( 'Google API returned HTTP %d', 'seahivez-theme' ),
			$status
		);
	}

	return __( 'Google Calendar request failed.', 'seahivez-theme' );
}
