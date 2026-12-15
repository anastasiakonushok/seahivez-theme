<?php
/**
 * REST API for charter availability.
 *
 * @package seahivez-theme
 */

/**
 * Whether the current request is a SeaHivez availability REST call.
 *
 * @return bool
 */
function seahivez_is_availability_rest_request() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

	if ( $uri && preg_match( '#/wp-json/seahivez/v1/(?:availability(?:-month)?|checkout-nonce|weather)(?:/|\?|$)#', $uri ) ) {
		return true;
	}

	$route = '';

	if ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
		$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
	}

	return (bool) preg_match( '#^/seahivez/v1/(?:availability(?:-month)?|checkout-nonce|weather)(?:/|$)#', $route );
}

/**
 * Tell page caches, CDNs, and LiteSpeed not to store availability JSON.
 */
function seahivez_mark_availability_uncacheable() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	do_action( 'litespeed_control_set_nocache', 'seahivez-availability' );
}
add_action( 'init', 'seahivez_maybe_block_availability_http_cache', 0 );

/**
 * Mark availability REST requests uncacheable as early as LiteSpeed can see it.
 */
function seahivez_maybe_block_availability_http_cache() {
	if ( seahivez_is_availability_rest_request() ) {
		seahivez_mark_availability_uncacheable();
	}
}

/**
 * Shared REST args for a package key.
 *
 * @return array<string, array<string, mixed>>
 */
function seahivez_rest_availability_package_arg() {
	return array(
		'required'          => true,
		'sanitize_callback' => 'sanitize_text_field',
	);
}

/**
 * Register SeaHivez REST routes.
 */
function seahivez_register_booking_rest_routes() {
	register_rest_route(
		'seahivez/v1',
		'/availability',
		array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => 'seahivez_rest_get_availability',
			'permission_callback' => '__return_true',
			'args'                => array(
				'date'    => array(
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'package' => seahivez_rest_availability_package_arg(),
			),
		)
	);

	register_rest_route(
		'seahivez/v1',
		'/availability-month',
		array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => 'seahivez_rest_get_month_availability',
			'permission_callback' => '__return_true',
			'args'                => array(
				'package' => seahivez_rest_availability_package_arg(),
				'year'    => array(
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'month'   => array(
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'seahivez/v1',
		'/checkout-nonce',
		array(
			'methods'             => 'GET',
			'callback'            => 'seahivez_rest_get_checkout_nonce',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'seahivez_register_booking_rest_routes' );

/**
 * Fresh Book now nonce. Homepage HTML may be cached; this response must not be.
 *
 * @return WP_REST_Response
 */
function seahivez_rest_get_checkout_nonce() {
	seahivez_mark_availability_uncacheable();

	return seahivez_rest_nocache_response(
		array(
			'nonce' => wp_create_nonce( 'seahivez_checkout_prepare' ),
		)
	);
}

/**
 * Map availability WP_Error to a public REST error.
 *
 * @param WP_Error $result Error.
 * @return WP_Error
 */
function seahivez_rest_availability_error( $result ) {
	$code   = $result->get_error_code();
	$status = (int) $result->get_error_data( 'status' );

	if ( $status < 400 ) {
		$status = in_array( $code, array( 'invalid_date', 'invalid_package', 'invalid_slot' ), true )
			? 400
			: 503;
	}

	$message = in_array( $code, array( 'invalid_date', 'invalid_package', 'invalid_slot', 'unavailable' ), true )
		? $result->get_error_message()
		: __( 'Availability temporarily unavailable. Please try again or contact us.', 'seahivez-theme' );

	return new WP_Error( $code, $message, array( 'status' => $status ) );
}

/**
 * GET|POST /wp-json/seahivez/v1/availability
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function seahivez_rest_get_availability( $request ) {
	seahivez_mark_availability_uncacheable();

	$date    = (string) $request->get_param( 'date' );
	$package = (string) $request->get_param( 'package' );
	$result  = seahivez_get_package_availability( $date, $package );

	if ( is_wp_error( $result ) ) {
		return seahivez_rest_availability_error( $result );
	}

	$slots = array();

	foreach ( (array) $result['slots'] as $slot_id => $slot ) {
		$slots[ $slot_id ] = array(
			'start'     => (string) ( $slot['start'] ?? '' ),
			'end'       => (string) ( $slot['end'] ?? '' ),
			'available' => ! empty( $slot['available'] ),
		);
	}

	return seahivez_rest_nocache_response(
		array(
			'date'     => $result['date'],
			'timezone' => $result['timezone'],
			'package'  => $result['package'],
			'slots'    => $slots,
		)
	);
}

/**
 * REST response that must not be stored by browsers, CDNs, or host caches.
 *
 * @param mixed $data Payload.
 * @return WP_REST_Response
 */
function seahivez_rest_nocache_response( $data ) {
	seahivez_mark_availability_uncacheable();

	$response = rest_ensure_response( $data );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
	$response->header( 'Pragma', 'no-cache' );
	$response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
	$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );

	return $response;
}

/**
 * GET|POST /wp-json/seahivez/v1/availability-month
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function seahivez_rest_get_month_availability( $request ) {
	seahivez_mark_availability_uncacheable();

	$package = (string) $request->get_param( 'package' );
	$year    = (int) $request->get_param( 'year' );
	$month   = (int) $request->get_param( 'month' );
	$result  = seahivez_get_package_month_availability( $package, $year, $month );

	if ( is_wp_error( $result ) ) {
		return seahivez_rest_availability_error( $result );
	}

	return seahivez_rest_nocache_response( $result );
}

/**
 * Keep LiteSpeed from treating availability JSON as a public page cache.
 *
 * @param bool $cacheable Whether the plugin thinks the request is cacheable.
 * @return bool
 */
function seahivez_litespeed_availability_not_cacheable( $cacheable ) {
	if ( seahivez_is_availability_rest_request() ) {
		return false;
	}

	return $cacheable;
}
add_filter( 'litespeed_control_cacheable', 'seahivez_litespeed_availability_not_cacheable' );

/**
 * Force no-store headers when serving availability REST.
 *
 * @param bool             $served  Whether the request has already been served.
 * @param WP_HTTP_Response $result  Result to send to the client.
 * @param WP_REST_Request  $request Request used to generate the response.
 * @return bool
 */
function seahivez_rest_pre_serve_availability( $served, $result, $request ) {
	$route = $request instanceof WP_REST_Request ? $request->get_route() : '';

	if ( ! preg_match( '#^/seahivez/v1/(?:availability(?:-month)?|checkout-nonce|weather)(?:/|$)#', (string) $route ) ) {
		return $served;
	}

	seahivez_mark_availability_uncacheable();

	if ( ! headers_sent() ) {
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
	}

	return $served;
}
add_filter( 'rest_pre_serve_request', 'seahivez_rest_pre_serve_availability', 0, 3 );

/**
 * One-shot purge of stale LiteSpeed REST entries after this cache-control change.
 */
function seahivez_boot_availability_http_cache_guard() {
	$marker = 'litespeed-nocache-v1';

	if ( get_option( 'seahivez_availability_http_guard' ) === $marker ) {
		return;
	}

	if ( function_exists( 'seahivez_bump_availability_revision' ) ) {
		seahivez_bump_availability_revision();
	}

	if ( function_exists( 'seahivez_purge_availability_http_cache' ) ) {
		seahivez_purge_availability_http_cache();
	}

	update_option( 'seahivez_availability_http_guard', $marker, false );
}
add_action( 'init', 'seahivez_boot_availability_http_cache_guard', 30 );
