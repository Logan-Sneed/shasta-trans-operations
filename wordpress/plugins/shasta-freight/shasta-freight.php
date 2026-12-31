<?php
/**
 * Plugin Name:       Shasta Freight Operations
 * Description:       Freight workflow demonstration: dispatch gates, role-based portals, audit trail and webhooks. Demo data only.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Logan Sneed
 * Text Domain:       shasta-freight
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

define( 'SHASTA_FREIGHT_VERSION', '1.0.0' );
define( 'SHASTA_FREIGHT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHASTA_FREIGHT_FILE', __FILE__ );

foreach ( array( 'rejected', 'db', 'schema', 'rules', 'service', 'reports', 'webhooks', 'seed', 'accounts', 'rest-api', 'portals', 'admin' ) as $shasta_freight_part ) {
	require_once SHASTA_FREIGHT_DIR . 'includes/class-shasta-freight-' . $shasta_freight_part . '.php';
}

register_activation_hook( __FILE__, array( 'Shasta_Freight_Admin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Shasta_Freight_Admin', 'deactivate' ) );

Shasta_Freight_Accounts::register();
Shasta_Freight_REST_API::register();
Shasta_Freight_Portals::register();
Shasta_Freight_Admin::register();
