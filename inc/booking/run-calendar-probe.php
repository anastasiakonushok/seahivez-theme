<?php
/**
 * One-shot Google Calendar config/connection probe. Do not commit secrets.
 *
 * php wp-content/themes/seahivez-theme/inc/booking/run-calendar-probe.php
 *
 * @package seahivez-theme
 */

$root = dirname( __DIR__, 5 );

if ( ! is_readable( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Could not find wp-load.php\n" );
	exit( 1 );
}

require $root . '/wp-load.php';

$config = seahivez_calendar_test_config_status();

echo "secrets_file=" . ( $config['secrets_file'] ? 'yes' : 'no' ) . "\n";
echo "calendar_id_configured=" . ( $config['calendar_ok'] ? 'yes' : 'no' ) . "\n";
echo "json_path=" . ( $config['json_path'] ?: '(none)' ) . "\n";
echo "json_found=" . ( $config['json_found'] ? 'yes' : 'no' ) . "\n";
echo "json_readable=" . ( $config['json_readable'] ? 'yes' : 'no' ) . "\n";
echo "service_email=" . ( $config['service_email'] ?: '(none)' ) . "\n";
echo "timezone=" . $config['timezone'] . "\n";
echo "defined_SEAHIVEZ_GOOGLE_CALENDAR_ID=" . ( defined( 'SEAHIVEZ_GOOGLE_CALENDAR_ID' ) ? 'yes' : 'no' ) . "\n";
echo "defined_SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH=" . ( defined( 'SEAHIVEZ_GOOGLE_SERVICE_ACCOUNT_PATH' ) ? 'yes' : 'no' ) . "\n";
echo "wp_config_loaded_secrets_before_settings=yes\n";

$connection = seahivez_calendar_test_run_connection();
echo "auth=" . ( $connection['auth'] ? 'yes' : 'no' ) . "\n";
echo "calendar_found=" . ( $connection['calendar_found'] ? 'yes' : 'no' ) . "\n";
echo "read=" . ( $connection['read'] ? 'yes' : 'no' ) . "\n";
echo "error=" . ( $connection['error'] ?: '(none)' ) . "\n";
echo "messages=" . implode( ' | ', $connection['messages'] ) . "\n";
echo "upcoming_events=" . count( $connection['events'] ) . "\n";

if ( $connection['ok'] ) {
	$created = seahivez_calendar_test_create_manual_event();

	if ( is_wp_error( $created ) ) {
		echo "create_test_event=failed\n";
		echo "create_error=" . seahivez_google_calendar_human_error( $created ) . "\n";
		exit( 0 );
	}

	echo "create_test_event=ok\n";
	echo "google_event_id=" . $created['event_id'] . "\n";
	echo "event_start=" . $created['start'] . "\n";
	echo "event_end=" . $created['end'] . "\n";

	$availability = seahivez_get_date_availability( $created['date'], true );
	if ( is_wp_error( $availability ) ) {
		echo "availability=failed\n";
		echo "availability_error=" . seahivez_google_calendar_human_error( $availability ) . "\n";
	} else {
		echo "availability_date=" . $created['date'] . "\n";
		foreach ( $availability['slots'] as $slot_id => $slot ) {
			$flag = ! empty( $slot['available'] ) ? 'available' : 'unavailable';
			$conflict = ! empty( $slot['conflict']['label'] ) ? ' conflict=' . $slot['conflict']['label'] : '';
			echo "slot_{$slot_id}={$flag}{$conflict}\n";
		}
	}

	$deleted = seahivez_calendar_test_delete_manual_event();
	echo "delete_test_event=" . ( is_wp_error( $deleted ) ? 'failed' : 'ok' ) . "\n";
	if ( is_wp_error( $deleted ) ) {
		echo "delete_error=" . seahivez_google_calendar_human_error( $deleted ) . "\n";
	}

	$wp = seahivez_calendar_test_create_wp_booking();
	if ( is_wp_error( $wp ) ) {
		echo "wp_sync=failed\n";
		echo "wp_sync_error=" . ( seahivez_google_calendar_human_error( $wp ) ?: $wp->get_error_message() ) . "\n";
	} else {
		echo "wp_sync=ok\n";
		echo "wp_booking_id=" . (int) $wp['post_id'] . "\n";
		echo "wp_reference=" . $wp['reference'] . "\n";
		echo "wp_event_id=" . $wp['google_event_id'] . "\n";
		echo "wp_sync_status=" . $wp['calendar_sync_status'] . "\n";
		$cleanup = seahivez_calendar_test_delete_wp_booking( (int) $wp['post_id'] );
		echo "wp_cleanup=" . ( is_wp_error( $cleanup ) ? 'failed' : 'ok' ) . "\n";
	}
}

exit( 0 );
