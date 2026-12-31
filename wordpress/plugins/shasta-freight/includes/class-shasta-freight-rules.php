<?php
/**
 * Dispatch gates.
 *
 * These are ILLUSTRATIVE, SIMPLIFIED rules for a demonstration. They are not a compliance
 * system and do not implement the FMCSA regulations. docs/control-matrix.md records which
 * rules are informed by a published regulation and how each one is simplified.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates a driver and truck against a load.
 */
class Shasta_Freight_Rules {

	const AVERAGE_MPH             = 50;    // Planning assumption.
	const MAX_DRIVE_HOURS_PER_DAY = 11;
	const CYCLE_ON_DUTY_HOURS     = 70;    // Rolling 8 days.
	const NON_DRIVING_HOURS       = 2;     // Inspection, loading, paperwork.
	const MAX_PAYLOAD_LB          = 45000; // Company policy (illustrative).
	const RATE_FLOOR_PER_MILE     = 2.00;  // Company policy (illustrative).
	const EXPIRY_WARNING_DAYS     = 30;

	const DRIVER_DOCS = array(
		'LICENSE'             => array( 'R02', 'driving licence' ),
		'MEDICAL_CERT'        => array( 'R03', 'medical certificate' ),
		'MVR_REVIEW'          => array( 'R04', 'annual driving record review' ),
		'PRE_EMPLOYMENT_TEST' => array( 'R05', 'pre-employment test record' ),
	);
	const VEHICLE_DOCS = array(
		'ANNUAL_INSPECTION' => array( 'R07', 'annual inspection' ),
		'REGISTRATION'      => array( 'R08', 'registration' ),
		'INSURANCE'         => array( 'R09', 'insurance' ),
	);
	const OWNER_BY_RULE = array(
		'R01' => 'Operations Manager',
		'R02' => 'Compliance',
		'R03' => 'Compliance',
		'R04' => 'Compliance',
		'R05' => 'Compliance',
		'R06' => 'Fleet',
		'R07' => 'Fleet',
		'R08' => 'Fleet',
		'R09' => 'Fleet',
		'R10' => 'Dispatch',
		'R11' => 'Dispatch',
		'R12' => 'Dispatch',
		'R13' => 'Dispatch',
		'W01' => 'Compliance',
		'W02' => 'Operations Manager',
		'W03' => 'Operations Manager',
	);

	/** Code: what is checked, how to put it right. */
	const CATALOGUE = array(
		'R01' => array( 'Driver is active', 'Assign an active driver.' ),
		'R02' => array( 'Driving licence valid', 'Assign another driver, or record the renewed licence before reuse.' ),
		'R03' => array( 'Medical certificate valid', 'Assign a driver with a current certificate; hold this driver until renewed.' ),
		'R04' => array( 'Annual driving record review current', 'Assign another driver and complete the review.' ),
		'R05' => array( 'Pre-employment test record on file', 'Assign another driver until the record is on file.' ),
		'R06' => array( 'Truck in service', 'Assign an in-service truck.' ),
		'R07' => array( 'Annual inspection valid', 'Assign another truck; hold this truck until it passes inspection.' ),
		'R08' => array( 'Registration valid', 'Assign another truck until registration is renewed.' ),
		'R09' => array( 'Insurance valid', 'Assign another truck until insurance is renewed.' ),
		'R10' => array( 'On-duty hours within 70', 'Assign a driver with enough hours, or move the schedule.' ),
		'R11' => array( 'Schedule is drivable', 'Agree a later delivery date with the customer.' ),
		'R12' => array( 'No double booking', 'Assign a free driver and truck for these dates.' ),
		'R13' => array( 'Payload within policy', 'Split the shipment or decline it.' ),
		'W01' => array( 'Document expires within 30 days', 'Book the renewal before the expiry date.' ),
		'W02' => array( 'Rate at or above the margin floor', 'Review the price, or record why the rate is accepted.' ),
		'W03' => array( 'Delivered by the due date', 'Record the cause and tell the customer.' ),
	);

	/**
	 * Planned driving hours.
	 *
	 * @param int $miles Trip length.
	 * @return float
	 */
	public static function drive_hours( $miles ) {
		return $miles / self::AVERAGE_MPH;
	}

	/**
	 * Calendar days of driving.
	 *
	 * @param int $miles Trip length.
	 * @return int
	 */
	public static function days_needed( $miles ) {
		return max( 1, (int) ceil( self::drive_hours( $miles ) / self::MAX_DRIVE_HOURS_PER_DAY ) );
	}

	/**
	 * One finding.
	 *
	 * @param string $code     Rule code.
	 * @param string $severity BLOCK or WARN.
	 * @param string $message  Plain explanation.
	 * @return array
	 */
	public static function finding( $code, $severity, $message ) {
		return compact( 'code', 'severity', 'message' );
	}

	/**
	 * Missing, lapsed and soon-to-lapse documents.
	 *
	 * @param array[] $docs      Records on file.
	 * @param array   $catalogue Required types.
	 * @param string  $subject   Driver or truck name.
	 * @param string  $through   Date the documents must cover (Y-m-d).
	 * @return array[]
	 */
	private static function document_findings( array $docs, array $catalogue, $subject, $through ) {
		$findings = array();
		$by_type  = array_column( $docs, null, 'doc_type' );
		$soon     = gmdate( 'Y-m-d', strtotime( $through . ' UTC +' . self::EXPIRY_WARNING_DAYS . ' days' ) );
		foreach ( $catalogue as $type => list( $code, $label ) ) {
			if ( ! isset( $by_type[ $type ] ) ) {
				$findings[] = self::finding( $code, 'BLOCK', "$subject: no $label on file" );
				continue;
			}
			$expires = $by_type[ $type ]['expires_on'];
			if ( null === $expires ) {
				continue;
			}
			if ( $expires < $through ) {
				$findings[] = self::finding( $code, 'BLOCK', "$subject: $label expires $expires, before the load is due $through" );
			} elseif ( $expires <= $soon ) {
				$findings[] = self::finding( 'W01', 'WARN', "$subject: $label expires $expires" );
			}
		}
		return $findings;
	}

	/**
	 * Every finding for putting this driver and truck on this load.
	 *
	 * @param array  $load       Load row.
	 * @param int    $driver_id  Driver.
	 * @param int    $vehicle_id Truck.
	 * @param string $as_of      Current date (Y-m-d).
	 * @return array[]
	 */
	public static function evaluate( array $load, $driver_id, $vehicle_id, $as_of ) {
		$db       = Shasta_Freight_DB::class;
		$driver   = $db::row( 'SELECT * FROM {drivers} WHERE id = %d', $driver_id );
		$vehicle  = $db::row( 'SELECT * FROM {vehicles} WHERE id = %d', $vehicle_id );
		$pickup   = $load['pickup_on'];
		$due      = $load['due_on'];
		$through  = max( $due, $as_of );
		$findings = array();

		if ( ! $driver['active'] ) {
			$findings[] = self::finding( 'R01', 'BLOCK', "{$driver['name']} is not an active driver" );
		}
		$docs     = $db::rows( 'SELECT * FROM {driver_documents} WHERE driver_id = %d', $driver_id );
		$findings = array_merge( $findings, self::document_findings( $docs, self::DRIVER_DOCS, $driver['name'], $through ) );

		if ( ! $vehicle['in_service'] ) {
			$findings[] = self::finding( 'R06', 'BLOCK', "{$vehicle['unit']} is out of service" );
		}
		$docs     = $db::rows( 'SELECT * FROM {vehicle_documents} WHERE vehicle_id = %d', $vehicle_id );
		$findings = array_merge( $findings, self::document_findings( $docs, self::VEHICLE_DOCS, $vehicle['unit'], $through ) );

		// R10: hours already used in the 7 days before pickup, plus the whole planned trip.
		$used    = (float) $db::value(
			'SELECT COALESCE(SUM(on_duty_hours), 0) FROM {duty_days} WHERE driver_id = %d AND day >= %s AND day < %s',
			$driver_id,
			gmdate( 'Y-m-d', strtotime( $pickup . ' UTC -7 days' ) ),
			$pickup
		);
		$planned = self::drive_hours( $load['miles'] ) + self::NON_DRIVING_HOURS;
		if ( $used + $planned > self::CYCLE_ON_DUTY_HOURS ) {
			$findings[] = self::finding( 'R10', 'BLOCK', sprintf( '%s: %s h on duty in the last 7 days plus %.1f h planned exceeds %d h', $driver['name'], $used, $planned, self::CYCLE_ON_DUTY_HOURS ) );
		}

		$needed  = self::days_needed( $load['miles'] );
		$allowed = (int) round( ( strtotime( "$due UTC" ) - strtotime( "$pickup UTC" ) ) / DAY_IN_SECONDS ) + 1;
		if ( $needed > $allowed ) {
			$findings[] = self::finding( 'R11', 'BLOCK', "{$load['miles']} miles needs $needed driving days; the schedule allows $allowed" );
		}

		$clashes = $db::rows(
			"SELECT ref, driver_id, vehicle_id FROM {loads}
			 WHERE id <> %d AND status IN ('ASSIGNED','DISPATCHED')
			   AND (driver_id = %d OR vehicle_id = %d) AND pickup_on <= %s AND due_on >= %s",
			$load['id'],
			$driver_id,
			$vehicle_id,
			$due,
			$pickup
		);
		foreach ( $clashes as $other ) {
			$who        = $other['driver_id'] === (int) $driver_id ? $driver['name'] : $vehicle['unit'];
			$findings[] = self::finding( 'R12', 'BLOCK', "$who is already on {$other['ref']} for these dates" );
		}

		if ( $load['weight_lb'] > self::MAX_PAYLOAD_LB ) {
			$findings[] = self::finding( 'R13', 'BLOCK', number_format( $load['weight_lb'] ) . ' lb exceeds the ' . number_format( self::MAX_PAYLOAD_LB ) . ' lb payload policy' );
		}

		if ( $load['rate_usd'] && $load['rate_usd'] / $load['miles'] < self::RATE_FLOOR_PER_MILE ) {
			$findings[] = self::finding( 'W02', 'WARN', sprintf( 'Rate $%.2f/mile is below the $%.2f margin floor', $load['rate_usd'] / $load['miles'], self::RATE_FLOOR_PER_MILE ) );
		}
		return $findings;
	}
}
