<?php
/**
 * Write docs/api.md and docs/data-model.md from a real run on a local test site.
 *
 *     php tools/examples.php /path/to/test-wordpress
 *
 * Erases the demonstration data.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( "$root/wp-load.php" ) ) {
	fwrite( STDERR, "Usage: php tools/examples.php /path/to/test-wordpress\n" );
	exit( 2 );
}
require "$root/wp-load.php";
require dirname( __DIR__ ) . '/wordpress/tests/support.php';

$docs   = dirname( __DIR__ ) . '/docs';
$server = start_server( $root );
fresh();

/** One documented request and the response it actually got. */
function example( Browser $browser, $who, $title, $path, $body, array $keep = array() ) {
	list( $status, $result ) = $browser->post( $path, $body );
	if ( $keep ) {
		$result = array_intersect_key( $result, array_flip( $keep ) );
	}
	$json = static fn( $value ) => wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	return array(
		"### $title",
		'',
		"Account: $who.",
		'',
		"`POST /wp-json/shasta/v1$path`",
		'```json',
		$json( (object) $body ),
		'```',
		"Response $status:",
		'```json',
		$json( $result ),
		'```',
		'',
	);
}

$manager = Browser::demo( 'manager' );
$billing = Browser::demo( 'billing' );
$keep    = array( 'ref', 'status', 'driver', 'vehicle', 'rate_usd' );
$quote   = quote_request( array( 'customer' => 'Cedar Bend Foods', 'pickup_on' => '2030-06-25', 'due_on' => '2030-06-26' ) );

$api = array(
	'# API and integration',
	'',
	'[Overview](../README.md) · [Account contract](portals.md)',
	'',
	'Every route is under `/wp-json/shasta/v1`. Sign in first and send the REST nonce in the `X-WP-Nonce` header. The request and response captures below come from `tools/examples.php` against a fresh test site.',
	'',
	'| Method and path | Purpose |',
	'|---|---|',
	'| POST /login | Sign in with the username, password and selected portal |',
	'| GET /session | The current account, role and portal |',
	'| POST /logout | End the session |',
	'| GET /shipments | Confirmed shipments of the signed-in customer |',
	'| GET /shipments/{ref} | One owned load with proof of delivery and invoice if present |',
	'| GET /loads, /loads/{id} | Loads; one load includes its history |',
	'| GET /resources | Planning date, roles, planning limits, drivers, trucks |',
	'| GET /dashboard | KPI report |',
	'| GET /compliance | Document register and rule catalogue |',
	'| GET /exceptions, /notifications, /audit, /webhooks | Controls and evidence |',
	'| POST /loads | Quote intake |',
	'| POST /loads/{id}/{quote,book,assign,dispatch,deliver,invoice,cancel} | Workflow step |',
	'| POST /exceptions/{id}/resolve | Resolve or accept, with a note |',
	'| POST /documents/{driver,vehicle}/{id}/renew | Extend a dated record with `expires_on`. Compliance owns driver documents and Fleet owns truck documents. |',
	'| POST /sweep | Daily check |',
	'',
	'A renewal returns the document ID and new date. The wrong role gets 403. A date that is invalid or does not extend the record gets 422. Dispatch retries the assignment after a renewal.',
	'',
	'## Examples',
	'',
);
$api = array_merge( $api, example( $manager, 'Operations Manager', 'Quote intake', '/loads', $quote, $keep ) );
$id  = (int) db_value( 'SELECT MAX(id) FROM {loads}' );
$manager->post( "/loads/$id/quote", array( 'rate_usd' => 1100 ) );
$manager->post( "/loads/$id/book" );
$api = array_merge(
	$api,
	example( $manager, 'Operations Manager', 'Refused assignment', "/loads/$id/assign", array( 'driver_id' => 3, 'vehicle_id' => 3 ) ),
	example( $manager, 'Operations Manager', 'Eligible assignment', "/loads/$id/assign", array( 'driver_id' => 1, 'vehicle_id' => 1 ), $keep ),
	example( $billing, 'Billing', 'Role refused', "/loads/$id/dispatch", array() )
);

Shasta_Freight_Webhooks::deliver();
$hooks = $manager->get( '/webhooks' )[1];
$api   = array_merge(
	$api,
	array(
		'## Customer proof and invoice',
		'',
		'Before booking, a quote request has no tracking entry. Status and proof come from the load record, and invoice fields come from a left join. A customer refreshes to see a change made in another browser.',
		'',
		'| Operation | Result |',
		'|---|---|',
		'| Anonymous register lookup | 401 |',
		'| An account asks for another shipper’s reference | 404, the same as an unknown shipment |',
		'| A shipper asks for the audit history | 403 |',
		'| Employee sign-in with a customer account | 401 |',
		'| A write with no nonce | 401 or 403 |',
		'| Dispatch marks a load delivered with proof | 200. The customer sees the proof reference. |',
		'| Billing issues the invoice | 200. The customer sees the invoice number, dates and amount. |',
		'',
		'## Webhooks',
		'',
		'Each event is written to an outbox in the same transaction as the change. It is signed and delivered to the built-in receiver with these headers. The `shasta_freight_webhook_url` filter can point delivery at an HTTPS address. No live system is connected.',
		'',
		'| Header | Meaning |',
		'|---|---|',
		'| X-Demo-Event | Event name |',
		'| X-Demo-Delivery | Outbox id |',
		'| X-Demo-Signature | `sha256=` HMAC of the body with the site’s webhook secret |',
		'',
		'A failed delivery stays pending and is marked failed after three attempts.',
		'',
		'One delivery as the receiver stored it:',
		'```json',
		wp_json_encode( $hooks['received'][0], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
		'```',
		'',
	)
);
file_put_contents( "$docs/api.md", implode( "\n", $api ) );

fresh();
$model = array(
	'# Data model and reporting SQL',
	'',
	'![Entity relationships](../gallery/D03-erd.svg)',
	'',
	'MySQL or MariaDB, 13 tables under the WordPress table prefix ([schema](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-schema.php)). Foreign keys, unique and check constraints hold the basics. Triggers refuse updates and deletes on the audit table where the host allows them. Results below come from the sample records.',
	'',
	'## Who can read an invoice?',
	'',
	'Each customer account is a WordPress user tied to one customer record. Each load has zero or one invoice. The register uses a left join, so a shipment is visible before billing. A detail request combines the signed-in customer’s ID with the requested reference. Removing that ownership condition would expose another account.',
	'',
	'See [the query](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-rest-api.php) and [the propagation test](../wordpress/tests/test-api.php).',
	'',
);
foreach ( array(
	'customer_revenue' => 'Revenue and rate per mile by customer',
	'driver_activity'  => 'Loads, miles and late deliveries by driver',
	'documents_due'    => 'Documents expired or due within 60 days',
	'exception_aging'  => 'Open exceptions by rule and owner',
) as $name => $title ) {
	$sql  = Shasta_Freight_Reports::QUERIES[ $name ];
	$rows = Shasta_Freight_DB::rows( $sql, ...array_fill( 0, substr_count( $sql, '%s' ), AS_OF ) );
	$head = array_keys( $rows[0] );
	array_push( $model, "## $title", '```sql', preg_replace( '/^\t\t\t/m', '', $sql ), '```', '', '| ' . implode( ' | ', $head ) . ' |', '|' . str_repeat( '---|', count( $head ) ) );
	foreach ( $rows as $row ) {
		$model[] = '| ' . implode( ' | ', $row ) . ' |';
	}
	$model[] = '';
}
file_put_contents( "$docs/data-model.md", implode( "\n", $model ) );

proc_terminate( $server );
fresh( current_time( 'Y-m-d' ) );
echo "wrote docs/api.md and docs/data-model.md\n";
