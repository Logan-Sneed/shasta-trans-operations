<?php
/**
 * Any page, including the starting pages.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) {
	the_post();
	$shasta_signin = str_ends_with( get_post()->post_name, '-login' );
	printf( '<main id="main"%s>', $shasta_signin ? ' class="signin"' : '' );
	the_content();
	echo '</main>';
}
get_footer();
