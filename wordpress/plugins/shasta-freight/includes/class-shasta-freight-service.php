<?php
/**
 * Workflow: every change of state goes through here and is audited.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Business operations as of one date.
 */
class Shasta_Freight_Service {

	const ROLES = array( 'Dispatch', 'Compliance', 'Fleet', 'Operations Manager', 'Billing' );

	/** Action: from statuses, to status, roles allowed. */
	const TRANSITIONS = array(
		'quote'    => array( array( 'REQUESTED' ), 'QUOTED', array( 'Dispatch', 'Operations Manager' ) ),
		'book'     => array( array( 'QUOTED' ), 'BOOKED', array( 'Dispatch', 'Operations Manager' ) ),
		'assign'   => array( array( 'BOOKED', 'ASSIGNED' ), 'ASSIGNED', array( 'Dispatch', 'Operations Manager' ) ),
		'dispatch' => array( array( 'ASSIGNED' ), 'DISPATCHED', array( 'Dispatch', 'Operations Manager' ) ),
		'deliver'  => array( array( 'DISPATCHED' ), 'DELIVERED', array( 'Dispatch', 'Operations Manager' ) ),
		'invoice'  => array( array( 'DELIVERED' ), 'INVOICED', array( 'Billing', 'Operations Manager' ) ),
		'cancel'   => array( array( 'REQUESTED', 'QUOTED', 'BOOKED', 'ASSIGNED' ), 'CANCELLED', array( 'Operations Manager' ) ),
	);

	const PAYMENT_TERMS_DAYS = 30;

	/** @var string Current date, Y-m-d. */
	private $as_of;

	/**
	 * @param string $as_of Current date, Y-m-d.
	 */
	public function __construct( $as_of ) {
		$this->as_of = $as_of;
	}

	/**
	 * Date arithmetic on Y-m-d strings.
	 *
	 * @param string $date Start.
	 * @param int    $days Offset.
	 * @return string
	 */
	public static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( sprintf( '%s UTC %+d days', $date, $days ) ) );
	}

	/**
	 * Required text field.
	 *
	 * @param array  $data  Request.
	 * @param string $key   Field.
	 * @param int    $limit Maximum length.
	 * @return string
	 * @throws Shasta_Freight_Rejected When missing or too long.
	 */
	private static function text( array $data, $key, $limit = 120 ) {
		$value = $data[ $key ] ?? null;
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw new Shasta_Freight_Rejected( "'$key' is required" );
		}
		$value = trim( $value );
		if ( mb_strlen( $value ) > $limit ) {
			throw new Shasta_Freight_Rejected( "'$key' is longer than $limit characters" );
		}
		return $value;
	}

	/**
	 * Required number within bounds.
	 *
	 * @param array  $data    Request.
	 * @param string $key     Field.
	 * @param int    $low     Minimum.
	 * @param int    $high    Maximum.
	 * @param bool   $integer Whole numbers only.
	 * @return int|float
	 * @throws Shasta_Freight_Rejected When invalid.
	 */
	private static function number( array $data, $key, $low, $high, $integer = true ) {
		$value = $data[ $key ] ?? null;
		if ( ( ! is_int( $value ) && ! is_float( $value ) ) || $value < $low || $value > $high ) {
			throw new Shasta_Freight_Rejected( "'$key' must be a number between $low and $high" );
		}
		if ( $integer && (float) (int) $value !== (float) $value ) {
			throw new Shasta_Freight_Rejected( "'$key' must be a whole number" );
		}
		return $integer ? (int) $value : (float) $value;
	}

	/**
	 * Required Y-m-d date.
	 *
	 * @param array  $data Request.
	 * @param string $key  Field.
	 * @return string
	 * @throws Shasta_Freight_Rejected When invalid.
	 */
	private static function date( array $data, $key ) {
		$value = self::text( $data, $key, 10 );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			throw new Shasta_Freight_Rejected( "'$key' must be a date in YYYY-MM-DD form" );
		}
		return $value;
	}

	// Audit, notifications, webhooks.

	/**
	 * Append to the hash-chained audit trail.
	 *
	 * @param string   $actor   Who.
	 * @param string   $role    In which role.
	 * @param string   $action  What.
	 * @param int|null $load_id Load.
	 * @param string   $detail  Detail.
	 */
	public function audit( $actor, $role, $action, $load_id, $detail ) {
		$prev = Shasta_Freight_DB::value( 'SELECT hash FROM {audit_events} ORDER BY id DESC LIMIT 1' ) ?? str_repeat( '0', 64 );
		$at   = $this->now();
		Shasta_Freight_DB::query(
			'INSERT INTO {audit_events} (at, actor, role, action, load_id, detail, prev_hash, hash) VALUES (%s,%s,%s,%s,%d,%s,%s,%s)',
			$at,
			$actor,
			$role,
			$action,
			$load_id,
			$detail,
			$prev,
			self::digest( $prev, $at, $actor, $role, $action, $load_id, $detail )
		);
	}

	/**
	 * Demo date plus the current time of day.
	 *
	 * @return string
	 */
	private function now() {
		return $this->as_of . 'T' . current_time( 'H:i:s' );
	}

	/**
	 * Queue a notification for a role. A repeated key is ignored.
	 *
	 * @param string      $role    Recipient role.
	 * @param int|null    $load_id Load.
	 * @param string      $message Text.
	 * @param string|null $key     De-duplication key.
	 * @return int Rows added.
	 */
	public function notify( $role, $load_id, $message, $key = null ) {
		return Shasta_Freight_DB::query( 'INSERT IGNORE INTO {notifications} (at, role, load_id, message, dedupe_key) VALUES (%s,%s,%d,%s,%s)', $this->now(), $role, $load_id, $message, $key );
	}

	/**
	 * Queue a webhook event in the current transaction.
	 *
	 * @param string $event   Name.
	 * @param array  $payload Data.
	 */
	public function emit( $event, array $payload ) {
		$payload = array( 'event' => $event ) + $payload;
		ksort( $payload );
		Shasta_Freight_DB::query( 'INSERT INTO {webhook_outbox} (event, payload) VALUES (%s,%s)', $event, wp_json_encode( $payload ) );
	}

	// Exceptions.

	/**
	 * Open an exception for a finding unless the same one is already open.
	 *
	 * @param int|null $load_id Load.
	 * @param array    $finding Finding.
	 * @return int Exception id.
	 */
	public function raise_exception( $load_id, array $finding ) {
		$existing = Shasta_Freight_DB::value( "SELECT id FROM {exceptions} WHERE load_id <=> %d AND rule_code = %s AND message = %s AND status = 'OPEN'", $load_id, $finding['code'], $finding['message'] );
		if ( $existing ) {
			return $existing;
		}
		$owner = Shasta_Freight_Rules::OWNER_BY_RULE[ $finding['code'] ];
		$due   = self::add_days( $this->as_of, 'BLOCK' === $finding['severity'] ? 1 : 7 );
		Shasta_Freight_DB::query(
			'INSERT INTO {exceptions} (load_id, rule_code, severity, message, owner_role, opened_on, due_on) VALUES (%d,%s,%s,%s,%s,%s,%s)',
			$load_id,
			$finding['code'],
			$finding['severity'],
			$finding['message'],
			$owner,
			$this->as_of,
			$due
		);
		$id = Shasta_Freight_DB::insert_id();
		$this->notify( $owner, $load_id, "{$finding['severity']}: {$finding['message']}" );
		$this->emit(
			'exception.opened',
			array(
				'rule'     => $finding['code'],
				'severity' => $finding['severity'],
				'load_id'  => $load_id,
			)
		);
		return $id;
	}

	/**
	 * Close a load's open blocks once its gate passes.
	 *
	 * @param int    $load_id    Load.
	 * @param string $resolution Why.
	 * @param string $actor      Who.
	 */
	private function close_load_exceptions( $load_id, $resolution, $actor ) {
		Shasta_Freight_DB::query( "UPDATE {exceptions} SET status='RESOLVED', resolution=%s, closed_by=%s, closed_on=%s WHERE load_id=%d AND status='OPEN' AND severity='BLOCK'", $resolution, $actor, $this->as_of, $load_id );
	}

	/**
	 * Owner or manager closes an exception. A warning is accepted as a risk; a block is
	 * only resolved, never waived, because the gate runs again from the records.
	 *
	 * @param int    $id    Exception.
	 * @param array  $data  Needs "resolution".
	 * @param string $actor Who.
	 * @param string $role  In which role.
	 * @return array
	 */
	public function resolve_exception( $id, array $data, $actor, $role ) {
		$note = self::text( $data, 'resolution', 300 );
		return Shasta_Freight_DB::transaction(
			function () use ( $id, $note, $actor, $role ) {
				$row = Shasta_Freight_DB::row( 'SELECT * FROM {exceptions} WHERE id = %d', $id );
				if ( ! $row ) {
					throw new Shasta_Freight_Rejected( 'No such exception', 404 );
				}
				if ( 'OPEN' !== $row['status'] ) {
					throw new Shasta_Freight_Rejected( 'That exception is already closed', 409 );
				}
				if ( $role !== $row['owner_role'] && 'Operations Manager' !== $role ) {
					throw new Shasta_Freight_Rejected( "Only {$row['owner_role']} or the Operations Manager can close this", 403 );
				}
				$status = 'WARN' === $row['severity'] ? 'ACCEPTED' : 'RESOLVED';
				Shasta_Freight_DB::query( 'UPDATE {exceptions} SET status=%s, resolution=%s, closed_by=%s, closed_on=%s WHERE id=%d', $status, $note, $actor, $this->as_of, $id );
				$this->audit( $actor, $role, 'exception.' . strtolower( $status ), $row['load_id'], "{$row['rule_code']}: $note" );
				return array(
					'id'     => (int) $id,
					'status' => $status,
				);
			}
		);
	}

	/**
	 * Daily control: flag documents about to lapse and escalate overdue exceptions.
	 *
	 * @param string $actor Who.
	 * @param string $role  In which role.
	 * @return array Counts.
	 */
	public function sweep( $actor, $role ) {
		return Shasta_Freight_DB::transaction(
			function () use ( $actor, $role ) {
				$flagged = 0;
				$horizon = self::add_days( $this->as_of, Shasta_Freight_Rules::EXPIRY_WARNING_DAYS );
				$rows    = Shasta_Freight_DB::rows(
					"SELECT d.name AS owner, x.doc_type, x.expires_on, 'Compliance' AS role
					   FROM {driver_documents} x JOIN {drivers} d ON d.id=x.driver_id
					  WHERE d.active = 1 AND x.expires_on <= %s
					 UNION ALL
					 SELECT v.unit, x.doc_type, x.expires_on, 'Fleet'
					   FROM {vehicle_documents} x JOIN {vehicles} v ON v.id=x.vehicle_id
					  WHERE x.expires_on <= %s",
					$horizon,
					$horizon
				);
				foreach ( $rows as $row ) {
					$state    = $row['expires_on'] < $this->as_of ? 'EXPIRED' : 'expires';
					$flagged += $this->notify(
						$row['role'],
						null,
						"{$row['owner']}: {$row['doc_type']} $state {$row['expires_on']}",
						"doc:{$row['owner']}:{$row['doc_type']}:{$row['expires_on']}:$state"
					);
				}
				$overdue = Shasta_Freight_DB::rows( "SELECT * FROM {exceptions} WHERE status='OPEN' AND due_on < %s AND escalation_level = 0", $this->as_of );
				foreach ( $overdue as $row ) {
					Shasta_Freight_DB::query( 'UPDATE {exceptions} SET escalation_level = 1 WHERE id = %d', $row['id'] );
					$this->notify( 'Operations Manager', $row['load_id'], "ESCALATED: {$row['rule_code']} overdue since {$row['due_on']} (owner {$row['owner_role']})" );
					$this->audit( $actor, $role, 'exception.escalated', $row['load_id'], $row['rule_code'] );
					$this->emit(
						'exception.escalated',
						array(
							'rule'    => $row['rule_code'],
							'load_id' => $row['load_id'],
						)
					);
				}
				return array(
					'documents_flagged'    => $flagged,
					'exceptions_escalated' => count( $overdue ),
				);
			}
		);
	}

	// Loads.

	/**
	 * Validate and record a new load request.
	 *
	 * @param array  $data  Request.
	 * @param string $actor Who.
	 * @param string $role  In which role.
	 * @return array Load.
	 */
	public function intake( array $data, $actor, $role ) {
		$pickup = self::date( $data, 'pickup_on' );
		$due    = self::date( $data, 'due_on' );
		if ( $pickup < $this->as_of ) {
			throw new Shasta_Freight_Rejected( "'pickup_on' cannot be in the past" );
		}
		if ( $due < $pickup ) {
			throw new Shasta_Freight_Rejected( 'Delivery date cannot be before pickup date' );
		}
		$origin      = self::text( $data, 'origin' );
		$destination = self::text( $data, 'destination' );
		if ( mb_strtolower( $origin ) === mb_strtolower( $destination ) ) {
			throw new Shasta_Freight_Rejected( 'Origin and destination must differ' );
		}
		$miles     = self::number( $data, 'miles', 1, 3500 );
		$weight    = self::number( $data, 'weight_lb', 1, 80000 );
		$commodity = self::text( $data, 'commodity' );
		$customer  = self::text( $data, 'customer' );
		$load_id   = Shasta_Freight_DB::transaction(
			function () use ( $customer, $origin, $destination, $miles, $weight, $commodity, $pickup, $due, $actor, $role ) {
				$customer_id = Shasta_Freight_DB::value( 'SELECT id FROM {customers} WHERE name=%s', $customer );
				if ( ! $customer_id ) {
					Shasta_Freight_DB::query( 'INSERT INTO {customers} (name) VALUES (%s)', $customer );
					$customer_id = Shasta_Freight_DB::insert_id();
				}
				$number = (int) Shasta_Freight_DB::value( 'SELECT COALESCE(MAX(id), 0) + 1 FROM {loads}' );
				$ref    = sprintf( 'LD-%04d', $number );
				Shasta_Freight_DB::query(
					"INSERT INTO {loads} (ref, customer_id, origin, destination, miles, weight_lb, commodity, pickup_on, due_on, status)
					 VALUES (%s,%d,%s,%s,%d,%d,%s,%s,%s,'REQUESTED')",
					$ref,
					$customer_id,
					$origin,
					$destination,
					$miles,
					$weight,
					$commodity,
					$pickup,
					$due
				);
				$load_id = Shasta_Freight_DB::insert_id();
				$this->audit( $actor, $role, 'load.intake', $load_id, "$ref $origin to $destination" );
				$this->emit( 'load.requested', array( 'ref' => $ref ) );
				return $load_id;
			}
		);
		return $this->load( $load_id );
	}

	/**
	 * One load with its customer, driver, truck and invoice.
	 *
	 * @param int $id Load.
	 * @return array
	 * @throws Shasta_Freight_Rejected When unknown.
	 */
	public function load( $id ) {
		$row = Shasta_Freight_DB::row(
			'SELECT l.*, c.name AS customer, d.name AS driver, v.unit AS vehicle, i.number AS invoice, i.issued_on AS billed_on
			   FROM {loads} l JOIN {customers} c ON c.id=l.customer_id
			   LEFT JOIN {drivers} d ON d.id=l.driver_id
			   LEFT JOIN {vehicles} v ON v.id=l.vehicle_id
			   LEFT JOIN {invoices} i ON i.load_id=l.id
			  WHERE l.id=%d',
			$id
		);
		if ( ! $row ) {
			throw new Shasta_Freight_Rejected( 'No such load', 404 );
		}
		return $row;
	}

	/**
	 * Record a renewed driver (Compliance) or truck (Fleet) document.
	 *
	 * @param string $kind  "driver" or "vehicle".
	 * @param int    $id    Document.
	 * @param array  $data  Needs "expires_on".
	 * @param string $actor Who.
	 * @param string $role  In which role.
	 * @return array
	 */
	public function renew( $kind, $id, array $data, $actor, $role ) {
		list( $table, $owner ) = 'driver' === $kind ? array( 'driver_documents', 'Compliance' ) : array( 'vehicle_documents', 'Fleet' );
		if ( $role !== $owner ) {
			throw new Shasta_Freight_Rejected( "Switch to $owner to record this renewal", 403 );
		}
		$expires = self::date( $data, 'expires_on' );
		if ( $expires !== $data['expires_on'] || $expires > '9999-11-01' ) {
			throw new Shasta_Freight_Rejected( 'Use a calendar date in YYYY-MM-DD format within the supported range' );
		}
		if ( $expires <= $this->as_of ) {
			throw new Shasta_Freight_Rejected( 'The new expiry must be after the demo date' );
		}
		return Shasta_Freight_DB::transaction(
			function () use ( $kind, $table, $id, $expires, $actor, $role ) {
				$old = Shasta_Freight_DB::row( "SELECT * FROM {{$table}} WHERE id=%d", $id );
				if ( ! $old ) {
					throw new Shasta_Freight_Rejected( 'Unknown document', 404 );
				}
				if ( ! $old['expires_on'] || $expires <= $old['expires_on'] ) {
					throw new Shasta_Freight_Rejected( 'Renewal must extend an existing expiry' );
				}
				Shasta_Freight_DB::query( "UPDATE {{$table}} SET issued_on=%s, expires_on=%s WHERE id=%d", $this->as_of, $expires, $id );
				$subject = $old[ $kind . '_id' ];
				$this->audit( $actor, $role, 'document.renewed', null, "$kind $subject {$old['doc_type']} issued {$old['issued_on']} expires {$old['expires_on']} -> issued {$this->as_of} expires $expires" );
				return array(
					'id'         => (int) $id,
					'expires_on' => $expires,
				);
			}
		);
	}

	/**
	 * Move a load through the workflow.
	 *
	 * @param int    $load_id Load.
	 * @param string $action  Key of TRANSITIONS.
	 * @param array  $data    Request.
	 * @param string $actor   Who.
	 * @param string $role    In which role.
	 * @return array Load.
	 * @throws Shasta_Freight_Rejected When refused.
	 */
	public function act( $load_id, $action, array $data, $actor, $role ) {
		if ( ! isset( self::TRANSITIONS[ $action ] ) ) {
			throw new Shasta_Freight_Rejected( 'Unknown action', 404 );
		}
		list( $sources, $target, $allowed ) = self::TRANSITIONS[ $action ];
		if ( ! in_array( $role, $allowed, true ) ) {
			throw new Shasta_Freight_Rejected( "The $role role cannot $action a load", 403 );
		}
		$blocked = Shasta_Freight_DB::transaction(
			function () use ( $load_id, $action, $data, $actor, $role, $sources, $target ) {
				$load = $this->load( $load_id );
				if ( ! in_array( $load['status'], $sources, true ) ) {
					throw new Shasta_Freight_Rejected( "Cannot $action a load that is {$load['status']}", 409 );
				}
				// Simulate elapsed trip days for this load without moving unrelated bookings.
				$event_on = $this->as_of;
				if ( 'dispatch' === $action || 'deliver' === $action ) {
					$event_on = max( $event_on, $load['pickup_on'] );
				}
				if ( 'deliver' === $action ) {
					$event_on = max( $event_on, self::add_days( $load['pickup_on'], Shasta_Freight_Rules::days_needed( $load['miles'] ) - 1 ) );
				}
				if ( 'invoice' === $action ) {
					$event_on = max( $event_on, $load['delivered_on'] );
				}
				$step    = new self( $event_on );
				$detail  = "{$load['status']} -> $target";
				$changes = array( 'status' => $target );

				if ( 'quote' === $action ) {
					$changes['rate_usd'] = self::number( $data, 'rate_usd', 1, 100000, false );
					$detail             .= ', $' . number_format( $changes['rate_usd'], 2 );
				} elseif ( 'assign' === $action || 'dispatch' === $action ) {
					if ( 'assign' === $action ) {
						$driver_id  = self::number( $data, 'driver_id', 1, 1000000000 );
						$vehicle_id = self::number( $data, 'vehicle_id', 1, 1000000000 );
						foreach ( array(
							'drivers'  => $driver_id,
							'vehicles' => $vehicle_id,
						) as $table => $key ) {
							if ( ! Shasta_Freight_DB::value( "SELECT 1 FROM {{$table}} WHERE id=%d", $key ) ) {
								throw new Shasta_Freight_Rejected( "No such record in $table", 404 );
							}
						}
					} else {
						$driver_id  = $load['driver_id'];
						$vehicle_id = $load['vehicle_id'];
					}
					$findings = Shasta_Freight_Rules::evaluate( $load, $driver_id, $vehicle_id, $event_on );
					$blocks   = array_filter(
						$findings,
						static function ( $f ) {
							return 'BLOCK' === $f['severity'];
						}
					);
					if ( $blocks ) {
						// Keep the evidence: the refusal is committed, the state change is not made.
						foreach ( $blocks as $finding ) {
							$step->raise_exception( $load_id, $finding );
						}
						$codes = array_unique( array_column( $blocks, 'code' ) );
						sort( $codes );
						$step->audit( $actor, $role, "load.$action.blocked", $load_id, implode( ', ', $codes ) );
						$count = count( $blocks );
						$what  = 'assign' === $action ? 'Assignment' : 'Dispatch';
						return new Shasta_Freight_Rejected( "$what blocked. $count hard stop" . ( 1 === $count ? '' : 's' ), 422, $findings );
					}
					foreach ( $findings as $finding ) {
						$step->raise_exception( $load_id, $finding );
					}
					$step->close_load_exceptions( $load_id, "Gate passed on $action", $actor );
					$changes['driver_id']  = $driver_id;
					$changes['vehicle_id'] = $vehicle_id;
				} elseif ( 'deliver' === $action ) {
					$changes['pod_ref']      = self::text( $data, 'pod_ref', 40 );
					$changes['delivered_on'] = $event_on;
					if ( $event_on > $load['due_on'] ) {
						$step->raise_exception( $load_id, Shasta_Freight_Rules::finding( 'W03', 'WARN', "{$load['ref']} delivered after its due date {$load['due_on']}" ) );
					}
				} elseif ( 'invoice' === $action ) {
					$number = 'INV-' . substr( $load['ref'], 3 );
					Shasta_Freight_DB::query(
						'INSERT INTO {invoices} (load_id, number, amount_usd, issued_on, due_on) VALUES (%d,%s,%f,%s,%s)',
						$load_id,
						$number,
						$load['rate_usd'],
						$event_on,
						self::add_days( $event_on, self::PAYMENT_TERMS_DAYS )
					);
					$detail .= ", $number";
				}

				$types = array(
					'rate_usd'   => '%f',
					'driver_id'  => '%d',
					'vehicle_id' => '%d',
				);
				$sets  = array();
				foreach ( array_keys( $changes ) as $column ) { // Names are fixed above.
					$sets[] = "$column = " . ( $types[ $column ] ?? '%s' );
				}
				Shasta_Freight_DB::query( 'UPDATE {loads} SET ' . implode( ', ', $sets ) . ' WHERE id = %d', ...array_merge( array_values( $changes ), array( $load_id ) ) );
				$step->audit( $actor, $role, "load.$action", $load_id, $detail );
				$step->emit( 'load.' . strtolower( $target ), array( 'ref' => $load['ref'] ) );
				if ( 'dispatch' === $action ) {
					$step->notify( 'Dispatch', $load_id, "{$load['ref']} dispatched" );
				}
				if ( 'deliver' === $action ) {
					$step->notify( 'Billing', $load_id, "{$load['ref']} delivered, ready to invoice" );
				}
				return null;
			}
		);
		if ( $blocked ) {
			throw $blocked;
		}
		return $this->load( $load_id );
	}

	/**
	 * Hash of one audit entry chained to the previous one.
	 *
	 * @return string
	 */
	private static function digest( $prev, $at, $actor, $role, $action, $load_id, $detail ) {
		return hash( 'sha256', wp_json_encode( array( $prev, $at, $actor, $role, $action, null === $load_id ? null : (int) $load_id, $detail ) ) );
	}

	/**
	 * Recompute the hash chain.
	 *
	 * @return array{0: bool, 1: int} Intact, and number of events checked.
	 */
	public static function verify_audit() {
		$prev  = str_repeat( '0', 64 );
		$count = 0;
		foreach ( Shasta_Freight_DB::rows( 'SELECT * FROM {audit_events} ORDER BY id' ) as $r ) {
			if ( $r['prev_hash'] !== $prev || $r['hash'] !== self::digest( $prev, $r['at'], $r['actor'], $r['role'], $r['action'], $r['load_id'], $r['detail'] ) ) {
				return array( false, $count );
			}
			$prev = $r['hash'];
			++$count;
		}
		return array( true, $count );
	}
}
