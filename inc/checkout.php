<?php
/**
 * Charter checkout session, recalculation, and booking requests.
 *
 * Payment gateway integration (Stripe, pay on arrival) can be added in
 * seahivez_process_checkout_payment() without rewriting this flow.
 *
 * @package seahivez-theme
 */

/**
 * Checkout session cookie name.
 */
define( 'SEAHIVEZ_CHECKOUT_COOKIE', 'seahivez_checkout_id' );

/**
 * Booking notification email address.
 *
 * @return string
 */
function seahivez_get_booking_notification_email() {
	if ( defined( 'SEAHIVEZ_BOOKING_NOTIFICATION_EMAIL' ) && is_email( SEAHIVEZ_BOOKING_NOTIFICATION_EMAIL ) ) {
		$email = (string) SEAHIVEZ_BOOKING_NOTIFICATION_EMAIL;
	} else {
		$email = 'libertytopes@gmail.com';
	}

	return (string) apply_filters( 'seahivez_booking_notification_email', $email );
}

/**
 * Sanitize an international phone number.
 *
 * @param string $phone Raw phone value.
 * @return string
 */
function seahivez_sanitize_international_phone( $phone ) {
	$phone = sanitize_text_field( (string) $phone );
	$phone = preg_replace( '/[^\d+]/', '', $phone );

	return trim( (string) $phone );
}

/**
 * Privacy policy page URL.
 *
 * @return string
 */
function seahivez_get_privacy_policy_url() {
	$privacy_page = get_page_by_path( 'privacy-policy' );

	if ( $privacy_page instanceof WP_Post ) {
		return get_permalink( $privacy_page );
	}

	return home_url( '/privacy-policy/' );
}

/**
 * Render GDPR consent checkbox markup shared with contact forms.
 *
 * @param array<string, mixed> $args Field args.
 * @return void
 */
function seahivez_render_privacy_consent_field( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'id'       => 'customer_consent',
			'name'     => 'customer_consent',
			'checked'  => false,
			'invalid'  => false,
			'required' => true,
			'data'     => 'checkout-consent',
		)
	);

	$privacy_url = seahivez_get_privacy_policy_url();
	$label       = sprintf(
		/* translators: %s: privacy policy link */
		__( 'I agree to the %s and consent to the processing of my personal data.', 'seahivez-theme' ),
		'<a href="' . esc_url( $privacy_url ) . '">' . esc_html__( 'Privacy Policy', 'seahivez-theme' ) . '</a>'
	);
	?>
	<label class="contact-form__consent checkout-form__consent<?php echo ! empty( $args['invalid'] ) ? ' is-invalid' : ''; ?>">
		<input
			type="checkbox"
			id="<?php echo esc_attr( (string) $args['id'] ); ?>"
			name="<?php echo esc_attr( (string) $args['name'] ); ?>"
			value="1"
			<?php echo ! empty( $args['required'] ) ? 'required' : ''; ?>
			<?php checked( ! empty( $args['checked'] ) ); ?>
			<?php echo ! empty( $args['data'] ) ? 'data-' . esc_attr( (string) $args['data'] ) . '="true"' : ''; ?>
		>
		<span class="contact-form__consent-label">
			<?php echo wp_kses_post( $label ); ?>
		</span>
	</label>
	<?php
}

/**
 * Half day charter time slot options.
 *
 * @return array<string, string>
 */
function seahivez_get_half_day_time_slots() {
	$slots = array();

	foreach ( seahivez_get_package_slot_ids( 'half-day' ) as $slot_id ) {
		$slot = seahivez_get_charter_slot( $slot_id );

		if ( ! empty( $slot['form_value'] ) ) {
			$slots[ $slot['form_value'] ] = seahivez_format_slot_time_label( $slot );
		}
	}

	return $slots;
}

/**
 * Whether checkout should show a fixed time slot picker.
 *
 * @param string $package_key Package key.
 * @return bool
 */
function seahivez_checkout_requires_time_slot( $package_key ) {
	return count( seahivez_get_package_slot_ids( $package_key ) ) > 1;
}

/**
 * Get package key from a checkout booking payload.
 *
 * @param array<string, mixed> $booking Booking payload.
 * @return string
 */
function seahivez_get_checkout_booking_package_key( $booking ) {
	if ( empty( $booking ) || ! is_array( $booking ) ) {
		return '';
	}

	if ( ! empty( $booking['selection']['package'] ) ) {
		return sanitize_key( (string) $booking['selection']['package'] );
	}

	if ( ! empty( $booking['package']['key'] ) ) {
		return sanitize_key( (string) $booking['package']['key'] );
	}

	return '';
}

/**
 * Sanitize a half day time slot selection.
 *
 * @param string $slot_id Slot id.
 * @return string
 */
function seahivez_sanitize_half_day_time_slot( $slot_id ) {
	$slot_id = sanitize_key( (string) $slot_id );
	$slots   = seahivez_get_half_day_time_slots();

	return isset( $slots[ $slot_id ] ) ? $slot_id : '';
}

/**
 * Checkout page URL.
 *
 * @return string
 */
function seahivez_get_checkout_url() {
	$page = get_page_by_path( 'checkout' );

	if ( $page instanceof WP_Post ) {
		return get_permalink( $page );
	}

	return home_url( '/checkout/' );
}

/**
 * Whether the current request is the checkout page.
 *
 * @return bool
 */
function seahivez_is_checkout_page() {
	return is_page_template( 'page-checkout.php' ) || is_page( 'checkout' );
}

/**
 * Find a package card by package key.
 *
 * @param string $package_key Package key.
 * @return array<string, string>
 */
function seahivez_get_package_card_by_key( $package_key ) {
	$package_key = sanitize_key( (string) $package_key );

	foreach ( seahivez_get_packages_for_display() as $card ) {
		if ( seahivez_get_experience_package_key( $card ) === $package_key ) {
			return $card;
		}
	}

	return array();
}

/**
 * Sanitize checkout selection payload from the client.
 *
 * @param array<string, mixed> $raw Raw POST/JSON values.
 * @return array<string, mixed>|null
 */
function seahivez_sanitize_checkout_selection( $raw ) {
	if ( empty( $raw ) || ! is_array( $raw ) ) {
		return null;
	}

	$package_key = sanitize_key( (string) ( $raw['package'] ?? '' ) );

	if ( '' === $package_key ) {
		return null;
	}

	$card = seahivez_get_package_card_by_key( $package_key );

	if ( empty( $card ) ) {
		return null;
	}

	$base_price = (int) preg_replace( '/[^\d]/', '', (string) ( $card['price'] ?? '0' ) );
	$config     = seahivez_get_charter_calculator_config( $package_key, (string) ( $card['title'] ?? '' ), $base_price );

	if ( empty( $config ) ) {
		return null;
	}

	$route_id = sanitize_key( (string) ( $raw['route_id'] ?? '' ) );
	$routes   = is_array( $config['routes'] ) ? $config['routes'] : array();
	$valid_route_ids = array_map(
		static function ( $route ) {
			return sanitize_key( (string) ( $route['id'] ?? '' ) );
		},
		$routes
	);

	if ( '' === $route_id || ! in_array( $route_id, $valid_route_ids, true ) ) {
		$route_id = (string) ( $config['defaultRouteId'] ?? ( $routes[0]['id'] ?? '' ) );
	}

	$selected_extras = array();
	$extras_input    = $raw['extras'] ?? array();

	if ( is_string( $extras_input ) ) {
		$decoded      = json_decode( $extras_input, true );
		$extras_input = is_array( $decoded ) ? $decoded : array();
	}

	if ( is_array( $extras_input ) ) {
		$allowed_extras = array();

		foreach ( seahivez_get_charter_calculator_extras() as $extra ) {
			$allowed_extras[] = sanitize_key( (string) ( $extra['id'] ?? '' ) );
		}

		foreach ( $extras_input as $extra_id ) {
			$extra_id = sanitize_key( (string) $extra_id );

			if ( in_array( $extra_id, $allowed_extras, true ) ) {
				$selected_extras[] = $extra_id;
			}
		}
	}

	$quantities      = array();
	$quantities_input = $raw['quantities'] ?? array();

	if ( is_string( $quantities_input ) ) {
		$decoded          = json_decode( $quantities_input, true );
		$quantities_input = is_array( $decoded ) ? $decoded : array();
	}

	if ( is_array( $quantities_input ) ) {
		$allowed_qty = array();

		foreach ( seahivez_get_charter_calculator_quantity_extras() as $extra ) {
			$allowed_qty[] = sanitize_key( (string) ( $extra['id'] ?? '' ) );
		}

		$max_guests = seahivez_get_yacht_max_guests();

		foreach ( $allowed_qty as $qty_id ) {
			$value = isset( $quantities_input[ $qty_id ] ) ? (int) $quantities_input[ $qty_id ] : 0;
			$quantities[ $qty_id ] = max( 0, min( $max_guests, $value ) );
		}
	}

	return array(
		'package'    => $package_key,
		'route_id'   => $route_id,
		'extras'     => array_values( array_unique( $selected_extras ) ),
		'quantities' => $quantities,
	);
}

/**
 * Build checkout totals and display lines from a sanitized selection.
 *
 * @param array<string, mixed> $selection Sanitized selection.
 * @return array<string, mixed>|null
 */
function seahivez_calculate_charter_booking( $selection ) {
	if ( empty( $selection ) || ! is_array( $selection ) ) {
		return null;
	}

	$package_key = (string) ( $selection['package'] ?? '' );
	$card        = seahivez_get_package_card_by_key( $package_key );

	if ( empty( $card ) ) {
		return null;
	}

	$base_price = (int) preg_replace( '/[^\d]/', '', (string) ( $card['price'] ?? '0' ) );
	$config     = seahivez_get_charter_calculator_config( $package_key, (string) ( $card['title'] ?? '' ), $base_price );

	if ( empty( $config ) ) {
		return null;
	}

	$route_id         = (string) ( $selection['route_id'] ?? '' );
	$routes           = is_array( $config['routes'] ) ? $config['routes'] : array();
	$route            = null;
	$selected_extras  = is_array( $selection['extras'] ?? null ) ? $selection['extras'] : array();
	$quantities       = is_array( $selection['quantities'] ?? null ) ? $selection['quantities'] : array();
	$extras_map       = array();
	$quantity_map     = array();

	foreach ( seahivez_get_charter_calculator_extras() as $extra ) {
		$extras_map[ (string) $extra['id'] ] = $extra;
	}

	foreach ( seahivez_get_charter_calculator_quantity_extras() as $extra ) {
		$quantity_map[ (string) $extra['id'] ] = $extra;
	}

	foreach ( $routes as $route_item ) {
		if ( (string) ( $route_item['id'] ?? '' ) === $route_id ) {
			$route = $route_item;
			break;
		}
	}

	if ( ! $route && ! empty( $routes[0] ) ) {
		$route    = $routes[0];
		$route_id = (string) ( $route['id'] ?? '' );
	}

	$surcharge = (int) ( $route['surcharge'] ?? 0 );
	$base      = (int) ( $config['basePrice'] ?? 0 );
	$deposit   = (int) ( $config['deposit'] ?? seahivez_get_charter_security_deposit() );

	$price_lines   = array();
	$extras_lines  = array();
	$food_lines    = array();
	$extras_total  = 0;
	$food_total    = 0;

	$price_lines[] = array(
		'key'    => 'base',
		'label'  => __( 'Base charter', 'seahivez-theme' ),
		'amount' => $base,
	);

	$price_lines[] = array(
		'key'    => 'route',
		'label'  => __( 'Route surcharge', 'seahivez-theme' ),
		'amount' => $surcharge,
	);

	foreach ( $selected_extras as $extra_id ) {
		if ( empty( $extras_map[ $extra_id ] ) ) {
			continue;
		}

		$extra   = $extras_map[ $extra_id ];
		$amount  = (int) ( $extra['price'] ?? 0 );
		$extras_total += $amount;

		$extras_lines[] = array(
			'id'     => $extra_id,
			'label'  => (string) ( $extra['label'] ?? '' ),
			'amount' => $amount,
		);
	}

	if ( $extras_total > 0 ) {
		$price_lines[] = array(
			'key'    => 'extras',
			'label'  => __( 'Extras', 'seahivez-theme' ),
			'amount' => $extras_total,
		);
	}

	foreach ( $quantities as $qty_id => $qty ) {
		$qty = (int) $qty;

		if ( $qty <= 0 || empty( $quantity_map[ $qty_id ] ) ) {
			continue;
		}

		$extra   = $quantity_map[ $qty_id ];
		$unit    = (string) ( $extra['unit'] ?? '' );
		$amount  = $qty * (int) ( $extra['price'] ?? 0 );
		$food_total += $amount;

		$food_lines[] = array(
			'id'     => $qty_id,
			'label'  => (string) ( $extra['label'] ?? '' ),
			'unit'   => $unit,
			'qty'    => $qty,
			'amount' => $amount,
		);
	}

	if ( $food_total > 0 ) {
		$price_lines[] = array(
			'key'    => 'food',
			'label'  => __( 'Food & drinks', 'seahivez-theme' ),
			'amount' => $food_total,
		);
	}

	$charter_total = $base + $surcharge + $extras_total + $food_total;

	$route_number = trim( (string) ( $route['number'] ?? '' ) );
	$route_name   = trim( (string) ( $route['name'] ?? '' ) );
	$route_label  = trim( $route_number . ' ' . $route_name );

	return array(
		'selection'     => array(
			'package'    => $package_key,
			'route_id'   => $route_id,
			'extras'     => $selected_extras,
			'quantities' => $quantities,
		),
		'package'       => array(
			'key'       => $package_key,
			'title'     => (string) ( $card['title'] ?? '' ),
			'duration'  => (string) ( $card['duration'] ?? '' ),
			'time_slot' => (string) ( $card['time_slot'] ?? '' ),
			'price'     => $base,
		),
		'route'         => array(
			'id'     => $route_id,
			'number' => $route_number,
			'name'   => $route_name,
			'label'  => $route_label,
			'path'   => (string) ( $route['path'] ?? '' ),
		),
		'extras_lines'  => $extras_lines,
		'food_lines'    => $food_lines,
		'price_lines'   => $price_lines,
		'charter_total' => $charter_total,
		'deposit'       => $deposit,
	);
}

/**
 * Persist checkout session cookie for the current token.
 *
 * @param string $token Session token.
 */
function seahivez_set_checkout_session_cookie( $token ) {
	$token = sanitize_key( (string) $token );

	if ( '' === $token || headers_sent() ) {
		return;
	}

	setcookie(
		SEAHIVEZ_CHECKOUT_COOKIE,
		$token,
		array(
			'expires'  => time() + ( 30 * MINUTE_IN_SECONDS ),
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);

	$_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] = $token;
}

/**
 * Resolve the active checkout session token.
 *
 * @return string
 */
function seahivez_get_checkout_session_token() {
	if ( isset( $_GET['prepared'] ) ) {
		$prepared = sanitize_key( wp_unslash( $_GET['prepared'] ) );

		if ( '' !== $prepared ) {
			seahivez_set_checkout_session_cookie( $prepared );

			return $prepared;
		}
	}

	if ( isset( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) ) {
		return sanitize_key( wp_unslash( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) );
	}

	return '';
}

/**
 * Create or update a checkout session and store booking data.
 *
 * @param array<string, mixed> $booking Calculated booking payload.
 * @return string
 */
function seahivez_store_checkout_session( $booking ) {
	$token = seahivez_get_checkout_session_token();

	if ( '' === $token ) {
		$token = wp_generate_password( 32, false, false );
	}

	$booking['prepared_at'] = time();

	set_transient( 'seahivez_checkout_' . $token, $booking, 30 * MINUTE_IN_SECONDS );
	seahivez_set_checkout_session_cookie( $token );

	return $token;
}

/**
 * Read the active checkout session.
 *
 * @return array<string, mixed>|null
 */
function seahivez_get_checkout_session() {
	$token = seahivez_get_checkout_session_token();

	if ( '' === $token ) {
		return null;
	}

	$booking = get_transient( 'seahivez_checkout_' . $token );

	return is_array( $booking ) ? $booking : null;
}

/**
 * Store a confirmation payload after successful submission.
 *
 * @param array<string, mixed> $payload Confirmation payload.
 * @return string
 */
function seahivez_store_checkout_confirmation( $payload ) {
	$token = wp_generate_password( 32, false, false );

	set_transient( 'seahivez_checkout_confirm_' . $token, $payload, 30 * MINUTE_IN_SECONDS );

	return $token;
}

/**
 * Read a checkout confirmation payload.
 *
 * @param string $token Confirmation token.
 * @return array<string, mixed>|null
 */
function seahivez_get_checkout_confirmation( $token ) {
	$token = sanitize_key( (string) $token );

	if ( '' === $token ) {
		return null;
	}

	$data = get_transient( 'seahivez_checkout_confirm_' . $token );

	return is_array( $data ) ? $data : null;
}

/**
 * Clear checkout session cookie and transient.
 */
function seahivez_clear_checkout_session() {
	$token = isset( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) ) : '';

	if ( $token ) {
		delete_transient( 'seahivez_checkout_' . $token );
	}

	if ( ! headers_sent() ) {
		setcookie(
			SEAHIVEZ_CHECKOUT_COOKIE,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	unset( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] );
}

/**
 * Save a booking request and notify the site admin.
 *
 * @param array<string, mixed> $customer Customer form data.
 * @param array<string, mixed> $booking  Calculated booking payload.
 * @return int|false Post ID on success.
 */
function seahivez_save_booking_request( $customer, $booking ) {
	$slot = seahivez_get_charter_slot( (string) ( $customer['slot'] ?? '' ) );

	if ( empty( $slot ) ) {
		return false;
	}

	$created = seahivez_create_booking_with_calendar( $customer, $booking, $slot );

	if ( is_wp_error( $created ) ) {
		return false;
	}

	return (int) $created['post_id'];
}

/**
 * Build plain-text booking email body.
 *
 * @param array<string, mixed> $customer Customer data.
 * @param array<string, mixed> $booking  Booking data.
 * @return string
 */
function seahivez_format_booking_email_body( $customer, $booking ) {
	$package      = ! empty( $booking['package'] ) && is_array( $booking['package'] ) ? $booking['package'] : array();
	$route        = ! empty( $booking['route'] ) && is_array( $booking['route'] ) ? $booking['route'] : array();
	$extras_lines = ! empty( $booking['extras_lines'] ) && is_array( $booking['extras_lines'] ) ? $booking['extras_lines'] : array();
	$food_lines   = ! empty( $booking['food_lines'] ) && is_array( $booking['food_lines'] ) ? $booking['food_lines'] : array();
	$price_lines  = ! empty( $booking['price_lines'] ) && is_array( $booking['price_lines'] ) ? $booking['price_lines'] : array();

	$lines = array(
		__( 'New charter booking request', 'seahivez-theme' ),
		'',
	);

	if ( ! empty( $customer['reference'] ) ) {
		$lines[] = __( 'Booking reference', 'seahivez-theme' ) . ': ' . (string) $customer['reference'];
		$lines[] = '';
	}

	$lines[] = '--- ' . __( 'Customer', 'seahivez-theme' ) . ' ---';
	$lines[] = __( 'Name', 'seahivez-theme' ) . ': ' . (string) ( $customer['name'] ?? '' );
	$lines[] = __( 'Email', 'seahivez-theme' ) . ': ' . (string) ( $customer['email'] ?? '' );
	$lines[] = __( 'Phone / WhatsApp', 'seahivez-theme' ) . ': ' . (string) ( $customer['phone'] ?? '' );
	$lines[] = __( 'Preferred date', 'seahivez-theme' ) . ': ' . (string) ( $customer['date'] ?? '' );
	$lines[] = __( 'Guests', 'seahivez-theme' ) . ': ' . (string) ( $customer['guests'] ?? '' );

	if ( ! empty( $customer['preferred_time'] ) ) {
		$time_label = ! empty( $customer['time_slot'] )
			? __( 'Selected time slot', 'seahivez-theme' )
			: __( 'Preferred time', 'seahivez-theme' );
		$lines[]    = $time_label . ': ' . (string) $customer['preferred_time'];
	}

	if ( ! empty( $customer['message'] ) ) {
		$lines[] = __( 'Message', 'seahivez-theme' ) . ': ' . (string) $customer['message'];
	}

	$lines[] = '';
	$lines[] = '--- ' . __( 'Booking', 'seahivez-theme' ) . ' ---';
	$lines[] = __( 'Package', 'seahivez-theme' ) . ': ' . (string) ( $package['title'] ?? '' );

	if ( ! empty( $package['duration'] ) ) {
		$lines[] = __( 'Duration', 'seahivez-theme' ) . ': ' . (string) $package['duration'];
	}

	if ( ! empty( $package['time_slot'] ) ) {
		$lines[] = __( 'Time slot', 'seahivez-theme' ) . ': ' . (string) $package['time_slot'];
	}

	$lines[] = '';
	$lines[] = __( 'Route', 'seahivez-theme' ) . ': ' . (string) ( $route['label'] ?? '' );

	if ( ! empty( $route['path'] ) ) {
		$lines[] = (string) $route['path'];
	}

	$lines[] = '';
	$lines[] = '--- ' . __( 'Extras', 'seahivez-theme' ) . ' ---';

	if ( ! empty( $extras_lines ) ) {
		foreach ( $extras_lines as $line ) {
			$lines[] = sprintf(
				'%s — %s',
				(string) ( $line['label'] ?? '' ),
				seahivez_format_checkout_amount( (int) ( $line['amount'] ?? 0 ) )
			);
		}
	} else {
		$lines[] = __( 'None selected', 'seahivez-theme' );
	}

	$lines[] = '';
	$lines[] = '--- ' . __( 'Food & drinks', 'seahivez-theme' ) . ' ---';

	if ( ! empty( $food_lines ) ) {
		foreach ( $food_lines as $line ) {
			$lines[] = sprintf(
				/* translators: 1: label, 2: quantity, 3: unit, 4: amount */
				__( '%1$s · %2$d %3$s — %4$s', 'seahivez-theme' ),
				(string) ( $line['label'] ?? '' ),
				(int) ( $line['qty'] ?? 0 ),
				(string) ( $line['unit'] ?? '' ),
				seahivez_format_checkout_amount( (int) ( $line['amount'] ?? 0 ) )
			);
		}
	} else {
		$lines[] = __( 'None selected', 'seahivez-theme' );
	}

	$lines[] = '';
	$lines[] = '--- ' . __( 'Price', 'seahivez-theme' ) . ' ---';

	foreach ( $price_lines as $line ) {
		$lines[] = sprintf(
			'%s — %s',
			(string) ( $line['label'] ?? '' ),
			seahivez_format_checkout_amount( (int) ( $line['amount'] ?? 0 ) )
		);
	}

	$lines[] = '';
	$lines[] = __( 'TOTAL', 'seahivez-theme' ) . ': ' . seahivez_format_checkout_amount( (int) ( $booking['charter_total'] ?? 0 ) );
	$lines[] = __( 'Refundable security deposit (paid separately at the port)', 'seahivez-theme' ) . ': ' . seahivez_format_checkout_amount( (int) ( $booking['deposit'] ?? seahivez_get_charter_security_deposit() ) );

	return implode( "\n", $lines );
}

/**
 * Send booking request notification email.
 *
 * @param array<string, mixed> $customer Customer data.
 * @param array<string, mixed> $booking  Booking data.
 * @param int                  $post_id  Saved request ID.
 */
function seahivez_send_booking_request_email( $customer, $booking, $post_id ) {
	$admin_email = seahivez_get_booking_notification_email();

	if ( ! is_email( $admin_email ) ) {
		$admin_email = get_option( 'admin_email' );
	}

	if ( $post_id ) {
		$reference = (string) get_post_meta( (int) $post_id, '_seahivez_booking_reference', true );

		if ( $reference && empty( $customer['reference'] ) ) {
			$customer['reference'] = $reference;
		}
	}

	$subject = sprintf(
		/* translators: 1: package title, 2: customer name */
		__( 'Charter booking request — %1$s — %2$s', 'seahivez-theme' ),
		(string) ( $booking['package']['title'] ?? get_bloginfo( 'name' ) ),
		(string) ( $customer['name'] ?? '' )
	);

	$body = seahivez_format_booking_email_body( $customer, $booking );

	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

	if ( ! empty( $customer['email'] ) && is_email( $customer['email'] ) ) {
		$headers[] = 'Reply-To: ' . sanitize_email( (string) $customer['email'] );
	}

	return seahivez_send_theme_mail( $admin_email, $subject, $body, $headers, (int) $post_id );
}

/**
 * Future payment hook placeholder.
 *
 * @param array<string, mixed> $customer Customer data.
 * @param array<string, mixed> $booking  Booking data.
 * @param string               $method   Payment method slug.
 * @return void
 */
function seahivez_process_checkout_payment( $customer, $booking, $method = '' ) {
	do_action( 'seahivez_process_checkout_payment', $customer, $booking, $method );
}

/**
 * Whether the current request targets the checkout URL path.
 *
 * @return bool
 */
function seahivez_is_checkout_request_path() {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$request_path = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
	$checkout_path = trim( (string) wp_parse_url( seahivez_get_checkout_url(), PHP_URL_PATH ), '/' );

	return '' !== $request_path && $request_path === $checkout_path;
}

/**
 * Handle checkout prepare/submit actions.
 */
function seahivez_handle_checkout_actions() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}

	$action = isset( $_POST['seahivez_checkout_action'] ) ? sanitize_key( wp_unslash( $_POST['seahivez_checkout_action'] ) ) : '';

	if ( 'prepare' !== $action && ( ! seahivez_is_checkout_page() && ! seahivez_is_checkout_request_path() ) ) {
		return;
	}

	if ( 'submit' === $action && ! seahivez_is_checkout_page() && ! seahivez_is_checkout_request_path() ) {
		return;
	}

	if ( 'prepare' === $action ) {
		if ( ! isset( $_POST['seahivez_checkout_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['seahivez_checkout_nonce'] ) ), 'seahivez_checkout_prepare' ) ) {
			wp_safe_redirect( add_query_arg( 'checkout_error', 'prepare', seahivez_get_checkout_url() ) );
			exit;
		}

		$selection = seahivez_sanitize_checkout_selection( wp_unslash( $_POST ) );
		$booking   = $selection ? seahivez_calculate_charter_booking( $selection ) : null;

		if ( empty( $booking ) ) {
			wp_safe_redirect( add_query_arg( 'checkout_error', 'invalid', seahivez_get_checkout_url() ) );
			exit;
		}

		$token = seahivez_store_checkout_session( $booking );

		wp_safe_redirect(
			add_query_arg(
				'prepared',
				$token,
				seahivez_get_checkout_url()
			)
		);
		exit;
	}

	if ( 'submit' === $action ) {
		if ( ! isset( $_POST['seahivez_checkout_submit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['seahivez_checkout_submit_nonce'] ) ), 'seahivez_checkout_submit' ) ) {
			return;
		}

		$booking = seahivez_get_checkout_session();

		if ( empty( $booking ) ) {
			wp_safe_redirect( add_query_arg( 'checkout_error', 'expired', seahivez_get_checkout_url() ) );
			exit;
		}

		$booking = seahivez_recalculate_checkout_booking( $booking );

		if ( empty( $booking ) ) {
			wp_safe_redirect( add_query_arg( 'checkout_error', 'invalid', seahivez_get_checkout_url() ) );
			exit;
		}

		$package_key = seahivez_get_checkout_booking_package_key( $booking );
		$slot_id     = seahivez_normalize_booking_slot_id( wp_unslash( $_POST['customer_slot'] ?? $_POST['customer_time_slot'] ?? '' ) );
		$slot        = seahivez_get_charter_slot( $slot_id );
		$date        = seahivez_sanitize_charter_date( wp_unslash( $_POST['customer_date'] ?? '' ) );
		$max_guests  = seahivez_get_yacht_max_guests();

		$customer = array(
			'name'           => sanitize_text_field( wp_unslash( $_POST['customer_name'] ?? '' ) ),
			'email'          => sanitize_email( wp_unslash( $_POST['customer_email'] ?? '' ) ),
			'phone'          => seahivez_sanitize_international_phone( wp_unslash( $_POST['customer_phone'] ?? '' ) ),
			'date'           => $date,
			'guests'         => min( $max_guests, max( 1, (int) ( $_POST['customer_guests'] ?? 1 ) ) ),
			'message'        => sanitize_textarea_field( wp_unslash( $_POST['customer_message'] ?? '' ) ),
			'slot'           => $slot_id,
			'time_slot'      => (string) ( $slot['form_value'] ?? '' ),
			'preferred_time' => $slot ? seahivez_format_slot_time_label( $slot ) : '',
			'start_time'     => (string) ( $slot['start'] ?? '' ),
			'end_time'       => (string) ( $slot['end'] ?? '' ),
		);

		$errors = array();
		$token  = (string) ( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ?? '' );

		if ( '' === $customer['name'] ) {
			$errors[] = 'name';
		}

		if ( '' === $customer['email'] || ! is_email( $customer['email'] ) ) {
			$errors[] = 'email';
		}

		if ( '' === $customer['phone'] ) {
			$errors[] = 'phone';
		}

		$consent_given = ! empty( $_POST['customer_consent'] );

		if ( ! $consent_given ) {
			$errors[] = 'consent';
		}

		if ( '' === $date ) {
			$errors[] = 'date';
		}

		if ( '' === $slot_id || empty( $slot ) || ! seahivez_slot_belongs_to_package( $package_key, $slot_id ) ) {
			$errors[] = 'time_slot';
			seahivez_log_booking_error(
				'Invalid slot on checkout submit.',
				array(
					'package' => $package_key,
					'slot'    => $slot_id,
				)
			);
		}

		if ( ! empty( $errors ) ) {
			$customer['consent'] = $consent_given;
			set_transient( 'seahivez_checkout_form_errors_' . md5( $token ), $errors, 5 * MINUTE_IN_SECONDS );
			set_transient( 'seahivez_checkout_form_state_' . md5( $token ), $customer, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( seahivez_get_checkout_url() );
			exit;
		}

		$created = seahivez_with_booking_date_lock(
			$date,
			static function () use ( $date, $package_key, $slot_id, $customer, $booking, $slot ) {
				$available = seahivez_assert_slot_available( $date, $package_key, $slot_id );

				if ( is_wp_error( $available ) ) {
					return $available;
				}

				return seahivez_create_booking_with_calendar( $customer, $booking, $slot );
			}
		);

		if ( is_wp_error( $created ) ) {
			$code = $created->get_error_code();
			set_transient( 'seahivez_checkout_form_state_' . md5( $token ), $customer, 5 * MINUTE_IN_SECONDS );

			if ( 'unavailable' === $code ) {
				wp_safe_redirect( add_query_arg( 'checkout_error', 'unavailable', seahivez_get_checkout_url() ) );
				exit;
			}

			if ( 'invalid_slot' === $code || 'invalid_package' === $code ) {
				wp_safe_redirect( add_query_arg( 'checkout_error', 'invalid_slot', seahivez_get_checkout_url() ) );
				exit;
			}

			if ( 'invalid_date' === $code ) {
				wp_safe_redirect( add_query_arg( 'checkout_error', 'invalid_date', seahivez_get_checkout_url() ) );
				exit;
			}

			if ( 'booking_save' === $code ) {
				wp_safe_redirect( add_query_arg( 'checkout_error', 'save', seahivez_get_checkout_url() ) );
				exit;
			}

			wp_safe_redirect( add_query_arg( 'checkout_error', 'availability', seahivez_get_checkout_url() ) );
			exit;
		}

		$customer['reference'] = (string) ( $created['reference'] ?? '' );

		seahivez_process_checkout_payment( $customer, $booking, '' );

		$confirm_token = seahivez_store_checkout_confirmation(
			array(
				'customer'              => $customer,
				'booking'               => $booking,
				'post_id'               => (int) ( $created['post_id'] ?? 0 ),
				'reference'             => (string) ( $created['reference'] ?? '' ),
				'calendar_sync_status'  => (string) ( $created['calendar_sync_status'] ?? '' ),
				'booking_status'        => (string) ( $created['booking_status'] ?? 'pending' ),
				'customer_email_status' => (string) ( $created['customer_email_status'] ?? 'pending' ),
				'customer_email_sent'   => ! empty( $created['customer_email_sent'] ),
			)
		);

		seahivez_clear_checkout_session();

		wp_safe_redirect(
			add_query_arg(
				array(
					'confirmed' => $confirm_token,
				),
				seahivez_get_checkout_url()
			)
		);
		exit;
	}
}
add_action( 'template_redirect', 'seahivez_handle_checkout_actions', 5 );

/**
 * Prevent checkout pages from being cached with stale booking data.
 */
function seahivez_prevent_checkout_cache() {
	if ( ! seahivez_is_checkout_page() ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	do_action( 'litespeed_control_set_nocache', 'seahivez-checkout' );
	nocache_headers();
}
add_action( 'template_redirect', 'seahivez_prevent_checkout_cache', 0 );

/**
 * Checkout view model for templates.
 *
 * @return array<string, mixed>
 */
function seahivez_get_checkout_view_data() {
	$confirm_token = isset( $_GET['confirmed'] ) ? sanitize_key( wp_unslash( $_GET['confirmed'] ) ) : '';

	if ( $confirm_token ) {
		$confirmation = seahivez_get_checkout_confirmation( $confirm_token );

		if ( $confirmation ) {
			return array(
				'mode'         => 'confirmed',
				'confirmation' => $confirmation,
			);
		}
	}

	$booking = seahivez_get_checkout_session();
	$errors  = array();
	$token   = isset( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ SEAHIVEZ_CHECKOUT_COOKIE ] ) ) : '';

	$form_state = array();

	if ( $token ) {
		$cached_errors = get_transient( 'seahivez_checkout_form_errors_' . md5( $token ) );

		if ( is_array( $cached_errors ) ) {
			$errors = $cached_errors;
			delete_transient( 'seahivez_checkout_form_errors_' . md5( $token ) );
		}

		$cached_state = get_transient( 'seahivez_checkout_form_state_' . md5( $token ) );

		if ( is_array( $cached_state ) ) {
			$form_state = $cached_state;
			delete_transient( 'seahivez_checkout_form_state_' . md5( $token ) );
		}
	}

	$package_key = seahivez_get_checkout_booking_package_key( is_array( $booking ) ? $booking : array() );

	return array(
		'mode'        => $booking ? 'checkout' : 'empty',
		'booking'     => $booking,
		'errors'      => $errors,
		'error'       => isset( $_GET['checkout_error'] ) ? sanitize_key( wp_unslash( $_GET['checkout_error'] ) ) : '',
		'form_state'  => $form_state,
		'package_key' => $package_key,
		'slots'       => $package_key ? seahivez_get_package_slot_ids( $package_key ) : array(),
		'min_date'    => seahivez_get_booking_today(),
	);
}

/**
 * Format euro amount for checkout templates.
 *
 * @param int $amount Amount.
 * @return string
 */
function seahivez_format_checkout_amount( $amount ) {
	return '€' . number_format_i18n( max( 0, (int) $amount ) );
}
