<?php
/**
 * Methods for up security of our projects
 */

/**
 * Whether the request reached the origin through a trusted reverse proxy, such as the Moscow one.
 *
 * Behind nginx realip REMOTE_ADDR is the visitor, so the connection address comes from REALIP_REMOTE_ADDR.
 *
 * @return bool
 */
function core_is_trusted_proxy_request(): bool {
	$remote = (string) ( $_SERVER['REALIP_REMOTE_ADDR'] ?? $_SERVER['REMOTE_ADDR'] ?? '' );

	return in_array( $remote, (array) apply_filters( 'core_trusted_proxies', array( '200.165.225.181' ) ), true );
}

/**
 * Close users API for not authorized users
 */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
	$route = $request->get_route();

	if ( 0 === strpos( $route, '/wp/v2/users' ) && ! is_user_logged_in() ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to access this resource.', 'east-property' ),
			array( 'status' => 403 )
		);
	}

	return $result;
}, 10, 3 );

/**
 * Close XML-RPC
 */
add_filter( 'xmlrpc_enabled', '__return_false' );
remove_action( 'wp_head', 'rsd_link' );

if ( ! empty( $_SERVER['SCRIPT_NAME'] ) && str_ends_with( (string) $_SERVER['SCRIPT_NAME'], '/xmlrpc.php' ) ) {
	status_header( 403 );
	header( 'Content-Type: text/plain; charset=utf-8' );

	exit( 'XML-RPC services are disabled.' );
}
