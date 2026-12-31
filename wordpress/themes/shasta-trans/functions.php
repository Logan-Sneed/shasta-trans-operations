<?php
/**
 * Theme setup: assets, page addresses and the starting pages.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;

/** Slug => title of every page the theme creates. */
const SHASTA_TRANS_PAGES = array(
	'home'                    => 'Home',
	'about'                   => 'About',
	'services'                => 'Services',
	'interstate-dry-freight'  => 'Interstate Dry Freight',
	'full-truckload'          => 'Full Truckload',
	'less-than-truckload'     => 'Less-than-Truckload',
	'quote'                   => 'Request a Quote',
	'customer-login'          => 'Customer Portal',
	'employee-login'          => 'Employee Portal',
);

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'title-tag' );
		add_theme_support( 'html5', array( 'style', 'script' ) );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_generator' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		$base    = get_template_directory_uri() . '/assets/';
		$version = wp_get_theme()->get( 'Version' );
		wp_enqueue_style( 'shasta-trans', $base . 'site.css', array(), $version );
		wp_enqueue_script( 'shasta-trans', $base . 'site.js', array(), $version, array( 'in_footer' => true ) );
		// The design is complete in site.css; WordPress block styles would change its spacing.
		foreach ( array( 'wp-block-library', 'global-styles', 'classic-theme-styles' ) as $style ) {
			wp_dequeue_style( $style );
		}
	},
	100
);

// Browser tab titles read "Page | Site".
add_filter(
	'document_title_separator',
	static function () {
		return '|';
	}
);
add_filter(
	'document_title_parts',
	static function ( $parts ) {
		if ( is_front_page() ) {
			return array(
				'title' => 'Home',
				'site'  => get_bloginfo( 'name' ),
			);
		}
		return $parts;
	}
);

// This is a portfolio demonstration, so search engines are asked to stay away.
add_filter(
	'wp_robots',
	static function ( $robots ) {
		unset( $robots['follow'] );
		return array(
			'noindex'  => true,
			'nofollow' => true,
		) + $robots;
	}
);

/**
 * Address of one of the theme's pages.
 *
 * @param string $slug Key of SHASTA_TRANS_PAGES.
 * @return string
 */
function shasta_trans_url( $slug ) {
	if ( 'home' === $slug ) {
		return home_url( '/' );
	}
	$page = get_page_by_path( $slug );
	return $page ? get_permalink( $page ) : home_url( "/$slug/" );
}

/**
 * A menu or footer link, marked when it is the current page.
 *
 * @param string $slug    Page.
 * @param string $label   Link text.
 * @param string $anchor  Optional "#fragment".
 * @param bool   $current Whether to mark the current page.
 */
function shasta_trans_link( $slug, $label, $anchor = '', $current = true ) {
	$is_current = $current && '' === $anchor && ( 'home' === $slug ? is_front_page() : is_page( $slug ) );
	printf(
		'<a href="%s"%s>%s</a>',
		esc_url( shasta_trans_url( $slug ) . $anchor ),
		$is_current ? ' aria-current="page"' : '',
		esc_html( $label )
	);
}

// Page text holds {{page:slug}} and {{assets}} so it survives a change of domain or folder.
add_filter(
	'the_content',
	static function ( $content ) {
		$content = str_replace( '{{assets}}', esc_url( get_template_directory_uri() . '/assets' ), $content );
		return preg_replace_callback(
			'/\{\{page:([a-z-]+)\}\}/',
			static function ( $match ) {
				return esc_url( shasta_trans_url( $match[1] ) );
			},
			$content
		);
	},
	9
);

add_action(
	'init',
	static function () {
		if ( ! shortcode_exists( 'shasta_login' ) ) {
			add_shortcode(
				'shasta_login',
				static function () {
					return '<p>Activate the Shasta Freight plugin to use the portals.</p>';
				}
			);
		}
	},
	20
);

/**
 * Create the pages on first activation. Pages you have already written are left alone.
 */
function shasta_trans_install_pages() {
	// The theme switch can be completed by a visitor's request, and WordPress would then
	// strip the form fields from the theme's own page text.
	$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	kses_remove_filters();
	foreach ( SHASTA_TRANS_PAGES as $slug => $title ) {
		$page = get_page_by_path( $slug );
		// The plugin may have made a sign-in page holding only its form.
		if ( $page && ! preg_match( '/^\s*(\[shasta_login[^\]]*\])?\s*$/', $page->post_content ) ) {
			continue;
		}
		ob_start();
		require get_template_directory() . "/content/$slug.php";
		$content = "<!-- wp:html -->\n" . trim( ob_get_clean() ) . "\n<!-- /wp:html -->";
		wp_insert_post(
			wp_slash(
				array(
					'ID'           => $page ? $page->ID : 0,
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => $title,
					'post_content' => $content,
				)
			)
		);
	}
	if ( false !== $filtered ) {
		kses_init_filters();
	}
	$home = get_page_by_path( 'home' );
	if ( $home ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home->ID );
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();
	}
}
add_action( 'after_switch_theme', 'shasta_trans_install_pages' );
