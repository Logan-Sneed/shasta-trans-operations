<?php
/**
 * Test runner. No dependencies beyond PHP, WordPress and MySQL or MariaDB.
 *
 *     php wordpress/tests/run.php /path/to/wordpress --reset-data
 *
 * Use a throwaway local site: every test rebuilds the demonstration tables.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( "$root/wp-load.php" ) || ! in_array( '--reset-data', $argv, true ) ) {
	fwrite( STDERR, "Usage: php run.php /path/to/test-wordpress --reset-data [name filter]\nEvery test erases and rebuilds the demonstration data.\n" );
	exit( 2 );
}
require "$root/wp-load.php";
if ( ! class_exists( 'Shasta_Freight_Seed' ) ) {
	fwrite( STDERR, "Activate the Shasta Freight plugin first.\n" );
	exit( 2 );
}
require __DIR__ . '/support.php';
require __DIR__ . '/test-workflow.php';
require __DIR__ . '/test-api.php';
require __DIR__ . '/test-website.php';

$filter = $argv[3] ?? '';
$server = start_server( $root );
$passed = 0;
$failed = array();
foreach ( Tests::$all as $name => $test ) {
	if ( $filter && false === strpos( $name, $filter ) ) {
		continue;
	}
	fresh();
	try {
		$test();
		++$passed;
		echo "ok    $name\n";
	} catch ( Throwable $error ) {
		$failed[] = $name;
		echo "FAIL  $name\n      ", $error->getMessage(), ' (', basename( $error->getFile() ), ':', $error->getLine(), ")\n";
	}
}
proc_terminate( $server );
fresh( current_time( 'Y-m-d' ) ); // Leave the site dated today.
echo "\n", $passed, ' passed, ', count( $failed ), " failed\n";
exit( $failed ? 1 : 0 );
