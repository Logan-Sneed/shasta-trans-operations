<?php
/**
 * The two portals and their sign-in pages.
 *
 * The portals are standalone documents so no theme style can change them.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pages, templates and the login shortcode.
 */
class Shasta_Freight_Portals {

	/** Slug => array( title, content ). */
	const PAGES = array(
		'employee-login' => array( 'Employee Portal', '[shasta_login portal="employee"]' ),
		'customer-login' => array( 'Customer Portal', '[shasta_login portal="customer"]' ),
		'operations'     => array( 'Operations Portal', '' ),
		'shipments'      => array( 'Shipment Tracking', '' ),
	);

	/** Portal => array( page slug, sign-in slug, template ). */
	const PORTALS = array(
		'employee' => array( 'operations', 'employee-login', 'employee-portal' ),
		'customer' => array( 'shipments', 'customer-login', 'customer-portal' ),
	);

	/** Hooks. */
	public static function register() {
		add_shortcode( 'shasta_login', array( __CLASS__, 'login_form' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render' ) );
	}

	/**
	 * Address of one of the plugin's pages.
	 *
	 * @param string $slug Key of PAGES.
	 * @return string
	 */
	public static function url( $slug ) {
		$pages = (array) get_option( 'shasta_freight_pages', array() );
		if ( isset( $pages[ $slug ] ) && get_post_status( $pages[ $slug ] ) === 'publish' ) {
			return (string) get_permalink( $pages[ $slug ] );
		}
		// The page may have been replaced, so fall back to its address.
		$page = get_page_by_path( $slug );
		return $page ? (string) get_permalink( $page ) : home_url( "/$slug/" );
	}

	/** Create any missing page. */
	public static function install() {
		$pages = (array) get_option( 'shasta_freight_pages', array() );
		foreach ( self::PAGES as $slug => list( $title, $content ) ) {
			if ( isset( $pages[ $slug ] ) && get_post_status( $pages[ $slug ] ) === 'publish' ) {
				continue;
			}
			$existing       = get_page_by_path( $slug );
			$pages[ $slug ] = $existing ? $existing->ID : wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => $title,
					'post_content' => $content,
				)
			);
		}
		update_option( 'shasta_freight_pages', $pages );
	}

	/** Serve a portal to its own users; send everyone else to sign in. */
	public static function render() {
		$pages = (array) get_option( 'shasta_freight_pages', array() );
		foreach ( self::PORTALS as $portal => list( $slug, $login, $template ) ) {
			if ( empty( $pages[ $slug ] ) || ! is_page( $pages[ $slug ] ) ) {
				continue;
			}
			nocache_headers();
			if ( Shasta_Freight_Accounts::portal( wp_get_current_user() ) !== $portal ) {
				wp_safe_redirect( self::url( $login ) );
				exit;
			}
			header( "Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'" );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Referrer-Policy: same-origin' );
			status_header( 200 );
			$config = array(
				'api'    => untrailingslashit( rest_url( Shasta_Freight_REST_API::NS ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'login'  => self::url( $login ),
				'home'   => home_url( '/' ),
				'portal' => $portal,
			);
			include SHASTA_FREIGHT_DIR . "templates/$template.php";
			exit;
		}
	}

	/**
	 * Versioned address of a plugin asset.
	 *
	 * @param string $file Path under assets/.
	 * @return string
	 */
	public static function asset( $file ) {
		return add_query_arg( 'ver', SHASTA_FREIGHT_VERSION, plugins_url( "assets/$file", SHASTA_FREIGHT_FILE ) );
	}

	/**
	 * Sign-in form, with the demonstration accounts when the site shows them.
	 *
	 * @param array $atts portal="employee" or "customer".
	 * @return string
	 */
	public static function login_form( $atts ) {
		$portal = isset( $atts['portal'] ) && 'customer' === $atts['portal'] ? 'customer' : 'employee';
		$title  = 'customer' === $portal ? 'Customer Portal' : 'Employee Portal';
		wp_enqueue_script( 'shasta-freight-login', self::asset( 'login.js' ), array(), null, array( 'in_footer' => true ) );
		wp_enqueue_style( 'shasta-freight-login', self::asset( 'login.css' ), array(), null );

		ob_start();
		?>
		<form id="login" method="post" autocomplete="off"
			data-portal="<?php echo esc_attr( $portal ); ?>"
			data-api="<?php echo esc_url( untrailingslashit( rest_url( Shasta_Freight_REST_API::NS ) ) ); ?>"
			data-target="<?php echo esc_url( self::url( self::PORTALS[ $portal ][0] ) ); ?>">
			<h2><?php echo esc_html( $title ); ?></h2>
			<label>Username<input name="username" autocomplete="username" required maxlength="64" autocapitalize="none"></label>
			<label>Password<input name="password" type="password" autocomplete="current-password" required maxlength="128"></label>
			<button class="btn" type="submit">Sign in &rarr;</button>
			<p id="error" role="alert"></p>
			<?php self::demo_accounts( $portal ); ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Buttons that fill in a demonstration account.
	 *
	 * @param string $portal Portal.
	 */
	private static function demo_accounts( $portal ) {
		if ( 'yes' !== get_option( 'shasta_freight_show_logins', 'yes' ) ) {
			echo '<small>Sign in with your company account.</small>';
			return;
		}
		$passwords = (array) get_option( 'shasta_freight_demo_passwords', array() );
		echo '<div class="demo-accounts"><p>Demonstration accounts.</p>';
		foreach ( Shasta_Freight_Accounts::DEMO_USERS as $login => list( $role, $customer ) ) {
			if ( ( null === $customer ) !== ( 'employee' === $portal ) || empty( $passwords[ $login ] ) ) {
				continue;
			}
			printf(
				'<button type="button" class="demo-account" data-user="%s" data-password="%s">%s</button>',
				esc_attr( $login ),
				esc_attr( $passwords[ $login ] ),
				esc_html( $customer ? $customer : Shasta_Freight_Accounts::STAFF_ROLES[ $role ] )
			);
		}
		echo '</div>';
	}
}
