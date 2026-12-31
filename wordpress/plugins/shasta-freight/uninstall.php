<?php
/**
 * Remove the plugin's tables, demonstration users, roles, pages and options.
 *
 * @package ShastaFreight
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/shasta-freight.php';

Shasta_Freight_Schema::drop();
Shasta_Freight_Accounts::uninstall();
foreach ( (array) get_option( 'shasta_freight_pages', array() ) as $shasta_freight_page ) {
	wp_delete_post( $shasta_freight_page, true );
}
foreach ( array( 'pages', 'demo_date', 'demo_passwords', 'show_logins', 'auto_reset', 'triggers', 'webhook_secret' ) as $shasta_freight_option ) {
	delete_option( "shasta_freight_$shasta_freight_option" );
}
