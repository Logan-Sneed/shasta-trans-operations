<?php
/**
 * REST API under /wp-json/shasta/v1.
 *
 * Signed-in requests carry the standard X-WP-Nonce header; without it WordPress treats
 * them as anonymous, which is the cross-site request protection.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes and handlers.
 */
class Shasta_Freight_REST_API {

	const NS             = 'shasta/v1';
	const LOGIN_ATTEMPTS = 6;
	const LOGIN_WINDOW   = 60;
	const MAX_BODY       = 16384;
	const MAX_LOADS      = 200; // A public demonstration must not grow without limit.

	/** Hook route registration. */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Register every route. */
	public static function routes() {
		$id    = '(?P<id>\d{1,9})';
		$staff = Shasta_Freight_Service::ROLES;
		$lead  = array( 'Operations Manager' );

		self::add( 'POST', '/login', 'login', null );
		self::add( 'POST', '/logout', 'logout', 'any' );
		self::add( 'GET', '/session', 'session', 'any' );
		self::add( 'POST', '/mock-receiver', 'mock_receiver', null );

		self::add( 'GET', '/shipments', 'shipments', 'customer' );
		self::add( 'GET', '/shipments/(?P<ref>LD-\d{4,9})', 'shipment', 'customer' );

		self::add( 'GET', '/loads', 'loads', $staff );
		self::add( 'POST', '/loads', 'intake', array( 'Dispatch', 'Operations Manager' ) );
		self::add( 'GET', "/loads/$id", 'load', $staff );
		self::add( 'POST', "/loads/$id/(?P<action>[a-z]+)", 'act', $staff );
		self::add( 'GET', '/resources', 'resources', $staff );
		self::add( 'GET', '/compliance', 'compliance', $staff );
		self::add( 'GET', '/exceptions', 'exceptions', $staff );
		self::add( 'POST', "/exceptions/$id/resolve", 'resolve', $staff );
		self::add( 'POST', '/documents/(?P<kind>driver|vehicle)/' . $id . '/renew', 'renew', $staff );
		self::add( 'POST', '/sweep', 'sweep', array( 'Compliance', 'Operations Manager' ) );
		self::add( 'GET', '/dashboard', 'dashboard', $staff );
		self::add( 'GET', '/notifications', 'notifications', $lead );
		self::add( 'GET', '/audit', 'audit', $lead );
		self::add( 'GET', '/webhooks', 'webhooks', $lead );
	}

	/**
	 * Register one route.
	 *
	 * @param string            $method   HTTP method.
	 * @param string            $path     Route.
	 * @param string            $handler  Method name on this class.
	 * @param string|array|null $audience null = public, "any", "customer", or allowed staff roles.
	 */
	private static function add( $method, $path, $handler, $audience ) {
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'permission_callback' => static function () use ( $audience ) {
					return self::allow( $audience );
				},
				'callback'            => static function ( WP_REST_Request $request ) use ( $handler ) {
					return self::respond( $handler, $request );
				},
			)
		);
	}

	/**
	 * Authorisation.
	 *
	 * @param string|array|null $audience See add().
	 * @return true|WP_Error
	 */
	private static function allow( $audience ) {
		if ( null === $audience ) {
			return true;
		}
		$user   = wp_get_current_user();
		$portal = Shasta_Freight_Accounts::portal( $user );
		if ( '' === $portal ) {
			return new WP_Error( 'shasta_freight_sign_in', 'Sign in required', array( 'status' => 401 ) );
		}
		if ( 'any' === $audience ) {
			return true;
		}
		if ( 'customer' === $audience ? 'customer' === $portal : ( 'employee' === $portal && in_array( Shasta_Freight_Accounts::staff_role( $user ), $audience, true ) ) ) {
			return true;
		}
		return new WP_Error( 'shasta_freight_forbidden', 'Access denied', array( 'status' => 403 ) );
	}

	/**
	 * Run a handler and turn refusals into responses.
	 *
	 * @param string          $handler Method.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	private static function respond( $handler, WP_REST_Request $request ) {
		$status = 200;
		try {
			if ( 'POST' === $request->get_method() ) {
				self::guard( $request );
			}
			$result = self::$handler( $request );
			if ( $result instanceof WP_REST_Response ) {
				$response = $result;
			} else {
				$response = new WP_REST_Response( $result, 'intake' === $handler ? 201 : $status );
			}
		} catch ( Shasta_Freight_Rejected $error ) {
			$response = new WP_REST_Response(
				array(
					'error'    => $error->getMessage(),
					'findings' => array_values( $error->findings ),
				),
				$error->status
			);
		}
		// Deliver after any change so the screens are current; a blocked action emits too.
		if ( 'POST' === $request->get_method() && in_array( $handler, array( 'intake', 'act', 'resolve', 'renew', 'sweep' ), true ) ) {
			Shasta_Freight_Webhooks::deliver();
		}
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Checks on every write.
	 *
	 * @param WP_REST_Request $request Request.
	 * @throws Shasta_Freight_Rejected When refused.
	 */
	private static function guard( WP_REST_Request $request ) {
		if ( strlen( $request->get_body() ) > self::MAX_BODY ) {
			throw new Shasta_Freight_Rejected( 'Request body too large', 413 );
		}
		$type = (array) $request->get_content_type();
		if ( 'application/json' !== ( $type['value'] ?? '' ) ) {
			throw new Shasta_Freight_Rejected( 'Content-Type must be application/json', 415 );
		}
		$origin = $request->get_header( 'origin' );
		if ( $origin && wp_parse_url( $origin, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			throw new Shasta_Freight_Rejected( 'Origin refused', 403 );
		}
	}

	/**
	 * Decoded JSON object.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function body( WP_REST_Request $request ) {
		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			throw new Shasta_Freight_Rejected( 'Request body must be a JSON object' );
		}
		return $data;
	}

	/** Demo date. */
	public static function as_of() {
		return (string) get_option( 'shasta_freight_demo_date', current_time( 'Y-m-d' ) );
	}

	/** Service as of the demo date. */
	private static function service() {
		return new Shasta_Freight_Service( self::as_of() );
	}

	/** Actor and role of the signed-in employee. */
	private static function actor() {
		$user = wp_get_current_user();
		return array( $user->user_login, Shasta_Freight_Accounts::staff_role( $user ) );
	}

	/** Sign in through WordPress, only into the matching portal. */
	private static function login( WP_REST_Request $request ) {
		$data = self::body( $request );
		foreach ( array( 'username', 'password', 'portal' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) || '' === $data[ $key ] || strlen( $data[ $key ] ) > 128 ) {
				throw new Shasta_Freight_Rejected( 'Check your credentials and portal', 400 );
			}
		}
		$name = strtolower( trim( $data['username'] ) );
		// Counted per account and address, so one visitor cannot lock everyone out.
		$key      = 'sf_login_' . md5( $name . '|' . ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ) );
		$attempts = array_filter(
			(array) get_transient( $key ),
			static function ( $time ) {
				return $time && $time > time() - self::LOGIN_WINDOW;
			}
		);
		if ( count( $attempts ) >= self::LOGIN_ATTEMPTS ) {
			throw new Shasta_Freight_Rejected( 'Try again in one minute', 429 );
		}
		$attempts[] = time();
		set_transient( $key, $attempts, self::LOGIN_WINDOW );

		$user = wp_authenticate( $name, $data['password'] );
		if ( is_wp_error( $user ) || Shasta_Freight_Accounts::portal( $user ) !== $data['portal'] ) {
			throw new Shasta_Freight_Rejected( 'Check your credentials and portal', 401 );
		}
		delete_transient( $key );
		// Signing in again replaces the session this browser already had.
		$previous = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $previous ) {
			WP_Session_Tokens::get_instance( $previous )->destroy( wp_get_session_token() );
		}
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		return array( 'ok' => true );
	}

	/** End this session. */
	private static function logout() {
		wp_logout();
		return array( 'ok' => true );
	}

	/** Who is signed in. */
	private static function session() {
		$user     = wp_get_current_user();
		$customer = Shasta_Freight_Accounts::customer( $user );
		return array(
			'name'   => $user->user_login,
			'role'   => $customer ? $customer['name'] : Shasta_Freight_Accounts::staff_role( $user ),
			'portal' => $customer ? 'customer' : 'employee',
		);
	}

	/** Signed demonstration webhook endpoint. */
	private static function mock_receiver( WP_REST_Request $request ) {
		if ( ! Shasta_Freight_Webhooks::receive( $request->get_body(), $request->get_header( 'x_demo_signature' ), (string) $request->get_header( 'x_demo_delivery' ) ) ) {
			throw new Shasta_Freight_Rejected( 'Bad signature', 401 );
		}
		return array( 'ok' => true );
	}

	/**
	 * Customer-facing projection only. Reference and owner are applied in the same query.
	 *
	 * @param int         $customer_id Signed-in customer.
	 * @param string|null $ref         One shipment.
	 * @return array[]
	 */
	public static function customer_shipments( $customer_id, $ref = null ) {
		$sql  = "SELECT l.ref, l.origin, l.destination, l.status, l.pickup_on, l.due_on,
				l.delivered_on, l.pod_ref, i.number, i.amount_usd, i.issued_on, i.due_on AS invoice_due
			FROM {loads} l LEFT JOIN {invoices} i ON l.id=i.load_id
			WHERE l.customer_id=%d AND l.status NOT IN ('REQUESTED','QUOTED')";
		$args = array( $customer_id );
		if ( null !== $ref ) {
			$sql   .= ' AND l.ref=%s';
			$args[] = $ref;
		}
		$sql .= " ORDER BY CASE l.status WHEN 'DISPATCHED' THEN 0 WHEN 'ASSIGNED' THEN 1
			WHEN 'BOOKED' THEN 2 WHEN 'DELIVERED' THEN 3 ELSE 4 END, l.id DESC";
		return Shasta_Freight_DB::rows( $sql, ...$args );
	}

	/** Own shipments. */
	private static function shipments() {
		return self::customer_shipments( Shasta_Freight_Accounts::customer( wp_get_current_user() )['id'] );
	}

	/** One own shipment; another customer's reads the same as a missing one. */
	private static function shipment( WP_REST_Request $request ) {
		$found = self::customer_shipments( Shasta_Freight_Accounts::customer( wp_get_current_user() )['id'], $request['ref'] );
		if ( ! $found ) {
			throw new Shasta_Freight_Rejected( 'Shipment not found', 404 );
		}
		return $found[0];
	}

	/** Every load, newest first. */
	private static function loads() {
		$service = self::service();
		return array_map(
			static function ( $row ) use ( $service ) {
				return $service->load( $row['id'] );
			},
			Shasta_Freight_DB::rows( 'SELECT id FROM {loads} ORDER BY id DESC' )
		);
	}

	/** One load with history. */
	private static function load( WP_REST_Request $request ) {
		$load            = self::service()->load( (int) $request['id'] );
		$load['history'] = Shasta_Freight_DB::rows( 'SELECT at, actor, role, action, detail FROM {audit_events} WHERE load_id=%d ORDER BY id', $load['id'] );
		return $load;
	}

	/** New load request. */
	private static function intake( WP_REST_Request $request ) {
		if ( (int) Shasta_Freight_DB::value( 'SELECT COUNT(*) FROM {loads}' ) >= self::MAX_LOADS ) {
			throw new Shasta_Freight_Rejected( 'The demonstration is full. It resets daily.', 429 );
		}
		return self::service()->intake( self::body( $request ), ...self::actor() );
	}

	/** Workflow action. */
	private static function act( WP_REST_Request $request ) {
		return self::service()->act( (int) $request['id'], $request['action'], self::body( $request ), ...self::actor() );
	}

	/** Close an exception. */
	private static function resolve( WP_REST_Request $request ) {
		return self::service()->resolve_exception( (int) $request['id'], self::body( $request ), ...self::actor() );
	}

	/** Record a renewal. */
	private static function renew( WP_REST_Request $request ) {
		return self::service()->renew( $request['kind'], (int) $request['id'], self::body( $request ), ...self::actor() );
	}

	/** Daily compliance check. */
	private static function sweep() {
		return self::service()->sweep( ...self::actor() );
	}

	/** Policy values, drivers and trucks. */
	private static function resources() {
		return array(
			'as_of'    => self::as_of(),
			'roles'    => array( self::actor()[1] ),
			'policy'   => array(
				'average_mph'         => Shasta_Freight_Rules::AVERAGE_MPH,
				'drive_hours_per_day' => Shasta_Freight_Rules::MAX_DRIVE_HOURS_PER_DAY,
				'max_payload_lb'      => Shasta_Freight_Rules::MAX_PAYLOAD_LB,
				'rate_floor'          => Shasta_Freight_Rules::RATE_FLOOR_PER_MILE,
			),
			'drivers'  => Shasta_Freight_DB::rows( 'SELECT id, name, active FROM {drivers} ORDER BY id' ),
			'vehicles' => Shasta_Freight_DB::rows( 'SELECT id, unit, in_service FROM {vehicles} ORDER BY id' ),
		);
	}

	/** Document registers and the rule catalogue. */
	private static function compliance() {
		$documents = static function ( $table, $owner_table, $key, $name ) {
			$rows = Shasta_Freight_DB::rows( "SELECT x.id, o.$name AS owner, x.doc_type, x.issued_on, x.expires_on, DATEDIFF(x.expires_on, %s) AS days_left FROM {{$table}} x JOIN {{$owner_table}} o ON o.id=x.$key ORDER BY o.id, x.id", self::as_of() );
			return $rows;
		};
		$rules     = array();
		foreach ( Shasta_Freight_Rules::CATALOGUE as $code => list( $control ) ) {
			$rules[] = array(
				'code'     => $code,
				'control'  => $control,
				'severity' => 'R' === $code[0] ? 'BLOCK' : 'WARN',
				'owner'    => Shasta_Freight_Rules::OWNER_BY_RULE[ $code ],
			);
		}
		return array(
			'driver_documents'  => $documents( 'driver_documents', 'drivers', 'driver_id', 'name' ),
			'vehicle_documents' => $documents( 'vehicle_documents', 'vehicles', 'vehicle_id', 'unit' ),
			'rules'             => $rules,
		);
	}

	/** Exceptions with their control and corrective action. */
	private static function exceptions() {
		$rows = Shasta_Freight_DB::rows( "SELECT e.*, l.ref FROM {exceptions} e LEFT JOIN {loads} l ON l.id=e.load_id ORDER BY e.status='OPEN' DESC, e.severity, e.id DESC" );
		foreach ( $rows as &$row ) {
			list( $row['control'], $row['action'] ) = Shasta_Freight_Rules::CATALOGUE[ $row['rule_code'] ];
		}
		return $rows;
	}

	/** Dashboard reports. */
	private static function dashboard() {
		return Shasta_Freight_Reports::dashboard( self::as_of() );
	}

	/** Latest notifications. */
	private static function notifications() {
		return Shasta_Freight_DB::rows( 'SELECT * FROM {notifications} ORDER BY id DESC LIMIT 50' );
	}

	/** Audit trail and integrity result. */
	private static function audit() {
		list( $intact, $count ) = Shasta_Freight_Service::verify_audit();
		return array(
			'chain_intact'   => $intact,
			'events_checked' => $count,
			'events'         => Shasta_Freight_DB::rows( 'SELECT a.at, a.actor, a.role, a.action, a.detail, l.ref FROM {audit_events} a LEFT JOIN {loads} l ON l.id=a.load_id ORDER BY a.id DESC LIMIT 100' ),
		);
	}

	/** Outbox and what the built-in receiver accepted. */
	private static function webhooks() {
		$outbox = Shasta_Freight_DB::rows( 'SELECT id, event, payload, status, attempts, last_error FROM {webhook_outbox} ORDER BY id DESC LIMIT 40' );
		foreach ( $outbox as &$row ) {
			$row['payload'] = json_decode( $row['payload'], true );
		}
		$totals = array();
		foreach ( Shasta_Freight_DB::rows( 'SELECT status, COUNT(*) AS n FROM {webhook_outbox} GROUP BY status' ) as $total ) {
			$totals[ $total['status'] ] = $total['n'];
		}
		$received = array_map(
			static function ( $row ) {
				return array(
					'delivery'           => $row['delivery'],
					'signature_verified' => true,
				) + (array) json_decode( $row['payload'], true );
			},
			Shasta_Freight_DB::rows( 'SELECT delivery, payload FROM {webhook_inbox} ORDER BY id DESC LIMIT 500' )
		);
		return array(
			'outbox'   => $outbox,
			'totals'   => (object) $totals,
			'received' => $received,
		);
	}
}
