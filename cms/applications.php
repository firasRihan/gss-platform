<?php
// cPanel gateway installed beside wp-load.php in the existing CMS directory.
header( 'Content-Type: application/json; charset=utf-8' );
header( 'Cache-Control: no-store' );

$path = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
if ( '/api/applications/' !== $path || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
	|| 'https://gss.websitelb.com' !== $origin
	|| ! preg_match( '~^multipart/form-data\s*;~i', $content_type ) ) {
	http_response_code( 403 );
	exit;
}

if ( (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 2300000 ) {
	http_response_code( 413 );
	exit;
}

require __DIR__ . '/wp-load.php';
if ( ! function_exists( 'gss_limit' ) || ! function_exists( 'gss_application_save' ) ) {
	http_response_code( 503 );
	exit;
}
gss_limit( 'applications', 10 );

$request = new WP_REST_Request( 'POST', '/gss/v1/applications' );
$request->set_header( 'Content-Type', $content_type );
$request->set_header( 'Origin', $origin );
$request->set_header( 'X-GSS-Contact-Key', getenv( 'GSS_CONTACT_SHARED_KEY' ) );
$request->set_body_params( wp_unslash( $_POST ) );
$request->set_file_params( $_FILES );

if ( true !== gss_requests_authorize( $request ) ) {
	http_response_code( 403 );
	exit;
}
$response = gss_application_save( $request );
if ( is_wp_error( $response ) ) {
	$response = rest_convert_error_to_response( $response );
}
http_response_code( $response->get_status() );
echo wp_json_encode( $response->get_data() );
