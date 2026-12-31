<?php
/**
 * Customer portal document.
 *
 * @package ShastaFreight
 *
 * @var array $config Set by Shasta_Freight_Portals::render().
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.EnqueuedResources -- standalone document, no theme styles.
$asset = array( 'Shasta_Freight_Portals', 'asset' );
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Customer Portal | Shipment Tracking</title>
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'portal-base.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'tracking.css' ) ); ?>">
<script defer src="<?php echo esc_url( $asset( 'session.js' ) ); ?>"></script>
<script defer src="<?php echo esc_url( $asset( 'tracking.js' ) ); ?>"></script>
</head>
<body<?php foreach ( $config as $shasta_key => $shasta_value ) { printf( ' data-%s="%s"', esc_attr( $shasta_key ), esc_attr( $shasta_value ) ); } ?>>
<header><a href="<?php echo esc_url( $config['home'] ); ?>"><img src="<?php echo esc_url( $asset( 'logo.png' ) ); ?>" width="80" height="80" alt="Shasta Trans"></a>
<span>Customer Portal</span><button id="logout">Sign out</button></header>
<main>
<div id="heading"><div><p class="caption" id="account"></p><h1>Shipment Tracking</h1></div><button id="refresh">Refresh status ↻</button></div>
<p id="notice" role="status"></p>
<div class="panels">
<section><h2>Shipment register</h2><div id="loads"></div></section>
<section id="details" aria-live="polite"><h2>Shipment details</h2></section>
</div>
</main>
</body></html>
