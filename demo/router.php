<?php
/**
 * Local PHP built-in server router for LiveCommerce Woo Demo.
 * Usage: php -S 127.0.0.1:8080 demo/router.php
 */

$uri_path = parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ?: '/';

// 1. Serve plugin static assets
if ( 0 === strpos( $uri_path, '/plugin-assets/' ) ) {
	$rel  = substr( $uri_path, strlen( '/plugin-assets/' ) );
	$base = realpath( dirname( __DIR__ ) . '/wp-content/plugins/live-sales-woo/assets' );
	$file = $base ? realpath( $base . '/' . $rel ) : false;

	if ( $file && $base && 0 === strpos( $file, $base ) && is_file( $file ) ) {
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$mime = 'application/octet-stream';
		if ( 'css' === $ext ) $mime = 'text/css; charset=utf-8';
		elseif ( 'js' === $ext ) $mime = 'application/javascript; charset=utf-8';
		elseif ( 'svg' === $ext ) $mime = 'image/svg+xml';
		header( 'Content-Type: ' . $mime );
		readfile( $file );
		exit;
	}
	http_response_code( 404 );
	echo 'Asset not found';
	exit;
}

// 2. Boot WP/WC Shim & Seed Demo Data
require_once __DIR__ . '/wp-wc-shim.php';
require_once __DIR__ . '/seed.php';
lsw_seed_demo_data();

// 3. Dispatch /wp-json/live-sales/v1/* REST routes
$rest_prefix = '/wp-json/' . LSW_Rest_API::NAMESPACE;
if ( 0 === strpos( $uri_path, $rest_prefix ) ) {
	header( 'Content-Type: application/json; charset=utf-8' );
	$sub_route = substr( $uri_path, strlen( $rest_prefix ) ) ?: '/';
	$method    = strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' );
	$raw_body  = file_get_contents( 'php://input' );
	$json_body = $raw_body ? ( json_decode( $raw_body, true ) ?: array() ) : array();

	foreach ( $GLOBALS['lsw_rest_routes'] as $route_def ) {
		if ( $route_def['methods'] !== $method ) {
			continue;
		}
		$pattern = '#^' . $route_def['route'] . '$#';
		if ( preg_match( $pattern, $sub_route, $matches ) ) {
			$req = new WP_REST_Request( $_GET, $json_body );
			$route_params = array();
			foreach ( $matches as $k => $v ) {
				if ( is_string( $k ) ) {
					$route_params[ $k ] = $v;
				}
			}
			$req->set_route_params( $route_params );

			$response = call_user_func( $route_def['callback'], $req );
			if ( $response instanceof WP_REST_Response ) {
				http_response_code( $response->status );
				echo wp_json_encode( $response->data );
			} else {
				echo wp_json_encode( $response );
			}
			exit;
		}
	}

	http_response_code( 404 );
	echo wp_json_encode( array( 'error' => 'Rota REST não encontrada: ' . $sub_route ) );
	exit;
}

// 4. Serve Demo SPA Shell
require __DIR__ . '/index.php';
