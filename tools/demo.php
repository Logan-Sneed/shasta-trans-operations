<?php
/**
 * Reset a local test site for the capture and check tools, and print how to reach it.
 *
 *     php tools/demo.php /path/to/test-wordpress
 *
 * Erases the demonstration data. Dates are fixed at the planning date so captures repeat.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( "$root/wp-load.php" ) ) {
	fwrite( STDERR, "Usage: php tools/demo.php /path/to/test-wordpress\n" );
	exit( 2 );
}
require "$root/wp-load.php";
Shasta_Freight_Seed::reset( '2030-06-08' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%sf\_login\_%'" );
echo wp_json_encode(
	array(
		'url'       => untrailingslashit( home_url() ),
		'passwords' => get_option( 'shasta_freight_demo_passwords' ),
	)
);
