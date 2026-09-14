<?php
/**
 * REST API for charter availability.
 *
 * @package seahivez-theme
 */

/**
 * Register SeaHivez REST routes.
 */
function seahivez_register_booking_rest_routes() {
	register_rest_route(
		'seahivez/v1',
		'/availability',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'seahivez_rest_get_availability',
			'permission_callback' => '__return_true',
			'args'                => array(
				'date'    => array(
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'package' => array(
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'seahivez_register_booking_rest_routes' );

/**
 * GET /wp-json/seahivez/v1/availability
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function seahivez_rest_get_availability( $request ) {
	$date    = (string) $request->get_param( 'date' );
	$package = (string) $request->get_param( 'package' );
	$result  = seahivez_get_package_availability( $date, $package );

	if ( is_wp_error( $result ) ) {
		$code   = $result->get_error_code();
		$status = (int) $result->get_error_data( 'status' );

		if ( $status < 400 ) {
			$status = in_array( $code, array( 'invalid_date', 'invalid_package', 'invalid_slot' ), true )
				? 400
				: 503;
		}

		$message = in_array( $code, array( 'invalid_date', 'invalid_package', 'invalid_slot', 'unavailable' ), true )
			? $result->get_error_message()
			: __( 'We couldn\'t verify availability right now. Please try again or contact us.', 'seahivez-theme' );

		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	$slots = array();

	foreach ( (array) $result['slots'] as $slot_id => $slot ) {
		$slots[ $slot_id ] = array(
			'start'     => (string) ( $slot['start'] ?? '' ),
			'end'       => (string) ( $slot['end'] ?? '' ),
			'available' => ! empty( $slot['available'] ),
		);
	}

	return rest_ensure_response(
		array(
			'date'     => $result['date'],
			'timezone' => $result['timezone'],
			'package'  => $result['package'],
			'slots'    => $slots,
		)
	);
}
