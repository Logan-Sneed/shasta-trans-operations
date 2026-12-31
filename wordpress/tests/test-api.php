<?php
/** The REST API, sign-in and the portals, over real HTTP. */

function steps_to_invoice() {
	return array( 'quote' => array( 'rate_usd' => 1200 ), 'book' => array(), 'assign' => array( 'driver_id' => 1, 'vehicle_id' => 1 ),
		'dispatch' => array(), 'deliver' => array( 'pod_ref' => 'POD-9' ), 'invoice' => array() );
}

test( 'api: intake to report', function () {
	$manager = Browser::demo( 'manager' );
	list( $status, $load ) = $manager->post( '/loads', quote_request() );
	same( 201, $status );
	foreach ( steps_to_invoice() as $action => $body ) {
		list( $status, $result ) = $manager->post( "/loads/{$load['id']}/$action", $body );
		same( 200, $status, "$action " . wp_json_encode( $result ) );
	}
	same( 8, (int) $manager->get( '/dashboard' )[1]['on_time'][0]['delivered'] );
	$detail = $manager->get( "/loads/{$load['id']}" )[1];
	same( 7, count( $detail['history'] ) );
	$dates  = array_map( fn( $event ) => substr( $event['at'], 0, 10 ), $detail['history'] );
	$sorted = $dates;
	sort( $sorted );
	same( $sorted, $dates );
	same( array( $detail['pickup_on'], $detail['delivered_on'], $detail['billed_on'] ), array_slice( $dates, 4 ) );
} );

test( 'api: renewals by two roles then recheck', function () {
	$docs     = Browser::demo( 'manager' )->get( '/compliance' )[1];
	$pair     = array( 'driver_id' => 3, 'vehicle_id' => 3 );
	$dispatch = Browser::demo( 'dispatch' );
	foreach ( array( array( 'driver', 'compliance', array( 'R03', 'R07' ) ), array( 'vehicle', 'fleet', array( 'R07' ) ) ) as list( $kind, $role, $expected ) ) {
		list( $status, $result ) = $dispatch->post( '/loads/10/assign', $pair );
		same( 422, $status );
		$codes = array_column( array_filter( $result['findings'], fn( $f ) => 'BLOCK' === $f['severity'] ), 'code' );
		sort( $codes );
		same( $expected, $codes );
		$expired = current( array_filter( $docs[ "{$kind}_documents" ], fn( $d ) => null !== $d['days_left'] && $d['days_left'] < 0 ) );
		$path    = "/documents/$kind/{$expired['id']}/renew";
		$renewal = array( 'expires_on' => '2031-06-08' );
		same( 403, $dispatch->post( $path, $renewal )[0] );
		$owner = Browser::demo( $role );
		same( 422, $owner->post( $path, array( 'expires_on' => '2020-01-01' ) )[0] );
		same( 422, $owner->post( $path, array( 'expires_on' => 'bad-date' ) )[0] );
		same( 200, $owner->post( $path, $renewal )[0] );
		same( 422, $owner->post( $path, $renewal )[0] );
		same( 'BOOKED', $dispatch->get( '/loads/10' )[1]['status'] );
	}
	same( 'ASSIGNED', $dispatch->post( '/loads/10/assign', $pair )[1]['status'] );
	same( 'DISPATCHED', $dispatch->post( '/loads/10/dispatch' )[1]['status'] );
	same( 2, db_value( "SELECT COUNT(*) FROM {audit_events} WHERE action='document.renewed'" ) );
	check( Browser::demo( 'manager' )->get( '/audit' )[1]['chain_intact'] );
} );

test( 'api: blocked assignment returns findings', function () {
	list( $status, $result ) = Browser::demo( 'manager' )->post( '/loads/11/assign', array( 'driver_id' => 3, 'vehicle_id' => 3 ) );
	same( 422, $status );
	has_codes( array( 'R03', 'R07' ), array_column( $result['findings'], 'code' ) );
} );

test( 'api: webhooks reach the built-in receiver signed', function () {
	$manager = Browser::demo( 'manager' );
	$manager->post( '/loads', quote_request() );
	$hooks = $manager->get( '/webhooks' )[1];
	same( 'load.requested', $hooks['received'][0]['event'] );
	check( $hooks['received'][0]['signature_verified'] );
	same( 'DELIVERED', $hooks['outbox'][0]['status'] );
} );

test( 'api: seeded events are delivered and signature checked', function () {
	Shasta_Freight_Webhooks::deliver();
	$data  = Browser::demo( 'manager' )->get( '/webhooks' )[1];
	$total = db_value( 'SELECT COUNT(*) FROM {webhook_outbox}' );
	same( array( 'DELIVERED' => $total ), $data['totals'] );
	same( $total, count( $data['received'] ) );
} );

test( 'api: receiver rejects a bad signature', function () {
	$response = ( new Browser() )->api( 'POST', '/mock-receiver', '{"event":"forged"}', array( 'X-Demo-Signature' => 'sha256=00' ) );
	same( 401, $response[0] );
} );

test( 'failed delivery is retried then marked failed', function () {
	Shasta_Freight_Webhooks::deliver();
	Shasta_Freight_DB::query( "INSERT INTO {webhook_outbox} (event, payload) VALUES ('t', '{}')" );
	foreach ( array( 'PENDING', 'PENDING', 'FAILED' ) as $expected ) {
		Shasta_Freight_Webhooks::deliver( function () {
			throw new RuntimeException( 'receiver down' );
		} );
		same( $expected, db_value( 'SELECT status FROM {webhook_outbox} ORDER BY id DESC LIMIT 1' ) );
	}
} );

test( 'webhook targets that are not https are refused', function () {
	Shasta_Freight_Webhooks::deliver();
	Shasta_Freight_DB::query( "INSERT INTO {webhook_outbox} (event, payload) VALUES ('t', '{}')" );
	$target = fn() => 'http://10.0.0.5/hook';
	add_filter( 'shasta_freight_webhook_url', $target );
	Shasta_Freight_Webhooks::deliver();
	remove_filter( 'shasta_freight_webhook_url', $target );
	same( 'Webhook target must use https', db_value( 'SELECT last_error FROM {webhook_outbox} ORDER BY id DESC LIMIT 1' ) );
} );

test( 'api: request guards', function () {
	$manager = Browser::demo( 'manager' );
	same( 415, $manager->api( 'POST', '/loads', 'x=1', array( 'Content-Type' => 'application/x-www-form-urlencoded' ) )[0] );
	same( 400, $manager->api( 'POST', '/loads', '{' )[0] );
	same( 422, $manager->api( 'POST', '/loads', '[1]' )[0] );
	same( 413, $manager->api( 'POST', '/loads', '{"x":"' . str_repeat( 'x', 20000 ) . '"}' )[0] );
	same( 404, $manager->get( '/loads/9999' )[0] );
	same( 403, $manager->api( 'POST', '/sweep', '{}', array( 'Origin' => 'https://example.com' ) )[0] );
	same( 403, $manager->api( 'POST', '/sweep', '{}', array( 'X-WP-Nonce' => 'forged' ) )[0] );
} );

test( 'api: intake stops at the demonstration limit', function () {
	global $wpdb;
	$manager = Browser::demo( 'manager' );
	$table   = Shasta_Freight_DB::table( 'loads' );
	while ( db_value( 'SELECT COUNT(*) FROM {loads}' ) < Shasta_Freight_REST_API::MAX_LOADS ) {
		$next = db_value( 'SELECT MAX(id) FROM {loads}' ) + 1;
		$wpdb->query( "INSERT INTO $table (id, ref, customer_id, origin, destination, miles, weight_lb, commodity, pickup_on, due_on, status) SELECT $next, 'X-$next', customer_id, origin, destination, miles, weight_lb, commodity, pickup_on, due_on, status FROM $table WHERE id=1" );
		check( ! $wpdb->last_error, $wpdb->last_error );
	}
	same( 429, $manager->post( '/loads', quote_request() )[0] );
} );

test( 'portals: headings and no demonstration labels', function () {
	foreach ( array( array( 'manager', 'operations', 'Shasta Trans Operations Portal' ), array( 'harbor', 'shipments', 'Customer Portal | Shipment Tracking' ) ) as list( $user, $slug, $title ) ) {
		list( $status, $page, $headers ) = Browser::demo( $user )->page( Shasta_Freight_Portals::url( $slug ) );
		same( 200, $status );
		check( false !== strpos( $page, "<title>$title</title>" ) );
		check( false !== strpos( $headers['content-security-policy'], "default-src 'self'" ) );
		check( false === strpos( $page, '<script>' ), 'no inline script' );
		foreach ( array( 'Local demonstration', 'Fictional freight records', 'Sample data', 'Demo date' ) as $label ) {
			check( false === stripos( $page, $label ), $label );
		}
	}
	$overview = file_get_contents( dirname( __DIR__, 2 ) . '/README.md' );
	same( 1, substr_count( $overview, 'The system screens use sample freight data to protect customer privacy.' ) );
} );

test( 'api: compliance register matches the tables', function () {
	$data = Browser::demo( 'manager' )->get( '/compliance' )[1];
	foreach ( array( 'driver_documents', 'vehicle_documents' ) as $table ) {
		same( db_value( "SELECT COUNT(*) FROM {{$table}}" ), count( $data[ $table ] ) );
	}
	same( 13, count( array_filter( $data['rules'], fn( $r ) => 'BLOCK' === $r['severity'] ) ) );
	same( 3, count( array_filter( $data['rules'], fn( $r ) => 'WARN' === $r['severity'] ) ) );
	$lapsed = array();
	foreach ( array_merge( $data['driver_documents'], $data['vehicle_documents'] ) as $d ) {
		if ( null !== $d['days_left'] && $d['days_left'] < 0 ) {
			$lapsed[] = "{$d['owner']}|{$d['doc_type']}";
		}
	}
	same( array( 'Maya Ortiz|MEDICAL_CERT', 'Tractor 103|ANNUAL_INSPECTION' ), $lapsed );
} );

test( 'api: exceptions carry the control and corrective action', function () {
	$rows = Browser::demo( 'manager' )->get( '/exceptions' )[1];
	check( in_array( 'R13', array_column( $rows, 'rule_code' ), true ) );
	foreach ( $rows as $row ) {
		check( $row['control'] && $row['action'] );
	}
} );

test( 'api: dashboard revenue and miles reconcile', function () {
	$board = Browser::demo( 'manager' )->get( '/dashboard' )[1];
	$where = "FROM {loads} WHERE status IN ('DELIVERED','INVOICED')";
	same( (int) db_value( "SELECT SUM(rate_usd) $where" ), (int) array_sum( array_column( $board['customer_revenue'], 'revenue_usd' ) ) );
	same( (int) db_value( "SELECT SUM(miles) $where" ), (int) array_sum( array_column( $board['customer_revenue'], 'miles' ) ) );
} );

test( 'api: anonymous visitors are turned away', function () {
	$visitor = new Browser();
	foreach ( array( '/loads', '/audit', '/shipments', '/session' ) as $path ) {
		same( 401, $visitor->get( $path )[0], $path );
	}
	foreach ( array( 'operations', 'shipments' ) as $slug ) {
		same( 302, $visitor->page( Shasta_Freight_Portals::url( $slug ) )[0], $slug );
	}
	same( 401, $visitor->post( '/sweep' )[0] );
	same( 401, $visitor->api( 'POST', '/loads', '{}', array( 'X-Demo-Role' => 'Operations Manager' ) )[0] );
} );

test( 'login: portals are separate, attempts are limited, passwords are hashed', function () {
	$visitor = new Browser();
	same( 401, $visitor->login( 'harbor', 'employee' )[0] );
	$stored = get_user_by( 'login', 'demo-harbor' )->user_pass;
	check( $stored && false === strpos( $stored, Browser::password( 'harbor' ) ) );
	for ( $i = 0; $i < 5; $i++ ) {
		same( 401, $visitor->login( 'harbor', 'employee', 'wrong' )[0] );
	}
	same( 429, $visitor->login( 'harbor', 'customer' )[0] );
} );

test( 'login: demonstration accounts can be hidden from the sign-in page', function () {
	$url = Shasta_Freight_Portals::url( 'employee-login' );
	check( false !== strpos( ( new Browser() )->page( $url )[1], Browser::password( 'manager' ) ) );
	update_option( 'shasta_freight_show_logins', 'no' );
	$hidden = ( new Browser() )->page( $url )[1];
	update_option( 'shasta_freight_show_logins', 'yes' );
	check( false === strpos( $hidden, Browser::password( 'manager' ) ) );
} );

test( 'customers cannot use staff endpoints or the site', function () {
	$harbor = Browser::demo( 'harbor' );
	foreach ( array( 'loads', 'loads/7', 'resources', 'compliance', 'exceptions', 'dashboard', 'notifications', 'audit', 'webhooks' ) as $path ) {
		same( 403, $harbor->get( "/$path" )[0], $path );
	}
	same( 302, $harbor->page( Shasta_Freight_Portals::url( 'operations' ) )[0] );
	foreach ( array( 'loads', 'loads/7/deliver', 'sweep', 'documents/driver/1/renew', 'exceptions/1/resolve' ) as $path ) {
		same( 403, $harbor->post( "/$path", array( 'role' => 'Dispatch' ) )[0], $path );
	}
	same( 302, $harbor->page( admin_url( 'profile.php' ) )[0] );
	$core = $harbor->page( rest_url( 'wp/v2/users/me' ) . '?_wpnonce=' . $harbor->nonce );
	same( 403, $core[0], 'core REST API' );
	$user = get_user_by( 'login', 'demo-harbor' );
	check( ! apply_filters( 'allow_password_reset', true, $user->ID ) );
	check( ! wp_is_application_passwords_available_for_user( $user ) );
} );

test( 'customers only ever see their own shipments', function () {
	$harbor = Browser::demo( 'harbor' );
	list( $status, $items ) = $harbor->get( '/shipments?customer_id=1' );
	same( 200, $status );
	$refs = array_column( $items, 'ref' );
	sort( $refs );
	same( array( 'LD-0002', 'LD-0005', 'LD-0008', 'LD-0011' ), $refs );
	foreach ( $items as $item ) {
		same( $item, $harbor->get( "/shipments/{$item['ref']}" )[1] );
		check( ! array_intersect( array( 'actor', 'driver_id', 'vehicle_id', 'rate_usd', 'customer_id', 'history' ), array_keys( $item ) ) );
	}
	$cedar = Browser::demo( 'cedar' );
	$other = $cedar->get( '/shipments/LD-0008' );
	same( array_slice( $other, 0, 2 ), array_slice( $cedar->get( '/shipments/LD-9999' ), 0, 2 ) );
	same( 404, $other[0] );
	same( 200, $cedar->get( '/shipments/LD-0010' )[0] );
	same( 404, $cedar->get( '/shipments/LD-0013' )[0] );
} );

test( 'delivery proof and invoice reach the customer from the same record', function () {
	$harbor = Browser::demo( 'harbor' );
	$before = $harbor->get( '/shipments/LD-0008' )[1];
	same( 'DISPATCHED', $before['status'] );
	same( null, $before['number'] );
	$dispatch = Browser::demo( 'dispatch' );
	same( 200, $dispatch->post( '/loads/8/deliver', array( 'pod_ref' => 'POD-820' ) )[0] );
	same( 403, $dispatch->post( '/loads/8/invoice' )[0] );
	same( 'POD-820', $harbor->get( '/shipments/LD-0008' )[1]['pod_ref'] );
	same( 200, Browser::demo( 'billing' )->post( '/loads/8/invoice' )[0] );
	$record = $harbor->get( '/shipments/LD-0008' )[1];
	same( array( 'INVOICED', 'INV-0008', 3900 ), array( $record['status'], $record['number'], (int) $record['amount_usd'] ) );
	same( $before['origin'], $record['origin'] );
} );

test( 'staff roles are limited', function () {
	$billing = Browser::demo( 'billing' );
	same( 403, $billing->get( '/audit' )[0] );
	same( 403, $billing->get( '/shipments' )[0] );
	same( 403, $billing->post( '/loads', quote_request() )[0] );
	same( 403, $billing->post( '/sweep' )[0] );
	same( 200, Browser::demo( 'manager' )->get( '/audit' )[0] );
} );

test( 'sessions rotate, end at sign-out and last an hour', function () {
	$browser = new Browser();
	same( 200, $browser->login( 'harbor', 'customer' )[0] );
	$old = clone $browser;
	// The sign-in page sends cookies but no nonce, as this does.
	$browser->nonce = '';
	$again          = $browser->post( '/login', array( 'username' => 'demo-harbor', 'password' => Browser::password( 'harbor' ), 'portal' => 'customer' ) );
	same( 200, $again[0] );
	check( false !== stripos( implode( "\n", $again[2]['set-cookie'] ), 'HttpOnly' ), 'cookie is HttpOnly' );
	check( in_array( $old->get( '/session' )[0], array( 401, 403 ), true ), 'replaced session is refused' );
	same( 200, $browser->login( 'harbor', 'customer' )[0] );
	list( $status, , $headers ) = $browser->get( '/session' );
	same( 200, $status );
	check( false !== strpos( $headers['cache-control'], 'no-store' ) );
	$copy = clone $browser;
	same( 200, $browser->post( '/logout' )[0] );
	check( in_array( $copy->get( '/session' )[0], array( 401, 403 ), true ), 'signed-out session is refused' );
	same( HOUR_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, get_user_by( 'login', 'demo-harbor' )->ID, false ) );
} );
