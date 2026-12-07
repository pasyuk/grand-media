<?php
/** Exercise media write permissions at the AJAX/database boundary. */
$completed = false;
register_shutdown_function( static function () use ( &$completed ) {
	if ( ! $completed ) {
		fwrite( STDERR, "AJAX media write access check did not complete.\n" );
		exit( 1 );
	}
} );
define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
class GmediaAjaxResponse extends RuntimeException {
	public $status;
	public function __construct( $status ) { $this->status = $status; }
}
function add_action( $hook ) { $GLOBALS['ajax_hooks'][ $hook ] = true; }
function do_action() {}
function absint( $value ) { return abs( (int) $value ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['ajax_caps'][ $cap ] ); }
function get_current_user_id() { return $GLOBALS['ajax_user']; }
function check_ajax_referer( $action, $arg = false, $die = true ) {
	$valid = 'valid' === ( $_REQUEST[ $arg ?: '_ajax_nonce' ] ?? '' );
	if ( ! $valid && $die ) { throw new GmediaAjaxResponse( 403 ); }
	return $valid;
}
function wp_send_json_error( $data = null, $status = null ) { throw new GmediaAjaxResponse( $status ?: 400 ); }
function wp_send_json_success() { throw new GmediaAjaxResponse( 200 ); }
function sanitize_text_field( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function get_home_url() { return 'https://example.test'; }
function get_site_url() { return get_home_url(); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }

$gmCore = new class {
	public function _post( $key, $default = null ) { return $_POST[ $key ] ?? $default; }
};
$gmDB = new class {
	public $saved = array();
	public function get_gmedia( $id ) {
		return in_array( (int) $id, array( 1, 2, 3, 4 ), true ) ? (object) array( 'ID' => $id, 'author' => 1 === (int) $id ? 5 : 6, 'status' => $id > 2 ? 'publish' : 'private', 'mime_type' => 4 === (int) $id ? 'image/jpeg' : 'audio/mpeg' ) : null;
	}
	public function update_metadata( $type, $id, $key, $value ) { $this->saved[ $id ][ $key ] = $value; }
	public function add_metadata( $type, $id, $key, $value, $unique = false ) {
		if ( $unique && isset( $this->saved[ $id ][ $key ] ) ) { return false; }
		$this->saved[ $id ][ $key ] = $value;
		return true;
	}
	public function get_metadata( $type, $id, $key, $single = false ) { return $this->saved[ $id ][ $key ] ?? ''; }
};
require ABSPATH . 'admin/ajax.php';
$_SERVER = array( 'HTTP_REFERER' => 'https://example.test/gallery', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'HTTP_HOST' => 'example.test', 'REQUEST_METHOD' => 'POST' );
$peaks = json_encode( array_fill( 0, 3600, 0 ) );
$cases = array(
	array( 0, array(), 1, $peaks, 403 ),
	array( 5, array(), 1, $peaks, 403 ),
	array( 5, array( 'gmedia_edit_media' => true ), 2, $peaks, 403 ),
	array( 5, array( 'gmedia_edit_media' => true ), 1, $peaks, 200 ),
	array( 5, array( 'gmedia_edit_media' => true, 'gmedia_edit_others_media' => true ), 2, $peaks, 200 ),
	array( 5, array( 'gmedia_edit_media' => true ), 99, $peaks, 403 ),
	array( 5, array( 'gmedia_edit_media' => true ), 1, 'invalid-json', 400 ),
	array( 0, array(), 3, $peaks, 200 ),
	array( 5, array(), 3, $peaks, 200 ),
	array( 0, array(), 4, $peaks, 403 ),
	array( 0, array(), 3, 'invalid-json', 400 ),
	array( 0, array(), 3, json_encode( (object) array_fill( 0, 3600, 0 ) ), 400 ),
	array( 0, array(), 3, json_encode( array_fill( 0, 3599, 0 ) ), 400 ),
);
foreach ( $cases as $case ) {
	list( $GLOBALS['ajax_user'], $GLOBALS['ajax_caps'], $id, $data, $expected ) = $case;
	$_POST = array( 'id' => $id, 'peaks' => $data );
	$_REQUEST = array( '_ajax_nonce' => 'valid' );
	$gmDB->saved = array();
	try { gmedia_save_waveform(); throw new RuntimeException( 'Missing AJAX response.' ); }
	catch ( GmediaAjaxResponse $response ) {
		if ( $expected !== $response->status || ( 200 === $expected ) !== ! empty( $gmDB->saved ) ) {
			throw new RuntimeException( 'Waveform write violated the target media permission boundary.' );
		}
	}
}
if ( empty( $GLOBALS['ajax_hooks']['wp_ajax_nopriv_gmedia_save_waveform'] ) ) {
	throw new RuntimeException( 'Frontend guest waveform handler is missing.' );
}
foreach ( array( false, true ) as $editor ) {
	$GLOBALS['ajax_user'] = $editor ? 5 : 0;
	$GLOBALS['ajax_caps'] = $editor ? array( 'gmedia_edit_media' => true, 'gmedia_edit_others_media' => true ) : array();
	$gmDB->saved = array( 3 => array( '_peaks' => 'existing-cache' ) );
	$_POST = array( 'id' => 3, 'peaks' => $peaks );
	$_REQUEST = array( '_ajax_nonce' => 'valid' );
	try { gmedia_save_waveform(); throw new RuntimeException( 'Missing AJAX response.' ); }
	catch ( GmediaAjaxResponse $response ) {
		if ( 200 !== $response->status || ( $editor ? $peaks : 'existing-cache' ) !== $gmDB->saved[3]['_peaks'] ) {
			throw new RuntimeException( 'Waveform regeneration permissions failed.' );
		}
	}
}
foreach ( array( array(), array( '_ajax_nonce' => 'invalid' ) ) as $request ) {
	$GLOBALS['ajax_user'] = 0;
	$GLOBALS['ajax_caps'] = array();
	$gmDB->saved = array();
	$_POST = array( 'id' => 3, 'peaks' => $peaks );
	$_REQUEST = $request;
	try { gmedia_save_waveform(); throw new RuntimeException( 'Invalid nonce was accepted.' ); }
	catch ( GmediaAjaxResponse $response ) {
		if ( 403 !== $response->status || $gmDB->saved ) { throw new RuntimeException( 'Waveform nonce boundary failed.' ); }
	}
}
foreach ( array( array(), array( 'nonce' => 'invalid' ), array( 'nonce' => 'valid' ) ) as $request ) {
	$_REQUEST = $request;
	$_POST = array( 'hit' => 2 );
	$GLOBALS['ajax_user'] = 0;
	$GLOBALS['ajax_caps'] = array();
	try { gmedia_module_interaction(); throw new RuntimeException( 'Private interaction was accepted.' ); }
	catch ( GmediaAjaxResponse $response ) {
		if ( 403 !== $response->status ) { throw new RuntimeException( 'Expected a forbidden interaction response.' ); }
	}
}
$completed = true;
echo "AJAX media write access passed: guest first-play cache, regeneration rights, nonce, malformed data and private boundaries.\n";
