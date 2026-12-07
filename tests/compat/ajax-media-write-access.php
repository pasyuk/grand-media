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
function get_option( $name ) { return 'blog_charset' === $name ? 'UTF-8' : false; }
function get_transient() { return false; }
function set_transient() {}
define( 'HOUR_IN_SECONDS', 3600 );
function check_ajax_referer( $action, $arg = false, $die = true ) {
	$valid = 'valid' === ( $_REQUEST[ $arg ?: '_ajax_nonce' ] ?? '' );
	if ( ! $valid && $die ) { throw new GmediaAjaxResponse( 403 ); }
	return $valid;
}
function wp_send_json_error( $data = null, $status = null ) { throw new GmediaAjaxResponse( $status ?: 400 ); }
function wp_send_json_success() { throw new GmediaAjaxResponse( 200 ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function sanitize_text_field( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function get_home_url() { return 'https://example.test'; }
function get_site_url() { return get_home_url(); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }

$gmCore = new class {
	public function _post( $key, $default = null ) { return $_POST[ $key ] ?? $default; }
	public function gm_hitcounter( $id, $meta ) {
		$key = empty( $_POST['vote'] ) ? 'views' : 'likes';
		$meta[ $key ]++;
		$GLOBALS['gmDB']->update_metadata( 'gmedia', $id, $key, $meta[ $key ] );
		return $meta;
	}
};
$gmDB = new class {
	public $saved = array();
	public function get_gmedia( $id ) {
		return in_array( (int) $id, array( 1, 2, 3, 4, 5 ), true ) ? (object) array( 'ID' => $id, 'author' => in_array( (int) $id, array( 1, 5 ), true ) ? 5 : 6, 'status' => 5 === (int) $id ? 'draft' : ( $id > 2 ? 'publish' : 'private' ), 'mime_type' => 4 === (int) $id ? 'image/jpeg' : 'audio/mpeg' ) : null;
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
if ( isset( $argv[1] ) && 'interaction' === $argv[1] ) {
	$case = json_decode( base64_decode( $argv[2] ), true );
	$GLOBALS['ajax_user'] = $case['user'];
	$GLOBALS['ajax_caps'] = $case['caps'];
	$_REQUEST = isset( $case['nonce'] ) ? array( 'nonce' => $case['nonce'] ) : array();
	$_POST = 'rating' === $case['action'] ? array( 'rate' => array( 'gmid' => $case['id'], 'rate' => 4, 'uip' => 'synthetic' ) ) : array( 'hit' => $case['id'], 'vote' => 'like' === $case['action'] ? 1 : 0 );
	$status = 200;
	$completed = true;
	register_shutdown_function( static function () use ( &$status, &$gmDB ) {
		echo "\nINTERACTION_RESULT " . json_encode( array( 'status' => $status, 'saved' => $gmDB->saved ) ) . "\n";
	} );
	try { gmedia_module_interaction(); }
	catch ( GmediaAjaxResponse $response ) { $status = $response->status; }
	exit;
}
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
$interaction_cases = array(
	array( 0, array(), 3, 200 ),
	array( 5, array(), 3, 200 ),
	array( 0, array(), 2, 403 ),
	array( 5, array(), 2, 200 ),
	array( 0, array(), 5, 403 ),
	array( 5, array(), 5, 403 ),
	array( 5, array( 'gmedia_library' => true ), 5, 200 ),
	array( 6, array( 'gmedia_library' => true, 'gmedia_show_others_media' => true ), 5, 200 ),
	array( 6, array( 'gmedia_library' => true ), 5, 403 ),
	array( 5, array(), 99, 404 ),
);
foreach ( array( 'view', 'like', 'rating' ) as $action ) {
	foreach ( $interaction_cases as $case ) {
		list( $user, $caps, $id, $expected ) = $case;
		$requests = array( array( 'nonce' => 'valid', 'expected' => $expected ), array( 'nonce' => 'invalid', 'expected' => 403 ), array( 'expected' => 403 ) );
		foreach ( $requests as $request ) {
			$data = array_merge( compact( 'user', 'caps', 'id', 'action' ), $request );
			$process = proc_open( array( PHP_BINARY, __FILE__, 'interaction', base64_encode( json_encode( $data ) ) ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
			$output = stream_get_contents( $pipes[1] );
			$error = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$exit = proc_close( $process );
			if ( 0 !== $exit || ! preg_match( '/INTERACTION_RESULT (.+)/', $output, $matches ) ) {
				throw new RuntimeException( 'Interaction subprocess failed: ' . $error );
			}
			$result = json_decode( $matches[1], true );
			$key = 'rating' === $action ? '_rating' : ( 'like' === $action ? 'likes' : 'views' );
			if ( $request['expected'] !== $result['status'] || ( 200 === $request['expected'] ) !== isset( $result['saved'][ $id ][ $key ] ) ) {
				throw new RuntimeException( 'Interaction visibility/persistence failed: ' . json_encode( $data ) );
			}
		}
	}
}
$completed = true;
echo "AJAX media write access passed: guest first-play cache, regeneration rights, nonce, malformed data and private boundaries.\n";
