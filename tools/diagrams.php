<?php
/**
 * Draw the four diagrams as SVG (no dependencies).
 *
 *     php tools/diagrams.php
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

const INK = '#212121';
const LINE = '#8793a1';
const BLUE = '#013a71';
const RED = '#a4262c';
const AMBER = '#8a5a00';

/** A very small SVG writer. */
class Svg {
	public $parts = array();

	public function __construct( $w, $h, $title ) {
		$this->parts = array(
			"<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $w $h\" width=\"$w\" height=\"$h\" "
			. 'font-family="Segoe UI, system-ui, sans-serif" font-size="13" fill="' . INK . '" role="img" aria-label="' . escape( $title ) . '">',
			'<defs><marker id="a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">'
			. '<path d="M0 0L10 5L0 10z" fill="' . LINE . '"/></marker></defs>',
			"<rect width=\"$w\" height=\"$h\" fill=\"#fff\"/>",
		);
		$this->text( 20, 30, $title, 18, 600, 'start' );
	}

	public function text( $x, $y, $value, $size = 13, $weight = 400, $anchor = 'middle', $fill = INK ) {
		$this->parts[] = "<text x=\"$x\" y=\"$y\" font-size=\"$size\" font-weight=\"$weight\" text-anchor=\"$anchor\" fill=\"$fill\">" . escape( $value ) . '</text>';
	}

	public function box( $x, $y, $w, $h, $lines, $stroke = BLUE, $fill = '#f3f7fb' ) {
		$this->parts[] = "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"8\" fill=\"$fill\" stroke=\"$stroke\" stroke-width=\"1.5\"/>";
		$top           = $y + $h / 2 - ( count( $lines ) - 1 ) * 8 + 4;
		foreach ( $lines as $i => $line ) {
			$this->text( $x + $w / 2, $top + $i * 16, $line, 13, 0 === $i ? 600 : 400 );
		}
	}

	public function arrow( $points, $dashed = false ) {
		$path          = 'M' . implode( ' L', array_map( static fn( $p ) => "$p[0] $p[1]", $points ) );
		$dash          = $dashed ? ' stroke-dasharray="5 4"' : '';
		$this->parts[] = "<path d=\"$path\" fill=\"none\" stroke=\"" . LINE . "\" stroke-width=\"1.5\" marker-end=\"url(#a)\"$dash/>";
	}

	public function path( $d ) {
		$this->parts[] = "<path d=\"$d\" stroke=\"" . LINE . '" fill="none"/>';
	}

	public function save( $name ) {
		file_put_contents( dirname( __DIR__ ) . "/gallery/$name", implode( "\n", array_merge( $this->parts, array( "</svg>\n" ) ) ) );
	}
}

function escape( $value ) {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
}

function workflow() {
	$s     = new Svg( 1190, 552, 'From employee authorization to customer visibility' );
	$steps = array(
		array( 'Quote', 'check and price' ),
		array( 'Booking', 'confirm rate' ),
		array( 'Compliance gate', 'R01–13 · W01–02' ),
		array( 'Assignment', 'driver + truck' ),
		array( 'Dispatch', 'recheck records' ),
		array( 'Delivery', 'POD required' ),
		array( 'Invoice', 'net 30 days' ),
	);
	foreach ( $steps as $i => $step ) {
		$x    = 20 + $i * 167;
		$gate = 'Compliance gate' === $step[0];
		$s->box( $x, 80, 146, 62, $step, $gate ? RED : BLUE, $gate ? '#fdf3f3' : '#f3f7fb' );
		if ( $i ) {
			$s->arrow( array( array( $x - 21, 111 ), array( $x - 2, 111 ) ) );
		}
	}
	$s->box( 300, 210, 250, 70, array( 'Hard stop', 'state unchanged,', 'refusal is audited' ), RED, '#fff' );
	$s->box( 600, 210, 250, 70, array( 'Warning', 'work continues; owner', 'resolves or accepts' ), AMBER, '#fff9ec' );
	$s->arrow( array( array( 390, 144 ), array( 390, 208 ) ) );
	$s->arrow( array( array( 450, 144 ), array( 450, 176 ), array( 700, 176 ), array( 700, 208 ) ) );
	$s->arrow( array( array( 730, 144 ), array( 730, 160 ), array( 490, 160 ), array( 490, 208 ) ), true );
	$s->box( 400, 320, 350, 50, array( 'Exception with owner and due date', 'see diagram D04' ) );
	$s->arrow( array( array( 425, 282 ), array( 425, 318 ) ) );
	$s->arrow( array( array( 725, 282 ), array( 725, 318 ) ) );
	$lanes = array(
		array( 'Employee sign-in', 'Dispatch prices and books', 'Compliance and Fleet renew' ),
		array( 'Assignment and dispatch', 'Check the same driver and truck', 'at assignment and pickup' ),
		array( 'Delivery and billing', 'Dispatch enters proof', 'Billing creates one invoice' ),
		array( 'Customer sign-in', 'Read current milestones', 'Only for the account owner' ),
	);
	foreach ( $lanes as $i => $lines ) {
		$x = 24 + $i * 292;
		$s->box( $x, 410, 250, 82, $lines );
		if ( $i ) {
			$s->arrow( array( array( $x - 40, 451 ), array( $x - 2, 451 ) ) );
		}
	}
	$s->text( 24, 525, 'Shippers review quote details in the browser. Dispatch enters a separate request. Customer tracking starts at booking.', 13, 400, 'start' );
	$s->save( 'D01-workflow.svg' );
}

function exceptions() {
	$s = new Svg( 1000, 420, 'Exception ownership, escalation and corrective action' );
	$s->box( 30, 80, 200, 70, array( 'Opened', 'rule, load, message', 'owner role, due date' ) );
	$s->box( 290, 80, 200, 70, array( 'Owner acts', 'Compliance, Fleet,', 'Dispatch or Ops Manager' ) );
	$s->box( 30, 210, 200, 70, array( 'Overdue', 'block: after 1 day', 'warning: after 7 days' ), AMBER, '#fff9ec' );
	$s->box( 290, 210, 200, 70, array( 'Escalated once', 'Operations Manager', 'notified' ), AMBER, '#fff9ec' );
	$s->box( 590, 70, 370, 80, array( 'Hard stop · corrective action', 'renew records or change the pairing,', 'then retry the same load' ), RED, '#fdf3f3' );
	$s->box( 590, 190, 370, 70, array( 'Check current records again', 'pass: block exceptions close' ), RED, '#fdf3f3' );
	$s->box( 590, 310, 370, 70, array( 'Warning: resolve or accept', 'a written note is required' ), AMBER, '#fff9ec' );
	foreach ( array(
		array( array( 232, 115 ), array( 288, 115 ) ),
		array( array( 130, 152 ), array( 130, 208 ) ),
		array( array( 232, 245 ), array( 288, 245 ) ),
		array( array( 390, 208 ), array( 390, 152 ) ),
		array( array( 492, 105 ), array( 588, 105 ) ),
		array( array( 775, 152 ), array( 775, 188 ) ),
		array( array( 492, 135 ), array( 540, 135 ), array( 540, 345 ), array( 588, 345 ) ),
	) as $points ) {
		$s->arrow( $points );
	}
	$s->text( 30, 405, 'Recording a resolution on a hard stop never lifts the gate.', 13, 400, 'start', LINE );
	$s->save( 'D04-exceptions.svg' );
}

function architecture() {
	$s = new Svg( 1120, 560, 'Portal access and event delivery' );
	$s->text( 22, 56, 'The browser chooses an entry point. The server determines the role and owner from the signed-in account.', 13, 400, 'start', LINE );
	foreach ( array(
		array( 25, 216, array( 'WordPress theme', 'Quote review', 'Login menu' ) ),
		array( 309, 215, array( 'POST shasta/v1/login', 'WordPress password hash', 'Portal check + throttling' ) ),
		array( 589, 215, array( 'Permission check', 'Sign-in cookie + REST nonce', 'Role or customer ID' ) ),
		array( 869, 222, array( 'WordPress session', 'One-hour lifetime', 'Ended at sign-out' ) ),
	) as $column ) {
		list( $x, $w, $lines ) = $column;
		$s->box( $x, 90, $w, 82, $lines );
		if ( 25 !== $x ) {
			$s->arrow( array( array( $x - 63, 131 ), array( $x - 3, 131 ) ) );
		}
	}
	$s->box( 44, 246, 265, 100, array( 'Employee Portal', 'Role checks on changes', 'Renewals, assignment, delivery', 'and billing' ) );
	$s->box( 440, 246, 257, 100, array( 'Customer Portal', 'Read-only shipment API', 'Check owner and load reference', 'Return only customer fields' ) );
	$s->box( 828, 246, 255, 100, array( 'Signature verification', 'HMAC-SHA256 verification', 'Built-in receiver by default' ) );
	$s->arrow( array( array( 669, 174 ), array( 669, 205 ), array( 175, 205 ), array( 175, 244 ) ) );
	$s->arrow( array( array( 617, 205 ), array( 617, 244 ) ) );
	$s->box( 44, 422, 255, 83, array( 'Workflow service', 'Document and schedule rules', 'Authorized state changes' ) );
	$s->box( 440, 422, 257, 83, array( 'MySQL · 13 tables', 'Loads, audit events, invoices', 'and event outbox' ) );
	$s->box( 828, 422, 255, 83, array( 'Webhook sender', 'Signs each event', 'Records delivery attempts' ) );
	$s->arrow( array( array( 175, 348 ), array( 175, 420 ) ) );
	$s->arrow( array( array( 301, 463 ), array( 438, 463 ) ) );
	$s->arrow( array( array( 568, 348 ), array( 568, 420 ) ) );
	$s->arrow( array( array( 699, 463 ), array( 826, 463 ) ) );
	$s->arrow( array( array( 952, 420 ), array( 952, 348 ) ) );
	$s->text( 370, 453, 'transaction' );
	$s->text( 761, 453, 'outbox' );
	$s->text( 580, 386, 'scoped query', 13, 400, 'start' );
	$s->text( 25, 536, 'Customers and staff read the same shipment records from one database. No external service is required.', 13, 400, 'start', LINE );
	$s->save( 'D02-architecture.svg' );
}

function entity( Svg $s, $x, $y, $name, $fields, $w = 210 ) {
	$h             = 34 + 17 * count( $fields );
	$s->parts[]    = "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"6\" fill=\"#fff\" stroke=\"" . BLUE . '"/>'
		. "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"26\" rx=\"6\" fill=\"#e6eef7\"/>";
	$s->text( $x + $w / 2, $y + 18, $name, 13, 600 );
	foreach ( $fields as $i => $field ) {
		$s->text( $x + 10, $y + 44 + $i * 17, $field, 12, 400, 'start' );
	}
}

/** A line from the "one" side to a crow's foot on the "many" side. */
function many( Svg $s, $one, $to ) {
	$s->path( "M$one[0] $one[1] L$to[0] $to[1]" );
	$dx = $to[0] - $one[0];
	$dy = $to[1] - $one[1];
	$n  = sqrt( $dx * $dx + $dy * $dy );
	$ux = $dx / $n;
	$uy = $dy / $n;
	$bx = round( $to[0] - $ux * 14, 2 );
	$by = round( $to[1] - $uy * 14, 2 );
	foreach ( array( -7, 7 ) as $side ) {
		$s->path( "M$bx $by L" . round( $to[0] - $uy * $side, 2 ) . ' ' . round( $to[1] + $ux * $side, 2 ) );
	}
}

function erd() {
	$s = new Svg( 1100, 784, 'Entity relationships (crow’s foot = many, single bar = at most one)' );
	entity( $s, 30, 60, 'drivers', array( 'id PK', 'name UNIQUE', 'active 0/1' ) );
	entity( $s, 30, 190, 'driver_documents', array( 'driver_id FK', 'doc_type CHECK (4 types)', 'UNIQUE (driver_id, doc_type)' ) );
	entity( $s, 30, 330, 'duty_days', array( 'PK (driver_id, day)', 'on_duty_hours 0..24' ) );
	entity( $s, 860, 60, 'vehicles', array( 'id PK', 'unit UNIQUE', 'in_service 0/1' ) );
	entity( $s, 860, 190, 'vehicle_documents', array( 'vehicle_id FK', 'doc_type CHECK (3 types)', 'UNIQUE (vehicle_id, doc_type)' ) );
	entity( $s, 445, 160, 'loads', array( 'id PK, ref UNIQUE', 'customer_id FK', 'driver_id FK, vehicle_id FK', 'origin, destination, miles', 'weight_lb, commodity', 'pickup_on, due_on, rate_usd', 'status CHECK (8 states), pod_ref' ) );
	entity( $s, 445, 50, 'customers', array( 'id PK', 'name UNIQUE' ) );
	entity( $s, 30, 460, 'exceptions', array( 'load_id FK', 'rule_code, severity, owner_role', 'due_on, escalation_level', 'status, resolution' ) );
	entity( $s, 300, 460, 'audit_events', array( 'load_id FK', 'actor, role, action, detail', 'prev_hash, hash UNIQUE' ) );
	entity( $s, 570, 460, 'invoices', array( 'load_id FK (unique)', 'number, amount_usd', 'issued_on, due_on' ) );
	entity( $s, 840, 460, 'notifications', array( 'load_id FK', 'role, message', 'dedupe_key' ) );
	entity( $s, 840, 330, 'webhook_outbox', array( 'event, payload', 'status, attempts' ), 230 );
	entity( $s, 840, 550, 'webhook_inbox', array( 'delivery, payload' ), 230 );
	many( $s, array( 135, 145 ), array( 135, 190 ) );
	many( $s, array( 240, 90 ), array( 445, 210 ) );
	$s->path( 'M30 90 L14 90 L14 360' );
	many( $s, array( 14, 360 ), array( 30, 360 ) );
	many( $s, array( 965, 145 ), array( 965, 190 ) );
	many( $s, array( 860, 90 ), array( 655, 210 ) );
	many( $s, array( 550, 118 ), array( 550, 160 ) );
	many( $s, array( 480, 313 ), array( 135, 460 ) );
	many( $s, array( 505, 313 ), array( 405, 460 ) );
	$s->path( 'M595 313 L675 460 M664 453 L680 445' ); // A load has at most one invoice.
	many( $s, array( 640, 313 ), array( 945, 460 ) );
	$s->box( 30, 636, 300, 96, array( 'Account and session', 'WordPress users, outside the 13 tables', 'Staff role or customer ID', 'Passwords hashed by WordPress' ) );
	$s->box( 401, 636, 300, 96, array( 'Customer query', 'loads.customer_id = signed-in customer', 'AND loads.ref = requested ref', 'LEFT JOIN invoices ON load_id' ) );
	$s->box( 772, 636, 300, 96, array( 'Visible tracking data', 'Route, dates and shipment status', 'Proof reference at delivery', 'Invoice after billing' ) );
	$s->arrow( array( array( 332, 684 ), array( 399, 684 ) ) );
	$s->arrow( array( array( 703, 684 ), array( 770, 684 ) ) );
	$s->text( 550, 760, 'One invoice at most per load. The customer view reads the original records without copying them.', 13, 400, 'middle', LINE );
	$s->save( 'D03-erd.svg' );
}

workflow();
architecture();
erd();
exceptions();
