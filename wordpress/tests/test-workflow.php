<?php
/** Rules, workflow, exceptions, audit trail and reports, called directly. */

function service( $as_of = AS_OF ) {
	return new Shasta_Freight_Service( $as_of );
}

function booked( array $overrides = array() ) {
	$load = service()->intake( quote_request( $overrides ), ...OPS );
	service()->act( $load['id'], 'quote', array( 'rate_usd' => 1200 ), ...OPS );
	return service()->act( $load['id'], 'book', array(), ...OPS );
}

/** Blocking rule codes raised by an assignment attempt, sorted. */
function blocks( array $load, $driver, $truck ) {
	$error = refused( fn() => service()->act( $load['id'], 'assign', array( 'driver_id' => $driver, 'vehicle_id' => $truck ), ...OPS ) );
	$codes = array();
	foreach ( $error->findings as $finding ) {
		if ( 'BLOCK' === $finding['severity'] ) {
			$codes[] = $finding['code'];
		}
	}
	$codes = array_values( array_unique( $codes ) );
	sort( $codes );
	return $codes;
}

function has_codes( array $wanted, array $codes ) {
	check( ! array_diff( $wanted, $codes ), 'wanted ' . implode( ',', $wanted ) . ' in ' . implode( ',', $codes ) );
}

test( 'intake rejects bad requests', function () {
	$cases  = array( array( 'miles' => 0 ), array( 'miles' => '400' ), array( 'miles' => true ), array( 'miles' => 4.5 ), array( 'weight_lb' => -1 ),
		array( 'pickup_on' => day( -1 ) ), array( 'due_on' => day( 19 ) ), array( 'pickup_on' => 'soon' ),
		array( 'destination' => 'st. louis, mo' ), array( 'customer' => '  ' ), array( 'commodity' => str_repeat( 'x', 121 ) ) );
	$before = db_value( 'SELECT COUNT(*) FROM {loads}' );
	foreach ( $cases as $case ) {
		refused( fn() => service()->intake( quote_request( $case ), ...OPS ) );
	}
	same( $before, db_value( 'SELECT COUNT(*) FROM {loads}' ) );
} );

test( 'full lifecycle', function () {
	$load = booked();
	service()->act( $load['id'], 'assign', array( 'driver_id' => 1, 'vehicle_id' => 1 ), ...OPS );
	service()->act( $load['id'], 'dispatch', array(), ...OPS );
	service()->act( $load['id'], 'deliver', array( 'pod_ref' => 'POD-1' ), ...OPS );
	$done = service()->act( $load['id'], 'invoice', array(), 'Test Biller', 'Billing' );
	same( 'INVOICED', $done['status'] );
	same( 0, strpos( $done['invoice'], 'INV-' ) );
	check( $done['pickup_on'] <= $done['delivered_on'] && $done['billed_on'] >= $done['delivered_on'] );
} );

test( 'steps cannot be skipped or repeated', function () {
	$load = service()->intake( quote_request(), ...OPS );
	foreach ( array( 'book', 'dispatch', 'deliver', 'invoice' ) as $action ) {
		same( 409, refused( fn() => service()->act( $load['id'], $action, array(), ...OPS ) )->status, $action );
	}
} );

test( 'delivery needs proof', function () {
	$load = booked();
	service()->act( $load['id'], 'assign', array( 'driver_id' => 1, 'vehicle_id' => 1 ), ...OPS );
	service()->act( $load['id'], 'dispatch', array(), ...OPS );
	refused( fn() => service()->act( $load['id'], 'deliver', array(), ...OPS ) );
} );

test( 'roles are enforced', function () {
	$load = service()->intake( quote_request(), ...OPS );
	same( 403, refused( fn() => service()->act( $load['id'], 'quote', array( 'rate_usd' => 900 ), 'x', 'Billing' ) )->status );
} );

test( 'expired medical certificate blocks', fn() => has_codes( array( 'R03' ), blocks( booked(), 3, 1 ) ) );
test( 'expired inspection blocks', fn() => has_codes( array( 'R07' ), blocks( booked(), 1, 3 ) ) );
// Driver 2's medical certificate ends 12 days out; this load is due 21 days out.
test( 'document expiring during the trip blocks', fn() => has_codes( array( 'R03' ), blocks( booked(), 2, 1 ) ) );

test( 'missing license blocks', function () {
	Shasta_Freight_DB::query( "DELETE FROM {driver_documents} WHERE driver_id=1 AND doc_type='LICENSE'" );
	has_codes( array( 'R02' ), blocks( booked(), 1, 1 ) );
} );

foreach ( array(
	'driving record review'      => array( 'driver_documents', 'driver_id', 'MVR_REVIEW', 'R04' ),
	'pre-employment test record' => array( 'driver_documents', 'driver_id', 'PRE_EMPLOYMENT_TEST', 'R05' ),
	'registration'               => array( 'vehicle_documents', 'vehicle_id', 'REGISTRATION', 'R08' ),
	'insurance'                  => array( 'vehicle_documents', 'vehicle_id', 'INSURANCE', 'R09' ),
) as $label => $gate ) {
	test( "missing $label blocks", function () use ( $gate ) {
		list( $table, $owner, $type, $code ) = $gate;
		Shasta_Freight_DB::query( "DELETE FROM {{$table}} WHERE $owner=1 AND doc_type=%s", $type );
		same( array( $code ), blocks( booked(), 1, 1 ) );
	} );
}

test( 'inactive driver and out of service truck block', function () {
	Shasta_Freight_DB::query( 'UPDATE {drivers} SET active=0 WHERE id=1' );
	Shasta_Freight_DB::query( 'UPDATE {vehicles} SET in_service=0 WHERE id=1' );
	has_codes( array( 'R01', 'R06' ), blocks( booked(), 1, 1 ) );
} );

test( 'on duty limit blocks', fn() => has_codes( array( 'R10' ), blocks( booked( array( 'pickup_on' => day( 0 ), 'due_on' => day( 2 ), 'miles' => 1100 ) ), 4, 1 ) ) );
test( 'impossible schedule and overweight block', fn() => has_codes( array( 'R11', 'R13' ), blocks( booked( array( 'miles' => 1800, 'weight_lb' => 50000 ) ), 1, 1 ) ) );

test( 'double booking blocks', function () {
	$first  = booked();
	$second = booked();
	service()->act( $first['id'], 'assign', array( 'driver_id' => 1, 'vehicle_id' => 1 ), ...OPS );
	same( array( 'R12' ), blocks( $second, 1, 1 ) );
} );

test( 'records are rechecked at dispatch', function () {
	$load = booked();
	service()->act( $load['id'], 'assign', array( 'driver_id' => 1, 'vehicle_id' => 1 ), ...OPS );
	Shasta_Freight_DB::query( 'UPDATE {vehicles} SET in_service=0 WHERE id=1' );
	refused( fn() => service()->act( $load['id'], 'dispatch', array(), ...OPS ) );
	same( 'ASSIGNED', service()->load( $load['id'] )['status'] );
} );

test( 'blocked attempt is recorded but changes nothing', function () {
	$load = booked();
	blocks( $load, 3, 1 );
	$now = service()->load( $load['id'] );
	same( 'BOOKED', $now['status'] );
	same( null, $now['driver_id'] );
	check( db_value( "SELECT COUNT(*) FROM {exceptions} WHERE load_id=%d AND owner_role='Compliance'", $load['id'] ) > 0 );
	check( db_value( "SELECT COUNT(*) FROM {audit_events} WHERE load_id=%d AND action='load.assign.blocked'", $load['id'] ) > 0 );
} );

test( 'only the owner or a manager closes an exception', function () {
	blocks( booked(), 3, 1 );
	$id = db_value( "SELECT id FROM {exceptions} WHERE rule_code='R03' ORDER BY id DESC LIMIT 1" );
	same( 403, refused( fn() => service()->resolve_exception( $id, array( 'resolution' => 'done' ), 'x', 'Dispatch' ) )->status );
	refused( fn() => service()->resolve_exception( $id, array( 'resolution' => '' ), 'x', 'Compliance' ) );
	same( 'RESOLVED', service()->resolve_exception( $id, array( 'resolution' => 'Reassigned' ), 'x', 'Compliance' )['status'] );
} );

test( 'closing a block does not waive the gate', function () {
	$load = booked();
	blocks( $load, 3, 1 );
	foreach ( Shasta_Freight_DB::rows( "SELECT id FROM {exceptions} WHERE load_id=%d AND status='OPEN'", $load['id'] ) as $row ) {
		service()->resolve_exception( $row['id'], array( 'resolution' => 'waive' ), ...OPS );
	}
	has_codes( array( 'R03' ), blocks( $load, 3, 1 ) );
} );

test( 'overdue exceptions escalate once', function () {
	blocks( booked(), 3, 1 );
	$later = service( day( 3 ) );
	check( $later->sweep( ...OPS )['exceptions_escalated'] >= 1 );
	same( array( 'documents_flagged' => 0, 'exceptions_escalated' => 0 ), $later->sweep( ...OPS ) );
} );

test( 'warnings are recorded without blocking and can be accepted', function () {
	$load = service()->intake( quote_request( array( 'pickup_on' => day( 8 ), 'due_on' => day( 9 ) ) ), ...OPS );
	service()->act( $load['id'], 'quote', array( 'rate_usd' => 700 ), ...OPS );   // Under $2.00 a mile.
	service()->act( $load['id'], 'book', array(), ...OPS );
	service()->act( $load['id'], 'assign', array( 'driver_id' => 2, 'vehicle_id' => 1 ), ...OPS ); // Medical due soon.
	service()->act( $load['id'], 'dispatch', array(), ...OPS );
	service( day( 10 ) )->act( $load['id'], 'deliver', array( 'pod_ref' => 'POD-9' ), ...OPS );
	$rows  = Shasta_Freight_DB::rows( "SELECT id, rule_code FROM {exceptions} WHERE load_id=%d AND severity='WARN' AND status='OPEN'", $load['id'] );
	$codes = array_column( $rows, 'rule_code' );
	sort( $codes );
	same( array( 'W01', 'W02', 'W03' ), $codes );
	same( 'ACCEPTED', service()->resolve_exception( $rows[0]['id'], array( 'resolution' => 'Risk accepted' ), ...OPS )['status'] );
} );

test( 'audit trail is append only', function () {
	same( 'yes', get_option( 'shasta_freight_triggers' ), 'database triggers installed' );
	foreach ( array( "UPDATE {audit_events} SET detail='x'", 'DELETE FROM {audit_events}' ) as $statement ) {
		try {
			Shasta_Freight_DB::query( $statement );
		} catch ( RuntimeException $error ) {
			check( false !== strpos( $error->getMessage(), 'append-only' ), $error->getMessage() );
			continue;
		}
		check( false, "$statement was allowed" );
	}
} );

test( 'tampering breaks the hash chain', function () {
	global $wpdb;
	check( Shasta_Freight_Service::verify_audit()[0] );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SHOW TRIGGERS LIKE %s', Shasta_Freight_DB::table( 'audit_events' ) ) ) as $trigger ) {
		$wpdb->query( "DROP TRIGGER {$trigger->Trigger}" );
	}
	Shasta_Freight_DB::query( "UPDATE {audit_events} SET detail='edited' WHERE id=3" );
	same( array( false, 2 ), Shasta_Freight_Service::verify_audit() );
} );

test( 'reports agree with the tables', function () {
	$board = Shasta_Freight_Reports::dashboard( AS_OF );
	same( db_value( 'SELECT COUNT(*) FROM {loads}' ), array_sum( array_column( $board['loads_by_status'], 'loads' ) ) );
	same( 7, (int) $board['on_time'][0]['delivered'] );
	same( 6, (int) $board['on_time'][0]['on_time'] );
	same( 85.7, (float) $board['on_time'][0]['on_time_pct'] );
	same( (int) db_value( "SELECT SUM(rate_usd) FROM {loads} WHERE status IN ('DELIVERED','INVOICED')" ), (int) array_sum( array_column( $board['customer_revenue'], 'revenue_usd' ) ) );
	same( 6, count( $board['receivables'] ) );
} );
