<?php
/** The public website served by the theme. Needs the Shasta Trans theme active. */

/** Page HTML by slug, fetched once. */
function site_pages() {
	static $pages = array();
	if ( ! $pages ) {
		check( 'shasta-trans' === get_stylesheet(), 'activate the Shasta Trans theme' );
		foreach ( array_keys( SHASTA_TRANS_PAGES ) as $slug ) {
			list( $status, $html ) = ( new Browser() )->page( shasta_trans_url( $slug ) );
			same( 200, $status, $slug );
			$pages[ $slug ] = $html;
		}
	}
	return $pages;
}

function between( $html, $tag ) {
	check( (bool) preg_match( "~<$tag>.*?</$tag>~s", $html, $found ), "has a $tag" );
	return $found[0];
}

function main_of( $html ) {
	check( (bool) preg_match( '~<main[^>]*>.*?</main>~s', $html, $found ), 'has a main' );
	return $found[0];
}

test( 'website: every page asks search engines to stay away', function () {
	foreach ( site_pages() as $slug => $html ) {
		check( (bool) preg_match( "~<meta name='robots' content='[^']*noindex, nofollow~", $html ), $slug );
		check( false !== strpos( $html, 'width=device-width' ), $slug );
	}
} );

test( 'website: links and pictures inside the site all load', function () {
	$seen = array();
	foreach ( site_pages() as $slug => $html ) {
		preg_match_all( '~(?:href|src)="([^"]*)"~', between( $html, 'header' ) . main_of( $html ) . between( $html, 'footer' ), $links );
		foreach ( $links[1] as $link ) {
			list( $url, $anchor ) = array_pad( explode( '#', html_entity_decode( $link ), 2 ), 2, '' );
			check( 0 === strpos( $url, home_url() ), "$slug links outside the site: $link" );
			if ( ! isset( $seen[ $url ] ) ) {
				list( $status, $body ) = ( new Browser() )->page( $url );
				same( 200, $status, "$slug: $link" );
				$seen[ $url ] = $body;
			}
			if ( $anchor ) {
				check( false !== strpos( $seen[ $url ], "id=\"$anchor\"" ), "$slug: missing #$anchor" );
			}
		}
		check( false === strpos( $html, '{{' ), "$slug has an unfilled placeholder" );
	}
} );

test( 'website: one header and footer, with the demonstration notice', function () {
	$footers = array();
	$headers = array();
	foreach ( site_pages() as $slug => $html ) {
		$headers[] = str_replace( ' aria-current="page"', '', between( $html, 'header' ) );
		$footers[] = between( $html, 'footer' );
		check( ! preg_match( '/in business since|operated 20|dissolved|\bclosed\b|ceased operations/i', main_of( $html ) ), $slug );
	}
	same( 1, count( array_unique( $headers ) ) );
	same( 1, count( array_unique( $footers ) ) );
	foreach ( array( 'Founded 2020', 'Dedicated lanes, Midwest to the West Coast.', 'Portfolio demonstration website. The quote form sends nothing.' ) as $line ) {
		check( false !== strpos( $footers[0], $line ), $line );
	}
	same( 1, substr_count( $headers[0], 'id="logins"' ) );
} );

test( 'website: the quote form cannot send anything', function () {
	$html = site_pages()['quote'];
	check( false !== strpos( $html, '<form id="quote" method="dialog">' ) );
	check( ! preg_match( '/<form[^>]*\saction=/', $html ) );
	check( false !== strpos( $html, '<button class="btn" type="button" id="send">' ) );
	$script = file_get_contents( get_template_directory() . '/assets/site.js' );
	check( ! preg_match( '/fetch\(|XMLHttpRequest|sendBeacon/', $script ), 'the site script makes no requests' );
} );

test( 'website: only reserved sample contact details', function () {
	foreach ( site_pages() as $slug => $html ) {
		$text = main_of( $html );
		if ( str_ends_with( $slug, '-login' ) ) {
			continue;
		}
		preg_match_all( '/[\w.+-]+@[\w-]+\.\w+/', $text, $emails );
		preg_match_all( '/\b(?:\d{3}[-. ])?\d{3}[-. ]\d{4}\b/', $text, $phones );
		check( ! array_diff( $emails[0], array( 'nora@example.com' ) ), "$slug: " . implode( ' ', $emails[0] ) );
		check( ! array_diff( $phones[0], array( '555-0100' ) ), "$slug: " . implode( ' ', $phones[0] ) );
		check( ! preg_match( '/<[^>]+\son[a-z]+=/', $text ), "$slug has an inline handler" );
	}
} );

test( 'website: sign-in pages post a password into the right portal', function () {
	foreach ( array( 'customer', 'employee' ) as $portal ) {
		$html = site_pages()[ "$portal-login" ];
		check( false !== strpos( $html, "data-portal=\"$portal\"" ) );
		check( false !== strpos( $html, 'type="password"' ) );
		check( false !== strpos( $html, 'method="post"' ) );
		check( false !== strpos( $html, 'class="signin"' ) );
	}
} );

test( 'website: navigation and mobile layout rules', function () {
	$css = file_get_contents( get_template_directory() . '/assets/site.css' );
	foreach ( array( '.menu[aria-expanded=true]+nav', '.login[aria-expanded=true]+#logins', 'max-width:980px' ) as $rule ) {
		check( false !== strpos( $css, $rule ), $rule );
	}
	check( false !== strpos( file_get_contents( SHASTA_FREIGHT_DIR . 'assets/tracking.css' ), 'max-width:760px' ) );
} );
