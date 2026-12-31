<?php
/**
 * Page head, logo and main menu.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;

$shasta_logo = get_template_directory_uri() . '/assets/logo.png';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="Founded 2020. Dedicated lanes, Midwest to the West Coast.">
<link rel="icon" href="<?php echo esc_url( $shasta_logo ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to content</a>
<header>
<a class="logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( $shasta_logo ); ?>" alt="Shasta Trans" width="104" height="104"></a>
<button class="menu" type="button" aria-expanded="false" aria-controls="nav">Menu</button>
<nav id="nav" aria-label="Main"><ul>
<li><?php shasta_trans_link( 'home', 'Home' ); ?></li>
<li><?php shasta_trans_link( 'about', 'About' ); ?></li>
<li class="has"><?php shasta_trans_link( 'services', 'Services' ); ?><button class="sub" type="button" aria-expanded="false" aria-label="Show services">&#9662;</button><ul>
<li><?php shasta_trans_link( 'interstate-dry-freight', 'Interstate Dry Freight' ); ?></li>
<li><?php shasta_trans_link( 'full-truckload', 'Full Truckload' ); ?></li>
<li><?php shasta_trans_link( 'less-than-truckload', 'Less-than-Truckload' ); ?></li>
</ul></li>
<li><?php shasta_trans_link( 'about', 'Contact', '#contact' ); ?></li>
<li class="cta"><?php shasta_trans_link( 'quote', 'Request a Quote' ); ?></li>
<li class="portal"><button class="login" type="button" aria-controls="logins" aria-expanded="false">Login <span aria-hidden="true">▾</span></button>
<ul id="logins"><li><?php shasta_trans_link( 'customer-login', 'Customer Portal' ); ?></li><li><?php shasta_trans_link( 'employee-login', 'Employee Portal' ); ?></li></ul></li>
</ul></nav>
</header>
