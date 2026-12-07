<?php

$completed = false;
register_shutdown_function( static function () use ( &$completed ) {
	if ( ! $completed ) {
		fwrite( STDERR, "EXIF GPS precision check did not complete.\n" );
		exit( 1 );
	}
} );

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() );
define( 'WP_CONTENT_URL', 'https://example.test/wp-content' );
define( 'GMEDIA_UPLOAD_FOLDER', 'gmedia-test' );
function is_multisite() { return false; }
function plugins_url() { return 'https://example.test/grand-media'; }
function set_url_scheme( $url ) { return $url; }
function apply_filters( $hook, $value ) { return $value; }
function wp_mkdir_p() { return true; }
function add_action() {}
function add_filter() {}
require ABSPATH . 'inc/core.php';
$core = ( new ReflectionClass( 'GmediaCore' ) )->newInstanceWithoutConstructor();

foreach ( array( array( 'N', 'E', 1 ), array( 'S', 'W', -1 ) ) as $case ) {
	list( $latitude_ref, $longitude_ref, $sign ) = $case;
	$gps = $core->getGPSfromExif( array(
		'GPSLatitude'     => array( '52/1', '7/1', '244416/10000' ),
		'GPSLatitudeRef'  => $latitude_ref,
		'GPSLongitude'    => array( '21/1', '59/1', '155556/10000' ),
		'GPSLongitudeRef' => $longitude_ref,
	) );
	foreach ( array( 'lat' => 52.123456, 'lng' => 21.987654333333 ) as $axis => $expected ) {
		if ( abs( $gps[ $axis ] - $sign * $expected ) > 0.000000001 ) {
			fwrite( STDERR, "EXIF GPS lost fractional precision for {$latitude_ref}/{$longitude_ref} {$axis}: {$gps[ $axis ]}\n" );
			exit( 1 );
		}
	}
}

if ( 52.125 !== $core->getGPS( array( '52', '7', '30' ), 'N' ) ) {
	fwrite( STDERR, "Whole-second GPS conversion changed.\n" );
	exit( 1 );
}

$completed = true;
echo "EXIF GPS precision passed: fractional seconds, six decimal places, both hemispheres and whole seconds.\n";
