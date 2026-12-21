<?php

$root = dirname( __DIR__, 2 );
define( 'ABSPATH', dirname( $root, 3 ) . '/' );

function do_action() {}
function current_user_can( $capability ) { return in_array( $capability, $GLOBALS['capabilities'], true ); }
function wp_is_file_mod_allowed( $context ) { return $GLOBALS['file_modifications']; }
function __( $text, $domain = '' ) { return $text; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function get_gmedia_modules( $including_remote = true ) { return $GLOBALS['catalog']; }
function gmedia_has_premium_license() { return $GLOBALS['premium']; }
require_once ABSPATH . 'wp-includes/class-wp-error.php';
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function gm_expect( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, $message . PHP_EOL );
		exit( 1 );
	}
}

$installer = $root . '/admin/module-install.php';
gm_expect( is_file( $installer ), 'Module installation must use shared file guards.' );
require_once $installer;

$cases = array(
	array( array( 'gmedia_module_manage' ), true, false ),
	array( array( 'install_plugins' ), true, false ),
	array( array( 'gmedia_module_manage', 'install_plugins' ), false, false ),
	array( array( 'gmedia_module_manage', 'install_plugins' ), true, true ),
);
foreach ( $cases as $case ) {
	list( $capabilities, $file_modifications, $expected ) = $case;
	gm_expect( $expected === gmedia_can_manage_module_files(), 'Module file permissions must require both capabilities and allowed file modifications.' );
}
$capabilities = array( 'gmedia_module_manage', 'install_plugins' );
gm_expect( ! gmedia_can_manage_module_files( 'delete_plugins' ), 'Module deletion must honor WordPress deletion capability.' );

$catalog = array( 'xml' => array(
	'AlbumFixture' => array( 'status' => 'free', 'download' => 'https://example.test/AlbumFixture.zip' ),
	'paid-fixture' => array( 'status' => 'premium', 'download' => 'https://example.test/paid-fixture.zip' ),
	'no-package' => array( 'status' => 'free', 'download' => '' ),
), 'in' => array( 'local-only' => array( 'download' => 'https://example.test/local-only.zip' ) ) );
$premium = false;
gm_expect( 'https://example.test/AlbumFixture.zip' === gmedia_module_catalog_download( 'AlbumFixture' ), 'A catalog module with a case-sensitive name must resolve its package.' );
foreach ( array( '', array( 'AlbumFixture' ), 'albumfixture', 'no-package', 'local-only', 'unknown module', 'paid-fixture' ) as $invalid ) {
	gm_expect( is_wp_error( gmedia_module_catalog_download( $invalid ) ), 'Unavailable catalog packages must be rejected.' );
}
$premium = true;
gm_expect( 'https://example.test/paid-fixture.zip' === gmedia_module_catalog_download( 'paid-fixture' ), 'An eligible premium customer must retain catalog installation.' );

$ajax = file_get_contents( $root . '/admin/ajax.php' );
$ajax = substr( $ajax, strpos( $ajax, 'function gmedia_module_install()' ) );
$ajax = substr( $ajax, 0, strpos( $ajax, "add_action( 'wp_ajax_gmedia_import_wpmedia_modal'" ) );
gm_expect( false !== strpos( $ajax, 'gmedia_can_manage_module_files()' ) && false !== strpos( $ajax, 'gmedia_module_catalog_download(' ), 'AJAX installation must use the shared permission and catalog guards.' );
gm_expect( false === strpos( $ajax, "_post( 'download' )" ), 'AJAX installation must not read a client-provided package URL.' );
$processor = file_get_contents( $root . '/admin/processor/class.processor.modules.php' );
gm_expect( false !== strpos( $processor, 'gmedia_can_manage_module_files()' ) && false !== strpos( $processor, 'gmedia_install_module_archive(' ) && false !== strpos( $processor, 'is_uploaded_file(' ), 'Manual installation must use the shared guards and genuine upload validation.' );

$base = tempnam( sys_get_temp_dir(), 'gmedia-module-guard-' );
unlink( $base );
mkdir( $base );
$base = realpath( $base );
mkdir( $base . '/existing' );
gm_expect( $base . '/existing' === gmedia_module_destination( $base, 'existing' ), 'An ordinary module directory must be accepted.' );
mkdir( $base . '/other' );
symlink( $base . '/other', $base . '/alias' );
gm_expect( is_wp_error( gmedia_module_destination( $base, 'alias' ) ), 'A directory alias must be rejected.' );
symlink( $base . '/other', $base . '/existing/alias' );
gm_expect( is_wp_error( gmedia_module_destination( $base, 'existing' ) ), 'A module containing linked directories must be rejected.' );
unlink( $base . '/existing/alias' );
unlink( $base . '/alias' );
rmdir( $base . '/existing' );
rmdir( $base . '/other' );
rmdir( $base );

define( 'DISALLOW_FILE_MODS', true );
$file_modifications = true;
gm_expect( ! gmedia_can_manage_module_files(), 'DISALLOW_FILE_MODS must prevent module installation.' );

echo "Module installation permissions and catalog checks passed.\n";
