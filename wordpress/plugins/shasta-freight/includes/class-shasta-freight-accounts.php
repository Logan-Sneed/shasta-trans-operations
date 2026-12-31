<?php
/**
 * Roles, demonstration accounts and the lockdown that keeps them inside the portals.
 *
 * The demonstration passwords are public on purpose, so these accounts get no
 * WordPress capability beyond "read" and cannot reach wp-admin or change themselves.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Accounts and access.
 */
class Shasta_Freight_Accounts {

	/** WordPress role => portal role label. */
	const STAFF_ROLES = array(
		'shasta_dispatch'   => 'Dispatch',
		'shasta_compliance' => 'Compliance',
		'shasta_fleet'      => 'Fleet',
		'shasta_manager'    => 'Operations Manager',
		'shasta_billing'    => 'Billing',
	);

	const CUSTOMER_ROLE = 'shasta_customer';

	/** Login => array( WordPress role, customer name or null ). */
	const DEMO_USERS = array(
		'demo-dispatch'   => array( 'shasta_dispatch', null ),
		'demo-compliance' => array( 'shasta_compliance', null ),
		'demo-fleet'      => array( 'shasta_fleet', null ),
		'demo-manager'    => array( 'shasta_manager', null ),
		'demo-billing'    => array( 'shasta_billing', null ),
		'demo-cedar'      => array( 'shasta_customer', 'Cedar Bend Foods' ),
		'demo-harbor'     => array( 'shasta_customer', 'Harbor Lane Furnishings' ),
	);

	const CUSTOMER_META = 'shasta_freight_customer';

	/**
	 * Hook the lockdown.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'keep_out_of_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'own_api_only' ), 10, 3 );
		add_filter( 'allow_password_reset', array( __CLASS__, 'no_password_reset' ), 10, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'no_application_passwords' ), 10, 2 );
		add_filter( 'authenticate', array( __CLASS__, 'no_xmlrpc' ), 100 );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'short_sessions' ), 10, 2 );
	}

	/**
	 * Is this a portal account with no site administration rights?
	 *
	 * @param WP_User|null $user User.
	 * @return bool
	 */
	public static function is_portal_only( $user ) {
		if ( ! $user instanceof WP_User || user_can( $user, 'edit_posts' ) ) {
			return false;
		}
		$roles = array_merge( array_keys( self::STAFF_ROLES ), array( self::CUSTOMER_ROLE ) );
		return (bool) array_intersect( $roles, (array) $user->roles );
	}

	/**
	 * Staff role label, or null. Site administrators act as Operations Manager.
	 *
	 * @param WP_User $user User.
	 * @return string|null
	 */
	public static function staff_role( WP_User $user ) {
		foreach ( self::STAFF_ROLES as $role => $label ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				return $label;
			}
		}
		return user_can( $user, 'manage_options' ) ? 'Operations Manager' : null;
	}

	/**
	 * The customer record a user belongs to, or null.
	 *
	 * @param WP_User $user User.
	 * @return array|null Row with id and name.
	 */
	public static function customer( WP_User $user ) {
		if ( ! in_array( self::CUSTOMER_ROLE, (array) $user->roles, true ) ) {
			return null;
		}
		$name = (string) get_user_meta( $user->ID, self::CUSTOMER_META, true );
		return Shasta_Freight_DB::row( 'SELECT id, name FROM {customers} WHERE name=%s', $name );
	}

	/**
	 * Which portal a user may open.
	 *
	 * @param WP_User $user User.
	 * @return string "employee", "customer" or "".
	 */
	public static function portal( WP_User $user ) {
		if ( ! $user->exists() ) {
			return '';
		}
		if ( self::customer( $user ) ) {
			return 'customer';
		}
		return self::staff_role( $user ) ? 'employee' : '';
	}

	/**
	 * Create roles and demonstration users. Passwords are generated once per install.
	 */
	public static function install() {
		foreach ( self::STAFF_ROLES as $role => $label ) {
			add_role( $role, "Shasta $label", array( 'read' => true ) );
		}
		add_role( self::CUSTOMER_ROLE, 'Shasta Customer', array( 'read' => true ) );

		$passwords = (array) get_option( 'shasta_freight_demo_passwords', array() );
		foreach ( self::DEMO_USERS as $login => list( $role, $customer ) ) {
			$user = get_user_by( 'login', $login );
			if ( $user && ! self::is_portal_only( $user ) ) {
				continue; // Never take over an account somebody else made.
			}
			if ( empty( $passwords[ $login ] ) ) {
				$passwords[ $login ] = wp_generate_password( 14, false );
			}
			if ( $user ) {
				wp_set_password( $passwords[ $login ], $user->ID );
				$id = $user->ID;
			} else {
				$id = wp_insert_user(
					array(
						'user_login'   => $login,
						'user_pass'    => $passwords[ $login ],
						'user_email'   => "$login@example.invalid",
						'display_name' => $customer ? $customer : self::STAFF_ROLES[ $role ],
						'role'         => $role,
					)
				);
			}
			if ( $customer && ! is_wp_error( $id ) ) {
				update_user_meta( $id, self::CUSTOMER_META, $customer );
			}
		}
		update_option( 'shasta_freight_demo_passwords', $passwords, false );
	}

	/**
	 * Remove the demonstration users and roles.
	 */
	public static function uninstall() {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( array_keys( self::DEMO_USERS ) as $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user && self::is_portal_only( $user ) ) {
				wp_delete_user( $user->ID );
			}
		}
		foreach ( array_keys( self::STAFF_ROLES ) as $role ) {
			remove_role( $role );
		}
		remove_role( self::CUSTOMER_ROLE );
	}

	/** Send portal accounts away from wp-admin. */
	public static function keep_out_of_admin() {
		if ( ! wp_doing_ajax() && self::is_portal_only( wp_get_current_user() ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}

	/**
	 * No toolbar for portal accounts.
	 *
	 * @param bool $show Current setting.
	 * @return bool
	 */
	public static function admin_bar( $show ) {
		return self::is_portal_only( wp_get_current_user() ) ? false : $show;
	}

	/**
	 * Portal accounts may call this plugin's REST routes and nothing else.
	 *
	 * @param mixed           $result  Short-circuit value.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function own_api_only( $result, $server, $request ) {
		if ( self::is_portal_only( wp_get_current_user() ) && 0 !== strpos( $request->get_route(), '/shasta/v1' ) ) {
			return new WP_Error( 'shasta_freight_forbidden', 'Access denied', array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Demonstration passwords cannot be reset from the login screen.
	 *
	 * @param bool $allow   Current setting.
	 * @param int  $user_id User.
	 * @return bool
	 */
	public static function no_password_reset( $allow, $user_id ) {
		return self::is_portal_only( get_userdata( $user_id ) ? get_userdata( $user_id ) : null ) ? false : $allow;
	}

	/**
	 * No application passwords for portal accounts.
	 *
	 * @param bool    $available Current setting.
	 * @param WP_User $user      User.
	 * @return bool
	 */
	public static function no_application_passwords( $available, $user ) {
		return self::is_portal_only( $user ) ? false : $available;
	}

	/**
	 * Portal accounts cannot sign in over XML-RPC.
	 *
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function no_xmlrpc( $user ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && $user instanceof WP_User && self::is_portal_only( $user ) ) {
			return new WP_Error( 'shasta_freight_forbidden', 'Access denied' );
		}
		return $user;
	}

	/**
	 * Portal sessions end after an hour.
	 *
	 * @param int $length  Seconds.
	 * @param int $user_id User.
	 * @return int
	 */
	public static function short_sessions( $length, $user_id ) {
		$user = get_userdata( $user_id );
		return $user && self::is_portal_only( $user ) ? HOUR_IN_SECONDS : $length;
	}
}
