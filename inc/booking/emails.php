<?php
/**
 * Customer booking confirmation emails.
 *
 * @package seahivez-theme
 */

/**
 * Whether the booking is eligible for a customer confirmation email.
 *
 * Requires a saved WordPress booking, a successful Google Calendar event,
 * and a confirmed/accepted status in the current checkout flow.
 *
 * @param int $post_id Booking ID.
 * @return bool
 */
function seahivez_booking_can_send_customer_confirmation( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 || 'seahivez_booking' !== get_post_type( $post_id ) ) {
		return false;
	}

	$email = sanitize_email( (string) get_post_meta( $post_id, '_seahivez_customer_email', true ) );
	$sync  = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_calendar_sync_status', true ) );
	$event = (string) get_post_meta( $post_id, '_seahivez_google_event_id', true );
	$status = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_booking_status', true ) );

	if ( '' === $status ) {
		$status = 'pending';
	}

	if ( ! is_email( $email ) ) {
		return false;
	}

	if ( 'synced' !== $sync || '' === $event ) {
		return false;
	}

	if ( 'cancelled' === $status ) {
		return false;
	}

	return in_array( $status, array( 'confirmed', 'pending' ), true );
}

/**
 * Human label for customer email status.
 *
 * @param string $status pending|sent|failed.
 * @return string
 */
function seahivez_get_customer_email_status_label( $status ) {
	$labels = array(
		'sent'    => __( 'Sent', 'seahivez-theme' ),
		'failed'  => __( 'Failed', 'seahivez-theme' ),
		'pending' => __( 'Pending', 'seahivez-theme' ),
	);

	$status = sanitize_key( $status );

	return $labels[ $status ] ?? $labels['pending'];
}

/**
 * Local mail transport snapshot. Never includes passwords.
 *
 * @return array<string, mixed>
 */
function seahivez_get_mail_transport_status() {
	$config = seahivez_get_mail_config();
	$smtp   = seahivez_is_smtp_configured();

	return array(
		'smtp_configured' => $smtp,
		'smtp_host'       => $smtp ? (string) $config['smtp_host'] : '',
		'smtp_port'       => $smtp ? (int) $config['smtp_port'] : 0,
		'from_email'      => is_email( $config['from_email'] ) ? $config['from_email'] : '',
		'from_name'       => (string) $config['from_name'],
		'note'            => $smtp
			? __( 'SMTP is configured. wp_mail() true means PHPMailer accepted the message; inbox delivery still depends on the SMTP provider.', 'seahivez-theme' )
			: __( 'SMTP is not configured. wp_mail() may return true on OSPanel without delivering a real email.', 'seahivez-theme' ),
	);
}

/**
 * Format a charter date for customer emails.
 *
 * @param string $date Y-m-d.
 * @return string
 */
function seahivez_format_booking_email_date( $date ) {
	$date = (string) $date;

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return $date;
	}

	$timestamp = strtotime( $date . ' 12:00:00' );

	return $timestamp ? wp_date( 'j F Y', $timestamp ) : $date;
}

/**
 * Confirmation payload from a Booking Request.
 *
 * @param int $post_id Booking ID.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_get_customer_confirmation_payload_from_booking( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 || 'seahivez_booking' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'not_found', __( 'Booking request was not found.', 'seahivez-theme' ) );
	}

	$extras = get_post_meta( $post_id, '_seahivez_extras', true );
	$labels = array();

	if ( is_array( $extras ) ) {
		foreach ( $extras as $extra ) {
			$label = trim( (string) ( $extra['label'] ?? '' ) );

			if ( '' !== $label ) {
				$labels[] = $label;
			}
		}
	}

	$start = (string) get_post_meta( $post_id, '_seahivez_start_time', true );
	$end   = (string) get_post_meta( $post_id, '_seahivez_end_time', true );
	$route = (string) get_post_meta( $post_id, '_seahivez_route_path', true );

	if ( '' === $route ) {
		$route = (string) get_post_meta( $post_id, '_seahivez_route_label', true );
	}

	return array(
		'to'               => sanitize_email( (string) get_post_meta( $post_id, '_seahivez_customer_email', true ) ),
		'is_test'          => '1' === (string) get_post_meta( $post_id, '_seahivez_is_test', true ),
		'booking_reference'=> (string) get_post_meta( $post_id, '_seahivez_booking_reference', true ),
		'package_name'     => (string) get_post_meta( $post_id, '_seahivez_package', true ),
		'charter_date'     => (string) get_post_meta( $post_id, '_seahivez_charter_date', true ),
		'start_time'       => $start,
		'end_time'         => $end,
		'guests'           => (int) get_post_meta( $post_id, '_seahivez_guests', true ),
		'route'            => $route,
		'extras'           => $labels,
		'food_quantity'    => (int) get_post_meta( $post_id, '_seahivez_food_qty', true ),
		'drinks_quantity'  => (int) get_post_meta( $post_id, '_seahivez_drinks_qty', true ),
		'children_quantity'=> (int) get_post_meta( $post_id, '_seahivez_children_qty', true ),
		'base_price'       => (int) get_post_meta( $post_id, '_seahivez_base_price', true ),
		'route_surcharge'  => (int) get_post_meta( $post_id, '_seahivez_route_surcharge', true ),
		'extras_total'     => (int) get_post_meta( $post_id, '_seahivez_extras_total', true ),
		'food_drinks_total'=> (int) get_post_meta( $post_id, '_seahivez_food_drinks_total', true ),
		'charter_total'    => (int) get_post_meta( $post_id, '_seahivez_charter_total', true ),
		'deposit'          => (int) get_post_meta( $post_id, '_seahivez_deposit', true ),
	);
}

/**
 * Test confirmation payload. Does not create a booking or calendar event.
 *
 * @param string $to Recipient.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_get_test_customer_confirmation_payload( $to ) {
	$to = sanitize_email( $to );

	if ( ! is_email( $to ) ) {
		return new WP_Error( 'invalid_email', __( 'Please enter a valid test email address.', 'seahivez-theme' ) );
	}

	$date = function_exists( 'seahivez_calendar_test_future_date' )
		? seahivez_calendar_test_future_date( 1 )
		: gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );

	return array(
		'to'                => $to,
		'is_test'           => true,
		'booking_reference' => 'TEST-EMAIL-001',
		'package_name'      => 'Half Day Charter',
		'charter_date'      => $date,
		'start_time'        => '15:00',
		'end_time'          => '19:00',
		'guests'            => 4,
		'route'             => "S'Arenal → Cala de Reina → Cala Vela → Es Rocal → S'Arenal",
		'extras'            => array(),
		'food_quantity'     => 0,
		'drinks_quantity'   => 0,
		'children_quantity' => 0,
		'base_price'        => 1500,
		'route_surcharge'   => 0,
		'extras_total'      => 0,
		'food_drinks_total' => 0,
		'charter_total'     => 1500,
		'deposit'           => seahivez_get_charter_security_deposit(),
	);
}

/**
 * One HTML table row.
 *
 * @param string $label Label.
 * @param string $value Value (already escaped).
 * @return string
 */
function seahivez_booking_email_row_html( $label, $value ) {
	return '<tr>'
		. '<td style="padding:8px 0;color:#5C6570;font-size:14px;width:42%;vertical-align:top;">' . esc_html( $label ) . '</td>'
		. '<td style="padding:8px 0;color:#0B1F3A;font-size:14px;font-weight:600;vertical-align:top;">' . $value . '</td>'
		. '</tr>';
}

/**
 * HTML confirmation email. Table layout, inline styles, no JS or webfonts.
 *
 * @param array<string, mixed> $payload Payload.
 * @return string
 */
function seahivez_render_customer_confirmation_email_html( $payload ) {
	$navy   = '#0B1F3A';
	$sand   = '#C7A46A';
	$bg     = '#FAFAF8';
	$white  = '#FFFFFF';
	$muted  = '#5C6570';
	$port   = function_exists( 'seahivez_get_port_location' ) ? seahivez_get_port_location() : array();
	$contact = function_exists( 'seahivez_get_social_contact_data' ) ? seahivez_get_social_contact_data() : array();
	$extras  = ! empty( $payload['extras'] ) && is_array( $payload['extras'] ) ? $payload['extras'] : array();
	$extras_text = $extras ? implode( ', ', array_map( 'strval', $extras ) ) : __( 'None', 'seahivez-theme' );
	$time        = trim( (string) ( $payload['start_time'] ?? '' ) . '–' . (string) ( $payload['end_time'] ?? '' ), '–' );
	$deposit     = (int) ( $payload['deposit'] ?? seahivez_get_charter_security_deposit() );
	$is_test     = ! empty( $payload['is_test'] );

	$meeting_bits = array_filter(
		array(
			(string) ( $port['label'] ?? '' ),
			(string) ( $port['place'] ?? '' ),
		)
	);
	$maps_url = (string) ( $port['maps_url'] ?? '' );
	$phone    = (string) ( $contact['phone'] ?? '' );
	$email    = (string) ( $contact['email'] ?? '' );

	$meeting_html = esc_html( implode( ', ', $meeting_bits ) );

	if ( $maps_url ) {
		$meeting_html .= '<br><a href="' . esc_url( $maps_url ) . '" style="color:' . $navy . ';text-decoration:underline;">'
			. esc_html__( 'Open in Google Maps', 'seahivez-theme' )
			. '</a>';
	}

	$contact_bits = array();

	if ( '' !== $phone && '+34 000 000 000' !== $phone ) {
		$contact_bits[] = esc_html( $phone );
	}

	if ( $email && is_email( $email ) ) {
		$contact_bits[] = '<a href="mailto:' . esc_attr( $email ) . '" style="color:' . $navy . ';text-decoration:underline;">' . esc_html( $email ) . '</a>';
	}

	ob_start();
	?>
	<!DOCTYPE html>
	<html lang="en">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<title><?php echo esc_html__( 'SeaHivez Charter Booking Request', 'seahivez-theme' ); ?></title>
	</head>
	<body style="margin:0;padding:0;background:<?php echo esc_attr( $bg ); ?>;color:<?php echo esc_attr( $navy ); ?>;font-family:Arial,Helvetica,sans-serif;line-height:1.5;">
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:<?php echo esc_attr( $bg ); ?>;padding:24px 12px;">
			<tr>
				<td align="center">
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:<?php echo esc_attr( $white ); ?>;border:1px solid #E8E0D4;">
						<tr>
							<td style="background:<?php echo esc_attr( $navy ); ?>;padding:28px 28px 22px;color:#FFFFFF;">
								<div style="font-size:13px;letter-spacing:0.16em;text-transform:uppercase;color:<?php echo esc_attr( $sand ); ?>;">SeaHivez</div>
								<div style="font-size:26px;font-weight:700;margin-top:8px;"><?php echo esc_html__( 'Request sent', 'seahivez-theme' ); ?></div>
							</td>
						</tr>
						<tr>
							<td style="height:4px;background:<?php echo esc_attr( $sand ); ?>;font-size:0;line-height:0;">&nbsp;</td>
						</tr>
						<tr>
							<td style="padding:28px;">
								<?php if ( $is_test ) : ?>
									<div style="margin:0 0 20px;padding:10px 12px;background:#F5F1EA;border:1px solid #E8E0D4;color:<?php echo esc_attr( $navy ); ?>;font-size:13px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">
										<?php echo esc_html__( 'TEST BOOKING', 'seahivez-theme' ); ?>
									</div>
								<?php endif; ?>
								<p style="margin:0 0 20px;font-size:16px;color:<?php echo esc_attr( $navy ); ?>;">
									<?php echo esc_html__( 'Thank you. Your booking request has been sent for confirmation. Payment is made on site at the port.', 'seahivez-theme' ); ?>
								</p>
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
									<?php
									echo seahivez_booking_email_row_html( __( 'Booking reference', 'seahivez-theme' ), esc_html( (string) ( $payload['booking_reference'] ?? '' ) ) );
									echo seahivez_booking_email_row_html( __( 'Package', 'seahivez-theme' ), esc_html( (string) ( $payload['package_name'] ?? '' ) ) );
									echo seahivez_booking_email_row_html( __( 'Date', 'seahivez-theme' ), esc_html( seahivez_format_booking_email_date( (string) ( $payload['charter_date'] ?? '' ) ) ) );
									echo seahivez_booking_email_row_html( __( 'Time', 'seahivez-theme' ), esc_html( $time ) );
									echo seahivez_booking_email_row_html( __( 'Guests', 'seahivez-theme' ), esc_html( (string) max( 1, (int) ( $payload['guests'] ?? 1 ) ) ) );
									echo seahivez_booking_email_row_html( __( 'Route', 'seahivez-theme' ), esc_html( (string) ( $payload['route'] ?? '' ) ) );
									echo seahivez_booking_email_row_html( __( 'Selected extras', 'seahivez-theme' ), esc_html( $extras_text ) );
									echo seahivez_booking_email_row_html( __( 'Food', 'seahivez-theme' ), esc_html( (string) (int) ( $payload['food_quantity'] ?? 0 ) ) );
									echo seahivez_booking_email_row_html( __( 'Drinks', 'seahivez-theme' ), esc_html( (string) (int) ( $payload['drinks_quantity'] ?? 0 ) ) );
									echo seahivez_booking_email_row_html( __( "Children's drinks", 'seahivez-theme' ), esc_html( (string) (int) ( $payload['children_quantity'] ?? 0 ) ) );
									?>
								</table>
								<div style="margin:28px 0 12px;font-size:13px;letter-spacing:0.12em;text-transform:uppercase;color:<?php echo esc_attr( $sand ); ?>;font-weight:700;">
									<?php echo esc_html__( 'Price summary', 'seahivez-theme' ); ?>
								</div>
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
									<?php
									echo seahivez_booking_email_row_html( __( 'Charter', 'seahivez-theme' ), esc_html( seahivez_format_checkout_amount( (int) ( $payload['base_price'] ?? 0 ) ) ) );
									echo seahivez_booking_email_row_html( __( 'Route surcharge', 'seahivez-theme' ), esc_html( seahivez_format_checkout_amount( (int) ( $payload['route_surcharge'] ?? 0 ) ) ) );
									echo seahivez_booking_email_row_html( __( 'Extras', 'seahivez-theme' ), esc_html( seahivez_format_checkout_amount( (int) ( $payload['extras_total'] ?? 0 ) ) ) );
									echo seahivez_booking_email_row_html( __( 'Food & drinks', 'seahivez-theme' ), esc_html( seahivez_format_checkout_amount( (int) ( $payload['food_drinks_total'] ?? 0 ) ) ) );
									?>
									<tr>
										<td style="padding:12px 0 8px;color:<?php echo esc_attr( $navy ); ?>;font-size:15px;font-weight:700;border-top:1px solid #E8E0D4;"><?php echo esc_html__( 'Total', 'seahivez-theme' ); ?></td>
										<td style="padding:12px 0 8px;color:<?php echo esc_attr( $navy ); ?>;font-size:15px;font-weight:700;border-top:1px solid #E8E0D4;"><?php echo esc_html( seahivez_format_checkout_amount( (int) ( $payload['charter_total'] ?? 0 ) ) ); ?></td>
									</tr>
									<?php echo seahivez_booking_email_row_html( __( 'Refundable deposit', 'seahivez-theme' ), esc_html( seahivez_format_checkout_amount( $deposit ) ) ); ?>
								</table>
								<p style="margin:8px 0 0;font-size:13px;color:<?php echo esc_attr( $muted ); ?>;">
									<?php echo esc_html__( 'The refundable deposit is paid separately at the port.', 'seahivez-theme' ); ?>
								</p>
								<div style="margin:28px 0 12px;font-size:13px;letter-spacing:0.12em;text-transform:uppercase;color:<?php echo esc_attr( $sand ); ?>;font-weight:700;">
									<?php echo esc_html__( 'Meeting / contact', 'seahivez-theme' ); ?>
								</div>
								<p style="margin:0 0 12px;font-size:14px;color:<?php echo esc_attr( $navy ); ?>;">
									<?php echo $meeting_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_html/esc_url. ?>
								</p>
								<?php if ( $contact_bits ) : ?>
									<p style="margin:0 0 12px;font-size:14px;color:<?php echo esc_attr( $navy ); ?>;">
										<?php echo implode( ' · ', $contact_bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</p>
								<?php endif; ?>
								<p style="margin:0;font-size:14px;color:<?php echo esc_attr( $muted ); ?>;">
									<?php echo esc_html__( 'If you have any questions about your booking, please reply to this email or contact us using the contact details on the website.', 'seahivez-theme' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</td>
			</tr>
		</table>
	</body>
	</html>
	<?php

	return (string) ob_get_clean();
}

/**
 * Send HTML mail and return transport details. Never logs secrets.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $html    HTML body.
 * @param int    $post_id Optional booking ID.
 * @return array{sent: bool, smtp_configured: bool, delivery_confirmed: bool}
 */
function seahivez_send_customer_html_mail( $to, $subject, $html, $post_id = 0 ) {
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$sent    = seahivez_send_theme_mail( $to, $subject, $html, $headers, (int) $post_id );
	$smtp    = seahivez_is_smtp_configured();

	return array(
		'sent'               => (bool) $sent,
		'smtp_configured'    => $smtp,
		'delivery_confirmed' => (bool) $sent && $smtp,
	);
}

/**
 * Persist customer email send metadata.
 *
 * @param int    $post_id Booking ID.
 * @param string $status  pending|sent|failed.
 */
function seahivez_store_customer_email_status( $post_id, $status ) {
	$post_id = (int) $post_id;
	$status  = sanitize_key( $status );

	if ( $post_id <= 0 ) {
		return;
	}

	if ( ! in_array( $status, array( 'pending', 'sent', 'failed' ), true ) ) {
		$status = 'pending';
	}

	update_post_meta( $post_id, '_seahivez_customer_email_status', $status );

	if ( 'sent' === $status ) {
		$now = new DateTimeImmutable( 'now', seahivez_get_booking_datetimezone() );
		update_post_meta( $post_id, '_seahivez_customer_email_sent_at', $now->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $post_id, '_seahivez_customer_email_error', '' );
	}
}

/**
 * Send the customer confirmation for an existing Booking Request.
 *
 * Does not create a Google Calendar event or duplicate the booking.
 *
 * @param int $post_id Booking ID.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_send_customer_booking_confirmation( $post_id ) {
	$post_id = (int) $post_id;

	if ( ! seahivez_booking_can_send_customer_confirmation( $post_id ) ) {
		seahivez_log_booking_error(
			'Customer confirmation email skipped.',
			array(
				'booking_id' => $post_id,
				'reason'     => 'not_eligible',
			)
		);

		return new WP_Error( 'not_eligible', __( 'This booking is not eligible for a confirmation email.', 'seahivez-theme' ) );
	}

	$payload = seahivez_get_customer_confirmation_payload_from_booking( $post_id );

	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	$result = seahivez_dispatch_customer_confirmation_payload( $payload, $post_id );

	if ( empty( $result['sent'] ) ) {
		seahivez_store_customer_email_status( $post_id, 'failed' );
		update_post_meta( $post_id, '_seahivez_customer_email_error', 'wp_mail_failed' );
		seahivez_log_booking_error(
			'Customer confirmation email failed.',
			array(
				'booking_id' => $post_id,
				'reference'  => (string) ( $payload['booking_reference'] ?? '' ),
			)
		);

		return $result;
	}

	seahivez_store_customer_email_status( $post_id, 'sent' );
	seahivez_log_booking_info(
		'Customer confirmation email sent.',
		array(
			'booking_id'          => $post_id,
			'reference'           => (string) ( $payload['booking_reference'] ?? '' ),
			'wp_mail'             => '1',
			'smtp_configured'     => ! empty( $result['smtp_configured'] ) ? '1' : '0',
			'delivery_confirmed'  => ! empty( $result['delivery_confirmed'] ) ? '1' : '0',
		),
		true
	);

	return $result;
}

/**
 * Send a confirmation from a payload (production or test).
 *
 * @param array<string, mixed> $payload Payload.
 * @param int                  $post_id Optional booking ID.
 * @return array<string, mixed>
 */
function seahivez_dispatch_customer_confirmation_payload( $payload, $post_id = 0 ) {
	$to      = sanitize_email( (string) ( $payload['to'] ?? '' ) );
	$subject = ! empty( $payload['is_test'] )
		? __( 'TEST: Your SeaHivez booking request has been sent', 'seahivez-theme' )
		: __( 'Your SeaHivez booking request has been sent', 'seahivez-theme' );
	$html    = seahivez_render_customer_confirmation_email_html( $payload );
	$result  = seahivez_send_customer_html_mail( $to, $subject, $html, (int) $post_id );

	$result['to']      = $to;
	$result['subject'] = $subject;

	return $result;
}

/**
 * Send the Calendar Test confirmation email.
 *
 * @param string $to Recipient.
 * @return array<string, mixed>|WP_Error
 */
function seahivez_send_test_customer_confirmation_email( $to ) {
	$payload = seahivez_get_test_customer_confirmation_payload( $to );

	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	return seahivez_dispatch_customer_confirmation_payload( $payload, 0 );
}
