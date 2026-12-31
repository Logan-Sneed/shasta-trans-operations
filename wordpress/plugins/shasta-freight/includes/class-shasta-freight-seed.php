<?php
/**
 * Fictional sample data, built through the same service the API uses.
 *
 * Every driver, customer, truck and load here is invented. Nothing comes from Shasta Trans
 * records. Dates are relative to the demo date so the scenarios keep working.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and resets the demonstration data.
 */
class Shasta_Freight_Seed {

	/**
	 * Drop everything and rebuild as of a date.
	 *
	 * @param string|null $as_of Y-m-d; today in the site's time zone when null.
	 */
	public static function reset( $as_of = null ) {
		$as_of = $as_of ? $as_of : current_time( 'Y-m-d' );
		Shasta_Freight_Schema::drop();
		Shasta_Freight_Schema::create();
		update_option( 'shasta_freight_demo_date', $as_of, false );
		self::build( $as_of );
	}

	/**
	 * Insert the sample records.
	 *
	 * @param string $as_of Demo date.
	 */
	private static function build( $as_of ) {
		$db  = Shasta_Freight_DB::class;
		$day = static function ( $offset ) use ( $as_of ) {
			return Shasta_Freight_Service::add_days( $as_of, $offset );
		};

		foreach ( array( 'Aaron Brooks', 'Tessa Lin', 'Maya Ortiz', 'Evan Foster', 'Jordan Cole' ) as $i => $name ) {
			$db::query( 'INSERT INTO {drivers} (id, name) VALUES (%d,%s)', $i + 1, $name );
		}
		foreach ( array( 'Tractor 101', 'Tractor 102', 'Tractor 103', 'Tractor 104' ) as $i => $unit ) {
			$db::query( 'INSERT INTO {vehicles} (id, unit, in_service) VALUES (%d,%s,1)', $i + 1, $unit );
		}

		// Days from the demo date until each document expires. null = does not expire.
		$driver_docs = array(
			1 => array( 400, 300, 200, null ),
			2 => array( 500, 12, 150, null ), // Medical certificate about to lapse.
			3 => array( 350, -3, 90, null ),  // Medical certificate lapsed: must be blocked.
			4 => array( 600, 500, 320, null ),
			5 => array( 540, 420, 260, null ),
		);
		$types       = array_keys( Shasta_Freight_Rules::DRIVER_DOCS );
		foreach ( $driver_docs as $driver => $offsets ) {
			foreach ( $offsets as $i => $offset ) {
				$db::query( 'INSERT INTO {driver_documents} (driver_id, doc_type, issued_on, expires_on) VALUES (%d,%s,%s,%s)', $driver, $types[ $i ], $day( -365 ), null === $offset ? null : $day( $offset ) );
			}
		}
		$vehicle_docs = array(
			1 => array( 240, 200, 180 ),
			2 => array( 21, 200, 180 ),
			3 => array( -10, 200, 180 ),
			4 => array( 300, 250, 210 ),
		);
		$types        = array_keys( Shasta_Freight_Rules::VEHICLE_DOCS );
		foreach ( $vehicle_docs as $vehicle => $offsets ) {
			foreach ( $offsets as $i => $offset ) {
				$db::query( 'INSERT INTO {vehicle_documents} (vehicle_id, doc_type, issued_on, expires_on) VALUES (%d,%s,%s,%s)', $vehicle, $types[ $i ], $day( -365 ), $day( $offset ) );
			}
		}
		for ( $offset = -7; $offset < 0; $offset++ ) { // Evan Foster is close to the 8-day on-duty limit.
			$db::query( 'INSERT INTO {duty_days} VALUES (4, %s, 9.5)', $day( $offset ) );
			$db::query( 'INSERT INTO {duty_days} VALUES (1, %s, 3)', $day( $offset ) );
		}

		$ops = array( 'Operations Manager', 'Operations Manager' );
		// Walk a load through the workflow, dated as if each step happened in order.
		$load = static function ( $start, $customer, $origin, $destination, $miles, $pickup, $due, $rate, $steps, $driver = null, $truck = null, $delivered = null, $weight = 38000, $goods = 'Packaged dry goods' ) use ( $day, $ops ) {
			$service = new Shasta_Freight_Service( $day( $start ) );
			$row     = $service->intake(
				array(
					'customer'    => $customer,
					'origin'      => $origin,
					'destination' => $destination,
					'miles'       => $miles,
					'weight_lb'   => $weight,
					'commodity'   => $goods,
					'pickup_on'   => $day( $pickup ),
					'due_on'      => $day( $due ),
				),
				...$ops
			);
			foreach ( $steps as $step ) {
				$data = array(
					'quote'   => array( 'rate_usd' => $rate ),
					'assign'  => array(
						'driver_id'  => $driver,
						'vehicle_id' => $truck,
					),
					'deliver' => array( 'pod_ref' => 'POD-' . substr( $row['ref'], 3 ) ),
				);
				if ( 'deliver' === $step ) {
					$service = new Shasta_Freight_Service( $day( $delivered ) );
				}
				try {
					$service->act( $row['id'], $step, $data[ $step ] ?? array(), ...$ops );
				} catch ( Shasta_Freight_Rejected $error ) {
					if ( ! $error->findings ) {
						throw $error;
					}
				}
			}
		};

		$full = array( 'quote', 'book', 'assign', 'dispatch', 'deliver', 'invoice' );
		$c1   = 'Cedar Bend Foods';
		$c2   = 'Harbor Lane Furnishings';
		$c3   = 'Linden Paper Co.';
		$load( -55, $c1, 'St. Louis, MO', 'Denver, CO', 850, -54, -52, 2350, $full, 1, 1, -52 );
		$load( -48, $c2, 'Denver, CO', 'Sacramento, CA', 1170, -47, -44, 3050, $full, 1, 1, -44 );
		$load( -40, $c3, 'St. Louis, MO', 'Phoenix, AZ', 1500, -39, -36, 3600, $full, 4, 1, -35 );
		$load( -30, $c1, 'Kansas City, MO', 'Salt Lake City, UT', 1080, -29, -27, 2900, $full, 2, 2, -27 );
		$load( -20, $c2, 'Reno, NV', 'St. Louis, MO', 1750, -19, -15, 4100, $full, 1, 1, -15 );
		$load( -12, $c3, 'St. Louis, MO', 'Albuquerque, NM', 1050, -11, -9, 1950, $full, 4, 2, -9 );
		$load( -6, $c1, 'Sacramento, CA', 'Denver, CO', 1170, -5, -2, 3100, array_slice( $full, 0, 5 ), 2, 2, -2 );
		$load( -2, $c2, 'St. Louis, MO', 'Las Vegas, NV', 1610, -1, 3, 3900, array_slice( $full, 0, 4 ), 1, 1 );
		$load( 0, $c3, 'St. Louis, MO', 'Amarillo, TX', 700, 1, 3, 2100, array_slice( $full, 0, 3 ), 2, 2 );
		$load( -3, $c1, 'St. Louis, MO', 'Portland, OR', 2050, 4, 8, 5200, array( 'quote', 'book', 'assign' ), 3, 3 );
		$load( 0, $c2, 'St. Louis, MO', 'Boise, ID', 1500, 2, 5, 3700, array( 'quote', 'book', 'assign' ), 4, 2 );
		$load( 0, $c3, 'Tulsa, OK', 'Flagstaff, AZ', 870, 5, 7, 2250, array( 'quote', 'book' ) );
		$load( 0, $c1, 'St. Louis, MO', 'Fresno, CA', 1900, 6, 10, 4500, array( 'quote' ) );
		$load( 0, $c2, 'Omaha, NE', 'Stockton, CA', 1550, 7, 10, null, array() );
		// Over the payload policy: must be refused.
		$load( 0, $c3, 'Memphis, TN', 'Denver, CO', 1100, 9, 12, 3050, array( 'quote', 'book', 'assign' ), 1, 1, null, 46500, 'Paper rolls' );
		( new Shasta_Freight_Service( $as_of ) )->sweep( ...$ops );
	}
}
