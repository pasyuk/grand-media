<?php

$root = dirname( __DIR__, 2 );
define( 'ABSPATH', $root . '/' );
function do_action() {}
function absint( $value ) { return abs( (int) $value ); }
function wp_parse_id_list( $value ) { return array_map( 'absint', (array) $value ); }
require_once $root . '/inc/db.connect.php';
$wpdb = new class {
	public $posts = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public function get_results( $sql ) { return array(); }
	public function get_var( $sql ) { return 100; }
};
$gmCore = new class {
	public $page = 1;
	public function _get( $name, $default ) { return $this->page; }
};
$db = new GmediaDB();
$cases = array(
	array( 'filename', 2, 'ORDER BY post_name ASC', 2, 'LIMIT 10, 10' ),
	array( 'title', 1, 'ORDER BY post_title ASC', 1, 'LIMIT 0, 10' ),
	array( 'date', 3, 'ORDER BY post_modified ASC', 3, 'LIMIT 20, 10' ),
	array( 'ID', 1, 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
	array( 'unknown', 1, 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
	array( 'ID', 'not a page', 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
	array( 'ID', -3, 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
	array( 'ID', array( '2' ), 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
	array( 'ID', 0, 'ORDER BY ID DESC', 1, 'LIMIT 0, 10' ),
);
foreach ( $cases as $case ) {
	list( $orderby, $gmCore->page, $expected_order, $expected_page, $expected_limit ) = $case;
	$db->get_wp_media_lib( array( 'orderby' => $orderby, 'limit' => 10 ) );
	if ( false === strpos( $db->sql_query, $expected_order ) || false === strpos( $db->sql_query, $expected_limit ) || $expected_page !== (int) $db->openPage ) {
		fwrite( STDERR, "WP media library must use supported ordering and valid page numbers.\n" );
		exit( 1 );
	}
}
echo "WordPress media library ordering and pagination passed.\n";
