<?php
/**
 * Activation, the daily reset and the settings screen under Tools.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Administration.
 */
class Shasta_Freight_Admin {

	const CRON = 'shasta_freight_daily';

	/** Hooks. */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_shasta_freight', array( __CLASS__, 'save' ) );
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
	}

	/** Set everything up. Safe to run again. */
	public static function activate() {
		Shasta_Freight_Schema::create();
		if ( ! Shasta_Freight_DB::value( 'SELECT COUNT(*) FROM {drivers}' ) ) {
			Shasta_Freight_Seed::reset();
		}
		Shasta_Freight_Accounts::install();
		if ( ! get_option( 'permalink_structure' ) ) {
			global $wp_rewrite;
			$wp_rewrite->set_permalink_structure( '/%postname%/' );
		}
		Shasta_Freight_Portals::install();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Stop the daily job; data stays until the plugin is deleted. */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Visitors change demo data, so rebuild it each day. */
	public static function daily() {
		if ( 'yes' === get_option( 'shasta_freight_auto_reset', 'yes' ) ) {
			Shasta_Freight_Seed::reset();
		}
	}

	/** Tools > Shasta Freight. */
	public static function menu() {
		add_management_page( 'Shasta Freight', 'Shasta Freight', 'manage_options', 'shasta-freight', array( __CLASS__, 'page' ) );
	}

	/** Settings screen. */
	public static function page() {
		$action = admin_url( 'admin-post.php' );
		?>
		<div class="wrap">
			<h1>Shasta Freight</h1>
			<p>Demonstration data as of <strong><?php echo esc_html( Shasta_Freight_REST_API::as_of() ); ?></strong>.
			Append-only database triggers: <strong><?php echo esc_html( get_option( 'shasta_freight_triggers', 'no' ) ); ?></strong>.</p>
			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<input type="hidden" name="action" value="shasta_freight">
				<?php wp_nonce_field( 'shasta_freight' ); ?>
				<p><label><input type="checkbox" name="show_logins" value="yes" <?php checked( get_option( 'shasta_freight_show_logins', 'yes' ), 'yes' ); ?>> Show the demonstration accounts on the sign-in pages</label></p>
				<p><label><input type="checkbox" name="auto_reset" value="yes" <?php checked( get_option( 'shasta_freight_auto_reset', 'yes' ), 'yes' ); ?>> Reset the demonstration data every day</label></p>
				<?php submit_button( 'Save settings', 'primary', 'save', false ); ?>
				<?php submit_button( 'Reset demo data now', 'secondary', 'reset', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Handle the settings form. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Access denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'shasta_freight' );
		if ( isset( $_POST['reset'] ) ) {
			Shasta_Freight_Seed::reset();
		} else {
			update_option( 'shasta_freight_show_logins', isset( $_POST['show_logins'] ) ? 'yes' : 'no', false );
			update_option( 'shasta_freight_auto_reset', isset( $_POST['auto_reset'] ) ? 'yes' : 'no', false );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=shasta-freight' ) );
		exit;
	}
}
