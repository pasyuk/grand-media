<?php

// Exercise the compatibility path without loading the core HTML API.
$root = dirname( __DIR__, 2 );
define( 'ABSPATH', dirname( $root, 3 ) . '/' );

function add_shortcode() {}
function add_filter() {}
function wp_kses_uri_attributes() { return array( 'src', 'href' ); }
function esc_attr( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }

require_once $root . '/inc/shortcodes.php';

if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
	fwrite( STDERR, 'Legacy test must run without the core HTML API.' . PHP_EOL );
	exit( 1 );
}

$template = '<script type="application/json">{"thumbnail":"<img class=sample>"}</script>'
	. '<style>.fixture:before {content: "<img>";}</style>'
	. '<textarea><img></textarea><!-- <img> -->';
$fragment = $template . '<img src="one.jpg" class="existing"><img src="two.jpg">'
	. '<img src="three.jpg" class="noLazy">';
$result = gmedia_shortcode_add_no_lazy_class( $fragment );

if ( false === strpos( $result, $template ) || false === strpos( $result, 'class="existing noLazy"' ) ||
	3 !== substr_count( $result, 'noLazy' ) || $result !== gmedia_shortcode_add_no_lazy_class( $result ) ) {
	fwrite( STDERR, 'Legacy image processing must mark real images once and preserve template text.' . PHP_EOL );
	exit( 1 );
}

if ( class_exists( 'WP_HTML_Tag_Processor', false ) ) {
	fwrite( STDERR, 'Legacy image processing must not define WordPress core classes.' . PHP_EOL );
	exit( 1 );
}

printf( "Legacy image class fallback passed.\n" );
