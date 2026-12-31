<?php
/**
 * Footer links and the demonstration notice.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;
?>
<footer>
<div class="footer-layout">
<div class="overview"><a class="logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/logo.png' ); ?>" alt="Shasta Trans" width="104" height="104"></a><p>Founded 2020</p><p>Dedicated lanes, Midwest to the West Coast.</p></div>
<div><h3>Company</h3>
<?php
shasta_trans_link( 'home', 'Home', '', false );
shasta_trans_link( 'about', 'About', '', false );
shasta_trans_link( 'services', 'Services', '', false );
shasta_trans_link( 'about', 'Contact', '#contact', false );
?>
</div>
<div><h3>Freight services</h3>
<?php
shasta_trans_link( 'interstate-dry-freight', 'Interstate Dry Freight', '', false );
shasta_trans_link( 'full-truckload', 'Full Truckload', '', false );
shasta_trans_link( 'less-than-truckload', 'Less-than-Truckload', '', false );
?>
</div>
<div><h3>Shipper tools</h3>
<?php
shasta_trans_link( 'quote', 'Request a Quote', '', false );
shasta_trans_link( 'customer-login', 'Customer Portal', '', false );
shasta_trans_link( 'employee-login', 'Employee Portal', '', false );
?>
</div>
</div>
<div class="legal"><span>© Shasta Trans. All rights reserved.</span><span>Portfolio demonstration website. The quote form sends nothing.</span></div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
