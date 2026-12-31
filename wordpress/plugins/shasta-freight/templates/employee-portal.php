<?php
/**
 * Employee portal document.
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
<title>Shasta Trans Operations Portal</title>
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'brand.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'styles.css' ) ); ?>">
</head>
<body<?php foreach ( $config as $shasta_key => $shasta_value ) { printf( ' data-%s="%s"', esc_attr( $shasta_key ), esc_attr( $shasta_value ) ); } ?>>
<header class="top">
	<a class="brand" href="#dashboard" aria-label="Shasta Trans Operations Portal"><img id="logo" src="<?php echo esc_url( $asset( 'logo.png' ) ); ?>" alt="" hidden><span id="wordmark">Shasta Trans</span></a>
	<div class="role"><span id="identity"></span><a href="<?php echo esc_url( $config['home'] ); ?>">Website</a><button id="logout" type="button">Sign out</button></div>
	<button id="menu" aria-controls="tabs" aria-expanded="false" aria-label="Menu"><span></span><span></span><span></span></button>
</header>
<div class="shell">
	<nav id="tabs" aria-label="Sections"></nav>
	<div class="work">
		<div class="pagehead"><h1 id="title"></h1><div id="actions"></div></div>
		<div id="message" role="status" aria-live="polite"></div>
		<main id="view"></main>
	</div>
</div>
<script src="<?php echo esc_url( $asset( 'session.js' ) ); ?>"></script>
<script src="<?php echo esc_url( $asset( 'app.js' ) ); ?>"></script>
</body>
</html>
