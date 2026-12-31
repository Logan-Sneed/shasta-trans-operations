<?php
/**
 * Fallback for posts, archives and missing pages.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="main">
<?php if ( have_posts() ) : ?>
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<section><h1><?php the_title(); ?></h1><?php the_content(); ?></section>
	<?php endwhile; ?>
<?php else : ?>
	<section class="title"><h1>Page not found</h1><p><?php shasta_trans_link( 'home', 'Return to the home page', '', false ); ?></p></section>
<?php endif; ?>
</main>
<?php
get_footer();
