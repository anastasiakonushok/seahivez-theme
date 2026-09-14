<?php
/**
 * Booking Requests admin list and edit screens.
 *
 * @package seahivez-theme
 */

/**
 * Hide "Add New" for system-generated booking requests.
 */
function seahivez_hide_booking_add_new() {
	remove_submenu_page( 'edit.php?post_type=seahivez_booking', 'post-new.php?post_type=seahivez_booking' );
}
add_action( 'admin_menu', 'seahivez_hide_booking_add_new', 999 );

/**
 * Redirect attempts to create a booking request from wp-admin.
 */
function seahivez_block_manual_booking_create() {
	global $pagenow;

	if ( 'post-new.php' !== $pagenow ) {
		return;
	}

	$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';

	if ( 'seahivez_booking' === $post_type ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=seahivez_booking' ) );
		exit;
	}
}
add_action( 'admin_init', 'seahivez_block_manual_booking_create' );

/**
 * Replace default list columns.
 *
 * @param array<string, string> $columns Columns.
 * @return array<string, string>
 */
function seahivez_booking_admin_columns( $columns ) {
	return array(
		'cb'         => $columns['cb'] ?? '<input type="checkbox" />',
		'reference'  => __( 'Reference', 'seahivez-theme' ),
		'charter'    => __( 'Charter Date', 'seahivez-theme' ),
		'time'       => __( 'Time', 'seahivez-theme' ),
		'package'    => __( 'Package', 'seahivez-theme' ),
		'customer'   => __( 'Customer', 'seahivez-theme' ),
		'guests'     => __( 'Guests', 'seahivez-theme' ),
		'total'      => __( 'Total', 'seahivez-theme' ),
		'status'     => __( 'Booking Status', 'seahivez-theme' ),
		'calendar'   => __( 'Calendar Sync', 'seahivez-theme' ),
		'email'      => __( 'Customer Email', 'seahivez-theme' ),
	);
}
add_filter( 'manage_seahivez_booking_posts_columns', 'seahivez_booking_admin_columns' );

/**
 * Primary list column for row actions.
 *
 * @param string $default Default column.
 * @param string $screen  Screen id.
 * @return string
 */
function seahivez_booking_primary_column( $default, $screen ) {
	if ( 'edit-seahivez_booking' === $screen ) {
		return 'reference';
	}

	return $default;
}
add_filter( 'list_table_primary_column', 'seahivez_booking_primary_column', 10, 2 );

/**
 * Render custom list columns.
 *
 * @param string $column  Column id.
 * @param int    $post_id Post ID.
 */
function seahivez_booking_admin_column_content( $column, $post_id ) {
	switch ( $column ) {
		case 'reference':
			$reference = (string) get_post_meta( $post_id, '_seahivez_booking_reference', true );
			$label     = $reference ? $reference : get_the_title( $post_id );
			$edit      = get_edit_post_link( $post_id );

			if ( $edit ) {
				printf(
					'<strong><a class="row-title" href="%1$s">%2$s</a></strong>',
					esc_url( $edit ),
					esc_html( $label )
				);
			} else {
				echo '<strong>' . esc_html( $label ) . '</strong>';
			}
			break;

		case 'charter':
			$date = (string) get_post_meta( $post_id, '_seahivez_charter_date', true );

			if ( $date ) {
				$timestamp = strtotime( $date . ' 12:00:00' );
				echo esc_html( $timestamp ? wp_date( 'j M Y', $timestamp ) : $date );
			} else {
				echo '—';
			}
			break;

		case 'time':
			$start = (string) get_post_meta( $post_id, '_seahivez_start_time', true );
			$end   = (string) get_post_meta( $post_id, '_seahivez_end_time', true );
			echo $start && $end ? esc_html( $start . '–' . $end ) : '—';
			break;

		case 'package':
			$key     = seahivez_normalize_booking_package_key( (string) get_post_meta( $post_id, '_seahivez_package_key', true ) );
			$labels  = array(
				'sunset'   => __( 'Sunset', 'seahivez-theme' ),
				'half-day' => __( 'Half Day', 'seahivez-theme' ),
				'full-day' => __( 'Full Day', 'seahivez-theme' ),
			);
			$package = (string) get_post_meta( $post_id, '_seahivez_package', true );
			echo esc_html( $labels[ $key ] ?? ( $package ? $package : '—' ) );
			break;

		case 'customer':
			$name = (string) get_post_meta( $post_id, '_seahivez_customer_name', true );
			echo $name ? esc_html( $name ) : '—';
			break;

		case 'guests':
			echo esc_html( (string) max( 0, (int) get_post_meta( $post_id, '_seahivez_guests', true ) ) );
			break;

		case 'total':
			echo esc_html( seahivez_format_checkout_amount( (int) get_post_meta( $post_id, '_seahivez_charter_total', true ) ) );
			break;

		case 'status':
			echo esc_html( seahivez_get_booking_status_label( (string) get_post_meta( $post_id, '_seahivez_booking_status', true ) ) );
			break;

		case 'calendar':
			$sync = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_calendar_sync_status', true ) );

			if ( 'synced' === $sync ) {
				echo '&check; ' . esc_html__( 'Google', 'seahivez-theme' );
			} elseif ( 'failed' === $sync ) {
				echo esc_html__( 'Failed', 'seahivez-theme' );
			} elseif ( 'pending' === $sync ) {
				echo esc_html__( 'Pending', 'seahivez-theme' );
			} else {
				echo '—';
			}
			break;

		case 'email':
			$email_status = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_customer_email_status', true ) );
			echo esc_html( seahivez_get_customer_email_status_label( $email_status ) );
			$sent_at = (string) get_post_meta( $post_id, '_seahivez_customer_email_sent_at', true );
			if ( $sent_at ) {
				echo '<br><span class="description">' . esc_html( $sent_at ) . '</span>';
			}
			break;
	}
}
add_action( 'manage_seahivez_booking_posts_custom_column', 'seahivez_booking_admin_column_content', 10, 2 );

/**
 * Sortable admin columns.
 *
 * @param array<string, string> $columns Columns.
 * @return array<string, string>
 */
function seahivez_booking_sortable_columns( $columns ) {
	$columns['charter']   = 'charter_date';
	$columns['reference'] = 'reference';
	$columns['status']    = 'booking_status';
	$columns['total']     = 'charter_total';

	return $columns;
}
add_filter( 'manage_edit-seahivez_booking_sortable_columns', 'seahivez_booking_sortable_columns' );

/**
 * Order booking requests by charter date by default.
 *
 * @param WP_Query $query Query.
 */
function seahivez_booking_admin_orderby( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}

	if ( 'seahivez_booking' !== $query->get( 'post_type' ) ) {
		return;
	}

	$orderby = $query->get( 'orderby' );

	if ( ! $orderby || 'date' === $orderby ) {
		$query->set( 'meta_key', '_seahivez_charter_date' );
		$query->set( 'orderby', 'meta_value' );
		$query->set( 'meta_type', 'DATE' );

		if ( ! $query->get( 'order' ) ) {
			$query->set( 'order', 'DESC' );
		}

		return;
	}

	if ( 'charter_date' === $orderby ) {
		$query->set( 'meta_key', '_seahivez_charter_date' );
		$query->set( 'orderby', 'meta_value' );
		$query->set( 'meta_type', 'DATE' );
	} elseif ( 'reference' === $orderby ) {
		$query->set( 'meta_key', '_seahivez_booking_reference' );
		$query->set( 'orderby', 'meta_value' );
	} elseif ( 'booking_status' === $orderby ) {
		$query->set( 'meta_key', '_seahivez_booking_status' );
		$query->set( 'orderby', 'meta_value' );
	} elseif ( 'charter_total' === $orderby ) {
		$query->set( 'meta_key', '_seahivez_charter_total' );
		$query->set( 'orderby', 'meta_value_num' );
	}
}
add_action( 'pre_get_posts', 'seahivez_booking_admin_orderby' );

/**
 * Register booking meta boxes.
 */
function seahivez_booking_register_meta_boxes() {
	remove_meta_box( 'postcustom', 'seahivez_booking', 'normal' );
	remove_meta_box( 'slugdiv', 'seahivez_booking', 'normal' );

	add_meta_box(
		'seahivez_booking_customer',
		__( 'Customer', 'seahivez-theme' ),
		'seahivez_booking_render_customer_metabox',
		'seahivez_booking',
		'normal',
		'high'
	);

	add_meta_box(
		'seahivez_booking_charter',
		__( 'Charter', 'seahivez-theme' ),
		'seahivez_booking_render_charter_metabox',
		'seahivez_booking',
		'normal',
		'high'
	);

	add_meta_box(
		'seahivez_booking_extras',
		__( 'Extras', 'seahivez-theme' ),
		'seahivez_booking_render_extras_metabox',
		'seahivez_booking',
		'normal',
		'default'
	);

	add_meta_box(
		'seahivez_booking_price',
		__( 'Price breakdown', 'seahivez-theme' ),
		'seahivez_booking_render_price_metabox',
		'seahivez_booking',
		'normal',
		'default'
	);

	add_meta_box(
		'seahivez_booking_status',
		__( 'Booking status', 'seahivez-theme' ),
		'seahivez_booking_render_status_metabox',
		'seahivez_booking',
		'side',
		'high'
	);

	add_meta_box(
		'seahivez_booking_calendar',
		__( 'Google Calendar', 'seahivez-theme' ),
		'seahivez_booking_render_calendar_metabox',
		'seahivez_booking',
		'side',
		'default'
	);

	add_meta_box(
		'seahivez_booking_customer_email',
		__( 'Customer email', 'seahivez-theme' ),
		'seahivez_booking_render_customer_email_metabox',
		'seahivez_booking',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes_seahivez_booking', 'seahivez_booking_register_meta_boxes' );

/**
 * Read-only definition list helper.
 *
 * @param array<string, string> $rows Label => value.
 */
function seahivez_booking_admin_definition_list( $rows ) {
	echo '<table class="seahivez-booking-admin-table widefat striped"><tbody>';

	foreach ( $rows as $label => $value ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	echo '</tbody></table>';
}

/**
 * Customer meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_customer_metabox( $post ) {
	seahivez_booking_admin_definition_list(
		array(
			__( 'Name', 'seahivez-theme' )  => (string) get_post_meta( $post->ID, '_seahivez_customer_name', true ),
			__( 'Email', 'seahivez-theme' ) => (string) get_post_meta( $post->ID, '_seahivez_customer_email', true ),
			__( 'Phone', 'seahivez-theme' ) => (string) get_post_meta( $post->ID, '_seahivez_customer_phone', true ),
		)
	);

	$message = (string) get_post_meta( $post->ID, '_seahivez_customer_message', true );

	if ( $message ) {
		echo '<p><strong>' . esc_html__( 'Message', 'seahivez-theme' ) . '</strong></p>';
		echo '<p>' . nl2br( esc_html( $message ) ) . '</p>';
	}
}

/**
 * Charter meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_charter_metabox( $post ) {
	$date  = (string) get_post_meta( $post->ID, '_seahivez_charter_date', true );
	$start = (string) get_post_meta( $post->ID, '_seahivez_start_time', true );
	$end   = (string) get_post_meta( $post->ID, '_seahivez_end_time', true );
	$stamp = $date ? strtotime( $date . ' 12:00:00' ) : false;

	seahivez_booking_admin_definition_list(
		array(
			__( 'Reference', 'seahivez-theme' ) => (string) get_post_meta( $post->ID, '_seahivez_booking_reference', true ),
			__( 'Date', 'seahivez-theme' )      => $stamp ? wp_date( 'j F Y', $stamp ) : $date,
			__( 'Time', 'seahivez-theme' )      => $start && $end ? $start . '–' . $end : '—',
			__( 'Package', 'seahivez-theme' )   => (string) get_post_meta( $post->ID, '_seahivez_package', true ),
			__( 'Route', 'seahivez-theme' )     => (string) get_post_meta( $post->ID, '_seahivez_route_label', true ),
			__( 'Guests', 'seahivez-theme' )    => (string) (int) get_post_meta( $post->ID, '_seahivez_guests', true ),
		)
	);

	$path = (string) get_post_meta( $post->ID, '_seahivez_route_path', true );

	if ( $path ) {
		echo '<p class="description" style="margin-top:12px;">' . esc_html( $path ) . '</p>';
	}
}

/**
 * Extras meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_extras_metabox( $post ) {
	$extras = get_post_meta( $post->ID, '_seahivez_extras', true );
	$rows   = array();

	if ( is_array( $extras ) && ! empty( $extras ) ) {
		foreach ( $extras as $extra ) {
			$label = (string) ( $extra['label'] ?? '' );

			if ( '' !== $label ) {
				$rows[ $label ] = seahivez_format_checkout_amount( (int) ( $extra['amount'] ?? 0 ) );
			}
		}
	}

	if ( empty( $rows ) ) {
		$rows[ __( 'Selected extras', 'seahivez-theme' ) ] = __( 'None', 'seahivez-theme' );
	}

	$rows[ __( 'Food', 'seahivez-theme' ) ]     = (string) (int) get_post_meta( $post->ID, '_seahivez_food_qty', true );
	$rows[ __( 'Drinks', 'seahivez-theme' ) ]   = (string) (int) get_post_meta( $post->ID, '_seahivez_drinks_qty', true );
	$rows[ __( "Children's drinks", 'seahivez-theme' ) ] = (string) (int) get_post_meta( $post->ID, '_seahivez_children_qty', true );

	seahivez_booking_admin_definition_list( $rows );
}

/**
 * Price meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_price_metabox( $post ) {
	seahivez_booking_admin_definition_list(
		array(
			__( 'Base charter', 'seahivez-theme' )      => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_base_price', true ) ),
			__( 'Route', 'seahivez-theme' )             => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_route_surcharge', true ) ),
			__( 'Extras', 'seahivez-theme' )            => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_extras_total', true ) ),
			__( 'Food & drinks', 'seahivez-theme' )     => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_food_drinks_total', true ) ),
			__( 'Total', 'seahivez-theme' )             => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_charter_total', true ) ),
			__( 'Refundable deposit', 'seahivez-theme' ) => seahivez_format_checkout_amount( (int) get_post_meta( $post->ID, '_seahivez_deposit', true ) ),
		)
	);
}

/**
 * Status meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_status_metabox( $post ) {
	wp_nonce_field( 'seahivez_booking_admin', 'seahivez_booking_admin_nonce' );

	$current = sanitize_key( (string) get_post_meta( $post->ID, '_seahivez_booking_status', true ) );

	if ( '' === $current ) {
		$current = 'pending';
	}

	$statuses = array( 'pending', 'confirmed', 'cancelled' );

	echo '<p><label for="seahivez_booking_status"><strong>' . esc_html__( 'Status', 'seahivez-theme' ) . '</strong></label></p>';
	echo '<select name="seahivez_booking_status" id="seahivez_booking_status" class="widefat">';

	foreach ( $statuses as $status ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $status ),
			selected( $current, $status, false ),
			esc_html( seahivez_get_booking_status_label( $status ) )
		);
	}

	echo '</select>';

	$payment = (string) get_post_meta( $post->ID, '_seahivez_payment_status', true );
	$method  = (string) get_post_meta( $post->ID, '_seahivez_payment_method', true );

	echo '<p class="description" style="margin-top:12px;">';
	echo esc_html__( 'Payment status', 'seahivez-theme' ) . ': ' . esc_html( $payment ? $payment : __( 'unpaid', 'seahivez-theme' ) );
	echo '<br>';
	echo esc_html__( 'Payment method', 'seahivez-theme' ) . ': ' . esc_html( $method ? $method : '—' );
	echo '</p>';
}

/**
 * Google Calendar meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_calendar_metabox( $post ) {
	$sync     = sanitize_key( (string) get_post_meta( $post->ID, '_seahivez_calendar_sync_status', true ) );
	$event_id = (string) get_post_meta( $post->ID, '_seahivez_google_event_id', true );
	$link     = (string) get_post_meta( $post->ID, '_seahivez_google_html_link', true );
	$error    = (string) get_post_meta( $post->ID, '_seahivez_calendar_sync_error', true );

	echo '<p><strong>' . esc_html__( 'Sync status', 'seahivez-theme' ) . '</strong><br>';
	echo esc_html( seahivez_get_calendar_sync_status_label( $sync ) );
	echo '</p>';

	echo '<p><strong>' . esc_html__( 'Google event ID', 'seahivez-theme' ) . '</strong><br>';
	echo $event_id ? '<code>' . esc_html( $event_id ) . '</code>' : '—';
	echo '</p>';

	if ( $link ) {
		echo '<p><a class="button" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">';
		echo esc_html__( 'View in Google Calendar', 'seahivez-theme' );
		echo '</a></p>';
	}

	if ( $error ) {
		echo '<p class="description" style="color:#b32d2e;">' . esc_html( $error ) . '</p>';
	}
}

/**
 * Customer confirmation email meta box.
 *
 * @param WP_Post $post Post.
 */
function seahivez_booking_render_customer_email_metabox( $post ) {
	$status  = sanitize_key( (string) get_post_meta( $post->ID, '_seahivez_customer_email_status', true ) );
	$sent_at = (string) get_post_meta( $post->ID, '_seahivez_customer_email_sent_at', true );
	$to      = sanitize_email( (string) get_post_meta( $post->ID, '_seahivez_customer_email', true ) );

	if ( '' === $status ) {
		$status = 'pending';
	}

	echo '<p><strong>' . esc_html__( 'Customer Email', 'seahivez-theme' ) . '</strong><br>';
	echo esc_html( seahivez_get_customer_email_status_label( $status ) );
	echo '</p>';

	echo '<p><strong>' . esc_html__( 'Sent at', 'seahivez-theme' ) . '</strong><br>';
	echo $sent_at ? esc_html( $sent_at ) : '—';
	echo '</p>';

	if ( $to ) {
		echo '<p class="description">' . esc_html( $to ) . '</p>';
	}

	$can_resend = seahivez_booking_can_send_customer_confirmation( (int) $post->ID );

	if ( $can_resend && current_user_can( 'manage_options' ) ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'seahivez_resend_customer_email' => (int) $post->ID,
				),
				get_edit_post_link( $post->ID, 'raw' )
			),
			'seahivez_resend_customer_email_' . (int) $post->ID
		);

		echo '<p><a class="button" href="' . esc_url( $url ) . '">';
		echo esc_html__( 'Resend confirmation email', 'seahivez-theme' );
		echo '</a></p>';
	} elseif ( 'failed' === $status ) {
		echo '<p class="description">' . esc_html__( 'This booking is not eligible for a confirmation email until the Google Calendar event exists.', 'seahivez-theme' ) . '</p>';
	}
}

/**
 * Save booking status from the edit screen and sync calendar side effects.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function seahivez_save_booking_admin_metabox( $post_id, $post ) {
	if ( ! $post instanceof WP_Post || 'seahivez_booking' !== $post->post_type ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! isset( $_POST['seahivez_booking_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['seahivez_booking_admin_nonce'] ) ), 'seahivez_booking_admin' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$new_status = sanitize_key( wp_unslash( $_POST['seahivez_booking_status'] ?? 'pending' ) );

	if ( ! in_array( $new_status, array( 'pending', 'confirmed', 'cancelled' ), true ) ) {
		$new_status = 'pending';
	}

	$old_status = sanitize_key( (string) get_post_meta( $post_id, '_seahivez_booking_status', true ) );

	if ( '' === $old_status ) {
		$old_status = 'pending';
	}

	if ( $new_status === $old_status ) {
		return;
	}

	update_post_meta( $post_id, '_seahivez_booking_status', $new_status );
	seahivez_invalidate_month_availability_cache( (string) get_post_meta( $post_id, '_seahivez_charter_date', true ) );

	if ( 'cancelled' === $new_status ) {
		seahivez_cancel_booking_calendar_event( $post_id );
	} elseif ( 'cancelled' === $old_status && in_array( $new_status, array( 'pending', 'confirmed' ), true ) ) {
		update_post_meta( $post_id, '_seahivez_calendar_sync_status', 'failed' );
		update_post_meta(
			$post_id,
			'_seahivez_calendar_sync_error',
			__( 'Booking was reopened after cancellation. Recreate the Google Calendar event if this slot should stay blocked.', 'seahivez-theme' )
		);
	} else {
		seahivez_sync_booking_calendar_status( $post_id, $new_status );
	}
}
add_action( 'save_post_seahivez_booking', 'seahivez_save_booking_admin_metabox', 10, 2 );

/**
 * Admin-only resend of the customer confirmation email.
 */
function seahivez_handle_resend_customer_confirmation_email() {
	if ( ! is_admin() || empty( $_GET['seahivez_resend_customer_email'] ) ) {
		return;
	}

	$post_id = absint( $_GET['seahivez_resend_customer_email'] );

	if ( $post_id <= 0 || 'seahivez_booking' !== get_post_type( $post_id ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to resend this email.', 'seahivez-theme' ) );
	}

	check_admin_referer( 'seahivez_resend_customer_email_' . $post_id );

	$result  = seahivez_send_customer_booking_confirmation( $post_id );
	$status  = 'error';
	$message = '';

	if ( is_wp_error( $result ) ) {
		$message = $result->get_error_message();
	} elseif ( ! empty( $result['sent'] ) ) {
		$status  = 'success';
		$message = __( 'Confirmation email resent.', 'seahivez-theme' );

		if ( empty( $result['delivery_confirmed'] ) ) {
			$message .= ' ' . __( 'wp_mail() returned true, but SMTP is not configured so inbox delivery is not confirmed.', 'seahivez-theme' );
		}
	} else {
		$message = __( 'The confirmation email could not be sent.', 'seahivez-theme' );
	}

	set_transient(
		'seahivez_booking_admin_notice_' . get_current_user_id(),
		array(
			'status'  => $status,
			'message' => $message,
		),
		2 * MINUTE_IN_SECONDS
	);

	wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
	exit;
}
add_action( 'admin_init', 'seahivez_handle_resend_customer_confirmation_email' );

/**
 * Show resend result on the booking edit screen.
 */
function seahivez_booking_admin_email_notice() {
	$notice = get_transient( 'seahivez_booking_admin_notice_' . get_current_user_id() );

	if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
		return;
	}

	delete_transient( 'seahivez_booking_admin_notice_' . get_current_user_id() );

	$class = 'success' === ( $notice['status'] ?? '' ) ? 'notice-success' : 'notice-error';
	echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
}
add_action( 'admin_notices', 'seahivez_booking_admin_email_notice' );

/**
 * Admin styles and configuration notice.
 */
function seahivez_booking_admin_assets( $hook ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'seahivez_booking' !== $screen->post_type ) {
		return;
	}

	wp_add_inline_style(
		'wp-admin',
		'.post-type-seahivez_booking .page-title-action{display:none}
		.seahivez-booking-admin-table th{width:180px;text-align:left;font-weight:600}
		.seahivez-booking-admin-table td,.seahivez-booking-admin-table th{padding:8px 10px}
		.post-type-seahivez_booking #titlediv{display:none}'
	);
}
add_action( 'admin_enqueue_scripts', 'seahivez_booking_admin_assets' );

/**
 * Warn when Google Calendar credentials are missing.
 */
function seahivez_booking_calendar_config_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'seahivez_booking' !== $screen->post_type ) {
		return;
	}

	if ( seahivez_google_calendar()->is_configured() ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'SeaHivez Google Calendar is not configured. Website availability checks will fail safely until SEAHIVEZ_GOOGLE_CALENDAR_ID and the service account credentials are set.', 'seahivez-theme' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'seahivez_booking_calendar_config_notice' );
