<?php
/**
 * CLI availability logic tests for SeaHivez charter slots.
 *
 * Usage from the WordPress root:
 * php wp-content/themes/seahivez-theme/inc/booking/run-availability-tests.php
 *
 * @package seahivez-theme
 */

$root = dirname( __DIR__, 5 );

if ( ! is_readable( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Could not find wp-load.php\n" );
	exit( 1 );
}

require $root . '/wp-load.php';

$tz   = seahivez_get_booking_datetimezone();
$date = '2026-09-20';
$pass = 0;
$fail = 0;

/**
 * @param string $start
 * @param string $end
 * @param bool   $exclusive
 * @return array<string, mixed>
 */
function seahivez_test_block( $start, $end, $exclusive = false ) {
	$tz = seahivez_get_booking_datetimezone();

	return array(
		'start'         => new DateTimeImmutable( $start, $tz ),
		'end'           => new DateTimeImmutable( $end, $tz ),
		'exclusive_day' => $exclusive,
		'all_day'       => false,
		'source'        => 'test',
	);
}

/**
 * @param string               $name
 * @param array<string, bool>  $result
 * @param array<string, bool>  $expected
 */
function seahivez_test_assert_slots( $name, $result, $expected ) {
	global $pass, $fail;

	$ok = true;
	$details = array();

	foreach ( $expected as $slot => $available ) {
		$actual = ! empty( $result[ $slot ] );
		$details[] = sprintf( '%s=%s', $slot, $actual ? 'available' : 'unavailable' );

		if ( $actual !== $available ) {
			$ok = false;
		}
	}

	if ( $ok ) {
		++$pass;
		echo "PASS  {$name} (" . implode( ', ', $details ) . ")\n";
		return;
	}

	++$fail;
	echo "FAIL  {$name}\n";

	foreach ( $expected as $slot => $available ) {
		$actual = ! empty( $result[ $slot ] );

		if ( $actual !== $available ) {
			echo "      {$slot}: expected " . ( $available ? 'available' : 'unavailable' ) . ', got ' . ( $actual ? 'available' : 'unavailable' ) . "\n";
		}
	}
}

$cases = array(
	'TEST 1 empty calendar' => array(
		'blocks'   => array(),
		'expected' => array(
			'full_day'           => true,
			'half_day_morning'   => true,
			'half_day_afternoon' => true,
			'sunset'             => true,
		),
	),
	'TEST 2 11:00–12:00' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 11:00', '2026-09-20 12:00' ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => false,
			'half_day_afternoon' => true,
			'sunset'             => true,
		),
	),
	'TEST 3 16:00–17:00' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 16:00', '2026-09-20 17:00' ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => true,
			'half_day_afternoon' => false,
			'sunset'             => true,
		),
	),
	'TEST 4 18:30–19:00' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 18:30', '2026-09-20 19:00' ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => true,
			'half_day_afternoon' => false,
			'sunset'             => false,
		),
	),
	'TEST 5 Full Day exclusive booking' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 10:00', '2026-09-20 18:00', true ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => false,
			'half_day_afternoon' => false,
			'sunset'             => false,
		),
	),
	'TEST 6 Half Day AM 10:00–14:00' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 10:00', '2026-09-20 14:00' ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => false,
			'half_day_afternoon' => true,
			'sunset'             => true,
		),
	),
	'TEST 7 Half Day PM 15:00–19:00 overlaps Sunset' => array(
		'blocks'   => array( seahivez_test_block( '2026-09-20 15:00', '2026-09-20 19:00' ) ),
		'expected' => array(
			'full_day'           => false,
			'half_day_morning'   => true,
			'half_day_afternoon' => false,
			'sunset'             => false,
		),
	),
);

foreach ( $cases as $name => $case ) {
	$result = seahivez_evaluate_slots_against_blocks( $date, $case['blocks'] );
	seahivez_test_assert_slots( $name, $result, $case['expected'] );
}

$event_cases = array(
	'Parser: timed 11:00–12:00 is not exclusive' => array(
		'event'    => array(
			'status' => 'confirmed',
			'start'  => array( 'dateTime' => '2026-09-20T11:00:00+02:00' ),
			'end'    => array( 'dateTime' => '2026-09-20T12:00:00+02:00' ),
		),
		'exclusive' => false,
	),
	'Parser: 10:00–18:00 is exclusive by duration' => array(
		'event'    => array(
			'status' => 'confirmed',
			'start'  => array( 'dateTime' => '2026-09-20T10:00:00+02:00' ),
			'end'    => array( 'dateTime' => '2026-09-20T18:00:00+02:00' ),
		),
		'exclusive' => true,
	),
	'Parser: all-day event is exclusive' => array(
		'event'    => array(
			'status' => 'confirmed',
			'start'  => array( 'date' => '2026-09-20' ),
			'end'    => array( 'date' => '2026-09-21' ),
		),
		'exclusive' => true,
	),
	'Parser: Full Day metadata is exclusive' => array(
		'event'    => array(
			'status' => 'confirmed',
			'start'  => array( 'dateTime' => '2026-09-20T10:00:00+02:00' ),
			'end'    => array( 'dateTime' => '2026-09-20T18:00:00+02:00' ),
			'extendedProperties' => array(
				'private' => array(
					'seahivez_booking' => '1',
					'booking_type'     => 'full_day',
					'exclusive_day'    => '1',
				),
			),
		),
		'exclusive' => true,
	),
	'Parser: cancelled events are ignored' => array(
		'event'  => array(
			'status' => 'cancelled',
			'start'  => array( 'dateTime' => '2026-09-20T11:00:00+02:00' ),
			'end'    => array( 'dateTime' => '2026-09-20T12:00:00+02:00' ),
		),
		'ignore' => true,
	),
	'Parser: transparent events are ignored' => array(
		'event'  => array(
			'status'        => 'confirmed',
			'transparency'  => 'transparent',
			'start'         => array( 'dateTime' => '2026-09-20T11:00:00+02:00' ),
			'end'           => array( 'dateTime' => '2026-09-20T12:00:00+02:00' ),
		),
		'ignore' => true,
	),
);

foreach ( $event_cases as $name => $case ) {
	$block = seahivez_google_event_to_busy_block( $case['event'] );

	if ( ! empty( $case['ignore'] ) ) {
		if ( null === $block ) {
			++$pass;
			echo "PASS  {$name}\n";
		} else {
			++$fail;
			echo "FAIL  {$name}: expected ignored event\n";
		}
		continue;
	}

	$exclusive = ! empty( $block['exclusive_day'] );

	if ( $block && $exclusive === (bool) $case['exclusive'] ) {
		++$pass;
		echo "PASS  {$name}\n";
	} else {
		++$fail;
		echo "FAIL  {$name}: exclusive=" . ( $exclusive ? 'yes' : 'no' ) . "\n";
	}
}

$duration_block = seahivez_google_event_to_busy_block(
	array(
		'status' => 'confirmed',
		'start'  => array( 'dateTime' => '2026-09-20T10:00:00+02:00' ),
		'end'    => array( 'dateTime' => '2026-09-20T18:00:00+02:00' ),
	)
);
$result = seahivez_evaluate_slots_against_blocks( $date, $duration_block ? array( $duration_block ) : array() );
seahivez_test_assert_slots(
	'TEST 5b manager 10:00–18:00 blocks every slot',
	$result,
	array(
		'full_day'           => false,
		'half_day_morning'   => false,
		'half_day_afternoon' => false,
		'sunset'             => false,
	)
);

$overlap = seahivez_intervals_overlap(
	new DateTimeImmutable( '2026-09-20 10:00', $tz ),
	new DateTimeImmutable( '2026-09-20 18:00', $tz ),
	new DateTimeImmutable( '2026-09-20 18:00', $tz ),
	new DateTimeImmutable( '2026-09-20 20:00', $tz )
);

if ( false === $overlap ) {
	++$pass;
	echo "PASS  Full Day 10:00–18:00 does not overlap Sunset by interval alone\n";
} else {
	++$fail;
	echo "FAIL  Full Day should not overlap Sunset on the 18:00 boundary\n";
}

$day_status_cases = array(
	'Day status: 11:00–12:00' => array(
		'blocks' => array( seahivez_test_block( '2026-09-20 11:00', '2026-09-20 12:00' ) ),
		'expect' => array(
			'full-day' => array( 'status' => 'unavailable', 'slots' => array( 'full_day' => false ) ),
			'half-day' => array(
				'status' => 'partial',
				'slots'  => array(
					'morning'   => false,
					'afternoon' => true,
				),
			),
			'sunset'   => array( 'status' => 'available', 'slots' => array( 'sunset' => true ) ),
		),
	),
	'Day status: 16:00–17:00' => array(
		'blocks' => array( seahivez_test_block( '2026-09-20 16:00', '2026-09-20 17:00' ) ),
		'expect' => array(
			'full-day' => array( 'status' => 'unavailable', 'slots' => array( 'full_day' => false ) ),
			'half-day' => array(
				'status' => 'partial',
				'slots'  => array(
					'morning'   => true,
					'afternoon' => false,
				),
			),
			'sunset'   => array( 'status' => 'available', 'slots' => array( 'sunset' => true ) ),
		),
	),
	'Day status: 18:30–19:00' => array(
		'blocks' => array( seahivez_test_block( '2026-09-20 18:30', '2026-09-20 19:00' ) ),
		'expect' => array(
			'full-day' => array( 'status' => 'unavailable', 'slots' => array( 'full_day' => false ) ),
			'half-day' => array(
				'status' => 'partial',
				'slots'  => array(
					'morning'   => true,
					'afternoon' => false,
				),
			),
			'sunset'   => array( 'status' => 'unavailable', 'slots' => array( 'sunset' => false ) ),
		),
	),
	'Day status: exclusive Full Day' => array(
		'blocks' => array( seahivez_test_block( '2026-09-20 10:00', '2026-09-20 18:00', true ) ),
		'expect' => array(
			'full-day' => array( 'status' => 'unavailable', 'slots' => array( 'full_day' => false ) ),
			'half-day' => array(
				'status' => 'unavailable',
				'slots'  => array(
					'morning'   => false,
					'afternoon' => false,
				),
			),
			'sunset'   => array( 'status' => 'unavailable', 'slots' => array( 'sunset' => false ) ),
		),
	),
	'Day status: empty calendar' => array(
		'blocks' => array(),
		'expect' => array(
			'full-day' => array( 'status' => 'available', 'slots' => array( 'full_day' => true ) ),
			'half-day' => array(
				'status' => 'available',
				'slots'  => array(
					'morning'   => true,
					'afternoon' => true,
				),
			),
			'sunset'   => array( 'status' => 'available', 'slots' => array( 'sunset' => true ) ),
		),
	),
);

foreach ( $day_status_cases as $name => $case ) {
	$evaluated = seahivez_evaluate_slots_against_blocks( $date, $case['blocks'] );

	foreach ( $case['expect'] as $package_key => $expected ) {
		$actual = seahivez_format_package_day_availability( $package_key, $evaluated, false );
		$label  = $name . ' / ' . $package_key;

		if ( $actual['status'] === $expected['status'] && $actual['slots'] === $expected['slots'] ) {
			++$pass;
			echo "PASS  {$label} ({$actual['status']})\n";
		} else {
			++$fail;
			echo "FAIL  {$label}\n";
			echo '      status expected ' . $expected['status'] . ', got ' . $actual['status'] . "\n";
		}
	}
}

$past_day = seahivez_format_package_day_availability(
	'half-day',
	array(
		'half_day_morning'   => true,
		'half_day_afternoon' => true,
	),
	true
);

if ( 'unavailable' === $past_day['status'] && false === $past_day['slots']['morning'] && false === $past_day['slots']['afternoon'] ) {
	++$pass;
	echo "PASS  Past days are unavailable even if slots would otherwise be free\n";
} else {
	++$fail;
	echo "FAIL  Past days must not be clickable/available\n";
}

echo "\n{$pass} passed, {$fail} failed\n";

if ( $fail > 0 ) {
	exit( 1 );
}

echo "Google Calendar configured: " . ( seahivez_google_calendar()->is_configured() ? 'yes' : 'no' ) . "\n";
echo "TEST 8/9 live Google Calendar checks require credentials and were not executed here.\n";
exit( 0 );
